<?php

namespace App\Http\Controllers;

use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Services\Plan\PlanManagementService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PlanController extends Controller
{
    public function __construct(
        protected readonly PlanManagementService $planService
    ) {}
    public function index(Request $request)
    {
        $planGroupId = $request->query('plan_group_id') ? (int) $request->query('plan_group_id') : null;
        $date = $request->query('date');
        $scope = auth()->user()->product_scope;
        $isPpic = auth()->user()->hasRole('ppic');
        $selectedDomain = $request->query('production_domain', 'ALL');
        $search = trim((string) $request->query('search', ''));
        $selectedStatus = $request->query('status');

        if ($planGroupId !== null || $date) {
            // Detail View for a specific planning group
            $allowedSorts = [
                'code',
                'po_number',
                'item_name',
                'production_domain',
                'qty_planned',
                'actual_execution',
                'hasil_cor',
                'remaining_target',
                'status',
                'line_number',
            ];
            $rawSort = (string) $request->query('sort', '');
            $sort = in_array($rawSort, $allowedSorts, true) ? $rawSort : null;
            $direction = strtolower((string) $request->query('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
            $planGroup = null;

            if ($planGroupId !== null) {
                $planGroup = ProductionPlanGroup::whereNull('deleted_at')->find($planGroupId);
                if (! $planGroup) {
                    abort(404, 'Kelompok rencana tidak ditemukan atau telah diarsipkan.');
                }

                if ($isPpic && $scope && $planGroup->product_scope !== $scope) {
                    abort(403, 'Unauthorized.');
                }

                $date = $planGroup->plan_date->format('Y-m-d');
                $groupTitle = $planGroup->title;
                $groupDomain = $planGroup->production_domain;
                $groupScope = $planGroup->product_scope;

                // Query strictly by plan_group_id (cross-date transferred items remain in this group)
                $query = ProductionPlan::where('plan_group_id', $planGroup->id);
            } else {
                // Legacy URL fallback (?date=...&title=...&production_domain=...&product_scope=...)
                $groupTitle = $request->query('title');
                $groupDomain = $request->query('production_domain');
                $groupScope = $request->query('product_scope') ?: ($isPpic ? $scope : null);

                $query = ProductionPlan::whereDate('created_at', $date)
                    ->where(function ($q) {
                        $q->whereNull('plan_group_id')
                            ->orWhereHas('planGroup', fn ($gq) => $gq->whereNull('deleted_at'));
                    });

                if ($groupTitle !== null && $groupTitle !== '') {
                    $query->where('title', $groupTitle);
                }

                if ($groupDomain && $groupDomain !== 'ALL') {
                    $query->where('production_domain', $groupDomain);
                }

                if ($groupScope) {
                    $query->where('product_scope', $groupScope);
                } elseif ($isPpic && $scope) {
                    $query->where('product_scope', $scope);
                }
            }

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhere('item_code', 'like', "%{$search}%")
                        ->orWhere('item_name', 'like', "%{$search}%")
                        ->orWhere('customer', 'like', "%{$search}%")
                        ->orWhere('po_number', 'like', "%{$search}%");
                });
            }

            $plans = $query->orderBy('line_number', 'asc')->orderBy('id', 'asc')->get();

            // Bulk calculate actual execution for detail lines
            $planIds = $plans->pluck('id');
            $scGoods = \App\Models\SandCastingCastingResultLine::whereIn('production_plan_id', $planIds)
                ->groupBy('production_plan_id')
                ->selectRaw('production_plan_id, SUM(qty_good) as total_good')
                ->pluck('total_good', 'production_plan_id');

            $lwGoods = \App\Models\LostWaxPrintOrderLine::whereHas('printOrder', fn ($q) => $q->where('status', '!=', 'CANCELLED'))
                ->whereIn('production_plan_id', $planIds)
                ->groupBy('production_plan_id')
                ->selectRaw('production_plan_id, SUM(qty_executed_good) as total_good')
                ->pluck('total_good', 'production_plan_id');

            foreach ($plans as $plan) {
                if ($plan->production_domain === ProductionPlan::DOMAIN_SAND_CASTING) {
                    $plan->actual_execution = (int) ($scGoods[$plan->id] ?? 0);
                } elseif ($plan->production_domain === ProductionPlan::DOMAIN_LOST_WAX) {
                    $plan->actual_execution = (int) ($lwGoods[$plan->id] ?? 0);
                } else {
                    $plan->actual_execution = 0;
                }

                if ($plan->actual_execution == 0) {
                    $plan->execution_status = 'NOT_STARTED';
                } elseif ($plan->actual_execution < $plan->qty_planned) {
                    $plan->execution_status = 'IN_PROGRESS';
                } else {
                    $plan->execution_status = 'COMPLETED';
                }

                $plan->remaining_target = max(0, $plan->qty_planned - $plan->actual_execution);
                $plan->over_target = $plan->actual_execution > $plan->qty_planned ? ($plan->actual_execution - $plan->qty_planned) : 0;
            }

            if ($selectedStatus) {
                $statusNormalized = strtoupper($selectedStatus);
                if ($statusNormalized === 'PLANNING') {
                    $statusNormalized = 'NOT_STARTED';
                }
                if ($statusNormalized === 'ACTIVE') {
                    $statusNormalized = 'IN_PROGRESS';
                }
                $plans = $plans->filter(fn ($p) => $p->execution_status === $statusNormalized);
            }

            if ($sort) {
                if ($sort === 'po_number') {
                    $plans = $plans->sort(function ($a, $b) use ($direction) {
                        $poA = trim((string) ($a->po_number ?? ''));
                        $poB = trim((string) ($b->po_number ?? ''));
                        $emptyA = ($poA === '' || $poA === '-');
                        $emptyB = ($poB === '' || $poB === '-');
                        if ($emptyA !== $emptyB) {
                            return $emptyA ? 1 : -1;
                        }
                        $cmp = strnatcasecmp($poA, $poB);
                        if ($cmp !== 0) {
                            return $direction === 'desc' ? -$cmp : $cmp;
                        }

                        return $a->id <=> $b->id;
                    })->values();
                } elseif ($sort === 'hasil_cor' || $sort === 'actual_execution') {
                    $plans = $direction === 'desc'
                        ? $plans->sortByDesc('actual_execution')->values()
                        : $plans->sortBy('actual_execution')->values();
                } elseif ($sort === 'remaining_target') {
                    $plans = $direction === 'desc'
                        ? $plans->sortByDesc('remaining_target')->values()
                        : $plans->sortBy('remaining_target')->values();
                } else {
                    $plans = $direction === 'desc'
                        ? $plans->sortByDesc($sort)->values()
                        : $plans->sortBy($sort)->values();
                }
            }

            $planTitle = $planGroup?->title ?? ($groupTitle ?: $plans->first()?->title);
            $headerDomain = $planGroup?->production_domain ?? ($groupDomain && $groupDomain !== 'ALL' ? $groupDomain : $plans->first()?->production_domain);
            $headerScope = $planGroup ? $planGroup->product_scope : ($groupScope ?: $plans->first()?->product_scope);
            $resolvedGroupId = $planGroup?->id ?? $plans->first()?->plan_group_id;

            $transferTargetGroups = collect();
            if ($resolvedGroupId && $headerDomain && $isPpic && $scope && $headerScope === $scope) {
                $transferTargetGroups = ProductionPlanGroup::whereNull('deleted_at')
                    ->where('id', '!=', $resolvedGroupId)
                    ->where('production_domain', $headerDomain)
                    ->where('product_scope', $headerScope)
                    ->orderByDesc('plan_date')
                    ->orderBy('title')
                    ->get();
            }

            return view('plan.list', compact(
                'plans',
                'date',
                'planTitle',
                'sort',
                'direction',
                'selectedDomain',
                'search',
                'selectedStatus',
                'headerDomain',
                'headerScope',
                'groupTitle',
                'groupDomain',
                'groupScope',
                'planGroup',
                'resolvedGroupId',
                'transferTargetGroups'
            ));
        }

        // Summary View (Control Tower Default)
        $query = ProductionPlan::query()
            ->with(['planGroup' => fn ($q) => $q->whereNull('deleted_at')]);

        if ($isPpic && $scope) {
            $query->where('product_scope', $scope);
        }

        if ($selectedDomain && $selectedDomain !== 'ALL') {
            $query->where('production_domain', $selectedDomain);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('customer', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('item_code', 'like', "%{$search}%")
                    ->orWhere('item_name', 'like', "%{$search}%")
                    ->orWhere('po_number', 'like', "%{$search}%");
            });
        }

        $allPlans = $query->get();
        $planIds = $allPlans->pluck('id');

        // Bulk fetch execution good quantities (2 queries total, zero N+1)
        $scGoods = \App\Models\SandCastingCastingResultLine::whereIn('production_plan_id', $planIds)
            ->groupBy('production_plan_id')
            ->selectRaw('production_plan_id, SUM(qty_good) as total_good')
            ->pluck('total_good', 'production_plan_id');

        $lwGoods = \App\Models\LostWaxPrintOrderLine::whereHas('printOrder', fn ($q) => $q->where('status', '!=', 'CANCELLED'))
            ->whereIn('production_plan_id', $planIds)
            ->groupBy('production_plan_id')
            ->selectRaw('production_plan_id, SUM(qty_executed_good) as total_good')
            ->pluck('total_good', 'production_plan_id');

        // Group by plan_group_id when available, falling back to DATE + title + domain + scope
        $grouped = [];
        foreach ($allPlans as $plan) {
            $groupObj = $plan->planGroup;
            if ($plan->plan_group_id !== null && $groupObj === null) {
                continue; // Exclude items belonging to archived groups
            }

            $planDate = $groupObj?->plan_date
                ? $groupObj->plan_date->format('Y-m-d')
                : ($plan->created_at ? $plan->created_at->format('Y-m-d') : now()->format('Y-m-d'));
            $title = $groupObj?->title ?? ($plan->title ?? '');
            $domain = $groupObj?->production_domain ?? ($plan->production_domain ?? ProductionPlan::DOMAIN_LOST_WAX);
            $productScope = $groupObj ? ($groupObj->product_scope ?? '') : ($plan->product_scope ?? '');

            $groupKey = $groupObj
                ? 'group_'.$groupObj->id
                : $planDate.'|'.$title.'|'.$domain.'|'.$productScope;

            if ($domain === ProductionPlan::DOMAIN_SAND_CASTING) {
                $actualGood = (int) ($scGoods[$plan->id] ?? 0);
            } elseif ($domain === ProductionPlan::DOMAIN_LOST_WAX) {
                $actualGood = (int) ($lwGoods[$plan->id] ?? 0);
            } else {
                $actualGood = 0;
            }

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'plan_group_id' => $groupObj?->id,
                    'group_key' => $groupKey,
                    'plan_date' => $planDate,
                    'title' => $title,
                    'production_domain' => $domain,
                    'product_scope' => $productScope,
                    'total_items' => 0,
                    'total_planned' => 0,
                    'total_actual_good' => 0,
                    'customers' => [],
                    'earliest_created_at' => $plan->created_at,
                ];
            }

            $grouped[$groupKey]['total_items']++;
            $grouped[$groupKey]['total_planned'] += (int) $plan->qty_planned;
            $grouped[$groupKey]['total_actual_good'] += $actualGood;
            if ($plan->customer && ! in_array($plan->customer, $grouped[$groupKey]['customers'], true)) {
                $grouped[$groupKey]['customers'][] = $plan->customer;
            }
            if ($plan->created_at && ($grouped[$groupKey]['earliest_created_at'] === null || $plan->created_at < $grouped[$groupKey]['earliest_created_at'])) {
                $grouped[$groupKey]['earliest_created_at'] = $plan->created_at;
            }
        }

        // Transform into rich object for blade view
        $planningGroups = collect($grouped)->map(function ($item) {
            $totalPlanned = $item['total_planned'];
            $totalGood = $item['total_actual_good'];

            if ($totalGood == 0) {
                $status = 'NOT_STARTED';
                $statusLabel = 'Not Started';
                $statusClass = 'bg-gray-100 text-gray-700 border-gray-300';
                $statusIcon = 'fa-clock text-gray-500';
            } elseif ($totalGood < $totalPlanned) {
                $status = 'IN_PROGRESS';
                $statusLabel = 'In Progress';
                $statusClass = 'bg-blue-100 text-blue-800 border-blue-300';
                $statusIcon = 'fa-sync-alt fa-spin text-blue-600';
            } else {
                $status = 'COMPLETED';
                $statusLabel = 'Completed';
                $statusClass = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                $statusIcon = 'fa-check-double text-emerald-600';
            }

            $progressPercentage = $totalPlanned > 0 ? min(100, round(($totalGood / $totalPlanned) * 100, 1)) : 0;
            $achievementPercentage = $totalPlanned > 0 ? round(($totalGood / $totalPlanned) * 100, 1) : 0;
            $isOverTarget = $totalGood > $totalPlanned;
            $overTargetQty = $isOverTarget ? ($totalGood - $totalPlanned) : 0;
            $remainingQty = max(0, $totalPlanned - $totalGood);

            $agingDays = \Carbon\Carbon::parse($item['plan_date'])->diffInDays(now()->startOfDay());
            $agingColor = $agingDays < 7 ? 'blue' : ($agingDays < 14 ? 'yellow' : 'red');

            return (object) array_merge($item, [
                'execution_status' => $status,
                'status_label' => $statusLabel,
                'status_class' => $statusClass,
                'status_icon' => $statusIcon,
                'progress_percentage' => $progressPercentage,
                'achievement_percentage' => $achievementPercentage,
                'is_over_target' => $isOverTarget,
                'over_target_qty' => $overTargetQty,
                'remaining_qty' => $remainingQty,
                'aging_days' => $agingDays,
                'aging_color' => $agingColor,
                'unique_customers' => implode(', ', $item['customers']),
            ]);
        });

        // Filter by derived execution status if selected
        if ($selectedStatus) {
            $statusNormalized = strtoupper($selectedStatus);
            if ($statusNormalized === 'PLANNING') {
                $statusNormalized = 'NOT_STARTED';
            }
            if ($statusNormalized === 'ACTIVE') {
                $statusNormalized = 'IN_PROGRESS';
            }
            $planningGroups = $planningGroups->filter(fn ($g) => $g->execution_status === $statusNormalized);
        }

        // Sort by plan_date desc, earliest_created_at desc
        $dailyStats = $planningGroups->sortByDesc(fn ($g) => $g->plan_date.'_'.($g->earliest_created_at ? $g->earliest_created_at->format('Y-m-d H:i:s') : ''))->values();

        return view('plan.index', compact('dailyStats', 'selectedDomain', 'search', 'selectedStatus'));
    }

    public function create(Request $request)
    {
        $user = auth()->user();
        if (! $user->hasRole('ppic') || ! $user->product_scope) {
            abort(403, 'Hanya user PPIC dengan product scope yang dapat membuat rencana produksi.');
        }

        $targetGroup = null;
        if ($request->filled('plan_group_id')) {
            $targetGroup = ProductionPlanGroup::withTrashed()->find((int) $request->query('plan_group_id'));
            if (! $targetGroup || $targetGroup->trashed()) {
                abort(404, 'Kelompok rencana tidak ditemukan atau telah diarsipkan.');
            }
            if ($targetGroup->product_scope !== $user->product_scope) {
                abort(403, 'Unauthorized.');
            }
        }

        $customers = \App\Models\Customer::where('is_active', true)->orderBy('name')->get();

        return view('plan.create', compact('customers', 'targetGroup'));
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        if (! $user->hasRole('ppic') || ! $user->product_scope) {
            abort(403, 'Hanya user PPIC dengan product scope yang dapat membuat rencana produksi.');
        }

        $isAppendMode = $request->filled('plan_group_id');
        if ($isAppendMode) {
            $data = $request->validate([
                'plan_group_id' => 'required|integer',
                'plans' => 'required|array|min:1',
            ]);

            $targetGroup = ProductionPlanGroup::withTrashed()->find((int) $data['plan_group_id']);
            if (! $targetGroup) {
                abort(404, 'Kelompok rencana tujuan tidak ditemukan.');
            }
            if ($targetGroup->product_scope !== $user->product_scope) {
                abort(403, 'Unauthorized.');
            }

            try {
                $result = $this->planService->addItemsToExistingGroup(
                    $targetGroup,
                    $data['plans'],
                    $user,
                    $request->input('reason')
                );
            } catch (InvalidArgumentException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'errors' => [],
                ], 422);
            }

            if (! ($result['success'] ?? false)) {
                $errors = $result['errors'] ?? [];

                return response()->json([
                    'success' => false,
                    'message' => 'Validasi gagal: Terdapat '.count($errors).' masalah pada data rencana yang diunggah.',
                    'errors' => $errors,
                    'total_submitted' => $result['total_submitted'] ?? count($data['plans']),
                    'rejected_count' => count($errors),
                ], 422);
            }

            $processedCount = (int) ($result['processed'] ?? 0);

            return response()->json([
                'success' => true,
                'message' => $processedCount.' Production Code berhasil ditambahkan ke kelompok ['.$targetGroup->title.']!',
                'processed' => $processedCount,
                'redirect' => route('plan.index', ['plan_group_id' => $targetGroup->id]),
            ]);
        }

        $data = $request->validate([
            'date' => 'nullable|date',
            'title' => 'required|string|max:255',
            'production_domain' => 'required|string|in:'.ProductionPlan::DOMAIN_LOST_WAX.','.ProductionPlan::DOMAIN_SAND_CASTING,
            'is_legacy_stock' => 'nullable|boolean',
            'origin_type' => 'nullable|string|in:'.ProductionPlan::ORIGIN_NORMAL.','.ProductionPlan::ORIGIN_LEGACY_STOCK,
            'plans' => 'required|array|min:1',
        ]);

        $isLegacyStock = $request->boolean('is_legacy_stock')
            || strtoupper((string) ($data['origin_type'] ?? '')) === ProductionPlan::ORIGIN_LEGACY_STOCK;
        $originType = $isLegacyStock ? ProductionPlan::ORIGIN_LEGACY_STOCK : ProductionPlan::ORIGIN_NORMAL;

        try {
            $result = $this->planService->createPlanWithItems(
                [
                    'date' => $data['date'] ?? null,
                    'title' => $data['title'],
                    'production_domain' => $data['production_domain'],
                    'origin_type' => $originType,
                ],
                $data['plans'],
                $user
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => [],
            ], 422);
        }

        if (! ($result['success'] ?? false)) {
            $errors = $result['errors'] ?? [];

            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal: Terdapat '.count($errors).' masalah pada data rencana yang diunggah.',
                'errors' => $errors,
                'total_submitted' => $result['total_submitted'] ?? count($data['plans']),
                'rejected_count' => count($errors),
            ], 422);
        }

        $processedCount = (int) ($result['processed'] ?? 0);

        return response()->json([
            'success' => true,
            'message' => $processedCount.' Rencana Produksi Berhasil Ditambahkan!',
            'processed' => $processedCount,
            'redirect' => route('plan.index'),
        ]);
    }

    public function edit(ProductionPlan $plan)
    {
        $user = auth()->user();
        if (! $user->hasRole('ppic') || ! $user->product_scope || $plan->product_scope !== $user->product_scope) {
            abort(403, 'Unauthorized.');
        }

        $isDomainLocked = $plan->is_closed
            || $plan->printOrderLines()->exists()
            || $plan->castingOrderLines()->exists()
            || $plan->sandCastingResultLines()->exists()
            || $plan->items()->exists()
            || $plan->status !== 'planning';

        return view('plan.edit', compact('plan', 'isDomainLocked'));
    }

    public function update(Request $request, ProductionPlan $plan)
    {
        $user = auth()->user();
        if (! $user->hasRole('ppic') || ! $user->product_scope || $plan->product_scope !== $user->product_scope) {
            abort(403, 'Unauthorized.');
        }

        $data = $request->validate([
            'line_number' => 'required|integer',
            'customer' => 'nullable|string',
            'po_number' => 'required|string',
            'po_quantity' => 'nullable|integer|min:0',
            'item_code' => 'required|string',
            'item_name' => 'required|string',
            'aisi' => 'nullable|string',
            'size' => 'nullable|string',
            'weight' => 'nullable|numeric',
            'qty_planned' => 'required|integer|min:1',
            'status' => 'required|in:planning,active,completed',
            'product_scope' => 'nullable|string|in:FLANGE_STAINLESS,FLANGE_BESI,FITTING_STAINLESS',
            'production_domain' => 'nullable|string|in:'.ProductionPlan::DOMAIN_LOST_WAX.','.ProductionPlan::DOMAIN_SAND_CASTING,
        ]);

        // Always force user's own product scope
        $data['product_scope'] = $user->product_scope;

        // Domain lock guard: prevent changing domain if transactions exist, plan is legacy stock, or plan is not in planning
        if (isset($data['production_domain']) && $data['production_domain'] !== $plan->production_domain) {
            if (($plan->origin_type ?? ProductionPlan::ORIGIN_NORMAL) === ProductionPlan::ORIGIN_LEGACY_STOCK) {
                return back()->withInput()->with('error', 'Domain produksi rencana Stok Lama (Legacy Stock) tidak dapat diubah.');
            }
            $hasTransactions = $plan->is_closed
                || $plan->printOrderLines()->exists()
                || $plan->castingOrderLines()->exists()
                || $plan->sandCastingResultLines()->exists()
                || $plan->items()->exists()
                || $plan->status !== 'planning';
            if ($hasTransactions) {
                return back()->withInput()->with('error', 'Domain produksi tidak dapat diubah karena rencana produksi ini sudah memiliki transaksi atau telah dimulai.');
            }
        }

        // Calculate new qty_remaining if qty_planned changed
        if ($data['qty_planned'] != $plan->qty_planned) {
            $diff = $data['qty_planned'] - $plan->qty_planned;
            $data['qty_remaining'] = max(0, $plan->qty_remaining + $diff);
        }

        $plan->update($data);

        $redirectParams = $plan->plan_group_id
            ? ['plan_group_id' => $plan->plan_group_id]
            : ['date' => $plan->created_at->format('Y-m-d')];

        return redirect()->route('plan.index', $redirectParams)
            ->with('success', 'Rencana berhasil diperbarui.');
    }

    public function destroy(Request $request, ProductionPlan $plan)
    {
        $user = auth()->user();
        if (! $user->hasRole('ppic') || ! $user->product_scope || $plan->product_scope !== $user->product_scope) {
            abort(403, 'Unauthorized.');
        }

        try {
            $reason = trim((string) $request->input('reason', ''));
            $this->planService->deleteItem(
                $plan,
                $user,
                $reason !== '' ? $reason : 'Dihapus melalui halaman Plan'
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Rencana berhasil dihapus.');
    }

    public function updateTitle(Request $request)
    {
        $user = auth()->user();
        if (! $user->hasRole('ppic') || ! $user->product_scope) {
            abort(403, 'Hanya user PPIC dengan product scope yang dapat memperbarui judul rencana.');
        }

        $request->validate([
            'date' => 'required_without:plan_group_id|nullable|date',
            'title' => 'required|string|max:255',
            'plan_group_id' => 'nullable|integer',
            'old_title' => 'nullable|string|max:255',
            'production_domain' => 'nullable|string',
        ]);

        try {
            if ($request->filled('plan_group_id')) {
                $group = ProductionPlanGroup::where('product_scope', $user->product_scope)
                    ->findOrFail((int) $request->input('plan_group_id'));
                $this->planService->renameGroup($group, $request->input('title'), $user);
            } else {
                $groupQuery = ProductionPlanGroup::whereDate('plan_date', $request->date)
                    ->where('product_scope', $user->product_scope);

                if ($request->filled('old_title')) {
                    $groupQuery->where('title', $request->input('old_title'));
                }
                if ($request->filled('production_domain') && $request->input('production_domain') !== 'ALL') {
                    $groupQuery->where('production_domain', $request->input('production_domain'));
                }

                $groups = $groupQuery->get();
                foreach ($groups as $g) {
                    $this->planService->renameGroup($g, $request->input('title'), $user);
                }
            }
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Judul Rencana berhasil diperbarui.');
    }

    public function transfer(Request $request)
    {
        $user = auth()->user();
        if (! $user->hasRole('ppic') || ! $user->product_scope) {
            abort(403, 'Hanya user PPIC dengan product scope yang dapat memindahkan kode produksi.');
        }

        $validated = $request->validate([
            'source_group_id' => 'required|integer',
            'target_group_id' => 'required|integer',
            'plan_ids' => 'required|array|min:1',
            'plan_ids.*' => 'required|integer',
            'reason' => 'required|string|max:500',
        ], [
            'plan_ids.required' => 'Pilih minimal satu Production Code untuk dipindahkan.',
            'target_group_id.required' => 'Kelompok tujuan wajib dipilih.',
            'reason.required' => 'Alasan pemindahan wajib diisi.',
        ]);

        $sourceGroup = ProductionPlanGroup::withTrashed()->find((int) $validated['source_group_id']);
        $targetGroup = ProductionPlanGroup::withTrashed()->find((int) $validated['target_group_id']);

        if (! $sourceGroup || ! $targetGroup) {
            return back()->withInput()->with('error', 'Kelompok asal atau kelompok tujuan tidak ditemukan.');
        }

        if ($sourceGroup->product_scope !== $user->product_scope || $targetGroup->product_scope !== $user->product_scope) {
            abort(403, 'Unauthorized product scope.');
        }

        try {
            $result = $this->planService->transferItems(
                $validated['plan_ids'],
                $targetGroup,
                $user,
                $validated['reason'],
                $sourceGroup
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('plan.index', ['plan_group_id' => $targetGroup->id])
            ->with('success', "{$result['moved_count']} Production Code berhasil dipindahkan ke kelompok [{$targetGroup->title}].");
    }
}
