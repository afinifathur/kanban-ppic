<?php

namespace App\Services\LostWax;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ProductionStatusQueryService
{
    private const VALID_ACTIVE_STATUSES = [
        'generated',
        'in_coating',
        'ready_for_coating',
        'in_dewaxing',
        'active',
        'in_process',
        'completed',
    ];

    private const VALID_COATING_STAGES = [
        'layer_1',
        'layer_2',
        'layer_3',
        'layer_4',
        'layer_5',
        'layer_6',
        'layer_7',
    ];

    /**
     * Build aggregated Production Status rows via SQL-first aggregation
     * without hydrating mass Eloquent tree/scan/defect collections.
     */
    public function getAggregatedRows(
        string $search = '',
        string $filter = 'all',
        array $codes = [],
        array $customers = [],
        array $po_numbers = [],
        array $aisis = [],
        array $planning_groups = []
    ): array {
        $rows = array_merge(
            $this->queryLegacyWorkOrderRows($search, $codes, $customers, $po_numbers, $aisis, $planning_groups),
            $this->queryProductionPlanRows($search, $codes, $customers, $po_numbers, $aisis, $planning_groups)
        );

        if ($filter === 'active') {
            return array_values(array_filter($rows, fn (array $r) => $r['status'] === 'ACTIVE'));
        }

        if ($filter === 'completed') {
            return array_values(array_filter(
                $rows,
                fn (array $r) => str_starts_with($r['status'], 'COMPLETED') || $r['status'] === 'CLOSED (MANUAL)'
            ));
        }

        return $rows;
    }

    /**
     * Build paginated page data, global tab counts, and filter options for the index view.
     */
    public function getPaginatedPageData(
        string $search = '',
        string $filter = 'active',
        array $codes = [],
        array $customers = [],
        array $po_numbers = [],
        array $aisis = [],
        int $perPage = 50,
        int $page = 1,
        ?string $path = null,
        array $queryParams = [],
        bool $includeOptions = false,
        array $planning_groups = []
    ): array {
        $allRows = $this->getAggregatedRows($search, 'all', $codes, $customers, $po_numbers, $aisis, $planning_groups);

        $activeCount = 0;
        $completedCount = 0;
        $filteredRows = [];
        $optionsRows = [];

        foreach ($allRows as $r) {
            $status = (string) ($r['status'] ?? '');
            $isActive = ($status === 'ACTIVE');
            $isCompleted = (str_starts_with($status, 'COMPLETED') || $status === 'CLOSED (MANUAL)');

            if ($isActive) {
                $activeCount++;
            } elseif ($isCompleted) {
                $completedCount++;
            }

            if ($filter === 'all' || ($filter === 'active' && $isActive) || ($filter === 'completed' && $isCompleted)) {
                $filteredRows[] = $r;
                $optionsRows[] = $r;
            }
        }

        $totalCount = count($allRows);
        $filteredTotal = count($filteredRows);

        $paginator = null;
        if ($perPage > 0) {
            $page = max(1, $page);
            $items = array_slice($filteredRows, ($page - 1) * $perPage, $perPage);
            $paginator = new LengthAwarePaginator(
                $items,
                $filteredTotal,
                $perPage,
                $page,
                [
                    'path' => $path ?? LengthAwarePaginator::resolveCurrentPath(),
                    'query' => $queryParams,
                ]
            );
            $rows = $items;
        } else {
            $rows = $filteredRows;
        }

        $extractOptions = static function (array $source, string $key, array $selected): array {
            $vals = [];
            foreach ($source as $r) {
                $v = $r[$key] ?? null;
                if ($v !== '' && $v !== null && $v !== '-') {
                    $vals[$v] = true;
                }
            }
            foreach ($selected as $v) {
                if ($v !== '' && $v !== null && $v !== '-') {
                    $vals[$v] = true;
                }
            }
            $list = array_keys($vals);
            sort($list);

            return $list;
        };

        return [
            'rows' => $rows,
            'paginator' => $paginator,
            'activeCount' => $activeCount,
            'completedCount' => $completedCount,
            'totalCount' => $totalCount,
            'allCodes' => $includeOptions ? $extractOptions($optionsRows, 'code', $codes) : [],
            'allCustomers' => $includeOptions ? $extractOptions($optionsRows, 'customer', $customers) : [],
            'allPos' => $includeOptions ? $extractOptions($optionsRows, 'po_number', $po_numbers) : [],
            'allAisi' => $includeOptions ? $extractOptions($optionsRows, 'aisi', $aisis) : [],
        ];
    }

    /**
     * Return searchable distinct filter options for a single dimension.
     */
    public function getFilterOptions(
        string $type,
        string $term = '',
        string $search = '',
        string $filter = 'active',
        array $codes = [],
        array $customers = [],
        array $po_numbers = [],
        array $aisis = [],
        int $limit = 100,
        array $planning_groups = []
    ): array {
        $fieldMap = [
            'planning_groups' => ['key' => 'planning_group', 'selected' => $planning_groups],
            'codes' => ['key' => 'code', 'selected' => $codes],
            'customers' => ['key' => 'customer', 'selected' => $customers],
            'po_numbers' => ['key' => 'po_number', 'selected' => $po_numbers],
            'aisis' => ['key' => 'aisi', 'selected' => $aisis],
        ];

        if (! isset($fieldMap[$type])) {
            return [];
        }

        $rows = $this->getAggregatedRows($search, $filter, $codes, $customers, $po_numbers, $aisis, $planning_groups);
        $key = $fieldMap[$type]['key'];
        $selected = $fieldMap[$type]['selected'];

        $vals = [];
        foreach ($rows as $r) {
            $v = $r[$key] ?? null;
            if ($v !== '' && $v !== null && $v !== '-') {
                $vals[$v] = true;
            }
        }
        foreach ($selected as $v) {
            if ($v !== '' && $v !== null && $v !== '-') {
                $vals[$v] = true;
            }
        }

        $options = array_keys($vals);
        sort($options);

        $termLower = mb_strtolower(trim($term));
        if ($termLower !== '') {
            $options = array_values(array_filter(
                $options,
                fn (string $opt) => str_contains(mb_strtolower($opt), $termLower)
            ));
        }

        return array_slice($options, 0, max(1, $limit));
    }

    private function queryLegacyWorkOrderRows(
        string $search,
        array $codes,
        array $customers,
        array $po_numbers,
        array $aisis,
        array $planning_groups = []
    ): array {
        if (! empty($planning_groups) && ! in_array('__EMPTY__', $planning_groups, true)) {
            return [];
        }
        $woPlansSub = DB::table('lost_wax_work_order_plans')
            ->groupBy('work_order_id')
            ->selectRaw('work_order_id, SUM(planned_quantity) as planned_quantity');

        $woWipsSub = DB::table('lost_wax_work_order_wips')
            ->groupBy('work_order_id')
            ->selectRaw("
                work_order_id,
                SUM(CASE WHEN stage = 'moulding' THEN quantity ELSE 0 END) as moulding_output_quantity,
                SUM(CASE WHEN stage = 'assembly' THEN quantity ELSE 0 END) as assembly_output_quantity
            ");

        $woBase = DB::table('lost_wax_work_orders as wo')
            ->leftJoin('lost_wax_item_references as ir', 'ir.id', '=', 'wo.item_reference_id')
            ->leftJoinSub($woPlansSub, 'wop', fn ($join) => $join->on('wop.work_order_id', '=', 'wo.id'))
            ->leftJoinSub($woWipsSub, 'wow', fn ($join) => $join->on('wow.work_order_id', '=', 'wo.id'))
            ->select([
                'wo.id',
                'wo.et_code',
                'wo.customer_name',
                'wo.po_number',
                'wo.po_quantity',
                DB::raw('COALESCE(wop.planned_quantity, 0) as planned_quantity'),
                DB::raw('COALESCE(wow.moulding_output_quantity, 0) as moulding_output_quantity'),
                DB::raw('COALESCE(wow.assembly_output_quantity, 0) as assembly_output_quantity'),
                'wo.status',
                'ir.item_name_snapshot',
                'ir.aisi_snapshot',
            ])
            ->orderBy('wo.et_code');

        if ($search !== '') {
            $woBase->where(function ($q) use ($search) {
                $q->where('wo.et_code', 'like', "%{$search}%")
                    ->orWhere('wo.po_number', 'like', "%{$search}%")
                    ->orWhere('wo.customer_name', 'like', "%{$search}%")
                    ->orWhere('ir.item_code_snapshot', 'like', "%{$search}%")
                    ->orWhere('ir.item_name_snapshot', 'like', "%{$search}%");
            });
        }
        if (! empty($codes)) {
            $woBase->whereIn('wo.et_code', $codes);
        }
        if (! empty($customers)) {
            $woBase->whereIn('wo.customer_name', $customers);
        }
        if (! empty($po_numbers)) {
            $woBase->whereIn('wo.po_number', $po_numbers);
        }
        if (! empty($aisis)) {
            $woBase->whereIn('ir.aisi_snapshot', $aisis);
        }

        $this->applyLegacyScope($woBase, 'wo');

        $workOrders = $woBase->get();
        if ($workOrders->isEmpty()) {
            return [];
        }

        $woIds = $workOrders->pluck('id')->all();

        $defectPerTree = $this->defectPerTreeSubquery();
        $siapCorPerTree = $this->siapCorPerTreeSubquery();
        $treeSelects = $this->treeMetricSelectExpressions();

        $woAggMap = DB::table('lost_wax_trees as t')
            ->leftJoinSub($defectPerTree, 'd', fn ($join) => $join->on('d.lost_wax_tree_id', '=', 't.id'))
            ->leftJoinSub($siapCorPerTree, 'sc', fn ($join) => $join->on('sc.tree_id', '=', 't.id'))
            ->leftJoin('lost_wax_casting_result_trees as crt', 'crt.active_tree_id', '=', 't.id')
            ->leftJoin('lost_wax_casting_results as cr', 'cr.id', '=', 'crt.lost_wax_casting_result_id')
            ->leftJoin('lost_wax_historical_cutoff_trees as hct', 'hct.active_tree_id', '=', 't.id')
            ->whereIn('t.work_order_id', $woIds)
            ->groupBy('t.work_order_id')
            ->selectRaw("t.work_order_id as owner_id, SUM(COALESCE(t.quantity, 0)) as all_trees_ever_generated_gross, {$treeSelects}")
            ->get()
            ->keyBy('owner_id');

        $anomalyMap = $this->loadAnomalyMessagesForOwner('work_order_id', $woIds);

        $rows = [];
        foreach ($workOrders as $wo) {
            $agg = $woAggMap->get($wo->id);

            $scheduledQty = (int) $wo->planned_quantity;
            $cetakGood = (int) $wo->moulding_output_quantity;
            $cetakDefect = ($cetakGood > 0) ? max(0, $scheduledQty - $cetakGood) : 0;
            $assemblyOutput = (int) $wo->assembly_output_quantity;

            $allTreesGross = (int) ($agg->all_trees_ever_generated_gross ?? 0);
            $remainingUnallocated = max(0, $assemblyOutput - $allTreesGross);

            $layerQtys = [];
            $layerDefects = [];
            for ($i = 1; $i <= 7; $i++) {
                $layerQtys["layer_{$i}"] = (int) ($agg->{"layer_{$i}"} ?? 0);
                $layerDefects["layer_{$i}"] = (int) ($agg->{"defect_layer_{$i}"} ?? 0);
            }

            $ovenQty = (int) ($agg->oven_qty ?? 0);
            $siapCorQty = (int) ($agg->siap_cor_qty ?? 0);
            $corQty = (int) ($agg->cor_qty ?? 0);
            $cutoffQty = (int) ($agg->cutoff_qty ?? 0);
            $beforeScanQty = (int) ($agg->sebelum_scan_qty ?? 0);
            $unknownStageQty = (int) ($agg->unknown_stage_qty ?? 0);
            $unknownStatusQty = (int) ($agg->unknown_status_qty ?? 0);

            $ovenDefect = (int) ($agg->defect_oven ?? 0);
            $rOvenPreSiapCor = (int) ($agg->defect_oven_pre ?? 0);
            $rOvenPostSiapCor = (int) ($agg->defect_oven_post ?? 0);
            $assemblyDefect = (int) ($agg->defect_assembly ?? 0);
            $treeDefectTotal = (int) ($agg->tree_defect_total ?? 0);

            $totalLap = array_sum($layerQtys);
            $ctkDisplay = max(0, $cetakGood - $assemblyOutput);
            $rgkiDisplay = $remainingUnallocated + $beforeScanQty;

            $wipBeforeCor = $ctkDisplay + $rgkiDisplay + $totalLap + $ovenQty + $siapCorQty + $unknownStageQty + $unknownStatusQty;
            $totalDistributed = $wipBeforeCor + $corQty + $cutoffQty;
            $overallDefect = $cetakDefect + $treeDefectTotal;

            $prodStatus = $this->resolveProdStatus(
                strtolower((string) $wo->status) === 'closed',
                $wipBeforeCor,
                $corQty,
                $cutoffQty,
                $unknownStageQty,
                $unknownStatusQty
            );

            $legacyPo = $wo->po_quantity !== null ? (int) $wo->po_quantity : null;
            $legacyPlan = (int) ($wo->moulding_output_quantity ?: ($wo->planned_quantity ?: $wo->po_quantity));
            if ($legacyPo !== null && $totalDistributed < $legacyPo) {
                $legacyQualityStatus = 'KURANG';
            } elseif ($totalDistributed > $legacyPlan) {
                $legacyQualityStatus = 'NORMAL';
            } else {
                $legacyQualityStatus = 'WATCH';
            }

            $hasAnomaly = ((int) ($agg->has_anomaly ?? 0)) === 1;
            $anomalyMsgs = $hasAnomaly ? ($anomalyMap[$wo->id] ?? []) : [];

            $rows[] = [
                'source_type' => 'legacy_work_order',
                'source_id' => (int) $wo->id,
                'planning_group' => null,
                'code' => $wo->et_code,
                'production_plan' => '-',
                'customer' => $wo->customer_name ?? '-',
                'po_number' => $wo->po_number ?? '-',
                'product_name' => $wo->item_name_snapshot ?? '-',
                'aisi' => $wo->aisi_snapshot ?? '-',
                'size' => '-',
                'po_quantity' => $legacyPo,
                'planned_qty' => $legacyPlan,
                'scheduled_qty' => $scheduledQty,
                'actual_good' => $cetakGood,
                'actual_defect' => $cetakDefect,
                'assembly_qty' => $allTreesGross,
                'before_scan_qty' => $beforeScanQty,
                'ctk_display' => $ctkDisplay,
                'r_ctk_display' => $cetakDefect,
                'rgki_display' => $rgkiDisplay,
                'r_rgki_display' => $assemblyDefect,
                'overall_defect' => $overallDefect,
                'total_lap' => $totalDistributed,
                'total_distributed' => $totalDistributed,
                'tree_count' => (int) ($agg->active_tree_count ?? 0),
                'layer_1' => $layerQtys['layer_1'],
                'r_layer_1' => $layerDefects['layer_1'],
                'layer_2' => $layerQtys['layer_2'],
                'r_layer_2' => $layerDefects['layer_2'],
                'layer_3' => $layerQtys['layer_3'],
                'r_layer_3' => $layerDefects['layer_3'],
                'layer_4' => $layerQtys['layer_4'],
                'r_layer_4' => $layerDefects['layer_4'],
                'layer_5' => $layerQtys['layer_5'],
                'r_layer_5' => $layerDefects['layer_5'],
                'layer_6' => $layerQtys['layer_6'],
                'r_layer_6' => $layerDefects['layer_6'],
                'layer_7' => $layerQtys['layer_7'],
                'r_layer_7' => $layerDefects['layer_7'],
                'oven_qty' => $ovenQty,
                'r_oven' => $ovenDefect,
                'r_oven_pre_siap_cor' => $rOvenPreSiapCor,
                'r_oven_post_siap_cor' => $rOvenPostSiapCor,
                'siap_cor_qty' => $siapCorQty,
                'siap_cor_active_qty' => $siapCorQty,
                'siap_cor_historical_qty' => (int) ($agg->siap_cor_historical_qty ?? 0),
                'siap_cor_scanned_qty' => ((int) ($agg->has_scanned_snapshot ?? 0)) === 1
                    ? (int) ($agg->siap_cor_scanned_qty ?? 0)
                    : null,
                'cor_qty' => $corQty,
                'cutoff_qty' => $cutoffQty,
                'wip_before_cor' => $wipBeforeCor,
                'status' => $prodStatus,
                'prod_status' => $prodStatus,
                'initial_stage_badge' => null,
                'quality_status' => $legacyQualityStatus,
                'has_anomaly' => $hasAnomaly,
                'anomaly_message' => implode('; ', $anomalyMsgs),
                'unknown_stage_qty' => $unknownStageQty,
                'unknown_status_qty' => $unknownStatusQty,
            ];
        }

        return $rows;
    }

    private function queryProductionPlanRows(
        string $search,
        array $codes,
        array $customers,
        array $po_numbers,
        array $aisis,
        array $planning_groups = []
    ): array {
        $lineAgg = DB::table('lost_wax_print_order_lines as pol')
            ->join('lost_wax_print_orders as po', 'po.id', '=', 'pol.lost_wax_print_order_id')
            ->where('po.status', '!=', 'CANCELLED')
            ->groupBy('pol.production_plan_id')
            ->selectRaw('
                pol.production_plan_id,
                MIN(pol.id) as first_line_id,
                SUM(pol.qty_ordered) as q_scheduled,
                SUM(CASE WHEN COALESCE(pol.qty_executed_good, 0) > 0 THEN pol.qty_executed_good ELSE COALESCE(pol.qty_actual_good, 0) END) as q_print_good,
                SUM(CASE WHEN COALESCE(pol.qty_executed_defect, 0) > 0 THEN pol.qty_executed_defect ELSE COALESCE(pol.qty_actual_defect, 0) END) as q_print_defect,
                SUM(COALESCE(pol.qty_excess_closed, 0)) as q_excess_closed
            ');

        $planBase = DB::table('production_plans as pp')
            ->leftJoinSub($lineAgg, 'la', fn ($join) => $join->on('la.production_plan_id', '=', 'pp.id'))
            ->where(function ($q) {
                $q->where('pp.production_domain', \App\Models\ProductionPlan::DOMAIN_LOST_WAX)
                    ->orWhereNotNull('la.production_plan_id');
            })
            ->where(function ($q) {
                $q->whereRaw("COALESCE(pp.origin_type, 'NORMAL') = ?", [\App\Models\ProductionPlan::ORIGIN_NORMAL])
                    ->orWhereNotNull('la.production_plan_id');
            })
            ->select([
                'pp.id',
                'pp.title',
                'pp.code',
                'pp.customer',
                'pp.po_number',
                'pp.item_name',
                'pp.aisi',
                'pp.size',
                'pp.po_quantity',
                'pp.qty_planned',
                'pp.is_closed',
                'la.first_line_id',
                'la.q_scheduled',
                'la.q_print_good',
                'la.q_print_defect',
                'la.q_excess_closed',
            ])
            ->orderBy('pp.id');

        if ($search !== '') {
            $planBase->where(function ($q) use ($search) {
                $q->where('pp.code', 'like', "%{$search}%")
                    ->orWhere('pp.po_number', 'like', "%{$search}%")
                    ->orWhere('pp.customer', 'like', "%{$search}%")
                    ->orWhere('pp.item_name', 'like', "%{$search}%")
                    ->orWhereExists(function ($sub) use ($search) {
                        $sub->selectRaw('1')
                            ->from('lost_wax_print_order_lines as pol2')
                            ->join('lost_wax_print_orders as po2', 'po2.id', '=', 'pol2.lost_wax_print_order_id')
                            ->whereColumn('pol2.production_plan_id', 'pp.id')
                            ->where('po2.print_order_number', 'like', "%{$search}%");
                    });
            });
        }
        if (! empty($codes)) {
            $planBase->whereIn('pp.code', $codes);
        }
        if (! empty($customers)) {
            $planBase->whereIn('pp.customer', $customers);
        }
        if (! empty($po_numbers)) {
            $planBase->whereIn('pp.po_number', $po_numbers);
        }
        if (! empty($aisis)) {
            $planBase->whereIn('pp.aisi', $aisis);
        }
        if (! empty($planning_groups)) {
            $hasEmpty = in_array('__EMPTY__', $planning_groups, true);
            $nonEmpty = array_values(array_filter($planning_groups, fn (string $v) => $v !== '__EMPTY__'));
            if ($hasEmpty && ! empty($nonEmpty)) {
                $planBase->where(function ($q) use ($nonEmpty) {
                    $q->whereIn('pp.title', $nonEmpty)
                        ->orWhereNull('pp.title')
                        ->orWhere('pp.title', '');
                });
            } elseif ($hasEmpty) {
                $planBase->where(function ($q) {
                    $q->whereNull('pp.title')->orWhere('pp.title', '');
                });
            } elseif (! empty($nonEmpty)) {
                $planBase->whereIn('pp.title', $nonEmpty);
            }
        }

        $user = auth()->user();
        $scope = $user?->product_scope;
        if ($user && $user->hasRole('ppic') && $scope) {
            $planBase->where('pp.product_scope', $scope);
        }

        $plans = $planBase->get();
        if ($plans->isEmpty()) {
            return [];
        }

        $planIds = $plans->pluck('id')->all();

        // Distinct (production_plan_id, tree_id) eliminating double-hydration between direct trees and allocations
        $directPlanTrees = DB::table('lost_wax_print_order_lines as pol')
            ->join('lost_wax_print_orders as po', 'po.id', '=', 'pol.lost_wax_print_order_id')
            ->join('lost_wax_trees as t', 't.lost_wax_print_order_line_id', '=', 'pol.id')
            ->where('po.status', '!=', 'CANCELLED')
            ->whereIn('pol.production_plan_id', $planIds)
            ->where(function ($q) {
                $q->whereNull('t.status')->orWhere('t.status', '!=', 'cancelled');
            })
            ->selectRaw('pol.production_plan_id, t.id as tree_id');

        $allocPlanTrees = DB::table('lost_wax_print_order_lines as pol')
            ->join('lost_wax_print_orders as po', 'po.id', '=', 'pol.lost_wax_print_order_id')
            ->join('lost_wax_tree_allocations as lta', 'lta.lost_wax_print_order_line_id', '=', 'pol.id')
            ->join('lost_wax_trees as t', 't.id', '=', 'lta.lost_wax_tree_id')
            ->where('po.status', '!=', 'CANCELLED')
            ->whereIn('pol.production_plan_id', $planIds)
            ->where(function ($q) {
                $q->whereNull('t.status')->orWhere('t.status', '!=', 'cancelled');
            })
            ->selectRaw('pol.production_plan_id, t.id as tree_id');

        $planTreesSub = $directPlanTrees->union($allocPlanTrees);

        $defectPerTree = $this->defectPerTreeSubquery();
        $siapCorPerTree = $this->siapCorPerTreeSubquery();
        $treeSelects = $this->treeMetricSelectExpressions();

        $planAggMap = DB::query()
            ->fromSub($planTreesSub, 'pt')
            ->join('lost_wax_trees as t', 't.id', '=', 'pt.tree_id')
            ->leftJoinSub($defectPerTree, 'd', fn ($join) => $join->on('d.lost_wax_tree_id', '=', 't.id'))
            ->leftJoinSub($siapCorPerTree, 'sc', fn ($join) => $join->on('sc.tree_id', '=', 't.id'))
            ->leftJoin('lost_wax_casting_result_trees as crt', 'crt.active_tree_id', '=', 't.id')
            ->leftJoin('lost_wax_casting_results as cr', 'cr.id', '=', 'crt.lost_wax_casting_result_id')
            ->leftJoin('lost_wax_historical_cutoff_trees as hct', 'hct.active_tree_id', '=', 't.id')
            ->groupBy('pt.production_plan_id')
            ->selectRaw("pt.production_plan_id as owner_id, {$treeSelects}")
            ->get()
            ->keyBy('owner_id');

        $anomalyPlanIds = $planAggMap
            ->filter(fn ($row) => ((int) ($row->has_anomaly ?? 0)) === 1)
            ->keys()
            ->all();
        $anomalyMap = $this->loadAnomalyMessagesForPlans($anomalyPlanIds);

        $rows = [];
        foreach ($plans as $plan) {
            $agg = $planAggMap->get($plan->id);

            $qScheduled = (int) ($plan->q_scheduled ?? 0);
            $qPrintGood = (int) ($plan->q_print_good ?? 0);
            $qPrintDefect = (int) ($plan->q_print_defect ?? 0);
            $qExcessClosed = (int) ($plan->q_excess_closed ?? 0);

            $qActiveTreesGross = (int) ($agg->active_trees_gross ?? 0);
            $qTreeDefect = (int) ($agg->tree_defect_total ?? 0);
            $qWipGross = (int) ($agg->wip_gross_oven_split ?? 0);
            $qWipDefect = (int) ($agg->wip_defect_oven_split ?? 0);
            $qFinalUsable = (int) ($agg->final_usable_oven_split ?? 0);

            $qWipNet = max(0, $qWipGross - $qWipDefect);
            $qStandby = max(0, $qPrintGood - $qActiveTreesGross - $qExcessClosed);
            $qUsable = max(0, $qPrintGood - $qTreeDefect - $qExcessClosed);

            $poQty = $plan->po_quantity !== null ? (int) $plan->po_quantity : null;
            $qtyPlanned = (int) $plan->qty_planned;

            if ($poQty !== null && $qUsable < $poQty) {
                $qualityStatus = 'KURANG';
            } elseif ($qUsable > $qtyPlanned) {
                $qualityStatus = 'NORMAL';
            } else {
                $qualityStatus = 'WATCH';
            }

            $deficitVsPlan = max(0, $qtyPlanned - $qUsable);
            $deficitVsPo = $poQty !== null ? max(0, $poQty - $qUsable) : null;

            $layerQtys = [];
            $layerDefects = [];
            for ($i = 1; $i <= 7; $i++) {
                $layerQtys["layer_{$i}"] = (int) ($agg->{"layer_{$i}"} ?? 0);
                $layerDefects["layer_{$i}"] = (int) ($agg->{"defect_layer_{$i}"} ?? 0);
            }

            $ovenQty = (int) ($agg->oven_qty ?? 0);
            $siapCorQty = (int) ($agg->siap_cor_qty ?? 0);
            $corQty = (int) ($agg->cor_qty ?? 0);
            $cutoffQty = (int) ($agg->cutoff_qty ?? 0);
            $sebelumScanQty = (int) ($agg->sebelum_scan_qty ?? 0);
            $unknownStageQty = (int) ($agg->unknown_stage_qty ?? 0);
            $unknownStatusQty = (int) ($agg->unknown_status_qty ?? 0);

            $ovenDefect = (int) ($agg->defect_oven ?? 0);
            $rOvenPreSiapCor = (int) ($agg->defect_oven_pre ?? 0);
            $rOvenPostSiapCor = (int) ($agg->defect_oven_post ?? 0);
            $assemblyDefect = (int) ($agg->defect_assembly ?? 0);
            $totalLap = array_sum($layerQtys);

            $wipBeforeCor = $qStandby + $sebelumScanQty + $totalLap + $ovenQty + $siapCorQty + $unknownStageQty + $unknownStatusQty;
            $totalDistributed = $wipBeforeCor + $corQty + $cutoffQty;

            $prodStatus = $this->resolveProdStatus(
                (bool) ($plan->is_closed ?? false),
                $wipBeforeCor,
                $corQty,
                $cutoffQty,
                $unknownStageQty,
                $unknownStatusQty
            );

            $hasAnomaly = ((int) ($agg->has_anomaly ?? 0)) === 1;
            $anomalyMsgs = $hasAnomaly ? ($anomalyMap[$plan->id] ?? []) : [];

            $rows[] = [
                'source_type' => 'print_order_line',
                'source_id' => $plan->first_line_id ? (int) $plan->first_line_id : null,
                'planning_group' => $plan->title,
                'code' => $plan->code,
                'production_plan' => $plan->code,
                'customer' => $plan->customer ?? '-',
                'po_number' => $plan->po_number ?? '-',
                'product_name' => $plan->item_name ?? '-',
                'aisi' => $plan->aisi ?? '-',
                'size' => $plan->size ?? '-',
                'po_quantity' => $plan->po_quantity,
                'planned_qty' => $plan->qty_planned,
                'scheduled_qty' => $qScheduled,
                'actual_good' => $qPrintGood,
                'actual_defect' => $qPrintDefect,
                'assembly_qty' => $qActiveTreesGross,
                'before_scan_qty' => $sebelumScanQty,
                'ctk_display' => $qStandby,
                'r_ctk_display' => $qPrintDefect,
                'rgki_display' => $sebelumScanQty,
                'r_rgki_display' => $assemblyDefect,
                'overall_defect' => $qPrintDefect + $qTreeDefect,
                'total_lap' => $totalDistributed,
                'total_distributed' => $totalDistributed,
                'tree_count' => (int) ($agg->non_cancelled_tree_count ?? 0),
                'layer_1' => $layerQtys['layer_1'],
                'r_layer_1' => $layerDefects['layer_1'],
                'layer_2' => $layerQtys['layer_2'],
                'r_layer_2' => $layerDefects['layer_2'],
                'layer_3' => $layerQtys['layer_3'],
                'r_layer_3' => $layerDefects['layer_3'],
                'layer_4' => $layerQtys['layer_4'],
                'r_layer_4' => $layerDefects['layer_4'],
                'layer_5' => $layerQtys['layer_5'],
                'r_layer_5' => $layerDefects['layer_5'],
                'layer_6' => $layerQtys['layer_6'],
                'r_layer_6' => $layerDefects['layer_6'],
                'layer_7' => $layerQtys['layer_7'],
                'r_layer_7' => $layerDefects['layer_7'],
                'oven_qty' => $ovenQty,
                'r_oven' => $ovenDefect,
                'r_oven_pre_siap_cor' => $rOvenPreSiapCor,
                'r_oven_post_siap_cor' => $rOvenPostSiapCor,
                'siap_cor_qty' => $siapCorQty,
                'siap_cor_active_qty' => $siapCorQty,
                'siap_cor_historical_qty' => (int) ($agg->siap_cor_historical_qty ?? 0),
                'siap_cor_scanned_qty' => ((int) ($agg->has_scanned_snapshot ?? 0)) === 1
                    ? (int) ($agg->siap_cor_scanned_qty ?? 0)
                    : null,
                'cor_qty' => $corQty,
                'cutoff_qty' => $cutoffQty,
                'wip_before_cor' => $wipBeforeCor,
                'status' => $prodStatus,
                'prod_status' => $prodStatus,
                'initial_stage_badge' => ($qScheduled === 0 && $totalDistributed === 0 && ! ($plan->is_closed ?? false)) ? 'CTK' : null,
                'q_standby' => $qStandby,
                'q_wip_net' => $qWipNet,
                'q_final_usable' => $qFinalUsable,
                'q_usable' => $qUsable,
                'quality_status' => $qualityStatus,
                'deficit_vs_plan' => $deficitVsPlan,
                'deficit_vs_po' => $deficitVsPo,
                'has_anomaly' => $hasAnomaly,
                'anomaly_message' => implode('; ', $anomalyMsgs),
                'unknown_stage_qty' => $unknownStageQty,
                'unknown_status_qty' => $unknownStatusQty,
            ];
        }

        return $rows;
    }

    private function defectPerTreeSubquery()
    {
        return DB::table('lost_wax_tree_defects')
            ->whereNull('voided_at')
            ->groupBy('lost_wax_tree_id')
            ->selectRaw("
                lost_wax_tree_id,
                SUM(defect_qty) as total_defect,
                SUM(CASE WHEN COALESCE(defect_context, 'pre_siap_cor') != 'post_siap_cor' THEN defect_qty ELSE 0 END) as pre_siap_cor_defect,
                SUM(CASE WHEN stage = 'assembly' THEN defect_qty ELSE 0 END) as defect_assembly,
                SUM(CASE WHEN stage = 'layer_1' THEN defect_qty ELSE 0 END) as defect_layer_1,
                SUM(CASE WHEN stage = 'layer_2' THEN defect_qty ELSE 0 END) as defect_layer_2,
                SUM(CASE WHEN stage = 'layer_3' THEN defect_qty ELSE 0 END) as defect_layer_3,
                SUM(CASE WHEN stage = 'layer_4' THEN defect_qty ELSE 0 END) as defect_layer_4,
                SUM(CASE WHEN stage = 'layer_5' THEN defect_qty ELSE 0 END) as defect_layer_5,
                SUM(CASE WHEN stage = 'layer_6' THEN defect_qty ELSE 0 END) as defect_layer_6,
                SUM(CASE WHEN stage = 'layer_7' THEN defect_qty ELSE 0 END) as defect_layer_7,
                SUM(CASE WHEN stage = 'oven' THEN defect_qty ELSE 0 END) as defect_oven,
                SUM(CASE WHEN stage = 'oven' AND COALESCE(defect_context, 'pre_siap_cor') != 'post_siap_cor' THEN defect_qty ELSE 0 END) as defect_oven_pre,
                SUM(CASE WHEN stage = 'oven' AND defect_context = 'post_siap_cor' THEN defect_qty ELSE 0 END) as defect_oven_post
            ");
    }

    private function siapCorPerTreeSubquery()
    {
        $ranked = DB::table('lost_wax_scan_events as se')
            ->where('se.stage', 'siap_cor')
            ->where('se.result', 'success')
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('lost_wax_scan_event_voids as sev')
                    ->whereColumn('sev.scan_event_id', 'se.id');
            })
            ->selectRaw('se.tree_id, se.scanned_qty, ROW_NUMBER() OVER (PARTITION BY se.tree_id ORDER BY se.scanned_at DESC, se.id DESC) as rn');

        return DB::query()
            ->fromSub($ranked, 'r')
            ->where('r.rn', 1)
            ->select(['r.tree_id', 'r.scanned_qty']);
    }

    private function treeMetricSelectExpressions(): string
    {
        $statusNorm = "LOWER(TRIM(COALESCE(t.status, 'generated')))";
        $notCancelled = "({$statusNorm} != 'cancelled')";
        $isCutoff = "({$statusNorm} = 'historical_cutoff' OR hct.id IS NOT NULL)";
        $validStatusesSql = "'" . implode("','", self::VALID_ACTIVE_STATUSES) . "'";
        $isValidActive = "({$notCancelled} AND NOT {$isCutoff} AND {$statusNorm} IN ({$validStatusesSql}))";
        $isUnknownStatus = "({$notCancelled} AND NOT {$isCutoff} AND {$statusNorm} NOT IN ({$validStatusesSql}))";
        $hasActiveCor = "(crt.id IS NOT NULL AND cr.status = 'COMPLETED')";
        $usableExpr = "(CASE WHEN COALESCE(t.quantity, 0) > COALESCE(d.total_defect, 0) THEN COALESCE(t.quantity, 0) - COALESCE(d.total_defect, 0) ELSE 0 END)";
        $histSiapCorExpr = "(CASE WHEN COALESCE(t.quantity, 0) > COALESCE(d.pre_siap_cor_defect, 0) THEN COALESCE(t.quantity, 0) - COALESCE(d.pre_siap_cor_defect, 0) ELSE 0 END)";
        $layersSql = "'" . implode("','", self::VALID_COATING_STAGES) . "'";
        $isSebelumScan = "(t.current_stage IS NULL OR t.current_stage = '' OR t.current_stage = 'sebelum_scan')";
        $isKnownStage = "({$hasActiveCor} OR t.current_stage IN ('siap_cor', 'oven', {$layersSql}) OR {$isSebelumScan})";

        return "
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(t.quantity, 0) ELSE 0 END) as active_trees_gross,
            SUM(CASE WHEN {$notCancelled} AND NOT {$isUnknownStatus} THEN 1 ELSE 0 END) as active_tree_count,
            SUM(CASE WHEN {$notCancelled} THEN 1 ELSE 0 END) as non_cancelled_tree_count,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.total_defect, 0) ELSE 0 END) as tree_defect_total,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_assembly, 0) ELSE 0 END) as defect_assembly,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_layer_1, 0) ELSE 0 END) as defect_layer_1,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_layer_2, 0) ELSE 0 END) as defect_layer_2,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_layer_3, 0) ELSE 0 END) as defect_layer_3,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_layer_4, 0) ELSE 0 END) as defect_layer_4,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_layer_5, 0) ELSE 0 END) as defect_layer_5,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_layer_6, 0) ELSE 0 END) as defect_layer_6,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_layer_7, 0) ELSE 0 END) as defect_layer_7,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_oven, 0) ELSE 0 END) as defect_oven,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_oven_pre, 0) ELSE 0 END) as defect_oven_pre,
            SUM(CASE WHEN {$notCancelled} THEN COALESCE(d.defect_oven_post, 0) ELSE 0 END) as defect_oven_post,

            SUM(CASE WHEN {$notCancelled} AND t.current_stage = 'oven' THEN {$usableExpr} ELSE 0 END) as final_usable_oven_split,
            SUM(CASE WHEN {$notCancelled} AND (t.current_stage IS NULL OR t.current_stage != 'oven') THEN COALESCE(t.quantity, 0) ELSE 0 END) as wip_gross_oven_split,
            SUM(CASE WHEN {$notCancelled} AND (t.current_stage IS NULL OR t.current_stage != 'oven') THEN COALESCE(d.total_defect, 0) ELSE 0 END) as wip_defect_oven_split,

            SUM(CASE WHEN {$notCancelled} AND {$isCutoff} THEN {$usableExpr} ELSE 0 END) as cutoff_qty,
            SUM(CASE WHEN {$isUnknownStatus} THEN {$usableExpr} ELSE 0 END) as unknown_status_qty,

            SUM(CASE WHEN {$isValidActive} AND {$hasActiveCor} THEN COALESCE(crt.quantity_pcs, {$usableExpr}) ELSE 0 END) as cor_qty,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'siap_cor' THEN {$usableExpr} ELSE 0 END) as siap_cor_qty,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'oven' THEN {$usableExpr} ELSE 0 END) as oven_qty,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'layer_1' THEN {$usableExpr} ELSE 0 END) as layer_1,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'layer_2' THEN {$usableExpr} ELSE 0 END) as layer_2,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'layer_3' THEN {$usableExpr} ELSE 0 END) as layer_3,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'layer_4' THEN {$usableExpr} ELSE 0 END) as layer_4,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'layer_5' THEN {$usableExpr} ELSE 0 END) as layer_5,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'layer_6' THEN {$usableExpr} ELSE 0 END) as layer_6,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND t.current_stage = 'layer_7' THEN {$usableExpr} ELSE 0 END) as layer_7,
            SUM(CASE WHEN {$isValidActive} AND NOT {$hasActiveCor} AND {$isSebelumScan} THEN {$usableExpr} ELSE 0 END) as sebelum_scan_qty,
            SUM(CASE WHEN {$isValidActive} AND NOT {$isKnownStage} THEN {$usableExpr} ELSE 0 END) as unknown_stage_qty,

            SUM(CASE WHEN {$isValidActive} AND sc.tree_id IS NOT NULL THEN {$histSiapCorExpr} ELSE 0 END) as siap_cor_historical_qty,
            SUM(CASE WHEN {$isValidActive} AND sc.tree_id IS NOT NULL AND sc.scanned_qty IS NOT NULL THEN sc.scanned_qty ELSE 0 END) as siap_cor_scanned_qty,
            MAX(CASE WHEN {$isValidActive} AND sc.tree_id IS NOT NULL AND sc.scanned_qty IS NOT NULL THEN 1 ELSE 0 END) as has_scanned_snapshot,

            MAX(CASE WHEN {$isUnknownStatus} OR ({$isValidActive} AND NOT {$isKnownStage}) THEN 1 ELSE 0 END) as has_anomaly
        ";
    }

    private function loadAnomalyMessagesForOwner(string $ownerColumn, array $ownerIds): array
    {
        if (empty($ownerIds)) {
            return [];
        }

        $trees = DB::table('lost_wax_trees as t')
            ->leftJoin('lost_wax_casting_result_trees as crt', 'crt.active_tree_id', '=', 't.id')
            ->leftJoin('lost_wax_casting_results as cr', 'cr.id', '=', 'crt.lost_wax_casting_result_id')
            ->leftJoin('lost_wax_historical_cutoff_trees as hct', 'hct.active_tree_id', '=', 't.id')
            ->whereIn("t.{$ownerColumn}", $ownerIds)
            ->select([
                "t.{$ownerColumn} as owner_id",
                't.barcode',
                't.status',
                't.current_stage',
                'hct.id as cutoff_id',
                'crt.id as crt_id',
                'cr.status as cr_status',
            ])
            ->orderBy('t.id')
            ->get();

        return $this->extractAnomalyMessages($trees);
    }

    private function loadAnomalyMessagesForPlans(array $planIds): array
    {
        if (empty($planIds)) {
            return [];
        }

        $direct = DB::table('lost_wax_print_order_lines as pol')
            ->join('lost_wax_print_orders as po', 'po.id', '=', 'pol.lost_wax_print_order_id')
            ->join('lost_wax_trees as t', 't.lost_wax_print_order_line_id', '=', 'pol.id')
            ->where('po.status', '!=', 'CANCELLED')
            ->whereIn('pol.production_plan_id', $planIds)
            ->selectRaw('pol.production_plan_id as owner_id, t.id as tree_id');

        $alloc = DB::table('lost_wax_print_order_lines as pol')
            ->join('lost_wax_print_orders as po', 'po.id', '=', 'pol.lost_wax_print_order_id')
            ->join('lost_wax_tree_allocations as lta', 'lta.lost_wax_print_order_line_id', '=', 'pol.id')
            ->where('po.status', '!=', 'CANCELLED')
            ->whereIn('pol.production_plan_id', $planIds)
            ->selectRaw('pol.production_plan_id as owner_id, lta.lost_wax_tree_id as tree_id');

        $planTreesSub = $direct->union($alloc);

        $trees = DB::query()
            ->fromSub($planTreesSub, 'pt')
            ->join('lost_wax_trees as t', 't.id', '=', 'pt.tree_id')
            ->leftJoin('lost_wax_casting_result_trees as crt', 'crt.active_tree_id', '=', 't.id')
            ->leftJoin('lost_wax_casting_results as cr', 'cr.id', '=', 'crt.lost_wax_casting_result_id')
            ->leftJoin('lost_wax_historical_cutoff_trees as hct', 'hct.active_tree_id', '=', 't.id')
            ->select([
                'pt.owner_id',
                't.barcode',
                't.status',
                't.current_stage',
                'hct.id as cutoff_id',
                'crt.id as crt_id',
                'cr.status as cr_status',
            ])
            ->orderBy('t.id')
            ->get();

        return $this->extractAnomalyMessages($trees);
    }

    private function extractAnomalyMessages($trees): array
    {
        $map = [];
        foreach ($trees as $t) {
            $rawStatus = trim((string) ($t->status ?? 'generated'));
            $statusLower = strtolower($rawStatus);

            if ($statusLower === 'cancelled') {
                continue;
            }
            if ($statusLower === 'historical_cutoff' || $t->cutoff_id !== null) {
                continue;
            }
            if (! in_array($statusLower, self::VALID_ACTIVE_STATUSES, true)) {
                $map[$t->owner_id][] = "Pohon {$t->barcode}: Status '{$rawStatus}'";

                continue;
            }

            $hasActiveCor = $t->crt_id !== null && $t->cr_status === 'COMPLETED';
            if ($hasActiveCor) {
                continue;
            }

            $rawStage = $t->current_stage;
            if (
                $rawStage === 'siap_cor'
                || $rawStage === 'oven'
                || (is_string($rawStage) && in_array($rawStage, self::VALID_COATING_STAGES, true))
                || $rawStage === null
                || $rawStage === ''
                || $rawStage === 'sebelum_scan'
            ) {
                continue;
            }

            $map[$t->owner_id][] = "Pohon {$t->barcode}: Stage '{$rawStage}'";
        }

        return $map;
    }

    private function resolveProdStatus(
        bool $isManualClosed,
        int $wipBeforeCor,
        int $corQty,
        int $cutoffQty,
        int $unknownStageQty,
        int $unknownStatusQty
    ): string {
        $isWipEmpty = ($wipBeforeCor <= 0);
        $hasCorOutput = ($corQty > 0);
        $hasCutoffOutput = ($cutoffQty > 0);
        $hasNoAnomalies = ($unknownStageQty <= 0 && $unknownStatusQty <= 0);

        if ($isManualClosed) {
            return 'CLOSED (MANUAL)';
        }
        if ($hasCutoffOutput && $isWipEmpty && $hasNoAnomalies) {
            return 'COMPLETED (HISTORICAL CUTOFF)';
        }
        if ($hasCorOutput && ! $hasCutoffOutput && $isWipEmpty && $hasNoAnomalies) {
            return 'COMPLETED (COR VERIFIED)';
        }

        return 'ACTIVE';
    }

    private function applyLegacyScope($query, string $alias): void
    {
        $user = auth()->user();
        $scope = $user?->product_scope;
        if ($user && $user->hasRole('ppic') && $scope) {
            if ($scope === 'FLANGE_STAINLESS') {
                $query->whereIn("{$alias}.family_code", ['3', '4']);
            } elseif ($scope === 'FLANGE_BESI') {
                $query->whereIn("{$alias}.family_code", ['6']);
            } elseif ($scope === 'FITTING_STAINLESS') {
                $query->whereIn("{$alias}.family_code", ['1', '2']);
            } else {
                $query->whereRaw('1=0');
            }
        }
    }
}
