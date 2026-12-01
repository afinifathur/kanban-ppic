<?php

namespace App\Console\Commands;

use App\Models\FittingItem;
use App\Services\Integration\MasterDataHeatNumberPublisher;
use Illuminate\Console\Command;
use Throwable;

class SyncFittingHeatNumbersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'kanban:sync-fitting-heat-numbers
                            {--date= : Filter by cast_date (YYYY-MM-DD)}
                            {--heat= : Filter by specific heat_number}
                            {--pfktr= : Filter by specific traveler_number (PFKTR)}
                            {--limit=0 : Maximum records to process (0 = all ACTIVE records)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize ACTIVE Fitting PFKTR items from Kanban PPIC to Master Data KPI (md_heat_numbers)';

    /**
     * Execute the console command.
     */
    public function handle(MasterDataHeatNumberPublisher $publisher): int
    {
        $date = $this->option('date');
        $heat = $this->option('heat');
        $pfktr = $this->option('pfktr');
        $limit = (int) $this->option('limit');

        $this->info('Starting Fitting PFKTR synchronization to Master Data KPI...');

        $query = FittingItem::with([
            'allocations.productionPlan',
            'productionPlan',
            'lostWaxKitir',
            'transfer',
        ])
            ->where('status', FittingItem::STATUS_ACTIVE)
            ->whereNotNull('traveler_number')
            ->where('traveler_number', 'like', 'PFKTR%')
            ->orderBy('id', 'asc');

        if ($date) {
            $query->whereDate('cast_date', $date);
            $this->line("Filtering by cast_date: <comment>{$date}</comment>");
        }

        if ($heat) {
            $query->where('heat_number', trim($heat));
            $this->line("Filtering by heat_number: <comment>{$heat}</comment>");
        }

        if ($pfktr) {
            $query->where('traveler_number', strtoupper(trim($pfktr)));
            $this->line("Filtering by traveler_number: <comment>{$pfktr}</comment>");
        }

        if ($limit > 0) {
            $query->limit($limit);
            $this->line("Applying limit: <comment>{$limit}</comment>");
        }

        $items = $query->get();

        if ($items->isEmpty()) {
            $this->warn('No matching ACTIVE Fitting PFKTR records found.');

            return 0;
        }

        $this->info("Found {$items->count()} ACTIVE Fitting PFKTR item(s) to synchronize.");

        $tableRows = [];
        $totalSynced = 0;
        $totalSkipped = 0;
        $totalFailed = 0;

        $progressBar = $this->output->createProgressBar($items->count());
        $progressBar->start();

        foreach ($items as $item) {
            try {
                $syncResult = $publisher->publishFittingItem($item);

                if ($syncResult['success']) {
                    $totalSynced += $syncResult['synced_count'];
                    $totalSkipped += $syncResult['skipped_count'];

                    if (! empty($syncResult['payloads'])) {
                        foreach ($syncResult['payloads'] as $p) {
                            $tableRows[] = [
                                $p['traveler_number'] ?? $item->traveler_number,
                                $p['heat_number'],
                                $p['item_code'] ?? 'NULL',
                                $p['cor_qty'],
                                $p['kode_produksi'] ?? '-',
                                '<info>SYNCED</info>',
                                '-',
                            ];
                        }
                    } else {
                        $tableRows[] = [
                            $item->traveler_number,
                            $item->heat_number,
                            $item->item_code ?? 'NULL',
                            $item->qty_transferred,
                            $item->production_code ?? '-',
                            '<comment>SKIPPED</comment>',
                            'Incomplete or non-active PFKTR data',
                        ];
                    }
                } else {
                    $totalFailed++;
                    $tableRows[] = [
                        $item->traveler_number,
                        $item->heat_number,
                        '-',
                        '-',
                        '-',
                        '<error>FAILED</error>',
                        implode(', ', $syncResult['errors']),
                    ];
                }
            } catch (Throwable $e) {
                $totalFailed++;
                $tableRows[] = [
                    $item->traveler_number,
                    $item->heat_number,
                    '-',
                    '-',
                    '-',
                    '<error>ERROR</error>',
                    $e->getMessage(),
                ];
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->table(
            ['PFKTR', 'Heat Number', 'Item Code', 'Qty Transfer', 'Kode Produksi', 'Status', 'Message'],
            $tableRows
        );

        $this->info("Synchronization Complete! Synced: {$totalSynced} | Skipped: {$totalSkipped} | Failed: {$totalFailed}");

        return $totalFailed > 0 ? 1 : 0;
    }
}
