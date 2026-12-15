<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrintOrderShowTotalWeightTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'admin']);
        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $role->givePermissionTo($perm);

        $this->admin = User::factory()->create(['name' => 'Admin PPIC']);
        $this->admin->assignRole('admin');
    }

    public function test_show_displays_accumulated_total_weight_for_multiple_items(): void
    {
        $planA = ProductionPlan::create([
            'po_number' => 'PO-W-01',
            'code' => 'LW-W-01',
            'item_code' => 'ITEM-W-01',
            'item_name' => 'Elbow 1"',
            'qty_planned' => 100,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 2.5,
        ]);

        $planB = ProductionPlan::create([
            'po_number' => 'PO-W-02',
            'code' => 'LW-W-02',
            'item_code' => 'ITEM-W-02',
            'item_name' => 'Tee 1/2"',
            'qty_planned' => 200,
            'qty_remaining' => 0,
            'line_number' => 2,
            'weight' => 1.25,
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-W-001',
            'scheduled_date' => '2026-12-15',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);

        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $planA->id,
            'code' => 'LW-W-01',
            'item_name' => 'Elbow 1"',
            'qty_ordered' => 100,
        ]);

        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $planB->id,
            'code' => 'LW-W-02',
            'item_name' => 'Tee 1/2"',
            'qty_ordered' => 200,
        ]);

        // 100 * 2.5 + 200 * 1.25 = 250 + 250 = 500 kg
        $response = $this->actingAs($this->admin)
            ->get(route('lost-wax.print-orders.show', $printOrder));

        $response->assertOk()
            ->assertSee('PO-LW-W-001')
            ->assertSee('Admin PPIC')
            ->assertSee('Total Baris Item')
            ->assertSee('2 item')
            ->assertSee('Total Berat')
            ->assertSee('500 kg');
    }

    public function test_show_formats_fractional_and_thousands_total_weight_correctly(): void
    {
        $plan = ProductionPlan::create([
            'po_number' => 'PO-W-03',
            'code' => 'LW-W-03',
            'item_code' => 'ITEM-W-03',
            'item_name' => 'Flange 4"',
            'qty_planned' => 1000,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.25,
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-W-002',
            'scheduled_date' => '2026-12-15',
            'status' => 'DRAFT',
            'created_by' => $this->admin->id,
        ]);

        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => 'LW-W-03',
            'item_name' => 'Flange 4"',
            'qty_ordered' => 1000,
        ]);

        // 1000 * 1.25 = 1,250 kg (whole integer -> no .00)
        $this->actingAs($this->admin)
            ->get(route('lost-wax.print-orders.show', $printOrder))
            ->assertOk()
            ->assertSee('1,250 kg');

        // Update qty to 10 -> 10 * 1.25 = 12.50 kg (fractional -> 2 decimals)
        $printOrder->lines()->first()->update(['qty_ordered' => 10]);

        $this->actingAs($this->admin)
            ->get(route('lost-wax.print-orders.show', $printOrder))
            ->assertOk()
            ->assertSee('12.50 kg');
    }

    public function test_show_handles_empty_items_or_zero_weight_without_error(): void
    {
        $emptyOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-W-EMPTY',
            'scheduled_date' => '2026-12-15',
            'status' => 'DRAFT',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('lost-wax.print-orders.show', $emptyOrder))
            ->assertOk()
            ->assertSee('0 item')
            ->assertSee('0 kg');

        $zeroWeightPlan = ProductionPlan::create([
            'po_number' => 'PO-W-ZERO',
            'code' => 'LW-W-ZERO',
            'item_code' => 'ITEM-W-ZERO',
            'item_name' => 'Zero Weight Item',
            'qty_planned' => 50,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 0,
        ]);

        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $emptyOrder->id,
            'production_plan_id' => $zeroWeightPlan->id,
            'code' => 'LW-W-ZERO',
            'item_name' => 'Zero Weight Item',
            'qty_ordered' => 50,
        ]);

        $this->actingAs($this->admin)
            ->get(route('lost-wax.print-orders.show', $emptyOrder))
            ->assertOk()
            ->assertSee('1 item')
            ->assertSee('0 kg');
    }
}
