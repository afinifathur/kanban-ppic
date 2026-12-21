<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxLayerControlReportLayer;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LcrProductCompositionWeightSummaryV1Test extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected LostWaxCoatingRack $rack;

    protected LostWaxPrintOrder $po;

    protected static int $seq = 9100;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->syncPermissions([$accessPlanning, $accessExecution]);

        $this->admin = User::factory()->create(['email' => 'admin_cw_v1@peroniks.com']);
        $this->admin->assignRole('admin');

        $this->rack = LostWaxCoatingRack::create([
            'rack_number' => 19,
            'label' => 'Coating Rack 19',
            'status' => 'active',
        ]);

        $this->po = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-CWV1',
            'scheduled_date' => '2026-12-19',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);
    }

    /**
     * @param  array<int, array{scope: ?string, weight: ?float, qty: int, code?: string, name?: string}>  $itemsSpec
     */
    protected function createConfirmedReportWithItems(array $itemsSpec): LostWaxLayerControlReport
    {
        $seq = self::$seq++;
        $report = LostWaxLayerControlReport::create([
            'report_number' => 'LCR-20261219-'.$seq,
            'rack_id' => $this->rack->id,
            'rack_label_snapshot' => $this->rack->label,
            'entry_date' => '2026-12-19',
            'status' => LostWaxLayerControlReport::STATUS_CONFIRMED,
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => count($itemsSpec),
            'total_pcs' => array_sum(array_column($itemsSpec, 'qty')),
            'fitting_tanjek' => 0,
            'fitting_pcs' => 0,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->admin->id,
            'confirmed_by' => $this->admin->id,
            'confirmed_by_name_snapshot' => $this->admin->name,
            'confirmed_at' => now(),
        ]);

        for ($l = 1; $l <= 7; $l++) {
            LostWaxLayerControlReportLayer::create([
                'report_id' => $report->id,
                'layer_number' => $l,
                'layer_stage' => 'layer_'.$l,
                'scan_date' => '2026-12-19',
                'operator_name_snapshot' => 'Op Test',
            ]);
        }

        foreach ($itemsSpec as $idx => $spec) {
            $itemSeq = self::$seq++;
            $code = $spec['code'] ?? ('CODE-'.$itemSeq);
            $name = $spec['name'] ?? ('Item '.$itemSeq);

            $plan = ProductionPlan::create([
                'code' => $code,
                'customer' => 'CUST-CW',
                'item_code' => 'IC-'.$itemSeq,
                'item_name' => $name,
                'aisi' => '316',
                'size' => '2"',
                'weight' => $spec['weight'],
                'po_number' => 'PO-'.$itemSeq,
                'po_quantity' => $spec['qty'],
                'qty_planned' => $spec['qty'],
                'qty_remaining' => 0,
                'line_number' => $idx + 1,
                'status' => 'planning',
                'product_scope' => $spec['scope'],
            ]);

            $line = LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $this->po->id,
                'production_plan_id' => $plan->id,
                'code' => $code,
                'customer' => 'CUST-CW',
                'item_name' => $name,
                'aisi' => '316',
                'size' => '2"',
                'qty_ordered' => $spec['qty'],
                'execution_status' => 'COMPLETED',
            ]);

            $tree = LostWaxTree::create([
                'lost_wax_print_order_line_id' => $line->id,
                'rack_id' => $this->rack->id,
                'barcode' => '2191226'.str_pad((string) ($itemSeq % 10000), 4, '0', STR_PAD_LEFT),
                'tree_number' => $idx + 1,
                'quantity' => $spec['qty'],
                'status' => 'coating',
                'current_stage' => 'layer_6',
                'production_date' => '2026-12-19',
                'family_code' => '1',
                'daily_sequence' => $itemSeq,
            ]);

            $category = ($spec['scope'] === 'FITTING_STAINLESS') ? 'FITTING' : 'FLANGE';

            LostWaxLayerControlReportItem::create([
                'report_id' => $report->id,
                'lost_wax_tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'production_code_snapshot' => $code,
                'allocations_snapshot' => [[
                    'print_order_line_id' => $line->id,
                    'production_plan_id' => $plan->id,
                    'production_code' => $code,
                    'product_category' => $category,
                    'allocated_qty' => $spec['qty'],
                    'item_name' => $name,
                    'aisi' => '316',
                    'size' => '2"',
                ]],
                'item_name_snapshot' => $name,
                'aisi_snapshot' => '316',
                'size_snapshot' => '2"',
                'product_category' => $category,
                'original_qty' => $spec['qty'],
                'total_defect_qty' => 0,
                'isi_qty' => $spec['qty'],
                'layer_1_qty' => $spec['qty'],
                'layer_2_qty' => $spec['qty'],
                'layer_3_qty' => $spec['qty'],
                'layer_4_qty' => $spec['qty'],
                'layer_5_qty' => $spec['qty'],
                'layer_6_qty' => $spec['qty'],
                'layer_7_qty' => 0,
                'layer_1_at' => now(),
            ]);
        }

        return $report;
    }

    public function test_1_flange_ss_only_displays_single_category_row_and_preserves_lcr_sections(): void
    {
        $report = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 2.50, 'qty' => 40], // 100 kg jadi -> 120 bruto, 110 netto
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $report));
        $res->assertOk()
            ->assertSee('Ringkasan Komposisi dan Berat Coating Rack')
            ->assertSee('Flange SS')
            ->assertDontSee('Flange Besi')
            ->assertDontSee('Fitting SS')
            ->assertSee('100.00')
            ->assertSee('120.00')
            ->assertSee('110.00')
            ->assertSee('ESTIMASI KEBUTUHAN TUANGAN:')
            ->assertSee('1 tuangan')
            ->assertDontSee('ESTIMASI BELUM LENGKAP')
            ->assertSee('Kontrol Proses 7 Lapisan')
            ->assertSee('CATATAN:')
            ->assertSee('Admin PPIC')
            ->assertSee('Kabag Fitting')
            ->assertSee('SPV');
    }

    public function test_2_flange_besi_only_displays_single_category_row(): void
    {
        $report = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_BESI', 'weight' => 3.00, 'qty' => 20], // 60 jadi -> 72 bruto, 66 netto
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $report));
        $res->assertOk()
            ->assertSee('Flange Besi')
            ->assertDontSee('Flange SS')
            ->assertDontSee('Fitting SS')
            ->assertSee('60.00')
            ->assertSee('72.00')
            ->assertSee('66.00');
    }

    public function test_3_fitting_ss_only_uses_145_bruto_factor(): void
    {
        $report = $this->createConfirmedReportWithItems([
            ['scope' => 'FITTING_STAINLESS', 'weight' => 1.18, 'qty' => 22], // 25.96 jadi -> 37.642 bruto, 28.556 netto
            ['scope' => 'FITTING_STAINLESS', 'weight' => 1.34, 'qty' => 38], // 50.92 jadi -> 73.834 bruto, 56.012 netto
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $report));
        $res->assertOk()
            ->assertSee('Fitting SS')
            ->assertDontSee('Flange SS')
            ->assertDontSee('Flange Besi')
            ->assertSee('76.88')
            ->assertSee('111.48')
            ->assertSee('84.57')
            ->assertSee('1 tuangan');
    }

    public function test_4_mixed_flange_ss_and_fitting_ss_displays_two_rows(): void
    {
        $report = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 2.00, 'qty' => 50], // 100 jadi -> 120 bruto, 110 netto
            ['scope' => 'FITTING_STAINLESS', 'weight' => 1.00, 'qty' => 100], // 100 jadi -> 145 bruto, 110 netto
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $report));
        $res->assertOk()
            ->assertSee('Flange SS')
            ->assertSee('Fitting SS')
            ->assertDontSee('Flange Besi')
            ->assertSee('200.00')
            ->assertSee('265.00')
            ->assertSee('220.00')
            ->assertSee('2 tuangan');
    }

    public function test_5_mixed_all_three_categories_accumulates_each_and_total_accurately(): void
    {
        $report = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 2.00, 'qty' => 25], // 50 jadi -> 60 bruto, 55 netto
            ['scope' => 'FLANGE_BESI', 'weight' => 4.00, 'qty' => 10], // 40 jadi -> 48 bruto, 44 netto
            ['scope' => 'FITTING_STAINLESS', 'weight' => 1.00, 'qty' => 50], // 50 jadi -> 72.50 bruto, 55 netto
        ]);

        // Totals: 85 PCS, 140.00 jadi, 180.50 bruto, 154.00 netto -> 180.50/200=1, 180.50/180=2 => 1–2 tuangan
        $res = $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $report));
        $res->assertOk()
            ->assertSee('Flange SS')
            ->assertSee('Flange Besi')
            ->assertSee('Fitting SS')
            ->assertSee('140.00')
            ->assertSee('180.50')
            ->assertSee('154.00')
            ->assertSee('1–2 tuangan');
    }

    public function test_6_and_7_unknown_scope_and_invalid_weights_excluded_from_subtotals_and_flagged(): void
    {
        $report = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 2.00, 'qty' => 10], // valid: 20 jadi, 24 bruto, 22 netto
            ['scope' => null, 'weight' => 2.00, 'qty' => 5], // UNKNOWN
            ['scope' => 'FITTING_STAINLESS', 'weight' => null, 'qty' => 5], // BERAT TIDAK TERSEDIA
            ['scope' => 'FLANGE_BESI', 'weight' => 0.0, 'qty' => 5], // BERAT TIDAK VALID
            ['scope' => 'FLANGE_BESI', 'weight' => -1.5, 'qty' => 5], // BERAT TIDAK VALID
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $report));
        $res->assertOk()
            ->assertSee('Flange SS')
            ->assertDontSee('Flange Besi')
            ->assertDontSee('Fitting SS')
            ->assertSee('TOTAL ITEM VALID (PARSIAL)')
            ->assertSee('24.00')
            ->assertSee('22.00')
            ->assertSee('ESTIMASI BELUM LENGKAP:')
            ->assertSee('4 item bermasalah')
            ->assertSee('1 UNKNOWN')
            ->assertSee('1 BERAT TIDAK TERSEDIA')
            ->assertSee('2 BERAT TIDAK VALID');
    }

    public function test_8_multi_allocation_tree_accumulates_across_scopes(): void
    {
        $report = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 2.00, 'qty' => 10], // 20 jadi, 24 bruto, 22 netto
        ]);

        $planFit = ProductionPlan::create([
            'code' => 'MULTI-FIT-1',
            'customer' => 'CUST-M',
            'item_code' => 'IC-MF1',
            'item_name' => 'Fitting Multi',
            'aisi' => '316',
            'size' => '1"',
            'weight' => 1.00,
            'po_number' => 'PO-MF1',
            'po_quantity' => 10,
            'qty_planned' => 10,
            'qty_remaining' => 0,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $planFl = ProductionPlan::create([
            'code' => 'MULTI-FL-1',
            'customer' => 'CUST-M',
            'item_code' => 'IC-MFL1',
            'item_name' => 'Flange Multi',
            'aisi' => '304',
            'size' => '2"',
            'weight' => 3.00,
            'po_number' => 'PO-MFL1',
            'po_quantity' => 10,
            'qty_planned' => 10,
            'qty_remaining' => 0,
            'line_number' => 2,
            'status' => 'planning',
            'product_scope' => 'FLANGE_BESI',
        ]);

        $tree = LostWaxTree::create([
            'rack_id' => $this->rack->id,
            'barcode' => '21912269999',
            'tree_number' => 99,
            'quantity' => 16,
            'status' => 'coating',
            'current_stage' => 'layer_6',
            'production_date' => '2026-12-19',
            'family_code' => '1',
            'daily_sequence' => 99,
        ]);

        LostWaxLayerControlReportItem::create([
            'report_id' => $report->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'production_code_snapshot' => 'MULTI-FIT-1, MULTI-FL-1',
            'allocations_snapshot' => [
                [
                    'production_plan_id' => $planFit->id,
                    'production_code' => 'MULTI-FIT-1',
                    'product_category' => 'FITTING',
                    'allocated_qty' => 10,
                ],
                [
                    'production_plan_id' => $planFl->id,
                    'production_code' => 'MULTI-FL-1',
                    'product_category' => 'FLANGE',
                    'allocated_qty' => 6,
                ],
            ],
            'item_name_snapshot' => 'Fitting Multi',
            'aisi_snapshot' => '316',
            'size_snapshot' => '1"',
            'product_category' => 'MIXED',
            'original_qty' => 16,
            'total_defect_qty' => 0,
            'isi_qty' => 16,
            'layer_1_qty' => 16,
            'layer_2_qty' => 16,
            'layer_3_qty' => 16,
            'layer_4_qty' => 16,
            'layer_5_qty' => 16,
            'layer_6_qty' => 16,
            'layer_7_qty' => 0,
            'layer_1_at' => now(),
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $report));
        $res->assertOk()
            ->assertSee('Flange SS')
            ->assertSee('Flange Besi')
            ->assertSee('Fitting SS')
            // Flange Besi: 6 * 3.00 = 18.00 jadi -> 21.60 bruto, 19.80 netto
            ->assertSee('21.60')
            // Fitting SS: 10 * 1.00 = 10.00 jadi -> 14.50 bruto, 11.00 netto
            ->assertSee('14.50')
            // Total jadi = 20 + 18 + 10 = 48.00, bruto = 24 + 21.60 + 14.50 = 60.10, netto = 22 + 19.80 + 11.00 = 52.80
            ->assertSee('48.00')
            ->assertSee('60.10')
            ->assertSee('52.80');
    }

    public function test_9_casting_estimate_boundary_values_180_200_360_400(): void
    {
        // 180 kg bruto (150 * 1.20) -> 1 tuangan
        $r180 = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 1.50, 'qty' => 100],
        ]);
        $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $r180))
            ->assertOk()
            ->assertSee('180.00')
            ->assertSee('1 tuangan');

        // 200 kg bruto (84.00 Flange SS + 116.00 Fitting SS) -> 1–2 tuangan
        $r200 = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 1.00, 'qty' => 70],
            ['scope' => 'FITTING_STAINLESS', 'weight' => 1.00, 'qty' => 80],
        ]);
        $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $r200))
            ->assertOk()
            ->assertSee('200.00')
            ->assertSee('1–2 tuangan');

        // 360 kg bruto (300 * 1.20) -> 2 tuangan
        $r360 = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 3.00, 'qty' => 100],
        ]);
        $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $r360))
            ->assertOk()
            ->assertSee('360.00')
            ->assertSee('2 tuangan');

        // 400 kg bruto (168.00 Flange SS + 232.00 Fitting SS) -> 2–3 tuangan
        $r400 = $this->createConfirmedReportWithItems([
            ['scope' => 'FLANGE_STAINLESS', 'weight' => 1.00, 'qty' => 140],
            ['scope' => 'FITTING_STAINLESS', 'weight' => 1.00, 'qty' => 160],
        ]);
        $this->actingAs($this->admin)->get(route('lost-wax.layer-control-reports.print', $r400))
            ->assertOk()
            ->assertSee('400.00')
            ->assertSee('2–3 tuangan');
    }
}
