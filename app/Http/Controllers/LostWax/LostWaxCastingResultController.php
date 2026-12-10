<?php

namespace App\Http\Controllers\LostWax;

use App\Http\Controllers\Controller;
use App\Models\LostWaxCastingResult;
use App\Services\LostWax\LostWaxCastingResultService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use InvalidArgumentException;

class LostWaxCastingResultController extends Controller
{
    public function __construct(
        private readonly LostWaxCastingResultService $castingResultService
    ) {}

    /**
     * Display listing of Lost Wax casting results (Heat History).
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $dateFrom = (string) $request->input('date_from', '');
        $dateTo = (string) $request->input('date_to', '');

        // Resolve active tab: 'completed' (default) or 'cancelled'
        // Compatible with both ?tab=completed|cancelled and ?status=COMPLETED|CANCELLED
        $rawTab = strtolower(trim((string) $request->input('tab', $request->input('status', 'completed'))));
        $activeTab = in_array($rawTab, ['cancelled', 'cancel'], true) ? 'cancelled' : 'completed';
        $statusFilter = $activeTab === 'cancelled' ? 'CANCELLED' : 'COMPLETED';

        // Query transactions for the active tab (20 items per page, preserved querystring)
        $query = $this->castingResultService->getHistoryQuery(
            $search !== '' ? $search : null,
            $statusFilter,
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null
        );

        $results = $query->paginate(20)->withQueryString();

        // Calculate tab counters (respecting current search & date filters)
        $tabCompletedCount = $this->castingResultService->getHistoryQuery(
            $search !== '' ? $search : null,
            'COMPLETED',
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null
        )->count();

        $tabCancelledCount = $this->castingResultService->getHistoryQuery(
            $search !== '' ? $search : null,
            'CANCELLED',
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null
        )->count();

        // Calculate overall summary cards (unaffected by active tab filter)
        $totalTransactions = LostWaxCastingResult::count();
        $completedResults = LostWaxCastingResult::where('status', 'COMPLETED');
        $totalCompleted = (clone $completedResults)->count();
        $totalTrees = (int) (clone $completedResults)->sum('total_trees');
        $totalPcs = (int) (clone $completedResults)->sum('total_pcs');
        $totalCancelled = LostWaxCastingResult::where('status', 'CANCELLED')->count();

        return view('lost-wax.casting-results.index', [
            'results' => $results,
            'activeTab' => $activeTab,
            'tabCompletedCount' => $tabCompletedCount,
            'tabCancelledCount' => $tabCancelledCount,
            'search' => $search,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'summary' => [
                'total_transactions' => $totalTransactions,
                'total_completed' => $totalCompleted,
                'total_trees' => $totalTrees,
                'total_pcs' => $totalPcs,
                'total_cancelled' => $totalCancelled,
            ],
        ]);
    }

    /**
     * Show form to record a new Lost Wax casting result.
     */
    public function create(Request $request)
    {
        $search = trim($request->input('search', ''));
        $codes = (array) $request->input('codes', []);
        $customers = (array) $request->input('customers', []);

        $codes = array_values(array_filter($codes, fn ($c) => $c !== null && $c !== ''));
        $customers = array_values(array_filter($customers, fn ($c) => $c !== null && $c !== ''));

        $rawScanDateFrom = $request->input('scan_date_from', $request->input('date_from'));
        $rawScanDateTo = $request->input('scan_date_to', $request->input('date_to'));
        $scanDateFrom = is_string($rawScanDateFrom) && trim($rawScanDateFrom) !== '' ? trim($rawScanDateFrom) : null;
        $scanDateTo = is_string($rawScanDateTo) && trim($rawScanDateTo) !== '' ? trim($rawScanDateTo) : null;
        $scanDates = (array) $request->input('scan_dates', []);

        $scope = null;
        if (auth()->check() && auth()->user()->hasRole('ppic')) {
            $scope = auth()->user()->product_scope;
        }

        $queueData = $this->castingResultService->getAvailableQueue(
            $search,
            $scope,
            $codes,
            $customers,
            $scanDates,
            $scanDateFrom,
            $scanDateTo
        );

        return view('lost-wax.casting-results.create', [
            'items' => $queueData['items'],
            'rawItems' => $queueData['raw_items'],
            'summary' => $queueData['summary'],
            'search' => $search,
            'codes' => $codes,
            'customers' => $customers,
            'allCodes' => $queueData['all_codes'],
            'allCustomers' => $queueData['all_customers'],
            'allScanDates' => $queueData['all_scan_dates'],
            'scanDates' => $queueData['selected_scan_dates'],
            'scanDateFrom' => $queueData['scan_date_from'] ?? $scanDateFrom,
            'scanDateTo' => $queueData['scan_date_to'] ?? $scanDateTo,
            'defaultDate' => Carbon::today()->format('Y-m-d'),
        ]);
    }

    /**
     * Show mobile barcode-scan form to record a new Lost Wax casting result.
     */
    public function mobileCreate()
    {
        return view('lost-wax.casting-results.mobile-create', [
            'defaultDate' => Carbon::today()->format('Y-m-d'),
        ]);
    }

    /**
     * Read-only barcode lookup endpoint for scan-to-cart Casting Result input.
     */
    public function lookupTree(Request $request)
    {
        $barcode = (string) $request->query('barcode', '');
        $result = $this->castingResultService->lookupEligibleTreeByBarcode($barcode, auth()->user());

        if (! $result['eligible']) {
            $status = match ($result['reason_code']) {
                'NOT_FOUND' => 404,
                'OUT_OF_SCOPE' => 403,
                default => 422,
            };

            return response()->json([
                'success' => false,
                'reason_code' => $result['reason_code'],
                'message' => $result['message'],
            ], $status);
        }

        return response()->json([
            'success' => true,
            'data' => $result['data'],
        ]);
    }

    /**
     * Store newly created casting result transaction.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'heat_number' => 'required|string|max:100',
            'cast_date' => 'required|date',
            'furnace' => 'nullable|string|max:50',
            'shift' => 'nullable|string|max:20',
            'operator_name' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
            'idempotency_key' => 'nullable|string|max:64',
            'allow_duplicate_heat' => 'nullable|boolean',
            'tree_ids' => 'required|array|min:1',
            'tree_ids.*' => 'required|integer',
        ], [
            'heat_number.required' => 'Heat Number wajib diisi.',
            'cast_date.required' => 'Tanggal cor wajib diisi.',
            'tree_ids.required' => 'Minimal satu Traveler Card harus dipilih.',
            'tree_ids.min' => 'Minimal satu Traveler Card harus dipilih.',
        ]);

        try {
            $castingResult = $this->castingResultService->storeCastingResult($validated, auth()->user());
            $successMessage = "Transaksi Hasil Cor untuk Heat Number [{$castingResult->heat_number}] berhasil disimpan ({$castingResult->total_trees} pohon, {$castingResult->total_pcs} PCS).";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $successMessage,
                    'data' => [
                        'id' => $castingResult->id,
                        'heat_number' => $castingResult->heat_number,
                        'cast_date' => $castingResult->cast_date?->format('Y-m-d'),
                        'total_trees' => $castingResult->total_trees,
                        'total_pcs' => $castingResult->total_pcs,
                        'redirect_url' => route('lost-wax.casting-results.show', $castingResult),
                    ],
                ]);
            }

            return redirect()
                ->route('lost-wax.casting-results.show', $castingResult)
                ->with('success', $successMessage);
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['general' => $e->getMessage()]);
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan sistem saat menyimpan hasil cor: '.$e->getMessage(),
                ], 500);
            }

            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['general' => 'Terjadi kesalahan sistem saat menyimpan hasil cor: '.$e->getMessage()]);
        }
    }

    /**
     * Display detail of a single casting result transaction.
     */
    public function show(LostWaxCastingResult $castingResult)
    {
        $castingResult->load(['trees.tree', 'recorder', 'voider', 'kitirs']);

        $kitirGroups = collect();
        $kitirError = null;
        if ($castingResult->is_completed) {
            try {
                $kitirResolver = app(\App\Services\LostWax\LostWaxKitirResolverService::class);
                $kitirGroups = $kitirResolver->resolveGroups($castingResult);
            } catch (\Throwable $e) {
                $kitirError = $e->getMessage();
            }
        }

        return view('lost-wax.casting-results.show', [
            'castingResult' => $castingResult,
            'kitirGroups' => $kitirGroups,
            'kitirError' => $kitirError,
        ]);
    }

    /**
     * Display printable A4 portrait document for casting result.
     */
    public function print(LostWaxCastingResult $castingResult)
    {
        $castingResult->load(['trees.tree', 'recorder', 'voider']);

        return view('lost-wax.casting-results.print', [
            'castingResult' => $castingResult,
        ]);
    }

    /**
     * Display read-only Correction Workspace for reviewing eligibility and legacy split status.
     */
    public function correctionWorkspace(LostWaxCastingResult $castingResult)
    {
        $workspace = $this->castingResultService->getCorrectionWorkspaceData($castingResult);

        return view('lost-wax.casting-results.correction-workspace', $workspace);
    }

    /**
     * Append one or more eligible trees to an existing primary COMPLETED Casting Result.
     */
    public function appendTrees(Request $request, LostWaxCastingResult $castingResult)
    {
        $validated = $request->validate([
            'tree_ids' => 'required|array|min:1',
            'tree_ids.*' => 'required|integer',
            'reason' => 'required|string|min:3|max:1000',
            'idempotency_key' => 'nullable|string|max:64',
        ], [
            'tree_ids.required' => 'Minimal satu Traveler Card harus dipilih untuk ditambahkan.',
            'tree_ids.min' => 'Minimal satu Traveler Card harus dipilih untuk ditambahkan.',
            'reason.required' => 'Alasan koreksi (append) wajib diisi.',
            'reason.min' => 'Alasan koreksi minimal 3 karakter.',
        ]);

        try {
            $updated = $this->castingResultService->appendTreesToHeat(
                $castingResult,
                $validated['tree_ids'],
                auth()->user(),
                $validated['reason'],
                $validated['idempotency_key'] ?? null
            );

            $count = count($validated['tree_ids']);
            $message = "Berhasil menambahkan {$count} pohon ke Heat [{$updated->heat_number}] (Total aktif: {$updated->total_trees} pohon, {$updated->total_pcs} PCS).";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => [
                        'id' => $updated->id,
                        'heat_number' => $updated->heat_number,
                        'total_trees' => $updated->total_trees,
                        'total_pcs' => $updated->total_pcs,
                    ],
                ]);
            }

            return redirect()
                ->route('lost-wax.casting-results.correction-workspace', $updated)
                ->with('success', $message);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['general' => $e->getMessage()]);
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Terjadi kesalahan sistem: '.$e->getMessage()], 500);
            }

            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['general' => 'Terjadi kesalahan sistem saat append pohon: '.$e->getMessage()]);
        }
    }

    /**
     * Display printable/preview 90x50 mm thermal basket label document.
     */
    public function printThermal(Request $request, LostWaxCastingResult $castingResult)
    {
        $castingResult->load(['activeTrees.tree', 'recorder', 'voider']);

        $fontMode = $request->query('font') === '2'
            ? \App\Services\Barcode\Renderers\LostWaxBasketLabelTsplRenderer::FONT_MODE_FONT2
            : \App\Services\Barcode\Renderers\LostWaxBasketLabelTsplRenderer::FONT_MODE_FONT1;

        $renderer = new \App\Services\Barcode\Renderers\LostWaxBasketLabelTsplRenderer;
        $chunks = $renderer->chunkItems($castingResult->activeTrees, $fontMode);
        $totalPages = max(1, count($chunks));

        return view('lost-wax.casting-results.print-thermal', [
            'castingResult' => $castingResult,
            'chunks' => $chunks,
            'totalPages' => $totalPages,
            'fontMode' => $fontMode,
        ]);
    }

    /**
     * Queue TSPL print job for thermal basket label (90x50 mm).
     */
    public function queueThermalPrint(Request $request, LostWaxCastingResult $castingResult)
    {
        if ($castingResult->is_cancelled) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi hasil cor telah dibatalkan (VOID) dan tidak dapat dicetak.',
            ], 422);
        }

        $castingResult->load(['activeTrees.tree']);

        if ($castingResult->activeTrees->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak memiliki detail pohon/Traveler Card untuk dicetak.',
            ], 422);
        }

        $fontMode = $request->input('font') === '2'
            ? \App\Services\Barcode\Renderers\LostWaxBasketLabelTsplRenderer::FONT_MODE_FONT2
            : \App\Services\Barcode\Renderers\LostWaxBasketLabelTsplRenderer::FONT_MODE_FONT1;

        $renderer = new \App\Services\Barcode\Renderers\LostWaxBasketLabelTsplRenderer;
        $payloadTspl = $renderer->render($castingResult, $fontMode);
        $payloadHash = hash('sha256', $payloadTspl);

        $printerName = config('lost_wax.printer_name', 'TSC TE200');
        $printJobService = new \App\Services\Barcode\PrintJobService;

        $job = \Illuminate\Support\Facades\DB::transaction(function () use ($printJobService, $payloadTspl, $payloadHash, $printerName) {
            $existingJob = \App\Models\PrintJob::where('template_type', 'BASKET_LABEL_90X50')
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
                'BASKET_LABEL_90X50',
                1
            );
        });

        $treeCount = $castingResult->activeTrees->count();
        $chunks = $renderer->chunkItems($castingResult->activeTrees);
        $labelCount = max(1, count($chunks));

        return response()->json([
            'success' => true,
            'message' => "Label keranjang untuk Heat [{$castingResult->heat_number}] berhasil masuk antrean printer thermal ({$labelCount} label, {$treeCount} item).",
            'job_id' => $job->id,
            'label_count' => $labelCount,
            'tree_count' => $treeCount,
        ]);
    }

    /**
     * Display printable A4 aggregate daily casting report document.
     */
    public function dailyReport(Request $request)
    {
        $dateInput = $request->input('date');

        try {
            $parsedDate = $dateInput ? Carbon::parse($dateInput)->format('Y-m-d') : Carbon::today()->format('Y-m-d');
        } catch (\Throwable $e) {
            $parsedDate = Carbon::today()->format('Y-m-d');
        }

        $reportData = $this->castingResultService->getDailyReportData($parsedDate);

        return view('lost-wax.casting-results.daily-report', $reportData);
    }

    /**
     * Cancel / void an existing casting result transaction.
     */
    public function cancel(Request $request, LostWaxCastingResult $castingResult)
    {
        $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ], [
            'reason.required' => 'Alasan pembatalan transaksi wajib diisi.',
            'reason.min' => 'Alasan pembatalan minimal 3 karakter.',
        ]);

        try {
            $updated = $this->castingResultService->cancelCastingResult(
                $castingResult,
                auth()->user(),
                $request->input('reason')
            );

            return redirect()
                ->route('lost-wax.casting-results.show', $updated)
                ->with('success', "Transaksi Heat [{$updated->heat_number}] berhasil dibatalkan. Traveler Card telah dikembalikan ke antrean Barang Siap Cor.");
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->withErrors(['cancel_error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->withErrors(['cancel_error' => 'Gagal membatalkan transaksi: '.$e->getMessage()]);
        }
    }
}
