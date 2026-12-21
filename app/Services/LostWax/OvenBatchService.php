<?php

namespace App\Services\LostWax;

use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxOvenBatch;
use App\Models\LostWaxOvenBatchItem;
use App\Models\LostWaxOvenBatchReport;
use App\Models\LostWaxOvenBatchRevision;
use App\Models\LostWaxOvenBatchTreeClaim;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class OvenBatchService
{
    public const TIMEZONE = 'Asia/Jakarta';

    private const MAX_BATCH_NUMBER_ATTEMPTS = 3;

    public function __construct(
        protected readonly LcrOvenReadinessService $readinessService
    ) {}

    /**
     * Atomically validate, lock, and persist an immutable Daftar Produk Siap Oven snapshot
     * supporting partial LCR barcode selection (tree_ids) and per-barcode active claims.
     *
     * @param  array<int|string>  $rawLcrIds
     * @param  array<int|string>|null  $rawTreeIds
     */
    public function confirmBatch(
        array $rawLcrIds,
        User $user,
        ?string $notes = null,
        ?string $idempotencyKey = null,
        ?array $rawTreeIds = null
    ): LostWaxOvenBatch {
        $lcrIds = array_values(array_unique(array_filter(array_map('intval', $rawLcrIds), fn (int $id) => $id > 0)));
        if (empty($lcrIds)) {
            throw new InvalidArgumentException('Minimal satu Layer Control Report harus dipilih.');
        }
        sort($lcrIds, SORT_NUMERIC);

        $explicitTreeIds = null;
        if ($rawTreeIds !== null) {
            $explicitTreeIds = array_values(array_unique(array_filter(array_map('intval', $rawTreeIds), fn (int $id) => $id > 0)));
            if (empty($explicitTreeIds)) {
                throw new InvalidArgumentException('Minimal satu barcode yang eligible harus dipilih.');
            }
            sort($explicitTreeIds, SORT_NUMERIC);
        }

        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
        $cleanIdempotencyKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? substr(trim($idempotencyKey), 0, 64)
            : null;

        if ($cleanIdempotencyKey !== null) {
            $existing = LostWaxOvenBatch::with(['reports', 'items'])
                ->where('idempotency_key', $cleanIdempotencyKey)
                ->first();
            if ($existing) {
                return $this->validateIdempotencyPayload($existing, $lcrIds, $cleanNotes, $explicitTreeIds);
            }
        }

        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return DB::transaction(function () use ($lcrIds, $user, $cleanNotes, $cleanIdempotencyKey, $explicitTreeIds) {
                    if ($cleanIdempotencyKey !== null) {
                        $existingLocked = LostWaxOvenBatch::with(['reports', 'items'])
                            ->where('idempotency_key', $cleanIdempotencyKey)
                            ->lockForUpdate()
                            ->first();
                        if ($existingLocked) {
                            return $this->validateIdempotencyPayload($existingLocked, $lcrIds, $cleanNotes, $explicitTreeIds);
                        }
                    }

                    // 1. Lock selected LCR headers in ascending ID order
                    $lockedReports = LostWaxLayerControlReport::whereIn('id', $lcrIds)
                        ->orderBy('id', 'asc')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    if ($lockedReports->count() !== count($lcrIds)) {
                        throw new InvalidArgumentException('Sebagian Layer Control Report yang dipilih tidak ditemukan.');
                    }

                    // 2. Lock candidate member trees in ascending ID order before readiness evaluation
                    $candidateTreeIds = $explicitTreeIds ?? LostWaxLayerControlReportItem::whereIn('report_id', $lcrIds)
                        ->orderBy('lost_wax_tree_id', 'asc')
                        ->pluck('lost_wax_tree_id')
                        ->unique()
                        ->values()
                        ->all();

                    if (! empty($candidateTreeIds)) {
                        LostWaxTree::whereIn('id', $candidateTreeIds)
                            ->orderBy('id', 'asc')
                            ->lockForUpdate()
                            ->get();

                        $alreadyClaimedTree = LostWaxOvenBatchTreeClaim::with('batch')
                            ->whereIn('lost_wax_tree_id', $candidateTreeIds)
                            ->where('claim_status', LostWaxOvenBatchTreeClaim::STATUS_ACTIVE)
                            ->orderBy('lost_wax_tree_id', 'asc')
                            ->lockForUpdate()
                            ->first();

                        if ($alreadyClaimedTree && $explicitTreeIds !== null) {
                            $batchNum = $alreadyClaimedTree->batch?->batch_number ?? ('ID '.$alreadyClaimedTree->batch_id);
                            $barcodeLabel = $alreadyClaimedTree->tree?->barcode ?? ('ID '.$alreadyClaimedTree->lost_wax_tree_id);
                            throw new InvalidArgumentException(
                                "Barcode [{$barcodeLabel}] sudah memiliki active claim pada dokumen Siap Oven aktif ({$batchNum})."
                            );
                        }
                    }

                    // 3. Re-evaluate readiness from locked live database state
                    $evaluations = $this->readinessService->evaluateReports($lcrIds);
                    $selection = $this->resolveSelectedAllocationsFromEvaluations($lcrIds, $evaluations, $explicitTreeIds);

                    // 4. Aggregate totals & prepare immutable snapshots
                    $now = Carbon::now(self::TIMEZONE);
                    $batchNumber = $this->generateNextBatchNumber($now->toDateString());

                    $totalTanjek = 0;
                    $totalPcs = 0;
                    $fittingTanjek = 0;
                    $fittingPcs = 0;
                    $flangeSsTanjek = 0;
                    $flangeSsPcs = 0;
                    $flangeBesiTanjek = 0;
                    $flangeBesiPcs = 0;
                    $overallProcessDate = $selection['process_date'];

                    $reportRows = $selection['report_rows'];
                    $itemRows = [];

                    foreach ($selection['allocations'] as $alloc) {
                        $tanjek = (int) $alloc['tanjek_count'];
                        $pcs = (int) $alloc['total_pcs'];
                        $cat = $alloc['category'];

                        $totalTanjek += $tanjek;
                        $totalPcs += $pcs;

                        if ($cat === LostWaxOvenBatchItem::CATEGORY_FITTING) {
                            $fittingTanjek += $tanjek;
                            $fittingPcs += $pcs;
                        } elseif ($cat === LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS) {
                            $flangeSsTanjek += $tanjek;
                            $flangeSsPcs += $pcs;
                        } elseif ($cat === LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI) {
                            $flangeBesiTanjek += $tanjek;
                            $flangeBesiPcs += $pcs;
                        }

                        $itemRows[] = $alloc;
                    }

                    $batch = LostWaxOvenBatch::create([
                        'batch_number' => $batchNumber,
                        'status' => LostWaxOvenBatch::STATUS_CONFIRMED,
                        'current_revision_number' => 0,
                        'notes' => $cleanNotes,
                        'total_tanjek' => $totalTanjek,
                        'total_pcs' => $totalPcs,
                        'fitting_tanjek' => $fittingTanjek,
                        'fitting_pcs' => $fittingPcs,
                        'flange_ss_tanjek' => $flangeSsTanjek,
                        'flange_ss_pcs' => $flangeSsPcs,
                        'flange_besi_tanjek' => $flangeBesiTanjek,
                        'flange_besi_pcs' => $flangeBesiPcs,
                        'process_date' => $overallProcessDate,
                        'idempotency_key' => $cleanIdempotencyKey,
                        'created_by' => $user->id,
                        'confirmed_by' => $user->id,
                        'confirmed_by_name_snapshot' => $user->name,
                        'confirmed_at' => $now,
                    ]);

                    $revision = LostWaxOvenBatchRevision::create([
                        'batch_id' => $batch->id,
                        'revision_number' => 0,
                        'status' => LostWaxOvenBatchRevision::STATUS_CONFIRMED,
                        'notes' => $cleanNotes,
                        'total_lcr' => count($reportRows),
                        'total_tanjek' => $totalTanjek,
                        'total_pcs' => $totalPcs,
                        'fitting_tanjek' => $fittingTanjek,
                        'fitting_pcs' => $fittingPcs,
                        'flange_ss_tanjek' => $flangeSsTanjek,
                        'flange_ss_pcs' => $flangeSsPcs,
                        'flange_besi_tanjek' => $flangeBesiTanjek,
                        'flange_besi_pcs' => $flangeBesiPcs,
                        'process_date' => $overallProcessDate,
                        'created_by' => $user->id,
                        'confirmed_by' => $user->id,
                        'confirmed_by_name_snapshot' => $user->name,
                        'confirmed_at' => $now,
                    ]);

                    DB::table('lost_wax_oven_batches')
                        ->where('id', $batch->id)
                        ->update(['current_revision_id' => $revision->id]);

                    foreach ($reportRows as $rr) {
                        $batch->reports()->create(array_merge($rr, [
                            'revision_id' => $revision->id,
                            'active_lcr_report_id' => null,
                        ]));
                    }

                    foreach ($itemRows as $ir) {
                        $batch->items()->create(array_merge($ir, [
                            'revision_id' => $revision->id,
                        ]));
                    }

                    foreach ($selection['claim_rows'] as $cr) {
                        LostWaxOvenBatchTreeClaim::create([
                            'lost_wax_tree_id' => $cr['lost_wax_tree_id'],
                            'batch_id' => $batch->id,
                            'lcr_report_id' => $cr['lcr_report_id'],
                            'initial_revision_id' => $revision->id,
                            'claim_status' => LostWaxOvenBatchTreeClaim::STATUS_ACTIVE,
                            'claimed_by' => $user->id,
                            'claimed_at' => $now,
                        ]);
                    }

                    return $batch->fresh(['reports', 'items', 'currentRevision', 'treeClaims']);
                });
            } catch (QueryException $e) {
                if (self::isBatchNumberCollision($e) && $attempt < self::MAX_BATCH_NUMBER_ATTEMPTS) {
                    continue;
                }

                if ($cleanIdempotencyKey !== null && self::isIdempotencyCollision($e)) {
                    $existing = LostWaxOvenBatch::with(['reports', 'items'])
                        ->where('idempotency_key', $cleanIdempotencyKey)
                        ->first();
                    if ($existing) {
                        return $this->validateIdempotencyPayload($existing, $lcrIds, $cleanNotes, $explicitTreeIds);
                    }
                }

                if (self::isActiveTreeClaimCollision($e)) {
                    throw new InvalidArgumentException(
                        'Sebagian barcode yang dipilih baru saja diklaim oleh dokumen Siap Oven aktif lain.'
                    );
                }

                if (self::isActiveLcrCollision($e)) {
                    throw new InvalidArgumentException(
                        'Salah satu Layer Control Report baru saja diklaim oleh dokumen Siap Oven aktif lain.'
                    );
                }

                if (self::isBatchNumberCollision($e)) {
                    throw new RuntimeException(
                        'Gagal membuat nomor dokumen Siap Oven karena konflik transaksi bersamaan. Silakan coba kembali.',
                        0,
                        $e
                    );
                }

                throw $e;
            }
        }
    }

    /**
     * Build a read-only preview payload from selected LCR IDs without writing to the database.
     *
     * @param  array<int|string>  $rawLcrIds
     * @return array<string, mixed>
     */
    /**
     * Build a read-only preview payload from selected LCR IDs (and optional subset tree_ids)
     * without writing to the database.
     *
     * @param  array<int|string>  $rawLcrIds
     * @param  array<int|string>|null  $rawTreeIds
     * @return array<string, mixed>
     */
    public function buildPreviewData(array $rawLcrIds, ?array $rawTreeIds = null): array
    {
        $lcrIds = array_values(array_unique(array_filter(array_map('intval', $rawLcrIds), fn (int $id) => $id > 0)));
        if (empty($lcrIds)) {
            throw new InvalidArgumentException('Minimal satu Layer Control Report harus dipilih.');
        }
        sort($lcrIds, SORT_NUMERIC);

        $explicitTreeIds = null;
        if ($rawTreeIds !== null) {
            $explicitTreeIds = array_values(array_unique(array_filter(array_map('intval', $rawTreeIds), fn (int $id) => $id > 0)));
            if (empty($explicitTreeIds)) {
                throw new InvalidArgumentException('Minimal satu barcode yang eligible harus dipilih.');
            }
            sort($explicitTreeIds, SORT_NUMERIC);
        }

        $reportsCount = LostWaxLayerControlReport::whereIn('id', $lcrIds)->count();
        if ($reportsCount !== count($lcrIds)) {
            throw new InvalidArgumentException('Sebagian Layer Control Report yang dipilih tidak ditemukan.');
        }

        $evaluations = $this->readinessService->evaluateReports($lcrIds);
        $selection = $this->resolveSelectedAllocationsFromEvaluations($lcrIds, $evaluations, $explicitTreeIds);
        $grouped = $this->groupItemsForDisplay($selection['allocations']);

        return [
            'lcr_ids' => $selection['used_lcr_ids'],
            'tree_ids' => $selection['selected_tree_ids'],
            'selected_reports' => $selection['selected_reports'],
            'category_anomalies' => $selection['category_anomalies'],
            'process_date' => $selection['process_date'],
            'categories' => $grouped['categories'],
            'summary' => $grouped['summary'],
        ];
    }

    /**
     * Filter and validate selected eligible trees across evaluated LCRs.
     *
     * @param  array<int>  $lcrIds
     * @param  array<int, array<string, mixed>>  $evaluations
     * @param  array<int>|null  $explicitTreeIds
     * @return array<string, mixed>
     */
    protected function resolveSelectedAllocationsFromEvaluations(
        array $lcrIds,
        array $evaluations,
        ?array $explicitTreeIds
    ): array {
        $eligibleByTreeId = [];

        foreach ($lcrIds as $lcrId) {
            $eval = $evaluations[$lcrId] ?? null;
            if (! $eval || ! $eval['is_confirmed']) {
                $reason = ! empty($eval['ineligible_reasons'])
                    ? implode(' ', $eval['ineligible_reasons'])
                    : "LCR ID {$lcrId} belum berstatus CONFIRMED.";
                throw new InvalidArgumentException($reason);
            }

            if ($explicitTreeIds === null && ! $eval['is_ready']) {
                $reason = ! empty($eval['ineligible_reasons'])
                    ? implode(' ', $eval['ineligible_reasons'])
                    : "LCR ID {$lcrId} belum memiliki barcode siap oven.";
                throw new InvalidArgumentException($reason);
            }

            foreach (($eval['barcode_items'] ?? []) as $item) {
                $tId = (int) $item['tree_id'];
                if ($item['status'] === LcrOvenReadinessService::STATUS_ELIGIBLE) {
                    $eligibleByTreeId[$tId] = [
                        'lcr_id' => $lcrId,
                        'eval' => $eval,
                        'item' => $item,
                    ];
                }
            }
        }

        if ($explicitTreeIds !== null) {
            foreach ($explicitTreeIds as $treeId) {
                if (! isset($eligibleByTreeId[$treeId])) {
                    $blockerReason = null;
                    foreach ($lcrIds as $lcrId) {
                        foreach (($evaluations[$lcrId]['barcode_items'] ?? []) as $item) {
                            if ((int) $item['tree_id'] === $treeId) {
                                $blockerReason = "Barcode [{$item['barcode']}] tidak eligible ({$item['status']}): {$item['reason']}";
                                break 2;
                            }
                        }
                    }

                    throw new InvalidArgumentException(
                        $blockerReason ?? "Barcode ID {$treeId} tidak ditemukan dalam LCR terpilih atau tidak eligible."
                    );
                }
            }
            $selectedTreeIds = $explicitTreeIds;
        } else {
            $selectedTreeIds = array_keys($eligibleByTreeId);
            sort($selectedTreeIds, SORT_NUMERIC);
            if (empty($selectedTreeIds)) {
                throw new InvalidArgumentException('Tidak ada barcode yang eligible untuk dibuatkan dokumen Siap Oven.');
            }
        }

        $selectedSet = array_flip($selectedTreeIds);
        $selectedReports = [];
        $reportRows = [];
        $usedLcrIds = [];
        $allAllocations = [];
        $categoryAnomalies = [];
        $claimRows = [];
        $overallProcessDate = null;

        foreach ($lcrIds as $lcrId) {
            $eval = $evaluations[$lcrId];
            $report = $eval['report'];

            $lcrSelectedTrees = [];
            $lcrTanjek = 0;
            $lcrPcs = 0;
            $lcrLatestScan = null;

            foreach (($eval['barcode_items'] ?? []) as $item) {
                $tId = (int) $item['tree_id'];
                if (! isset($selectedSet[$tId])) {
                    continue;
                }

                $lcrSelectedTrees[] = $tId;
                $lcrTanjek++;
                $lcrPcs += (int) $item['usable_qty'];

                if (! empty($item['final_scan_at'])) {
                    $scanCarbon = $item['final_scan_at'] instanceof Carbon
                        ? $item['final_scan_at']
                        : Carbon::parse($item['final_scan_at'], self::TIMEZONE);
                    if ($lcrLatestScan === null || $scanCarbon->gt($lcrLatestScan)) {
                        $lcrLatestScan = $scanCarbon;
                    }
                }

                $claimRows[$tId] = [
                    'lost_wax_tree_id' => $tId,
                    'lcr_report_id' => $lcrId,
                ];
            }

            if (empty($lcrSelectedTrees)) {
                continue;
            }

            $usedLcrIds[] = $lcrId;
            $lcrProcessDate = $lcrLatestScan ? $lcrLatestScan->toDateString() : $eval['process_date'];
            if ($lcrProcessDate !== null && ($overallProcessDate === null || $lcrProcessDate > $overallProcessDate)) {
                $overallProcessDate = $lcrProcessDate;
            }

            $selectedReports[] = [
                'report_id' => $eval['report_id'],
                'report_number' => $eval['report_number'],
                'rack_label' => $eval['rack_label'],
                'entry_date' => $report->entry_date?->format('Y-m-d'),
                'process_date' => $lcrProcessDate,
                'active_count' => $eval['active_count'],
                'tanjek_count' => $lcrTanjek,
                'pcs_count' => $lcrPcs,
            ];

            $reportRows[] = [
                'lcr_report_id' => $lcrId,
                'lcr_report_number_snapshot' => $report->report_number,
                'rack_label_snapshot' => $report->rack_label_snapshot,
                'process_date_snapshot' => $lcrProcessDate,
                'tanjek_count' => $lcrTanjek,
                'pcs_count' => $lcrPcs,
            ];

            foreach (($eval['category_anomalies'] ?? []) as $anomaly) {
                if (isset($selectedSet[(int) $anomaly['tree_id']])) {
                    $categoryAnomalies[] = array_merge($anomaly, [
                        'report_number' => $eval['report_number'],
                    ]);
                }
            }

            foreach (($eval['allocations'] ?? []) as $alloc) {
                if (isset($selectedSet[(int) $alloc['lost_wax_tree_id']])) {
                    $allAllocations[] = array_merge($alloc, [
                        'process_date_snapshot' => $lcrProcessDate,
                    ]);
                }
            }
        }

        if (empty($allAllocations)) {
            throw new InvalidArgumentException('Tidak ada barcode eligible yang dipilih.');
        }

        return [
            'used_lcr_ids' => $usedLcrIds,
            'selected_tree_ids' => $selectedTreeIds,
            'selected_reports' => $selectedReports,
            'report_rows' => $reportRows,
            'allocations' => $allAllocations,
            'category_anomalies' => $categoryAnomalies,
            'claim_rows' => array_values($claimRows),
            'process_date' => $overallProcessDate,
        ];
    }

    /**
     * Build display data strictly from persisted immutable snapshot tables.
     *
     * @return array<string, mixed>
     */
    public function buildSnapshotDisplayData(LostWaxOvenBatch $batch): array
    {
        $batch->loadMissing(['reports', 'items', 'confirmer', 'canceller']);

        $rawItems = $batch->items->map(function (LostWaxOvenBatchItem $item) {
            return [
                'category' => $item->category,
                'lcr_report_number_snapshot' => $item->lcr_report_number_snapshot,
                'barcode' => $item->barcode,
                'production_code_snapshot' => $item->production_code_snapshot,
                'item_name_snapshot' => $item->item_name_snapshot,
                'aisi_snapshot' => $item->aisi_snapshot,
                'size_snapshot' => $item->size_snapshot,
                'tanjek_count' => $item->tanjek_count,
                'pcs_per_tanjek' => $item->pcs_per_tanjek,
                'total_pcs' => $item->total_pcs,
                'is_category_anomaly' => $item->is_category_anomaly,
                'anomaly_note' => $item->anomaly_note,
                'process_date_snapshot' => $item->process_date_snapshot?->format('Y-m-d'),
            ];
        })->all();

        $grouped = $this->groupItemsForDisplay($rawItems);

        return [
            'categories' => $grouped['categories'],
            'summary' => [
                'fitting_tanjek' => (int) $batch->fitting_tanjek,
                'fitting_pcs' => (int) $batch->fitting_pcs,
                'flange_ss_tanjek' => (int) $batch->flange_ss_tanjek,
                'flange_ss_pcs' => (int) $batch->flange_ss_pcs,
                'flange_besi_tanjek' => (int) $batch->flange_besi_tanjek,
                'flange_besi_pcs' => (int) $batch->flange_besi_pcs,
                'total_tanjek' => (int) $batch->total_tanjek,
                'total_pcs' => (int) $batch->total_pcs,
            ],
        ];
    }

    /**
     * Group allocation/snapshot rows into the three canonical categories for display.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{categories: array<string, array<string, mixed>>, summary: array<string, int>}
     */
    protected function groupItemsForDisplay(array $rows): array
    {
        $definitions = [
            LostWaxOvenBatchItem::CATEGORY_FITTING => 'FITTING',
            LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS => 'FLANGE STAINLESS STEEL',
            LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI => 'FLANGE BESI',
        ];

        $categories = [];
        foreach ($definitions as $key => $label) {
            $categories[$key] = [
                'key' => $key,
                'label' => $label,
                'rows' => [],
                'tanjek_total' => 0,
                'pcs_total' => 0,
            ];
        }

        $groupedBuckets = [];
        foreach ($rows as $row) {
            $cat = (string) ($row['category'] ?? LostWaxOvenBatchItem::CATEGORY_FITTING);
            if (! isset($categories[$cat])) {
                $cat = LostWaxOvenBatchItem::CATEGORY_FITTING;
            }

            $code = trim((string) ($row['production_code_snapshot'] ?? '-')) ?: '-';
            $item = trim((string) ($row['item_name_snapshot'] ?? '-')) ?: '-';
            $aisi = trim((string) ($row['aisi_snapshot'] ?? ''));
            $size = trim((string) ($row['size_snapshot'] ?? ''));
            $pcsPerTanjek = (int) ($row['pcs_per_tanjek'] ?? 0);
            $processDate = (string) ($row['process_date_snapshot'] ?? '');

            $bucketKey = "{$cat}|{$code}|{$item}|{$aisi}|{$size}|{$pcsPerTanjek}|{$processDate}";
            if (! isset($groupedBuckets[$bucketKey])) {
                $groupedBuckets[$bucketKey] = [
                    'category' => $cat,
                    'production_code' => $code,
                    'item_name' => $item,
                    'aisi' => $aisi !== '' ? $aisi : '-',
                    'size' => $size !== '' ? $size : '-',
                    'tanjek_count' => 0,
                    'pcs_per_tanjek' => $pcsPerTanjek,
                    'total_pcs' => 0,
                    'process_date' => $processDate !== '' ? $processDate : '-',
                    'has_anomaly' => false,
                    'anomaly_notes' => [],
                    'source_lcrs' => [],
                ];
            }

            $tanjek = (int) ($row['tanjek_count'] ?? 0);
            $pcs = (int) ($row['total_pcs'] ?? 0);

            $groupedBuckets[$bucketKey]['tanjek_count'] += $tanjek;
            $groupedBuckets[$bucketKey]['total_pcs'] += $pcs;

            if (! empty($row['is_category_anomaly'])) {
                $groupedBuckets[$bucketKey]['has_anomaly'] = true;
                if (! empty($row['anomaly_note'])) {
                    $groupedBuckets[$bucketKey]['anomaly_notes'][$row['anomaly_note']] = true;
                }
            }
            if (! empty($row['lcr_report_number_snapshot'])) {
                $groupedBuckets[$bucketKey]['source_lcrs'][$row['lcr_report_number_snapshot']] = true;
            }
        }

        foreach ($groupedBuckets as $bucket) {
            $cat = $bucket['category'];
            $bucket['anomaly_notes'] = array_keys($bucket['anomaly_notes']);
            $bucket['source_lcrs'] = array_keys($bucket['source_lcrs']);
            $categories[$cat]['rows'][] = $bucket;
            $categories[$cat]['tanjek_total'] += $bucket['tanjek_count'];
            $categories[$cat]['pcs_total'] += $bucket['total_pcs'];
        }

        $summary = [
            'fitting_tanjek' => $categories[LostWaxOvenBatchItem::CATEGORY_FITTING]['tanjek_total'],
            'fitting_pcs' => $categories[LostWaxOvenBatchItem::CATEGORY_FITTING]['pcs_total'],
            'flange_ss_tanjek' => $categories[LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS]['tanjek_total'],
            'flange_ss_pcs' => $categories[LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS]['pcs_total'],
            'flange_besi_tanjek' => $categories[LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI]['tanjek_total'],
            'flange_besi_pcs' => $categories[LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI]['pcs_total'],
            'total_tanjek' => $categories[LostWaxOvenBatchItem::CATEGORY_FITTING]['tanjek_total']
                + $categories[LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS]['tanjek_total']
                + $categories[LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI]['tanjek_total'],
            'total_pcs' => $categories[LostWaxOvenBatchItem::CATEGORY_FITTING]['pcs_total']
                + $categories[LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS]['pcs_total']
                + $categories[LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI]['pcs_total'],
        ];

        return [
            'categories' => $categories,
            'summary' => $summary,
        ];
    }

    /**
     * Compute unique-barcode oven completion progress and effective status for a collection of RFO batches.
     *
     * @param  iterable<int, LostWaxOvenBatch>  $batches
     * @return array<int, array{total_barcodes: int, completed_barcodes: int, effective_status: string}>
     */
    public function getBatchOvenProgressMap(iterable $batches): array
    {
        $batchList = collect($batches);
        if ($batchList->isEmpty()) {
            return [];
        }

        $batchIds = $batchList->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $uniqueItems = LostWaxOvenBatchItem::whereIn('batch_id', $batchIds)
            ->select(['batch_id', 'lost_wax_tree_id'])
            ->distinct()
            ->get();

        $treeIdsByBatch = [];
        $allTreeIds = [];

        foreach ($uniqueItems as $row) {
            $bId = (int) $row->batch_id;
            $tId = (int) $row->lost_wax_tree_id;
            if ($tId <= 0) {
                continue;
            }
            $treeIdsByBatch[$bId][$tId] = true;
            $allTreeIds[$tId] = true;
        }

        $completedTreeSet = [];
        if (! empty($allTreeIds)) {
            $completedIds = LostWaxScanEvent::whereIn('tree_id', array_keys($allTreeIds))
                ->where('stage', 'oven')
                ->where('result', 'success')
                ->whereDoesntHave('void')
                ->distinct()
                ->pluck('tree_id');

            foreach ($completedIds as $tid) {
                $completedTreeSet[(int) $tid] = true;
            }
        }

        $progressMap = [];
        foreach ($batchList as $batch) {
            $bId = (int) $batch->id;
            $batchTreeIds = array_keys($treeIdsByBatch[$bId] ?? []);
            $totalBarcodes = count($batchTreeIds);
            $completedBarcodes = 0;

            foreach ($batchTreeIds as $tid) {
                if (isset($completedTreeSet[$tid])) {
                    $completedBarcodes++;
                }
            }

            if ($batch->status === LostWaxOvenBatch::STATUS_CANCELLED) {
                $effectiveStatus = LostWaxOvenBatch::STATUS_CANCELLED;
            } elseif ($totalBarcodes > 0 && $completedBarcodes >= $totalBarcodes) {
                $effectiveStatus = 'COMPLETED';
            } else {
                $effectiveStatus = LostWaxOvenBatch::STATUS_CONFIRMED;
            }

            $progressMap[$bId] = [
                'total_barcodes' => $totalBarcodes,
                'completed_barcodes' => $completedBarcodes,
                'effective_status' => $effectiveStatus,
            ];
        }

        return $progressMap;
    }

    /**
     * Cancel a confirmed Oven Batch, keeping full history and releasing active LCR claims.
     */
    public function cancelBatch(LostWaxOvenBatch $batch, User $user, string $reason): LostWaxOvenBatch
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Alasan pembatalan dokumen Siap Oven wajib diisi.');
        }

        return DB::transaction(function () use ($batch, $user, $cleanReason) {
            $locked = LostWaxOvenBatch::whereKey($batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== LostWaxOvenBatch::STATUS_CONFIRMED) {
                throw new InvalidArgumentException("Dokumen {$locked->batch_number} sudah dibatalkan sebelumnya.");
            }

            $locked->update([
                'status' => LostWaxOvenBatch::STATUS_CANCELLED,
                'cancelled_by' => $user->id,
                'cancelled_at' => Carbon::now(self::TIMEZONE),
                'cancel_reason' => $cleanReason,
            ]);

            $reports = LostWaxOvenBatchReport::where('batch_id', $locked->id)
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            foreach ($reports as $rep) {
                $rep->update(['active_lcr_report_id' => null]);
            }

            $now = Carbon::now(self::TIMEZONE);
            if ($locked->current_revision_id) {
                $rev = LostWaxOvenBatchRevision::whereKey($locked->current_revision_id)->lockForUpdate()->first();
                if ($rev && $rev->status === LostWaxOvenBatchRevision::STATUS_CONFIRMED) {
                    $rev->update([
                        'status' => LostWaxOvenBatchRevision::STATUS_CANCELLED,
                        'cancelled_by' => $user->id,
                        'cancelled_at' => $now,
                        'cancel_reason' => $cleanReason,
                    ]);
                }
            }

            $activeClaims = LostWaxOvenBatchTreeClaim::where('batch_id', $locked->id)
                ->where('claim_status', LostWaxOvenBatchTreeClaim::STATUS_ACTIVE)
                ->orderBy('lost_wax_tree_id', 'asc')
                ->lockForUpdate()
                ->get();

            foreach ($activeClaims as $claim) {
                $claim->update([
                    'claim_status' => LostWaxOvenBatchTreeClaim::STATUS_RELEASED,
                    'released_in_revision_id' => $locked->current_revision_id,
                    'released_by' => $user->id,
                    'released_at' => $now,
                    'release_reason' => $cleanReason,
                ]);
            }

            return $locked->load(['reports', 'items']);
        });
    }

    /**
     * @param  array<int>  $lcrIds
     * @param  array<int>|null  $explicitTreeIds
     */
    protected function validateIdempotencyPayload(
        LostWaxOvenBatch $existing,
        array $lcrIds,
        ?string $cleanNotes,
        ?array $explicitTreeIds = null
    ): LostWaxOvenBatch {
        $existingIds = $existing->reports->pluck('lcr_report_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $existingNotes = $existing->notes !== null && trim($existing->notes) !== '' ? trim($existing->notes) : null;

        if ($existingIds !== $lcrIds || $existingNotes !== $cleanNotes) {
            throw new InvalidArgumentException(
                "Idempotency key sudah digunakan untuk kombinasi LCR atau catatan yang berbeda ({$existing->batch_number})."
            );
        }

        if ($explicitTreeIds !== null) {
            $existingTreeIds = $existing->items->pluck('lost_wax_tree_id')->map(fn ($v) => (int) $v)->unique()->sort()->values()->all();
            if ($existingTreeIds !== $explicitTreeIds) {
                throw new InvalidArgumentException(
                    "Idempotency key sudah digunakan untuk kombinasi barcode yang berbeda ({$existing->batch_number})."
                );
            }
        }

        return $existing;
    }

    protected function generateNextBatchNumber(string $dateStr): string
    {
        $prefix = 'RFO-'.str_replace('-', '', $dateStr).'-';
        $latest = LostWaxOvenBatch::where('batch_number', 'like', $prefix.'%')
            ->orderByDesc('batch_number')
            ->lockForUpdate()
            ->value('batch_number');

        $nextSeq = 1;
        if ($latest) {
            $suffix = (int) substr($latest, strlen($prefix));
            $nextSeq = $suffix + 1;
        }

        return $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    public static function isBatchNumberCollision(QueryException $e): bool
    {
        return self::isUniqueConstraintQueryException($e)
            && str_contains(strtolower($e->getMessage()), 'batch_number');
    }

    public static function isIdempotencyCollision(QueryException $e): bool
    {
        $msg = strtolower($e->getMessage());

        return self::isUniqueConstraintQueryException($e)
            && (str_contains($msg, 'idempotency_key') || str_contains($msg, 'uk_lw_ob_idempotency'));
    }

    public static function isActiveLcrCollision(QueryException $e): bool
    {
        $msg = strtolower($e->getMessage());

        return self::isUniqueConstraintQueryException($e)
            && (str_contains($msg, 'active_lcr_report_id') || str_contains($msg, 'uk_lw_obr_active_lcr'));
    }

    public static function isActiveTreeClaimCollision(QueryException $e): bool
    {
        $msg = strtolower($e->getMessage());

        return self::isUniqueConstraintQueryException($e)
            && (str_contains($msg, 'active_tree_key') || str_contains($msg, 'uk_lw_obtc_active_tree'));
    }

    protected static function isUniqueConstraintQueryException(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19
            || str_contains($message, 'duplicate entry')
            || str_contains($message, 'unique constraint failed');
    }

    /**
     * Build category weight summary (Finished & Bruto) for Oven Batch print,
     * aligned with the existing summary categories and Lost Wax Weight Calculator V1.
     *
     * @return array<string, mixed>
     */
    public function buildPrintWeightSummary(LostWaxOvenBatch $batch): array
    {
        $batch->loadMissing(['items.tree.printOrderLine.productionPlan']);

        $v1BrutoFactors = [
            'FLANGE_STAINLESS' => 1.20,
            'FLANGE_BESI' => 1.20,
            'FITTING_STAINLESS' => 1.45,
        ];

        $categoryDefs = [
            LostWaxOvenBatchItem::CATEGORY_FITTING => 'FITTING',
            LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS => 'FL SS',
            LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI => 'FL BESI',
        ];

        $planIds = $batch->items->pluck('production_plan_id')->filter()->unique()->values()->all();
        $lineIds = $batch->items->pluck('print_order_line_id')->filter()->unique()->values()->all();

        $plansById = ! empty($planIds)
            ? ProductionPlan::whereIn('id', $planIds)->get()->keyBy('id')
            : collect();

        $linesById = ! empty($lineIds)
            ? LostWaxPrintOrderLine::with('productionPlan')
                ->whereIn('id', $lineIds)
                ->get()
                ->keyBy('id')
            : collect();

        $buckets = [];
        foreach ($categoryDefs as $catKey => $label) {
            $buckets[$catKey] = [
                'key' => $catKey,
                'label' => $label,
                'item_count' => 0,
                'valid_item_count' => 0,
                'tanjek' => 0,
                'pcs' => 0,
                'total_berat_jadi' => 0.0,
                'total_bruto' => 0.0,
            ];
        }

        $unknownCount = 0;
        $missingWeightCount = 0;
        $invalidWeightCount = 0;
        $problematicCount = 0;

        foreach ($batch->items as $item) {
            $catKey = (string) ($item->category ?? LostWaxOvenBatchItem::CATEGORY_FITTING);
            if (! isset($buckets[$catKey])) {
                $catKey = LostWaxOvenBatchItem::CATEGORY_FITTING;
            }

            $tanjek = (int) $item->tanjek_count;
            $pcs = max(0, (int) $item->total_pcs);

            $buckets[$catKey]['item_count']++;
            $buckets[$catKey]['tanjek'] += $tanjek;
            $buckets[$catKey]['pcs'] += $pcs;

            $plan = $item->production_plan_id ? $plansById->get($item->production_plan_id) : null;
            if (! $plan && $item->print_order_line_id) {
                $plan = $linesById->get($item->print_order_line_id)?->productionPlan;
            }
            if (! $plan) {
                $plan = $item->tree?->printOrderLine?->productionPlan;
            }

            $rawScope = strtoupper(trim((string) ($plan?->product_scope ?? '')));
            $scopeKey = isset($v1BrutoFactors[$rawScope]) ? $rawScope : 'UNKNOWN';

            $rawWeight = $plan?->weight;
            $hasWeight = $rawWeight !== null && $rawWeight !== '';
            $unitWeight = $hasWeight ? (float) $rawWeight : null;
            $weightValid = $hasWeight && $unitWeight > 0;

            if ($scopeKey === 'UNKNOWN') {
                $unknownCount++;
            }
            if (! $hasWeight) {
                $missingWeightCount++;
            } elseif (! $weightValid) {
                $invalidWeightCount++;
            }

            if ($scopeKey !== 'UNKNOWN' && $weightValid) {
                $beratJadi = $pcs * $unitWeight;
                $bruto = $beratJadi * $v1BrutoFactors[$scopeKey];

                $buckets[$catKey]['total_berat_jadi'] += $beratJadi;
                $buckets[$catKey]['total_bruto'] += $bruto;
                $buckets[$catKey]['valid_item_count']++;
            } else {
                $problematicCount++;
            }
        }

        $rows = [];
        $totalTanjek = 0;
        $totalPcs = 0;
        $totalBeratJadi = 0.0;
        $totalBruto = 0.0;

        foreach ($buckets as $bucket) {
            if ($bucket['item_count'] === 0) {
                continue;
            }

            $rows[] = $bucket;
            $totalTanjek += $bucket['tanjek'];
            $totalPcs += $bucket['pcs'];
            $totalBeratJadi += $bucket['total_berat_jadi'];
            $totalBruto += $bucket['total_bruto'];
        }

        $reasons = [];
        if ($unknownCount > 0) {
            $reasons[] = "{$unknownCount} UNKNOWN";
        }
        if ($missingWeightCount > 0) {
            $reasons[] = "{$missingWeightCount} BERAT TIDAK TERSEDIA";
        }
        if ($invalidWeightCount > 0) {
            $reasons[] = "{$invalidWeightCount} BERAT TIDAK VALID";
        }

        return [
            'rows' => $rows,
            'totals' => [
                'total_tanjek' => $totalTanjek,
                'total_pcs' => $totalPcs,
                'total_berat_jadi' => $totalBeratJadi,
                'total_bruto' => $totalBruto,
            ],
            'is_incomplete' => $problematicCount > 0,
            'problematic_count' => $problematicCount,
            'unknown_count' => $unknownCount,
            'missing_weight_count' => $missingWeightCount,
            'invalid_weight_count' => $invalidWeightCount,
            'incomplete_reasons' => $reasons,
        ];
    }
}
