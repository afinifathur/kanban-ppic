<?php

namespace App\Http\Controllers\SandCasting;

use App\Exceptions\DuplicateCastingResultException;
use App\Http\Controllers\Controller;
use App\Models\SandCastingCastingOrderLine;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Services\SandCasting\SandCastingCastingResultService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Picqer\Barcode\BarcodeGeneratorPNG;

class CastingResultController extends Controller
{
    protected SandCastingCastingResultService $resultService;

    public function __construct(
        SandCastingCastingResultService $resultService,
        protected \App\Services\SandCasting\SandCastingQuantityResolverService $quantityResolver,
        protected \App\Services\SandCasting\SandCastingProductionStatusService $statusService
    ) {
        $this->resultService = $resultService;
    }

    /**
     * Display a listing of casting results (Heat).
     */
    public function index(Request $request)
    {
        $scope = auth()->user()->product_scope;
        $isPpic = auth()->user()->hasRole('ppic');

        $query = SandCastingCastingResult::with([
            'recorder',
            'lines.castingOrderLine.castingOrder',
            'lines.productionPlan',
        ]);

        if ($isPpic && $scope) {
            $query->whereHas('lines.productionPlan', function ($q) use ($scope) {
                $q->where('product_scope', $scope);
            });
        }

        if ($request->filled('heat_number')) {
            $term = trim($request->heat_number);
            $query->where(function ($q) use ($term) {
                $q->where('heat_number', 'like', '%'.$term.'%')
                    ->orWhereHas('lines.productionPlan', function ($sq) use ($term) {
                        $sq->where('code', 'like', '%'.$term.'%');
                    })
                    ->orWhereHas('lines.castingOrderLine', function ($sq) use ($term) {
                        $sq->where('code', 'like', '%'.$term.'%');
                    });
            });
        }

        if ($request->filled('date')) {
            $query->whereDate('cast_date', $request->date);
        }

        if ($request->filled('furnace')) {
            $query->where('furnace', 'like', '%'.$request->furnace.'%');
        }

        if ($request->filled('shift')) {
            $query->where('shift', $request->shift);
        }

        $results = $query->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('sand-casting.casting-results.index', compact('results'));
    }

    /**
     * Show form for recording actual casting results (Heat).
     * Supports pool-oriented input, optionally pre-filtered by Perintah Cor.
     */
    public function create(Request $request)
    {
        $scope = auth()->user()->product_scope;
        $isPpic = auth()->user()->hasRole('ppic');
        $preselectedOrderId = $request->query('casting_order_id');

        if ($preselectedOrderId) {
            $preselectedOrder = \App\Models\SandCastingCastingOrder::find($preselectedOrderId);
            if (! $preselectedOrder || ! in_array($preselectedOrder->status, ['ISSUED', 'PARTIALLY_COMPLETED'], true)) {
                $statusDesc = $preselectedOrder ? $preselectedOrder->status : 'tidak ditemukan';

                return redirect()->route('sand-casting.casting-results.create')
                    ->with('error', "Perintah Cor #{$preselectedOrderId} ({$statusDesc}) tidak dapat menerima pencatatan Hasil Cor baru.");
            }
        }

        $linesQuery = SandCastingCastingOrderLine::with(['castingOrder', 'productionPlan', 'resultLines'])
            ->whereHas('castingOrder', function ($q) {
                $q->whereIn('status', ['ISSUED', 'PARTIALLY_COMPLETED']);
            })
            ->whereHas('productionPlan', function ($q) {
                $q->where('production_domain', \App\Models\ProductionPlan::DOMAIN_SAND_CASTING);
            });

        if ($isPpic && $scope) {
            $linesQuery->whereHas('productionPlan', function ($q) use ($scope) {
                $q->where('product_scope', $scope);
            });
        }

        if ($preselectedOrderId) {
            $linesQuery->where('sand_casting_casting_order_id', $preselectedOrderId);
        }

        $availableLines = $linesQuery->get()->filter(function ($line) use ($preselectedOrderId) {
            $orderStatus = $line->castingOrder ? $line->castingOrder->status : null;
            if (! in_array($orderStatus, ['ISSUED', 'PARTIALLY_COMPLETED'], true)) {
                return false;
            }

            if ($preselectedOrderId && (int) $line->sand_casting_casting_order_id !== (int) $preselectedOrderId) {
                return false;
            }

            // Only include lines with positive remaining quota to cast
            return $line->qty_remaining_to_cast > 0;
        })->values();

        return view('sand-casting.casting-results.create', compact('availableLines', 'preselectedOrderId'));
    }

    /**
     * Store a newly recorded standalone casting result (Heat) in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'heat_number' => 'required|string|max:50',
            'cast_date' => 'required|date',
            'furnace' => 'nullable|string|max:50',
            'shift' => 'nullable|string|max:20',
            'operator_name' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.sand_casting_casting_order_line_id' => 'required|integer|exists:sand_casting_casting_order_lines,id',
            'items.*.qty_good' => 'required|integer|min:0',
            'items.*.qty_reject' => 'nullable|integer|min:0',
            'items.*.unit_weight_kg' => 'nullable|numeric|min:0',
            'items.*.total_weight_kg' => 'nullable|numeric|min:0',
            'items.*.notes' => 'nullable|string|max:255',
        ]);

        $headerData = [
            'heat_number' => $validated['heat_number'],
            'cast_date' => $validated['cast_date'],
            'furnace' => $validated['furnace'] ?? null,
            'shift' => $validated['shift'] ?? null,
            'operator_name' => $validated['operator_name'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        try {
            $result = $this->resultService->recordResult(
                $headerData,
                $validated['items'],
                auth()->id()
            );

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Hasil Cor Heat {$result->heat_number} berhasil disimpan.",
                    'result' => $result,
                ]);
            }

            return redirect()->route('sand-casting.casting-results.show', $result)
                ->with('success', "Hasil Cor untuk Heat {$result->heat_number} berhasil dicatat (Total: {$result->total_qty_good} pcs).");
        } catch (DuplicateCastingResultException $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error_type' => 'DUPLICATE_CASTING_RESULT',
                    'message' => $e->getMessage(),
                    'duplicate_info' => $e->getDuplicateInfo(),
                ], 422);
            }

            return back()
                ->withInput()
                ->with('duplicate_error', $e->getMessage())
                ->with('duplicate_info', $e->getDuplicateInfo());
        } catch (InvalidArgumentException $e) {
            if (str_contains($e->getMessage(), 'bukan bagian dari domain Sand Casting') || str_contains($e->getMessage(), 'Unauthorized')) {
                abort(403, $e->getMessage());
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Display the specified casting result detail.
     */
    public function show(SandCastingCastingResult $castingResult)
    {
        $castingResult->load([
            'lines.castingOrderLine.castingOrder.creator',
            'lines.productionPlan',
            'lines.stageExecutions',
            'lines.corrections.corrector',
            'corrections.corrector',
            'recorder',
        ]);

        $this->authorizeCastingResult($castingResult);

        $positionSummary = $this->statusService->resolveHeatPositionSummary($castingResult);
        $defectSummary = $this->statusService->resolveHeatDefectSummary($castingResult);

        return view('sand-casting.casting-results.show', compact('castingResult', 'positionSummary', 'defectSummary'));
    }

    /**
     * Show form for correcting casting results (Heat).
     */
    public function edit(SandCastingCastingResult $castingResult)
    {
        $this->authorizeCorrection();
        $this->authorizeCastingResult($castingResult);

        $castingResult->load([
            'lines.castingOrderLine.castingOrder',
            'lines.productionPlan',
            'lines.stageExecutions',
            'lines.corrections.corrector',
            'corrections.corrector',
            'recorder',
        ]);

        $scope = auth()->user()->product_scope;
        $isPpic = auth()->user()->hasRole('ppic');

        $linesQuery = SandCastingCastingOrderLine::with(['castingOrder', 'productionPlan', 'resultLines'])
            ->whereHas('castingOrder', function ($q) {
                $q->whereIn('status', ['ISSUED', 'PARTIALLY_COMPLETED', 'COMPLETED']);
            })
            ->whereHas('productionPlan', function ($q) {
                $q->where('production_domain', \App\Models\ProductionPlan::DOMAIN_SAND_CASTING);
            });

        if ($isPpic && $scope) {
            $linesQuery->whereHas('productionPlan', function ($q) use ($scope) {
                $q->where('product_scope', $scope);
            });
        }

        $existingOrderLineIds = $castingResult->lines->pluck('sand_casting_casting_order_line_id')->all();

        $availableLines = $linesQuery->get()->filter(function ($line) {
            $orderStatus = $line->castingOrder ? $line->castingOrder->status : null;

            return in_array($orderStatus, ['ISSUED', 'PARTIALLY_COMPLETED', 'COMPLETED'], true);
        })->values();

        return view('sand-casting.casting-results.edit', compact('castingResult', 'availableLines'));
    }

    /**
     * Update/correct an existing casting result (Heat).
     */
    public function update(Request $request, SandCastingCastingResult $castingResult)
    {
        $this->authorizeCorrection();
        $this->authorizeCastingResult($castingResult);

        $validated = $request->validate([
            'heat_number' => 'required|string|max:50',
            'cast_date' => 'required|date',
            'furnace' => 'nullable|string|max:50',
            'shift' => 'nullable|string|max:20',
            'operator_name' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
            'reason' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|exists:sand_casting_casting_result_lines,id',
            'items.*.sand_casting_casting_order_line_id' => 'required|integer|exists:sand_casting_casting_order_lines,id',
            'items.*.qty_good' => 'required|integer|min:0',
            'items.*.qty_reject' => 'nullable|integer|min:0',
            'items.*.unit_weight_kg' => 'nullable|numeric|min:0',
            'items.*.notes' => 'nullable|string|max:255',
        ]);

        $headerData = [
            'heat_number' => $validated['heat_number'],
            'cast_date' => $validated['cast_date'],
            'furnace' => $validated['furnace'] ?? null,
            'shift' => $validated['shift'] ?? null,
            'operator_name' => $validated['operator_name'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'reason' => $validated['reason'] ?? null,
        ];

        try {
            $result = $this->resultService->correctResult(
                $castingResult,
                $headerData,
                $validated['items'],
                auth()->id()
            );

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Koreksi Hasil Cor Heat {$result->heat_number} berhasil disimpan.",
                    'result' => $result,
                ]);
            }

            return redirect()->route('sand-casting.casting-results.show', $result)
                ->with('success', "Koreksi Hasil Cor untuk Heat {$result->heat_number} berhasil disimpan.");
        } catch (DuplicateCastingResultException $e) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error_type' => 'DUPLICATE_CASTING_RESULT',
                    'message' => $e->getMessage(),
                    'duplicate_info' => $e->getDuplicateInfo(),
                ], 422);
            }

            return back()
                ->withInput()
                ->with('duplicate_error', $e->getMessage())
                ->with('duplicate_info', $e->getDuplicateInfo());
        } catch (InvalidArgumentException $e) {
            if (str_contains($e->getMessage(), 'bukan bagian dari domain Sand Casting') || str_contains($e->getMessage(), 'Unauthorized')) {
                abort(403, $e->getMessage());
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Display the printable Kitir Produksi (A4 Landscape) for an individual casting result line.
     */
    public function kitir(SandCastingCastingResult $castingResult, SandCastingCastingResultLine $line)
    {
        if ($line->sand_casting_casting_result_id !== $castingResult->id) {
            abort(404, 'Baris Hasil Cor tidak ditemukan pada Heat ini.');
        }

        $this->authorizeCastingResult($castingResult);

        $plan = $line->productionPlan;
        if ($plan && ! $plan->isSandCasting()) {
            abort(403, 'Item bukan bagian dari domain Sand Casting.');
        }

        $line->increment('print_count', 1, [
            'printed_at' => now(),
            'needs_reprint' => false,
            'last_printed_by' => auth()->id(),
        ]);

        $line->load([
            'castingResult.recorder',
            'castingOrderLine.castingOrder.creator',
            'productionPlan',
            'stageExecutions.defects.defectType',
        ]);

        $generator = new BarcodeGeneratorPNG;
        $barcodeBase64 = base64_encode($generator->getBarcode($line->traveler_number, $generator::TYPE_CODE_128, 2, 45));

        $qrRenderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200, 1),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd
        );
        $qrWriter = new \BaconQrCode\Writer($qrRenderer);
        $rawQrSvg = $qrWriter->writeString(
            $line->traveler_number,
            \BaconQrCode\Encoder\Encoder::DEFAULT_BYTE_MODE_ENCODING,
            \BaconQrCode\Common\ErrorCorrectionLevel::H()
        );
        $qrCodeSvg = preg_replace('/^<\?xml[^>]*\?>\s*/i', '', $rawQrSvg);

        $kitirRows = $this->buildKitirProcessRows($line);
        $defectMatrix = $this->buildKitirDefectMatrix($line);

        return view('sand-casting.casting-results.kitir', compact('castingResult', 'line', 'barcodeBase64', 'qrCodeSvg', 'kitirRows', 'defectMatrix'));
    }

    /**
     * Build stage x canonical defect category matrix from CONFIRMED QC defect breakdowns.
     *
     * @return array<string, array<int, int>>
     */
    protected function buildKitirDefectMatrix(SandCastingCastingResultLine $line): array
    {
        $matrix = [];
        $lainnyaIdx = count(\App\Models\DefectType::SAND_CASTING_STANDARD_CATEGORIES) - 1;

        $confirmedExecutions = $line->stageExecutions->where(
            'status',
            \App\Models\SandCastingStageExecution::STATUS_CONFIRMED
        );

        foreach ($confirmedExecutions as $exec) {
            foreach ($exec->defects as $defect) {
                $qty = (int) $defect->qty;
                if ($qty <= 0) {
                    continue;
                }

                $colIdx = \App\Models\DefectType::canonicalStandardIndex($defect->defectType?->name);
                if ($colIdx === null) {
                    $colIdx = $lainnyaIdx;
                }

                $stage = (string) $exec->stage;
                $matrix[$stage][$colIdx] = ($matrix[$stage][$colIdx] ?? 0) + $qty;
            }
        }

        return $matrix;
    }

    /**
     * Build the 7-row dynamic process state for Kitir Produksi.
     * Uses SandCastingQuantityResolverService as the single source of truth for effective quantities.
     * Process stages display effective input quantity (before current stage defect).
     * Gudang Jadi displays final approved good quantity received.
     *
     * @return array<int, array{no: int, stage: string, dept: string|null, label: string, hasil: int|null, rusak: int|null, tanggal: string|null, kpi: null, operator: string|null}>
     */
    protected function buildKitirProcessRows(SandCastingCastingResultLine $line): array
    {
        $stageConfigs = [
            [
                'no' => 1,
                'stage' => 'netto',
                'dept' => null,
                'label' => 'NETTO',
                'spv_label' => 'SPV NETTO',
                'is_digital' => true,
            ],
            [
                'no' => 2,
                'stage' => 'marking',
                'dept' => 'OD',
                'label' => 'MARKING',
                'spv_label' => null,
                'is_digital' => false,
            ],
            [
                'no' => 2,
                'stage' => 'bubut_od',
                'dept' => 'OD',
                'label' => 'OD FINISH',
                'spv_label' => 'SPV OD',
                'is_digital' => true,
            ],
            [
                'no' => 3,
                'stage' => 'bubut_cnc',
                'dept' => null,
                'label' => 'BUBUT CNC',
                'spv_label' => 'SPV CNC',
                'is_digital' => true,
            ],
            [
                'no' => 4,
                'stage' => 'bor',
                'dept' => null,
                'label' => 'BOR',
                'spv_label' => 'SPV BOR',
                'is_digital' => true,
            ],
            [
                'no' => 5,
                'stage' => 'qc',
                'dept' => null,
                'label' => 'QC',
                'spv_label' => 'SPV QC',
                'is_digital' => true,
            ],
            [
                'no' => 6,
                'stage' => 'gudang_jadi',
                'dept' => null,
                'label' => 'GUDANG JADI',
                'spv_label' => 'SPV GUDANG',
                'is_digital' => true,
            ],
        ];

        $executions = $line->stageExecutions;
        $rows = [];

        foreach ($stageConfigs as $cfg) {
            if (! $cfg['is_digital']) {
                // Physical checklist only (e.g. MARKING)
                $rows[] = [
                    'no' => $cfg['no'],
                    'stage' => $cfg['stage'],
                    'dept' => $cfg['dept'] ?? null,
                    'label' => $cfg['label'],
                    'hasil' => null,
                    'rusak' => null,
                    'tanggal' => null,
                    'kpi' => null,
                    'operator' => null,
                ];

                continue;
            }

            $stageExecs = $executions->where('stage', $cfg['stage'])->whereNotNull('physical_done_at');

            if ($stageExecs->isEmpty()) {
                // Not yet physically executed
                $rows[] = [
                    'no' => $cfg['no'],
                    'stage' => $cfg['stage'],
                    'dept' => $cfg['dept'] ?? null,
                    'label' => $cfg['label'],
                    'hasil' => null,
                    'rusak' => null,
                    'tanggal' => null,
                    'kpi' => null,
                    'operator' => null,
                ];

                continue;
            }

            // Digital process stages show actual input processed/inspected; Gudang Jadi shows net good accepted
            $effectiveHasil = $cfg['stage'] === 'gudang_jadi'
                ? $this->quantityResolver->resolveEffectiveGoodQty($line, $cfg['stage'])
                : $this->quantityResolver->resolveEffectiveInputQty($line, $cfg['stage']);

            $stageDefect = (int) $stageExecs->sum('defect_qty');
            $latestDoneAt = $stageExecs->sortByDesc('physical_done_at')->first()?->physical_done_at;

            $rows[] = [
                'no' => $cfg['no'],
                'stage' => $cfg['stage'],
                'dept' => $cfg['dept'] ?? null,
                'label' => $cfg['label'],
                'hasil' => $effectiveHasil,
                'rusak' => $stageDefect,
                'tanggal' => $latestDoneAt ? $latestDoneAt->format('d/m/Y') : null,
                'kpi' => null,
                'operator' => $cfg['spv_label'],
            ];
        }

        return $rows;
    }

    /**
     * Authorize PPIC/Admin role for correction.
     */
    protected function authorizeCorrection(): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403, 'Unauthorized.');
        }

        if ($user->hasRole('spv')) {
            abort(403, 'Unauthorized: SPV atau operator lantai produksi tidak memiliki izin untuk mengoreksi Hasil Cor.');
        }

        if (! $user->hasRole('ppic') && ! $user->hasRole('admin') && ! $user->hasRole('super_admin')) {
            abort(403, 'Unauthorized: Hanya PPIC atau Admin yang berhak melakukan koreksi Hasil Cor.');
        }
    }

    /**
     * Authorize user access to casting result based on product scope of its lines.
     */
    protected function authorizeCastingResult(SandCastingCastingResult $castingResult): void
    {
        $scope = auth()->user()->product_scope;
        if (auth()->user()->hasRole('ppic') && $scope) {
            $hasUnauthorizedLines = $castingResult->lines()->whereHas('productionPlan', function ($q) use ($scope) {
                $q->where('product_scope', '!=', $scope);
            })->exists();

            if ($hasUnauthorizedLines) {
                abort(403, 'Unauthorized.');
            }
        }
    }
}
