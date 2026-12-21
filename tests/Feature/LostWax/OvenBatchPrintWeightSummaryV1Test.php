<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxOvenBatch;
use App\Models\LostWaxOvenBatchItem;
use App\Models\LostWaxOvenBatchReport;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OvenBatchPrintWeightSummaryV1Test extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected LostWaxCoatingRack $rack;

    protected LostWaxPrintOrder $po;

    protected LostWaxLayerControlReport $lcr;

    protected static int $seq = 9500;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->syncPermissions([$accessPlanning, $accessExecution]);

        $this->admin = User::factory()->create(['email' => 'admin_ob_wv1@peroniks.com']);
        $this->admin->assignRole('admin');

        $this->rack = LostWaxCoatingRack::create([
            'rack_number' => 21,
            'label' => 'Coating Rack 21',
            'status' => 'active',
        ]);

        $this->po = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-OBW',
            'scheduled_date' => '2026-12-19',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);

        $this->lcr = LostWaxLayerControlReport::create([
            'report_number' => 'LCR-20261219-9500',
            'rack_id' => $this->rack->id,
            'rack_label_snapshot' => $this->rack->label,
            'entry_date' => '2026-12-19',
            'status' => LostWaxLayerControlReport::STATUS_CONFIRMED,
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 10,
            'fitting_tanjek' => 1,
            'fitting_pcs' => 10,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->admin->id,
            'confirmed_by' => $this->admin->id,
            'confirmed_by_name_snapshot' => $this->admin->name,
            'confirmed_at' => now(),
        ]);
    }

    /**
     * @param  array<int, array{batch_category: string, scope: ?string, weight: ?float, tanjek: int, pcs_per_tanjek: int}>  $specs
     */
    protected function createBatchWithItems(array $specs): LostWaxOvenBatch
    {
        $seq = self::$seq++;

        $fittingTanjek = 0;
        $fittingPcs = 0;
        $flangeSsTanjek = 0;
        $flangeSsPcs = 0;
        $flangeBesiTanjek = 0;
        $flangeBesiPcs = 0;

        foreach ($specs as $s) {
            $t = $s['tanjek'];
            $p = $s['tanjek'] * $s['pcs_per_tanjek'];
            if ($s['batch_category'] === LostWaxOvenBatchItem::CATEGORY_FITTING) {
                $fittingTanjek += $t;
                $fittingPcs += $p;
            } elseif ($s['batch_category'] === LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS) {
                $flangeSsTanjek += $t;
                $flangeSsPcs += $p;
            } else {
                $flangeBesiTanjek += $t;
                $flangeBesiPcs += $p;
            }
        }

        $batch = LostWaxOvenBatch::create([
            'batch_number' => 'RFO-20261219-'.$seq,
            'process_date' => '2026-12-19',
            'status' => LostWaxOvenBatch::STATUS_CONFIRMED,
            'fitting_tanjek' => $fittingTanjek,
            'fitting_pcs' => $fittingPcs,
            'flange_ss_tanjek' => $flangeSsTanjek,
            'flange_ss_pcs' => $flangeSsPcs,
            'flange_besi_tanjek' => $flangeBesiTanjek,
            'flange_besi_pcs' => $flangeBesiPcs,
            'total_tanjek' => $fittingTanjek + $flangeSsTanjek + $flangeBesiTanjek,
            'total_pcs' => $fittingPcs + $flangeSsPcs + $flangeBesiPcs,
            'created_by' => $this->admin->id,
            'confirmed_by' => $this->admin->id,
            'confirmed_by_name_snapshot' => $this->admin->name,
            'confirmed_at' => now(),
        ]);

        LostWaxOvenBatchReport::create([
            'batch_id' => $batch->id,
            'lcr_report_id' => $this->lcr->id,
            'lcr_report_number_snapshot' => $this->lcr->report_number,
            'rack_label_snapshot' => $this->rack->label,
            'entry_date_snapshot' => '2026-12-19',
            'tanjek_count_snapshot' => $batch->total_tanjek,
            'total_pcs_snapshot' => $batch->total_pcs,
        ]);

        foreach ($specs as $idx => $s) {
            $itemSeq = self::$seq++;
            $code = 'OBW-'.$itemSeq;
            $totalPcs = $s['tanjek'] * $s['pcs_per_tanjek'];

            $plan = ProductionPlan::create([
                'code' => $code,
                'customer' => 'CUST-OB',
                'item_code' => 'IC-'.$itemSeq,
                'item_name' => 'Item '.$itemSeq,
                'aisi' => $s['batch_category'] === LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI ? 'BESI' : '316',
                'size' => '2"',
                'weight' => $s['weight'],
                'po_number' => 'PO-'.$itemSeq,
                'po_quantity' => $totalPcs,
                'qty_planned' => $totalPcs,
                'qty_remaining' => 0,
                'line_number' => $idx + 1,
                'status' => 'planning',
                'product_scope' => $s['scope'],
            ]);

            $line = LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $this->po->id,
                'production_plan_id' => $plan->id,
                'code' => $code,
                'customer' => 'CUST-OB',
                'item_name' => 'Item '.$itemSeq,
                'aisi' => $plan->aisi,
                'size' => '2"',
                'qty_ordered' => $totalPcs,
                'execution_status' => 'COMPLETED',
            ]);

            $tree = LostWaxTree::create([
                'lost_wax_print_order_line_id' => $line->id,
                'rack_id' => $this->rack->id,
                'barcode' => '2191227'.str_pad((string) ($itemSeq % 10000), 4, '0', STR_PAD_LEFT),
                'tree_number' => $idx + 1,
                'quantity' => $totalPcs,
                'status' => 'coating',
                'current_stage' => 'layer_6',
                'production_date' => '2026-12-19',
                'family_code' => '1',
                'daily_sequence' => $itemSeq,
            ]);

            LostWaxOvenBatchItem::create([
                'batch_id' => $batch->id,
                'category' => $s['batch_category'],
                'lcr_report_id' => $this->lcr->id,
                'lcr_report_number_snapshot' => $this->lcr->report_number,
                'lost_wax_tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'production_plan_id' => $plan->id,
                'print_order_line_id' => $line->id,
                'production_code_snapshot' => $code,
                'item_name_snapshot' => 'Item '.$itemSeq,
                'aisi_snapshot' => $plan->aisi,
                'size_snapshot' => '2"',
                'tanjek_count' => $s['tanjek'],
                'pcs_per_tanjek' => $s['pcs_per_tanjek'],
                'total_pcs' => $totalPcs,
                'is_category_anomaly' => false,
            ]);
        }

        return $batch;
    }

    public function test_1_fitting_only_displays_single_row_and_145_factor(): void
    {
        $batch = $this->createBatchWithItems([
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FITTING,
                'scope' => 'FITTING_STAINLESS',
                'weight' => 1.00,
                'tanjek' => 2,
                'pcs_per_tanjek' => 25, // 50 PCS -> 50.00 jadi, 72.50 bruto
            ],
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.oven-batches.print', $batch));
        $res->assertOk()
            ->assertSee('TOTAL BERAT JADI (KG)')
            ->assertSee('TOTAL BERAT BRUTO (KG)')
            ->assertDontSee('TOTAL BERAT NETTO')
            ->assertSee('<td>FITTING</td>', false)
            ->assertDontSee('<td>FL SS</td>', false)
            ->assertDontSee('<td>FL BESI</td>', false)
            ->assertSee('50.00')
            ->assertSee('72.50')
            ->assertDontSee('ESTIMASI BELUM LENGKAP');
    }

    public function test_2_flange_ss_only_displays_single_row_and_120_factor(): void
    {
        $batch = $this->createBatchWithItems([
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS,
                'scope' => 'FLANGE_STAINLESS',
                'weight' => 2.00,
                'tanjek' => 3,
                'pcs_per_tanjek' => 10, // 30 PCS -> 60.00 jadi, 72.00 bruto
            ],
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.oven-batches.print', $batch));
        $res->assertOk()
            ->assertSee('<td>FL SS</td>', false)
            ->assertDontSee('<td>FITTING</td>', false)
            ->assertDontSee('<td>FL BESI</td>', false)
            ->assertSee('60.00')
            ->assertSee('72.00');
    }

    public function test_3_flange_besi_only_displays_single_row_and_120_factor(): void
    {
        $batch = $this->createBatchWithItems([
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI,
                'scope' => 'FLANGE_BESI',
                'weight' => 2.50,
                'tanjek' => 4,
                'pcs_per_tanjek' => 5, // 20 PCS -> 50.00 jadi, 60.00 bruto
            ],
        ]);

        $res = $this->actingAs($this->admin)->get(route('lost-wax.oven-batches.print', $batch));
        $res->assertOk()
            ->assertSee('<td>FL BESI</td>', false)
            ->assertDontSee('<td>FITTING</td>', false)
            ->assertDontSee('<td>FL SS</td>', false)
            ->assertSee('50.00')
            ->assertSee('60.00');
    }

    public function test_4_5_6_and_8_mixed_three_categories_sums_totals_and_matches_pcs(): void
    {
        $batch = $this->createBatchWithItems([
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FITTING,
                'scope' => 'FITTING_STAINLESS',
                'weight' => 1.00,
                'tanjek' => 2,
                'pcs_per_tanjek' => 50, // 100 PCS -> 100.00 jadi, 145.00 bruto
            ],
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS,
                'scope' => 'FLANGE_STAINLESS',
                'weight' => 2.00,
                'tanjek' => 3,
                'pcs_per_tanjek' => 10, // 30 PCS -> 60.00 jadi, 72.00 bruto
            ],
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI,
                'scope' => 'FLANGE_BESI',
                'weight' => 4.00,
                'tanjek' => 1,
                'pcs_per_tanjek' => 10, // 10 PCS -> 40.00 jadi, 48.00 bruto
            ],
        ]);

        // Totals: 6 tanjek, 140 PCS, 200.00 jadi, 265.00 bruto
        $res = $this->actingAs($this->admin)->get(route('lost-wax.oven-batches.print', $batch));
        $res->assertOk()
            ->assertSee('<td>FITTING</td>', false)
            ->assertSee('<td>FL SS</td>', false)
            ->assertSee('<td>FL BESI</td>', false)
            ->assertSee('<td class="text-right font-mono">140</td>', false)
            ->assertSee('200.00')
            ->assertSee('265.00');
    }

    public function test_7_unknown_and_invalid_weights_excluded_from_bruto_while_pcs_preserved(): void
    {
        $batch = $this->createBatchWithItems([
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FITTING,
                'scope' => 'FITTING_STAINLESS',
                'weight' => 1.00,
                'tanjek' => 1,
                'pcs_per_tanjek' => 20, // valid: 20.00 jadi, 29.00 bruto
            ],
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FITTING,
                'scope' => null,
                'weight' => 1.00,
                'tanjek' => 1,
                'pcs_per_tanjek' => 10, // UNKNOWN
            ],
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FLANGE_STAINLESS,
                'scope' => 'FLANGE_STAINLESS',
                'weight' => null,
                'tanjek' => 1,
                'pcs_per_tanjek' => 15, // BERAT TIDAK TERSEDIA
            ],
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI,
                'scope' => 'FLANGE_BESI',
                'weight' => 0.0,
                'tanjek' => 1,
                'pcs_per_tanjek' => 12, // BERAT TIDAK VALID
            ],
            [
                'batch_category' => LostWaxOvenBatchItem::CATEGORY_FLANGE_BESI,
                'scope' => 'FLANGE_BESI',
                'weight' => -2.0,
                'tanjek' => 1,
                'pcs_per_tanjek' => 8, // BERAT TIDAK VALID
            ],
        ]);

        // Existing PCS must be preserved: Fitting 30, FL SS 15, FL BESI 20, TOTAL 65 PCS (5 tanjek)
        // Valid weights only: 20.00 jadi, 29.00 bruto
        $res = $this->actingAs($this->admin)->get(route('lost-wax.oven-batches.print', $batch));
        $res->assertOk()
            ->assertSee('<td class="text-right font-mono">30</td>', false)
            ->assertSee('<td class="text-right font-mono">15</td>', false)
            ->assertSee('<td class="text-right font-mono">20</td>', false)
            ->assertSee('<td class="text-right font-mono">65</td>', false)
            ->assertSee('20.00')
            ->assertSee('29.00')
            ->assertSee('ESTIMASI BELUM LENGKAP:')
            ->assertSee('4 item bermasalah')
            ->assertSee('1 UNKNOWN')
            ->assertSee('1 BERAT TIDAK TERSEDIA')
            ->assertSee('2 BERAT TIDAK VALID');
    }
}
