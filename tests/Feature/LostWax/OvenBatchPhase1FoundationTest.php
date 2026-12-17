<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxHistoricalCutoff;
use App\Models\LostWaxHistoricalCutoffTree;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxOvenBatch;
use App\Models\LostWaxOvenBatchItem;
use App\Models\LostWaxOvenBatchReport;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\LostWaxTreeDefect;
use App\Models\LostWaxWorkOrder;
use App\Models\LostWaxItemReference;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LcrOvenReadinessService;
use App\Services\LostWax\OvenBatchService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class OvenBatchPhase1FoundationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LcrOvenReadinessService $readiness;

    private OvenBatchService $batchService;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Admin PPIC Test']);
        $this->readiness = app(LcrOvenReadinessService::class);
        $this->batchService = app(OvenBatchService::class);
    }

    private function makeRack(int $num): LostWaxCoatingRack
    {
        return LostWaxCoatingRack::create([
            'rack_number' => $num,
            'label' => 'Coating Rack '.str_pad((string) $num, 2, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);
    }

    private function makePlan(string $code, ?string $scope = 'FITTING_STAINLESS'): ProductionPlan
    {
        $n = $this->seq++;

        return ProductionPlan::create([
            'po_number' => 'PO-OB-'.$n,
            'code' => $code,
            'item_code' => 'ITEM-'.$n,
            'item_name' => 'Item '.$code,
            'aisi' => '304',
            'size' => '1"',
            'qty_planned' => 100,
            'qty_remaining' => 0,
            'line_number' => $n,
            'weight' => 1.0,
            'product_scope' => $scope,
        ]);
    }

    private function makeLine(ProductionPlan $plan): LostWaxPrintOrderLine
    {
        $n = $this->seq++;
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-OB-'.$n,
            'scheduled_date' => '2026-12-14',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);

        return LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 100,
        ]);
    }

    private function makeTreeForLcr(
        LostWaxLayerControlReport $report,
        ?LostWaxPrintOrderLine $line = null,
        array $overrides = []
    ): LostWaxTree {
        $n = $this->seq++;
        $tree = LostWaxTree::create(array_merge([
            'lost_wax_print_order_line_id' => $line?->id,
            'work_order_id' => $overrides['work_order_id'] ?? null,
            'tree_number' => $n,
            'daily_sequence' => $n,
            'barcode' => sprintf('880000%04d', $n),
            'production_date' => '2026-12-14',
            'family_code' => $overrides['family_code'] ?? '1',
            'quantity' => $overrides['quantity'] ?? 20,
            'status' => $overrides['status'] ?? 'generated',
            'current_stage' => $overrides['current_stage'] ?? 'layer_6',
            'require_layer_7' => $overrides['require_layer_7'] ?? false,
            'rack_id' => $report->rack_id,
        ], $overrides));

        LostWaxLayerControlReportItem::create([
            'report_id' => $report->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'production_code_snapshot' => $line?->code ?? 'LEG-CODE',
            'item_name_snapshot' => $line?->item_name ?? 'Legacy Item',
            'aisi_snapshot' => '304',
            'size_snapshot' => '1"',
            'product_category' => 'FITTING',
            'original_qty' => $tree->quantity,
            'total_defect_qty' => 0,
            'isi_qty' => $tree->quantity,
            'layer_1_qty' => $tree->quantity,
            'layer_1_at' => '2026-12-14 08:00:00',
        ]);

        return $tree;
    }

    private function makeLcr(int $rackNum, string $entryDate = '2026-12-14', string $status = 'CONFIRMED'): LostWaxLayerControlReport
    {
        $n = $this->seq++;
        $rack = $this->makeRack($rackNum);

        return LostWaxLayerControlReport::create([
            'report_number' => 'LCR-'.str_replace('-', '', $entryDate).'-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'rack_id' => $rack->id,
            'rack_label_snapshot' => $rack->label,
            'entry_date' => $entryDate,
            'status' => $status,
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 20,
            'fitting_tanjek' => 1,
            'fitting_pcs' => 20,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->admin->id,
            'confirmed_by' => $this->admin->id,
            'confirmed_by_name_snapshot' => $this->admin->name,
            'confirmed_at' => now(),
        ]);
    }

    private function recordScan(LostWaxTree $tree, string $stage, string $at, bool $voided = false): LostWaxScanEvent
    {
        $ev = LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => $stage,
            'result' => 'success',
            'scanned_qty' => $tree->quantity,
            'scanned_at' => Carbon::parse($at, 'Asia/Jakarta'),
            'operator_id' => $this->admin->id,
        ]);

        if ($voided) {
            LostWaxScanEventVoid::create([
                'scan_event_id' => $ev->id,
                'voided_by' => $this->admin->id,
                'voided_at' => now(),
                'void_reason' => 'Test void',
            ]);
        }

        return $ev;
    }

    public function test_readiness_rules_cover_all_eligible_and_blocking_conditions(): void
    {
        $plan = $this->makePlan('CODE-RD-1', 'FITTING_STAINLESS');
        $line = $this->makeLine($plan);

        // 1. Confirmed LCR with all active ready (including 1 cancelled & 1 afkir 0 usable) -> READY
        $lcrReady = $this->makeLcr(1);
        $t1 = $this->makeTreeForLcr($lcrReady, $line, ['current_stage' => 'layer_6', 'quantity' => 25]);
        $this->recordScan($t1, 'layer_6', '2026-12-15 23:00:00');
        $this->makeTreeForLcr($lcrReady, $line, ['status' => 'cancelled', 'current_stage' => 'layer_2', 'quantity' => 10]);
        $tAfkir = $this->makeTreeForLcr($lcrReady, $line, ['current_stage' => 'layer_6', 'quantity' => 10]);
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tAfkir->id,
            'stage' => 'layer_4',
            'defect_qty' => 10,
            'defect_reason' => 'Afkir',
            'recorded_by' => $this->admin->id,
        ]);

        // 2. LCR with 1 tree stuck at layer_5 -> NOT READY
        $lcrL5 = $this->makeLcr(2);
        $t2a = $this->makeTreeForLcr($lcrL5, $line, ['current_stage' => 'layer_6']);
        $this->recordScan($t2a, 'layer_6', '2026-12-15 10:00:00');
        $t2b = $this->makeTreeForLcr($lcrL5, $line, ['current_stage' => 'layer_5']);

        // 3. LCR with voided layer_6 scan -> NOT READY
        $lcrVoid = $this->makeLcr(3);
        $t3 = $this->makeTreeForLcr($lcrVoid, $line, ['current_stage' => 'layer_6']);
        $this->recordScan($t3, 'layer_6', '2026-12-15 10:00:00', true);

        // 4. LCR with tree already in oven -> NOT READY
        $lcrOven = $this->makeLcr(4);
        $t4 = $this->makeTreeForLcr($lcrOven, $line, ['current_stage' => 'oven']);
        $this->recordScan($t4, 'oven', '2026-12-15 11:00:00');

        // 5. LCR requiring layer_7: at layer_6 -> NOT READY; at layer_7 -> READY
        $lcrReq7 = $this->makeLcr(5);
        $t5 = $this->makeTreeForLcr($lcrReq7, $line, ['current_stage' => 'layer_6', 'require_layer_7' => true]);
        $this->recordScan($t5, 'layer_6', '2026-12-15 11:00:00');

        $lcrDone7 = $this->makeLcr(6);
        $t6 = $this->makeTreeForLcr($lcrDone7, $line, ['current_stage' => 'layer_7', 'require_layer_7' => true]);
        $this->recordScan($t6, 'layer_7', '2026-12-15 12:00:00');

        // 6. LCR all cancelled/cutoff -> NOT READY (0 active)
        $lcrAllExcl = $this->makeLcr(7);
        $this->makeTreeForLcr($lcrAllExcl, $line, ['status' => 'cancelled']);
        $tCut = $this->makeTreeForLcr($lcrAllExcl, $line, ['status' => 'historical_cutoff']);
        $cutoff = LostWaxHistoricalCutoff::create([
            'cutoff_number' => 'CUT-OB-1',
            'cutoff_date' => '2026-12-01',
            'reason' => 'Cutoff test',
            'total_trees' => 1,
            'total_quantity' => 20,
            'total_defect_qty' => 0,
            'total_usable_quantity' => 20,
            'status' => 'COMPLETED',
            'executed_by' => $this->admin->id,
            'executed_at' => now(),
        ]);
        LostWaxHistoricalCutoffTree::create([
            'lost_wax_historical_cutoff_id' => $cutoff->id,
            'lost_wax_tree_id' => $tCut->id,
            'active_tree_id' => $tCut->id,
            'barcode' => $tCut->barcode,
            'tree_number' => $tCut->tree_number,
            'production_code' => $plan->code,
            'quantity' => 20,
            'defect_quantity' => 0,
            'usable_quantity' => 20,
            'siap_cor_date_source' => 'manual',
            'cor_date_source' => 'manual',
            'recorded_at' => now(),
        ]);

        // 7. Unconfirmed LCR -> NOT READY
        $lcrDraft = $this->makeLcr(8, '2026-12-14', 'DRAFT');
        $t8 = $this->makeTreeForLcr($lcrDraft, $line, ['current_stage' => 'layer_6']);
        $this->recordScan($t8, 'layer_6', '2026-12-15 12:00:00');

        $evals = $this->readiness->evaluateReports([
            $lcrReady->id, $lcrL5->id, $lcrVoid->id, $lcrOven->id,
            $lcrReq7->id, $lcrDone7->id, $lcrAllExcl->id, $lcrDraft->id,
        ]);

        $this->assertTrue($evals[$lcrReady->id]['is_ready']);
        $this->assertSame(1, $evals[$lcrReady->id]['active_count']);
        $this->assertCount(2, $evals[$lcrReady->id]['excluded_items']);

        $this->assertTrue($evals[$lcrL5->id]['is_ready']);
        $this->assertFalse($evals[$lcrL5->id]['is_fully_ready']);
        $this->assertSame($t2b->barcode, $evals[$lcrL5->id]['blocking_items'][0]['barcode']);
        $this->assertSame('layer_5', $evals[$lcrL5->id]['blocking_items'][0]['current_stage']);

        $this->assertFalse($evals[$lcrVoid->id]['is_ready']);
        $this->assertFalse($evals[$lcrOven->id]['is_ready']);
        $this->assertFalse($evals[$lcrReq7->id]['is_ready']);
        $this->assertTrue($evals[$lcrDone7->id]['is_ready']);
        $this->assertFalse($evals[$lcrAllExcl->id]['is_ready']);
        $this->assertSame(0, $evals[$lcrAllExcl->id]['active_count']);
        $this->assertFalse($evals[$lcrDraft->id]['is_ready']);
    }

    public function test_calculations_categories_multi_allocation_anomaly_and_process_date(): void
    {
        $fitPlanA = $this->makePlan('FIT-A', 'FITTING_STAINLESS');
        $fitPlanB = $this->makePlan('FIT-B', 'FITTING_STAINLESS');
        $flSsPlan = $this->makePlan('FL-SS-1', 'FLANGE_STAINLESS');
        $flBesiPlan = $this->makePlan('FL-BESI-1', 'FLANGE_BESI');

        $lineFitA = $this->makeLine($fitPlanA);
        $lineFitB = $this->makeLine($fitPlanB);
        $lineFlSs = $this->makeLine($flSsPlan);
        $lineFlBesi = $this->makeLine($flBesiPlan);

        $lcr1 = $this->makeLcr(10, '2026-12-14');
        $lcr2 = $this->makeLcr(11, '2026-12-13');

        // Multi-allocation tree within FITTING (gross 30, defect 3 -> usable 27; allocated 10 and 20 -> 9 + 18 = 27, 1 tanjek!)
        $tMultiFit = $this->makeTreeForLcr($lcr1, $lineFitA, ['quantity' => 30, 'current_stage' => 'layer_6']);
        LostWaxTreeAllocation::create(['lost_wax_tree_id' => $tMultiFit->id, 'lost_wax_print_order_line_id' => $lineFitA->id, 'allocated_qty' => 10]);
        LostWaxTreeAllocation::create(['lost_wax_tree_id' => $tMultiFit->id, 'lost_wax_print_order_line_id' => $lineFitB->id, 'allocated_qty' => 20]);
        LostWaxTreeDefect::create(['lost_wax_tree_id' => $tMultiFit->id, 'stage' => 'layer_3', 'defect_qty' => 3, 'defect_reason' => 'Defect', 'recorded_by' => $this->admin->id]);
        $this->recordScan($tMultiFit, 'layer_6', '2026-12-15 23:00:00');

        // Cross-category anomaly tree (FITTING + FLANGE_STAINLESS) -> forced into FITTING, 1 tanjek, 20 PCS preserved
        $tAnomaly = $this->makeTreeForLcr($lcr1, $lineFitA, ['quantity' => 20, 'current_stage' => 'layer_6']);
        LostWaxTreeAllocation::create(['lost_wax_tree_id' => $tAnomaly->id, 'lost_wax_print_order_line_id' => $lineFitA->id, 'allocated_qty' => 12]);
        LostWaxTreeAllocation::create(['lost_wax_tree_id' => $tAnomaly->id, 'lost_wax_print_order_line_id' => $lineFlSs->id, 'allocated_qty' => 8]);
        // Latest valid scan at 01:00 on Dec 16; voided scan on Dec 17 must be ignored!
        $this->recordScan($tAnomaly, 'layer_6', '2026-12-16 01:00:00');
        $this->recordScan($tAnomaly, 'layer_6', '2026-12-17 09:00:00', true);

        // Flange SS & Flange Besi in LCR 2 (different entry_date)
        $tFlSs = $this->makeTreeForLcr($lcr2, $lineFlSs, ['quantity' => 16, 'current_stage' => 'layer_6']);
        $this->recordScan($tFlSs, 'layer_6', '2026-12-15 14:00:00');

        // Legacy family_code=6 fallback for FLANGE_BESI (plan with NULL scope)
        $legacyNullPlan = $this->makePlan('LEG-BESI', null);
        $lineLegNull = $this->makeLine($legacyNullPlan);
        $tFlBesi = $this->makeTreeForLcr($lcr2, $lineLegNull, ['quantity' => 12, 'family_code' => '6', 'current_stage' => 'layer_6']);
        $this->recordScan($tFlBesi, 'layer_6', '2026-12-15 15:00:00');

        $batch = $this->batchService->confirmBatch([$lcr1->id, $lcr2->id], $this->admin, 'Batch Uji 1', 'idem-calc-1');

        $this->assertStringStartsWith('RFO-', $batch->batch_number);
        $this->assertSame(4, $batch->total_tanjek); // 4 physical barcodes
        $this->assertSame(75, $batch->total_pcs); // 27 + 20 + 16 + 12
        $this->assertSame(2, $batch->fitting_tanjek);
        $this->assertSame(47, $batch->fitting_pcs);
        $this->assertSame(1, $batch->flange_ss_tanjek);
        $this->assertSame(16, $batch->flange_ss_pcs);
        $this->assertSame(1, $batch->flange_besi_tanjek);
        $this->assertSame(12, $batch->flange_besi_pcs);

        // Process date: LCR 1 is 2026-12-16 (01:00 scan, ignoring voided Dec 17), LCR 2 is 2026-12-15
        $this->assertSame('2026-12-16', $batch->process_date->toDateString());
        $reportsById = $batch->reports->keyBy('lcr_report_id');
        $this->assertSame('2026-12-16', $reportsById[$lcr1->id]->process_date_snapshot->toDateString());
        $this->assertSame('2026-12-15', $reportsById[$lcr2->id]->process_date_snapshot->toDateString());

        // Verify anomaly rows forced into FITTING & tanjek_count = 1 + 0
        $anomalyItems = $batch->items->where('lost_wax_tree_id', $tAnomaly->id)->values();
        $this->assertCount(2, $anomalyItems);
        $this->assertTrue($anomalyItems->every(fn ($it) => $it->category === LostWaxOvenBatchItem::CATEGORY_FITTING && $it->is_category_anomaly));
        $this->assertSame(1, $anomalyItems->sum('tanjek_count'));
        $this->assertSame(20, $anomalyItems->sum('total_pcs'));
    }

    public function test_confirmation_rollback_idempotency_cancellation_and_snapshot_immutability(): void
    {
        $plan = $this->makePlan('CODE-IMM-1', 'FLANGE_STAINLESS');
        $line = $this->makeLine($plan);

        $lcrGood = $this->makeLcr(20, '2026-12-14');
        $tGood = $this->makeTreeForLcr($lcrGood, $line, ['quantity' => 24, 'current_stage' => 'layer_6']);
        $this->recordScan($tGood, 'layer_6', '2026-12-15 10:00:00');

        $lcrBad = $this->makeLcr(21, '2026-12-14');
        $this->makeTreeForLcr($lcrBad, $line, ['quantity' => 24, 'current_stage' => 'layer_4']);

        // 1. Mixed ready + not-ready must rollback entire transaction
        try {
            $this->batchService->confirmBatch([$lcrGood->id, $lcrBad->id], $this->admin, null, 'idem-rollback-1');
            $this->fail('Expected InvalidArgumentException when one LCR is not ready.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(0, LostWaxOvenBatch::count());
            $this->assertSame(0, LostWaxOvenBatchReport::count());
            $this->assertSame(0, LostWaxOvenBatchItem::count());
        }

        // 2. Confirm valid LCR with idempotency
        $batch = $this->batchService->confirmBatch([$lcrGood->id], $this->admin, 'Catatan A', 'idem-ok-1');
        $replay = $this->batchService->confirmBatch([$lcrGood->id], $this->admin, 'Catatan A', 'idem-ok-1');
        $this->assertSame($batch->id, $replay->id);
        $this->assertSame(1, LostWaxOvenBatch::count());

        // Different payload with same idempotency key must be rejected
        $this->expectExceptionOnceAndAssert(function () use ($lcrGood) {
            $this->batchService->confirmBatch([$lcrGood->id], $this->admin, 'Catatan B', 'idem-ok-1');
        }, InvalidArgumentException::class);

        // 3. Cannot reuse claimed LCR in another active batch
        $this->expectExceptionOnceAndAssert(function () use ($lcrGood) {
            $this->batchService->confirmBatch([$lcrGood->id], $this->admin, null, 'idem-dup-claim');
        }, InvalidArgumentException::class);

        // 4. Snapshot immutability: mutating source plan/tree/scan does NOT alter confirmed snapshot
        $plan->update(['item_name' => 'MUTATED NAME', 'code' => 'MUTATED-CODE']);
        $tGood->update(['current_stage' => 'oven']);
        $batch->refresh();
        $this->assertSame('Item CODE-IMM-1', $batch->items->first()->item_name_snapshot);
        $this->assertSame('CODE-IMM-1', $batch->items->first()->production_code_snapshot);

        // Direct model update/delete on snapshot throws LogicException
        $this->expectExceptionOnceAndAssert(fn () => $batch->update(['notes' => 'Hacked']), LogicException::class);
        $this->expectExceptionOnceAndAssert(fn () => $batch->items->first()->update(['total_pcs' => 999]), LogicException::class);
        $this->expectExceptionOnceAndAssert(fn () => $batch->delete(), LogicException::class);

        // 5. Cancel batch keeps history & releases LCR for a new batch
        $tGood->update(['current_stage' => 'layer_6']);
        $cancelled = $this->batchService->cancelBatch($batch, $this->admin, 'Salah pilih rak');
        $this->assertSame(LostWaxOvenBatch::STATUS_CANCELLED, $cancelled->status);
        $this->assertNull($cancelled->reports->first()->active_lcr_report_id);
        $this->assertCount(1, $cancelled->items);

        $newBatch = $this->batchService->confirmBatch([$lcrGood->id], $this->admin, 'Re-batch', 'idem-rebatch-1');
        $this->assertNotSame($batch->id, $newBatch->id);
        $this->assertSame(2, LostWaxOvenBatch::count());
    }

    private function expectExceptionOnceAndAssert(callable $fn, string $exceptionClass): void
    {
        try {
            $fn();
            $this->fail("Expected {$exceptionClass} was not thrown.");
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exceptionClass, $e);
        }
    }
}
