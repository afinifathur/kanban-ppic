<?php

namespace App\Http\Controllers\SandCasting;

use App\Http\Controllers\Controller;
use App\Models\DefectType;
use App\Models\SandCastingStageExecution;
use App\Services\SandCasting\SandCastingProductionFloorQueryService;
use App\Services\SandCasting\SandCastingStageAuthorizationService;
use App\Services\SandCasting\SandCastingStageExecutionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class QcDefectVerificationController extends Controller
{
    public const STAGE_LABELS = [
        'netto' => 'NETTO',
        'bubut_od' => 'BUBUT OD',
        'bubut_cnc' => 'BUBUT CNC',
        'bor' => 'BOR',
        'qc' => 'QC',
        'gudang_jadi' => 'GUDANG JADI',
    ];

    public function __construct(
        protected SandCastingProductionFloorQueryService $queryService,
        protected SandCastingStageExecutionService $executionService,
        protected SandCastingStageAuthorizationService $authorizationService
    ) {}

    /**
     * Render the QC Defect Verification 6-tab dashboard.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $mode = $request->query('mode', 'unrecorded');
        if (! in_array($mode, ['unrecorded', 'recorded'], true)) {
            $mode = 'unrecorded';
        }

        $rawDraftStatus = $request->query('draft_status', 'all');
        $draftStatus = in_array($rawDraftStatus, ['has_draft', 'no_draft'], true) ? $rawDraftStatus : 'all';

        $filters = [
            'search' => $request->query('search'),
            'draft_status' => $draftStatus,
        ];

        $rawStage = $request->query('stage');
        $selectedStage = null;
        $invalidStage = null;

        if ($rawStage !== null && $rawStage !== '') {
            if ($rawStage === 'all') {
                $invalidStage = 'all';
            } else {
                $canonical = SandCastingStageAuthorizationService::normalizeStage($rawStage);
                if ($canonical && in_array($canonical, SandCastingStageExecutionService::STAGES, true)) {
                    $selectedStage = $canonical;
                } else {
                    $invalidStage = $rawStage;
                }
            }
        }

        $summary = $this->queryService->getQcVerificationSummary();
        $paginatedExecutions = $this->queryService->getQcVerificationPaginated($mode, $selectedStage, $filters, 25);
        $paginatedExecutions->appends($request->query());

        // Backward compatibility queue data
        $queues = $this->queryService->getAllQcVerificationQueues($filters);
        $activeTab = $selectedStage ?? 'netto';

        // Defect types map per stage for modal dropdown
        $defectTypesMap = [];
        foreach (SandCastingStageExecutionService::STAGES as $stageKey) {
            $defectTypesMap[$stageKey] = $this->queryService->getStageDefectTypes($stageKey)->map(fn ($dt) => [
                'id' => $dt->id,
                'name' => $dt->name,
                'department' => $dt->department,
            ])->values()->all();
        }

        return view('sand-casting.qc-defects.index', [
            'summary' => $summary,
            'executions' => $paginatedExecutions,
            'mode' => $mode,
            'selectedStage' => $selectedStage,
            'invalidStage' => $invalidStage,
            'queues' => $queues,
            'stages' => SandCastingStageExecutionService::STAGES,
            'stageLabels' => self::STAGE_LABELS,
            'activeTab' => $activeTab,
            'search' => $filters['search'],
            'draftStatus' => $draftStatus,
            'defectTypesMap' => $defectTypesMap,
        ]);
    }

    /**
     * Verify defect breakdown for a stage execution (QC Step 3).
     */
    public function verify(Request $request, SandCastingStageExecution $execution): JsonResponse|RedirectResponse
    {
        $user = auth()->user();

        try {
            // 1. Authorization check
            $this->authorizationService->authorizeVerifyQc($user);

            // 2. Validate cross-stage safety
            $executionStage = SandCastingStageAuthorizationService::normalizeStage($execution->stage);
            if (! $executionStage || ! in_array($executionStage, SandCastingStageExecutionService::STAGES, true)) {
                throw new InvalidArgumentException("Tahap eksekusi '{$execution->stage}' tidak valid dalam alur Sand Casting.");
            }

            $requestStage = $request->input('stage') ?? $request->query('stage');
            if ($requestStage !== null && $requestStage !== '') {
                $normalizedRequestStage = SandCastingStageAuthorizationService::normalizeStage($requestStage);
                if ($normalizedRequestStage === null || ! in_array($normalizedRequestStage, SandCastingStageExecutionService::STAGES, true)) {
                    throw new InvalidArgumentException("Tahap '{$requestStage}' tidak valid dalam alur Sand Casting.");
                }

                if ($normalizedRequestStage !== $executionStage) {
                    throw new InvalidArgumentException("Tahap yang dipilih ('{$requestStage}') tidak sesuai dengan tahap aktual eksekusi ini ('{$execution->stage}').");
                }
            }

            // 3. Validate request
            $validated = $request->validate([
                'stage' => 'nullable|string',
                'inspection_date' => 'nullable|date|before_or_equal:today',
                'defects' => 'nullable|array',
                'defects.*.defect_type_id' => 'required_with:defects|integer|exists:defect_types,id',
                'defects.*.qty' => 'required_with:defects|integer|min:1',
                'defects.*.notes' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:500',
            ], [
                'inspection_date.date' => 'Format tanggal pemeriksaan fisik / defect tidak valid.',
                'inspection_date.before_or_equal' => 'Tanggal pemeriksaan fisik / defect tidak boleh di masa depan.',
                'defects.*.defect_type_id.required_with' => 'Jenis cacat wajib dipilih untuk setiap baris.',
                'defects.*.defect_type_id.exists' => 'Jenis cacat yang dipilih tidak valid.',
                'defects.*.qty.required_with' => 'Kuantitas cacat wajib diisi.',
                'defects.*.qty.min' => 'Kuantitas cacat minimal 1 PCS.',
            ]);

            $rawDefects = $validated['defects'] ?? [];
            $this->assertCanonicalQcDefects($execution, $rawDefects);

            // 4. State machine execution: QC Inspector verifies defect classification breakdown
            $confirmedExecution = $this->executionService->verifyQcBreakdown(
                executionOrId: $execution,
                defects: $rawDefects,
                qcUserId: (int) $user->id,
                notes: $validated['notes'] ?? null,
                inspectionDate: $validated['inspection_date'] ?? null
            );

            $travelerNumber = $confirmedExecution->castingResultLine?->traveler_number ?? 'KTR';
            $successMessage = "Verifikasi defect KTR {$travelerNumber} berhasil dikonfirmasi. Status: CONFIRMED.";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMessage,
                    'data' => [
                        'execution_id' => $confirmedExecution->id,
                        'traveler_number' => $travelerNumber,
                        'stage' => $confirmedExecution->stage,
                        'checkpoint_code' => $confirmedExecution->checkpoint_code,
                        'input_qty' => (int) $confirmedExecution->input_qty,
                        'defect_qty' => (int) $confirmedExecution->defect_qty,
                        'good_qty' => (int) $confirmedExecution->good_qty,
                        'status' => $confirmedExecution->status,
                        'inspection_date' => $confirmedExecution->inspection_date?->format('Y-m-d'),
                        'inspection_date_formatted' => $confirmedExecution->inspection_date?->format('d/m/Y'),
                        'qc_verified_at' => $confirmedExecution->qc_verified_at,
                        'qc_verified_by' => $confirmedExecution->qc_verified_by,
                    ],
                ]);
            }

            $redirectParams = ['stage' => $confirmedExecution->stage];
            $modeParam = $request->input('mode') ?? $request->query('mode');
            if (in_array($modeParam, ['unrecorded', 'recorded'], true)) {
                $redirectParams['mode'] = $modeParam;
            }

            return redirect()
                ->route('sand-casting.qc-defects.index', $redirectParams)
                ->with('success', $successMessage);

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
        } catch (\Illuminate\Validation\ValidationException $e) {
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
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat memverifikasi defect.'], 500);
            }

            return back()->withInput()->with('error', 'Terjadi kesalahan sistem: '.$e->getMessage());
        }
    }

    /**
     * Save draft defect breakdown for a stage execution (QC Draft Step).
     */
    public function saveDraft(Request $request, SandCastingStageExecution $execution): JsonResponse|RedirectResponse
    {
        $user = auth()->user();

        try {
            // 1. Authorization check
            $this->authorizationService->authorizeVerifyQc($user);

            // 2. Validate cross-stage safety
            $executionStage = SandCastingStageAuthorizationService::normalizeStage($execution->stage);
            if (! $executionStage || ! in_array($executionStage, SandCastingStageExecutionService::STAGES, true)) {
                throw new InvalidArgumentException("Tahap eksekusi '{$execution->stage}' tidak valid dalam alur Sand Casting.");
            }

            $requestStage = $request->input('stage') ?? $request->query('stage');
            if ($requestStage !== null && $requestStage !== '') {
                $normalizedRequestStage = SandCastingStageAuthorizationService::normalizeStage($requestStage);
                if ($normalizedRequestStage === null || ! in_array($normalizedRequestStage, SandCastingStageExecutionService::STAGES, true)) {
                    throw new InvalidArgumentException("Tahap '{$requestStage}' tidak valid dalam alur Sand Casting.");
                }

                if ($normalizedRequestStage !== $executionStage) {
                    throw new InvalidArgumentException("Tahap yang dipilih ('{$requestStage}') tidak sesuai dengan tahap aktual eksekusi ini ('{$execution->stage}').");
                }
            }

            // 3. Validate request
            $validated = $request->validate([
                'stage' => 'nullable|string',
                'inspection_date' => 'nullable|date|before_or_equal:today',
                'defects' => 'required|array|min:1',
                'defects.*.defect_type_id' => 'required|integer|exists:defect_types,id',
                'defects.*.qty' => 'required|integer|min:1',
                'defects.*.notes' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:500',
            ], [
                'inspection_date.date' => 'Format tanggal pemeriksaan fisik / defect tidak valid.',
                'inspection_date.before_or_equal' => 'Tanggal pemeriksaan fisik / defect tidak boleh di masa depan.',
                'defects.required' => 'Rincian jenis cacat wajib diisi untuk menyimpan draft.',
                'defects.min' => 'Rincian jenis cacat minimal 1 baris.',
                'defects.*.defect_type_id.required' => 'Jenis cacat wajib dipilih untuk setiap baris.',
                'defects.*.defect_type_id.exists' => 'Jenis cacat yang dipilih tidak valid.',
                'defects.*.qty.required' => 'Kuantitas cacat wajib diisi.',
                'defects.*.qty.min' => 'Kuantitas cacat minimal 1 PCS.',
            ]);

            $this->assertCanonicalQcDefects($execution, $validated['defects']);

            $updatedExecution = $this->executionService->saveQcBreakdownDraft(
                executionOrId: $execution,
                defects: $validated['defects'],
                qcUserId: (int) $user->id,
                notes: $validated['notes'] ?? null,
                inspectionDate: $validated['inspection_date'] ?? null
            );

            $travelerNumber = $updatedExecution->castingResultLine?->traveler_number ?? 'KTR';
            $draftTotal = $updatedExecution->defects->sum('qty');
            $successMessage = "Draft rincian defect KTR {$travelerNumber} berhasil disimpan ({$draftTotal}/{$updatedExecution->defect_qty} PCS). Status: Belum Terkonfirmasi.";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMessage,
                    'data' => [
                        'execution_id' => $updatedExecution->id,
                        'traveler_number' => $travelerNumber,
                        'stage' => $updatedExecution->stage,
                        'checkpoint_code' => $updatedExecution->checkpoint_code,
                        'input_qty' => (int) $updatedExecution->input_qty,
                        'defect_qty' => (int) $updatedExecution->defect_qty,
                        'good_qty' => (int) $updatedExecution->good_qty,
                        'draft_qty' => (int) $draftTotal,
                        'status' => $updatedExecution->status,
                        'inspection_date' => $updatedExecution->inspection_date?->format('Y-m-d'),
                        'inspection_date_formatted' => $updatedExecution->inspection_date?->format('d/m/Y'),
                        'defects' => $updatedExecution->defects->map(fn ($d) => [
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
                ->route('sand-casting.qc-defects.index', ['stage' => $updatedExecution->stage])
                ->with('success', $successMessage);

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
        } catch (\Illuminate\Validation\ValidationException $e) {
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
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan draft defect.'], 500);
            }

            return back()->withInput()->with('error', 'Terjadi kesalahan sistem: '.$e->getMessage());
        }
    }

    /**
     * Render the mobile-friendly Android QC Defect Classification & Near Real-Time interface.
     */
    public function mobile(Request $request): View
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $defectTypesMap = [];
        foreach (SandCastingStageExecutionService::STAGES as $stageKey) {
            $defectTypesMap[$stageKey] = $this->queryService->getStageDefectTypes($stageKey)->map(fn ($dt) => [
                'id' => $dt->id,
                'name' => $dt->name,
                'department' => $dt->department,
            ])->values()->all();
        }

        return view('sand-casting.qc-defects.mobile', [
            'stages' => SandCastingStageExecutionService::STAGES,
            'stageLabels' => self::STAGE_LABELS,
            'defectTypesMap' => $defectTypesMap,
            'feedUrl' => route('sand-casting.qc-defects.mobile-feed'),
            'lookupKtrBaseUrl' => url('/sand-casting/qc-defects/lookup-ktr'),
            'saveDraftUrlTemplate' => route('sand-casting.qc-defects.mobile-save-draft', ['execution' => '__EXECUTION_ID__']),
            'verifyUrlTemplate' => route('sand-casting.qc-defects.mobile-verify', ['execution' => '__EXECUTION_ID__']),
        ]);
    }

    /**
     * Lightweight near real-time polling endpoint for Mobile QC queue & summary.
     */
    public function mobileFeed(Request $request): JsonResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeVerifyQc($user);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }

        $stage = $request->query('stage');
        $search = $request->query('search');
        $feed = $this->queryService->getQcMobileFeed(
            stage: is_string($stage) ? $stage : null,
            search: is_string($search) ? $search : null
        );

        return response()->json([
            'success' => true,
            'data' => $feed,
        ]);
    }

    /**
     * Lookup KTR by traveler_number for Mobile QC scanner.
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
            return response()->json(['success' => false, 'message' => 'Nomor KTR wajib diisi.'], 422);
        }

        $line = \App\Models\SandCastingCastingResultLine::with([
            'castingResult',
            'productionPlan',
            'castingOrderLine.castingOrder',
            'stageExecutions' => fn ($q) => $q->orderBy('executed_at', 'asc')->orderBy('id', 'asc')
                ->with(['operator', 'defectEnteredBy', 'qcVerifiedBy', 'defects.defectType', 'defectLogs.user']),
        ])->where('traveler_number', $cleaned)->first();

        if (! $line) {
            return response()->json(['success' => false, 'message' => "KTR '{$cleaned}' tidak ditemukan."], 404);
        }

        $executions = [];
        foreach ($line->stageExecutions as $exec) {
            if (! in_array($exec->status, [SandCastingStageExecution::STATUS_WAITING_QC, SandCastingStageExecution::STATUS_CONFIRMED], true)) {
                continue;
            }
            $executions[] = $this->queryService->formatQcVerificationCard($exec);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'traveler_number' => $line->traveler_number,
                'production_code' => $line->productionPlan?->code ?? $line->castingOrderLine?->code ?? '-',
                'item_name' => $line->productionPlan?->item_name ?? $line->castingOrderLine?->item_name ?? '-',
                'customer' => $line->productionPlan?->customer ?? $line->castingOrderLine?->customer ?? '-',
                'heat_number' => $line->castingResult?->heat_number ?? '-',
                'executions' => $executions,
            ],
        ]);
    }

    /**
     * Save partial QC classification draft on mobile with expected_defect_qty & idempotency.
     */
    public function mobileSaveDraft(Request $request, SandCastingStageExecution $execution): JsonResponse
    {
        return $this->handleMobileQcSubmit($request, $execution, 'draft');
    }

    /**
     * Confirm final QC classification on mobile with expected_defect_qty & idempotency.
     */
    public function mobileVerify(Request $request, SandCastingStageExecution $execution): JsonResponse
    {
        return $this->handleMobileQcSubmit($request, $execution, 'verify');
    }

    protected function handleMobileQcSubmit(Request $request, SandCastingStageExecution $execution, string $mode): JsonResponse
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
                'defects.required' => 'Rincian jenis cacat wajib diisi untuk menyimpan draft.',
                'defects.*.defect_type_id.required_with' => 'Jenis cacat wajib dipilih.',
                'defects.*.defect_type_id.exists' => 'Jenis cacat tidak valid.',
                'defects.*.qty.required_with' => 'Kuantitas cacat wajib diisi.',
                'defects.*.qty.min' => 'Kuantitas cacat minimal 1 PCS.',
            ]);

            $idempotencyKey = $request->header('X-Idempotency-Key') ?? ($validated['idempotency_key'] ?? null);
            $this->assertCanonicalQcDefects($execution, $validated['defects'] ?? []);

            $result = $this->executionService->submitMobileQcClassification(
                executionOrId: $execution,
                mode: $mode,
                defects: $validated['defects'] ?? [],
                expectedDefectQty: isset($validated['expected_defect_qty']) ? (int) $validated['expected_defect_qty'] : null,
                qcUserId: (int) $user->id,
                notes: $validated['notes'] ?? null,
                inspectionDate: $validated['inspection_date'] ?? null,
                idempotencyKey: $idempotencyKey
            );

            /** @var SandCastingStageExecution $updated */
            $updated = $result['execution'];
            $travelerNumber = $updated->castingResultLine?->traveler_number ?? 'KTR';
            $draftQty = (int) $updated->defects->sum('qty');

            $message = match ($result['action']) {
                'IDEMPOTENT_REPLAY' => "Request duplikat terdeteksi. Data QC KTR {$travelerNumber} tetap aman ({$draftQty}/{$updated->defect_qty} PCS).",
                'SAVED_DRAFT' => "Draft QC KTR {$travelerNumber} tersimpan ({$draftQty}/{$updated->defect_qty} PCS).",
                default => "Klasifikasi QC KTR {$travelerNumber} berhasil dikonfirmasi ({$updated->defect_qty} PCS). Status: CONFIRMED.",
            };

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'execution_id' => $updated->id,
                    'action' => $result['action'],
                    'traveler_number' => $travelerNumber,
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
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi data gagal.',
                'errors' => $e->errors(),
            ], 422);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 409) {
                $fresh = SandCastingStageExecution::find($execution->id);

                return response()->json([
                    'success' => false,
                    'conflict' => true,
                    'latest_defect_qty' => $fresh ? (int) $fresh->defect_qty : null,
                    'latest_status' => $fresh?->status,
                    'message' => $e->getMessage(),
                ], 409);
            }

            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan klasifikasi QC.'], 500);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan klasifikasi QC.'], 500);
        }
    }

    /**
     * Ensure newly submitted QC defect classifications only use the 16 canonical standard categories
     * for the execution's department, while preserving existing historical defect_type_ids already attached
     * to the execution.
     */
    protected function assertCanonicalQcDefects(SandCastingStageExecution $execution, array $defects): void
    {
        if (empty($defects)) {
            return;
        }

        $canonicalStage = SandCastingStageAuthorizationService::normalizeStage($execution->stage) ?? $execution->stage;
        $allowedDepartments = [$canonicalStage];
        if ($canonicalStage === 'qc') {
            $allowedDepartments[] = 'finish';
        }

        $existingTypeIds = $execution->defects()->pluck('defect_type_id')->map(fn ($id) => (int) $id)->all();
        $submittedIds = collect($defects)->pluck('defect_type_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        $typesById = DefectType::whereIn('id', $submittedIds)->get()->keyBy('id');

        foreach ($submittedIds as $typeId) {
            /** @var DefectType|null $dt */
            $dt = $typesById->get($typeId);
            if (! $dt) {
                throw new InvalidArgumentException("Jenis cacat dengan ID {$typeId} tidak ditemukan.");
            }

            if (in_array($typeId, $existingTypeIds, true)) {
                continue;
            }

            if (! $dt->is_active) {
                throw new InvalidArgumentException("Jenis cacat '{$dt->name}' sudah tidak aktif untuk pencatatan baru.");
            }

            if (DefectType::canonicalStandardIndex($dt->name) === null) {
                throw new InvalidArgumentException("Jenis cacat '{$dt->name}' bukan bagian dari 16 kategori standar QC.");
            }

            $dept = $dt->department;
            if ($dept !== null && $dept !== 'all' && ! in_array($dept, $allowedDepartments, true)) {
                throw new InvalidArgumentException("Jenis cacat '{$dt->name}' tidak terdaftar untuk tahap {$canonicalStage}.");
            }
        }
    }
}
