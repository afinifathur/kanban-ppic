<?php

namespace App\Http\Controllers\LostWax;

use App\Http\Controllers\Controller;
use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Services\LostWax\LayerControlReportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class LayerControlReportController extends Controller
{
    public function __construct(
        protected readonly LayerControlReportService $reportService
    ) {}

    public function index(Request $request): View
    {
        $racks = LostWaxCoatingRack::where('status', 'active')
            ->orderBy('rack_number', 'asc')
            ->get();

        $entryDate = (string) $request->query('entry_date', Carbon::now(LayerControlReportService::TIMEZONE)->toDateString());
        $rackId = $request->query('rack_id') ? (int) $request->query('rack_id') : null;

        $candidatesData = null;
        $errorMessage = null;

        if ($rackId !== null && $entryDate !== '') {
            try {
                $candidatesData = $this->reportService->getEligibleCandidates($rackId, $entryDate);
            } catch (InvalidArgumentException $e) {
                $errorMessage = $e->getMessage();
            }
        }

        $recentReports = LostWaxLayerControlReport::with('confirmer')
            ->orderByDesc('confirmed_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('lost-wax.layer-control-reports.index', [
            'racks' => $racks,
            'entryDate' => $entryDate,
            'rackId' => $rackId,
            'candidatesData' => $candidatesData,
            'previewData' => null,
            'errorMessage' => $errorMessage,
            'recentReports' => $recentReports,
            'sandOptions' => $this->reportService->getSandFormulaOptions(),
            'selectedSandOption' => null,
        ]);
    }

    public function preview(Request $request): View
    {
        $validated = $request->validate([
            'rack_id' => 'required|integer|exists:lost_wax_coating_racks,id',
            'entry_date' => 'required|date',
            'sand_formula_option' => 'required|string|in:ZIRCON,AURORA,MANUAL',
            'tree_ids' => 'required|array|min:1',
            'tree_ids.*' => 'required|integer',
        ], [
            'sand_formula_option.required' => 'Opsi formula SAND wajib dipilih sebelum melakukan preview.',
            'sand_formula_option.in' => 'Opsi formula SAND tidak valid. Pilih ZIRCON, AURORA, atau MANUAL.',
        ]);

        $racks = LostWaxCoatingRack::where('status', 'active')
            ->orderBy('rack_number', 'asc')
            ->get();

        $rackId = (int) $validated['rack_id'];
        $entryDate = (string) $validated['entry_date'];
        $sandFormulaOption = strtoupper(trim((string) $validated['sand_formula_option']));
        $treeIds = $validated['tree_ids'];

        $candidatesData = $this->reportService->getEligibleCandidates($rackId, $entryDate);
        $previewData = null;
        $errorMessage = null;

        try {
            $previewData = $this->reportService->buildPreviewData($rackId, $entryDate, $treeIds, $sandFormulaOption);
        } catch (InvalidArgumentException $e) {
            $errorMessage = $e->getMessage();
        }

        $recentReports = LostWaxLayerControlReport::with('confirmer')
            ->orderByDesc('confirmed_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withPath(route('lost-wax.layer-control-reports.index'));

        return view('lost-wax.layer-control-reports.index', [
            'racks' => $racks,
            'entryDate' => $entryDate,
            'rackId' => $rackId,
            'candidatesData' => $candidatesData,
            'previewData' => $previewData,
            'errorMessage' => $errorMessage,
            'recentReports' => $recentReports,
            'sandOptions' => $this->reportService->getSandFormulaOptions(),
            'selectedSandOption' => $sandFormulaOption,
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'rack_id' => 'required|integer|exists:lost_wax_coating_racks,id',
            'entry_date' => 'required|date',
            'sand_formula_option' => 'required|string|in:ZIRCON,AURORA,MANUAL',
            'tree_ids' => 'required|array|min:1',
            'tree_ids.*' => 'required|integer',
            'idempotency_key' => 'nullable|string|max:64',
        ], [
            'sand_formula_option.required' => 'Opsi formula SAND wajib dipilih sebelum konfirmasi.',
            'sand_formula_option.in' => 'Opsi formula SAND tidak valid. Pilih ZIRCON, AURORA, atau MANUAL.',
        ]);

        try {
            $report = $this->reportService->confirmReport(
                (int) $validated['rack_id'],
                (string) $validated['entry_date'],
                $validated['tree_ids'],
                $request->user(),
                $validated['idempotency_key'] ?? null,
                $validated['sand_formula_option']
            );
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->route('lost-wax.layer-control-reports.index', [
                    'rack_id' => $validated['rack_id'],
                    'entry_date' => $validated['entry_date'],
                ])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('lost-wax.layer-control-reports.show', $report)
            ->with('success', "Layer Control Report {$report->report_number} berhasil dikonfirmasi.");
    }

    public function show(LostWaxLayerControlReport $report): View
    {
        $report->load(['items', 'layers', 'confirmer']);
        $snapshotData = $this->reportService->buildSnapshotDisplayData($report);

        return view('lost-wax.layer-control-reports.show', [
            'report' => $report,
            'snapshotData' => $snapshotData,
        ]);
    }

    public function print(LostWaxLayerControlReport $report): View
    {
        $report->load([
            'items.tree.allocations.printOrderLine.productionPlan',
            'items.tree.printOrderLine.productionPlan',
            'layers',
            'confirmer',
        ]);
        $snapshotData = $this->reportService->buildSnapshotDisplayData($report);
        $compositionWeightSummary = $this->reportService->buildProductCompositionWeightSummary($report);

        return view('lost-wax.layer-control-reports.print', [
            'report' => $report,
            'snapshotData' => $snapshotData,
            'compositionWeightSummary' => $compositionWeightSummary,
        ]);
    }
}
