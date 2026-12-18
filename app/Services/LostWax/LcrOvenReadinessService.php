<?php

namespace App\Services\LostWax;

use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxOvenBatchItem;
use App\Models\LostWaxOvenBatchReport;
use App\Models\LostWaxOvenBatchTreeClaim;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class LcrOvenReadinessService
{
    public const STATUS_ELIGIBLE = 'ELIGIBLE';

    public const STATUS_WAITING_COATING = 'WAITING_COATING';

    public const STATUS_CLAIMED = 'CLAIMED';

    public const STATUS_PAST_OVEN = 'PAST_OVEN';

    public const STATUS_EXCEPTION = 'EXCEPTION';

    /**
     * Evaluate oven readiness per barcode (lost_wax_tree_id) for one or more Layer Control Reports without N+1 queries.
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
            'items.tree.workOrder.itemReference',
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

        $allTreeIds = $reports
            ->flatMap(fn ($r) => $r->items->pluck('lost_wax_tree_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $activeClaimsByTreeId = empty($allTreeIds)
            ? collect()
            : LostWaxOvenBatchTreeClaim::with('batch')
                ->whereIn('lost_wax_tree_id', $allTreeIds)
                ->where('claim_status', LostWaxOvenBatchTreeClaim::STATUS_ACTIVE)
                ->get()
                ->keyBy('lost_wax_tree_id');

        $claimedMap = LostWaxOvenBatchReport::with('batch')
            ->whereIn('active_lcr_report_id', $ids)
            ->get()
            ->keyBy('active_lcr_report_id');

        $results = [];
        foreach ($ids as $id) {
            $report = $reports->get($id);
            if ($report) {
                $results[$id] = $this->evaluateSingleReport($report, $claimedMap->get($id), $activeClaimsByTreeId);
            }
        }

        return $results;
    }

    /**
     * Evaluate a single pre-loaded Layer Control Report with per-barcode classification.
     *
     * @param  Collection<int, LostWaxOvenBatchTreeClaim>|null  $activeClaimsByTreeId
     * @return array<string, mixed>
     */
    public function evaluateSingleReport(
        LostWaxLayerControlReport $report,
        ?LostWaxOvenBatchReport $activeClaim = null,
        ?Collection $activeClaimsByTreeId = null
    ): array {
        $tz = config('app.timezone', 'Asia/Jakarta');

        $activeCount = 0;
        $readyCount = 0;
        $anyActiveClaimCount = 0;
        $blockingItems = [];
        $excludedItems = [];
        $barcodeItems = [];
        $eligibleTreeIds = [];
        $categoryAnomalies = [];
        $readyAllocations = [];
        $latestFinalScanAt = null;
        $totalReadyTanjek = 0;
        $totalReadyPcs = 0;

        $statusCounts = [
            self::STATUS_ELIGIBLE => 0,
            self::STATUS_WAITING_COATING => 0,
            self::STATUS_CLAIMED => 0,
            self::STATUS_PAST_OVEN => 0,
            self::STATUS_EXCEPTION => 0,
        ];

        $claimsMap = $activeClaimsByTreeId ?? collect();

        foreach ($report->items as $lcrItem) {
            $tree = $lcrItem->tree;
            if (! $tree) {
                $statusCounts[self::STATUS_EXCEPTION]++;
                $reason = 'Data pohon tidak ditemukan.';
                $itemName = $this->resolveDisplayItemName($lcrItem);
                $blockingItems[] = [
                    'tree_id' => (int) $lcrItem->lost_wax_tree_id,
                    'barcode' => $lcrItem->barcode,
                    'item_name' => $itemName,
                    'current_stage' => 'missing',
                    'status' => self::STATUS_EXCEPTION,
                    'reason' => $reason,
                ];
                $barcodeItems[] = [
                    'tree_id' => (int) $lcrItem->lost_wax_tree_id,
                    'barcode' => $lcrItem->barcode,
                    'status' => self::STATUS_EXCEPTION,
                    'reason' => $reason,
                    'production_code' => $lcrItem->production_code_snapshot ?? '-',
                    'item_name' => $itemName,
                    'aisi' => $lcrItem->aisi_snapshot ?? '-',
                    'size' => $lcrItem->size_snapshot ?? '-',
                    'usable_qty' => 0,
                    'current_stage' => 'missing',
                    'claimed_batch_number' => null,
                    'allocations' => [],
                    'final_scan_at' => null,
                ];
                $activeCount++;

                continue;
            }

            $statusLower = strtolower(trim((string) ($tree->status ?? 'generated')));
            $isCutoff = ($statusLower === 'historical_cutoff' || $tree->activeHistoricalCutoffTree !== null);
            $usableQty = (int) $tree->usable_quantity;

            if ($statusLower === 'cancelled' || $isCutoff || $usableQty <= 0) {
                $statusCounts[self::STATUS_EXCEPTION]++;
                $exReason = $statusLower === 'cancelled'
                    ? 'cancelled'
                    : ($isCutoff ? 'historical_cutoff' : 'usable_quantity_zero');
                $excludedItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'reason' => $exReason,
                ];
                $barcodeItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'status' => self::STATUS_EXCEPTION,
                    'reason' => $exReason,
                    'production_code' => $lcrItem->production_code_snapshot ?? $tree->getSourceCode() ?? '-',
                    'item_name' => $this->resolveDisplayItemName($lcrItem, $tree),
                    'aisi' => $lcrItem->aisi_snapshot ?? $tree->getSourceAisi() ?? '-',
                    'size' => $lcrItem->size_snapshot ?? $tree->getSourceSize() ?? '-',
                    'usable_qty' => $usableQty,
                    'current_stage' => $tree->current_stage ?? '-',
                    'claimed_batch_number' => null,
                    'allocations' => [],
                    'final_scan_at' => null,
                ];

                continue;
            }

            $activeCount++;

            $treeClaim = $claimsMap->get((int) $tree->id);
            if ($treeClaim) {
                $anyActiveClaimCount++;
            }

            // 1. Check PAST_OVEN (never becomes ELIGIBLE even without a claim)
            $stageLower = strtolower(trim((string) ($tree->current_stage ?? '')));
            $hasActiveOven = in_array($stageLower, ['oven', 'siap_cor', 'hasil_cor', 'completed'], true)
                || $tree->scanEvents->where('stage', 'oven')->where('result', 'success')->isNotEmpty();

            if ($hasActiveOven) {
                $statusCounts[self::STATUS_PAST_OVEN]++;
                $reason = match ($stageLower) {
                    'oven' => 'Sudah masuk tahap oven, belum mencapai Siap Cor.',
                    'siap_cor' => 'Sudah selesai oven dan mencapai tahap Siap Cor.',
                    'completed' => 'Proses produksi sudah selesai.',
                    'hasil_cor' => 'Sudah masuk tahap hasil cor.',
                    default => 'Sudah memiliki riwayat oven berhasil.',
                };

                $itemName = $this->resolveDisplayItemName($lcrItem, $tree);
                $blockingItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'item_name' => $itemName,
                    'current_stage' => $tree->current_stage ?? 'oven',
                    'status' => self::STATUS_PAST_OVEN,
                    'reason' => $reason,
                ];
                $barcodeItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'status' => self::STATUS_PAST_OVEN,
                    'reason' => $reason,
                    'production_code' => $lcrItem->production_code_snapshot ?? $tree->getSourceCode() ?? '-',
                    'item_name' => $itemName,
                    'aisi' => $lcrItem->aisi_snapshot ?? $tree->getSourceAisi() ?? '-',
                    'size' => $lcrItem->size_snapshot ?? $tree->getSourceSize() ?? '-',
                    'usable_qty' => $usableQty,
                    'current_stage' => $tree->current_stage ?? 'oven',
                    'claimed_batch_number' => null,
                    'allocations' => [],
                    'final_scan_at' => null,
                ];

                continue;
            }

            // 2. Check CLAIMED in active RFO
            if ($treeClaim) {
                $statusCounts[self::STATUS_CLAIMED]++;
                $claimedBatchNum = $treeClaim->batch?->batch_number ?? ('ID '.$treeClaim->batch_id);
                $reason = "Sudah masuk dokumen RFO aktif ({$claimedBatchNum}).";
                $itemName = $this->resolveDisplayItemName($lcrItem, $tree);
                $blockingItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'item_name' => $itemName,
                    'current_stage' => $tree->current_stage ?? '-',
                    'status' => self::STATUS_CLAIMED,
                    'reason' => $reason,
                ];
                $barcodeItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'status' => self::STATUS_CLAIMED,
                    'reason' => $reason,
                    'production_code' => $lcrItem->production_code_snapshot ?? $tree->getSourceCode() ?? '-',
                    'item_name' => $itemName,
                    'aisi' => $lcrItem->aisi_snapshot ?? $tree->getSourceAisi() ?? '-',
                    'size' => $lcrItem->size_snapshot ?? $tree->getSourceSize() ?? '-',
                    'usable_qty' => $usableQty,
                    'current_stage' => $tree->current_stage ?? '-',
                    'claimed_batch_number' => $claimedBatchNum,
                    'allocations' => [],
                    'final_scan_at' => null,
                ];

                continue;
            }

            // 3. Check coating completion (layer_6 or layer_7 when require_layer_7)
            $requiresLayer7 = (bool) ($tree->require_layer_7 || ($tree->workOrder && $tree->workOrder->require_layer_7));

            if ($tree->current_stage === 'layer_7') {
                $finalStage = 'layer_7';
            } elseif ($tree->current_stage === 'layer_6' && ! $requiresLayer7) {
                $finalStage = 'layer_6';
            } else {
                $statusCounts[self::STATUS_WAITING_COATING]++;
                $reason = $requiresLayer7
                    ? 'Belum mencapai Layer 7 (tahap saat ini: '.($tree->current_stage ?? '-').').'
                    : 'Belum mencapai Layer 6 (tahap saat ini: '.($tree->current_stage ?? '-').').';
                $itemName = $this->resolveDisplayItemName($lcrItem, $tree);
                $blockingItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'item_name' => $itemName,
                    'current_stage' => $tree->current_stage ?? 'sebelum_scan',
                    'status' => self::STATUS_WAITING_COATING,
                    'reason' => $reason,
                ];
                $barcodeItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'status' => self::STATUS_WAITING_COATING,
                    'reason' => $reason,
                    'production_code' => $lcrItem->production_code_snapshot ?? $tree->getSourceCode() ?? '-',
                    'item_name' => $itemName,
                    'aisi' => $lcrItem->aisi_snapshot ?? $tree->getSourceAisi() ?? '-',
                    'size' => $lcrItem->size_snapshot ?? $tree->getSourceSize() ?? '-',
                    'usable_qty' => $usableQty,
                    'current_stage' => $tree->current_stage ?? 'sebelum_scan',
                    'claimed_batch_number' => null,
                    'allocations' => [],
                    'final_scan_at' => null,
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
                $statusCounts[self::STATUS_WAITING_COATING]++;
                $reason = "Scan {$finalStage} yang valid tidak ditemukan atau sudah di-void.";
                $itemName = $this->resolveDisplayItemName($lcrItem, $tree);
                $blockingItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'item_name' => $itemName,
                    'current_stage' => $tree->current_stage,
                    'status' => self::STATUS_WAITING_COATING,
                    'reason' => $reason,
                ];
                $barcodeItems[] = [
                    'tree_id' => (int) $tree->id,
                    'barcode' => $tree->barcode,
                    'status' => self::STATUS_WAITING_COATING,
                    'reason' => $reason,
                    'production_code' => $lcrItem->production_code_snapshot ?? $tree->getSourceCode() ?? '-',
                    'item_name' => $itemName,
                    'aisi' => $lcrItem->aisi_snapshot ?? $tree->getSourceAisi() ?? '-',
                    'size' => $lcrItem->size_snapshot ?? $tree->getSourceSize() ?? '-',
                    'usable_qty' => $usableQty,
                    'current_stage' => $tree->current_stage,
                    'claimed_batch_number' => null,
                    'allocations' => [],
                    'final_scan_at' => null,
                ];

                continue;
            }

            // 4. ELIGIBLE
            $statusCounts[self::STATUS_ELIGIBLE]++;
            $readyCount++;
            $totalReadyTanjek++;
            $totalReadyPcs += $usableQty;
            $eligibleTreeIds[] = (int) $tree->id;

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

            $treeAllocRows = [];
            foreach ($resolved['rows'] as $row) {
                $row['lcr_report_id'] = (int) $report->id;
                $row['lcr_report_number_snapshot'] = $report->report_number;
                $readyAllocations[] = $row;
                $treeAllocRows[] = $row;
            }

            $barcodeItems[] = [
                'tree_id' => (int) $tree->id,
                'barcode' => $tree->barcode,
                'status' => self::STATUS_ELIGIBLE,
                'reason' => 'Siap masuk RFO.',
                'production_code' => $lcrItem->production_code_snapshot ?? $tree->getSourceCode() ?? '-',
                'item_name' => $this->resolveDisplayItemName($lcrItem, $tree),
                'aisi' => $lcrItem->aisi_snapshot ?? $tree->getSourceAisi() ?? '-',
                'size' => $lcrItem->size_snapshot ?? $tree->getSourceSize() ?? '-',
                'usable_qty' => $usableQty,
                'current_stage' => $tree->current_stage,
                'claimed_batch_number' => null,
                'allocations' => $treeAllocRows,
                'final_scan_at' => $scannedAt,
            ];
        }

        $isConfirmed = $report->status === LostWaxLayerControlReport::STATUS_CONFIRMED;
        $hasActiveTrees = $activeCount > 0;
        $hasEligible = $readyCount > 0;
        $isFullyClaimed = $activeClaim !== null
            || ($hasActiveTrees && ! $hasEligible && $anyActiveClaimCount > 0 && $statusCounts[self::STATUS_WAITING_COATING] === 0);
        $isReady = $isConfirmed && $hasEligible;
        $isFullyReady = $isConfirmed && $hasEligible && empty($blockingItems);

        $ineligibleReasons = [];
        if (! $isConfirmed) {
            $ineligibleReasons[] = "LCR {$report->report_number} belum berstatus CONFIRMED.";
        }
        if ($isFullyClaimed) {
            $batchNum = $activeClaim?->batch?->batch_number ?? 'RFO aktif';
            $ineligibleReasons[] = "LCR {$report->report_number} seluruhnya sudah tergabung dalam dokumen Siap Oven aktif ({$batchNum}).";
        }
        if (! $hasActiveTrees) {
            $ineligibleReasons[] = "LCR {$report->report_number} tidak memiliki barcode aktif (seluruhnya cancelled/cutoff/afkir).";
        } elseif (! $hasEligible) {
            $ineligibleReasons[] = "LCR {$report->report_number} belum siap oven (tidak ada barcode yang eligible).";
        }

        $processDate = $latestFinalScanAt ? $latestFinalScanAt->toDateString() : null;

        return [
            'report' => $report,
            'report_id' => (int) $report->id,
            'report_number' => $report->report_number,
            'rack_label' => $report->rack_label_snapshot,
            'is_confirmed' => $isConfirmed,
            'is_claimed' => $isFullyClaimed,
            'claimed_batch_number' => $activeClaim?->batch?->batch_number,
            'is_ready' => $isReady,
            'is_fully_ready' => $isFullyReady,
            'ineligible_reasons' => $ineligibleReasons,
            'active_count' => $activeCount,
            'ready_count' => $readyCount,
            'eligible_tree_ids' => $eligibleTreeIds,
            'status_counts' => $statusCounts,
            'barcode_items' => $barcodeItems,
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

    private function resolveDisplayItemName(\App\Models\LostWaxLayerControlReportItem $lcrItem, ?LostWaxTree $tree = null): string
    {
        $snapshot = trim((string) ($lcrItem->item_name_snapshot ?? ''));
        if ($snapshot !== '' && $snapshot !== '-') {
            return $snapshot;
        }

        if ($tree) {
            $fromTree = trim((string) ($tree->getSourceProduct() ?? ''));
            if ($fromTree !== '' && $fromTree !== '-') {
                return $fromTree;
            }
        }

        return 'Nama item tidak tersedia';
    }
}
