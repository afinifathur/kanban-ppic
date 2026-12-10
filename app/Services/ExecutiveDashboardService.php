<?php

namespace App\Services;

use App\Http\Controllers\Fitting\FittingDashboardController;
use App\Http\Controllers\SandCasting\SandCastingDashboardController;
use App\Models\LostWaxCastingResultTree;
use App\Models\User;
use App\Services\Fitting\FittingDashboardService;
use App\Services\SandCasting\SandCastingDashboardService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class ExecutiveDashboardService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const CACHE_TTL_SECONDS = 300;

    public function __construct(
        protected SandCastingDashboardService $sandCastingService,
        protected FittingDashboardService $fittingService
    ) {}

    /**
     * Get Executive Dashboard Stage 1 payload (3 production systems, today's output).
     * Cached for 300 seconds, isolated by user permissions and product_scope.
     *
     * @return array<string, mixed>
     */
    public function getData(?User $user = null, bool $bypassCache = false): array
    {
        $currentUser = $user ?? auth()->user();
        $canSandCasting = SandCastingDashboardController::isUserAuthorized($currentUser);
        $canFitting = FittingDashboardController::isUserAuthorized($currentUser);
        $canLostWax = $this->canViewLostWax($currentUser);

        $scope = ($currentUser && $currentUser->hasRole('ppic')) ? ($currentUser->product_scope ?: 'all') : 'all';
        $permKey = ($canLostWax ? '1' : '0').($canSandCasting ? '1' : '0').($canFitting ? '1' : '0');
        $cacheKey = "exec_dashboard_v1_{$scope}_{$permKey}";

        if ($bypassCache) {
            return $this->computePayload($currentUser, $scope, $canLostWax, $canSandCasting, $canFitting);
        }

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($currentUser, $scope, $canLostWax, $canSandCasting, $canFitting) {
            return $this->computePayload($currentUser, $scope, $canLostWax, $canSandCasting, $canFitting);
        });
    }

    protected function canViewLostWax(?User $user): bool
    {
        return SandCastingDashboardController::isUserAuthorized($user);
    }

    /**
     * @return array<string, mixed>
     */
    protected function computePayload(?User $user, string $scope, bool $canLostWax, bool $canSandCasting, bool $canFitting): array
    {
        $now = Carbon::now(self::TIMEZONE);
        $todayStr = $now->toDateString();

        return [
            'meta' => [
                'date' => $todayStr,
                'formatted_date' => $now->format('d/m/Y'),
                'last_updated' => $now->format('d/m/Y H:i:s'),
                'timestamp' => $now->toIso8601String(),
                'timezone' => self::TIMEZONE,
                'cache_ttl_seconds' => self::CACHE_TTL_SECONDS,
                'scope' => $scope,
            ],
            'cards' => [
                'lost_wax' => $canLostWax
                    ? $this->buildLostWaxCard($todayStr, $scope)
                    : $this->unauthorizedCard('Lost Wax', 'Hasil Cor', route('lost-wax.dashboard')),
                'sand_casting' => $canSandCasting
                    ? $this->buildSandCastingCard($user)
                    : $this->unauthorizedCard('Sand Casting', 'Hasil QC', route('sand-casting.dashboard')),
                'fitting' => $canFitting
                    ? $this->buildFittingCard($todayStr)
                    : $this->unauthorizedCard('Production Fitting', 'Hasil QC', route('fitting.dashboard')),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function unauthorizedCard(string $systemName, string $checkpoint, string $url): array
    {
        return [
            'authorized' => false,
            'system' => $systemName,
            'checkpoint' => $checkpoint,
            'url' => $url,
            'good_pcs' => 0,
            'ng_pcs' => 0,
            'total_pcs' => 0,
            'good_kg' => null,
            'ng_kg' => null,
            'total_kg' => null,
            'kg_status' => 'unavailable',
            'missing_weight_count' => 0,
        ];
    }

    /**
     * Lost Wax: Hasil Cor today (LostWaxCastingResult COMPLETED + LostWaxCastingResultTree).
     *
     * @return array<string, mixed>
     */
    protected function buildLostWaxCard(string $todayStr, string $scope): array
    {
        $query = LostWaxCastingResultTree::query()
            ->where('status', LostWaxCastingResultTree::STATUS_ACTIVE)
            ->with([
                'tree.printOrderLine.productionPlan',
                'tree.allocations.printOrderLine.productionPlan',
                'tree.workOrder.itemReference',
            ])
            ->whereHas('castingResult', function ($q) use ($todayStr) {
                $q->where('status', 'COMPLETED')
                    ->whereDate('cast_date', $todayStr);
            });

        if ($scope !== 'all') {
            $query->where(function ($q) use ($scope) {
                $q->whereHas('tree.printOrderLine.productionPlan', fn ($pq) => $pq->where('product_scope', $scope))
                    ->orWhereHas('tree.allocations.printOrderLine.productionPlan', fn ($aq) => $aq->where('product_scope', $scope));
            });
        }

        $rows = $query->get();

        $goodPcs = 0;
        $ngPcs = 0;
        $goodKg = 0.0;
        $ngKg = 0.0;
        $totalRows = 0;
        $missingWeightCount = 0;

        foreach ($rows as $row) {
            $totalRows++;
            $gQty = (int) $row->quantity_pcs;
            $dQty = (int) $row->defect_pcs;
            $goodPcs += $gQty;
            $ngPcs += $dQty;

            $unitWeight = $this->resolveLostWaxUnitWeightKg($row);
            if ($unitWeight === null || $unitWeight <= 0) {
                if (($gQty + $dQty) > 0) {
                    $missingWeightCount++;
                }

                continue;
            }

            $goodKg += ($gQty * $unitWeight);
            $ngKg += ($dQty * $unitWeight);
        }

        $kgStatus = 'complete';
        if ($totalRows > 0 && $missingWeightCount === $totalRows && ($goodPcs + $ngPcs) > 0) {
            $kgStatus = 'unavailable';
        } elseif ($missingWeightCount > 0) {
            $kgStatus = 'partial';
        }

        return [
            'authorized' => true,
            'system' => 'Lost Wax',
            'checkpoint' => 'Hasil Cor',
            'url' => route('lost-wax.dashboard'),
            'good_pcs' => $goodPcs,
            'ng_pcs' => $ngPcs,
            'total_pcs' => $goodPcs + $ngPcs,
            'good_kg' => $kgStatus === 'unavailable' ? null : round($goodKg, 2),
            'ng_kg' => $kgStatus === 'unavailable' ? null : round($ngKg, 2),
            'total_kg' => $kgStatus === 'unavailable' ? null : round($goodKg + $ngKg, 2),
            'kg_status' => $kgStatus,
            'missing_weight_count' => $missingWeightCount,
        ];
    }

    protected function resolveLostWaxUnitWeightKg(LostWaxCastingResultTree $row): ?float
    {
        $tree = $row->tree;
        if (! $tree) {
            return null;
        }

        $planWeight = $tree->printOrderLine?->productionPlan?->weight;
        if ($planWeight !== null && (float) $planWeight > 0) {
            return (float) $planWeight;
        }

        if ($tree->relationLoaded('allocations') && $tree->allocations->isNotEmpty()) {
            foreach ($tree->allocations as $alloc) {
                $allocWeight = $alloc->printOrderLine?->productionPlan?->weight;
                if ($allocWeight !== null && (float) $allocWeight > 0) {
                    return (float) $allocWeight;
                }
            }
        }

        $refWeight = $tree->workOrder?->itemReference?->unit_weight_snapshot;
        if ($refWeight !== null && (float) $refWeight > 0) {
            return (float) $refWeight;
        }

        return null;
    }

    /**
     * Sand Casting: Hasil QC today via SandCastingDashboardService::getData('1', $user).
     *
     * @return array<string, mixed>
     */
    protected function buildSandCastingCard(?User $user): array
    {
        $zone1 = $this->sandCastingService->getData('1', $user);
        $stages = $zone1['zone_1']['daily_throughput_stages'] ?? [];

        $qcStage = null;
        foreach ($stages as $stg) {
            if (($stg['stage'] ?? '') === 'qc') {
                $qcStage = $stg;
                break;
            }
        }

        $goodPcs = (int) ($qcStage['good_pcs'] ?? 0);
        $ngPcs = (int) ($qcStage['defect_pcs'] ?? 0);
        $goodKg = (float) ($qcStage['weight_kg'] ?? 0.0);
        $ngKg = (float) ($qcStage['defect_kg'] ?? 0.0);
        $missingWeightCount = (int) ($qcStage['missing_weight_count'] ?? 0);

        $kgStatus = 'complete';
        if ($missingWeightCount > 0 && ($goodKg + $ngKg) <= 0.0 && ($goodPcs + $ngPcs) > 0) {
            $kgStatus = 'unavailable';
        } elseif ($missingWeightCount > 0) {
            $kgStatus = 'partial';
        }

        return [
            'authorized' => true,
            'system' => 'Sand Casting',
            'checkpoint' => 'Hasil QC',
            'url' => route('sand-casting.dashboard'),
            'good_pcs' => $goodPcs,
            'ng_pcs' => $ngPcs,
            'total_pcs' => $goodPcs + $ngPcs,
            'good_kg' => $kgStatus === 'unavailable' ? null : round($goodKg, 2),
            'ng_kg' => $kgStatus === 'unavailable' ? null : round($ngKg, 2),
            'total_kg' => $kgStatus === 'unavailable' ? null : round($goodKg + $ngKg, 2),
            'kg_status' => $kgStatus,
            'missing_weight_count' => $missingWeightCount,
        ];
    }

    /**
     * Production Fitting: Hasil QC today via FittingDashboardService::getTodayQcSummary().
     *
     * @return array<string, mixed>
     */
    protected function buildFittingCard(string $todayStr): array
    {
        $summary = $this->fittingService->getTodayQcSummary($todayStr);

        return [
            'authorized' => true,
            'system' => 'Production Fitting',
            'checkpoint' => 'Hasil QC',
            'url' => route('fitting.dashboard'),
            'good_pcs' => $summary['good_pcs'],
            'ng_pcs' => $summary['ng_pcs'],
            'total_pcs' => $summary['total_pcs'],
            'good_kg' => $summary['good_kg'],
            'ng_kg' => $summary['ng_kg'],
            'total_kg' => $summary['total_kg'],
            'kg_status' => $summary['kg_status'],
            'missing_weight_count' => $summary['missing_weight_count'],
        ];
    }
}
