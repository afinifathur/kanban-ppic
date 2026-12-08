<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LayerControlReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class LostWaxLayerControlReportPhase2Test extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $operator;

    private LostWaxCoatingRack $rack;

    private ProductionPlan $fittingPlan;

    private ProductionPlan $flangePlan;

    private LostWaxPrintOrderLine $fittingLine;

    private LostWaxPrintOrderLine $flangeLine;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => 'Admin PPIC']);
        $this->operator = User::factory()->create(['name' => 'Operator Budi']);
        $this->rack = LostWaxCoatingRack::create(['rack_number' => 5, 'label' => 'RAK-05', 'status' => 'active']);

        $this->fittingPlan = ProductionPlan::create([
            'po_number' => 'PO-LCR-FIT',
            'code' => 'FIT-001',
            'item_code' => 'ITEM-FIT-1',
            'item_name' => 'Elbow SS',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->flangePlan = ProductionPlan::create([
            'po_number' => 'PO-LCR-FLG',
            'code' => 'FLG-001',
            'item_code' => 'ITEM-FLG-1',
            'item_name' => 'Flange SS',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 2.0,
            'product_scope' => 'FLANGE_STAINLESS',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-LCR',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->user->id,
        ]);

        $this->fittingLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $this->fittingPlan->id,
            'code' => 'FIT-001',
            'item_name' => 'Elbow SS',
            'aisi' => '304',
            'size' => '1"',
            'qty_ordered' => 50,
        ]);
        $this->flangeLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $this->flangePlan->id,
            'code' => 'FLG-001',
            'item_name' => 'Flange SS',
            'aisi' => '316',
            'size' => '2"',
            'qty_ordered' => 50,
        ]);
    }

    private function makeTree(LostWaxPrintOrderLine $line, int $qty = 20, ?int $rackId = null): LostWaxTree
    {
        $n = $this->seq++;

        return LostWaxTree::create([
            'barcode' => "TR-LCR-{$n}",
            'tree_number' => $n,
            'quantity' => $qty,
            'lost_wax_print_order_line_id' => $line->id,
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'daily_sequence' => $n,
            'rack_id' => $rackId ?? $this->rack->id,
            'status' => 'active',
        ]);
    }

    public function test_confirm_report_creates_header_items_seven_layers_and_historical_defect_quantities(): void
    {
        $tree = $this->makeTree($this->fittingLine, 20);

        // Layer 1 valid scan
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);

        // Layer 2 valid scan + voided Layer 3 scan (must be excluded)
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_2',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 12:00:00',
        ]);
        $voidedL3 = LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_3',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 14:00:00',
        ]);
        LostWaxScanEventVoid::create([
            'scan_event_id' => $voidedL3->id,
            'voided_by' => $this->user->id,
            'voided_at' => '2026-12-08 14:05:00',
            'void_reason' => 'Wrong scan',
        ]);

        // Active defect at layer_2 (2 pcs), layer_5 (3 pcs), post_siap_cor (1 pc), plus voided defect at layer_1 (5 pcs - excluded)
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tree->id,
            'stage' => 'layer_2',
            'defect_qty' => 2,
            'defect_reason' => 'Retak L2',
            'recorded_by' => $this->user->id,
            'occurred_at' => '2026-12-08 12:10:00',
        ]);
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tree->id,
            'stage' => 'layer_5',
            'defect_qty' => 3,
            'defect_reason' => 'Pecah L5',
            'recorded_by' => $this->user->id,
            'occurred_at' => '2026-12-09 09:00:00',
        ]);
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tree->id,
            'stage' => 'oven',
            'defect_context' => LostWaxTreeDefect::CONTEXT_POST_SIAP_COR,
            'defect_qty' => 1,
            'defect_reason' => 'Pasca Siap Cor',
            'recorded_by' => $this->user->id,
            'occurred_at' => '2026-12-10 09:00:00',
        ]);
        $voidedDefect = LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tree->id,
            'stage' => 'layer_1',
            'defect_qty' => 5,
            'defect_reason' => 'Salah input',
            'recorded_by' => $this->user->id,
            'occurred_at' => '2026-12-08 08:10:00',
        ]);
        $voidedDefect->update([
            'voided_at' => '2026-12-08 08:15:00',
            'voided_by' => $this->user->id,
            'void_reason' => 'Batal',
        ]);

        $service = app(LayerControlReportService::class);
        $report = $service->confirmReport($this->rack->id, '2026-12-08', [$tree->id], $this->user, 'idem-key-1');

        $this->assertInstanceOf(LostWaxLayerControlReport::class, $report);
        $this->assertSame('LCR-20261208-0001', $report->report_number);
        $this->assertSame(1, $report->total_tanjek);
        $this->assertSame(20, $report->total_pcs);
        $this->assertSame(1, $report->fitting_tanjek);
        $this->assertSame(20, $report->fitting_pcs);
        $this->assertSame(0, $report->flange_tanjek);
        $this->assertSame(0, $report->flange_pcs);

        $item = $report->items->first();
        $this->assertSame(20, $item->original_qty);
        $this->assertSame(6, $item->total_defect_qty);
        $this->assertSame(20, $item->isi_qty);
        // Historical remaining quantities: L1=20, L2..L4=18, L5..L7=15
        $this->assertSame(20, $item->layer_1_qty);
        $this->assertSame(18, $item->layer_2_qty);
        $this->assertSame(18, $item->layer_4_qty);
        $this->assertSame(15, $item->layer_5_qty);
        $this->assertSame(15, $item->layer_7_qty);

        // Seven layer records created; L1 & L2 populated, L3 (voided) blank
        $this->assertCount(7, $report->layers);
        $l1 = $report->layers->firstWhere('layer_number', 1);
        $l2 = $report->layers->firstWhere('layer_number', 2);
        $l3 = $report->layers->firstWhere('layer_number', 3);
        $this->assertSame('Operator Budi', $l1->operator_name_snapshot);
        $this->assertSame('Operator Budi', $l2->operator_name_snapshot);
        $this->assertNull($l3->scan_date);
        $this->assertNull($l3->operator_name_snapshot);

        // Idempotent duplicate confirmation returns same report
        $dup = $service->confirmReport($this->rack->id, '2026-12-08', [$tree->id], $this->user, 'idem-key-1');
        $this->assertSame($report->id, $dup->id);

        // Immutability check
        $this->expectException(LogicException::class);
        $item->update(['isi_qty' => 999]);
    }

    public function test_multi_allocation_does_not_duplicate_tanjek_and_preserves_allocations(): void
    {
        $tree = $this->makeTree($this->fittingLine, 20);
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $tree->id,
            'lost_wax_print_order_line_id' => $this->fittingLine->id,
            'allocated_qty' => 12,
        ]);
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $tree->id,
            'lost_wax_print_order_line_id' => $this->flangeLine->id,
            'allocated_qty' => 8,
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);

        $report = app(LayerControlReportService::class)
            ->confirmReport($this->rack->id, '2026-12-08', [$tree->id], $this->user);

        $this->assertCount(1, $report->items);
        $this->assertSame(1, $report->total_tanjek);
        $this->assertSame(20, $report->total_pcs);
        $this->assertSame(12, $report->fitting_pcs);
        $this->assertSame(8, $report->flange_pcs);

        $item = $report->items->first();
        $this->assertSame('MIXED', $item->product_category);
        $this->assertSame('FIT-001, FLG-001', $item->production_code_snapshot);
        $this->assertCount(2, $item->allocations_snapshot);
        $this->assertSame(12, $item->allocations_snapshot[0]['allocated_qty']);
        $this->assertSame('FITTING', $item->allocations_snapshot[0]['product_category']);
        $this->assertSame(8, $item->allocations_snapshot[1]['allocated_qty']);
        $this->assertSame('FLANGE', $item->allocations_snapshot[1]['product_category']);
    }

    public function test_unclassifiable_allocation_is_rejected(): void
    {
        $unknownPlan = ProductionPlan::create([
            'po_number' => 'PO-UNK-1',
            'code' => 'UNK-001',
            'item_code' => 'ITEM-UNK',
            'item_name' => 'Unknown Item',
            'qty_planned' => 10,
            'qty_remaining' => 10,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => null,
        ]);
        $po = LostWaxPrintOrder::first();
        $unknownLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $unknownPlan->id,
            'code' => 'UNK-001',
            'item_name' => 'Unknown Item',
            'qty_ordered' => 10,
        ]);
        $tree = LostWaxTree::create([
            'barcode' => 'TR-UNK-1',
            'tree_number' => 99,
            'quantity' => 10,
            'lost_wax_print_order_line_id' => $unknownLine->id,
            'production_date' => '2026-12-08',
            'family_code' => '99',
            'daily_sequence' => 99,
            'rack_id' => $this->rack->id,
            'status' => 'active',
        ]);
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(LayerControlReportService::class)
            ->confirmReport($this->rack->id, '2026-12-08', [$tree->id], $this->user);
    }

    public function test_duplicate_tree_and_atomic_rejection_when_one_tree_is_invalid(): void
    {
        $validTree = $this->makeTree($this->fittingLine, 10);
        $invalidTree = $this->makeTree($this->flangeLine, 10); // no Layer 1 scan

        LostWaxScanEvent::create([
            'tree_id' => $validTree->id,
            'barcode' => $validTree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);

        $service = app(LayerControlReportService::class);

        // Atomic failure when one tree lacks Layer 1
        try {
            $service->confirmReport($this->rack->id, '2026-12-08', [$validTree->id, $invalidTree->id], $this->user);
            $this->fail('Expected InvalidArgumentException for missing Layer 1');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString($invalidTree->barcode, $e->getMessage());
        }
        $this->assertSame(0, LostWaxLayerControlReport::count());
        $this->assertSame(0, LostWaxLayerControlReportItem::count());

        // Confirm validTree alone
        $service->confirmReport($this->rack->id, '2026-12-08', [$validTree->id], $this->user);

        // Duplicate tree inclusion must be rejected
        $this->expectException(InvalidArgumentException::class);
        $service->confirmReport($this->rack->id, '2026-12-08', [$validTree->id], $this->user);
    }
}
