<?php

namespace App\Http\Controllers\LostWax;

use App\Http\Controllers\Controller;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxOvenBatch;
use App\Services\LostWax\LcrOvenReadinessService;
use App\Services\LostWax\OvenBatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class OvenBatchController extends Controller
{
    public function __construct(
        protected readonly LcrOvenReadinessService $readinessService,
        protected readonly OvenBatchService $ovenBatchService
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $lcrQuery = LostWaxLayerControlReport::where('status', LostWaxLayerControlReport::STATUS_CONFIRMED)
            ->orderByDesc('entry_date')
            ->orderByDesc('id');

        if ($search !== '') {
            $lcrQuery->where(function ($q) use ($search) {
                $q->where('report_number', 'like', "%{$search}%")
                    ->orWhere('rack_label_snapshot', 'like', "%{$search}%");
            });
        }

        $confirmedReports = $lcrQuery->get();
        $evaluations = $this->readinessService->evaluateReports($confirmedReports);

        $readyReports = [];
        $notReadyReports = [];

        foreach ($confirmedReports as $report) {
            $eval = $evaluations[$report->id] ?? null;
            if (! $eval || $eval['is_claimed']) {
                continue;
            }

            if ($eval['is_ready']) {
                $readyReports[] = $eval;
            } else {
                $notReadyReports[] = $eval;
            }
        }

        $recentBatches = LostWaxOvenBatch::with(['confirmer', 'reports'])
            ->orderByDesc('confirmed_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->appends(['tab' => 'batches']);

        $batchProgressMap = $this->ovenBatchService->getBatchOvenProgressMap($recentBatches->getCollection());
        $activeTab = $request->query('tab') === 'batches' || $request->has('page') ? 'batches' : 'selection';

        return view('lost-wax.oven-batches.index', [
            'search' => $search,
            'activeTab' => $activeTab,
            'readyReports' => $readyReports,
            'notReadyReports' => $notReadyReports,
            'recentBatches' => $recentBatches,
            'batchProgressMap' => $batchProgressMap,
        ]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'lcr_ids' => 'required|array|min:1',
            'lcr_ids.*' => 'required|integer|exists:lost_wax_layer_control_reports,id',
            'tree_ids' => 'nullable|array',
            'tree_ids.*' => 'integer|exists:lost_wax_trees,id',
            'notes' => 'nullable|string|max:1000',
        ], [
            'lcr_ids.required' => 'Pilih minimal satu Layer Control Report yang siap oven.',
            'lcr_ids.min' => 'Pilih minimal satu Layer Control Report yang siap oven.',
        ]);

        try {
            $previewData = $this->ovenBatchService->buildPreviewData(
                $validated['lcr_ids'],
                $validated['tree_ids'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return redirect()
                ->route('lost-wax.oven-batches.index')
                ->with('error', $e->getMessage());
        }

        return view('lost-wax.oven-batches.preview', [
            'previewData' => $previewData,
            'notes' => $validated['notes'] ?? '',
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'lcr_ids' => 'required|array|min:1',
            'lcr_ids.*' => 'required|integer|exists:lost_wax_layer_control_reports,id',
            'tree_ids' => 'nullable|array',
            'tree_ids.*' => 'integer|exists:lost_wax_trees,id',
            'notes' => 'nullable|string|max:1000',
            'idempotency_key' => 'nullable|string|max:64',
        ], [
            'lcr_ids.required' => 'Pilih minimal satu Layer Control Report yang siap oven.',
            'lcr_ids.min' => 'Pilih minimal satu Layer Control Report yang siap oven.',
        ]);

        try {
            $batch = $this->ovenBatchService->confirmBatch(
                $validated['lcr_ids'],
                $request->user(),
                $validated['notes'] ?? null,
                $validated['idempotency_key'] ?? null,
                $validated['tree_ids'] ?? null
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()
                ->route('lost-wax.oven-batches.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('lost-wax.oven-batches.show', $batch)
            ->with('success', "Dokumen Daftar Produk Siap Oven {$batch->batch_number} berhasil dikonfirmasi.");
    }

    public function show(LostWaxOvenBatch $batch): View
    {
        $batch->load(['reports', 'items', 'confirmer', 'canceller']);
        $snapshotData = $this->ovenBatchService->buildSnapshotDisplayData($batch);
        $progressMap = $this->ovenBatchService->getBatchOvenProgressMap([$batch]);

        return view('lost-wax.oven-batches.show', [
            'batch' => $batch,
            'snapshotData' => $snapshotData,
            'ovenProgress' => $progressMap[(int) $batch->id] ?? [
                'total_barcodes' => 0,
                'completed_barcodes' => 0,
                'effective_status' => $batch->status,
            ],
        ]);
    }

    public function print(LostWaxOvenBatch $batch): View
    {
        $batch->load(['reports', 'items.tree.printOrderLine.productionPlan', 'confirmer', 'canceller']);
        $snapshotData = $this->ovenBatchService->buildSnapshotDisplayData($batch);
        $weightSummary = $this->ovenBatchService->buildPrintWeightSummary($batch);

        return view('lost-wax.oven-batches.print', [
            'batch' => $batch,
            'snapshotData' => $snapshotData,
            'weightSummary' => $weightSummary,
        ]);
    }
}
