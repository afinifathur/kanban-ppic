<?php

namespace App\Console\Commands;

use App\Models\LostWaxKitir;
use App\Services\Integration\MasterDataHeatNumberPublisher;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

class SyncLostWaxKitirsCommand extends Command
{
    protected $signature = 'kanban:sync-lost-wax-kitirs
                            {--dry-run : List candidate PFKTR kitirs without writing to MasterDataKPI or mutating sync status}
                            {--include-historical : Include historical PFKTR kitirs issued before LOST_WAX_MASTERDATA_CUTOFF}
                            {--date= : Filter by LostWaxCastingResult cast_date (YYYY-MM-DD)}
                            {--heat= : Filter by specific heat_number}
                            {--pfktr= : Filter by specific traveler_number (PFKTR)}
                            {--status= : Filter by masterdata_sync_status (PENDING, FAILED, DEFERRED, SYNCED)}
                            {--limit=0 : Maximum records to process (0 = all matching records)}';

    protected $description = 'Reconcile Lost Wax PFKTR kitirs (PENDING, FAILED, DEFERRED, or unsynced legacy) to MasterDataKPI (md_heat_numbers)';

    public function handle(MasterDataHeatNumberPublisher $publisher): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $includeHistorical = (bool) $this->option('include-historical');
        $date = $this->option('date');
        $heat = $this->option('heat');
        $pfktr = $this->option('pfktr');
        $statusFilter = $this->option('status');
        $limit = (int) $this->option('limit');
        $rawCutoff = config('lost_wax.masterdata_sync.reconciliation_cutoff');
        $cutoff = null;

        if (! $includeHistorical) {
            $trimmedCutoff = is_string($rawCutoff) ? trim($rawCutoff) : '';
            if ($trimmedCutoff === '') {
                $this->warn('Reconciliation skipped (fail-closed): LOST_WAX_MASTERDATA_CUTOFF is not configured. Pass --include-historical to reconcile historical kitirs explicitly.');

                return self::SUCCESS;
            }

            try {
                $appTimezone = (string) config('app.timezone', 'Asia/Jakarta');
                $cutoff = Carbon::parse($trimmedCutoff, $appTimezone)
                    ->setTimezone($appTimezone)
                    ->format('Y-m-d H:i:s');
            } catch (Throwable $e) {
                $this->error("Invalid LOST_WAX_MASTERDATA_CUTOFF '{$trimmedCutoff}': {$e->getMessage()}");

                return self::FAILURE;
            }
        }

        $query = LostWaxKitir::with([
            'castingResult.activeTrees.tree.allocations.printOrderLine.productionPlan',
            'castingResult.activeTrees.tree.printOrderLine.productionPlan',
            'activeFittingItem',
        ])
            ->whereNotNull('traveler_number')
            ->where('traveler_number', 'like', 'PFKTR%')
            ->orderBy('id', 'asc');

        if (! $includeHistorical && $cutoff !== null) {
            $query->where(function ($cq) use ($cutoff) {
                $cq->where('issued_at', '>=', $cutoff)
                    ->orWhere(function ($nq) use ($cutoff) {
                        $nq->whereNull('issued_at')->where('created_at', '>=', $cutoff);
                    });
            });
        }

        if ($statusFilter) {
            $query->where('masterdata_sync_status', strtoupper(trim((string) $statusFilter)));
        } elseif (! $pfktr) {
            $query->where(function ($q) {
                $q->whereIn('masterdata_sync_status', [
                    LostWaxKitir::SYNC_STATUS_PENDING,
                    LostWaxKitir::SYNC_STATUS_FAILED,
                ])->orWhereNull('masterdata_sync_status')
                    ->orWhere(function ($dq) {
                        $dq->where('masterdata_sync_status', LostWaxKitir::SYNC_STATUS_DEFERRED)
                            ->whereHas('castingResult', function ($cq) {
                                $cq->whereNotNull('heat_number')
                                    ->where('heat_number', '!=', '');
                            });
                    });
            });
        }

        if ($date) {
            $query->whereHas('castingResult', fn ($q) => $q->whereDate('cast_date', $date));
        }

        if ($heat) {
            $trimmedHeat = trim((string) $heat);
            $query->whereHas('castingResult', fn ($q) => $q->where('heat_number', $trimmedHeat));
        }

        if ($pfktr) {
            $query->where('traveler_number', strtoupper(trim((string) $pfktr)));
        }

        $syncedCount = 0;
        $deferredCount = 0;
        $skippedDeferredCount = 0;
        $failedCount = 0;
        $processedCount = 0;
        $remaining = $limit > 0 ? $limit : null;
        $tableRows = [];

        $query->chunkById(200, function ($kitirs) use (
            $publisher,
            $dryRun,
            &$syncedCount,
            &$deferredCount,
            &$skippedDeferredCount,
            &$failedCount,
            &$processedCount,
            &$remaining,
            &$tableRows
        ) {
            if ($remaining !== null && $remaining <= 0) {
                return false;
            }

            if ($remaining !== null && $kitirs->count() > $remaining) {
                $kitirs = $kitirs->take($remaining);
            }

            foreach ($kitirs as $kitir) {
                $processedCount++;
                if ($remaining !== null) {
                    $remaining--;
                }

                // Skip DEFERRED rows whose heat_number is still empty (even under --status=DEFERRED) to avoid futile attempts
                $hasHeat = trim((string) ($kitir->castingResult?->heat_number ?? '')) !== '';
                if ($kitir->masterdata_sync_status === LostWaxKitir::SYNC_STATUS_DEFERRED && ! $hasHeat) {
                    $skippedDeferredCount++;
                    $tableRows[] = [
                        $kitir->traveler_number,
                        '-',
                        $kitir->quantity_pcs,
                        LostWaxKitir::SYNC_STATUS_DEFERRED,
                        'Skipped (heat_number masih kosong)',
                    ];

                    continue;
                }

                if ($dryRun) {
                    $built = $publisher->buildPayloadFromLostWaxKitir($kitir);
                    $tableRows[] = [
                        $kitir->traveler_number,
                        $kitir->castingResult?->heat_number ?: '-',
                        $kitir->quantity_pcs,
                        $kitir->masterdata_sync_status ?? 'NULL',
                        $built['deferred_reason'] ? 'WOULD_DEFER: '.$built['deferred_reason'] : 'WOULD_SYNC',
                    ];

                    continue;
                }

                try {
                    $result = $publisher->publishLostWaxKitir($kitir);
                    if ($result['deferred'] ?? false) {
                        $deferredCount++;
                        $tableRows[] = [
                            $kitir->traveler_number,
                            $kitir->castingResult?->heat_number ?: '-',
                            $kitir->quantity_pcs,
                            LostWaxKitir::SYNC_STATUS_DEFERRED,
                            $kitir->masterdata_sync_error ?? 'Incomplete data',
                        ];
                    } else {
                        $syncedCount++;
                        $tableRows[] = [
                            $kitir->traveler_number,
                            $kitir->castingResult?->heat_number ?: '-',
                            $kitir->quantity_pcs,
                            LostWaxKitir::SYNC_STATUS_SYNCED,
                            'OK',
                        ];
                    }
                } catch (Throwable $e) {
                    $failedCount++;
                    $tableRows[] = [
                        $kitir->traveler_number,
                        $kitir->castingResult?->heat_number ?: '-',
                        $kitir->quantity_pcs,
                        LostWaxKitir::SYNC_STATUS_FAILED,
                        $e->getMessage(),
                    ];
                }
            }

            if ($remaining !== null && $remaining <= 0) {
                return false;
            }

            return true;
        }, 'id');

        if ($processedCount === 0) {
            $this->info('No Lost Wax PFKTR kitirs require reconciliation.');

            return self::SUCCESS;
        }

        $this->info(($dryRun ? '[DRY-RUN] ' : '')."Processed {$processedCount} Lost Wax PFKTR kitir(s) for reconciliation.");

        $this->table(
            ['PFKTR', 'Heat Number', 'Qty PCS', 'Sync Status', 'Detail'],
            $tableRows
        );

        if (! $dryRun) {
            $this->info("Reconciliation Complete! Synced: {$syncedCount} | Deferred: {$deferredCount} | Skipped(No Heat): {$skippedDeferredCount} | Failed: {$failedCount}");
        }

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }
}
