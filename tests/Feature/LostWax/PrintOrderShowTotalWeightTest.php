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

    public function test_show_displays_bruto_and_netto_for_single_and_mixed_categories(): void
    {
        $flange = ProductionPlan::create([
            'po_number' => 'PO-SH-1', 'code' => 'SH-FL', 'item_code' => 'I-FL', 'item_name' => 'Flange 304',
            'qty_planned' => 1000, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 0.90, 'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $flangeBesi = ProductionPlan::create([
            'po_number' => 'PO-SH-2', 'code' => 'SH-FB', 'item_code' => 'I-FB', 'item_name' => 'Flange Besi',
            'qty_planned' => 500, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 1.20, 'product_scope' => 'FLANGE_BESI',
        ]);
        $fitting = ProductionPlan::create([
            'po_number' => 'PO-SH-3', 'code' => 'SH-FT', 'item_code' => 'I-FT', 'item_name' => 'Fitting 316',
            'qty_planned' => 1000, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 1.00, 'product_scope' => 'FITTING_STAINLESS',
        ]);

        // 1. Single Flange: 900 kg Jadi, 1,080.00 kg Bruto, 990.00 kg Netto
        $poFlange = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-SH-FL', 'scheduled_date' => '2026-12-21', 'status' => 'ISSUED', 'created_by' => $this->admin->id,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $poFlange->id, 'production_plan_id' => $flange->id, 'code' => 'SH-FL', 'item_name' => 'Flange 304', 'qty_ordered' => 1000,
        ]);
        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.show', $poFlange))
            ->assertOk()
            ->assertSee('900 kg')
            ->assertSee('1,080.00 kg')
            ->assertSee('990.00 kg');

        // 2. Single Flange Besi: 600 kg Jadi, 720.00 kg Bruto, 660.00 kg Netto
        $poBesi = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-SH-FB', 'scheduled_date' => '2026-12-21', 'status' => 'ISSUED', 'created_by' => $this->admin->id,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $poBesi->id, 'production_plan_id' => $flangeBesi->id, 'code' => 'SH-FB', 'item_name' => 'Flange Besi', 'qty_ordered' => 500,
        ]);
        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.show', $poBesi))
            ->assertOk()
            ->assertSee('600 kg')
            ->assertSee('720.00 kg')
            ->assertSee('660.00 kg');

        // 3. Single Fitting: 1,000 kg Jadi, 1,450.00 kg Bruto, 1,100.00 kg Netto
        $poFit = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-SH-FT', 'scheduled_date' => '2026-12-21', 'status' => 'ISSUED', 'created_by' => $this->admin->id,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $poFit->id, 'production_plan_id' => $fitting->id, 'code' => 'SH-FT', 'item_name' => 'Fitting 316', 'qty_ordered' => 1000,
        ]);
        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.show', $poFit))
            ->assertOk()
            ->assertSee('1,000 kg')
            ->assertSee('1,450.00 kg')
            ->assertSee('1,100.00 kg');

        // 4. Mixed all 3: 2,500 kg Jadi, 3,250.00 kg Bruto, 2,750.00 kg Netto
        $poMix = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-SH-MIX', 'scheduled_date' => '2026-12-21', 'status' => 'ISSUED', 'created_by' => $this->admin->id,
        ]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $poMix->id, 'production_plan_id' => $flange->id, 'code' => 'SH-FL', 'item_name' => 'Flange 304', 'qty_ordered' => 1000]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $poMix->id, 'production_plan_id' => $flangeBesi->id, 'code' => 'SH-FB', 'item_name' => 'Flange Besi', 'qty_ordered' => 500]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $poMix->id, 'production_plan_id' => $fitting->id, 'code' => 'SH-FT', 'item_name' => 'Fitting 316', 'qty_ordered' => 1000]);

        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.show', $poMix))
            ->assertOk()
            ->assertSee('2,500 kg')
            ->assertSee('3,250.00 kg')
            ->assertSee('2,750.00 kg');
    }

    public function test_show_handles_unknown_scope_and_invalid_weights_with_incomplete_indicator(): void
    {
        $valid = ProductionPlan::create([
            'po_number' => 'PO-SH-V', 'code' => 'SH-V', 'item_code' => 'I-V', 'item_name' => 'Flange Valid',
            'qty_planned' => 100, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 1.00, 'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $unknown = ProductionPlan::create([
            'po_number' => 'PO-SH-U', 'code' => 'SH-U', 'item_code' => 'I-U', 'item_name' => 'Legacy Item',
            'qty_planned' => 50, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 2.00, 'product_scope' => null,
        ]);
        $nullW = ProductionPlan::create([
            'po_number' => 'PO-SH-N', 'code' => 'SH-N', 'item_code' => 'I-N', 'item_name' => 'Null Weight',
            'qty_planned' => 50, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => null, 'product_scope' => 'FITTING_STAINLESS',
        ]);
        $zeroW = ProductionPlan::create([
            'po_number' => 'PO-SH-Z', 'code' => 'SH-Z', 'item_code' => 'I-Z', 'item_name' => 'Zero Weight',
            'qty_planned' => 50, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 0, 'product_scope' => 'FLANGE_BESI',
        ]);
        $negW = ProductionPlan::create([
            'po_number' => 'PO-SH-NEG', 'code' => 'SH-NEG', 'item_code' => 'I-NEG', 'item_name' => 'Neg Weight',
            'qty_planned' => 10, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => -1.5, 'product_scope' => 'FLANGE_BESI',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-SH-ERR', 'scheduled_date' => '2026-12-21', 'status' => 'ISSUED', 'created_by' => $this->admin->id,
        ]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $valid->id, 'code' => 'SH-V', 'item_name' => 'Flange Valid', 'qty_ordered' => 100]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $unknown->id, 'code' => 'SH-U', 'item_name' => 'Legacy Item', 'qty_ordered' => 50]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $nullW->id, 'code' => 'SH-N', 'item_name' => 'Null Weight', 'qty_ordered' => 50]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $zeroW->id, 'code' => 'SH-Z', 'item_name' => 'Zero Weight', 'qty_ordered' => 50]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $negW->id, 'code' => 'SH-NEG', 'item_name' => 'Neg Weight', 'qty_ordered' => 10]);

        // Only valid item (100 * 1.00) enters Bruto (120.00 kg) and Netto (110.00 kg); 4 items problematic
        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.show', $po))
            ->assertOk()
            ->assertSee('120.00 kg')
            ->assertSee('110.00 kg')
            ->assertSee('ESTIMASI BELUM LENGKAP (4 item: 1 UNKNOWN, 1 BERAT TIDAK TERSEDIA, 2 BERAT TIDAK VALID)');
    }
}
