<?php

namespace App\Http\Controllers\SandCasting;

use App\Http\Controllers\Controller;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Services\SandCasting\SandCastingProductionFloorQueryService;
use App\Services\SandCasting\SandCastingQuantityResolverService;
use App\Services\SandCasting\SandCastingStageAuthorizationService;
use App\Services\SandCasting\SandCastingStageExecutionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class DefectRecordingController extends Controller
{
    public const STAGE_LABELS = [
        'netto' => 'NETTO',
        'bubut_od' => 'BUBUT OD',
        'bubut_cnc' => 'BUBUT CNC',
        'bor' => 'BOR',
        'qc' => 'QC',
        'gudang_jadi' => 'GUDANG JADI',
    ];

    protected SandCastingQuantityResolverService $quantityResolver;

    public function __construct(
        protected SandCastingProductionFloorQueryService $queryService,
        protected SandCastingStageExecutionService $executionService,
        protected SandCastingStageAuthorizationService $authorizationService,
        ?SandCastingQuantityResolverService $quantityResolver = null
    ) {
        $this->quantityResolver = $quantityResolver ?? new SandCastingQuantityResolverService;
    }

    /**
     * Render the PPIC Defect Recording dashboard (Tab 1: Belum Dicatat vs Tab 2: Sudah Dicatat).
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeRecordDefect($user);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $mode = $request->query('mode', 'unrecorded');
        if (! in_array($mode, ['unrecorded', 'recorded'], true)) {
            $mode = 'unrecorded';
        }

        $rawStage = $request->query('stage');
        $selectedStage = null;
        if ($rawStage !== null && $rawStage !== '' && $rawStage !== 'all') {
            $selectedStage = SandCastingStageAuthorizationService::normalizeStage($rawStage);
            if (! $selectedStage) {
                abort(404, "Tahap operasional '{$rawStage}' tidak valid.");
            }
        }

        $filters = [
            'search' => $request->query('search'),
        ];

        $summary = $this->queryService->getDefectRecordingSummary();
        $paginatedExecutions = $this->queryService->getDefectRecordingPaginated($mode, $selectedStage, $filters, 25);
        $paginatedExecutions->appends($request->query());

        // Backward compatibility queue data for legacy widgets / tests
        $queues = $this->queryService->getAllDefectRecordingQueues($filters);
        $activeTab = $request->query('tab', 'netto');
        $activeTab = SandCastingStageAuthorizationService::normalizeStage($activeTab) ?? 'netto';

        return view('sand-casting.defects.index', [
            'summary' => $summary,
            'executions' => $paginatedExecutions,
            'mode' => $mode,
            'selectedStage' => $selectedStage,
            'queues' => $queues,
            'stages' => SandCastingStageExecutionService::STAGES,
            'stageLabels' => self::STAGE_LABELS,
            'activeTab' => $activeTab,
            'search' => $filters['search'],
        ]);
    }

    /**
     * Record total defect quantity for a stage execution (PPIC Step 2: Initial Recording).
     */
    public function record(Request $request, SandCastingStageExecution $execution): JsonResponse|RedirectResponse
    {
        $user = auth()->user();

        try {
            // 1. Authorization check
            $this->authorizationService->authorizeRecordDefect($user);

            // 2. Validate request
            $validated = $request->validate([
                'defect_qty' => 'required|integer|min:0',
                'notes' => 'nullable|string|max:500',
                'inspection_date' => 'nullable|date|before_or_equal:today',
                'process_date' => 'nullable|date|before_or_equal:today',
                'stage' => [
                    'nullable',
                    'string',
                    function ($attribute, $value, $fail) use ($execution) {
                        $canonical = SandCastingStageAuthorizationService::normalizeStage($value);
                        if (! $canonical) {
                            $fail("Tahap operasional '{$value}' tidak valid.");

                            return;
                        }
                        if ($canonical !== $execution->stage) {
                            $fail("Tahap '{$value}' tidak sesuai dengan tahap eksekusi KTR ({$execution->stage}).");
                        }
                    },
                ],
            ], [
                'defect_qty.required' => 'Jumlah rusak (defect) wajib diisi.',
                'defect_qty.integer' => 'Jumlah rusak harus berupa angka bulat.',
                'defect_qty.min' => 'Jumlah rusak tidak boleh bernilai negatif.',
                'inspection_date.date' => 'Format tanggal pemeriksaan fisik tidak valid.',
                'inspection_date.before_or_equal' => 'Tanggal pemeriksaan fisik tidak boleh di masa depan.',
                'process_date.before_or_equal' => 'Tanggal pemeriksaan tidak boleh di masa depan.',
            ]);

            // Verify submitted stage matches execution stage
            if ($request->has('stage') && $request->input('stage') !== null && $request->input('stage') !== '') {
                $submittedStage = $request->input('stage');
                $canonicalStage = SandCastingStageAuthorizationService::normalizeStage($submittedStage);

                if (! $canonicalStage) {
                    throw new InvalidArgumentException("Tahap operasional '{$submittedStage}' tidak valid.");
                }

                if ($canonicalStage !== $execution->stage) {
                    throw new InvalidArgumentException("Tahap '{$submittedStage}' tidak sesuai dengan tahap eksekusi KTR ({$execution->stage}).");
                }
            }

            $execStage = SandCastingStageAuthorizationService::normalizeStage($execution->stage);
            if (! $execStage) {
                throw new InvalidArgumentException('Tahap operasional pada data eksekusi KTR ini tidak valid.');
            }

            $defectQty = (int) $validated['defect_qty'];
            $inspectionDate = $validated['inspection_date'] ?? $validated['process_date'] ?? null;

            // 3. State Machine transition: Step 2 Admin PPIC records total defect
            $updatedExecution = $this->executionService->recordDefectQty(
                executionOrId: $execution,
                defectQty: $defectQty,
                adminId: (int) $user->id,
                notes: $validated['notes'] ?? null,
                inspectionDate: $inspectionDate
            );

            $travelerNumber = $updatedExecution->castingResultLine?->traveler_number ?? 'KTR';
            $successMessage = "Defect sebanyak {$defectQty} pcs berhasil dicatat untuk KTR {$travelerNumber}. Status dialihkan ke Menunggu QC.";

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
                        'status' => $updatedExecution->status,
                        'inspection_date' => $updatedExecution->inspection_date?->format('Y-m-d'),
                        'defect_entered_at' => $updatedExecution->defect_entered_at,
                        'defect_entered_by' => $updatedExecution->defect_entered_by,
                    ],
                ]);
            }

            $redirectParams = [
                'mode' => 'unrecorded',
                'page' => 1,
            ];
            if ($updatedExecution->stage) {
                $redirectParams['stage'] = $updatedExecution->stage;
            }
            if ($request->filled('search')) {
                $redirectParams['search'] = $request->input('search');
            }

            return redirect()
                ->route('sand-casting.defects.index', $redirectParams)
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
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan defect.'], 500);
            }

            return back()->withInput()->with('error', 'Terjadi kesalahan sistem: '.$e->getMessage());
        }
    }

    /**
     * Add cumulative defect quantity for an execution (PPIC Step 2B: Tambah Defect Susulan).
     */
    public function add(Request $request, SandCastingStageExecution $execution): JsonResponse|RedirectResponse
    {
        $user = auth()->user();

        try {
            // 1. Authorization check
            $this->authorizationService->authorizeRecordDefect($user);

            // 2. Validate request
            $hasAdjustmentQty = $request->has('adjustment_qty');
            $qtyField = $hasAdjustmentQty ? 'adjustment_qty' : 'added_qty';

            $validated = $request->validate([
                'added_qty' => 'required_without:adjustment_qty|integer|not_in:0',
                'adjustment_qty' => 'sometimes|integer|not_in:0',
                'idempotency_key' => 'nullable|string|max:64',
                'notes' => [
                    'nullable',
                    'string',
                    'max:500',
                    function ($attribute, $value, $fail) use ($request, $qtyField) {
                        $qty = (int) $request->input($qtyField);
                        if ($qty < 0 && empty(trim((string) $value))) {
                            $fail('Alasan koreksi (notes/reason) wajib diisi untuk penyesuaian defect negatif.');
                        }
                    },
                ],
                'stage' => [
                    'nullable',
                    'string',
                    function ($attribute, $value, $fail) use ($execution) {
                        $canonical = SandCastingStageAuthorizationService::normalizeStage($value);
                        if (! $canonical) {
                            $fail("Tahap operasional '{$value}' tidak valid.");

                            return;
                        }
                        if ($canonical !== $execution->stage) {
                            $fail("Tahap '{$value}' tidak sesuai dengan tahap eksekusi KTR ({$execution->stage}).");
                        }
                    },
                ],
            ], [
                'added_qty.required_without' => 'Jumlah penambahan/koreksi defect wajib diisi.',
                'added_qty.integer' => 'Jumlah penambahan/koreksi defect harus berupa angka bulat.',
                'added_qty.not_in' => 'Jumlah penambahan/koreksi defect tidak boleh 0.',
                'adjustment_qty.integer' => 'Jumlah penyesuaian defect harus berupa angka bulat.',
                'adjustment_qty.not_in' => 'Jumlah penyesuaian defect tidak boleh 0.',
            ]);

            // Verify submitted stage matches execution stage
            if ($request->has('stage') && $request->input('stage') !== null && $request->input('stage') !== '') {
                $submittedStage = $request->input('stage');
                $canonicalStage = SandCastingStageAuthorizationService::normalizeStage($submittedStage);

                if (! $canonicalStage) {
                    throw new InvalidArgumentException("Tahap operasional '{$submittedStage}' tidak valid.");
                }

                if ($canonicalStage !== $execution->stage) {
                    throw new InvalidArgumentException("Tahap '{$submittedStage}' tidak sesuai dengan tahap eksekusi KTR ({$execution->stage}).");
                }
            }

            $execStage = SandCastingStageAuthorizationService::normalizeStage($execution->stage);
            if (! $execStage) {
                throw new InvalidArgumentException('Tahap operasional pada data eksekusi KTR ini tidak valid.');
            }

            $qty = (int) ($validated['adjustment_qty'] ?? $validated['added_qty']);
            $idempotencyKey = $request->header('X-Idempotency-Key') ?? $validated['idempotency_key'] ?? null;

            // 3. State Machine adjustment defect update
            $updatedExecution = $this->executionService->adjustDefectQty(
                executionOrId: $execution,
                adjustmentQty: $qty,
                adminId: (int) $user->id,
                notes: $validated['notes'] ?? null,
                idempotencyKey: $idempotencyKey
            );

            $travelerNumber = $updatedExecution->castingResultLine?->traveler_number ?? 'KTR';
            $actionLabel = $qty > 0 ? "Penambahan defect +{$qty}" : "Koreksi defect {$qty}";
            $successMessage = "{$actionLabel} pcs berhasil disimpan untuk KTR {$travelerNumber}. Total Defect: {$updatedExecution->defect_qty} pcs. Status: Menunggu QC.";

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
                        'status' => $updatedExecution->status,
                        'defect_entered_at' => $updatedExecution->defect_entered_at,
                        'defect_entered_by' => $updatedExecution->defect_entered_by,
                    ],
                ]);
            }

            return redirect()
                ->route('sand-casting.defects.index', ['mode' => 'recorded', 'stage' => $updatedExecution->stage])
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
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menambahkan defect.'], 500);
            }

            return back()->withInput()->with('error', 'Terjadi kesalahan sistem: '.$e->getMessage());
        }
    }

    /**
     * Alias endpoint for adjusting defect quantity (+/-).
     */
    public function adjust(Request $request, SandCastingStageExecution $execution): JsonResponse|RedirectResponse
    {
        return $this->add($request, $execution);
    }

    /**
     * Render the mobile-friendly Android Defect Recording interface.
     */
    public function mobile(): View
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeRecordDefect($user);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        return view('sand-casting.defects.mobile', [
            'stageLabels' => self::STAGE_LABELS,
            'lookupKtrBaseUrl' => url('/sand-casting/defects/lookup-ktr'),
            'submitUrlTemplate' => route('sand-casting.defects.mobile-submit', ['execution' => '__EXECUTION_ID__']),
        ]);
    }

    /**
     * Lookup KTR identity and all checkpoints with effective quantities and lock status for mobile defect recording.
     */
    public function lookupKtr(string $travelerNumber): JsonResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeRecordDefect($user);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }

        $cleaned = strtoupper(urldecode(trim($travelerNumber)));
        if ($cleaned === '') {
            return response()->json(['success' => false, 'message' => 'Nomor KTR wajib diisi.'], 422);
        }

        $line = SandCastingCastingResultLine::with([
            'castingResult',
            'productionPlan',
            'castingOrderLine.castingOrder',
            'stageExecutions' => fn ($q) => $q->orderBy('executed_at', 'asc')->orderBy('id', 'asc')
                ->with(['operator', 'defectEnteredBy', 'qcVerifiedBy']),
        ])->where('traveler_number', $cleaned)->first();

        if (! $line) {
            return response()->json([
                'success' => false,
                'message' => "KTR '{$cleaned}' tidak ditemukan.",
            ], 404);
        }

        $hasGudangReceive = $line->stageExecutions->contains(
            fn ($se) => $se->checkpoint_code === 'GUDANG_RECEIVE' && $se->physical_done_at !== null
        );
        $isCompleted = ($line->current_stage === 'completed') || $hasGudangReceive;

        $checkpoints = [];
        foreach (SandCastingStageExecutionService::STAGES as $stageKey) {
            $stageExecs = $line->stageExecutions->where('stage', $stageKey)->values();
            $effInput = $this->quantityResolver->resolveEffectiveInputQty($line, $stageKey);
            $effGood = $this->quantityResolver->resolveEffectiveGoodQty($line, $stageKey);
            $isQualityLocked = $isCompleted && $stageKey !== 'gudang_jadi';

            if ($stageExecs->isEmpty()) {
                $checkpoints[] = [
                    'execution_id' => null,
                    'stage' => $stageKey,
                    'stage_label' => self::STAGE_LABELS[$stageKey] ?? strtoupper(str_replace('_', ' ', $stageKey)),
                    'checkpoint_code' => null,
                    'status' => 'NOT_REACHED',
                    'effective_input_qty' => $effInput,
                    'defect_qty' => 0,
                    'effective_good_qty' => $effGood,
                    'max_defect_qty' => $effInput,
                    'is_quality_locked' => $isQualityLocked,
                    'can_submit' => false,
                    'mode' => 'NOT_REACHED',
                    'defect_entered_at' => null,
                    'defect_entered_by_name' => null,
                    'notes' => null,
                ];

                continue;
            }

            foreach ($stageExecs as $exec) {
                $execStatus = (string) $exec->status;
                $canSubmit = ! $isQualityLocked && in_array($execStatus, [
                    SandCastingStageExecution::STATUS_WAITING_DEFECT,
                    SandCastingStageExecution::STATUS_WAITING_QC,
                    SandCastingStageExecution::STATUS_CONFIRMED,
                ], true);

                $mode = 'LOCKED';
                if (! $isQualityLocked) {
                    $mode = $execStatus === SandCastingStageExecution::STATUS_WAITING_DEFECT
                        ? 'INITIAL_RECORD'
                        : 'ADJUST';
                }

                $checkpoints[] = [
                    'execution_id' => $exec->id,
                    'stage' => $stageKey,
                    'stage_label' => self::STAGE_LABELS[$stageKey] ?? strtoupper(str_replace('_', ' ', $stageKey)),
                    'checkpoint_code' => $exec->checkpoint_code,
                    'status' => $execStatus,
                    'effective_input_qty' => $effInput,
                    'defect_qty' => (int) $exec->defect_qty,
                    'effective_good_qty' => $effGood,
                    'max_defect_qty' => $effInput,
                    'is_quality_locked' => $isQualityLocked,
                    'can_submit' => $canSubmit,
                    'mode' => $mode,
                    'defect_entered_at' => $exec->defect_entered_at?->format('Y-m-d H:i:s'),
                    'defect_entered_by_name' => $exec->defectEnteredBy?->name,
                    'notes' => $exec->notes,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $line->id,
                'traveler_number' => $line->traveler_number,
                'production_code' => $line->productionPlan?->code ?? $line->castingOrderLine?->code ?? '-',
                'item_code' => $line->productionPlan?->item_code ?? '-',
                'item_name' => $line->productionPlan?->item_name ?? $line->castingOrderLine?->item_name ?? '-',
                'customer' => $line->productionPlan?->customer ?? $line->castingOrderLine?->customer ?? '-',
                'heat_number' => $line->castingResult?->heat_number ?? '-',
                'cast_date' => $line->castingResult?->cast_date?->format('Y-m-d'),
                'qty_cor' => (int) $line->qty_good,
                'qty_reject_cor' => (int) $line->qty_reject,
                'current_stage' => $line->current_stage,
                'current_stage_label' => self::STAGE_LABELS[$line->current_stage] ?? strtoupper(str_replace('_', ' ', (string) $line->current_stage)),
                'is_completed' => $isCompleted,
                'checkpoints' => $checkpoints,
            ],
        ]);
    }

    /**
     * Mobile Defect Recording submit endpoint (delta adjustment_qty + optimistic concurrency + idempotency).
     */
    public function submitMobile(Request $request, SandCastingStageExecution $execution): JsonResponse
    {
        $user = auth()->user();

        try {
            $this->authorizationService->authorizeRecordDefect($user);

            $validated = $request->validate([
                'traveler_number' => 'required|string|max:64',
                'stage' => 'required|string|max:32',
                'adjustment_qty' => 'required|integer',
                'expected_current_defect_qty' => 'nullable|integer|min:0',
                'notes' => 'nullable|string|max:500',
                'inspection_date' => 'nullable|date|before_or_equal:today',
                'idempotency_key' => 'nullable|string|max:64',
            ], [
                'traveler_number.required' => 'Nomor KTR wajib diisi.',
                'stage.required' => 'Tahap proses wajib diisi.',
                'adjustment_qty.required' => 'Jumlah perubahan defect wajib diisi.',
                'adjustment_qty.integer' => 'Jumlah perubahan defect harus berupa angka bulat.',
                'inspection_date.before_or_equal' => 'Tanggal pemeriksaan fisik tidak boleh di masa depan.',
            ]);

            $idempotencyKey = $request->header('X-Idempotency-Key') ?? ($validated['idempotency_key'] ?? null);

            $result = $this->executionService->submitMobileDefectDelta(
                executionOrId: $execution,
                adjustmentQty: (int) $validated['adjustment_qty'],
                expectedCurrentDefectQty: isset($validated['expected_current_defect_qty']) ? (int) $validated['expected_current_defect_qty'] : null,
                adminId: (int) $user->id,
                notes: $validated['notes'] ?? null,
                inspectionDate: $validated['inspection_date'] ?? null,
                idempotencyKey: $idempotencyKey,
                expectedTravelerNumber: $validated['traveler_number'],
                expectedStage: $validated['stage']
            );

            /** @var SandCastingStageExecution $updated */
            $updated = $result['execution'];

            $message = match ($result['action']) {
                'NO_CHANGE' => "Tidak ada perubahan defect untuk KTR {$updated->castingResultLine?->traveler_number} (tetap {$result['new_defect_qty']} PCS).",
                'INITIAL_RECORD' => "Defect awal {$result['new_defect_qty']} PCS berhasil dicatat untuk KTR {$updated->castingResultLine?->traveler_number}.",
                'IDEMPOTENT_REPLAY' => "Request duplikat terdeteksi. Data defect KTR {$updated->castingResultLine?->traveler_number} tetap {$result['new_defect_qty']} PCS.",
                default => "Perubahan defect ({$result['delta_qty']} PCS) berhasil disimpan. Total defect: {$result['new_defect_qty']} PCS.",
            };

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'execution_id' => $updated->id,
                    'traveler_number' => $updated->castingResultLine?->traveler_number,
                    'stage' => $updated->stage,
                    'checkpoint_code' => $updated->checkpoint_code,
                    'action' => $result['action'],
                    'no_change' => $result['no_change'],
                    'previous_defect_qty' => $result['previous_defect_qty'],
                    'delta_qty' => $result['delta_qty'],
                    'new_defect_qty' => $result['new_defect_qty'],
                    'effective_input_qty' => $result['effective_input_qty'],
                    'effective_good_qty' => $result['effective_good_qty'],
                    'status' => $updated->status,
                    'defect_entered_at' => $updated->defect_entered_at?->format('Y-m-d H:i:s'),
                    'defect_entered_by_name' => $updated->defectEnteredBy?->name ?? $user->name,
                    'downstream_warnings' => $result['downstream_warnings'],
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
                return response()->json([
                    'success' => false,
                    'conflict' => true,
                    'message' => $e->getMessage(),
                ], 409);
            }

            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan defect.'], 500);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem saat menyimpan defect.'], 500);
        }
    }
}
