<?php

namespace App\Http\Controllers\Fitting;

use App\Http\Controllers\Controller;
use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Services\Fitting\FittingDefectService;
use App\Services\Fitting\FittingQuantityResolverService;
use App\Services\Fitting\FittingStageAuthorizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class FittingQcDefectController extends Controller
{
    public function __construct(
        protected FittingDefectService $defectService,
        protected FittingQuantityResolverService $quantityResolver,
        protected FittingStageAuthorizationService $authorizationService
    ) {}

    /**
     * Render Fitting Production QC Defect Verification Dashboard (Admin QC Fitting + System Admin).
     */
    public function index(Request $request): View
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $rawMode = (string) $request->query('mode', 'waiting');
        $mode = match ($rawMode) {
            'confirmed', 'recorded' => 'confirmed',
            default => 'waiting',
        };

        $rawStage = $request->query('stage');
        if ($rawStage === null || $rawStage === '' || $rawStage === 'all') {
            $selectedStage = FittingItem::STAGE_NETTO_PF;
        } else {
            $selectedStage = FittingStageAuthorizationService::normalizeStage((string) $rawStage);
            if ($selectedStage === null) {
                abort(404, "Tahap operasional Fitting '{$rawStage}' tidak valid.");
            }
        }

        $search = trim((string) $request->query('search', ''));
        $draftStatus = (string) $request->query('draft_status', 'all');
        if (! in_array($draftStatus, ['all', 'has_draft', 'no_draft'], true)) {
            $draftStatus = 'all';
        }

        $baseActiveQuery = fn () => \App\Models\FittingStageExecution::query()
            ->where('defect_qty', '>', 0) // Phase 4.1: defect 0 (manual & Auto-Nihil) NEVER enters QC queue
            ->whereHas('fittingItem', fn ($q) => $q->where('status', FittingItem::STATUS_ACTIVE));

        $waitingCounts = $baseActiveQuery()
            ->where('status', FittingStageExecution::STATUS_WAITING_QC)
            ->selectRaw('stage, COUNT(*) as cnt')
            ->groupBy('stage')
            ->pluck('cnt', 'stage')
            ->all();

        $confirmedCounts = $baseActiveQuery()
            ->where('status', FittingStageExecution::STATUS_CONFIRMED)
            ->selectRaw('stage, COUNT(*) as cnt')
            ->groupBy('stage')
            ->pluck('cnt', 'stage')
            ->all();

        $reopenedTotal = (int) $baseActiveQuery()
            ->where('status', FittingStageExecution::STATUS_REOPENED_FOR_CORRECTION)
            ->count();

        $summary = [
            'waiting_total' => (int) array_sum($waitingCounts),
            'confirmed_total' => (int) array_sum($confirmedCounts),
            'reopened_total' => $reopenedTotal,
            'per_stage_waiting' => $waitingCounts,
            'per_stage_confirmed' => $confirmedCounts,
        ];

        $query = $baseActiveQuery()
            ->with([
                'fittingItem.stageExecutions',
                'fittingItem.transfer',
                'operator',
                'defectEnteredBy',
                'qcVerifiedBy',
                'defects.defectType',
                'defectLogs.user',
            ]);

        if ($mode === 'waiting') {
            $query->where('status', FittingStageExecution::STATUS_WAITING_QC)
                ->orderBy('defect_entered_at', 'asc')
                ->orderBy('id', 'asc');
        } else {
            $query->where('status', FittingStageExecution::STATUS_CONFIRMED)
                ->orderByDesc('qc_verified_at')
                ->orderByDesc('id');
        }

        if ($selectedStage !== null) {
            $query->where('stage', $selectedStage);
        }

        if ($draftStatus === 'has_draft') {
            $query->whereHas('defects');
        } elseif ($draftStatus === 'no_draft') {
            $query->whereDoesntHave('defects');
        }

        if ($search !== '') {
            $query->whereHas('fittingItem', function ($q) use ($search) {
                $q->where('traveler_number', 'like', "%{$search}%")
                    ->orWhere('heat_number', 'like', "%{$search}%")
                    ->orWhere('production_code', 'like', "%{$search}%")
                    ->orWhere('item_code', 'like', "%{$search}%")
                    ->orWhere('item_name', 'like', "%{$search}%")
                    ->orWhere('customer', 'like', "%{$search}%");
            });
        }

        $executions = $query->paginate(25)->appends($request->query());

        $executions->getCollection()->transform(function (FittingStageExecution $exec) {
            $item = $exec->fittingItem;
            $exec->setAttribute('effective_input_qty', $item ? $this->quantityResolver->resolveEffectiveInputQty($item, $exec->stage) : (int) $exec->input_qty);
            $exec->setAttribute('effective_good_qty', $item ? $this->quantityResolver->resolveEffectiveGoodQty($item, $exec->stage) : (int) $exec->good_qty);
            $exec->setAttribute('is_quality_locked', $item ? $this->defectService->isStageQualityLocked($exec, $item) : false);

            return $exec;
        });

        // Master defect types for Fitting (17 canonical active categories only)
        $canonicalOrder = array_flip(\App\Models\DefectType::FITTING_STANDARD_CATEGORIES);
        $allActiveFittingDefects = \App\Models\DefectType::fittingCanonicalActive()
            ->get()
            ->sortBy(fn ($dt) => $canonicalOrder[$dt->name] ?? 999)
            ->values();

        $universalDefectList = $allActiveFittingDefects->map(fn ($dt) => [
            'id' => (int) $dt->id,
            'name' => $dt->name,
            'department' => $dt->department,
        ])->values()->all();

        $defectTypesMap = [];
        foreach (FittingItem::STAGES as $stageKey) {
            $defectTypesMap[$stageKey] = $universalDefectList;
        }

        return view('fitting.qc-defects.index', [
            'summary' => $summary,
            'executions' => $executions,
            'mode' => $mode,
            'selectedStage' => $selectedStage,
            'stages' => FittingItem::STAGES,
            'stageLabels' => FittingStageAuthorizationService::STAGE_LABELS,
            'search' => $search,
            'draftStatus' => $draftStatus,
            'defectTypesMap' => $defectTypesMap,
        ]);
    }

    /**
     * Save draft QC defect classification breakdown (keeps WAITING_QC).
     */
    public function saveDraft(Request $request, FittingStageExecution $execution): JsonResponse|RedirectResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);

            $validated = $request->validate([
                'inspection_date' => 'nullable|date|before_or_equal:today',
                'defects' => 'required|array|min:1',
                'defects.*.defect_type_id' => 'required|integer|exists:defect_types,id',
                'defects.*.qty' => 'required|integer|min:1',
                'defects.*.notes' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:500',
            ], [
                'inspection_date.date' => 'Format tanggal pemeriksaan tidak valid.',
                'inspection_date.before_or_equal' => 'Tanggal pemeriksaan tidak boleh di masa depan.',
                'defects.required' => 'Rincian jenis kerusakan wajib diisi untuk menyimpan draft.',
                'defects.min' => 'Rincian jenis kerusakan minimal 1 baris.',
                'defects.*.defect_type_id.required' => 'Jenis kerusakan wajib dipilih.',
                'defects.*.defect_type_id.exists' => 'Jenis kerusakan yang dipilih tidak ditemukan di master.',
                'defects.*.qty.required' => 'Kuantitas kerusakan wajib diisi.',
                'defects.*.qty.min' => 'Kuantitas kerusakan minimal 1 PCS.',
            ]);

            $updated = $this->defectService->saveQcBreakdownDraft(
                executionOrId: $execution,
                defects: $validated['defects'],
                user: $user,
                notes: $validated['notes'] ?? null,
                inspectionDate: $validated['inspection_date'] ?? null
            );

            $pfktr = $updated->fittingItem?->traveler_number ?? 'PFKTR';
            $draftTotal = (int) $updated->defects->sum('qty');
            $message = "Draft rincian defect {$pfktr} berhasil disimpan ({$draftTotal}/{$updated->defect_qty} PCS).";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => [
                        'execution_id' => $updated->id,
                        'traveler_number' => $pfktr,
                        'stage' => $updated->stage,
                        'status' => $updated->status,
                        'defect_qty' => (int) $updated->defect_qty,
                        'draft_qty' => $draftTotal,
                        'defects' => $updated->defects->map(fn ($d) => [
                            'id' => $d->id,
                            'defect_type_id' => $d->defect_type_id,
                            'defect_name' => $d->defectType?->name,
                            'qty' => (int) $d->qty,
                            'notes' => $d->notes,
                        ])->values()->all(),
                    ],
                ]);
            }

            return redirect()
                ->route('fitting.qc-defects.index', ['mode' => 'waiting', 'stage' => $updated->stage])
                ->with('success', $message);
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi data gagal.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withInput()->withErrors($e->validator);
        } catch (Throwable $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan draft QC Fitting.'], 500);
            }

            return back()->withInput()->with('error', 'Terjadi kesalahan sistem: '.$e->getMessage());
        }
    }

    /**
     * Verify & confirm defect classification breakdown (WAITING_QC -> CONFIRMED).
     */
    public function verify(Request $request, FittingStageExecution $execution): JsonResponse|RedirectResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);

            $validated = $request->validate([
                'inspection_date' => 'nullable|date|before_or_equal:today',
                'defects' => 'nullable|array',
                'defects.*.defect_type_id' => 'required_with:defects|integer|exists:defect_types,id',
                'defects.*.qty' => 'required_with:defects|integer|min:1',
                'defects.*.notes' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:500',
            ], [
                'inspection_date.date' => 'Format tanggal pemeriksaan tidak valid.',
                'inspection_date.before_or_equal' => 'Tanggal pemeriksaan tidak boleh di masa depan.',
                'defects.*.defect_type_id.required_with' => 'Jenis kerusakan wajib dipilih.',
                'defects.*.defect_type_id.exists' => 'Jenis kerusakan yang dipilih tidak valid.',
                'defects.*.qty.required_with' => 'Kuantitas kerusakan wajib diisi.',
                'defects.*.qty.min' => 'Kuantitas kerusakan minimal 1 PCS.',
            ]);

            $confirmed = $this->defectService->verifyQcBreakdown(
                executionOrId: $execution,
                defects: $validated['defects'] ?? [],
                user: $user,
                notes: $validated['notes'] ?? null,
                inspectionDate: $validated['inspection_date'] ?? null
            );

            $pfktr = $confirmed->fittingItem?->traveler_number ?? 'PFKTR';
            $message = "Verifikasi QC {$pfktr} berhasil dikonfirmasi. Status: CONFIRMED.";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => [
                        'execution_id' => $confirmed->id,
                        'traveler_number' => $pfktr,
                        'stage' => $confirmed->stage,
                        'checkpoint_code' => $confirmed->checkpoint_code,
                        'defect_qty' => (int) $confirmed->defect_qty,
                        'good_qty' => (int) $confirmed->good_qty,
                        'status' => $confirmed->status,
                        'qc_verified_at' => $confirmed->qc_verified_at?->toIso8601String(),
                        'qc_verified_by' => $confirmed->qc_verified_by,
                    ],
                ]);
            }

            return redirect()
                ->route('fitting.qc-defects.index', ['mode' => 'waiting', 'stage' => $confirmed->stage])
                ->with('success', $message);
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi data gagal.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withInput()->withErrors($e->validator);
        } catch (Throwable $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat verifikasi QC Fitting.'], 500);
            }

            return back()->withInput()->with('error', 'Terjadi kesalahan sistem: '.$e->getMessage());
        }
    }

    /**
     * Return a WAITING_QC execution back to WAITING_DEFECT for PPIC correction.
     */
    public function returnForCorrection(Request $request, FittingStageExecution $execution): JsonResponse|RedirectResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);

            $validated = $request->validate([
                'reason' => 'required|string|min:3|max:500',
            ], [
                'reason.required' => 'Alasan pengembalian untuk koreksi wajib diisi.',
                'reason.min' => 'Alasan pengembalian minimal 3 karakter.',
            ]);

            $returned = $this->defectService->returnForCorrection(
                executionOrId: $execution,
                user: $user,
                reason: $validated['reason']
            );

            $pfktr = $returned->fittingItem?->traveler_number ?? 'PFKTR';
            $message = "Eksekusi {$pfktr} dikembalikan ke Admin PPIC (WAITING_DEFECT) untuk koreksi.";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => [
                        'execution_id' => $returned->id,
                        'traveler_number' => $pfktr,
                        'stage' => $returned->stage,
                        'status' => $returned->status,
                        'notes' => $returned->notes,
                    ],
                ]);
            }

            return redirect()
                ->route('fitting.qc-defects.index', ['mode' => 'waiting', 'stage' => $returned->stage])
                ->with('success', $message);
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi data gagal.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withInput()->withErrors($e->validator);
        } catch (Throwable $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat mengembalikan data ke PPIC.'], 500);
            }

            return back()->withInput()->with('error', 'Terjadi kesalahan sistem: '.$e->getMessage());
        }
    }

    /**
     * Reopen a CONFIRMED execution for two-party correction (Admin QC Fitting + System Admin).
     * Archives previous QC verification snapshot permanently without altering PPIC defect_qty.
     */
    public function reopen(Request $request, FittingStageExecution $execution): JsonResponse|RedirectResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);

            $validated = $request->validate([
                'reason' => 'required|string|min:3|max:1000',
            ], [
                'reason.required' => 'Alasan pembukaan kembali verifikasi QC wajib diisi.',
                'reason.min' => 'Alasan pembukaan kembali verifikasi QC minimal 3 karakter.',
            ]);

            $reopened = $this->defectService->reopenConfirmedForCorrection(
                executionOrId: $execution,
                user: $user,
                reason: $validated['reason']
            );

            $pfktr = $reopened->fittingItem?->traveler_number ?? 'PFKTR';
            $message = "Verifikasi QC {$pfktr} berhasil dibuka kembali (REOPENED_FOR_CORRECTION) untuk ditindaklanjuti Admin PPIC. Histori verifikasi sebelumnya telah diarsipkan.";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => [
                        'execution_id' => $reopened->id,
                        'traveler_number' => $pfktr,
                        'stage' => $reopened->stage,
                        'defect_qty' => (int) $reopened->defect_qty,
                        'status' => $reopened->status,
                        'notes' => $reopened->notes,
                    ],
                ]);
            }

            return redirect()
                ->route('fitting.qc-defects.index', ['mode' => 'confirmed', 'stage' => $reopened->stage])
                ->with('success', $message);
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi data gagal.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withInput()->withErrors($e->validator);
        } catch (Throwable $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat membuka kembali verifikasi QC.'], 500);
            }

            return back()->withInput()->with('error', 'Terjadi kesalahan sistem: '.$e->getMessage());
        }
    }

    /**
     * Render the mobile-friendly Android QC Defect Classification & Near Real-Time interface for Fitting.
     */
    public function mobile(): View
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $canonicalOrder = array_flip(\App\Models\DefectType::FITTING_STANDARD_CATEGORIES);
        $universalDefectList = \App\Models\DefectType::fittingCanonicalActive()
            ->get()
            ->sortBy(fn ($dt) => $canonicalOrder[$dt->name] ?? 999)
            ->values()
            ->map(fn ($dt) => [
                'id' => (int) $dt->id,
                'name' => $dt->name,
                'department' => $dt->department,
            ])
            ->values()
            ->all();

        $defectTypesMap = [];
        foreach (FittingItem::STAGES as $stageKey) {
            $defectTypesMap[$stageKey] = $universalDefectList;
        }

        return view('fitting.qc-defects.mobile', [
            'stages' => FittingItem::STAGES,
            'stageLabels' => FittingStageAuthorizationService::STAGE_LABELS,
            'defectTypesMap' => $defectTypesMap,
            'feedUrl' => route('fitting.qc-defects.mobile-feed'),
            'lookupKtrBaseUrl' => url('/fitting/qc-defects/lookup-ktr'),
            'saveDraftUrlTemplate' => route('fitting.qc-defects.mobile-save-draft', ['execution' => '__EXECUTION_ID__']),
            'verifyUrlTemplate' => route('fitting.qc-defects.mobile-verify', ['execution' => '__EXECUTION_ID__']),
            'reopenUrlTemplate' => route('fitting.qc-defects.reopen', ['execution' => '__EXECUTION_ID__']),
            'desktopUrl' => route('fitting.qc-defects.index'),
        ]);
    }

    /**
     * Lightweight near real-time polling endpoint for Mobile QC Fitting queue & summary.
     */
    public function mobileFeed(Request $request): JsonResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }

        $rawStage = $request->query('stage');
        $canonicalStage = null;
        if (is_string($rawStage) && trim($rawStage) !== '' && trim($rawStage) !== 'all') {
            $canonicalStage = FittingStageAuthorizationService::normalizeStage(trim($rawStage));
        }

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $baseActiveQuery = fn () => FittingStageExecution::query()
            ->where('defect_qty', '>', 0)
            ->whereHas('fittingItem', fn ($q) => $q->where('status', FittingItem::STATUS_ACTIVE));

        $waitingAgg = $baseActiveQuery()
            ->where('status', FittingStageExecution::STATUS_WAITING_QC)
            ->selectRaw('stage, COUNT(*) as cnt, COALESCE(SUM(defect_qty), 0) as pcs, MAX(updated_at) as max_updated')
            ->groupBy('stage')
            ->get();

        $stageCounts = array_fill_keys(FittingItem::STAGES, 0);
        $waitingCount = 0;
        $waitingPcs = 0;
        $maxUpdated = '';
        foreach ($waitingAgg as $row) {
            $stageCounts[$row->stage] = (int) $row->cnt;
            $waitingCount += (int) $row->cnt;
            $waitingPcs += (int) $row->pcs;
            if ((string) $row->max_updated > $maxUpdated) {
                $maxUpdated = (string) $row->max_updated;
            }
        }

        $todayVerifiedCount = $baseActiveQuery()
            ->where('status', FittingStageExecution::STATUS_CONFIRMED)
            ->whereDate('qc_verified_at', now()->toDateString())
            ->count();

        $applySearch = function ($q) use ($search) {
            if ($search === '') {
                return;
            }
            $q->whereHas('fittingItem', function ($itemQ) use ($search) {
                $itemQ->where('traveler_number', 'like', "%{$search}%")
                    ->orWhere('heat_number', 'like', "%{$search}%")
                    ->orWhere('production_code', 'like', "%{$search}%")
                    ->orWhere('item_code', 'like', "%{$search}%")
                    ->orWhere('item_name', 'like', "%{$search}%")
                    ->orWhere('customer', 'like', "%{$search}%");
            });
        };

        $queueQuery = $baseActiveQuery()
            ->where('status', FittingStageExecution::STATUS_WAITING_QC)
            ->with([
                'fittingItem.stageExecutions',
                'fittingItem.productionPlan',
                'operator',
                'defectEnteredBy',
                'qcVerifiedBy',
                'defects.defectType',
                'defectLogs.user',
            ])
            ->orderBy('defect_entered_at', 'asc')
            ->orderBy('id', 'asc');

        if ($canonicalStage !== null) {
            $queueQuery->where('stage', $canonicalStage);
        }
        $applySearch($queueQuery);

        $queue = $queueQuery->limit(50)->get()
            ->map(fn (FittingStageExecution $exec) => $this->formatMobileQcCard($exec))
            ->filter()
            ->values()
            ->all();

        $historyQuery = $baseActiveQuery()
            ->where('status', FittingStageExecution::STATUS_CONFIRMED)
            ->with([
                'fittingItem.stageExecutions',
                'fittingItem.productionPlan',
                'operator',
                'defectEnteredBy',
                'qcVerifiedBy',
                'defects.defectType',
                'defectLogs.user',
            ])
            ->orderByDesc('qc_verified_at')
            ->orderByDesc('id');

        if ($canonicalStage !== null) {
            $historyQuery->where('stage', $canonicalStage);
        }
        $applySearch($historyQuery);

        $recentConfirmed = $historyQuery->limit(20)->get()
            ->map(fn (FittingStageExecution $exec) => $this->formatMobileQcCard($exec))
            ->filter()
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'waiting_count' => $waitingCount,
                    'waiting_pcs' => $waitingPcs,
                    'today_verified_count' => $todayVerifiedCount,
                    'stage_counts' => $stageCounts,
                    'max_updated' => $maxUpdated,
                ],
                'queue' => $queue,
                'recent_confirmed' => $recentConfirmed,
            ],
        ]);
    }

    /**
     * Lookup active FittingItem by traveler_number (PFKTR) for Mobile QC scanner.
     */
    public function lookupKtr(string $travelerNumber): JsonResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }

        $cleaned = strtoupper(urldecode(trim($travelerNumber)));
        if ($cleaned === '') {
            return response()->json(['success' => false, 'message' => 'Nomor PFKTR wajib diisi.'], 422);
        }

        $item = FittingItem::with([
            'productionPlan',
            'stageExecutions' => fn ($q) => $q->orderBy('executed_at', 'asc')->orderBy('id', 'asc')
                ->with(['operator', 'defectEnteredBy', 'qcVerifiedBy', 'defects.defectType', 'defectLogs.user']),
        ])
            ->where('status', FittingItem::STATUS_ACTIVE)
            ->where('traveler_number', $cleaned)
            ->first();

        if (! $item) {
            return response()->json(['success' => false, 'message' => "PFKTR aktif '{$cleaned}' tidak ditemukan."], 404);
        }

        $executions = [];
        foreach ($item->stageExecutions as $exec) {
            if ((int) $exec->defect_qty <= 0) {
                continue;
            }
            if (! in_array($exec->status, [
                FittingStageExecution::STATUS_WAITING_QC,
                FittingStageExecution::STATUS_CONFIRMED,
                FittingStageExecution::STATUS_REOPENED_FOR_CORRECTION,
            ], true)) {
                continue;
            }
            $exec->setRelation('fittingItem', $item);
            $executions[] = $this->formatMobileQcCard($exec);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'traveler_number' => $item->traveler_number,
                'production_code' => $item->production_code ?? $item->productionPlan?->code ?? '-',
                'item_name' => $item->item_name ?? $item->productionPlan?->item_name ?? '-',
                'customer' => $item->customer ?? $item->productionPlan?->customer ?? '-',
                'heat_number' => $item->heat_number ?? '-',
                'line_number' => $item->productionPlan?->line_number ?? '-',
                'executions' => array_values(array_filter($executions)),
            ],
        ]);
    }

    /**
     * Save partial QC classification draft on mobile with expected_defect_qty & idempotency.
     */
    public function mobileSaveDraft(Request $request, FittingStageExecution $execution): JsonResponse
    {
        return $this->handleMobileQcSubmit($request, $execution, 'draft');
    }

    /**
     * Confirm final QC classification on mobile with expected_defect_qty & idempotency.
     */
    public function mobileVerify(Request $request, FittingStageExecution $execution): JsonResponse
    {
        return $this->handleMobileQcSubmit($request, $execution, 'verify');
    }

    protected function handleMobileQcSubmit(Request $request, FittingStageExecution $execution, string $mode): JsonResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);

            $rules = [
                'expected_defect_qty' => 'nullable|integer|min:0',
                'inspection_date' => 'nullable|date|before_or_equal:today',
                'defects' => $mode === 'draft' ? 'required|array|min:1' : 'nullable|array',
                'defects.*.defect_type_id' => 'required_with:defects|integer|exists:defect_types,id',
                'defects.*.qty' => 'required_with:defects|integer|min:1',
                'defects.*.notes' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:500',
                'idempotency_key' => 'nullable|string|max:64',
            ];

            $validated = $request->validate($rules, [
                'defects.required' => 'Rincian jenis kerusakan wajib diisi untuk menyimpan draft.',
                'defects.*.defect_type_id.required_with' => 'Jenis kerusakan wajib dipilih.',
                'defects.*.defect_type_id.exists' => 'Jenis kerusakan tidak valid.',
                'defects.*.qty.required_with' => 'Kuantitas kerusakan wajib diisi.',
                'defects.*.qty.min' => 'Kuantitas kerusakan minimal 1 PCS.',
            ]);

            $idempotencyKey = $request->header('X-Idempotency-Key') ?? ($validated['idempotency_key'] ?? null);

            $result = $this->defectService->submitMobileQcClassification(
                executionOrId: $execution,
                mode: $mode,
                defects: $validated['defects'] ?? [],
                expectedDefectQty: isset($validated['expected_defect_qty']) ? (int) $validated['expected_defect_qty'] : null,
                user: $user,
                notes: $validated['notes'] ?? null,
                inspectionDate: $validated['inspection_date'] ?? null,
                idempotencyKey: $idempotencyKey
            );

            /** @var FittingStageExecution $updated */
            $updated = $result['execution'];
            $pfktr = $updated->fittingItem?->traveler_number ?? 'PFKTR';
            $draftQty = (int) $updated->defects->sum('qty');

            $message = match ($result['action']) {
                'IDEMPOTENT_REPLAY' => "Request duplikat terdeteksi. Data QC {$pfktr} tetap aman ({$draftQty}/{$updated->defect_qty} PCS).",
                'SAVED_DRAFT' => "Draft QC {$pfktr} tersimpan ({$draftQty}/{$updated->defect_qty} PCS).",
                default => "Verifikasi QC {$pfktr} berhasil dikonfirmasi ({$updated->defect_qty} PCS). Status: CONFIRMED.",
            };

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'execution_id' => $updated->id,
                    'action' => $result['action'],
                    'traveler_number' => $pfktr,
                    'stage' => $updated->stage,
                    'defect_qty' => (int) $updated->defect_qty,
                    'draft_qty' => $draftQty,
                    'status' => $updated->status,
                    'qc_verified_at' => $updated->qc_verified_at?->format('Y-m-d H:i:s'),
                    'defects' => $updated->defects->map(fn ($d) => [
                        'id' => $d->id,
                        'defect_type_id' => $d->defect_type_id,
                        'defect_name' => $d->defectType?->name,
                        'qty' => (int) $d->qty,
                        'notes' => $d->notes,
                    ])->values()->all(),
                ],
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi data gagal.',
                'errors' => $e->errors(),
            ], 422);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 409) {
                $fresh = FittingStageExecution::find($execution->id);

                return response()->json([
                    'success' => false,
                    'conflict' => true,
                    'latest_defect_qty' => $fresh ? (int) $fresh->defect_qty : null,
                    'latest_status' => $fresh?->status,
                    'message' => $e->getMessage(),
                ], 409);
            }

            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan klasifikasi QC Fitting.'], 500);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan klasifikasi QC Fitting.'], 500);
        }
    }

    /**
     * Format a FittingStageExecution into a lightweight mobile QC card payload.
     */
    protected function formatMobileQcCard(FittingStageExecution $exec): ?array
    {
        $item = $exec->fittingItem;
        if (! $item || $item->status !== FittingItem::STATUS_ACTIVE) {
            return null;
        }

        $defects = $exec->defects->map(fn ($d) => [
            'id' => $d->id,
            'defect_type_id' => (int) $d->defect_type_id,
            'defect_name' => $d->defectType?->name,
            'qty' => (int) $d->qty,
            'notes' => $d->notes,
        ])->values()->all();

        $draftQty = (int) $exec->defects->sum('qty');
        $stageLabels = FittingStageAuthorizationService::STAGE_LABELS;

        return [
            'id' => $exec->id,
            'execution_id' => $exec->id,
            'traveler_number' => $item->traveler_number,
            'production_code' => $item->production_code ?? $item->productionPlan?->code ?? '-',
            'heat_number' => $item->heat_number ?? '-',
            'item_name' => $item->item_name ?? $item->productionPlan?->item_name ?? '-',
            'customer' => $item->customer ?? $item->productionPlan?->customer ?? '-',
            'line_number' => $item->productionPlan?->line_number ?? '-',
            'stage' => $exec->stage,
            'stage_label' => $stageLabels[$exec->stage] ?? strtoupper($exec->stage),
            'input_qty' => (int) $exec->input_qty,
            'defect_qty' => (int) $exec->defect_qty,
            'draft_qty' => $draftQty,
            'good_qty' => (int) $exec->good_qty,
            'status' => $exec->status,
            'is_quality_locked' => $this->defectService->isStageQualityLocked($exec, $item),
            'inspection_date' => $exec->inspection_date?->format('Y-m-d') ?? $exec->executed_at?->format('Y-m-d') ?? now()->toDateString(),
            'qc_verified_at' => $exec->qc_verified_at?->format('d-m-Y H:i'),
            'defect_entered_at' => $exec->defect_entered_at?->format('d-m-Y H:i'),
            'defects' => $defects,
        ];
    }
}
