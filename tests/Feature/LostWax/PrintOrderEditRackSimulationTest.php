<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLineRackAllocation;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrintOrderEditRackSimulationTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private static int $seq = 9600;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo($permPlanning);

        $this->adminUser = User::factory()->create(['email' => 'admin_racksim@peroniks.com']);
        $this->adminUser->assignRole($adminRole);
    }

    private function createPlan(string $code, string $scope, ?float $weight): ProductionPlan
    {
        $n = self::$seq++;

        return ProductionPlan::create([
            'code' => $code,
            'title' => "Plan Sim {$n}",
            'item_code' => "ITM-SIM-{$n}",
            'item_name' => "Item {$code}",
            'aisi' => '304',
            'size' => '2"',
            'weight' => $weight,
            'po_number' => "PO-SIM-{$n}",
            'po_quantity' => 200,
            'qty_planned' => 200,
            'qty_remaining' => 200,
            'line_number' => 1,
            'customer' => 'E01',
            'product_scope' => $scope,
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'active',
            'is_closed' => false,
            'created_by' => $this->adminUser->id,
        ]);
    }

    public function test_01_edit_page_renders_rack_simulation_panel_manual_button_and_stale_banner(): void
    {
        $plan = $this->createPlan('SIM-001', 'FLANGE_STAINLESS', 2.50);
        $order = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-SIM-0001',
            'scheduled_date' => '2026-12-30',
            'status' => 'DRAFT',
            'created_by' => $this->adminUser->id,
        ]);
        $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => 100,
            'isi_per_tanjek' => 10,
            'perkiraan_rak' => '1',
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'size' => $plan->size,
            'aisi' => $plan->aisi,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.print-orders.edit', $order));

        $response->assertOk()
            ->assertSee('id="rack-simulation-panel"', false)
            ->assertSee('SIMULASI BERAT PER RAK')
            ->assertSee('id="btn-recalc-rack-sim"', false)
            ->assertSee('HITUNG ULANG SIMULASI')
            ->assertSee('id="rack-sim-stale-banner"', false)
            ->assertSee('Data berubah — klik Hitung Ulang Simulasi untuk memperbarui.')
            ->assertSee('id="selection-summary-bar"', false)
            ->assertSee('lost-wax-weight-calculator-v1.js', false)
            ->assertSee('window.LostWaxWeightCalculatorV1', false);
    }

    public function test_02_parent_and_child_inputs_preserve_weight_scope_and_form_structure(): void
    {
        $planFlange = $this->createPlan('SIM-FL', 'FLANGE_STAINLESS', 1.50);
        $planFitting = $this->createPlan('SIM-FT', 'FITTING_STAINLESS', 2.00);
        $planUnknown = $this->createPlan('SIM-UK', 'UNKNOWN_SCOPE', null);

        $order = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-SIM-0002',
            'scheduled_date' => '2026-12-30',
            'status' => 'DRAFT',
            'created_by' => $this->adminUser->id,
        ]);

        $line1 = $order->lines()->create([
            'production_plan_id' => $planFlange->id,
            'qty_ordered' => 180,
            'isi_per_tanjek' => 12,
            'perkiraan_rak' => '1',
            'code' => $planFlange->code,
            'customer' => $planFlange->customer,
            'item_name' => $planFlange->item_name,
            'size' => $planFlange->size,
            'aisi' => $planFlange->aisi,
        ]);

        LostWaxPrintOrderLineRackAllocation::create([
            'lost_wax_print_order_line_id' => $line1->id,
            'perkiraan_rak' => '1-1',
            'qty_allocated' => 120,
            'sort_order' => 0,
        ]);
        LostWaxPrintOrderLineRackAllocation::create([
            'lost_wax_print_order_line_id' => $line1->id,
            'perkiraan_rak' => '1-2',
            'qty_allocated' => 60,
            'sort_order' => 1,
        ]);

        $order->lines()->create([
            'production_plan_id' => $planFitting->id,
            'qty_ordered' => 50,
            'isi_per_tanjek' => 5,
            'perkiraan_rak' => 'A',
            'code' => $planFitting->code,
            'customer' => $planFitting->customer,
            'item_name' => $planFitting->item_name,
            'size' => $planFitting->size,
            'aisi' => $planFitting->aisi,
        ]);

        $order->lines()->create([
            'production_plan_id' => $planUnknown->id,
            'qty_ordered' => 20,
            'isi_per_tanjek' => 4,
            'perkiraan_rak' => '',
            'code' => $planUnknown->code,
            'customer' => $planUnknown->customer,
            'item_name' => $planUnknown->item_name,
            'size' => $planUnknown->size,
            'aisi' => $planUnknown->aisi,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.print-orders.edit', $order));

        $response->assertOk()
            ->assertSee('name="items[0][split_mode]"', false)
            ->assertSee('name="items[0][qty_ordered]"', false)
            ->assertSee('name="items[0][perkiraan_rak]"', false)
            ->assertSee('name="items[0][rack_allocations][0][perkiraan_rak]"', false)
            ->assertSee('name="items[0][rack_allocations][0][qty_allocated]"', false)
            ->assertSee('name="items[0][rack_allocations][1][perkiraan_rak]"', false)
            ->assertSee('name="items[0][rack_allocations][1][qty_allocated]"', false)
            ->assertSee('data-weight-per-piece="1.50"', false)
            ->assertSee('data-scope="FLANGE_STAINLESS"', false)
            ->assertSee('data-weight-per-piece="2.00"', false)
            ->assertSee('data-scope="FITTING_STAINLESS"', false)
            ->assertSee('data-weight-per-piece=""', false)
            ->assertSee('data-scope="UNKNOWN_SCOPE"', false)
            ->assertSee('class="split-panel-row bg-indigo-50/40 "', false);
    }
}
