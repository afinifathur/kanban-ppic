<?php

namespace Tests\Feature\LostWax;

use App\Http\Controllers\LostWax\ProductionStatusController;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxHistoricalCutoff;
use App\Models\LostWaxHistoricalCutoffTree;
use App\Models\LostWaxItemReference;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\LostWaxTreeDefect;
use App\Models\LostWaxWorkOrder;
use App\Models\LostWaxWorkOrderPlan;
use App\Models\LostWaxWorkOrderWip;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\ProductionStatusQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductionStatusSqlParityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'ppic']);
        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $adminRole->givePermissionTo($perm);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_sql_service_matches_controller_across_legacy_plans_allocations_defects_scans_cor_and_cutoff(): void
    {
        // 1. Legacy Work Order with active tree, cancelled tree, defect, and siap_cor scan
        $itemRef = LostWaxItemReference::create([
            'master_item_key' => 'KEY-LEG-1',
            'item_code_snapshot' => 'ITEM-LEG-1',
            'item_name_snapshot' => 'Legacy Elbow 90',
            'aisi_snapshot' => '304',
        ]);

        $wo = LostWaxWorkOrder::create([
            'et_code' => 'LWO-001',
            'po_number' => 'PO-LEG-01',
            'customer_name' => 'CUST-LEG',
            'item_reference_id' => $itemRef->id,
            'po_quantity' => 50,
            'net_requirement_quantity' => 50,
            'family_code' => '1',
            'status' => 'active',
        ]);

        LostWaxWorkOrderPlan::create([
            'work_order_id' => $wo->id,
            'wave_number' => 1,
            'plan_type' => 'initial',
            'planned_quantity' => 60,
        ]);

        LostWaxWorkOrderWip::create([
            'work_order_id' => $wo->id,
            'stage' => 'moulding',
            'quantity' => 55,
        ]);

        LostWaxWorkOrderWip::create([
            'work_order_id' => $wo->id,
            'stage' => 'assembly',
            'quantity' => 50,
        ]);

        $woActiveTree = LostWaxTree::create([
            'work_order_id' => $wo->id,
            'tree_number' => 1,
            'daily_sequence' => 1,
            'barcode' => '1000000001',
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'quantity' => 30,
            'status' => 'generated',
            'current_stage' => 'oven',
        ]);

        LostWaxTree::create([
            'work_order_id' => $wo->id,
            'tree_number' => 2,
            'daily_sequence' => 2,
            'barcode' => '1000000002',
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'quantity' => 10,
            'status' => 'cancelled',
            'current_stage' => 'layer_1',
        ]);

        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $woActiveTree->id,
            'stage' => 'oven',
            'defect_context' => LostWaxTreeDefect::CONTEXT_PRE_SIAP_COR,
            'defect_qty' => 2,
            'defect_reason' => 'Crack',
            'recorded_by' => $this->admin->id,
        ]);

        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $woActiveTree->id,
            'stage' => 'oven',
            'defect_context' => LostWaxTreeDefect::CONTEXT_POST_SIAP_COR,
            'defect_qty' => 3,
            'defect_reason' => 'Post crack',
            'recorded_by' => $this->admin->id,
        ]);

        // Voided defect must be ignored
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $woActiveTree->id,
            'stage' => 'layer_2',
            'defect_qty' => 9,
            'defect_reason' => 'Voided',
            'recorded_by' => $this->admin->id,
            'voided_at' => now(),
        ]);

        // 2. New Flow ProductionPlan with multiple lines, CANCELLED PO, and shared tree allocations (no double counting)
        $planMulti = ProductionPlan::create([
            'po_number' => 'PO-NEW-01',
            'code' => 'PLAN-MULTI-01',
            'item_code' => 'ITEM-M1',
            'item_name' => 'Tee Stainless 1"',
            'aisi' => '316',
            'size' => '1"',
            'customer' => 'CUST-A',
            'po_quantity' => 40,
            'qty_planned' => 50,
            'qty_remaining' => 10,
            'line_number' => 1,
            'weight' => 1.5,
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $issuedPo = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-ISSUED-01',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);

        $cancelledPo = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-CANCEL-01',
            'scheduled_date' => '2026-12-08',
            'status' => 'CANCELLED',
            'created_by' => $this->admin->id,
        ]);

        $line1 = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $issuedPo->id,
            'production_plan_id' => $planMulti->id,
            'code' => 'PLAN-MULTI-01',
            'item_name' => 'Tee Stainless 1"',
            'qty_ordered' => 30,
            'qty_executed_good' => 28,
            'qty_executed_defect' => 2,
        ]);

        $line2 = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $issuedPo->id,
            'production_plan_id' => $planMulti->id,
            'code' => 'PLAN-MULTI-01',
            'item_name' => 'Tee Stainless 1"',
            'qty_ordered' => 20,
            'qty_actual_good' => 18,
            'qty_actual_defect' => 1,
            'qty_excess_closed' => 1,
        ]);

        // Cancelled line must be ignored completely
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $cancelledPo->id,
            'production_plan_id' => $planMulti->id,
            'code' => 'PLAN-MULTI-01',
            'item_name' => 'Tee Stainless 1"',
            'qty_ordered' => 100,
            'qty_executed_good' => 100,
        ]);

        // Shared tree: directly linked to line1 AND allocated to both line1 & line2 -> MUST count once!
        $sharedTree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line1->id,
            'tree_number' => 1,
            'daily_sequence' => 3,
            'barcode' => '2000000001',
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'quantity' => 25,
            'status' => 'generated',
            'current_stage' => 'siap_cor',
        ]);

        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $sharedTree->id,
            'lost_wax_print_order_line_id' => $line1->id,
            'allocated_qty' => 15,
        ]);

        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $sharedTree->id,
            'lost_wax_print_order_line_id' => $line2->id,
            'allocated_qty' => 10,
        ]);

        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $sharedTree->id,
            'stage' => 'layer_3',
            'defect_qty' => 2,
            'defect_reason' => 'Layer chip',
            'recorded_by' => $this->admin->id,
        ]);

        // Two siap_cor scans: older valid, newer voided -> older valid must win
        LostWaxScanEvent::create([
            'tree_id' => $sharedTree->id,
            'barcode' => $sharedTree->barcode,
            'stage' => 'siap_cor',
            'result' => 'success',
            'scanned_qty' => 23,
            'scanned_at' => now()->subHours(2),
            'operator_id' => $this->admin->id,
        ]);

        $voidedScan = LostWaxScanEvent::create([
            'tree_id' => $sharedTree->id,
            'barcode' => $sharedTree->barcode,
            'stage' => 'siap_cor',
            'result' => 'success',
            'scanned_qty' => 99,
            'scanned_at' => now()->subHour(),
            'operator_id' => $this->admin->id,
        ]);

        LostWaxScanEventVoid::create([
            'scan_event_id' => $voidedScan->id,
            'voided_by' => $this->admin->id,
            'voided_at' => now(),
            'void_reason' => 'Duplicate',
        ]);

        // 3. Completed (COR VERIFIED) Plan
        $planCompleted = ProductionPlan::create([
            'po_number' => 'PO-COMP-01',
            'code' => 'PLAN-COMP-01',
            'item_code' => 'ITEM-C1',
            'item_name' => 'Flange Besi',
            'aisi' => 'FCD45',
            'size' => '2"',
            'customer' => 'CUST-B',
            'po_quantity' => 20,
            'qty_planned' => 20,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 2.0,
            'product_scope' => 'FLANGE_BESI',
        ]);

        $compLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $issuedPo->id,
            'production_plan_id' => $planCompleted->id,
            'code' => 'PLAN-COMP-01',
            'item_name' => 'Flange Besi',
            'qty_ordered' => 20,
            'qty_executed_good' => 20,
        ]);

        $corTree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $compLine->id,
            'tree_number' => 1,
            'daily_sequence' => 4,
            'barcode' => '3000000001',
            'production_date' => '2026-12-08',
            'family_code' => '6',
            'quantity' => 20,
            'status' => 'completed',
            'current_stage' => 'oven',
        ]);

        $castingResult = LostWaxCastingResult::create([
            'heat_number' => 'A408122601',
            'active_heat_number' => 'A408122601',
            'cast_date' => '2026-12-08',
            'status' => 'COMPLETED',
            'recorded_by' => $this->admin->id,
        ]);

        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $castingResult->id,
            'lost_wax_tree_id' => $corTree->id,
            'active_tree_id' => $corTree->id,
            'barcode' => $corTree->barcode,
            'production_code' => 'PLAN-COMP-01',
            'quantity_pcs' => 20,
            'gross_pcs' => 20,
            'defect_pcs' => 0,
            'status' => 'ACTIVE',
        ]);

        // 4. Historical Cutoff Plan
        $planCutoff = ProductionPlan::create([
            'po_number' => 'PO-CUT-01',
            'code' => 'PLAN-CUT-01',
            'item_code' => 'ITEM-CUT',
            'item_name' => 'Flange SS',
            'aisi' => '304',
            'customer' => 'CUST-C',
            'po_quantity' => 10,
            'qty_planned' => 10,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => 'FLANGE_STAINLESS',
        ]);

        $cutLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $issuedPo->id,
            'production_plan_id' => $planCutoff->id,
            'code' => 'PLAN-CUT-01',
            'item_name' => 'Flange SS',
            'qty_ordered' => 10,
            'qty_executed_good' => 10,
        ]);

        $cutTree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $cutLine->id,
            'tree_number' => 1,
            'daily_sequence' => 5,
            'barcode' => '4000000001',
            'production_date' => '2026-12-08',
            'family_code' => '3',
            'quantity' => 10,
            'status' => 'historical_cutoff',
            'current_stage' => 'layer_2',
        ]);

        $cutoff = LostWaxHistoricalCutoff::create([
            'cutoff_number' => 'CUT-001',
            'cutoff_date' => '2026-12-01',
            'reason' => 'Initial migration cutoff',
            'total_trees' => 1,
            'total_quantity' => 10,
            'total_defect_quantity' => 0,
            'total_usable_quantity' => 10,
            'status' => 'COMPLETED',
            'executed_by' => $this->admin->id,
            'executed_at' => now(),
        ]);

        LostWaxHistoricalCutoffTree::create([
            'lost_wax_historical_cutoff_id' => $cutoff->id,
            'lost_wax_tree_id' => $cutTree->id,
            'active_tree_id' => $cutTree->id,
            'barcode' => $cutTree->barcode,
            'tree_number' => 1,
            'lost_wax_print_order_line_id' => $cutLine->id,
            'production_code' => 'PLAN-CUT-01',
            'quantity' => 10,
            'defect_quantity' => 0,
            'usable_quantity' => 10,
            'siap_cor_date_source' => 'manual',
            'cor_date_source' => 'manual',
            'recorded_at' => now(),
        ]);

        // Compare full parity between Controller & QueryService
        $controller = app(ProductionStatusController::class);
        $oldMethod = new ReflectionMethod($controller, 'getAggregatedRows');
        $oldMethod->setAccessible(true);

        $service = app(ProductionStatusQueryService::class);

        foreach (['all', 'active', 'completed'] as $tab) {
            $oldRows = $oldMethod->invoke($controller, '', $tab, [], [], [], []);
            $newRows = $service->getAggregatedRows('', $tab, [], [], [], []);
            $this->assertSame($oldRows, $newRows, "Parity mismatch for filter={$tab}");
        }

        // Verify anti-double-counting explicitly on PLAN-MULTI-01
        $allNew = collect($service->getAggregatedRows('', 'all'))->keyBy('code');
        $multiRow = $allNew->get('PLAN-MULTI-01');
        $this->assertNotNull($multiRow);
        $this->assertSame(1, $multiRow['tree_count']);
        $this->assertSame(25, $multiRow['assembly_qty']);
        $this->assertSame(23, $multiRow['siap_cor_qty']);
        $this->assertSame(23, $multiRow['siap_cor_historical_qty']); // 25 gross - 2 pre_siap_cor (layer_3) defect
        $this->assertSame(23, $multiRow['siap_cor_scanned_qty']);
        $this->assertSame(2, $multiRow['r_layer_3']);
        $this->assertSame(20, $multiRow['ctk_display']); // 46 print_good - 25 gross - 1 excess_closed

        // Verify search & filters parity
        $this->assertSame(
            $oldMethod->invoke($controller, 'Stainless', 'all', [], [], [], []),
            $service->getAggregatedRows('Stainless', 'all', [], [], [], [])
        );
        $this->assertSame(
            $oldMethod->invoke($controller, '', 'all', ['PLAN-MULTI-01'], ['CUST-A'], ['PO-NEW-01'], ['316']),
            $service->getAggregatedRows('', 'all', ['PLAN-MULTI-01'], ['CUST-A'], ['PO-NEW-01'], ['316'])
        );

        // Verify RBAC product_scope parity for PPIC user
        $ppicUser = User::factory()->create(['product_scope' => 'FITTING_STAINLESS']);
        $ppicUser->assignRole('ppic');
        $this->actingAs($ppicUser);

        $oldScoped = $oldMethod->invoke($controller, '', 'all', [], [], [], []);
        $newScoped = $service->getAggregatedRows('', 'all', [], [], [], []);
        $this->assertSame($oldScoped, $newScoped);
        $this->assertCount(2, $newScoped); // LWO-001 (family_code=1) + PLAN-MULTI-01 (FITTING_STAINLESS)
    }
}
