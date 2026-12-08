<?php

namespace Tests\Feature;

use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWaxProductionReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxProductionReportExpansionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::firstOrCreate(['name' => 'admin']);
        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $role->givePermissionTo($perm);
    }

    public function test_oven_siap_cor_and_cor_appear_with_correct_dates_and_anti_double_counting(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $plan = ProductionPlan::create([
            'po_number' => 'PO-LW-EXP-1',
            'code' => 'LW-EXP-1',
            'item_code' => 'ITEM-LW-EXP-1',
            'item_name' => 'Elbow 90',
            'customer' => 'CUST-A',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 2.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-1',
            'scheduled_date' => '2026-12-01',
            'status' => 'ISSUED',
            'created_by' => $user->id,
        ]);

        $printLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => 'LW-EXP-1',
            'item_name' => 'Elbow 90',
            'qty_ordered' => 50,
        ]);

        $tree = LostWaxTree::create([
            'barcode' => 'TR-EXP-1',
            'tree_number' => 1,
            'quantity' => 20, // current tree qty (different from scanned_qty)
            'lost_wax_print_order_line_id' => $printLine->id,
            'production_date' => '2026-12-01',
            'family_code' => '1',
            'daily_sequence' => 1,
            'current_stage' => 'siap_cor',
            'status' => 'active',
        ]);

        // 1. OVEN on 2026-12-06
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => 'TR-EXP-1',
            'stage' => 'oven',
            'result' => 'success',
            'scanned_qty' => 18,
            'operator_id' => $user->id,
            'scanned_at' => '2026-12-06 10:00:00',
        ]);

        // 2. SIAP COR on 2026-12-07 (valid, scanned_qty = 18)
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => 'TR-EXP-1',
            'stage' => 'siap_cor',
            'result' => 'success',
            'scanned_qty' => 18,
            'operator_id' => $user->id,
            'scanned_at' => '2026-12-07 11:00:00',
        ]);

        // Duplicate siap_cor scan on same tree (must not double count)
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => 'TR-EXP-1',
            'stage' => 'siap_cor',
            'result' => 'success',
            'scanned_qty' => 18,
            'operator_id' => $user->id,
            'scanned_at' => '2026-12-07 11:05:00',
        ]);

        // Voided siap_cor scan (must be excluded)
        $voidedEvent = LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => 'TR-EXP-1',
            'stage' => 'siap_cor',
            'result' => 'success',
            'scanned_qty' => 99,
            'operator_id' => $user->id,
            'scanned_at' => '2026-12-07 11:10:00',
        ]);
        LostWaxScanEventVoid::create([
            'scan_event_id' => $voidedEvent->id,
            'voided_by' => $user->id,
            'voided_at' => '2026-12-07 11:15:00',
            'void_reason' => 'Test void',
        ]);

        // Cancelled tree siap_cor (must be excluded)
        $cancelledTree = LostWaxTree::create([
            'barcode' => 'TR-EXP-CANCEL',
            'tree_number' => 2,
            'quantity' => 10,
            'lost_wax_print_order_line_id' => $printLine->id,
            'production_date' => '2026-12-01',
            'family_code' => '1',
            'daily_sequence' => 2,
            'current_stage' => 'siap_cor',
            'status' => 'cancelled',
        ]);
        LostWaxScanEvent::create([
            'tree_id' => $cancelledTree->id,
            'barcode' => 'TR-EXP-CANCEL',
            'stage' => 'siap_cor',
            'result' => 'success',
            'scanned_qty' => 10,
            'operator_id' => $user->id,
            'scanned_at' => '2026-12-07 12:00:00',
        ]);

        // 3. COR on 2026-12-08 (COMPLETED: 15 good, 3 NG, weight = 15 * 2.0 = 30.0)
        $corCompleted = LostWaxCastingResult::create([
            'heat_number' => 'H-EXP-1',
            'cast_date' => '2026-12-08',
            'status' => 'COMPLETED',
            'recorded_by' => $user->id,
        ]);
        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $corCompleted->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => 'TR-EXP-1',
            'production_code' => 'LW-EXP-1',
            'customer' => 'CUST-A',
            'item_name' => 'Elbow 90',
            'quantity_pcs' => 15,
            'gross_pcs' => 18,
            'defect_pcs' => 3,
        ]);

        // Cancelled COR header (must be excluded)
        $corCancelled = LostWaxCastingResult::create([
            'heat_number' => 'H-EXP-CANCEL',
            'cast_date' => '2026-12-08',
            'status' => 'CANCELLED',
            'recorded_by' => $user->id,
        ]);
        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $corCancelled->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => 'TR-EXP-1',
            'production_code' => 'LW-EXP-1',
            'quantity_pcs' => 50,
            'gross_pcs' => 50,
            'defect_pcs' => 0,
        ]);

        $service = app(LostWaxProductionReportService::class);
        $result = $service->getProductionDataset([
            'date_from' => '2026-12-06',
            'date_to' => '2026-12-08',
            'stage' => 'all',
        ], $user);

        $items = $result['items'];
        $oven = $items->firstWhere('stage', 'oven');
        $siapCor = $items->firstWhere('stage', 'siap_cor');
        $cor = $items->firstWhere('stage', 'cor');

        $this->assertNotNull($oven);
        $this->assertNotNull($siapCor);
        $this->assertNotNull($cor);

        // SIAP COR uses scanned_qty (18), not tree.quantity (20), and no duplicate/void/cancelled
        $this->assertSame(18, $siapCor['qty_processed']);
        $this->assertSame(36.0, (float) $siapCor['total_weight']);

        // COR uses COMPLETED only: 15 good, 3 NG, 30.0 kg
        $this->assertSame(15, $cor['qty_processed']);
        $this->assertSame(3, $cor['qty_defect']);
        $this->assertSame(30.0, (float) $cor['total_weight']);

        // Date filter isolation: querying only 2026-12-08 returns COR only
        $corOnly = $service->getProductionDataset([
            'date_from' => '2026-12-08',
            'date_to' => '2026-12-08',
            'stage' => 'all',
        ], $user);
        $this->assertCount(1, $corOnly['items']);
        $this->assertSame('cor', $corOnly['items']->first()['stage']);

        // HTTP route & Excel export
        $this->actingAs($user)
            ->get('/lost-wax/report/production?date_from=2026-12-06&date_to=2026-12-08')
            ->assertOk()
            ->assertSee('Siap Cor')
            ->assertSee('Cor');
    }

    public function test_cor_with_multi_allocation_tree_does_not_double_count(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $plan = ProductionPlan::create([
            'po_number' => 'PO-MA-1',
            'code' => 'MA-001',
            'item_code' => 'ITEM-MA-1',
            'item_name' => 'Tee MA',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 1.5,
        ]);
        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-MA',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $user->id,
        ]);
        $printLine1 = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => 'MA-001',
            'item_name' => 'Tee MA',
            'qty_ordered' => 20,
        ]);
        $printLine2 = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => 'MA-002',
            'item_name' => 'Tee MA',
            'qty_ordered' => 20,
        ]);

        $tree = LostWaxTree::create([
            'barcode' => 'TR-MA-1',
            'tree_number' => 1,
            'quantity' => 20,
            'lost_wax_print_order_line_id' => $printLine1->id,
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'daily_sequence' => 1,
            'current_stage' => 'oven',
            'status' => 'active',
        ]);

        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $tree->id,
            'lost_wax_print_order_line_id' => $printLine1->id,
            'allocated_qty' => 10,
        ]);
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $tree->id,
            'lost_wax_print_order_line_id' => $printLine2->id,
            'allocated_qty' => 10,
        ]);

        $cor = LostWaxCastingResult::create([
            'heat_number' => 'H-MA-1',
            'cast_date' => '2026-12-08',
            'status' => 'COMPLETED',
            'recorded_by' => $user->id,
        ]);
        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $cor->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => 'TR-MA-1',
            'production_code' => 'MA-001',
            'quantity_pcs' => 10,
            'gross_pcs' => 10,
            'defect_pcs' => 0,
        ]);

        $result = app(LostWaxProductionReportService::class)->getProductionDataset([
            'date_from' => '2026-12-08',
            'date_to' => '2026-12-08',
            'stage' => 'cor',
        ], $user);

        $this->assertCount(1, $result['items']);
        $this->assertSame(10, $result['items']->first()['qty_processed']);
        $this->assertSame(15.0, (float) $result['items']->first()['total_weight']);
    }
}
