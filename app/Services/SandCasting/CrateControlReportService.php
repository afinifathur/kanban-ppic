<?php

namespace App\Services\SandCasting;

use App\Models\PackingCrateAssignment;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class CrateControlReportService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const WIP_STAGES = [
        'netto',
        'bubut_od',
        'bubut_cnc',
        'bor',
        'qc',
    ];

    public const FILTER_DEPARTMENTS = [
        'netto' => 'Netto',
        'bubut_od' => 'OD',
        'bubut_cnc' => 'Bubut CNC',
        'bor' => 'BOR',
        'qc' => 'QC',
        'gudang_jadi' => 'Gudang Jadi',
    ];

    public const FILTER_DETAIL_MODES = [
        'non_detail' => 'Non-Detail',
        'detail' => 'Detail',
    ];

    public function __construct(
        private readonly SandCastingQuantityResolverService $quantityResolver,
        private readonly SandCastingAccountingReportService $accountingService
    ) {}

    /**
     * Authorize view access for Pengendalian Peti.
     *
     * @throws AuthorizationException
     */
    public function authorizeView(User $user, ?ProductionPlanGroup $planGroup = null): void
    {
        if (! $user->hasAnyPermission([
            'access_planning',
            'access_execution',
            'access_production_visibility',
            'access_auditor_visibility',
            'access_crate_control_report_view',
        ])) {
            throw new AuthorizationException('Anda tidak memiliki izin melihat Laporan Pengendalian Peti.');
        }

        if ($planGroup !== null) {
            $this->assertSandCastingGroup($planGroup);
            $this->assertScopeAccess($user, $planGroup);
        }
    }

    public function canMutate(User $user): bool
    {
        if (strtolower(trim((string) $user->email)) === 'spvgdfl@peroniks.com') {
            return false;
        }

        return ! $user->hasAnyRole(['auditor', 'sales', 'admin_qc_fitting'])
            && $user->hasAnyPermission(['access_planning', 'access_execution']);
    }

    /**
     * Authorize crate assignment mutation (PPIC / operational planning & execution only).
     *
     * @throws AuthorizationException
     */
    public function authorizeMutate(User $user, ProductionPlanGroup $planGroup): void
    {
        if (! $this->canMutate($user)) {
            throw new AuthorizationException('Anda tidak memiliki izin mengubah pengaturan peti.');
        }

        $this->assertSandCastingGroup($planGroup);
        $this->assertScopeAccess($user, $planGroup);
    }

    /**
     * List Sand Casting Plan Groups with crate assignment completeness metrics.
     *
     * @param  array{search?: string|null}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function listPlanGroups(User $user, array $filters = []): array
    {
        $this->authorizeView($user);

        $search = trim((string) ($filters['search'] ?? ''));

        $query = ProductionPlanGroup::query()
            ->where('production_domain', ProductionPlan::DOMAIN_SAND_CASTING)
            ->with(['items' => fn ($q) => $q->orderBy('code', 'asc')]);

        $scope = $this->resolveUserRestrictedScope($user);
        if ($scope !== null) {
            $query->where('product_scope', $scope);
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('items', fn (Builder $iq) => $iq->where('code', 'like', "%{$search}%")
                        ->orWhere('item_name', 'like', "%{$search}%"));
            });
        }

        $groups = $query->orderByDesc('plan_date')->orderByDesc('id')->get();
        $result = [];

        foreach ($groups as $group) {
            $lines = $this->getValidResultLinesForPlanGroup($group);
            $validCombos = $this->extractValidCodeHeatCombinations($lines);
            $validKeysMap = array_fill_keys(array_keys($validCombos), true);

            $assignments = PackingCrateAssignment::forPlanGroup($group->id)
                ->with('productionPlan')
                ->get();

            $activeAssignedCount = 0;
            $staleCount = 0;
            foreach ($assignments as $assignment) {
                if ($assignment->isStaleInPlanGroup($validKeysMap)) {
                    $staleCount++;
                } elseif (trim((string) $assignment->crate_number) !== '') {
                    $activeAssignedCount++;
                }
            }

            $codeHeatCount = count($validCombos);

            $result[] = [
                'id' => $group->id,
                'title' => $group->title,
                'plan_date' => $group->plan_date?->format('Y-m-d'),
                'product_scope' => $group->product_scope,
                'production_code_count' => $group->items->pluck('code')->filter()->unique()->count(),
                'code_heat_count' => $codeHeatCount,
                'assigned_count' => $activeAssignedCount,
                'unassigned_count' => max(0, $codeHeatCount - $activeAssignedCount),
                'stale_count' => $staleCount,
            ];
        }

        return $result;
    }

    /**
     * Build setup table data for assigning crate numbers to Code + Heat combinations in a Plan Group.
     *
     * @return array<string, mixed>
     */
    public function getSetupData(ProductionPlanGroup $planGroup, User $user): array
    {
        $this->authorizeView($user, $planGroup);

        $planGroup->load(['items' => fn ($q) => $q->orderBy('code', 'asc')]);
        $planGroup->load(['items' => fn ($q) => $q->orderBy('code', 'asc')->orderBy('id', 'asc')]);

        $lines = $this->getValidResultLinesForPlanGroup($planGroup);
        $validCombos = $this->extractValidCodeHeatCombinations($lines);
        $validKeysMap = array_fill_keys(array_keys($validCombos), true);

        $corGoodByKey = [];
        foreach ($lines as $line) {
            $plan = $line->productionPlan ?? $line->castingOrderLine?->productionPlan;
            $result = $line->castingResult;
            if (! $plan || ! $result || trim((string) $result->heat_number) === '') {
                continue;
            }
            $k = PackingCrateAssignment::makeCodeHeatKey((string) $plan->code, (string) $result->heat_number);
            $corGoodByKey[$k] = ($corGoodByKey[$k] ?? 0) + (int) $line->qty_good;
        }

        [$activeAssignments, $staleAssignments] = $this->partitionAssignments($planGroup->id, $validKeysMap);

        $rows = [];
        $codesWithHeat = [];
        foreach ($validCombos as $key => $combo) {
            $codesWithHeat[$combo['production_code']] = true;
            $assignment = $activeAssignments[$key] ?? null;

            $rows[] = [
                'key' => $key,
                'production_plan_id' => $combo['production_plan_id'],
                'casting_result_id' => $combo['casting_result_id'],
                'production_code' => $combo['production_code'],
                'customer' => $combo['customer'],
                'item_name' => $combo['item_name'],
                'heat_number' => $combo['heat_number'],
                'aisi' => $combo['aisi'],
                'size' => $combo['size'],
                'cor_good_pcs' => (int) ($corGoodByKey[$key] ?? 0),
                'crate_number' => $assignment?->crate_number ?? '',
                'notes' => $assignment?->notes ?? '',
                'has_heat' => true,
            ];
        }

        // Plans without any CastingResult / Heat Number yet ("Belum Dicor")
        $uncastPlans = [];
        foreach ($planGroup->items as $plan) {
            if (! isset($codesWithHeat[$plan->code])) {
                $uncastPlans[] = [
                    'production_plan_id' => $plan->id,
                    'production_code' => $plan->code,
                    'customer' => $plan->customer ?? '-',
                    'item_name' => $plan->item_name ?? '-',
                    'aisi' => $plan->aisi ?? '-',
                    'size' => $plan->size ?? '-',
                    'heat_number' => null,
                    'crate_number' => null,
                    'has_heat' => false,
                    'status_label' => 'Belum Dicor',
                ];
            }
        }

        $totalCombos = count($rows);
        $assignedCount = count(array_filter($rows, fn (array $r) => trim((string) $r['crate_number']) !== ''));

        return [
            'plan_group' => [
                'id' => $planGroup->id,
                'title' => $planGroup->title,
                'plan_date' => $planGroup->plan_date?->format('Y-m-d'),
                'product_scope' => $planGroup->product_scope,
            ],
            'summary' => [
                'total_combinations' => $totalCombos,
                'assigned_count' => $assignedCount,
                'unassigned_count' => max(0, $totalCombos - $assignedCount),
                'uncast_count' => count($uncastPlans),
                'stale_count' => count($staleAssignments),
            ],
            'rows' => $rows,
            'uncast_plans' => $uncastPlans,
            'stale_assignments' => $staleAssignments,
        ];
    }

    /**
     * Save crate number assignments in batch inside DB::transaction().
     * Empty crate_number deletes the active assignment; non-empty creates/updates it.
     *
     * @param  array<int, array{production_code: string, heat_number: string, crate_number?: string|null, notes?: string|null}>  $assignmentsInput
     * @return array{saved_count: int, deleted_count: int}
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function saveAssignments(ProductionPlanGroup $planGroup, array $assignmentsInput, User $user): array
    {
        $this->authorizeMutate($user, $planGroup);

        return DB::transaction(function () use ($planGroup, $assignmentsInput, $user) {
            $planGroup->load(['items' => fn ($q) => $q->orderBy('code', 'asc')->orderBy('id', 'asc')]);

        $lines = $this->getValidResultLinesForPlanGroup($planGroup);
            $validCombos = $this->extractValidCodeHeatCombinations($lines);

            $savedCount = 0;
            $deletedCount = 0;

            foreach ($assignmentsInput as $entry) {
                $code = trim((string) ($entry['production_code'] ?? ''));
                $heat = trim((string) ($entry['heat_number'] ?? ''));
                $crateNumber = trim((string) ($entry['crate_number'] ?? ''));
                $notes = isset($entry['notes']) && trim((string) $entry['notes']) !== ''
                    ? trim((string) $entry['notes'])
                    : null;

                if ($code === '' || $heat === '') {
                    throw new InvalidArgumentException('Production Code dan Heat Number wajib diisi.');
                }

                $key = PackingCrateAssignment::makeCodeHeatKey($code, $heat);
                if (! isset($validCombos[$key])) {
                    throw new InvalidArgumentException(
                        "Kombinasi Production Code '{$code}' dan Heat Number '{$heat}' tidak valid pada Plan Group '{$planGroup->title}'."
                    );
                }

                if ($crateNumber === '') {
                    $deleted = PackingCrateAssignment::forPlanGroup($planGroup->id)
                        ->where('production_code', $code)
                        ->where('heat_number', $heat)
                        ->delete();
                    $deletedCount += (int) $deleted;
                    continue;
                }

                if (strlen($crateNumber) > 50) {
                    throw new InvalidArgumentException("Nomor peti '{$crateNumber}' melebihi batas maksimal 50 karakter.");
                }

                $combo = $validCombos[$key];
                $existing = PackingCrateAssignment::forPlanGroup($planGroup->id)
                    ->where('production_code', $code)
                    ->where('heat_number', $heat)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    $existing->update([
                        'production_plan_id' => $combo['production_plan_id'],
                        'casting_result_id' => $combo['casting_result_id'],
                        'crate_number' => $crateNumber,
                        'notes' => $notes,
                        'updated_by' => $user->id,
                    ]);
                } else {
                    PackingCrateAssignment::create([
                        'plan_group_id' => $planGroup->id,
                        'production_plan_id' => $combo['production_plan_id'],
                        'casting_result_id' => $combo['casting_result_id'],
                        'production_code' => $code,
                        'heat_number' => $heat,
                        'crate_number' => $crateNumber,
                        'notes' => $notes,
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]);
                }

                $savedCount++;
            }

            return [
                'saved_count' => $savedCount,
                'deleted_count' => $deletedCount,
            ];
        });
    }

    /**
     * Build live Crate Control Report dataset grouped by Nomor Peti (plus Belum Masuk Peti).
     * Reuses SandCastingQuantityResolverService per KTR, then aggregates by Code + Heat via SandCastingAccountingReportService.
     *
     * @param  array{department?: string|null, detail_mode?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function getReportData(ProductionPlanGroup $planGroup, User $user, array $filters = []): array
    {
        $this->authorizeView($user, $planGroup);

        $department = trim((string) ($filters['department'] ?? 'gudang_jadi'));
        if ($department === '') {
            $department = 'gudang_jadi';
        }
        if (! array_key_exists($department, self::FILTER_DEPARTMENTS)) {
            throw new InvalidArgumentException("Filter departemen '{$department}' tidak valid.");
        }

        $detailMode = trim((string) ($filters['detail_mode'] ?? 'non_detail'));
        if ($detailMode === '') {
            $detailMode = 'non_detail';
        }
        if (! array_key_exists($detailMode, self::FILTER_DETAIL_MODES)) {
            throw new InvalidArgumentException("Filter detail_mode '{$detailMode}' tidak valid.");
        }

        $planGroup->load(['items' => fn ($q) => $q->orderBy('code', 'asc')->orderBy('id', 'asc')]);

        $lines = $this->getValidResultLinesForPlanGroup($planGroup);
        $validCombos = $this->extractValidCodeHeatCombinations($lines);
        $validKeysMap = array_fill_keys(array_keys($validCombos), true);

        [$activeAssignments, $staleAssignments] = $this->partitionAssignments($planGroup->id, $validKeysMap);

        // 1. Evaluate each KTR once using SandCastingQuantityResolverService (zero double counting)
        $rawKtrRows = [];
        $wipByCodeHeat = [];
        $gdByCodeHeat = [];
        $hasPendingGudangReceiveByCodeHeat = [];

        $pgWipPcs = array_fill_keys(self::WIP_STAGES, 0);
        $pgWipKg = array_fill_keys(self::WIP_STAGES, 0.0);
        $pgGdPcs = 0;
        $pgGdKg = 0.0;

        foreach ($lines as $line) {
            $eval = $this->evaluateKtrLine($line);
            $rawKtrRows[] = $eval;

            $key = PackingCrateAssignment::makeCodeHeatKey($eval['code'], $eval['heat_number']);
            if (! isset($wipByCodeHeat[$key])) {
                $wipByCodeHeat[$key] = array_fill_keys(self::WIP_STAGES, 0);
                $gdByCodeHeat[$key] = 0;
                $hasPendingGudangReceiveByCodeHeat[$key] = false;
            }
            $ktrUnitWeight = (float) ($eval['unit_weight_kg'] ?? 0.0);
            if ($eval['wip_pcs'] > 0 && isset($wipByCodeHeat[$key][$eval['wip_stage']])) {
                $wipByCodeHeat[$key][$eval['wip_stage']] += $eval['wip_pcs'];
                $pgWipPcs[$eval['wip_stage']] += $eval['wip_pcs'];
                $pgWipKg[$eval['wip_stage']] += $eval['wip_pcs'] * $ktrUnitWeight;
            }
            $gdPcs = (int) ($eval['gudang_jadi_pcs'] ?? 0);
            $gdByCodeHeat[$key] += $gdPcs;
            if ($gdPcs > 0) {
                $pgGdPcs += $gdPcs;
                $pgGdKg += $gdPcs * $ktrUnitWeight;
                if (! ($eval['is_gudang_receive_done'] ?? false)) {
                    $hasPendingGudangReceiveByCodeHeat[$key] = true;
                }
            }
        }

        // 2. Aggregate multi-KTRs by Code + Heat using existing Accounting service
        $aggregated = $this->accountingService->aggregateMovementRows($rawKtrRows);

        // 3. Map active crate assignments (stale assignments are excluded from active rows!)
        $rows = [];
        $groupedByCrate = [];
        $unassignedRows = [];
        $codesWithHeat = [];

        foreach ($aggregated['rows'] as $aggRow) {
            $code = (string) $aggRow['code'];
            $heat = (string) $aggRow['heat_number'];
            $codesWithHeat[$code] = true;
            $key = PackingCrateAssignment::makeCodeHeatKey($code, $heat);
            $assignment = $activeAssignments[$key] ?? null;
            $crateNumber = $assignment ? trim((string) $assignment->crate_number) : '';

            $corGood = (int) ($aggRow['batch_cor_good_pcs'] ?? 0);
            $corReject = (int) ($aggRow['stages']['cor']['rusak'] ?? 0);
            $gudangJadi = (int) ($gdByCodeHeat[$key] ?? 0);
            $hasPendingGdReceive = (bool) ($hasPendingGudangReceiveByCodeHeat[$key] ?? false);

            $wipStages = $wipByCodeHeat[$key] ?? array_fill_keys(self::WIP_STAGES, 0);
            $totalWip = array_sum($wipStages);
            $rusakByStage = [
                'netto' => (int) ($aggRow['stages']['netto']['rusak'] ?? 0),
                'bubut_od' => (int) ($aggRow['stages']['bubut_od']['rusak'] ?? 0),
                'bubut_cnc' => (int) ($aggRow['stages']['bubut_cnc']['rusak'] ?? 0),
                'bor' => (int) ($aggRow['stages']['bor']['rusak'] ?? 0),
                'qc' => (int) ($aggRow['stages']['qc']['rusak'] ?? 0),
            ];
            $totalRusak = array_sum($rusakByStage);

            if ($totalWip === 0 && $gudangJadi === 0 && $corGood > 0) {
                $statusLabel = 'RUSAK TOTAL';
            } elseif ($totalWip === 0 && $gudangJadi > 0 && ! $hasPendingGdReceive) {
                $statusLabel = 'SELESAI GUDANG JADI';
            } else {
                $statusLabel = 'PROSES WIP';
            }

            $row = [
                'crate_number' => $crateNumber !== '' ? $crateNumber : null,
                'production_code' => $code,
                'heat_number' => $heat,
                'cast_date' => $aggRow['cast_date'],
                'item_name' => $aggRow['item_name'],
                'aisi' => $aggRow['aisi'],
                'size' => $aggRow['size'],
                'customer' => $aggRow['customer'],
                'ktr_count' => (int) ($aggRow['ktr_count'] ?? 0),
                'cor_good_pcs' => $corGood,
                'cor_reject_pcs' => $corReject,
                'stages' => $aggRow['stages'],
                'wip_by_stage' => $wipStages,
                'rusak_by_stage' => $rusakByStage,
                'total_wip_pcs' => $totalWip,
                'total_rusak_pcs' => $totalRusak,
                'gudang_jadi_pcs' => $gudangJadi,
                'is_uncast' => false,
                'status_label' => $statusLabel,
            ];

            if (! $this->matchesDepartmentFilter($row, $department, $detailMode)) {
                continue;
            }

            $rows[] = $row;

            if ($crateNumber !== '') {
                $groupedByCrate[$crateNumber][] = $row;
            } else {
                $unassignedRows[] = $row;
            }
        }

        // 4. Append active Sand Casting ProductionPlans with no CastingResult/Heat Number ("BELUM DICOR")
        // Only shown on Gudang Jadi (all departments), placed at the end of Belum Masuk Peti.
        if ($department === 'gudang_jadi') {
            $emptyStages = [];
            foreach (['cor', 'netto', 'bubut_od', 'bubut_cnc', 'bor', 'qc', 'gudang_jadi'] as $stg) {
                $emptyStages[$stg] = [
                    'hasil' => null,
                    'rusak' => null,
                    'output' => null,
                    'hasil_pcs' => null,
                    'rusak_pcs' => null,
                    'output_pcs' => null,
                    'is_done' => false,
                ];
            }

            foreach ($planGroup->items as $plan) {
                if ($plan->production_domain !== ProductionPlan::DOMAIN_SAND_CASTING) {
                    continue;
                }
                if ((bool) $plan->is_closed) {
                    continue;
                }
                $planCode = trim((string) $plan->code);
                if ($planCode === '' || isset($codesWithHeat[$planCode])) {
                    continue;
                }

                $uncastRow = [
                    'crate_number' => null,
                    'production_plan_id' => $plan->id,
                    'production_code' => $planCode,
                    'heat_number' => null,
                    'cast_date' => '-',
                    'item_name' => (string) ($plan->item_name ?? '-'),
                    'aisi' => (string) ($plan->aisi ?? '-'),
                    'size' => (string) ($plan->size ?? '-'),
                    'customer' => (string) ($plan->customer ?? '-'),
                    'ktr_count' => 0,
                    'cor_good_pcs' => 0,
                    'cor_reject_pcs' => 0,
                    'stages' => $emptyStages,
                    'wip_by_stage' => array_fill_keys(self::WIP_STAGES, 0),
                    'rusak_by_stage' => array_fill_keys(self::WIP_STAGES, 0),
                    'total_wip_pcs' => 0,
                    'total_rusak_pcs' => 0,
                    'gudang_jadi_pcs' => 0,
                    'is_uncast' => true,
                    'status_label' => 'BELUM DICOR',
                ];

                $rows[] = $uncastRow;
                $unassignedRows[] = $uncastRow;
            }
        }

        uksort($groupedByCrate, fn (string $a, string $b) => strnatcasecmp($a, $b));

        $crateGroups = [];
        foreach ($groupedByCrate as $crateNo => $crateItems) {
            $crateGroups[] = [
                'crate_number' => (string) $crateNo,
                'items' => $crateItems,
                'totals' => $this->sumReportTotals($crateItems),
            ];
        }

        return [
            'meta' => [
                'plan_group_id' => $planGroup->id,
                'plan_group_title' => $planGroup->title,
                'plan_date' => $planGroup->plan_date?->format('Y-m-d'),
                'product_scope' => $planGroup->product_scope,
                'generated_at' => Carbon::now(self::TIMEZONE)->format('d/m/Y H:i:s'),
                'generated_by' => $user->name,
                'department' => $department,
                'department_label' => self::FILTER_DEPARTMENTS[$department],
                'detail_mode' => $detailMode,
                'detail_mode_label' => $department === 'gudang_jadi' ? 'Semua Departemen' : self::FILTER_DETAIL_MODES[$detailMode],
            ],
            'summary' => $this->sumReportTotals($rows),
            'plan_group_summary' => [
                'wip_by_stage' => $pgWipPcs,
                'wip_weight_by_stage' => array_map(static fn (float $kg): float => round($kg, 2), $pgWipKg),
                'gudang_jadi_pcs' => $pgGdPcs,
                'gudang_jadi_kg' => round($pgGdKg, 2),
            ],
            'crate_groups' => $crateGroups,
            'unassigned_rows' => $unassignedRows,
            'rows' => $rows,
            'stale_assignments' => $staleAssignments,
        ];
    }

    /**
     * Fetch SandCastingCastingResultLines belonging exclusively to $planGroup via:
     * 1) Direct productionPlan when production_plan_id IS NOT NULL
     * 2) Fallback castingOrderLine.productionPlan ONLY when production_plan_id IS NULL
     *
     * @return Collection<int, SandCastingCastingResultLine>
     */
    protected function getValidResultLinesForPlanGroup(ProductionPlanGroup $planGroup): Collection
    {
        $planIds = $planGroup->items()->pluck('id')->all();
        if (empty($planIds)) {
            return collect();
        }

        return SandCastingCastingResultLine::query()
            ->where(function (Builder $q) use ($planIds) {
                $q->where(function (Builder $direct) use ($planIds) {
                    $direct->whereNotNull('production_plan_id')
                        ->whereIn('production_plan_id', $planIds);
                })->orWhere(function (Builder $fallback) use ($planIds) {
                    $fallback->whereNull('production_plan_id')
                        ->whereHas('castingOrderLine', fn (Builder $oq) => $oq->whereIn('production_plan_id', $planIds));
                });
            })
            ->with([
                'castingResult',
                'productionPlan',
                'castingOrderLine.productionPlan',
                'stageExecutions' => fn ($eq) => $eq->orderBy('physical_done_at', 'asc')->orderBy('id', 'asc'),
            ])
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Extract unique valid (production_code, heat_number) combinations from result lines.
     *
     * @param  Collection<int, SandCastingCastingResultLine>  $lines
     * @return array<string, array<string, mixed>>
     */
    protected function extractValidCodeHeatCombinations(Collection $lines): array
    {
        $combos = [];

        foreach ($lines as $line) {
            $plan = $line->productionPlan ?? $line->castingOrderLine?->productionPlan;
            $result = $line->castingResult;
            if (! $plan || ! $result || trim((string) $result->heat_number) === '') {
                continue;
            }

            $code = trim((string) $plan->code);
            $heat = trim((string) $result->heat_number);
            $key = PackingCrateAssignment::makeCodeHeatKey($code, $heat);

            if (! isset($combos[$key])) {
                $combos[$key] = [
                    'production_plan_id' => $plan->id,
                    'casting_result_id' => $result->id,
                    'production_code' => $code,
                    'heat_number' => $heat,
                    'customer' => $plan->customer ?? '-',
                    'item_name' => $plan->item_name ?? '-',
                    'aisi' => $plan->aisi ?? '-',
                    'size' => $plan->size ?? '-',
                ];
            }
        }

        return $combos;
    }

    /**
     * Partition Plan Group assignments into active (keyed by Code+Heat) and stale (for PPIC review).
     *
     * @param  array<string, true>  $validKeysMap
     * @return array{0: array<string, PackingCrateAssignment>, 1: array<int, array<string, mixed>>}
     */
    protected function partitionAssignments(int $planGroupId, array $validKeysMap): array
    {
        $assignments = PackingCrateAssignment::forPlanGroup($planGroupId)
            ->with('productionPlan')
            ->orderBy('id', 'asc')
            ->get();

        $active = [];
        $stale = [];

        foreach ($assignments as $assignment) {
            if ($assignment->isStaleInPlanGroup($validKeysMap)) {
                $stale[] = [
                    'id' => $assignment->id,
                    'production_code' => $assignment->production_code,
                    'heat_number' => $assignment->heat_number,
                    'crate_number' => $assignment->crate_number,
                    'reason' => ($assignment->productionPlan && (int) $assignment->productionPlan->plan_group_id !== $planGroupId)
                        ? 'Production Plan dipindahkan ke Plan Group lain.'
                        : 'Kombinasi Production Code + Heat Number tidak ditemukan pada Plan Group ini.',
                ];
            } else {
                $key = PackingCrateAssignment::makeCodeHeatKey($assignment->production_code, $assignment->heat_number);
                $active[$key] = $assignment;
            }
        }

        return [$active, $stale];
    }

    /**
     * Evaluate a single KTR line using SandCastingQuantityResolverService so WIP + Rusak + Gudang Jadi == COR Good.
     *
     * @return array<string, mixed>
     */
    protected function evaluateKtrLine(SandCastingCastingResultLine $line): array
    {
        $plan = $line->productionPlan ?? $line->castingOrderLine?->productionPlan;
        $result = $line->castingResult;
        $orderLine = $line->castingOrderLine;

        $rootGood = (int) $line->qty_good;
        $corReject = (int) $line->qty_reject;
        $unitWeight = $this->resolveKtrUnitWeightKg($line, $plan);

        $doneStages = [];
        foreach ($line->stageExecutions as $exec) {
            if ($exec->physical_done_at === null) {
                continue;
            }
            $canonicalStage = SandCastingAccountingReportService::mapCheckpointToStage($exec->checkpoint_code, $exec->stage);
            $doneStages[$canonicalStage] = true;
        }

        $stageData = [
            'cor' => [
                'hasil_pcs' => $rootGood,
                'rusak_pcs' => $corReject,
                'output_pcs' => $rootGood,
                'hasil' => $rootGood,
                'rusak' => $corReject,
                'output' => $rootGood,
                'is_done' => true,
            ],
        ];

        $highestDoneStage = null;
        $highestDoneOutput = $rootGood;

        foreach (['netto', 'bubut_od', 'bubut_cnc', 'bor', 'qc', 'gudang_jadi'] as $stg) {
            if (isset($doneStages[$stg])) {
                $hasil = $this->quantityResolver->resolveEffectiveInputQty($line, $stg);
                $output = $this->quantityResolver->resolveEffectiveGoodQty($line, $stg);
                $rusak = max(0, $hasil - $output);

                $stageData[$stg] = [
                    'hasil_pcs' => $hasil,
                    'rusak_pcs' => $rusak,
                    'output_pcs' => $output,
                    'hasil' => $hasil,
                    'rusak' => $rusak,
                    'output' => $output,
                    'is_done' => true,
                ];

                $highestDoneStage = $stg;
                $highestDoneOutput = $output;
            } else {
                $stageData[$stg] = [
                    'hasil_pcs' => null,
                    'rusak_pcs' => null,
                    'output_pcs' => null,
                    'hasil' => null,
                    'rusak' => null,
                    'output' => null,
                    'is_done' => false,
                ];
            }
        }

        $isQcOrGdDone = isset($doneStages['qc']) || isset($doneStages['gudang_jadi']);
        $isGudangReceiveDone = isset($doneStages['gudang_jadi']);

        $wipStage = match ($highestDoneStage) {
            null => 'netto',
            'netto' => 'bubut_od',
            'bubut_od' => 'bubut_cnc',
            'bubut_cnc' => 'bor',
            'bor' => 'qc',
            'qc', 'gudang_jadi' => 'completed',
        };
        $wipPcs = $isQcOrGdDone ? 0 : $highestDoneOutput;
        $gudangJadiPcs = isset($doneStages['qc'])
            ? (int) ($stageData['qc']['output_pcs'] ?? 0)
            : (isset($doneStages['gudang_jadi']) ? (int) ($stageData['gudang_jadi']['output_pcs'] ?? 0) : 0);

        return [
            'id' => $line->id,
            'traveler_number' => (string) $line->traveler_number,
            'code' => (string) ($plan?->code ?? $orderLine?->code ?? '-'),
            'heat_number' => (string) ($result?->heat_number ?? '-'),
            'cast_date' => $result?->cast_date ? Carbon::parse($result->cast_date)->format('d/m/Y') : '-',
            'item_name' => (string) ($plan?->item_name ?? $orderLine?->item_name ?? '-'),
            'aisi' => (string) ($plan?->aisi ?? '-'),
            'size' => (string) ($plan?->size ?? $orderLine?->size ?? '-'),
            'customer' => (string) ($plan?->customer ?? $orderLine?->customer ?? '-'),
            'po_qty' => $plan?->po_quantity ?? $orderLine?->qty_ordered ?? '',
            'po_number' => $plan?->po_quantity ?? $orderLine?->qty_ordered ?? '',
            'qty_planned' => $plan?->qty_planned ?? '',
            'unit_weight_kg' => $unitWeight,
            'wip_stage' => $wipStage,
            'wip_pcs' => $wipPcs,
            'gudang_jadi_pcs' => $gudangJadiPcs,
            'is_gudang_receive_done' => $isGudangReceiveDone,
            'stages' => $stageData,
        ];
    }

    /**
     * Resolve unit weight (KG per PCS) for a KTR line:
     * 1) line.unit_weight_kg (> 0)
     * 2) resolved ProductionPlan.weight (> 0), including castingOrderLine->productionPlan fallback
     * 3) 0.0
     */
    protected function resolveKtrUnitWeightKg(SandCastingCastingResultLine $line, ?ProductionPlan $plan): float
    {
        if ($line->unit_weight_kg !== null && (float) $line->unit_weight_kg > 0) {
            return (float) $line->unit_weight_kg;
        }

        if ($plan && $plan->weight !== null && (float) $plan->weight > 0) {
            return (float) $plan->weight;
        }

        return 0.0;
    }

    /**
     * Evaluate whether an aggregated (Code + Heat) item matches the active department and detail_mode filter.
     *
     * @param  array<string, mixed>  $row
     */
    protected function matchesDepartmentFilter(array $row, string $department, string $detailMode): bool
    {
        if ($department === 'gudang_jadi') {
            return true;
        }

        $targetIdx = array_search($department, self::WIP_STAGES, true);
        if ($targetIdx === false) {
            return true;
        }

        $wipByStage = $row['wip_by_stage'] ?? [];

        if ($detailMode === 'detail') {
            $sum = 0;
            for ($i = 0; $i <= $targetIdx; $i++) {
                $stgKey = self::WIP_STAGES[$i];
                $sum += (int) ($wipByStage[$stgKey] ?? 0);
            }

            return $sum > 0;
        }

        return ((int) ($wipByStage[$department] ?? 0)) > 0;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    protected function sumReportTotals(array $rows): array
    {
        $wipTotals = array_fill_keys(self::WIP_STAGES, 0);
        $rusakTotals = array_fill_keys(self::WIP_STAGES, 0);
        $itemCount = 0;
        $uncastCount = 0;
        $corGood = 0;
        $corReject = 0;
        $totalWip = 0;
        $totalRusak = 0;
        $gudangJadi = 0;

        foreach ($rows as $row) {
            if ($row['is_uncast'] ?? false) {
                $uncastCount++;
                continue;
            }

            $itemCount++;
            $corGood += (int) ($row['cor_good_pcs'] ?? 0);
            $corReject += (int) ($row['cor_reject_pcs'] ?? 0);
            $totalWip += (int) ($row['total_wip_pcs'] ?? 0);
            $totalRusak += (int) ($row['total_rusak_pcs'] ?? 0);
            $gudangJadi += (int) ($row['gudang_jadi_pcs'] ?? 0);

            foreach (self::WIP_STAGES as $stg) {
                $wipTotals[$stg] += (int) ($row['wip_by_stage'][$stg] ?? 0);
                $rusakTotals[$stg] += (int) ($row['rusak_by_stage'][$stg] ?? 0);
            }
        }

        return [
            'item_count' => $itemCount,
            'uncast_count' => $uncastCount,
            'cor_good_pcs' => $corGood,
            'cor_reject_pcs' => $corReject,
            'wip_by_stage' => $wipTotals,
            'rusak_by_stage' => $rusakTotals,
            'total_wip_pcs' => $totalWip,
            'total_rusak_pcs' => $totalRusak,
            'gudang_jadi_pcs' => $gudangJadi,
        ];
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function assertSandCastingGroup(ProductionPlanGroup $planGroup): void
    {
        if ($planGroup->production_domain !== ProductionPlan::DOMAIN_SAND_CASTING) {
            throw new InvalidArgumentException('Pengendalian Peti V1 hanya mendukung Plan Group domain Sand Casting.');
        }
    }

    protected function resolveUserRestrictedScope(User $user): ?string
    {
        if ($user->hasRole('ppic') && ! empty($user->product_scope) && $user->product_scope !== 'all') {
            return (string) $user->product_scope;
        }

        return null;
    }

    /**
     * @throws AuthorizationException
     */
    protected function assertScopeAccess(User $user, ProductionPlanGroup $planGroup): void
    {
        $scope = $this->resolveUserRestrictedScope($user);
        if ($scope !== null && $planGroup->product_scope !== $scope) {
            throw new AuthorizationException('Anda tidak memiliki akses ke Plan Group di luar product scope Anda.');
        }
    }

    /**
     * Build 3-sheet XLSX workbook from the same dataset as Web and PDF:
     * 1. Ringkasan Peti
     * 2. Detail Produksi
     * 3. Stale Assignment
     */
    public function buildExcelSpreadsheet(array $reportData): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $meta = $reportData['meta'];

        // Sheet 1: Ringkasan Peti
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Ringkasan Peti');
        $this->populateSummaryCrateSheet($sheet1, $reportData, $meta);

        // Sheet 2: Detail Produksi
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Detail Produksi');
        $this->populateDetailCrateSheet($sheet2, $reportData, $meta);

        // Sheet 3: Stale Assignment
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Stale Assignment');
        $this->populateStaleSheet($sheet3, $reportData['stale_assignments'] ?? [], $meta);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    protected function populateSummaryCrateSheet(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, array $reportData, array $meta): void
    {
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->setCellValue('A1', 'LAPORAN PENGENDALIAN PETI — RINGKASAN PER PETI');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', 'Plan Group:');
        $sheet->setCellValue('B2', $meta['plan_group_title']);
        $sheet->setCellValue('D2', 'Tanggal Plan:');
        $sheet->setCellValue('E2', $meta['plan_date'] ?? '-');
        $sheet->setCellValue('G2', 'Dicetak:');
        $sheet->setCellValue('H2', $meta['generated_at']);
        $sheet->getStyle('A2')->getFont()->setBold(true);
        $sheet->getStyle('D2')->getFont()->setBold(true);
        $sheet->getStyle('G2')->getFont()->setBold(true);

        $headers = [
            'Nomor Peti',
            'Jml Item (Code+Heat)',
            'COR Good',
            'Netto (WIP)',
            'Bubut OD (WIP)',
            'Bubut CNC (WIP)',
            'Bor (WIP)',
            'QC (WIP)',
            'Total WIP',
            'Total Rusak',
            'Gudang Jadi',
        ];
        $sheet->fromArray($headers, null, 'A4');
        $this->applyCrateHeaderStyle($sheet, 'A4:K4');

        $r = 5;
        foreach ($reportData['crate_groups'] as $grp) {
            $t = $grp['totals'];
            $sheet->fromArray([
                'Peti '.$grp['crate_number'],
                (int) $t['item_count'],
                (int) $t['cor_good_pcs'],
                (int) ($t['wip_by_stage']['netto'] ?? 0),
                (int) ($t['wip_by_stage']['bubut_od'] ?? 0),
                (int) ($t['wip_by_stage']['bubut_cnc'] ?? 0),
                (int) ($t['wip_by_stage']['bor'] ?? 0),
                (int) ($t['wip_by_stage']['qc'] ?? 0),
                (int) $t['total_wip_pcs'],
                (int) $t['total_rusak_pcs'],
                (int) $t['gudang_jadi_pcs'],
            ], null, "A{$r}", true);
            $r++;
        }

        if (! empty($reportData['unassigned_rows'])) {
            $ut = $this->sumReportTotals($reportData['unassigned_rows']);
            $sheet->fromArray([
                'Belum Masuk Peti',
                (int) $ut['item_count'],
                (int) $ut['cor_good_pcs'],
                (int) ($ut['wip_by_stage']['netto'] ?? 0),
                (int) ($ut['wip_by_stage']['bubut_od'] ?? 0),
                (int) ($ut['wip_by_stage']['bubut_cnc'] ?? 0),
                (int) ($ut['wip_by_stage']['bor'] ?? 0),
                (int) ($ut['wip_by_stage']['qc'] ?? 0),
                (int) $ut['total_wip_pcs'],
                (int) $ut['total_rusak_pcs'],
                (int) $ut['gudang_jadi_pcs'],
            ], null, "A{$r}", true);
            $r++;
        }

        $st = $reportData['summary'];
        $sheet->fromArray([
            'TOTAL KESELURUHAN',
            (int) $st['item_count'],
            (int) $st['cor_good_pcs'],
            (int) ($st['wip_by_stage']['netto'] ?? 0),
            (int) ($st['wip_by_stage']['bubut_od'] ?? 0),
            (int) ($st['wip_by_stage']['bubut_cnc'] ?? 0),
            (int) ($st['wip_by_stage']['bor'] ?? 0),
            (int) ($st['wip_by_stage']['qc'] ?? 0),
            (int) $st['total_wip_pcs'],
            (int) $st['total_rusak_pcs'],
            (int) $st['gudang_jadi_pcs'],
        ], null, "A{$r}", true);
        $sheet->getStyle("A{$r}:K{$r}")->getFont()->setBold(true);
        $sheet->getStyle("A{$r}:K{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');

        $sheet->setAutoFilter("A4:K{$r}");
        $sheet->freezePane('A5');
        $sheet->getStyle("A4:K{$r}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        $this->autoFitCrateColumns($sheet, 'A', 'K');
    }

    protected function populateDetailCrateSheet(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, array $reportData, array $meta): void
    {
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->setCellValue('A1', 'LAPORAN PENGENDALIAN PETI — DETAIL PRODUKSI');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', 'Plan Group:');
        $sheet->setCellValue('B2', $meta['plan_group_title']);
        $sheet->setCellValue('D2', 'Dicetak:');
        $sheet->setCellValue('E2', $meta['generated_at']);
        $sheet->getStyle('A2')->getFont()->setBold(true);
        $sheet->getStyle('D2')->getFont()->setBold(true);

        $headers = [
            'Nomor Peti',
            'Production Code',
            'Heat Number',
            'Item Name',
            'AISI',
            'Size',
            'Customer',
            'COR Good',
            'COR Reject',
            'Netto',
            'RSK Netto',
            'OD',
            'RSK OD',
            'CNC',
            'RSK CNC',
            'Bor',
            'RSK Bor',
            'QC',
            'RSK QC',
            'GD Jadi',
            'Status',
        ];
        $sheet->fromArray($headers, null, 'A4');
        $this->applyCrateHeaderStyle($sheet, 'A4:U4');

        $r = 5;
        $orderedRows = [];
        foreach ($reportData['crate_groups'] as $grp) {
            foreach ($grp['items'] as $item) {
                $orderedRows[] = $item;
            }
        }
        foreach ($reportData['unassigned_rows'] as $item) {
            $orderedRows[] = $item;
        }

        $blankZero = static fn (int $val): ?int => $val === 0 ? null : $val;

        foreach ($orderedRows as $item) {
            $crateDisplay = $item['crate_number'] !== null ? (string) $item['crate_number'] : 'Belum Masuk Peti';
            $isUncast = (bool) ($item['is_uncast'] ?? false);
            $sheet->fromArray([
                $crateDisplay,
                $item['production_code'],
                $isUncast ? '' : $item['heat_number'],
                $item['item_name'],
                $item['aisi'],
                $item['size'],
                $item['customer'],
                $isUncast ? 'COR' : $blankZero((int) $item['cor_good_pcs']),
                $isUncast ? null : $blankZero((int) ($item['cor_reject_pcs'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['wip_by_stage']['netto'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['rusak_by_stage']['netto'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['wip_by_stage']['bubut_od'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['rusak_by_stage']['bubut_od'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['wip_by_stage']['bubut_cnc'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['rusak_by_stage']['bubut_cnc'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['wip_by_stage']['bor'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['rusak_by_stage']['bor'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['wip_by_stage']['qc'] ?? 0)),
                $isUncast ? null : $blankZero((int) ($item['rusak_by_stage']['qc'] ?? 0)),
                $isUncast ? null : $blankZero((int) $item['gudang_jadi_pcs']),
                $item['status_label'],
            ], null, "A{$r}", true);
            $r++;
        }

        $lastRow = max(4, $r - 1);
        $sheet->setAutoFilter("A4:U{$lastRow}");
        $sheet->freezePane('A5');
        $sheet->getStyle("A4:U{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        $this->autoFitCrateColumns($sheet, 'A', 'U');
    }

    protected function populateStaleSheet(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, array $staleRows, array $meta): void
    {
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->setCellValue('A1', 'LAPORAN PENGENDALIAN PETI — STALE ASSIGNMENT');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', 'Plan Group:');
        $sheet->setCellValue('B2', $meta['plan_group_title']);
        $sheet->getStyle('A2')->getFont()->setBold(true);

        $headers = ['No', 'Production Code Lama', 'Heat Number', 'Nomor Peti Lama', 'Alasan Stale'];
        $sheet->fromArray($headers, null, 'A4');
        $this->applyCrateHeaderStyle($sheet, 'A4:E4');

        $r = 5;
        foreach ($staleRows as $idx => $s) {
            $sheet->fromArray([
                $idx + 1,
                $s['production_code'],
                $s['heat_number'],
                $s['crate_number'],
                $s['reason'],
            ], null, "A{$r}");
            $r++;
        }

        $lastRow = max(4, $r - 1);
        $sheet->setAutoFilter("A4:E{$lastRow}");
        $sheet->freezePane('A5');
        $sheet->getStyle("A4:E{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        $this->autoFitCrateColumns($sheet, 'A', 'E');
    }

    protected function applyCrateHeaderStyle(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    protected function autoFitCrateColumns(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $fromCol, string $toCol): void
    {
        $fromIdx = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($fromCol);
        $toIdx = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($toCol);

        for ($i = $fromIdx; $i <= $toIdx; $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
    }
}
