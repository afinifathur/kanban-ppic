<?php

namespace App\Services\SandCasting;

use App\Models\DefectType;
use App\Models\ProductionPlan;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class SandCastingDashboardService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const VALID_ZONES = ['all', '1', '2', '3', '4'];

    public const CACHE_TTL_SECONDS = 45;

    public function __construct(
        protected ?SandCastingProductionReportService $reportService = null,
        protected ?SandCastingProductionStatusService $statusService = null,
        protected ?SandCastingProductionFloorQueryService $floorQueryService = null,
        protected ?SandCastingQuantityResolverService $quantityResolver = null,
        protected ?SandCastingWipSnapshotService $wipSnapshotService = null
    ) {
        $this->quantityResolver = $quantityResolver ?? new SandCastingQuantityResolverService;
        $this->reportService = $reportService ?? new SandCastingProductionReportService($this->quantityResolver);
        $this->statusService = $statusService ?? new SandCastingProductionStatusService($this->quantityResolver);
        $this->floorQueryService = $floorQueryService ?? new SandCastingProductionFloorQueryService(quantityResolver: $this->quantityResolver);
        $this->wipSnapshotService = $wipSnapshotService ?? new SandCastingWipSnapshotService($this->statusService, $this->quantityResolver);
    }

    /**
     * Get aggregated Sand Casting dashboard payload for specified zone or all zones.
     * Uses RBAC/scope-aware caching by default.
     *
     * @param  string  $zone  'all', '1', '2', '3', or '4'
     * @param  User|null  $user  Authenticated user context
     * @param  bool  $bypassCache  If true, forces fresh calculation
     * @param  string|null  $mode  Optional mode ('wip' or 'throughput')
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function getData(string $zone = 'all', ?User $user = null, bool $bypassCache = false, ?string $mode = null): array
    {
        $zoneNormalized = strtolower(trim($zone));
        if (! in_array($zoneNormalized, self::VALID_ZONES, true)) {
            throw new InvalidArgumentException("Zone '{$zone}' tidak valid. Pilihan: all, 1, 2, 3, 4.");
        }

        $currentUser = $user ?? auth()->user();
        $scope = ($currentUser && $currentUser->hasRole('ppic')) ? $currentUser->product_scope : null;
        $scopeKey = $scope ?: 'all';
        $cacheKey = $mode
            ? "sc_dashboard_data_{$scopeKey}_zone_{$zoneNormalized}_{$mode}"
            : "sc_dashboard_data_{$scopeKey}_zone_{$zoneNormalized}";

        if ($bypassCache) {
            return $this->computeDashboardPayload($zoneNormalized, $currentUser, $scope, $mode);
        }

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($zoneNormalized, $currentUser, $scope, $mode) {
            return $this->computeDashboardPayload($zoneNormalized, $currentUser, $scope, $mode);
        });
    }

    /**
     * Get today's throughput (completed output) for a specific stage from Zone 1.
     * Reuses Zone 1 calculation and caching for complete consistency with the dashboard.
     *
     * @param  string  $stage  Stage name or slug (e.g. 'bubut_cnc', 'bubut-cnc', 'qc')
     * @param  User|null  $user  Authenticated user context
     * @return array{good_pcs: int, weight_kg: float}
     */
    public function getTodayStageOutput(string $stage, ?User $user = null): array
    {
        $zone1 = $this->getData('1', $user);
        $stages = $zone1['zone_1']['daily_throughput_stages'] ?? [];
        $stageKey = SandCastingStageAuthorizationService::normalizeStage($stage) ?? strtolower(trim($stage));

        foreach ($stages as $stg) {
            if (($stg['stage'] ?? '') === $stageKey) {
                return [
                    'good_pcs' => (int) ($stg['good_pcs'] ?? 0),
                    'weight_kg' => (float) ($stg['weight_kg'] ?? 0.0),
                ];
            }
        }

        return [
            'good_pcs' => 0,
            'weight_kg' => 0.0,
        ];
    }

    /**
     * Compute raw dashboard payload without cache wrapper.
     *
     * @return array<string, mixed>
     */
    protected function computeDashboardPayload(string $zone, ?User $user, ?string $scope, ?string $mode = null): array
    {
        $now = Carbon::now(self::TIMEZONE);
        $todayStr = $now->toDateString();

        $payload = [
            'meta' => [
                'timestamp' => $now->toIso8601String(),
                'formatted_time' => $now->format('d/m/Y H:i:s'),
                'timezone' => self::TIMEZONE,
                'requested_zone' => $zone,
                'user_scope' => $scope ?: 'all',
                'cache_ttl_seconds' => self::CACHE_TTL_SECONDS,
            ],
        ];

        if ($zone === 'all' || $zone === '1') {
            $payload['zone_1'] = $this->buildZone1ExecutiveSummary($todayStr, $user, $scope);
        }

        if ($zone === 'all' || $zone === '2') {
            $payload['zone_2'] = $this->buildZone2WipAndFlow($todayStr, $user, $scope);
        }

        if ($zone === 'all' || $zone === '3') {
            $payload['zone_3'] = $this->buildZone3QualityAndAction($todayStr, $user, $scope);
        }

        if ($zone === 'all' || $zone === '4') {
            $throughputPayload = $this->buildZone4DailyThroughputTonnage($todayStr, $user, $scope);
            $wipPayload = $this->buildZone4WipSnapshot($todayStr, $user, $scope);

            $throughputPayload['wip_snapshot'] = $wipPayload;

            if ($mode === 'wip') {
                $payload['zone_4'] = $wipPayload;
            } else {
                $payload['zone_4'] = $throughputPayload;
            }
        }

        return $payload;
    }

    /**
     * Build Zone 4: Daily WIP Snapshot Trend (30 Calendar Days, 5 Stages: NETTO, BUBUT OD, BUBUT CNC, BOR, QC).
     *
     * @return array<string, mixed>
     */
    public function buildZone4WipSnapshot(string $todayStr, ?User $user, ?string $scope): array
    {
        return $this->wipSnapshotService->getZone4WipSnapshotPayload($todayStr, 30, $scope);
    }

    // =========================================================================
    // ZONE 1: EXECUTIVE PRODUCTION SUMMARY
    // =========================================================================

    /**
     * Build Zone 1 payload: Casting output, 6-stage throughput (Netto to Gudang Jadi), warehouse receipts, and order statuses.
     *
     * @return array<string, mixed>
     */
    protected function buildZone1ExecutiveSummary(string $todayStr, ?User $user, ?string $scope): array
    {
        // 1. Casting Output Today (Reconciles with Report Service stage: cor)
        $corQuery = SandCastingCastingResultLine::query()
            ->with(['castingResult', 'productionPlan'])
            ->whereHas('castingResult', function ($q) use ($todayStr) {
                $q->whereDate('cast_date', $todayStr);
            });

        if ($scope) {
            $corQuery->whereHas('productionPlan', function ($p) use ($scope) {
                $p->where('product_scope', $scope);
            });
        }

        $corLines = $corQuery->get();
        $goodCorPcs = (int) $corLines->sum('qty_good');
        $rejectCorPcs = (int) $corLines->sum('qty_reject');

        $goodCorKg = 0.0;
        $rejectCorKg = 0.0;
        foreach ($corLines as $line) {
            $w = $this->resolveEffectiveUnitWeight($line);
            $goodCorKg += ((int) $line->qty_good * $w);
            $rejectCorKg += ((int) $line->qty_reject * $w);
        }
        $goodCorTon = round($goodCorKg / 1000, 2);
        $rejectCorTon = round($rejectCorKg / 1000, 2);

        $distinctHeatCount = $corLines->pluck('sand_casting_casting_result_id')->unique()->count();

        // 2. Daily Throughput by Stage (Reuses ProductionReportService for 100% reconciliation)
        $reportFilters = [
            'date_from' => $todayStr,
            'date_to' => $todayStr,
            'stage' => 'all',
        ];

        // Specific access exception for adminqcflange@peroniks.com and SPV users on Zone 1 throughput chart
        if (self::shouldBypassZone1ThroughputScope($user)) {
            $reportFilters['scope'] = null;
        }

        $reportDataset = $this->reportService->getProductionDataset($reportFilters, $user, includeDetails: false);

        /** @var Collection $stageSummaries */
        $stageSummaries = $reportDataset['stage_summaries'] ?? collect();

        $throughputStages = [];
        foreach ($stageSummaries as $stg) {
            $stgKey = (string) $stg['stage'];
            if ($stgKey === 'cor') {
                continue; // Phase 5G: Exclude Cor stage from Zone 1 throughput chart
            }
            $weightKg = (float) $stg['weight_kg'];
            $throughputStages[] = [
                'stage' => $stgKey,
                'label' => (string) $stg['stage_label'],
                'order' => (int) $stg['stage_order'],
                'ktr_count' => (int) $stg['ktr_count'],
                'input_pcs' => (int) ($stg['input_pcs'] ?? 0),
                'good_pcs' => (int) $stg['good_pcs'],
                'good_kg' => round($weightKg, 4),
                'weight_kg' => round($weightKg, 4),
                'good_ton' => round($weightKg / 1000, 2),
                'good_tonnage' => round($weightKg / 1000, 2),
                'defect_pcs' => (int) $stg['defect_pcs'],
                'defect_kg' => round((float) ($stg['defect_kg'] ?? 0.0), 4),
                'missing_weight_count' => (int) ($stg['missing_weight_count'] ?? 0),
                'defect_rate' => (float) $stg['defect_rate'],
                'defect_rate_pct' => (float) $stg['defect_rate'],
                'breakdown' => [
                    'local' => [
                        'pcs' => (int) ($stg['breakdown']['local']['pcs'] ?? 0),
                        'kg' => round((float) ($stg['breakdown']['local']['kg'] ?? 0.0), 4),
                    ],
                    'export' => [
                        'pcs' => (int) ($stg['breakdown']['export']['pcs'] ?? 0),
                        'kg' => round((float) ($stg['breakdown']['export']['kg'] ?? 0.0), 4),
                    ],
                    'unclassified' => [
                        'pcs' => (int) ($stg['breakdown']['unclassified']['pcs'] ?? 0),
                        'kg' => round((float) ($stg['breakdown']['unclassified']['kg'] ?? 0.0), 4),
                    ],
                ],
            ];
        }

        // 3. Warehouse Receipt Today (Gudang Jadi terminal output)
        $gdSummary = $stageSummaries->firstWhere('stage', 'gudang_jadi');
        $gdWeightKg = (float) ($gdSummary['weight_kg'] ?? 0.0);
        $warehouseReceiptToday = [
            'checkpoint_code' => 'GUDANG_RECEIVE',
            'is_terminal' => true,
            'ktr_count' => (int) ($gdSummary['ktr_count'] ?? 0),
            'ktr_received_today' => (int) ($gdSummary['ktr_count'] ?? 0),
            'good_pcs' => (int) ($gdSummary['good_pcs'] ?? 0),
            'good_kg' => round($gdWeightKg, 4),
            'weight_kg' => round($gdWeightKg, 4),
            'good_ton' => round($gdWeightKg / 1000, 2),
            'good_tonnage' => round($gdWeightKg / 1000, 2),
        ];

        // 4. Production Code Health & Plan (PO) Health Summary
        $statusRows = $this->statusService->getAggregatedRows(['status' => 'all'], $user);
        $activePlanCount = 0;
        $completedPlanCount = 0;
        $corShortageCount = 0;
        $activeCodes = [];
        $completedCodes = [];
        $allCodes = [];

        foreach ($statusRows as $row) {
            $code = (string) ($row['code'] ?? '');
            if ($code !== '') {
                $allCodes[$code] = true;
            }

            if (($row['status'] ?? '') === 'ACTIVE') {
                $activePlanCount++;
                if ($code !== '') {
                    $activeCodes[$code] = true;
                }
            } elseif (($row['status'] ?? '') === 'COMPLETED') {
                $completedPlanCount++;
                if ($code !== '') {
                    $completedCodes[$code] = true;
                }
            }

            if (($row['cor_indicator'] ?? '') === 'COR') {
                $corShortageCount++;
            }
        }

        $productionCodeHealth = [
            'active_production_code_count' => count($activeCodes),
            'cor_shortage_count' => $corShortageCount,
            'completed_production_code_count' => count($completedCodes),
            'total_production_code_count' => count($allCodes),
            'active_plan_count' => $activePlanCount,
            'completed_plan_count' => $completedPlanCount,
            'total_plan_count' => count($statusRows),
        ];

        return [
            'date' => $todayStr,
            'casting_today' => [
                'good_pcs' => $goodCorPcs,
                'good_kg' => round($goodCorKg, 4),
                'good_ton' => $goodCorTon,
                'good_tonnage' => $goodCorTon,
                'reject_pcs' => $rejectCorPcs,
                'reject_kg' => round($rejectCorKg, 4),
                'reject_ton' => $rejectCorTon,
                'reject_tonnage' => $rejectCorTon,
                'heat_count' => $distinctHeatCount,
            ],
            'warehouse_receipt_today' => $warehouseReceiptToday,
            'daily_throughput_stages' => $throughputStages,
            'production_code_health' => $productionCodeHealth,
            'production_plans_summary' => [
                'total_count' => count($statusRows),
                'active_count' => $activePlanCount,
                'completed_count' => $completedPlanCount,
                'cor_shortage_count' => $corShortageCount,
            ],
        ];
    }

    // =========================================================================
    // ZONE 2: CURRENT WIP & PRODUCTION FLOW
    // =========================================================================

    /**
     * Compute official active WIP pipeline metrics for the 5 active stages (NETTO, BUBUT OD, BUBUT CNC, BOR, QC).
     * Single Source of Truth for both Zone 2 and Zone 4 WIP Snapshots.
     *
     * @param  string|null  $scope  Optional product scope (e.g. 'FLANGE_STAINLESS', null/'all' for unscoped)
     * @return array{
     *     stages: array<string, array{
     *         stage: string,
     *         label: string,
     *         order: int,
     *         qty_pcs: int,
     *         wip_pcs: int,
     *         weight_kg: float,
     *         wip_ton: float,
     *         ktr_count: int,
     *         percentage: float,
     *         details: array{
     *             stage: string,
     *             stage_label: string,
     *             scope: string,
     *             lines_count: int,
     *             sample_ktrs: array
     *         }
     *     }>,
     *     total_active_wip_pcs: int,
     *     total_active_wip_ton: float,
     *     watchlist_candidates: array
     * }
     */
    public function getZone2ActiveWipPipelineData(?string $scope = null): array
    {
        $wipStagesMap = [
            'netto' => ['label' => 'Netto', 'order' => 2],
            'bubut_od' => ['label' => 'Bubut OD', 'order' => 3],
            'bubut_cnc' => ['label' => 'Bubut CNC', 'order' => 4],
            'bor' => ['label' => 'Bor', 'order' => 5],
            'qc' => ['label' => 'QC', 'order' => 6],
        ];

        $linesQuery = SandCastingCastingResultLine::query()
            ->whereIn('current_stage', array_keys($wipStagesMap))
            ->with([
                'castingResult',
                'productionPlan',
                'castingOrderLine.castingOrder',
                'stageExecutions' => fn ($q) => $q->orderBy('executed_at', 'asc')->orderBy('id', 'asc'),
            ]);

        if ($scope && $scope !== 'all') {
            $linesQuery->whereHas('productionPlan', function ($p) use ($scope) {
                $p->where('product_scope', $scope);
            });
        }

        $activeLines = $linesQuery->get();

        $stagePcs = [];
        $stageKg = [];
        $stageKtrCount = [];
        $stageKtrDetails = [];
        $stageBreakdown = [];
        $stageLineStats = [];
        $categoryMap = \App\Models\Customer::getCategoryMap();

        foreach (array_keys($wipStagesMap) as $stgKey) {
            $stagePcs[$stgKey] = 0;
            $stageKg[$stgKey] = 0.0;
            $stageKtrCount[$stgKey] = 0;
            $stageKtrDetails[$stgKey] = [];
            $stageBreakdown[$stgKey] = [
                'local' => ['pcs' => 0, 'kg' => 0.0],
                'export' => ['pcs' => 0, 'kg' => 0.0],
                'unclassified' => ['pcs' => 0, 'kg' => 0.0],
            ];
            $stageLineStats[$stgKey] = [
                'lines' => [
                    1 => ['wip_pcs' => 0, 'weight_kg' => 0.0],
                    2 => ['wip_pcs' => 0, 'weight_kg' => 0.0],
                    3 => ['wip_pcs' => 0, 'weight_kg' => 0.0],
                    4 => ['wip_pcs' => 0, 'weight_kg' => 0.0],
                ],
                'unassigned' => ['wip_pcs' => 0, 'weight_kg' => 0.0],
            ];
        }

        foreach ($activeLines as $line) {
            $stage = (string) $line->current_stage;
            if (! isset($wipStagesMap[$stage])) {
                continue;
            }

            // Centralized usable input qty (0 if halted/confirmed 0)
            $usableQty = $this->statusService->resolveKtrUsableQty($line);
            if ($usableQty <= 0) {
                continue;
            }

            $w = $this->resolveEffectiveUnitWeight($line);
            $lineWeight = ($usableQty * $w);

            $stagePcs[$stage] += $usableQty;
            $stageKg[$stage] += $lineWeight;
            $stageKtrCount[$stage]++;

            $rawLineNumber = $line->productionPlan?->line_number;
            if ($rawLineNumber !== null && in_array((int) $rawLineNumber, [1, 2, 3, 4], true)) {
                $ln = (int) $rawLineNumber;
                $stageLineStats[$stage]['lines'][$ln]['wip_pcs'] += $usableQty;
                $stageLineStats[$stage]['lines'][$ln]['weight_kg'] += $lineWeight;
            } else {
                $stageLineStats[$stage]['unassigned']['wip_pcs'] += $usableQty;
                $stageLineStats[$stage]['unassigned']['weight_kg'] += $lineWeight;
            }

            $custName = $line->productionPlan?->customer ?: ($line->castingOrderLine?->customer ?? '');
            $cat = \App\Models\Customer::resolveCategory($custName, $categoryMap);
            $catKey = strtolower($cat);
            if (! isset($stageBreakdown[$stage][$catKey])) {
                $catKey = 'unclassified';
            }

            $stageBreakdown[$stage][$catKey]['pcs'] += $usableQty;
            $stageBreakdown[$stage][$catKey]['kg'] += $lineWeight;

            $stageKtrDetails[$stage][] = [
                'ktr_id' => $line->id,
                'traveler_number' => (string) $line->traveler_number,
                'heat_number' => (string) ($line->castingResult?->heat_number ?? '-'),
                'production_code' => (string) ($line->productionPlan?->code ?? $line->castingOrderLine?->code ?? '-'),
                'usable_pcs' => $usableQty,
                'unit_weight_kg' => $w,
                'total_kg' => round($lineWeight, 4),
            ];
        }

        $stages = [];
        $totalActiveWipTon = 0.0;
        $totalActiveWipPcs = 0;

        foreach ($wipStagesMap as $stgKey => $info) {
            $kg = $stageKg[$stgKey];
            $ton = round($kg / 1000, 2);
            $pcs = $stagePcs[$stgKey];
            $ktr = $stageKtrCount[$stgKey];

            $totalActiveWipTon += $ton;
            $totalActiveWipPcs += $pcs;

            $roundLocalKg = round((float) $stageBreakdown[$stgKey]['local']['kg'], 4);
            $roundExportKg = round((float) $stageBreakdown[$stgKey]['export']['kg'], 4);
            $roundUnclassKg = round((float) $stageBreakdown[$stgKey]['unclassified']['kg'], 4);
            $totalStageKg = round($kg, 4);

            $diff = round($totalStageKg - ($roundLocalKg + $roundExportKg + $roundUnclassKg), 4);
            if ($diff !== 0.0) {
                if ($roundLocalKg > 0) {
                    $roundLocalKg = round($roundLocalKg + $diff, 4);
                } elseif ($roundExportKg > 0) {
                    $roundExportKg = round($roundExportKg + $diff, 4);
                } elseif ($roundUnclassKg > 0) {
                    $roundUnclassKg = round($roundUnclassKg + $diff, 4);
                }
            }

            $breakdownFinal = [
                'local' => [
                    'pcs' => (int) $stageBreakdown[$stgKey]['local']['pcs'],
                    'kg' => $roundLocalKg,
                ],
                'export' => [
                    'pcs' => (int) $stageBreakdown[$stgKey]['export']['pcs'],
                    'kg' => $roundExportKg,
                ],
                'unclassified' => [
                    'pcs' => (int) $stageBreakdown[$stgKey]['unclassified']['pcs'],
                    'kg' => $roundUnclassKg,
                ],
            ];

            $lineDistRows = [];
            foreach ([1, 2, 3, 4] as $ln) {
                $lPcs = (int) $stageLineStats[$stgKey]['lines'][$ln]['wip_pcs'];
                $lKgRaw = (float) $stageLineStats[$stgKey]['lines'][$ln]['weight_kg'];
                $lTon = round($lKgRaw / 1000, 2);
                $lPct = $kg > 0 ? round(($lKgRaw / $kg) * 100, 1) : 0.0;

                $lineDistRows[] = [
                    'line_number' => $ln,
                    'label' => "Line {$ln}",
                    'wip_pcs' => $lPcs,
                    'weight_kg' => $lKgRaw,
                    'wip_ton' => $lTon,
                    'weight_pct' => $lPct,
                ];
            }

            $uPcs = (int) $stageLineStats[$stgKey]['unassigned']['wip_pcs'];
            $uKgRaw = (float) $stageLineStats[$stgKey]['unassigned']['weight_kg'];
            $uTon = round($uKgRaw / 1000, 2);
            $uPct = $kg > 0 ? round(($uKgRaw / $kg) * 100, 1) : 0.0;

            $lineDistribution = [
                'lines' => $lineDistRows,
                'unassigned' => [
                    'label' => 'UNASSIGNED',
                    'wip_pcs' => $uPcs,
                    'weight_kg' => $uKgRaw,
                    'wip_ton' => $uTon,
                    'weight_pct' => $uPct,
                ],
            ];

            $stages[$stgKey] = [
                'stage' => $stgKey,
                'label' => $info['label'],
                'order' => $info['order'],
                'qty_pcs' => $pcs,
                'wip_pcs' => $pcs,
                'weight_kg' => round($kg, 4),
                'raw_weight_kg' => $kg,
                'wip_ton' => $ton,
                'ktr_count' => $ktr,
                'percentage' => 0.0,
                'breakdown' => $breakdownFinal,
                'line_distribution' => $lineDistribution,
                'details' => [
                    'stage' => $stgKey,
                    'stage_label' => $info['label'],
                    'scope' => $scope ?: 'all',
                    'breakdown' => $breakdownFinal,
                    'lines_count' => count($stageKtrDetails[$stgKey]),
                    'sample_ktrs' => array_slice($stageKtrDetails[$stgKey], 0, 10),
                ],
            ];
        }

        $totalActiveWipTon = round($totalActiveWipTon, 2);

        foreach ($stages as $stgKey => &$stg) {
            $stg['percentage'] = $totalActiveWipTon > 0 ? round(($stg['wip_ton'] / $totalActiveWipTon) * 100, 1) : 0.0;
        }
        unset($stg);

        return [
            'stages' => $stages,
            'total_active_wip_pcs' => $totalActiveWipPcs,
            'total_active_wip_ton' => $totalActiveWipTon,
        ];
    }

    /**
     * Get all distinct product scopes available in Sand Casting for snapshot capture.
     *
     * @return array<string>
     */
    public function getDistinctProductScopesForSnapshot(): array
    {
        $planScopes = ProductionPlan::query()
            ->where('production_domain', ProductionPlan::DOMAIN_SAND_CASTING)
            ->whereNotNull('product_scope')
            ->where('product_scope', '!=', '')
            ->distinct()
            ->pluck('product_scope')
            ->all();

        $allScopes = array_unique(array_filter($planScopes));
        sort($allScopes);

        return array_values($allScopes);
    }

    /**
     * Build Zone 2 payload: Pipeline stages, physical WIP donut data, and line distribution.
     *
     * @return array<string, mixed>
     */
    protected function buildZone2WipAndFlow(string $todayStr, ?User $user, ?string $scope): array
    {
        $pipelineData = $this->getZone2ActiveWipPipelineData($scope);

        return [
            'total_active_wip_pcs' => $pipelineData['total_active_wip_pcs'],
            'total_active_wip_ton' => $pipelineData['total_active_wip_ton'],
            'wip_distribution' => array_values($pipelineData['stages']),
            'terminal_stage' => [
                'stage' => 'gudang_jadi',
                'label' => 'Gudang Jadi (Terminal)',
                'is_wip' => false,
                'note' => 'Tahap terminal dikeluarkan dari perhitungan WIP aktif.',
            ],
        ];
    }

    // =========================================================================
    // ZONE 3: QUALITY, DEFECT & ACTION BACKLOG
    // =========================================================================

    /**
     * Build Zone 3 payload: 3 distinct backlog action cards, defects today, breakdown, and 7-day trend.
     *
     * @return array<string, mixed>
     */
    protected function buildZone3QualityAndAction(string $todayStr, ?User $user, ?string $scope): array
    {
        $activationCutoff = config('sand_casting.auto_nihil.activation_date', '2026-10-09');

        // 1. Action Cards (Isolated state queries)
        $baseExecQuery = SandCastingStageExecution::query()
            ->with(['castingResultLine.productionPlan']);

        if ($scope) {
            $baseExecQuery->whereHas('castingResultLine.productionPlan', function ($p) use ($scope) {
                $p->where('product_scope', $scope);
            });
        }

        $hasAutoNihil = $this->hasAutoNihilColumn();
        $hasInspectionDate = $this->hasInspectionDateColumn();

        // Card 1: WAITING_DEFECT (PPIC belum catat defect)
        $unrecordedQuery = (clone $baseExecQuery)
            ->where('status', SandCastingStageExecution::STATUS_WAITING_DEFECT)
            ->where(function ($q) use ($activationCutoff) {
                $q->whereNull('physical_done_at')
                    ->orWhere('physical_done_at', '>=', $activationCutoff);
            });

        if ($hasAutoNihil) {
            $unrecordedQuery->where('is_auto_nihil', false);
        }

        $unrecordedExecs = $unrecordedQuery->get();

        $unrecordedCard = [
            'status_code' => 'WAITING_DEFECT',
            'title' => 'Belum Dicatat PPIC',
            'ktr_count' => $unrecordedExecs->count(),
            'pcs_waiting' => (int) $unrecordedExecs->sum('input_qty'),
            'action_route' => 'sand-casting.defects.index',
        ];

        // Card 2: Auto-Nihil Menunggu QC (is_auto_nihil = true, WAITING_QC)
        if ($hasAutoNihil) {
            $autoNihilExecs = (clone $baseExecQuery)
                ->where('is_auto_nihil', true)
                ->where('status', SandCastingStageExecution::STATUS_WAITING_QC)
                ->get();
        } else {
            $autoNihilExecs = collect();
        }

        $autoNihilCard = [
            'status_code' => 'AUTO_NIHIL_WAITING_QC',
            'title' => 'Auto-Nihil Menunggu QC',
            'ktr_count' => $autoNihilExecs->count(),
            'pcs_defect' => 0,
            'is_system_timeout' => true,
            'note' => 'Penutupan otomatis timeout 5 hari kalender. Belum diverifikasi QC fisik.',
            'action_route' => 'sand-casting.qc-defects.index',
        ];

        // Card 3: Defect Riil Menunggu QC (is_auto_nihil = false, WAITING_QC)
        $ppicDefectQuery = (clone $baseExecQuery)
            ->where('status', SandCastingStageExecution::STATUS_WAITING_QC);

        if ($hasAutoNihil) {
            $ppicDefectQuery->where('is_auto_nihil', false);
        }

        $ppicDefectExecs = $ppicDefectQuery->get();

        $ppicDefectCard = [
            'status_code' => 'DEFECT_WAITING_QC',
            'title' => 'Defect Menunggu QC',
            'ktr_count' => $ppicDefectExecs->count(),
            'pcs_defect' => (int) $ppicDefectExecs->sum('defect_qty'),
            'action_route' => 'sand-casting.qc-defects.index',
        ];

        // Pre-Activation Backlog (< 2026-10-09)
        $preActivationExecs = (clone $baseExecQuery)
            ->where('status', SandCastingStageExecution::STATUS_WAITING_DEFECT)
            ->whereNotNull('physical_done_at')
            ->where('physical_done_at', '<', $activationCutoff)
            ->get();

        $preActivationCard = [
            'status_code' => 'PRE_ACTIVATION_BACKLOG',
            'title' => 'Backlog Historis (< 09/10/2026)',
            'ktr_count' => $preActivationExecs->count(),
            'pcs_waiting' => (int) $preActivationExecs->sum('input_qty'),
            'note' => 'Data historis sebelum aktivasi kebijakan dilindungi dari Auto-Nihil.',
        ];

        // 2. Defects Today (Inspection basis with agreed fallback hierarchy: inspection_date -> physical_done_at -> cast_date -> defect_entered_at -> qc_verified_at)
        $todayDefectExecs = (clone $baseExecQuery)
            ->with([
                'castingResultLine.castingResult',
                'castingResultLine.productionPlan',
                'defects.defectType',
            ])
            ->whereEffectiveDefectDate($todayStr)
            ->where('defect_qty', '>', 0)
            ->get();

        $totalDefectTodayPcs = (int) $todayDefectExecs->sum('defect_qty');
        $totalDefectTodayTon = 0.0;
        foreach ($todayDefectExecs as $e) {
            $line = $e->castingResultLine;
            $w = $line ? $this->resolveEffectiveUnitWeight($line) : 0.0;
            $totalDefectTodayTon += ((int) $e->defect_qty * $w);
        }
        $totalDefectTodayTon = round($totalDefectTodayTon / 1000, 2);

        // A. Confirmed breakdown from CONFIRMED executions
        $confirmedExecsToday = $todayDefectExecs->where('status', SandCastingStageExecution::STATUS_CONFIRMED);
        $confirmedDefects = $confirmedExecsToday->flatMap->defects;
        $confirmedTotalPcs = (int) $confirmedDefects->sum('qty');

        $groupedConfirmedBreakdown = $confirmedDefects->groupBy('defect_type_id');
        $verifiedBreakdown = [];

        foreach ($groupedConfirmedBreakdown as $typeId => $items) {
            /** @var DefectType|null $typeModel */
            $typeModel = $items->first()?->defectType;
            $qty = (int) $items->sum('qty');
            $pct = $confirmedTotalPcs > 0 ? round(($qty / $confirmedTotalPcs) * 100, 1) : 0.0;

            $verifiedBreakdown[] = [
                'defect_type_id' => (int) $typeId,
                'name' => (string) ($typeModel?->name ?? 'Lain-lain'),
                'department' => (string) ($typeModel?->department ?? '-'),
                'qty_pcs' => $qty,
                'percentage' => $pct,
            ];
        }

        usort($verifiedBreakdown, fn ($a, $b) => $b['qty_pcs'] <=> $a['qty_pcs']);

        // B. Provisional Draft breakdown from WAITING_QC executions
        $waitingQcExecsToday = $todayDefectExecs->where('status', SandCastingStageExecution::STATUS_WAITING_QC);
        $draftDefects = $waitingQcExecsToday->flatMap->defects;
        $draftTotalPcs = (int) $draftDefects->sum('qty');

        $groupedDraftBreakdown = $draftDefects->groupBy('defect_type_id');
        $draftBreakdown = [];

        foreach ($groupedDraftBreakdown as $typeId => $items) {
            /** @var DefectType|null $typeModel */
            $typeModel = $items->first()?->defectType;
            $qty = (int) $items->sum('qty');
            $pct = $draftTotalPcs > 0 ? round(($qty / $draftTotalPcs) * 100, 1) : 0.0;

            $draftBreakdown[] = [
                'defect_type_id' => (int) $typeId,
                'name' => (string) ($typeModel?->name ?? 'Lain-lain'),
                'department' => (string) ($typeModel?->department ?? '-'),
                'qty_pcs' => $qty,
                'percentage' => $pct,
            ];
        }

        usort($draftBreakdown, fn ($a, $b) => $b['qty_pcs'] <=> $a['qty_pcs']);

        // C. Sisa defect PPIC yang belum diklasifikasikan (unallocated = max(0, defect_qty PPIC - draft breakdown tersimpan))
        $unallocatedBreakdownPcs = 0;
        foreach ($todayDefectExecs as $e) {
            $ppicQty = (int) $e->defect_qty;
            if ($e->status === SandCastingStageExecution::STATUS_CONFIRMED) {
                // Confirmed executions are fully categorized
                continue;
            } elseif ($e->status === SandCastingStageExecution::STATUS_WAITING_QC) {
                $savedDraftQty = (int) $e->defects->sum('qty');
                $unallocatedBreakdownPcs += max(0, $ppicQty - $savedDraftQty);
            } else {
                // WAITING_DEFECT, etc.
                $unallocatedBreakdownPcs += $ppicQty;
            }
        }

        // 3. 7-Day Defect Trend (Consecutive 7 calendar days with agreed date hierarchy)
        $trendDays = [];
        for ($i = 6; $i >= 0; $i--) {
            $targetDate = Carbon::parse($todayStr, self::TIMEZONE)->subDays($i)->toDateString();
            $dayLabel = Carbon::parse($targetDate, self::TIMEZONE)->format('d M');

            $dayExecs = (clone $baseExecQuery)
                ->whereEffectiveDefectDate($targetDate)
                ->where('defect_qty', '>', 0)
                ->get();

            $dayPcs = (int) $dayExecs->sum('defect_qty');
            $dayTon = 0.0;
            foreach ($dayExecs as $de) {
                $line = $de->castingResultLine;
                $w = $line ? $this->resolveEffectiveUnitWeight($line) : 0.0;
                $dayTon += ((int) $de->defect_qty * $w);
            }

            $trendDays[] = [
                'date' => $targetDate,
                'day_label' => $dayLabel,
                'defect_pcs' => $dayPcs,
                'defect_ton' => round($dayTon / 1000, 2),
                'defect_tonnage' => round($dayTon / 1000, 2),
            ];
        }

        // 4. Top Action Required Items (Up to 5 actionable KTRs)
        $topActionItems = $this->resolveTopActionItems($scope);

        // 5. Phase 5D: 30-Day Quality Analytics (Trend, Contribution, Overall Donut, Per-Stage Donuts)
        $analytics30Days = $this->build30DayQualityAnalytics($todayStr, $scope, $baseExecQuery);

        return [
            'action_cards' => [
                'unrecorded_defects' => $unrecordedCard,
                'auto_nihil_waiting_qc' => $autoNihilCard,
                'ppic_defect_waiting_qc' => $ppicDefectCard,
                'pre_activation_backlog' => $preActivationCard,
            ],
            'defects_today' => [
                'total_defect_pcs' => $totalDefectTodayPcs,
                'ppic_defect_pcs' => $totalDefectTodayPcs,
                'total_defect_ton' => $totalDefectTodayTon,
                'total_defect_tonnage' => $totalDefectTodayTon,
                'verified_breakdown' => $verifiedBreakdown,
                'confirmed_breakdown' => $verifiedBreakdown,
                'confirmed_defect_pcs' => $confirmedTotalPcs,
                'draft_breakdown' => $draftBreakdown,
                'draft_breakdown_pcs' => $draftTotalPcs,
                'unallocated_defect_pcs' => $unallocatedBreakdownPcs,
                'unverified_breakdown_pcs' => $unallocatedBreakdownPcs,
                'verified_source_label' => 'Berdasarkan Verifikasi QC (CONFIRMED)',
            ],
            'defect_trend_7_days' => $trendDays,
            'top_action_items' => $topActionItems,

            // Phase 5D & 5E Quality Analytics Keys (30 Days - Weight & PCS)
            'defect_trend_30_days' => $analytics30Days['defect_trend_30_days'],
            'stage_defect_contribution' => $analytics30Days['stage_defect_contribution'],
            'overall_defect_types' => $analytics30Days['overall_defect_types'],
            'stage_defect_types' => $analytics30Days['stage_defect_types'],
            'quality_analytics_summary' => [
                'total_verified_pcs' => $analytics30Days['total_verified_pcs'],
                'total_estimated_defect_kg' => $analytics30Days['total_estimated_defect_kg'],
                'valid_weight_pcs' => $analytics30Days['valid_weight_pcs'],
                'unavailable_weight_pcs' => $analytics30Days['unavailable_weight_pcs'],
                'weight_coverage_pct' => $analytics30Days['weight_coverage_pct'],
                'unweighted_records_count' => $analytics30Days['unweighted_records_count'],
                'is_weight_fully_available' => $analytics30Days['is_weight_fully_available'],
                'period_days' => 30,
                'period_start' => Carbon::parse($todayStr, self::TIMEZONE)->subDays(29)->toDateString(),
                'period_end' => $todayStr,
            ],
        ];
    }

    /**
     * Build 30-day Quality Analytics: 30-day daily trend, 6-stage defect contribution,
     * overall defect types composition, and per-stage defect types composition.
     * Primary metrics are in KG (estimated_defect_kg), with PCS as companion metric.
     * Uses only QC-verified defects (STATUS_CONFIRMED).
     *
     * @return array<string, mixed>
     */
    protected function build30DayQualityAnalytics(string $todayStr, ?string $scope, $baseExecQuery): array
    {
        $startDateStr = Carbon::parse($todayStr, self::TIMEZONE)->subDays(29)->toDateString();
        $endDateStr = $todayStr;

        // 6 Standard Process Stages for Quality Analytics
        $stageDefs = [
            'netto' => 'Netto',
            'bubut_od' => 'Bubut OD',
            'bubut_cnc' => 'Bubut CNC',
            'bor' => 'Bor',
            'qc' => 'QC',
            'gudang_jadi' => 'Gudang Jadi',
        ];

        // Fetch all confirmed executions within the 30-day window with their defects & defectType
        $confirmedQuery = (clone $baseExecQuery)
            ->where('status', SandCastingStageExecution::STATUS_CONFIRMED)
            ->whereEffectiveDefectDateBetween($startDateStr, $endDateStr)
            ->with(['defects.defectType', 'castingResultLine.castingResult', 'castingResultLine.productionPlan']);

        $confirmedExecs = $confirmedQuery->get();

        // Also query executions (any status) within 30-day window to identify active inspection dates
        $activityDates = (clone $baseExecQuery)
            ->with(['castingResultLine.castingResult'])
            ->whereEffectiveDefectDateBetween($startDateStr, $endDateStr)
            ->get();

        $activeDatesSet = [];
        foreach ($activityDates as $act) {
            $d = $act->resolveEffectiveDefectDate();
            if ($d) {
                $activeDatesSet[$d] = true;
            }
        }

        // Map confirmed executions by effective date
        $confirmedByDate = [];
        foreach ($confirmedExecs as $ce) {
            $d = $ce->resolveEffectiveDefectDate();
            if ($d) {
                $confirmedByDate[$d][] = $ce;
            }
        }

        // 1. 30-Day Daily Defect Trend (KG primary, PCS secondary)
        $trend30Days = [];
        for ($i = 29; $i >= 0; $i--) {
            $targetDate = Carbon::parse($todayStr, self::TIMEZONE)->subDays($i)->toDateString();
            $dayLabel = Carbon::parse($targetDate, self::TIMEZONE)->format('d M');

            $hasActivity = isset($activeDatesSet[$targetDate]) || isset($confirmedByDate[$targetDate]);

            if (! $hasActivity) {
                $trend30Days[] = [
                    'date' => $targetDate,
                    'day_label' => $dayLabel,
                    'defect_pcs' => null,
                    'estimated_defect_kg' => null,
                    'is_data_available' => false,
                    'is_weight_available' => false,
                    'valid_weight_pcs' => 0,
                    'unavailable_weight_pcs' => 0,
                    'is_weight_complete' => true,
                    'status' => 'no_data',
                ];
            } else {
                $dayExecs = $confirmedByDate[$targetDate] ?? [];
                $dayPcs = 0;
                $dayValidKg = 0.0;
                $dayValidPcs = 0;
                $dayUnavailablePcs = 0;

                foreach ($dayExecs as $de) {
                    $qty = (int) $de->defect_qty;
                    $dayPcs += $qty;

                    $unitWeight = $this->resolveEffectiveUnitWeightKg($de->castingResultLine);
                    if ($unitWeight !== null && $unitWeight > 0) {
                        $dayValidKg += ($qty * $unitWeight);
                        $dayValidPcs += $qty;
                    } else {
                        $dayUnavailablePcs += $qty;
                    }
                }

                $hasDefect = ($dayPcs > 0);
                $isWeightAvail = ($dayValidPcs > 0 || ! $hasDefect);

                $trend30Days[] = [
                    'date' => $targetDate,
                    'day_label' => $dayLabel,
                    'defect_pcs' => $dayPcs,
                    'estimated_defect_kg' => $isWeightAvail ? round($dayValidKg, 2) : null,
                    'is_data_available' => true,
                    'is_weight_available' => $isWeightAvail,
                    'valid_weight_pcs' => $dayValidPcs,
                    'unavailable_weight_pcs' => $dayUnavailablePcs,
                    'is_weight_complete' => ($dayUnavailablePcs === 0),
                    'status' => $hasDefect ? 'has_defect' : 'zero_defect',
                ];
            }
        }

        // 2. 6-Stage Defect Contribution (KG % primary, PCS % secondary)
        $stageStats = [];
        foreach ($stageDefs as $k => $lbl) {
            $stageStats[$k] = [
                'pcs' => 0,
                'valid_kg' => 0.0,
                'valid_pcs' => 0,
                'unavailable_pcs' => 0,
            ];
        }

        $totalAllStagesPcs = 0;
        $totalAllStagesValidKg = 0.0;
        $totalAllStagesValidPcs = 0;
        $totalAllStagesUnavailablePcs = 0;
        $unweightedRecordsCount = 0;

        foreach ($confirmedExecs as $ce) {
            $stg = (string) $ce->stage;
            if (! isset($stageStats[$stg])) {
                continue;
            }

            $qty = (int) $ce->defect_qty;
            $stageStats[$stg]['pcs'] += $qty;
            $totalAllStagesPcs += $qty;

            $unitWeight = $this->resolveEffectiveUnitWeightKg($ce->castingResultLine);
            if ($unitWeight !== null && $unitWeight > 0) {
                $kg = $qty * $unitWeight;
                $stageStats[$stg]['valid_kg'] += $kg;
                $stageStats[$stg]['valid_pcs'] += $qty;
                $totalAllStagesValidKg += $kg;
                $totalAllStagesValidPcs += $qty;
            } else {
                $stageStats[$stg]['unavailable_pcs'] += $qty;
                $totalAllStagesUnavailablePcs += $qty;
                if ($qty > 0) {
                    $unweightedRecordsCount++;
                }
            }
        }

        $stageContribution = [];
        foreach ($stageDefs as $k => $lbl) {
            $pcs = $stageStats[$k]['pcs'];
            $validKg = $stageStats[$k]['valid_kg'];
            $validPcs = $stageStats[$k]['valid_pcs'];
            $unavailPcs = $stageStats[$k]['unavailable_pcs'];

            $pcsPct = ($totalAllStagesPcs > 0) ? round(($pcs / $totalAllStagesPcs) * 100, 1) : 0.0;
            $weightPct = ($totalAllStagesValidKg > 0) ? round(($validKg / $totalAllStagesValidKg) * 100, 1) : 0.0;

            $isWeightAvail = ($validPcs > 0 || $pcs === 0);
            $isComplete = ($unavailPcs === 0);

            $stageContribution[] = [
                'stage' => $k,
                'label' => $lbl,
                'defect_pcs' => $pcs,
                'pcs_defect' => $pcs,
                'estimated_defect_kg' => round($validKg, 2),
                'weight_kg' => round($validKg, 2),
                'pcs_contribution_pct' => $pcsPct,
                'weight_contribution_pct' => $weightPct,
                'percentage' => $weightPct,
                'valid_weight_pcs' => $validPcs,
                'unavailable_weight_pcs' => $unavailPcs,
                'is_weight_available' => $isWeightAvail,
                'is_weight_complete' => $isComplete,
            ];
        }

        // 3. Overall Defect Types & 6 Per-Stage Defect Types (KG primary)
        $allDefectItems = [];
        foreach ($confirmedExecs as $ce) {
            $stg = (string) $ce->stage;
            if (! isset($stageDefs[$stg])) {
                continue;
            }

            $unitWeight = $this->resolveEffectiveUnitWeightKg($ce->castingResultLine);
            $hasWeight = ($unitWeight !== null && $unitWeight > 0);

            foreach ($ce->defects as $defItem) {
                $qty = (int) $defItem->qty;
                $allDefectItems[] = [
                    'stage' => $stg,
                    'defect_type_id' => (int) $defItem->defect_type_id,
                    'name' => (string) ($defItem->defectType?->name ?? 'Lain-lain'),
                    'department' => (string) ($defItem->defectType?->department ?? '-'),
                    'qty' => $qty,
                    'unit_weight' => $hasWeight ? $unitWeight : null,
                    'has_weight' => $hasWeight,
                    'estimated_kg' => $hasWeight ? ($qty * $unitWeight) : 0.0,
                ];
            }
        }

        // Overall Defect Types
        $overallTypeGroups = collect($allDefectItems)->groupBy('defect_type_id');
        $overallDefectTypes = [];
        $totalOverallTypePcs = (int) collect($allDefectItems)->sum('qty');
        $totalOverallTypeValidKg = (float) collect($allDefectItems)->where('has_weight', true)->sum('estimated_kg');

        foreach ($overallTypeGroups as $typeId => $items) {
            $first = $items->first();
            $qty = (int) $items->sum('qty');
            $validItems = $items->where('has_weight', true);
            $validKg = (float) $validItems->sum('estimated_kg');
            $validPcs = (int) $validItems->sum('qty');
            $unavailPcs = $qty - $validPcs;

            $weightPct = ($totalOverallTypeValidKg > 0) ? round(($validKg / $totalOverallTypeValidKg) * 100, 1) : 0.0;
            $pcsPct = ($totalOverallTypePcs > 0) ? round(($qty / $totalOverallTypePcs) * 100, 1) : 0.0;

            $overallDefectTypes[] = [
                'defect_type_id' => (int) $typeId,
                'name' => $first['name'],
                'department' => $first['department'],
                'qty_pcs' => $qty,
                'estimated_defect_kg' => round($validKg, 2),
                'weight_percentage' => $weightPct,
                'pcs_percentage' => $pcsPct,
                'percentage' => $weightPct,
                'valid_weight_pcs' => $validPcs,
                'unavailable_weight_pcs' => $unavailPcs,
                'is_weight_available' => ($validPcs > 0 || $qty === 0),
            ];
        }

        usort($overallDefectTypes, function ($a, $b) {
            if ($b['estimated_defect_kg'] !== $a['estimated_defect_kg']) {
                return $b['estimated_defect_kg'] <=> $a['estimated_defect_kg'];
            }

            return $b['qty_pcs'] <=> $a['qty_pcs'];
        });

        // 6 Per-Stage Defect Types
        $stageDefectTypes = [];
        $itemsByStage = collect($allDefectItems)->groupBy('stage');

        foreach ($stageDefs as $k => $lbl) {
            $stageItems = $itemsByStage->get($k, collect());
            $stageTotalPcs = (int) $stageItems->sum('qty');
            $stageValidItems = $stageItems->where('has_weight', true);
            $stageTotalValidKg = (float) $stageValidItems->sum('estimated_kg');
            $stageTotalValidPcs = (int) $stageValidItems->sum('qty');
            $stageUnavailPcs = $stageTotalPcs - $stageTotalValidPcs;

            $typeGroups = $stageItems->groupBy('defect_type_id');
            $typesList = [];

            foreach ($typeGroups as $typeId => $items) {
                $first = $items->first();
                $qty = (int) $items->sum('qty');
                $tValidItems = $items->where('has_weight', true);
                $tValidKg = (float) $tValidItems->sum('estimated_kg');
                $tValidPcs = (int) $tValidItems->sum('qty');

                $weightPct = ($stageTotalValidKg > 0) ? round(($tValidKg / $stageTotalValidKg) * 100, 1) : 0.0;
                $pcsPct = ($stageTotalPcs > 0) ? round(($qty / $stageTotalPcs) * 100, 1) : 0.0;

                $typesList[] = [
                    'defect_type_id' => (int) $typeId,
                    'name' => $first['name'],
                    'department' => $first['department'],
                    'qty_pcs' => $qty,
                    'estimated_defect_kg' => round($tValidKg, 2),
                    'weight_percentage' => $weightPct,
                    'pcs_percentage' => $pcsPct,
                    'percentage' => $weightPct,
                    'valid_weight_pcs' => $tValidPcs,
                    'unavailable_weight_pcs' => $qty - $tValidPcs,
                    'is_weight_available' => ($tValidPcs > 0 || $qty === 0),
                ];
            }

            usort($typesList, function ($a, $b) {
                if ($b['estimated_defect_kg'] !== $a['estimated_defect_kg']) {
                    return $b['estimated_defect_kg'] <=> $a['estimated_defect_kg'];
                }

                return $b['qty_pcs'] <=> $a['qty_pcs'];
            });

            $stageDefectTypes[$k] = [
                'stage' => $k,
                'label' => $lbl,
                'total_pcs' => $stageTotalPcs,
                'total_estimated_defect_kg' => round($stageTotalValidKg, 2),
                'valid_weight_pcs' => $stageTotalValidPcs,
                'unavailable_weight_pcs' => $stageUnavailPcs,
                'is_weight_available' => ($stageTotalValidPcs > 0 || $stageTotalPcs === 0),
                'is_weight_complete' => ($stageUnavailPcs === 0),
                'types' => $typesList,
            ];
        }

        $coveragePct = ($totalAllStagesPcs > 0)
            ? round(($totalAllStagesValidPcs / $totalAllStagesPcs) * 100, 1)
            : 100.0;

        return [
            'defect_trend_30_days' => $trend30Days,
            'stage_defect_contribution' => $stageContribution,
            'overall_defect_types' => $overallDefectTypes,
            'stage_defect_types' => $stageDefectTypes,
            'total_verified_pcs' => $totalAllStagesPcs,
            'total_estimated_defect_kg' => round($totalAllStagesValidKg, 2),
            'valid_weight_pcs' => $totalAllStagesValidPcs,
            'unavailable_weight_pcs' => $totalAllStagesUnavailablePcs,
            'weight_coverage_pct' => $coveragePct,
            'unweighted_records_count' => $unweightedRecordsCount,
            'is_weight_fully_available' => ($totalAllStagesUnavailablePcs === 0),
        ];
    }

    // =========================================================================
    // ZONE 4: DAILY PRODUCTION THROUGHPUT TONNAGE (30 DAYS, 6 STAGES, DEFAULT QC)
    // =========================================================================

    /**
     * Build Zone 4: Daily Throughput (Weight in KG with 4 decimals & PCS) for 30 calendar days across 6 stages.
     * Default stage is 'qc'.
     *
     * @return array<string, mixed>
     */
    public function buildZone4DailyThroughputTonnage(string $todayStr, ?User $user, ?string $scope): array
    {
        $today = Carbon::parse($todayStr, self::TIMEZONE);
        $startDate = $today->copy()->subDays(29);
        $startDateStr = $startDate->toDateString();
        $endDateStr = $todayStr;

        $targetStages = [
            'netto' => 'NETTO',
            'bubut_od' => 'Bubut OD',
            'bubut_cnc' => 'Bubut CNC',
            'bor' => 'BOR',
            'qc' => 'QC',
            'gudang_jadi' => 'Gudang Jadi',
        ];

        // Query all completed stage executions in the 30-day window
        $execQuery = SandCastingStageExecution::query()
            ->with(['castingResultLine.castingResult', 'castingResultLine.productionPlan', 'castingResultLine.castingOrderLine'])
            ->whereIn('stage', array_keys($targetStages))
            ->whereNotNull('physical_done_at')
            ->whereDate('physical_done_at', '>=', $startDateStr)
            ->whereDate('physical_done_at', '<=', $endDateStr);

        if ($scope) {
            $execQuery->whereHas('castingResultLine.productionPlan', function ($p) use ($scope) {
                $p->where('product_scope', $scope);
            });
        }

        $executions = $execQuery->orderBy('physical_done_at', 'asc')->get();
        $categoryMap = \App\Models\Customer::getCategoryMap();

        // Generate 30 consecutive calendar days
        $calendarDays = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = $today->copy()->subDays($i);
            $calendarDays[] = [
                'date' => $date->toDateString(),
                'day_label' => $date->format('d M'),
            ];
        }

        $stagesData = [];

        foreach ($targetStages as $stageKey => $stageLabel) {
            $stgExecs = $executions->where('stage', $stageKey);

            $daily = [];
            $totalStageKg = 0.0;
            $totalStagePcs = 0;
            $totalStageKtr = 0;

            $stageBreakdownTotals = [
                'local' => ['pcs' => 0, 'kg' => 0.0],
                'export' => ['pcs' => 0, 'kg' => 0.0],
                'unclassified' => ['pcs' => 0, 'kg' => 0.0],
            ];

            $stageLineTotals = [
                1 => ['line_number' => 1, 'label' => 'Line 1', 'total_weight_kg' => 0.0, 'total_good_pcs' => 0, 'total_ktr_count' => 0],
                2 => ['line_number' => 2, 'label' => 'Line 2', 'total_weight_kg' => 0.0, 'total_good_pcs' => 0, 'total_ktr_count' => 0],
                3 => ['line_number' => 3, 'label' => 'Line 3', 'total_weight_kg' => 0.0, 'total_good_pcs' => 0, 'total_ktr_count' => 0],
                4 => ['line_number' => 4, 'label' => 'Line 4', 'total_weight_kg' => 0.0, 'total_good_pcs' => 0, 'total_ktr_count' => 0],
            ];
            $stageUnallocatedKg = 0.0;
            $stageUnallocatedPcs = 0;
            $stageUnallocatedKtr = 0;

            $seriesByLine = [
                1 => ['line_number' => 1, 'label' => 'Line 1', 'data' => [], 'pcs_data' => []],
                2 => ['line_number' => 2, 'label' => 'Line 2', 'data' => [], 'pcs_data' => []],
                3 => ['line_number' => 3, 'label' => 'Line 3', 'data' => [], 'pcs_data' => []],
                4 => ['line_number' => 4, 'label' => 'Line 4', 'data' => [], 'pcs_data' => []],
            ];

            foreach ($calendarDays as $dayInfo) {
                $dStr = $dayInfo['date'];
                $dayExecs = $stgExecs->filter(function ($e) use ($dStr) {
                    return $e->physical_done_at && $e->physical_done_at->toDateString() === $dStr;
                });

                // Anti double-count rule: group by sand_casting_casting_result_line_id
                $groupedByLine = $dayExecs->groupBy('sand_casting_casting_result_line_id');
                $dayKtrCount = $groupedByLine->count();

                $dayGoodPcs = 0;
                $dayGoodKg = 0.0;

                $dayBreakdown = [
                    'local' => ['pcs' => 0, 'kg' => 0.0],
                    'export' => ['pcs' => 0, 'kg' => 0.0],
                    'unclassified' => ['pcs' => 0, 'kg' => 0.0],
                ];

                $dayLines = [
                    1 => ['line_number' => 1, 'label' => 'Line 1', 'good_kg' => 0.0, 'good_pcs' => 0, 'ktr_count' => 0],
                    2 => ['line_number' => 2, 'label' => 'Line 2', 'good_kg' => 0.0, 'good_pcs' => 0, 'ktr_count' => 0],
                    3 => ['line_number' => 3, 'label' => 'Line 3', 'good_kg' => 0.0, 'good_pcs' => 0, 'ktr_count' => 0],
                    4 => ['line_number' => 4, 'label' => 'Line 4', 'good_kg' => 0.0, 'good_pcs' => 0, 'ktr_count' => 0],
                ];
                $dayUnallocatedKg = 0.0;
                $dayUnallocatedPcs = 0;
                $dayUnallocatedKtr = 0;

                foreach ($groupedByLine as $lineId => $lineExecs) {
                    $lineModel = $lineExecs->first()?->castingResultLine;
                    $w = $lineModel ? $this->resolveEffectiveUnitWeight($lineModel) : 0.0;

                    $effectiveGood = $lineModel
                        ? $this->quantityResolver->resolveEffectiveGoodQty($lineModel, $stageKey)
                        : (int) ($lineExecs->last()?->good_qty ?? 0);

                    $itemKg = ($effectiveGood * $w);
                    $dayGoodPcs += $effectiveGood;
                    $dayGoodKg += $itemKg;

                    $custName = $lineModel?->productionPlan?->customer ?: ($lineModel?->castingOrderLine?->customer ?? '');
                    $category = \App\Models\Customer::resolveCategory($custName, $categoryMap);
                    $catKey = strtolower($category);
                    if (! isset($dayBreakdown[$catKey])) {
                        $catKey = 'unclassified';
                    }

                    $dayBreakdown[$catKey]['pcs'] += $effectiveGood;
                    $dayBreakdown[$catKey]['kg'] += $itemKg;

                    $stageBreakdownTotals[$catKey]['pcs'] += $effectiveGood;
                    $stageBreakdownTotals[$catKey]['kg'] += $itemKg;

                    $planLine = $lineModel?->productionPlan?->line_number;
                    if ($planLine !== null && in_array((int) $planLine, [1, 2, 3, 4], true)) {
                        $ln = (int) $planLine;
                        $dayLines[$ln]['good_kg'] += $itemKg;
                        $dayLines[$ln]['good_pcs'] += $effectiveGood;
                        $dayLines[$ln]['ktr_count'] += 1;

                        $stageLineTotals[$ln]['total_weight_kg'] += $itemKg;
                        $stageLineTotals[$ln]['total_good_pcs'] += $effectiveGood;
                        $stageLineTotals[$ln]['total_ktr_count'] += 1;
                    } else {
                        $dayUnallocatedKg += $itemKg;
                        $dayUnallocatedPcs += $effectiveGood;
                        $dayUnallocatedKtr += 1;

                        $stageUnallocatedKg += $itemKg;
                        $stageUnallocatedPcs += $effectiveGood;
                        $stageUnallocatedKtr += 1;
                    }
                }

                foreach ([1, 2, 3, 4] as $ln) {
                    $dayLines[$ln]['good_kg'] = round($dayLines[$ln]['good_kg'], 4);
                    $seriesByLine[$ln]['data'][] = $dayLines[$ln]['good_kg'];
                    $seriesByLine[$ln]['pcs_data'][] = (int) $dayLines[$ln]['good_pcs'];
                }

                $roundLocalKg = round((float) $dayBreakdown['local']['kg'], 4);
                $roundExportKg = round((float) $dayBreakdown['export']['kg'], 4);
                $roundUnclassifiedKg = round((float) $dayBreakdown['unclassified']['kg'], 4);
                $totalDayKg = round($dayGoodKg, 4);

                $diff = round($totalDayKg - ($roundLocalKg + $roundExportKg + $roundUnclassifiedKg), 4);
                if ($diff !== 0.0) {
                    if ($roundLocalKg > 0) {
                        $roundLocalKg = round($roundLocalKg + $diff, 4);
                    } elseif ($roundExportKg > 0) {
                        $roundExportKg = round($roundExportKg + $diff, 4);
                    } elseif ($roundUnclassifiedKg > 0) {
                        $roundUnclassifiedKg = round($roundUnclassifiedKg + $diff, 4);
                    }
                }

                $daily[] = [
                    'date' => $dStr,
                    'day_label' => $dayInfo['day_label'],
                    'good_kg' => round($dayGoodKg, 4),
                    'weight_kg' => round($dayGoodKg, 4),
                    'good_pcs' => $dayGoodPcs,
                    'ktr_count' => $dayKtrCount,
                    'lines' => $dayLines,
                    'breakdown' => [
                        'local' => [
                            'pcs' => (int) $dayBreakdown['local']['pcs'],
                            'kg' => $roundLocalKg,
                        ],
                        'export' => [
                            'pcs' => (int) $dayBreakdown['export']['pcs'],
                            'kg' => $roundExportKg,
                        ],
                        'unclassified' => [
                            'pcs' => (int) $dayBreakdown['unclassified']['pcs'],
                            'kg' => $roundUnclassifiedKg,
                        ],
                    ],
                    'unallocated_kg' => round($dayUnallocatedKg, 4),
                    'unallocated_pcs' => $dayUnallocatedPcs,
                    'is_fully_reconciled' => ($dayUnallocatedKg === 0.0 && $dayUnallocatedPcs === 0),
                ];

                $totalStageKg += $dayGoodKg;
                $totalStagePcs += $dayGoodPcs;
                $totalStageKtr += $dayKtrCount;
            }

            foreach ([1, 2, 3, 4] as $ln) {
                $stageLineTotals[$ln]['total_weight_kg'] = round($stageLineTotals[$ln]['total_weight_kg'], 4);
            }

            $stagesData[$stageKey] = [
                'stage' => $stageKey,
                'stage_label' => $stageLabel,
                'total_weight_kg' => round($totalStageKg, 4),
                'total_good_pcs' => $totalStagePcs,
                'total_ktr_count' => $totalStageKtr,
                'line_totals' => $stageLineTotals,
                'breakdown_totals' => [
                    'local' => [
                        'pcs' => (int) $stageBreakdownTotals['local']['pcs'],
                        'kg' => round((float) $stageBreakdownTotals['local']['kg'], 4),
                    ],
                    'export' => [
                        'pcs' => (int) $stageBreakdownTotals['export']['pcs'],
                        'kg' => round((float) $stageBreakdownTotals['export']['kg'], 4),
                    ],
                    'unclassified' => [
                        'pcs' => (int) $stageBreakdownTotals['unclassified']['pcs'],
                        'kg' => round((float) $stageBreakdownTotals['unclassified']['kg'], 4),
                    ],
                ],
                'total_unallocated_kg' => round($stageUnallocatedKg, 4),
                'total_unallocated_pcs' => $stageUnallocatedPcs,
                'is_fully_reconciled' => ($stageUnallocatedKg === 0.0 && $stageUnallocatedPcs === 0),
                'series_by_line' => $seriesByLine,
                'daily' => $daily,
            ];
        }

        return [
            'default_stage' => 'qc',
            'period_start' => $startDateStr,
            'period_end' => $endDateStr,
            'stages' => $stagesData,
        ];
    }

    /**
     * Resolve up to 5 top priority action items for PPIC and QC intervention.
     *
     * @return list<array<string, mixed>>
     */
    protected function resolveTopActionItems(?string $scope): array
    {
        $items = [];

        // 1. Halted KTR lines (confirmed good_qty === 0)
        $haltedExecs = SandCastingStageExecution::query()
            ->where('status', SandCastingStageExecution::STATUS_CONFIRMED)
            ->where('good_qty', 0)
            ->with(['castingResultLine.productionPlan', 'castingResultLine.castingResult'])
            ->orderBy('qc_verified_at', 'desc')
            ->limit(5)
            ->get();

        foreach ($haltedExecs as $he) {
            $line = $he->castingResultLine;
            if (! $line) {
                continue;
            }
            if ($scope && $line->productionPlan?->product_scope !== $scope) {
                continue;
            }

            $items[] = [
                'execution_id' => $he->id,
                'type' => 'HALTED',
                'severity' => 'CRITICAL',
                'traveler_number' => (string) $line->traveler_number,
                'heat_number' => (string) ($line->castingResult?->heat_number ?? '-'),
                'production_code' => (string) ($line->productionPlan?->code ?? '-'),
                'stage' => (string) $he->stage,
                'checkpoint' => (string) $he->checkpoint_code,
                'status' => (string) $he->status,
                'is_auto_nihil' => (bool) $he->is_auto_nihil,
                'issue' => "KTR Berhenti Total (Good Qty 0 pcs pada {$he->checkpoint_code})",
                'action_recommendation' => 'Investigasi PPIC / Buat Rencana Cetak Pengganti',
                'action_route' => 'sand-casting.defects.index',
            ];
            if (count($items) >= 5) {
                return $items;
            }
        }

        // 2. Overdue WAITING_DEFECT approaching Auto-Nihil (> 3 days physical_done_at)
        $nearTimeoutQuery = SandCastingStageExecution::query()
            ->where('status', SandCastingStageExecution::STATUS_WAITING_DEFECT)
            ->whereNotNull('physical_done_at')
            ->where('physical_done_at', '<=', now()->subDays(3));

        if ($this->hasAutoNihilColumn()) {
            $nearTimeoutQuery->where('is_auto_nihil', false);
        }

        $nearTimeoutExecs = $nearTimeoutQuery
            ->with(['castingResultLine.productionPlan', 'castingResultLine.castingResult'])
            ->orderBy('physical_done_at', 'asc')
            ->limit(5)
            ->get();

        foreach ($nearTimeoutExecs as $te) {
            $line = $te->castingResultLine;
            if (! $line) {
                continue;
            }
            if ($scope && $line->productionPlan?->product_scope !== $scope) {
                continue;
            }

            $agingDays = (int) $te->physical_done_at?->diffInDays(now());
            $items[] = [
                'execution_id' => $te->id,
                'type' => 'NEAR_TIMEOUT',
                'severity' => 'WARNING',
                'traveler_number' => (string) $line->traveler_number,
                'heat_number' => (string) ($line->castingResult?->heat_number ?? '-'),
                'production_code' => (string) ($line->productionPlan?->code ?? '-'),
                'stage' => (string) $te->stage,
                'checkpoint' => (string) $te->checkpoint_code,
                'status' => (string) $te->status,
                'is_auto_nihil' => false,
                'issue' => "Menunggu Pencatatan Defect PPIC ({$agingDays} hari)",
                'action_recommendation' => 'Catat Defect sebelum Auto-Nihil 5 hari',
                'action_route' => 'sand-casting.defects.index',
            ];
            if (count($items) >= 5) {
                return $items;
            }
        }

        return $items;
    }

    /**
     * Resolve effective unit weight in KG with priority:
     * 1. line.unit_weight_kg > 0
     * 2. plan.weight > 0
     * 3. null (unavailable)
     */
    protected function resolveEffectiveUnitWeightKg(?SandCastingCastingResultLine $line): ?float
    {
        if (! $line) {
            return null;
        }

        if ($line->unit_weight_kg !== null && (float) $line->unit_weight_kg > 0) {
            return (float) $line->unit_weight_kg;
        }

        if ($line->productionPlan && $line->productionPlan->weight !== null && (float) $line->productionPlan->weight > 0) {
            return (float) $line->productionPlan->weight;
        }

        return null;
    }

    /**
     * Resolve effective unit weight in KG with standard application fallback:
     * line.unit_weight_kg > 0 ? line.unit_weight_kg : (plan.weight ?? 0.0)
     */
    protected function resolveEffectiveUnitWeight(SandCastingCastingResultLine $line): float
    {
        return $this->resolveEffectiveUnitWeightKg($line) ?? 0.0;
    }

    /**
     * Check if user is granted an explicit unscoped view exception for Zone 1 throughput chart.
     * Specific exception for adminqcflange@peroniks.com (Phase 5F).
     */
    public static function shouldBypassZone1ThroughputScope(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $email = strtolower(trim((string) $user->email));

        if ($email === 'adminqcflange@peroniks.com') {
            return true;
        }

        if ($user->hasRole('spv')) {
            return true;
        }

        return false;
    }

    protected static ?bool $hasAutoNihilColumn = null;

    protected static ?bool $hasInspectionDateColumn = null;

    protected function hasAutoNihilColumn(): bool
    {
        if (static::$hasAutoNihilColumn === null) {
            static::$hasAutoNihilColumn = Schema::hasColumn('sand_casting_stage_executions', 'is_auto_nihil');
        }

        return static::$hasAutoNihilColumn;
    }

    protected function hasInspectionDateColumn(): bool
    {
        if (static::$hasInspectionDateColumn === null) {
            static::$hasInspectionDateColumn = Schema::hasColumn('sand_casting_stage_executions', 'inspection_date');
        }

        return static::$hasInspectionDateColumn;
    }

    public static function resetSchemaCache(): void
    {
        static::$hasAutoNihilColumn = null;
        static::$hasInspectionDateColumn = null;
    }
}
