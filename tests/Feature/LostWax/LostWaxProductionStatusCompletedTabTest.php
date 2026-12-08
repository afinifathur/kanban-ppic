<?php

namespace Tests\Feature\LostWax;

use App\Http\Controllers\LostWax\ProductionStatusController;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxProductionStatusCompletedTabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::firstOrCreate(['name' => 'admin']);
        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $role->givePermissionTo($perm);
    }

    public function test_is_completed_status_helper_matches_expected_statuses(): void
    {
        $this->assertTrue(ProductionStatusController::isCompletedStatus('COMPLETED (COR VERIFIED)'));
        $this->assertTrue(ProductionStatusController::isCompletedStatus('COMPLETED (HISTORICAL CUTOFF)'));
        $this->assertTrue(ProductionStatusController::isCompletedStatus('CLOSED (MANUAL)'));
        $this->assertFalse(ProductionStatusController::isCompletedStatus('ACTIVE'));
    }

    public function test_completed_tab_shows_cor_verified_and_excludes_active(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $completedPlan = ProductionPlan::create([
            'po_number' => 'PO-LW-COMP-1',
            'code' => 'LW-COMP-1',
            'item_code' => 'ITEM-COMP-1',
            'item_name' => 'Elbow Completed',
            'customer' => 'CUST-COMP',
            'qty_planned' => 10,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.0,
        ]);

        $activePlan = ProductionPlan::create([
            'po_number' => 'PO-LW-ACT-1',
            'code' => 'LW-ACT-1',
            'item_code' => 'ITEM-ACT-1',
            'item_name' => 'Elbow Active',
            'customer' => 'CUST-ACT',
            'qty_planned' => 10,
            'qty_remaining' => 10,
            'line_number' => 1,
            'weight' => 1.0,
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-STATUS-1',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $user->id,
        ]);

        $compLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $completedPlan->id,
            'code' => 'LW-COMP-1',
            'item_name' => 'Elbow Completed',
            'qty_ordered' => 10,
        ]);

        $actLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $activePlan->id,
            'code' => 'LW-ACT-1',
            'item_name' => 'Elbow Active',
            'qty_ordered' => 10,
        ]);

        $compTree = LostWaxTree::create([
            'barcode' => 'TR-COMP-1',
            'tree_number' => 1,
            'quantity' => 10,
            'lost_wax_print_order_line_id' => $compLine->id,
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'daily_sequence' => 1,
            'current_stage' => 'siap_cor',
            'status' => 'active',
        ]);

        LostWaxTree::create([
            'barcode' => 'TR-ACT-1',
            'tree_number' => 2,
            'quantity' => 10,
            'lost_wax_print_order_line_id' => $actLine->id,
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'daily_sequence' => 2,
            'current_stage' => 'oven',
            'status' => 'active',
        ]);

        $corResult = LostWaxCastingResult::create([
            'heat_number' => 'H-COMP-1',
            'cast_date' => '2026-12-08',
            'status' => 'COMPLETED',
            'recorded_by' => $user->id,
        ]);

        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $corResult->id,
            'lost_wax_tree_id' => $compTree->id,
            'active_tree_id' => $compTree->id,
            'barcode' => 'TR-COMP-1',
            'production_code' => 'LW-COMP-1',
            'quantity_pcs' => 10,
            'gross_pcs' => 10,
            'defect_pcs' => 0,
        ]);

        $response = $this->actingAs($user)
            ->get('/lost-wax/production-status?filter=completed');

        $response->assertOk()
            ->assertViewHas('completedCount', 1)
            ->assertViewHas('activeCount', 1)
            ->assertSee('LW-COMP-1')
            ->assertDontSee('LW-ACT-1');
    }
}
