<?php

namespace App\Services\LostWax;

use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxOvenBatchItem;
use App\Models\LostWaxOvenBatchReport;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class LcrOvenReadinessService
{
    /**
     * Evaluate oven readiness for one or more Layer Control Reports without N+1 queries.
     *
     * @param  array<int>|Collection<int, int|LostWaxLayerControlReport>  $reportsOrIds
     * @return array<int, array<string, mixed>> Keyed by report ID
     */
    public function evaluateReports(array|Collection $reportsOrIds): array
    {
        $ids = collect($reportsOrIds)
            ->map(fn ($r) => $r instanceof LostWaxLayerControlReport ? (int) $r->id : (int) $r)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return [];
        }

        $reports = LostWaxLayerControlReport::with([
            'items.tree.defects',
            'items.tree.activeHistoricalCutoffTree',
            'items.tree.workOrder',
            'items.tree.printOrderLine.productionPlan',
            'items.tree.allocations.printOrderLine.productionPlan',
            'items.tree.scanEvents' => function ($q) {
                $q->whereIn('stage', ['layer_6', 'layer_7', 'oven'])
                    ->where('result', 'success')
                    ->whereDoesntHave('void')
                    ->orderByDesc('scanned_at')
                    ->orderByDesc('id');
            },
        ])
            ->whereIn('id', $ids)
            ->orderBy('id', 'asc')
            ->get()
            ->keyBy('id');

        $claimedMap = LostWaxOvenBatchReport::with('batch')
            ->whereIn('active_lcr_report_id', $ids)
            ->get()
            ->keyBy('active_lcr_report_id');

        $results = [];
        foreach ($ids as $id) {
            $report = $reports->get($id);
            if ($report) {
                $results[$id] = $this->evaluateSingleReport($report, $claimedMap->get($id));
            }
        }

        return $results;
    }

    /**
     * Evaluate a single pre-loaded Layer Control Report.
     *
     * @return array<string, mixed>
     */
    public function evaluateSingleReport(
        LostWaxLayerControlReport $report,
        ?LostWaxOvenBatchReport $activeClaim = null
    ): array {
        $tz = config('app.timezone', 'Asia/Jakarta');

        $activeCount = 0;
        $readyCount = 0;
        $blockingItems = [];
        $excludedItems = [];
        $categoryAnomalies = [];
        $readyAllocations = [];
        $latestFinalScanAt = null;
        $totalReadyTanjek = 0;
        $totalReadyPcs = 0;

        foreach ($report->items as $lcrItem) {
            $tree = $lcrItem->tree;
            if (! $tree) {
                $blockingItems[] = [
                    'tree_id' => (int) $lcrItem->lost_wax_tree_id,
                    'barcode' => $lcrItem->barcode,
                    'current_stage' => 'missing',
                    'reason' => 'Data pohon tidak ditemukan.',
                ];
                $activeCount++;

                continue;
            }

            $statusLower = strtolower(trim((string) ($tree->status ?? 'generated')));
            $isCutoff = ($statusLower === 'historical_cutoff' || $tree->activeHistoricalCutoffTree !== null);
            $usableQty = (int) $tree->usable_quantity;

            if ($statusLower === 'cancelled') {
                $excludedItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => 'cancelled',
                ];

                continue;
            }

            if ($isCutoff) {
                $excludedItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => 'historical_cutoff',
                ];

                continue;
            }

            if ($usableQty <= 0) {
                $excludedItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => 'usable_quantity_zero',
                ];

                continue;
            }

            $activeCount++;

            // Canonical ReadyForOvenService criteria
            $hasActiveOven = $tree->current_stage === 'oven'
                || $tree->scanEvents->where('stage', 'oven')->where('result', 'success')->isNotEmpty();

            if ($hasActiveOven) {
                $stageKey = strtolower(trim((string) ($tree->current_stage ?? '')));
                $reason = match ($stageKey) {
                    'oven' => 'Sudah masuk tahap oven, belum mencapai Siap Cor.',
                    'siap_cor' => 'Sudah selesai oven dan mencapai tahap Siap Cor.',
                    'completed' => 'Proses produksi sudah selesai.',
                    'hasil_cor' => 'Sudah masuk tahap hasil cor.',
                    default => 'Sudah memiliki riwayat oven berhasil.',
                };

                $blockingItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'current_stage' => $tree->current_stage ?? 'oven',
                    'reason' => $reason,
                ];

                continue;
            }

            $requiresLayer7 = (bool) ($tree->require_layer_7 || ($tree->workOrder && $tree->workOrder->require_layer_7));

            if ($tree->current_stage === 'layer_7') {
                $finalStage = 'layer_7';
            } elseif ($tree->current_stage === 'layer_6' && ! $requiresLayer7) {
                $finalStage = 'layer_6';
            } else {
                $blockingItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'current_stage' => $tree->current_stage ?? 'sebelum_scan',
                    'reason' => $requiresLayer7
                        ? 'Belum mencapai Layer 7 (tahap saat ini: '.($tree->current_stage ?? '-').').'
                        : 'Belum mencapai Layer 6 (tahap saat ini: '.($tree->current_stage ?? '-').').',
                ];

                continue;
            }

            $finalStageEvent = $tree->scanEvents
                ->where('stage', $finalStage)
                ->where('result', 'success')
                ->sort(function ($a, $b) {
                    $cmp = strcmp((string) $b->scanned_at, (string) $a->scanned_at);

                    return $cmp !== 0 ? $cmp : ($b->id <=> $a->id);
                })
                ->first();

            if (! $finalStageEvent) {
                $blockingItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'current_stage' => $tree->current_stage,
                    'reason' => "Scan {$finalStage} yang valid tidak ditemukan atau sudah di-void.",
                ];

                continue;
            }

            $readyCount++;
            $totalReadyTanjek++;
            $totalReadyPcs += $usableQty;

            $scannedAt = $finalStageEvent->scanned_at instanceof Carbon
                ? $finalStageEvent->scanned_at->copy()->setTimezone($tz)
                : Carbon::parse($finalStageEvent->scanned_at, $tz);

            if ($latestFinalScanAt === null || $scannedAt->gt($latestFinalScanAt)) {
                $latestFinalScanAt = $scannedAt;
            }

            $resolved = $this->resolveTreeAllocationsForBatch($tree, $usableQty, $scannedAt);
            if ($resolved['is_anomaly']) {
                $categoryAnomalies[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'note' => $resolved['anomaly_note'],
                ];
            }

            foreach ($resolved['rows'] as $row) {
                $row['lcr_report_id'] = (int) $report->id;
                $row['lcr_report_number_snapshot'] = $report->report_number;
                $readyAllocations[] = $row;
            }
        }

        $isConfirmed = $report->status === LostWaxLayerControlReport::STATUS_CONFIRMED;
        $isClaimed = $activeClaim !== null;
        $hasActiveTrees = $activeCount > 0;
        $allActiveReady = $hasActiveTrees && empty($blockingItems);
        $isReady = $isConfirmed && ! $isClaimed && $allActiveReady;

        $ineligibleReasons = [];
        if (! $isConfirmed) {
            $ineligibleReasons[] = "LCR {$report->report_number} belum berstatus CONFIRMED.";
        }
        if ($isClaimed) {
            $batchNum = $activeClaim->batch?->batch_number ?? ('ID '.$activeClaim->batch_id);
            $ineligibleReasons[] = "LCR {$report->report_number} sudah tergabung dalam dokumen Siap Oven aktif ({$batchNum}).";
        }
        if (! $hasActiveTrees) {
            $ineligibleReasons[] = "LCR {$report->report_number} tidak memiliki barcode aktif (seluruhnya cancelled/cutoff/afkir).";
        } elseif (! empty($blockingItems)) {
            $ineligibleReasons[] = "LCR {$report->report_number} masih memiliki ".count($blockingItems).' barcode yang belum siap oven.';
        }

        $processDate = $latestFinalScanAt ? $latestFinalScanAt->toDateString() : null;

        return [
            'report' => $report,
            'report_id' => (int) $report->id,
            'report_number' => $report->report_number,
            'rack_label' => $report->rack_label_snapshot,
            'is_confirmed' => $isConfirmed,
            'is_claimed' => $isClaimed,
            'claimed_batch_number' => $activeClaim?->batch?->batch_number,
            'is_ready' => $isReady,
            'ineligible_reasons' => $ineligibleReasons,
            'active_count' => $activeCount,
            'ready_count' => $readyCount,
            'blocking_items' => $blockingItems,
            'excluded_items' => $excludedItems,
            'category_anomalies' => $categoryAnomalies,
            'tanjek_count' => $totalReadyTanjek,
            'pcs_count' => $totalReadyPcs,
            'process_date' => $processDate,
            'latest_final_scan_at' => $latestFinalScanAt,
            'allocations' => $readyAllocations,
        ];
    }

    /**
     * Resolve category and distribute usable_quantity proportionally across allocations,
     * forcing cross-category anomaly trees into FITTING without splitting physical tanjek.
     *
     * @return array{is_anomaly: bool, anomaly_note: ?string, rows: array<int, array<string, mixed>>}
     */
    protected function resolveTreeAllocationsForBatch(LostWaxTree $tree, int $usableQty, Carbon $scannedAt): array
    {
        $allocations = $tree->allocations;

        if ($allocations->isNotEmpty()) {
            $grouped = $allocations->groupBy(function ($alloc) {
                $line = $alloc->printOrderLine;
                $plan = $line?->productionPlan;
                $code = trim((string) ($plan?->code ?? $line?->code ?? '-'));
                $item = trim((string) ($plan?->item_name ?? $line?->item_name ?? '-'));
                $aisi = trim((string) ($line?->aisi ?? $plan?->aisi ?? ''));
                $size = trim((string) ($line?->size ?? $plan?->size ?? ''));
                $planId = (int) ($plan?->id ?? 0);

                return "{$planId}|{$code}|{$item}|{$aisi}|{$size}";
            });

            $totalAllocated = (int) $allocations->sum('allocated_qty');
            $groupCount = $grouped->count();
            $accumulated = 0;
            $idx = 0;
            $rawRows = [];
            $distinctCategories = [];

            foreach ($grouped as $groupAllocs) {
                $idx++;
                $firstAlloc = $groupAllocs->first();
                $line = $firstAlloc->printOrderLine;
                $plan = $line?->productionPlan;

                $category = $this->resolveCategory($plan, $tree);
                $distinctCategories[$category] = true;

                $groupGross = (int) $groupAllocs->sum('allocated_qty');
                if ($idx === $groupCount || $totalAllocated <= 0) {
                    $groupUsable = max(0, $usableQty - $accumulated);
                } else {
                    $groupUsable = (int) round($usableQty * ($groupGross / $totalAllocated));
                    $accumulated += $groupUsable;
                }

                $rawRows[] = [
                    'category' => $category,
                    'lost_wax_tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'production_plan_id' => $plan?->id ? (int) $plan->id : null,
                    'print_order_line_id' => $firstAlloc->lost_wax_print_order_line_id ? (int) $firstAlloc->lost_wax_print_order_line_id : null,
                    'production_code_snapshot' => trim((string) ($plan?->code ?? $line?->code ?? '-')) ?: '-',
                    'item_name_snapshot' => trim((string) ($plan?->item_name ?? $line?->item_name ?? '-')) ?: '-',
                    'aisi_snapshot' => $line?->aisi ?? $plan?->aisi,
                    'size_snapshot' => $line?->size ?? $plan?->size,
                    'tanjek_count' => $idx === 1 ? 1 : 0,
                    'pcs_per_tanjek' => $usableQty,
                    'total_pcs' => $groupUsable,
                    'final_scan_at' => $scannedAt,
                ];
            }

            $isAnomaly = count($distinctCategories) > 1;
            $anomalyNote = null;
            if ($isAnomaly) {
                $catsList = implode(', ', array_keys($distinctCategories));
                $anomalyNote = "Anomali lintas kategori ({$catsList}) pada barcode [{$tree->barcode}] dipaksakan ke FITTING.";
                foreach ($rawRows as &$row) {
                    $row['category'] = LostWaxOvenBatchItem::CATEGORY_FITTING;
                    $row['is_category_anomaly'] = true;
                    $row['anomaly_note'] = $anomalyNote;
                }
                unset($row);
            } else {
                foreach ($rawRows as &$row) {
                    $row['is_category_anomaly'] = false;
                    $row['anomaly_note'] = null;
                }
                unset($row);
            }

            return [
                'is_anomaly' => $isAnomaly,
                'anomaly_note' => $anomalyNote,
                'rows' => $rawRows,
            ];
        }

        // Single allocation / legacy tree
        $plan = $tree->printOrderLine?->productionPlan;
        $category = $this->resolveCategory($plan, $tree);

        return [
            'is_anomaly' => false,
            'anomaly_note' => null,
            'rows' => [
                [
                    'category' => $category,
                    'lost_wax_tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'production_plan_id' => $plan?->id ? (int) $plan->id : null,
                    'print_order_line_id' => $tree->lost_wax_print_order_line_id ? (int) $tree->lost_wax_print_order_line_id : null,
                    'production_code_snapshot' => trim((string) ($tree->getSourceCode() ?? '-')) ?: '-',
                    'item_name_snapshot' => trim((string) ($tree->getSourceProduct() ?? '-')) ?: '-',
                    'aisi_snapshot' => $tree->getSourceAisi(),
                    'size_snapshot' => $tree->getSourceSize(),
                    'tanjek_count' => 1,
                    'pcs_per_tanjek' => $usableQty,
                    'total_pcs' => $usableQty,
                    'is_category_anomaly' => false,
                    'anomaly_note' => null,
                    'final_scan_at' => $scannedAt,
                ],
            ],
        ];
    }

    /**
     * Resolve category strictly from ProductionPlan.product_scope, falling back to family_code.
     */
    public function resolveCategory(?ProductionPlan $plan, LostWaxTree $tree): string
    {
        $scope = strtoupper(trim((string) ($plan?->product_scope ?? '')));

        if ($scope === 'FITTING_STAINLESS' || str_contains($scope, 'FITTING')) {
            return LostWaxOvenBatchItem::CATEGORY_FITTING;
        }
        if ($scope === 'FLANGE_STAINLESS') {
            return LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS;
        }
        if ($scope === 'FLANGE_BESI') {
            return LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI;
        }

        $familyCode = trim((string) ($tree->family_code ?? $tree->workOrder?->family_code ?? ''));
        if (in_array($familyCode, ['1', '2'], true)) {
            return LostWaxOvenBatchItem::CATEGORY_FITTING;
        }
        if (in_array($familyCode, ['3', '4'], true)) {
            return LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS;
        }
        if ($familyCode === '6') {
            return LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI;
        }

        throw new InvalidArgumentException("Kategori produk untuk barcode [{$tree->barcode}] tidak dapat diklasifikasikan.");
    }
}
