<?php

namespace App\Http\Controllers\Fitting;

use App\Http\Controllers\Controller;
use App\Models\FittingItem;
use App\Models\FittingLegacyStock;
use App\Models\ProductionPlan;
use App\Services\Fitting\FittingLegacyStockService;
use App\Services\Fitting\FittingQuantityResolverService;
use App\Services\Fitting\FittingStageAuthorizationService;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Picqer\Barcode\BarcodeGeneratorPNG;

class FittingLegacyStockController extends Controller
{
    public function __construct(
        private readonly FittingStageAuthorizationService $authService,
        private readonly FittingLegacyStockService $legacyStockService,
        private readonly FittingQuantityResolverService $quantityResolver
    ) {}

    public function index(Request $request): View
    {
        $this->authService->authorizeLegacyStock(auth()->user());

        $statusFilter = strtoupper(trim((string) $request->query('bucket', 'ALL')));
        $search = trim((string) $request->query('search', ''));

        $allStocks = FittingLegacyStock::with([
            'productionPlan',
            'fittingItem.stageExecutions',
            'creator',
            'canceller',
        ])->orderByDesc('id')->get();

        $summary = [
            'in_process_count' => 0,
            'in_process_qty' => 0,
            'completed_count' => 0,
            'completed_qty' => 0,
            'cancelled_count' => 0,
            'cancelled_qty' => 0,
        ];

        foreach ($allStocks as $stock) {
            $bucket = $stock->resolveOperationalBucket();
            if ($bucket === 'IN_PROCESS') {
                $summary['in_process_count']++;
                $summary['in_process_qty'] += (int) $stock->qty;
            } elseif ($bucket === 'COMPLETED') {
                $summary['completed_count']++;
                $summary['completed_qty'] += (int) $stock->qty;
            } else {
                $summary['cancelled_count']++;
                $summary['cancelled_qty'] += (int) $stock->qty;
            }
        }

        $filtered = $allStocks->filter(function (FittingLegacyStock $stock) use ($statusFilter, $search) {
            $bucket = $stock->resolveOperationalBucket();
            if (in_array($statusFilter, ['IN_PROCESS', 'COMPLETED', 'CANCELLED'], true) && $bucket !== $statusFilter) {
                return false;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower(implode(' ', [
                    $stock->stock_number,
                    $stock->basket_code,
                    $stock->production_code,
                    $stock->item_name,
                    $stock->heat_number,
                    $stock->fittingItem?->traveler_number ?? '',
                ]));

                return str_contains($haystack, $needle);
            }

            return true;
        })->values();

        return view('fitting.legacy-stock.index', [
            'stocks' => $filtered,
            'summary' => $summary,
            'statusFilter' => $statusFilter,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        $this->authService->authorizeLegacyStock(auth()->user());

        return view('fitting.legacy-stock.create', [
            'lineLabels' => FittingItem::LINE_LABELS,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function searchPlans(Request $request): JsonResponse
    {
        $this->authService->authorizeLegacyStock(auth()->user());

        $q = trim((string) $request->query('q', ''));
        $query = ProductionPlan::query()
            ->where('production_domain', ProductionPlan::DOMAIN_LOST_WAX)
            ->where('origin_type', ProductionPlan::ORIGIN_LEGACY_STOCK)
            ->where('is_closed', false)
            ->orderByDesc('id')
            ->limit(30);

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('code', 'like', "%{$q}%")
                    ->orWhere('item_name', 'like', "%{$q}%")
                    ->orWhere('item_code', 'like', "%{$q}%");
            });
        }

        return response()->json([
            'success' => true,
            'data' => $query->get(['id', 'code', 'item_code', 'item_name', 'aisi', 'size', 'weight', 'customer']),
        ]);
    }

    public function searchHeat(Request $request): JsonResponse
    {
        $this->authService->authorizeLegacyStock(auth()->user());

        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['success' => true, 'data' => []]);
        }

        $lwHeats = DB::table('lost_wax_casting_results')
            ->where('heat_number', 'like', "%{$q}%")
            ->distinct()
            ->limit(15)
            ->pluck('heat_number');

        $fitHeats = DB::table('fitting_items')
            ->where('heat_number', 'like', "%{$q}%")
            ->distinct()
            ->limit(15)
            ->pluck('heat_number');

        $combined = $lwHeats->merge($fitHeats)
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->take(20);

        return response()->json([
            'success' => true,
            'data' => $combined->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $this->authService->authorizeLegacyStock($user);

        $validated = $request->validate([
            'idempotency_key' => 'nullable|string|max:64',
            'items' => 'required|array|min:1',
            'items.*.production_plan_id' => 'required|integer|exists:production_plans,id',
            'items.*.basket_code' => 'nullable|string|max:64',
            'items.*.item_code' => 'nullable|string|max:100',
            'items.*.item_name' => 'required|string|max:255',
            'items.*.aisi' => 'nullable|string|max:64',
            'items.*.size' => 'nullable|string|max:64',
            'items.*.heat_number' => 'required|string|max:64',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.line_number' => 'required|integer|in:1,2,3,4',
            'items.*.unit_weight' => 'nullable|numeric|min:0',
            'items.*.opname_date' => 'required|date',
            'items.*.actual_cast_date' => 'nullable|date',
            'items.*.notes' => 'nullable|string|max:500',
        ]);

        try {
            $created = $this->legacyStockService->registerBaskets(
                $validated['items'],
                $user,
                $validated['idempotency_key'] ?? null
            );

            return redirect()
                ->route('fitting.legacy-stock.index')
                ->with('success', count($created).' basket stok lama berhasil didaftarkan dan kitir PFKTR-LEG telah diterbitkan.');
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(FittingLegacyStock $legacyStock): View
    {
        $this->authService->authorizeLegacyStock(auth()->user());

        $legacyStock->load([
            'productionPlan',
            'fittingItem.stageExecutions.operator',
            'creator',
            'canceller',
        ]);

        return view('fitting.legacy-stock.show', [
            'stock' => $legacyStock,
        ]);
    }

    public function cancel(Request $request, FittingLegacyStock $legacyStock): RedirectResponse
    {
        $user = auth()->user();
        $this->authService->authorizeLegacyStock($user);

        $validated = $request->validate([
            'cancellation_reason' => 'required|string|min:3|max:255',
        ]);

        try {
            $this->legacyStockService->cancelBasket($legacyStock, $user, $validated['cancellation_reason']);

            return redirect()
                ->route('fitting.legacy-stock.index')
                ->with('success', "Stok legacy [{$legacyStock->stock_number}] dan kitir terkait berhasil dibatalkan.");
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function print(FittingLegacyStock $legacyStock): View
    {
        $this->authService->authorizeLegacyStock(auth()->user());

        $legacyStock->load([
            'productionPlan',
            'fittingItem.stageExecutions' => fn ($q) => $q->orderBy('executed_at', 'asc')->orderBy('id', 'asc')->with('operator'),
        ]);
        $item = $legacyStock->fittingItem;
        $travelerNumber = $item?->traveler_number ?? $legacyStock->stock_number;

        $generator = new BarcodeGeneratorPNG;
        $barcodeBase64 = base64_encode(
            $generator->getBarcode($travelerNumber, $generator::TYPE_CODE_128, 2, 45)
        );

        $renderer = new ImageRenderer(
            new RendererStyle(200, 1),
            new SvgImageBackEnd
        );
        $writer = new Writer($renderer);
        $rawQrSvg = $writer->writeString(
            $travelerNumber,
            Encoder::DEFAULT_BYTE_MODE_ENCODING,
            ErrorCorrectionLevel::H()
        );
        $qrCodeSvg = preg_replace('/^<\?xml[^>]*\?>\s*/i', '', $rawQrSvg);

        $processRows = $this->buildFittingProcessRows($item);

        return view('fitting.legacy-stock.print', [
            'stock' => $legacyStock,
            'item' => $item,
            'travelerNumber' => $travelerNumber,
            'barcodeBase64' => $barcodeBase64,
            'qrCodeSvg' => $qrCodeSvg,
            'processRows' => $processRows,
        ]);
    }

    public function printSticker(FittingLegacyStock $legacyStock): View
    {
        $this->authService->authorizeLegacyStock(auth()->user());

        return view('fitting.legacy-stock.print-sticker', [
            'stock' => $legacyStock,
        ]);
    }

    /**
     * Queue TSPL print job for thermal basket sticker (90x50 mm).
     */
    public function queueThermalPrint(FittingLegacyStock $legacyStock): JsonResponse
    {
        $this->authService->authorizeLegacyStock(auth()->user());

        $renderer = new \App\Services\Barcode\Renderers\FittingLegacyStockLabelTsplRenderer;
        $payloadTspl = $renderer->render($legacyStock);
        $payloadHash = hash('sha256', $payloadTspl);
        $templateType = \App\Services\Barcode\Renderers\FittingLegacyStockLabelTsplRenderer::TEMPLATE_TYPE;
        $printerName = config('lost_wax.printer_name', 'TSC TE200');
        $printJobService = new \App\Services\Barcode\PrintJobService;

        $job = DB::transaction(function () use ($printJobService, $payloadTspl, $payloadHash, $printerName, $templateType) {
            $existingJob = \App\Models\PrintJob::where('template_type', $templateType)
                ->where('payload_hash', $payloadHash)
                ->where('status', 'pending')
                ->where('created_at', '>=', now()->subSeconds(15))
                ->lockForUpdate()
                ->first();

            if ($existingJob) {
                return $existingJob;
            }

            return $printJobService->createTscJob(
                $payloadTspl,
                $printerName,
                $templateType,
                1
            );
        });

        return response()->json([
            'success' => true,
            'message' => "Stiker keranjang untuk Heat [{$legacyStock->heat_number}] berhasil masuk antrean printer thermal ({$printerName}).",
            'job_id' => $job->id,
            'template_type' => $templateType,
        ]);
    }

    /**
     * Build 6-stage Fitting checkpoint rows from actual FittingStageExecution history.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildFittingProcessRows(?FittingItem $fittingItem): array
    {
        $stageConfigs = [
            [
                'no' => 1,
                'stage' => FittingItem::STAGE_NETTO_PF,
                'label' => 'NETTO PF',
                'spv_label' => 'SPV NETTO',
                'kpi' => '&#215;',
            ],
            [
                'no' => 2,
                'stage' => FittingItem::STAGE_KIMIA,
                'label' => 'KIMIA',
                'spv_label' => 'SPV KIMIA',
                'kpi' => '&#215;',
            ],
            [
                'no' => 3,
                'stage' => FittingItem::STAGE_MARKING,
                'label' => 'MARKING',
                'spv_label' => 'SPV MARKING',
                'kpi' => '&#215;',
            ],
            [
                'no' => 4,
                'stage' => FittingItem::STAGE_BUBUT_CNC_PF,
                'label' => 'BUBUT CNC PF',
                'spv_label' => 'SPV CNC',
                'kpi' => '',
            ],
            [
                'no' => 5,
                'stage' => FittingItem::STAGE_QC_PF,
                'label' => 'QC PF',
                'spv_label' => 'SPV QC',
                'kpi' => '&#215;',
            ],
            [
                'no' => 6,
                'stage' => FittingItem::STAGE_GUDANG_JADI_PF,
                'label' => 'GUDANG JADI PF',
                'spv_label' => 'SPV GUDANG',
                'kpi' => '&#215;',
            ],
        ];

        $executions = $fittingItem
            ? ($fittingItem->relationLoaded('stageExecutions') ? $fittingItem->stageExecutions : $fittingItem->stageExecutions()->get())
            : collect();

        $rows = [];
        foreach ($stageConfigs as $cfg) {
            $stage = $cfg['stage'];
            $exec = $executions->firstWhere('stage', $stage);
            $doneDate = $exec ? ($exec->physical_done_at ?? $exec->executed_at) : null;

            if (! $exec || ! $doneDate) {
                $rows[] = [
                    'no' => $cfg['no'],
                    'stage' => $stage,
                    'label' => $cfg['label'],
                    'hasil' => null,
                    'rusak' => null,
                    'tanggal' => null,
                    'kpi' => $cfg['kpi'],
                    'operator' => null,
                ];

                continue;
            }

            $hasil = ($stage === FittingItem::STAGE_GUDANG_JADI_PF)
                ? $this->quantityResolver->resolveEffectiveGoodQty($fittingItem, $stage)
                : $this->quantityResolver->resolveEffectiveInputQty($fittingItem, $stage);

            $rows[] = [
                'no' => $cfg['no'],
                'stage' => $stage,
                'label' => $cfg['label'],
                'hasil' => $hasil,
                'rusak' => (int) $exec->defect_qty,
                'tanggal' => $doneDate->format('d/m/Y'),
                'kpi' => $cfg['kpi'],
                'operator' => $cfg['spv_label'],
            ];
        }

        return $rows;
    }
}
