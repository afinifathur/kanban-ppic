<?php

namespace App\Services\SandCasting;

use App\Models\ProductionPlan;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SandCastingProductionStatusService
{
    /**
     * Canonical Sand Casting operational stages.
     */
    public const STAGES = [
        'cor' => 'Hasil Cor',
        'netto' => 'Netto',
        'bubut_od' => 'Bubut OD',
        'bubut_cnc' => 'Bubut CNC',
        'bor' => 'Bor',
        'qc' => 'QC',
        'gudang_jadi' => 'Gudang Jadi',
    ];

    /**
     * Uppercase stage labels for dashboard cards and summary widgets.
     */
    public const STAGES_DISPLAY = [
        'cor' => 'COR',
        'netto' => 'NETTO',
        'bubut_od' => 'BUBUT OD',
        'bubut_cnc' => 'BUBUT CNC',
        'bor' => 'BOR',
        'qc' => 'QC',
        'gudang_jadi' => 'GUDANG JADI',
        'completed' => 'GUDANG JADI',
    ];

    public function __construct(
        protected ?SandCastingQuantityResolverService $quantityResolver = null
    ) {
        $this->quantityResolver = $quantityResolver ?? new SandCastingQuantityResolverService;
    }

    /**
     * Get the aggregated production status rows for Sand Casting grouped by ProductionPlan (Production Code).
     *
     * @param  array{search?: string, filter?: string, status?: string, codes?: array, customers?: array, po_numbers?: array}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function getAggregatedRows(array $filters = [], ?User $user = null): array
    {
        $currentUser = $user ?? auth()->user();
        $scope = $currentUser?->product_scope;

        $search = trim((string) ($filters['search'] ?? ''));
        $statusFilter = strtolower(trim((string) ($filters['status'] ?? $filters['filter'] ?? 'all')));

        $codes = $this->parseFilterArray($filters['codes'] ?? $filters['production_code'] ?? $filters['code'] ?? null);
        $products = $this->parseFilterArray($filters['products'] ?? $filters['product'] ?? $filters['item_names'] ?? $filters['item_name'] ?? null);
        $customers = $this->parseFilterArray($filters['customers'] ?? $filters['customer'] ?? null);
        $planningGroups = $this->parseFilterArray($filters['planning_groups'] ?? $filters['planning_group'] ?? $filters['plan_titles'] ?? $filters['plan_title'] ?? $filters['title'] ?? null);
        $poNumbers = $this->parseFilterArray($filters['po_numbers'] ?? $filters['po_number'] ?? null);

        $planQuery = ProductionPlan::query()
            ->where(function (Builder $q) {
                $q->where('production_domain', ProductionPlan::DOMAIN_SAND_CASTING)
                    ->orWhereHas('sandCastingResultLines')
                    ->orWhereHas('castingOrderLines');
            })
            ->with([
                'sandCastingResultLines' => function ($q) {
                    $q->with([
                        'castingResult',
                        'stageExecutions' => function ($sq) {
                            $sq->orderBy('executed_at', 'asc')->orderBy('id', 'asc');
                        },
                    ]);
                },
                'castingOrderLines.castingOrder',
            ]);

        // Apply RBAC Product Scope
        if ($currentUser && $currentUser->hasRole('ppic') && $scope) {
            $planQuery->where('product_scope', $scope);
        }

        // Apply Search Filter
        if ($search !== '') {
            $planQuery->where(function (Builder $q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('po_number', 'like', "%{$search}%")
                    ->orWhere('customer', 'like', "%{$search}%")
                    ->orWhere('item_name', 'like', "%{$search}%")
                    ->orWhereHas('sandCastingResultLines', function (Builder $lq) use ($search) {
                        $lq->where('traveler_number', 'like', "%{$search}%")
                            ->orWhereHas('castingResult', function (Builder $rq) use ($search) {
                                $rq->where('heat_number', 'like', "%{$search}%");
                            });
                    });
            });
        }

        // Apply Category Array Filters
        if (! empty($planningGroups)) {
            $hasEmpty = in_array('(Tanpa Kelompok)', $planningGroups, true) || in_array('', $planningGroups, true);
            $nonEmpty = array_values(array_filter($planningGroups, fn ($v) => $v !== '' && $v !== '(Tanpa Kelompok)'));

            if ($hasEmpty && ! empty($nonEmpty)) {
                $planQuery->where(function (Builder $q) use ($nonEmpty) {
                    $q->whereIn('title', $nonEmpty)
                        ->orWhereNull('title')
                        ->orWhere('title', '');
                });
            } elseif ($hasEmpty) {
                $planQuery->where(function (Builder $q) {
                    $q->whereNull('title')->orWhere('title', '');
                });
            } else {
                $planQuery->whereIn('title', $nonEmpty);
            }
        }
        if (! empty($codes)) {
            $planQuery->whereIn('code', $codes);
        }
        if (! empty($products)) {
            $planQuery->whereIn('item_name', $products);
        }
        if (! empty($customers)) {
            $planQuery->whereIn('customer', $customers);
        }
        if (! empty($poNumbers)) {
            $planQuery->whereIn('po_number', $poNumbers);
        }

        $plans = $planQuery->orderBy('code', 'asc')->get();

        $rows = [];
        $rowNumber = 1;

        foreach ($plans as $plan) {
            $row = $this->calculatePlanStatusRow($plan, $rowNumber);

            // Filter by completion status if requested
            if ($statusFilter === 'active' && $row['status'] !== 'ACTIVE') {
                continue;
            }
            if ($statusFilter === 'completed' && $row['status'] !== 'COMPLETED') {
                continue;
            }

            $rows[] = $row;
            $rowNumber++;
        }

        return $rows;
    }

    /**
     * Build index page payload (rows, summary counts, and filter options) in a single pass
     * without repeating full Eloquent hydration three times per request.
     *
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     summary: array{active_count: int, completed_count: int, total_count: int},
     *     options: array{all_planning_groups: array<int, string>, all_codes: array<int, string>, all_products: array<int, string>, all_customers: array<int, string>}
     * }
     */
    public function getIndexPageData(
        array $filters = [],
        ?User $user = null,
        bool $includeOptions = true,
        int $perPage = 50,
        int $page = 1,
        ?string $path = null,
        array $queryParams = []
    ): array {
        $currentUser = $user ?? auth()->user();
        $scope = $currentUser?->product_scope;
        $statusFilter = strtolower(trim((string) ($filters['status'] ?? $filters['filter'] ?? 'active')));

        $allRows = $this->getAggregatedRows(array_merge($filters, ['status' => 'all']), $currentUser);

        $activeCount = 0;
        $completedCount = 0;
        $filteredRows = [];
        $rowNumber = 1;

        foreach ($allRows as $row) {
            if ($row['status'] === 'ACTIVE') {
                $activeCount++;
            } elseif ($row['status'] === 'COMPLETED') {
                $completedCount++;
            }

            if ($statusFilter === 'active' && $row['status'] !== 'ACTIVE') {
                continue;
            }
            if ($statusFilter === 'completed' && $row['status'] !== 'COMPLETED') {
                continue;
            }

            $row['no'] = $rowNumber++;
            $filteredRows[] = $row;
        }

        $summary = [
            'active_count' => $activeCount,
            'completed_count' => $completedCount,
            'total_count' => count($allRows),
        ];

        $options = [
            'all_planning_groups' => [],
            'all_codes' => [],
            'all_products' => [],
            'all_customers' => [],
        ];

        if ($includeOptions) {
            $search = trim((string) ($filters['search'] ?? ''));
            $codes = $this->parseFilterArray($filters['codes'] ?? $filters['production_code'] ?? $filters['code'] ?? null);
            $products = $this->parseFilterArray($filters['products'] ?? $filters['product'] ?? $filters['item_names'] ?? $filters['item_name'] ?? null);
            $customers = $this->parseFilterArray($filters['customers'] ?? $filters['customer'] ?? null);
            $planningGroups = $this->parseFilterArray($filters['planning_groups'] ?? $filters['planning_group'] ?? $filters['plan_titles'] ?? $filters['plan_title'] ?? $filters['title'] ?? null);
            $poNumbers = $this->parseFilterArray($filters['po_numbers'] ?? $filters['po_number'] ?? null);

            $hasConstraints = $search !== ''
                || ! empty($codes)
                || ! empty($products)
                || ! empty($customers)
                || ! empty($planningGroups)
                || ! empty($poNumbers);

            if (! $hasConstraints) {
                $options = [
                    'all_planning_groups' => $this->queryPlanningGroupOptions($currentUser, $scope),
                    'all_codes' => collect($filteredRows)->pluck('code')->unique()->filter(fn ($v) => $v !== '' && $v !== null && $v !== '-')->sort()->values()->toArray(),
                    'all_products' => collect($filteredRows)->pluck('item_name')->unique()->filter(fn ($v) => $v !== '' && $v !== null && $v !== '-')->sort()->values()->toArray(),
                    'all_customers' => collect($filteredRows)->pluck('customer')->unique()->filter(fn ($v) => $v !== '' && $v !== null && $v !== '-')->sort()->values()->toArray(),
                ];
            } else {
                $options = $this->getFilterOptions(['status' => $statusFilter], $currentUser);
            }
        }

        $paginator = null;
        if ($perPage > 0) {
            $page = max(1, $page);
            $totalFiltered = count($filteredRows);
            $rows = array_slice($filteredRows, ($page - 1) * $perPage, $perPage);
            $paginator = new LengthAwarePaginator(
                $rows,
                $totalFiltered,
                $perPage,
                $page,
                [
                    'path' => $path ?? LengthAwarePaginator::resolveCurrentPath(),
                    'query' => $queryParams,
                ]
            );
        } else {
            $rows = $filteredRows;
        }

        return [
            'rows' => $rows,
            'paginator' => $paginator,
            'summary' => $summary,
            'options' => $options,
        ];
    }

    /**
     * Return searchable, RBAC-scoped, context-aware filter options for a single dimension.
     *
     * @return array<int, string>
     */
    public function getDynamicFilterOptions(
        string $type,
        string $term = '',
        array $filters = [],
        ?User $user = null,
        int $limit = 100
    ): array {
        $currentUser = $user ?? auth()->user();
        $scope = $currentUser?->product_scope;
        $statusFilter = strtolower(trim((string) ($filters['status'] ?? $filters['filter'] ?? 'active')));

        $selectedMap = [
            'planning_groups' => $this->parseFilterArray($filters['planning_groups'] ?? null),
            'codes' => $this->parseFilterArray($filters['codes'] ?? null),
            'products' => $this->parseFilterArray($filters['products'] ?? null),
            'customers' => $this->parseFilterArray($filters['customers'] ?? null),
        ];

        if (! array_key_exists($type, $selectedMap)) {
            return [];
        }

        if ($type === 'planning_groups') {
            $options = $this->queryPlanningGroupOptions($currentUser, $scope);
        } else {
            $baseRows = $this->getAggregatedRows(['status' => $statusFilter], $currentUser);
            $fieldKey = match ($type) {
                'codes' => 'code',
                'products' => 'item_name',
                'customers' => 'customer',
            };

            $vals = [];
            foreach ($baseRows as $r) {
                $v = $r[$fieldKey] ?? null;
                if ($v !== '' && $v !== null && $v !== '-') {
                    $vals[$v] = true;
                }
            }
            $options = array_keys($vals);
            sort($options);
        }

        foreach ($selectedMap[$type] as $sel) {
            if ($sel !== '' && $sel !== null && $sel !== '-' && ! in_array($sel, $options, true)) {
                $options[] = $sel;
            }
        }

        $termLower = mb_strtolower(trim($term));
        if ($termLower !== '') {
            $options = array_values(array_filter(
                $options,
                fn (string $opt) => str_contains(mb_strtolower($opt), $termLower)
            ));
        }

        return array_slice($options, 0, min(100, max(10, $limit)));
    }

    /**
     * Get summary counts (active, completed, total) for the given filter context.
     *
     * @param  array{search?: string, planning_groups?: array, codes?: array, customers?: array, po_numbers?: array}  $filters
     * @return array{active_count: int, completed_count: int, total_count: int}
     */
    public function getSummaryCounts(array $filters = [], ?User $user = null): array
    {
        $allRows = $this->getAggregatedRows(array_merge($filters, ['status' => 'all']), $user);

        $activeCount = 0;
        $completedCount = 0;

        foreach ($allRows as $row) {
            if ($row['status'] === 'ACTIVE') {
                $activeCount++;
            } elseif ($row['status'] === 'COMPLETED') {
                $completedCount++;
            }
        }

        return [
            'active_count' => $activeCount,
            'completed_count' => $completedCount,
            'total_count' => count($allRows),
        ];
    }

    /**
     * Get distinct filter options for planning groups, codes, products, and customers under the current status and user context.
     *
     * @param  array{status?: string, filter?: string}  $filters
     * @return array{all_planning_groups: array<int, string>, all_codes: array<int, string>, all_products: array<int, string>, all_customers: array<int, string>}
     */
    public function getFilterOptions(array $filters = [], ?User $user = null): array
    {
        $currentUser = $user ?? auth()->user();
        $scope = $currentUser?->product_scope;
        $statusFilter = strtolower(trim((string) ($filters['status'] ?? $filters['filter'] ?? 'active')));

        // Fetch base rows under the requested status mode without category filter constraints
        $baseRows = $this->getAggregatedRows(['status' => $statusFilter], $user);

        $allCodes = collect($baseRows)->pluck('code')->unique()->filter(fn ($v) => $v !== '' && $v !== null && $v !== '-')->sort()->values()->toArray();
        $allProducts = collect($baseRows)->pluck('item_name')->unique()->filter(fn ($v) => $v !== '' && $v !== null && $v !== '-')->sort()->values()->toArray();
        $allCustomers = collect($baseRows)->pluck('customer')->unique()->filter(fn ($v) => $v !== '' && $v !== null && $v !== '-')->sort()->values()->toArray();

        $allPlanningGroups = $this->queryPlanningGroupOptions($currentUser, $scope);

        return [
            'all_planning_groups' => $allPlanningGroups,
            'all_codes' => $allCodes,
            'all_products' => $allProducts,
            'all_customers' => $allCustomers,
        ];
    }

    /**
     * Fetch distinct planning group titles for Sand Casting within user's product_scope.
     *
     * @return array<int, string>
     */
    private function queryPlanningGroupOptions(?User $currentUser, ?string $scope): array
    {
        $groupQuery = ProductionPlan::query()
            ->where(function (Builder $q) {
                $q->where('production_domain', ProductionPlan::DOMAIN_SAND_CASTING)
                    ->orWhereHas('sandCastingResultLines')
                    ->orWhereHas('castingOrderLines');
            });

        if ($currentUser && $currentUser->hasRole('ppic') && $scope) {
            $groupQuery->where('product_scope', $scope);
        }

        return $groupQuery->whereNotNull('title')
            ->where('title', '!=', '')
            ->distinct()
            ->pluck('title')
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->toArray();
    }

    /**
     * Calculate single production status row for a given ProductionPlan.
     *
     * @return array<string, mixed>
     */
    public function calculatePlanStatusRow(ProductionPlan $plan, int $rowNumber = 1): array
    {
        /** @var Collection<int, SandCastingCastingResultLine> $lines */
        $lines = $plan->sandCastingResultLines ?? collect();

        // 1. PO and Planned Quantities
        $poTarget = $plan->po_quantity !== null && (int) $plan->po_quantity > 0
            ? (int) $plan->po_quantity
            : (int) $plan->qty_planned;

        $planQty = (int) $plan->qty_planned;

        // 2. Aggregate Hasil Cor (Casting Results)
        $castGoodTotal = (int) $lines->sum('qty_good');
        $rCor = (int) $lines->sum('qty_reject');

        // 3. Aggregate Stage Executions & Defects across all KTR lines
        $allExecutions = $lines->flatMap(function (SandCastingCastingResultLine $line) {
            return $line->stageExecutions ?? collect();
        });

        // Non-cumulative defects per department
        $rNetto = (int) $allExecutions->where('checkpoint_code', 'NETTO_CUT')->sum('defect_qty');
        $rOd = (int) $allExecutions->where('checkpoint_code', 'OD_TURNING')->sum('defect_qty');
        $rCnc = (int) $allExecutions->whereIn('checkpoint_code', ['CNC_MACHINING', 'QC_POST_CNC', 'QC_PRE_BOR'])->sum('defect_qty');
        $rBor = (int) $allExecutions->where('checkpoint_code', 'BOR_DRILLING')->sum('defect_qty');
        $rQc = (int) $allExecutions->where('checkpoint_code', 'QC_FINAL_INSPECTION')->sum('defect_qty');

        $downstreamRejects = $rNetto + $rOd + $rCnc + $rBor + $rQc;
        $totalReject = $rCor + $downstreamRejects;

        // 4. Net Available Good Quantity & COR Indicator
        $netAvailableGood = max(0, $castGoodTotal - $downstreamRejects);
        $corIndicator = ($netAvailableGood < $poTarget) ? 'COR' : '';

        // 5. Stage WIP Quantities (Current Physical Position)
        $nettoWip = 0;
        $odWip = 0;
        $cncWip = 0;
        $borWip = 0;
        $qcWip = 0;

        foreach ($lines as $line) {
            $stage = $line->current_stage;
            if ($stage === null || $stage === 'completed') {
                continue;
            }

            $usableQty = $this->resolveKtrUsableQty($line);
            if ($usableQty <= 0) {
                continue;
            }

            match ($stage) {
                'netto' => $nettoWip += $usableQty,
                'bubut_od' => $odWip += $usableQty,
                'bubut_cnc' => $cncWip += $usableQty,
                'bor' => $borWip += $usableQty,
                'qc' => $qcWip += $usableQty,
                default => null,
            };
        }

        // 6. Gudang Jadi (GD) Quantity from physical GUDANG_RECEIVE checkpoint
        $gdQty = 0;
        foreach ($lines as $line) {
            $hasGudangReceive = $line->relationLoaded('stageExecutions')
                ? $line->stageExecutions->contains(fn ($e) => $e->checkpoint_code === 'GUDANG_RECEIVE')
                : $line->stageExecutions()->where('checkpoint_code', 'GUDANG_RECEIVE')->exists();

            if ($hasGudangReceive) {
                $gdQty += $this->quantityResolver->resolveEffectiveGoodQty($line, 'gudang_jadi');
            }
        }

        // 7. Completion & Remaining PO
        $remainingPo = max(0, $poTarget - $gdQty);
        $status = ($gdQty >= $poTarget) ? 'COMPLETED' : 'ACTIVE';

        // 8. Traceability metadata (Heats & KTR counts)
        $uniqueHeats = $lines->pluck('castingResult.heat_number')->filter()->unique()->values()->all();

        return [
            'no' => $rowNumber,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'title' => $plan->title,
            'planning_group' => $plan->title,
            'customer' => $plan->customer ?? '-',
            'item_code' => $plan->item_code ?? '-',
            'item_name' => $plan->item_name ?? '-',
            'size' => $plan->size ?? '-',
            'aisi' => $plan->aisi ?? '-',
            'po_target' => $poTarget,
            'po_quantity' => $plan->po_quantity,
            'planned_qty' => $planQty,
            'cor_indicator' => $corIndicator,
            'cast_good_total' => $castGoodTotal,
            'net_available_good' => $netAvailableGood,
            'r_cor' => $rCor,
            'netto' => $nettoWip,
            'r_netto' => $rNetto,
            'bubut_od' => $odWip,
            'r_od' => $rOd,
            'bubut_cnc' => $cncWip,
            'r_cnc' => $rCnc,
            'bor' => $borWip,
            'r_bor' => $rBor,
            'qc' => $qcWip,
            'r_qc' => $rQc,
            'gd' => $gdQty,
            'remaining_po' => $remainingPo,
            'status' => $status,
            'total_reject' => $totalReject,
            'ktr_count' => $lines->count(),
            'heat_numbers' => $uniqueHeats,
            'heat_count' => count($uniqueHeats),
        ];
    }

    /**
     * Resolve the usable quantity for a single KTR traveler at its current physical stage.
     * Uses centralized SandCastingQuantityResolverService as single source of truth.
     */
    public function resolveKtrUsableQty(SandCastingCastingResultLine $line): int
    {
        if ($line->current_stage === null || $line->current_stage === 'completed') {
            return 0;
        }

        $execs = $line->relationLoaded('stageExecutions')
            ? $line->stageExecutions
            : $line->stageExecutions()->orderBy('executed_at', 'asc')->orderBy('id', 'asc')->get();

        // If any confirmed checkpoint has good_qty === 0, KTR is completely halted
        $hasHalted = $execs->contains(function (SandCastingStageExecution $e) {
            return $e->status === SandCastingStageExecution::STATUS_CONFIRMED && $e->good_qty === 0;
        });

        if ($hasHalted) {
            return 0;
        }

        return $this->quantityResolver->resolveEffectiveInputQty($line, $line->current_stage);
    }

    /**
     * Resolve usable pieces at Netto stage (kept for backward compatibility).
     */
    protected function resolveNettoUsable(SandCastingCastingResultLine $line, Collection $execs): int
    {
        return $this->quantityResolver->resolveEffectiveInputQty($line, 'netto');
    }

    /**
     * Resolve usable pieces at Bubut OD stage (kept for backward compatibility).
     */
    protected function resolveOdUsable(SandCastingCastingResultLine $line, Collection $execs): int
    {
        return $this->quantityResolver->resolveEffectiveInputQty($line, 'bubut_od');
    }

    /**
     * Resolve usable pieces at Bubut CNC stage (kept for backward compatibility).
     */
    protected function resolveCncUsable(SandCastingCastingResultLine $line, Collection $execs): int
    {
        return $this->quantityResolver->resolveEffectiveInputQty($line, 'bubut_cnc');
    }

    /**
     * Resolve usable pieces at Bor stage (kept for backward compatibility).
     */
    protected function resolveBorUsable(SandCastingCastingResultLine $line, Collection $execs): int
    {
        return $this->quantityResolver->resolveEffectiveInputQty($line, 'bor');
    }

    /**
     * Resolve usable pieces at QC stage (kept for backward compatibility).
     */
    protected function resolveQcUsable(SandCastingCastingResultLine $line, Collection $execs): int
    {
        return $this->quantityResolver->resolveEffectiveInputQty($line, 'qc');
    }

    /**
     * Get detailed physical KTR barcode items and status for a specific Production Plan.
     *
     * @return array<string, mixed>|null
     */
    public function getProductionCodeDetails(int|string $planIdOrCode, ?User $user = null): ?array
    {
        $currentUser = $user ?? auth()->user();
        $scope = $currentUser?->product_scope;

        $planQuery = ProductionPlan::query()
            ->where(function (Builder $q) {
                $q->where('production_domain', ProductionPlan::DOMAIN_SAND_CASTING)
                    ->orWhereHas('sandCastingResultLines')
                    ->orWhereHas('castingOrderLines');
            })
            ->where(function (Builder $q) use ($planIdOrCode) {
                if (is_numeric($planIdOrCode)) {
                    $q->where('id', (int) $planIdOrCode)->orWhere('code', (string) $planIdOrCode);
                } else {
                    $q->where('code', (string) $planIdOrCode);
                }
            })
            ->with([
                'sandCastingResultLines' => function ($q) {
                    $q->with([
                        'castingResult',
                        'stageExecutions' => function ($sq) {
                            $sq->orderBy('executed_at', 'asc')->orderBy('id', 'asc');
                        },
                    ]);
                },
            ]);

        // Apply RBAC Product Scope
        if ($currentUser && $currentUser->hasRole('ppic') && $scope) {
            $planQuery->where('product_scope', $scope);
        }

        /** @var ProductionPlan|null $plan */
        $plan = $planQuery->first();

        if (! $plan) {
            return null;
        }

        $lines = $plan->sandCastingResultLines ?? collect();

        $stageLabels = [
            'netto' => 'NETTO',
            'bubut_od' => 'OD',
            'bubut_cnc' => 'CNC',
            'bor' => 'BOR',
            'qc' => 'QC',
            'completed' => 'GD',
            'gudang_jadi' => 'GD',
        ];

        $items = [];
        $totalPhysicalQty = 0;

        foreach ($lines as $line) {
            $stage = $line->current_stage;
            $stageLabel = $stage ? ($stageLabels[$stage] ?? strtoupper(str_replace('_', ' ', $stage))) : 'COR';

            // Resolve physical quantity currently at this position
            if ($stage === 'completed' || $stage === 'gudang_jadi') {
                $gdExec = $line->stageExecutions->firstWhere('checkpoint_code', 'GUDANG_RECEIVE');
                $qty = $gdExec ? $this->quantityResolver->resolveEffectiveGoodQty($line, 'gudang_jadi') : $this->resolveQcUsable($line, $line->stageExecutions);
            } elseif ($stage === null) {
                $qty = (int) $line->qty_good;
            } else {
                $qty = $this->resolveKtrUsableQty($line);
            }

            $totalPhysicalQty += $qty;

            // Total defect recorded on this line
            $defectQty = (int) $line->qty_reject + (int) $line->stageExecutions->sum('defect_qty');

            // Latest activity timestamp
            $lastExec = $line->stageExecutions->last();
            $lastActivity = $lastExec?->executed_at ?? $lastExec?->physical_done_at ?? $line->updated_at ?? $line->created_at;

            $items[] = [
                'id' => $line->id,
                'traveler_number' => $line->traveler_number,
                'heat_number' => $line->castingResult?->heat_number ?? '-',
                'cast_date' => $line->castingResult?->cast_date?->format('d/m/Y') ?? '-',
                'furnace' => $line->castingResult?->furnace ?? '-',
                'shift' => $line->castingResult?->shift ?? '-',
                'operator_name' => $line->castingResult?->operator_name ?? '-',
                'current_stage' => $stage ?? 'cor',
                'current_stage_label' => $stageLabel,
                'quantity' => $qty,
                'qty_cor_good' => (int) $line->qty_good,
                'defect_qty' => $defectQty,
                'last_activity_at' => $lastActivity ? $lastActivity->format('d/m/Y H:i') : '-',
            ];
        }

        // Sort items by Stage Priority, then Heat Number, then Traveler Number
        $stageOrder = [
            'NETTO' => 1,
            'OD' => 2,
            'CNC' => 3,
            'BOR' => 4,
            'QC' => 5,
            'GD' => 6,
            'COR' => 0,
        ];

        usort($items, function ($a, $b) use ($stageOrder) {
            $rankA = $stageOrder[$a['current_stage_label']] ?? 99;
            $rankB = $stageOrder[$b['current_stage_label']] ?? 99;

            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            $heatComp = strcmp((string) $a['heat_number'], (string) $b['heat_number']);
            if ($heatComp !== 0) {
                return $heatComp;
            }

            return strcmp((string) $a['traveler_number'], (string) $b['traveler_number']);
        });

        $rowSummary = $this->calculatePlanStatusRow($plan);

        return [
            'production_plan_id' => $plan->id,
            'production_code' => $plan->code,
            'customer' => $plan->customer ?? '-',
            'item_code' => $plan->item_code ?? '-',
            'item_name' => $plan->item_name ?? '-',
            'po_target' => $rowSummary['po_target'],
            'planned_qty' => $rowSummary['planned_qty'],
            'status' => $rowSummary['status'],
            'cor_indicator' => $rowSummary['cor_indicator'],
            'total_physical_qty' => $totalPhysicalQty,
            'ktr_count' => count($items),
            'items' => $items,
        ];
    }

    /**
     * Parse raw filter input into a clean string array.
     *
     * @return array<int, string>
     */
    public function parseFilterArray(mixed $input): array
    {
        if (empty($input)) {
            return [];
        }

        if (is_string($input)) {
            $decoded = json_decode($input, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('trim', $decoded), fn ($v) => $v !== ''));
            }

            if (str_contains($input, ',')) {
                return array_values(array_filter(array_map('trim', explode(',', $input)), fn ($v) => $v !== ''));
            }

            $trimmed = trim($input);

            return $trimmed !== '' ? [$trimmed] : [];
        }

        if (is_array($input)) {
            return array_values(array_filter(array_map('trim', $input), fn ($v) => $v !== ''));
        }

        return [];
    }

    /**
     * Resolve the aggregated physical position summary for a single Casting Result (Heat).
     *
     * @return array{
     *     is_empty: bool,
     *     is_multi_stage: bool,
     *     total_pcs: int,
     *     total_ktr: int,
     *     single_stage: array{stage: string, stage_label: string, total_pcs: int, ktr_count: int}|null,
     *     stages: list<array{stage: string, stage_label: string, total_pcs: int, ktr_count: int, traveler_numbers: list<string>}>,
     *     line_positions: list<array{line_id: int, traveler_number: string, stage: string, stage_label: string, effective_qty: int}>
     * }
     */
    public function resolveHeatPositionSummary(\App\Models\SandCastingCastingResult $castingResult): array
    {
        $lines = $castingResult->lines ?? collect();

        if ($lines->isEmpty()) {
            return [
                'is_empty' => true,
                'is_multi_stage' => false,
                'total_pcs' => 0,
                'total_ktr' => 0,
                'single_stage' => null,
                'stages' => [],
                'line_positions' => [],
            ];
        }

        $stageOrder = [
            'cor' => 1,
            'netto' => 2,
            'bubut_od' => 3,
            'bubut_cnc' => 4,
            'bor' => 5,
            'qc' => 6,
            'gudang_jadi' => 7,
            'completed' => 7,
        ];

        $stageGroups = [];
        $linePositions = [];
        $totalPcs = 0;

        foreach ($lines as $line) {
            $rawStage = $line->current_stage;

            if ($rawStage === null) {
                $canonicalStage = 'cor';
                $stageLabel = self::STAGES_DISPLAY['cor'];
                $effectiveQty = (int) $line->qty_good;
            } elseif ($rawStage === 'completed' || $rawStage === 'gudang_jadi') {
                $canonicalStage = 'gudang_jadi';
                $stageLabel = self::STAGES_DISPLAY['gudang_jadi'];
                $effectiveQty = $this->quantityResolver->resolveEffectiveGoodQty($line, 'gudang_jadi');
            } else {
                $canonicalStage = SandCastingQuantityResolverService::normalizeStageName($rawStage) ?? $rawStage;
                $stageLabel = self::STAGES_DISPLAY[$canonicalStage] ?? strtoupper(str_replace('_', ' ', $canonicalStage));

                $execs = $line->relationLoaded('stageExecutions')
                    ? $line->stageExecutions
                    : $line->stageExecutions;

                $hasHalted = $execs->contains(function (SandCastingStageExecution $e) {
                    return $e->status === SandCastingStageExecution::STATUS_CONFIRMED && (int) $e->good_qty === 0;
                });

                if ($hasHalted) {
                    $effectiveQty = 0;
                } else {
                    $effectiveQty = $this->quantityResolver->resolveEffectiveGoodQty($line, $canonicalStage);
                }
            }

            $totalPcs += $effectiveQty;

            $linePositions[] = [
                'line_id' => $line->id,
                'traveler_number' => $line->traveler_number,
                'stage' => $canonicalStage,
                'stage_label' => $stageLabel,
                'effective_qty' => $effectiveQty,
            ];

            if (! isset($stageGroups[$canonicalStage])) {
                $stageGroups[$canonicalStage] = [
                    'stage' => $canonicalStage,
                    'stage_label' => $stageLabel,
                    'total_pcs' => 0,
                    'ktr_count' => 0,
                    'order' => $stageOrder[$canonicalStage] ?? 99,
                    'traveler_numbers' => [],
                ];
            }

            $stageGroups[$canonicalStage]['total_pcs'] += $effectiveQty;
            $stageGroups[$canonicalStage]['ktr_count'] += 1;
            $stageGroups[$canonicalStage]['traveler_numbers'][] = $line->traveler_number;
        }

        uasort($stageGroups, fn ($a, $b) => $a['order'] <=> $b['order']);
        $stagesList = array_values($stageGroups);

        $isMultiStage = count($stagesList) > 1;
        $singleStage = (! $isMultiStage && ! empty($stagesList)) ? $stagesList[0] : null;

        return [
            'is_empty' => false,
            'is_multi_stage' => $isMultiStage,
            'total_pcs' => $totalPcs,
            'total_ktr' => $lines->count(),
            'single_stage' => $singleStage,
            'stages' => $stagesList,
            'line_positions' => $linePositions,
        ];
    }

    /**
     * Resolve comprehensive defect and reject summary for a Heat (Casting Result).
     * Distinguishes root casting reject from downstream process defects without double-counting.
     *
     * @return array{
     *     cast_good: int,
     *     cast_reject: int,
     *     cast_total_output: int,
     *     process_defect: int,
     *     total_cumulative_reject: int,
     *     net_effective_good: int,
     *     department_defects: array<string, int>,
     *     line_defects: array<int, array{line_id: int, traveler_number: string, cast_good: int, cast_reject: int, process_defect: int, cumulative_reject: int, net_good: int}>
     * }
     */
    public function resolveHeatDefectSummary(\App\Models\SandCastingCastingResult $castingResult): array
    {
        $lines = $castingResult->lines ?? collect();

        $castGood = (int) ($castingResult->total_qty_good ?? $lines->sum('qty_good'));
        $castReject = (int) ($castingResult->total_qty_reject ?? $lines->sum('qty_reject'));
        $castTotalOutput = $castGood + $castReject;

        $allExecutions = $lines->flatMap(function (SandCastingCastingResultLine $line) {
            return $line->relationLoaded('stageExecutions') ? $line->stageExecutions : $line->stageExecutions()->get();
        });

        // Non-cumulative downstream defects by canonical checkpoint/stage
        $rNetto = (int) $allExecutions->where('checkpoint_code', 'NETTO_CUT')->sum('defect_qty');
        $rOd = (int) $allExecutions->where('checkpoint_code', 'OD_TURNING')->sum('defect_qty');
        $rCnc = (int) $allExecutions->whereIn('checkpoint_code', ['CNC_MACHINING', 'QC_POST_CNC', 'QC_PRE_BOR'])->sum('defect_qty');
        $rBor = (int) $allExecutions->where('checkpoint_code', 'BOR_DRILLING')->sum('defect_qty');
        $rQc = (int) $allExecutions->where('checkpoint_code', 'QC_FINAL_INSPECTION')->sum('defect_qty');

        $processDefect = $rNetto + $rOd + $rCnc + $rBor + $rQc;
        $totalCumulativeReject = $castReject + $processDefect;
        $netEffectiveGood = max(0, $castGood - $processDefect);

        $lineDefects = [];
        foreach ($lines as $line) {
            $lineExecs = $line->relationLoaded('stageExecutions') ? $line->stageExecutions : $line->stageExecutions()->get();
            $lineProcessDefect = 0;
            if ($lineExecs && $lineExecs->isNotEmpty()) {
                $lineProcessDefect = (int) $lineExecs->whereIn('checkpoint_code', [
                    'NETTO_CUT', 'OD_TURNING', 'CNC_MACHINING', 'QC_POST_CNC', 'QC_PRE_BOR', 'BOR_DRILLING', 'QC_FINAL_INSPECTION',
                ])->sum('defect_qty');
            }
            $lineCastGood = (int) $line->qty_good;
            $lineCastReject = (int) $line->qty_reject;
            $lineDefects[$line->id] = [
                'line_id' => $line->id,
                'traveler_number' => $line->traveler_number,
                'cast_good' => $lineCastGood,
                'cast_reject' => $lineCastReject,
                'process_defect' => $lineProcessDefect,
                'cumulative_reject' => $lineCastReject + $lineProcessDefect,
                'net_good' => max(0, $lineCastGood - $lineProcessDefect),
            ];
        }

        return [
            'cast_good' => $castGood,
            'cast_reject' => $castReject,
            'cast_total_output' => $castTotalOutput,
            'process_defect' => $processDefect,
            'total_cumulative_reject' => $totalCumulativeReject,
            'net_effective_good' => $netEffectiveGood,
            'department_defects' => [
                'netto' => $rNetto,
                'bubut_od' => $rOd,
                'bubut_cnc' => $rCnc,
                'bor' => $rBor,
                'qc' => $rQc,
            ],
            'line_defects' => $lineDefects,
        ];
    }
}
