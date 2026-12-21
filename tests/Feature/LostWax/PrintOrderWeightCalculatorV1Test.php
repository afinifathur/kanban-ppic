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

class PrintOrderWeightCalculatorV1Test extends TestCase
{
    use RefreshDatabase;

    private User $ppicFlange;

    private User $ppicFlangeBesi;

    private User $ppicFitting;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlan = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $rolePpic = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $rolePpic->syncPermissions([$permPlan]);

        $this->ppicFlange = User::factory()->create(['product_scope' => 'FLANGE_STAINLESS']);
        $this->ppicFlange->assignRole($rolePpic);

        $this->ppicFlangeBesi = User::factory()->create(['product_scope' => 'FLANGE_BESI']);
        $this->ppicFlangeBesi->assignRole($rolePpic);

        $this->ppicFitting = User::factory()->create(['product_scope' => 'FITTING_STAINLESS']);
        $this->ppicFitting->assignRole($rolePpic);
    }

    public function test_plans_page_renders_v1_calculator_summary_and_attributes_for_scopes_and_invalid_weights(): void
    {
        $flangePlan = ProductionPlan::create([
            'po_number' => 'PO-V1-1',
            'code' => 'FL-090',
            'item_code' => 'ITM-FL-1',
            'item_name' => 'SS316 SQUARE DN 65',
            'qty_planned' => 1000,
            'qty_remaining' => 1000,
            'line_number' => 1,
            'weight' => 0.90,
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => 'LOST_WAX',
        ]);

        $nullWeightPlan = ProductionPlan::create([
            'po_number' => 'PO-V1-2',
            'code' => 'FL-NULL',
            'item_code' => 'ITM-FL-2',
            'item_name' => 'SS304 BLIND',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => null,
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => 'LOST_WAX',
        ]);

        $zeroWeightPlan = ProductionPlan::create([
            'po_number' => 'PO-V1-3',
            'code' => 'FL-ZERO',
            'item_code' => 'ITM-FL-3',
            'item_name' => 'SS304 SORF',
            'qty_planned' => 50,
            'qty_remaining' => 50,
            'line_number' => 1,
            'weight' => 0,
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => 'LOST_WAX',
        ]);

        $res = $this->actingAs($this->ppicFlange)->get(route('lost-wax.print-orders.plans'));
        $res->assertOk();

        // Summary bar elements exist
        $res->assertSee('Item Terpilih')
            ->assertSee('Total Qty (PCS)')
            ->assertSee('Total Berat Jadi (KG)')
            ->assertSee('Total Berat Bruto (KG)')
            ->assertSee('Total Berat Netto (KG)')
            ->assertSee('Estimasi Tuangan')
            ->assertSee('(180–200 kg/tuangan)')
            ->assertSee('id="summary-incomplete-badge"', false);

        // Checkbox attributes distinguish valid weight, null weight, zero weight, and scope
        $res->assertSee('value="'.$flangePlan->id.'" data-qty="1000" data-weight="0.90" data-scope="FLANGE_STAINLESS"', false);
        $res->assertSee('value="'.$nullWeightPlan->id.'" data-qty="100" data-weight="" data-scope="FLANGE_STAINLESS"', false);
        $res->assertSee('value="'.$zeroWeightPlan->id.'" data-qty="50" data-weight="0.00" data-scope="FLANGE_STAINLESS"', false);

        // JS v2 storage key & shared calculator helper present
        $res->assertSee('lost-wax-print-orders-selection-v2-', false)
            ->assertSee('js/lost-wax-weight-calculator-v1.js', false);
    }

    public function test_flange_besi_and_fitting_scopes_render_correct_data_scope(): void
    {
        $besi = ProductionPlan::create([
            'po_number' => 'PO-V1-BESI',
            'code' => 'BS-100',
            'item_code' => 'ITM-BS-1',
            'item_name' => 'CS Q235 PLANE FLANGE',
            'qty_planned' => 500,
            'qty_remaining' => 500,
            'line_number' => 1,
            'weight' => 1.00,
            'product_scope' => 'FLANGE_BESI',
            'production_domain' => 'LOST_WAX',
        ]);

        $fitting = ProductionPlan::create([
            'po_number' => 'PO-V1-FIT',
            'code' => 'FT-100',
            'item_code' => 'ITM-FT-1',
            'item_name' => 'SS316 ELBOW 90',
            'qty_planned' => 1000,
            'qty_remaining' => 1000,
            'line_number' => 1,
            'weight' => 1.00,
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => 'LOST_WAX',
        ]);

        $this->actingAs($this->ppicFlangeBesi)
            ->get(route('lost-wax.print-orders.plans'))
            ->assertOk()
            ->assertSee('value="'.$besi->id.'" data-qty="500" data-weight="1.00" data-scope="FLANGE_BESI"', false);

        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.print-orders.plans'))
            ->assertOk()
            ->assertSee('value="'.$fitting->id.'" data-qty="1000" data-weight="1.00" data-scope="FITTING_STAINLESS"', false);
    }

    public function test_create_and_edit_pages_continue_working_unchanged(): void
    {
        $plan = ProductionPlan::create([
            'po_number' => 'PO-V1-CE',
            'code' => 'CE-01',
            'item_code' => 'ITM-CE-1',
            'item_name' => 'SS316 HEX NIPPLE',
            'qty_planned' => 200,
            'qty_remaining' => 200,
            'line_number' => 1,
            'weight' => 0.50,
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => 'LOST_WAX',
        ]);

        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.print-orders.create', ['plan_ids' => [$plan->id]]))
            ->assertOk()
            ->assertSee('Buat Perintah Cetak Baru')
            ->assertSee('data-weight-per-piece="0.50"', false)
            ->assertSee('data-scope="FITTING_STAINLESS"', false)
            ->assertSee('id="summary-bruto-weight"', false)
            ->assertSee('id="summary-netto-weight"', false)
            ->assertSee('id="summary-tuangan"', false)
            ->assertSee('id="summary-incomplete-badge"', false)
            ->assertSee('js/lost-wax-weight-calculator-v1.js', false);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-TEST-V1-01',
            'scheduled_date' => '2026-12-21',
            'status' => 'DRAFT',
            'created_by' => $this->ppicFitting->id,
        ]);

        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'item_name' => $plan->item_name,
            'qty_ordered' => 100,
        ]);

        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.print-orders.edit', $po))
            ->assertOk()
            ->assertSee('Edit Perintah Cetak: PC-TEST-V1-01')
            ->assertSee('data-weight-per-piece="0.50"', false)
            ->assertSee('data-scope="FITTING_STAINLESS"', false)
            ->assertSee('value="100"', false)
            ->assertSee('id="summary-bruto-weight"', false)
            ->assertSee('id="summary-netto-weight"', false)
            ->assertSee('id="summary-tuangan"', false)
            ->assertSee('id="summary-incomplete-badge"', false)
            ->assertSee('js/lost-wax-weight-calculator-v1.js', false);
    }

    public function test_create_and_edit_expose_unknown_and_invalid_weights_accurately(): void
    {
        $nullPlan = ProductionPlan::create([
            'po_number' => 'PO-V1-NULL',
            'code' => 'CE-NULL',
            'item_code' => 'ITM-CE-NULL',
            'item_name' => 'SS304 UNKNOWN WEIGHT',
            'qty_planned' => 50,
            'qty_remaining' => 50,
            'line_number' => 1,
            'weight' => null,
            'product_scope' => 'FLANGE_BESI',
            'production_domain' => 'LOST_WAX',
        ]);

        $this->actingAs($this->ppicFlangeBesi)
            ->get(route('lost-wax.print-orders.create', ['plan_ids' => [$nullPlan->id]]))
            ->assertOk()
            ->assertSee('data-weight-per-piece=""', false)
            ->assertSee('data-scope="FLANGE_BESI"', false);

        $unknownScopePlan = ProductionPlan::create([
            'po_number' => 'PO-V1-UNK',
            'code' => 'CE-UNK',
            'item_code' => 'ITM-CE-UNK',
            'item_name' => 'LEGACY ITEM',
            'qty_planned' => 80,
            'qty_remaining' => 80,
            'line_number' => 1,
            'weight' => 1.00,
            'product_scope' => null,
            'production_domain' => 'LOST_WAX',
        ]);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['product_scope' => null]);
        $admin->assignRole($adminRole);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-TEST-V1-UNK',
            'scheduled_date' => '2026-12-21',
            'status' => 'DRAFT',
            'created_by' => $admin->id,
        ]);

        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $unknownScopePlan->id,
            'code' => $unknownScopePlan->code,
            'item_name' => $unknownScopePlan->item_name,
            'qty_ordered' => 40,
        ]);

        $this->actingAs($admin)
            ->get(route('lost-wax.print-orders.edit', $po))
            ->assertOk()
            ->assertSee('data-weight-per-piece="1.00"', false)
            ->assertSee('data-scope="UNKNOWN"', false);
    }

    public function test_print_form_renders_14_columns_v1_weights_total_row_and_mixed_categories(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['name' => 'Admin Print', 'product_scope' => null]);
        $admin->assignRole($adminRole);

        $flange = ProductionPlan::create([
            'po_number' => 'PO-999-IGNORE', 'code' => 'KD-FL-01', 'item_code' => 'I-FL', 'item_name' => 'Flange 304',
            'qty_planned' => 1000, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 0.90, 'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $flangeBesi = ProductionPlan::create([
            'po_number' => 'PO-998-IGNORE', 'code' => 'KD-FB-01', 'item_code' => 'I-FB', 'item_name' => 'Flange Besi',
            'qty_planned' => 500, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 1.20, 'product_scope' => 'FLANGE_BESI',
        ]);
        $fitting = ProductionPlan::create([
            'po_number' => 'PO-997-IGNORE', 'code' => 'KD-FT-01', 'item_code' => 'I-FT', 'item_name' => 'Fitting 316',
            'qty_planned' => 1000, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 1.00, 'product_scope' => 'FITTING_STAINLESS',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-PRT-MIX-1',
            'scheduled_date' => '2026-12-21',
            'status' => 'ISSUED',
            'created_by' => $admin->id,
        ]);

        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id, 'production_plan_id' => $flange->id,
            'code' => 'OLD-CODE', 'item_name' => 'Flange 304', 'qty_ordered' => 1000,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id, 'production_plan_id' => $flangeBesi->id,
            'code' => 'KD-FB-01', 'item_name' => 'Flange Besi', 'qty_ordered' => 500,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id, 'production_plan_id' => $fitting->id,
            'code' => 'KD-FT-01', 'item_name' => 'Fitting 316', 'qty_ordered' => 1000,
        ]);

        $res = $this->actingAs($admin)->get(route('lost-wax.print-orders.print', $po));
        $res->assertOk()
            ->assertSee('KODE<br>PRODUKSI', false)
            ->assertDontSee('NO.PO / SPK')
            ->assertSee('BERAT<br>(KG)', false)
            ->assertSee('QTY<br>PRODUKSI', false)
            ->assertSee('TOTAL<br>BERAT<br>(KG)', false)
            ->assertSee('TOTAL<br>BRUTO<br>(KG)', false)
            ->assertSee('TOTAL<br>NETTO<br>(KG)', false)
            ->assertSee('KD-FL-01')
            ->assertDontSee('PO-999-IGNORE')
            // Flange row: 0.90, 900.00, 1,080.00, 990.00
            ->assertSee('0.90')
            ->assertSee('900.00')
            ->assertSee('1,080.00')
            ->assertSee('990.00')
            // Flange Besi row: 1.20, 600.00, 720.00, 660.00
            ->assertSee('720.00')
            ->assertSee('660.00')
            // Fitting row: 1.00, 1,000.00, 1,450.00, 1,100.00
            ->assertSee('1,450.00')
            ->assertSee('1,100.00')
            // TOTAL row: 2,500 qty, 2,500.00 Total Berat, 3,250.00 Total Bruto, 2,750.00 Total Netto
            ->assertSee('TOTAL')
            ->assertSee('2,500')
            ->assertSee('2,500.00')
            ->assertSee('3,250.00')
            ->assertSee('2,750.00')
            // Signatures & Form Setting Mesin Cetak preserved
            ->assertSee('Operator Cetak Lilin')
            ->assertSee('Supervisor (SPV)')
            ->assertSee('Admin PPIC')
            ->assertSee('FORM SETTING MESIN CETAK');

        $this->assertSame(3, substr_count($res->getContent(), 'qty-produksi-filled">'));
    }

    public function test_print_form_handles_unknown_and_invalid_weights_safely(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['name' => 'Admin Print Err', 'product_scope' => null]);
        $admin->assignRole($adminRole);

        $valid = ProductionPlan::create([
            'po_number' => 'PO-PE-1', 'code' => 'PE-VALID', 'item_code' => 'I-PE-1', 'item_name' => 'Valid Flange',
            'qty_planned' => 100, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 1.00, 'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $unknown = ProductionPlan::create([
            'po_number' => 'PO-PE-2', 'code' => 'PE-UNK', 'item_code' => 'I-PE-2', 'item_name' => 'Legacy Unknown',
            'qty_planned' => 50, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 2.00, 'product_scope' => null,
        ]);
        $nullW = ProductionPlan::create([
            'po_number' => 'PO-PE-3', 'code' => 'PE-NULL', 'item_code' => 'I-PE-3', 'item_name' => 'Null Weight',
            'qty_planned' => 50, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => null, 'product_scope' => 'FITTING_STAINLESS',
        ]);
        $zeroW = ProductionPlan::create([
            'po_number' => 'PO-PE-4', 'code' => 'PE-ZERO', 'item_code' => 'I-PE-4', 'item_name' => 'Zero Weight',
            'qty_planned' => 50, 'qty_remaining' => 0, 'line_number' => 1, 'weight' => 0, 'product_scope' => 'FLANGE_BESI',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-PRT-ERR-1', 'scheduled_date' => '2026-12-21', 'status' => 'ISSUED', 'created_by' => $admin->id,
        ]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $valid->id, 'code' => 'PE-VALID', 'item_name' => 'Valid Flange', 'qty_ordered' => 100]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $unknown->id, 'code' => 'PE-UNK', 'item_name' => 'Legacy Unknown', 'qty_ordered' => 50]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $nullW->id, 'code' => 'PE-NULL', 'item_name' => 'Null Weight', 'qty_ordered' => 50]);
        LostWaxPrintOrderLine::create(['lost_wax_print_order_id' => $po->id, 'production_plan_id' => $zeroW->id, 'code' => 'PE-ZERO', 'item_name' => 'Zero Weight', 'qty_ordered' => 50]);

        $this->actingAs($admin)->get(route('lost-wax.print-orders.print', $po))
            ->assertOk()
            ->assertSee('UNKNOWN')
            ->assertSee('BERAT TIDAK TERSEDIA')
            ->assertSee('BERAT TIDAK VALID')
            ->assertSee('ESTIMASI BELUM LENGKAP: 3 item bermasalah (1 UNKNOWN, 1 BERAT TIDAK TERSEDIA, 1 BERAT TIDAK VALID)')
            ->assertSee('120.00')
            ->assertSee('110.00');
    }
}
