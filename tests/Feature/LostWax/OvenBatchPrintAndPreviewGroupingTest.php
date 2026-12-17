<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\OvenBatchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OvenBatchPrintAndPreviewGroupingTest extends TestCase
{
    use RefreshDatabase;

    private User $authorizedUser;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $permExecution = Permission::firstOrCreate([
            'name' => 'access_execution',
            'guard_name' => 'web',
        ]);
        $adminRole = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]);
        $adminRole->givePermissionTo($permExecution);

        $this->authorizedUser = User::factory()->create(['name' => 'Admin PPIC Oven Grouping']);
        $this->authorizedUser->assignRole($adminRole);
    }

    private function makeTreeItem(
        LostWaxLayerControlReport $report,
        string $code,
        string $scope,
        string $aisi,
        string $itemName,
        int $qty
    ): void {
        $n = $this->seq++;

        $plan = ProductionPlan::create([
            'po_number' => 'PO-GRP-'.$n,
            'code' => $code,
            'item_code' => 'ITM-GRP-'.$n,
            'item_name' => $itemName,
            'aisi' => $aisi,
            'size' => '1"',
            'qty_planned' => 100,
            'qty_remaining' => 0,
            'line_number' => $n,
            'weight' => 1.0,
            'product_scope' => $scope,
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-GRP-'.$n,
            'scheduled_date' => '2026-12-14',
            'status' => 'ISSUED',
            'created_by' => $this->authorizedUser->id,
        ]);

        $line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'item_name' => $plan->item_name,
            'aisi' => $aisi,
            'size' => '1"',
            'qty_ordered' => 100,
        ]);

        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $n,
            'daily_sequence' => $n,
            'barcode' => sprintf('880000%04d', $n),
            'production_date' => '2026-12-14',
            'family_code' => '1',
            'quantity' => $qty,
            'status' => 'generated',
            'current_stage' => 'layer_6',
            'require_layer_7' => false,
            'rack_id' => $report->rack_id,
        ]);

        LostWaxLayerControlReportItem::create([
            'report_id' => $report->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'production_code_snapshot' => $line->code,
            'item_name_snapshot' => $line->item_name,
            'aisi_snapshot' => $aisi,
            'size_snapshot' => '1"',
            'product_category' => 'FITTING',
            'original_qty' => $qty,
            'total_defect_qty' => 0,
            'isi_qty' => $qty,
            'layer_1_qty' => $qty,
            'layer_1_at' => '2026-12-14 08:00:00',
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_6',
            'result' => 'success',
            'scanned_qty' => $qty,
            'scanned_at' => Carbon::parse('2026-12-14 13:30:00', 'Asia/Jakarta'),
            'operator_id' => $this->authorizedUser->id,
        ]);
    }

    private function makeLcr(int $rackNum): LostWaxLayerControlReport
    {
        $rack = LostWaxCoatingRack::create([
            'rack_number' => $rackNum,
            'label' => 'Coating Rack '.str_pad((string) $rackNum, 2, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);

        return LostWaxLayerControlReport::create([
            'report_number' => 'LCR-20261214-'.str_pad((string) $rackNum, 4, '0', STR_PAD_LEFT),
            'rack_id' => $rack->id,
            'rack_label_snapshot' => $rack->label,
            'entry_date' => '2026-12-14',
            'status' => 'CONFIRMED',
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 20,
            'fitting_tanjek' => 1,
            'fitting_pcs' => 20,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->authorizedUser->id,
            'confirmed_by' => $this->authorizedUser->id,
            'confirmed_by_name_snapshot' => $this->authorizedUser->name,
            'confirmed_at' => now(),
        ]);
    }

    public function test_preview_and_print_group_into_five_material_sections_with_exact_subtotals_and_no_duplicates(): void
    {
        $lcr = $this->makeLcr(11);

        // A. FITTING 304 (even if item_name mentions 316/FLANGE, must follow category + AISI)
        $this->makeTreeItem($lcr, 'FIT304-A1', 'FITTING_STAINLESS', '304', 'HEX NIPPLE 316 STYLE', 40);
        $this->makeTreeItem($lcr, 'FIT304-A2', 'FITTING_STAINLESS', 'SS 304', 'ELBOW 90', 20);
        // B. FITTING 316
        $this->makeTreeItem($lcr, 'FIT316-B1', 'FITTING_STAINLESS', '316', 'TEE 304 LOOKALIKE', 30);
        $this->makeTreeItem($lcr, 'FIT316-B2', 'FITTING_STAINLESS', 'AISI 316', 'UNION', 15);
        // C. FLANGE 304
        $this->makeTreeItem($lcr, 'FLG304-C1', 'FLANGE_STAINLESS', '304', 'SQUARE FLANGE', 32);
        // D. FLANGE 316
        $this->makeTreeItem($lcr, 'FLG316-D1', 'FLANGE_STAINLESS', '316', 'JIS 5K FLANGE', 24);
        // E. FLANGE BESI
        $this->makeTreeItem($lcr, 'FLGBS-E1', 'FLANGE_BESI', 'CS Q235', 'JIS 10K NS', 10);
        $this->makeTreeItem($lcr, 'FLGBS-E2', 'FLANGE_BESI', 'Q235', 'JIS 10K WELD', 12);

        // Totals: 8 tanjek, 183 PCS
        // A: 2 tanjek, 60 PCS
        // B: 2 tanjek, 45 PCS
        // C: 1 tanjek, 32 PCS
        // D: 1 tanjek, 24 PCS
        // E: 2 tanjek, 22 PCS

        $preview = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.oven-batches.preview'), [
                'lcr_ids' => [$lcr->id],
                'notes' => 'UAT 5 Kelompok',
            ]);

        $preview->assertOk();
        $previewHtml = $preview->getContent();

        $preview->assertSee('A. FITTING 304');
        $preview->assertSee('B. FITTING 316');
        $preview->assertSee('C. FLANGE 304');
        $preview->assertSee('D. FLANGE 316');
        $preview->assertSee('E. FLANGE BESI');
        $preview->assertDontSee('MATERIAL BELUM TERKLASIFIKASI');

        $preview->assertSee('Subtotal FITTING 304');
        $preview->assertSee('Subtotal FITTING 316');
        $preview->assertSee('Subtotal FLANGE 304');
        $preview->assertSee('Subtotal FLANGE 316');
        $preview->assertSee('Subtotal FLANGE BESI');

        foreach (['FIT304-A1', 'FIT304-A2', 'FIT316-B1', 'FIT316-B2', 'FLG304-C1', 'FLG316-D1', 'FLGBS-E1', 'FLGBS-E2'] as $code) {
            $this->assertSame(1, substr_count($previewHtml, $code), "Preview should show {$code} exactly once");
        }

        // Confirm batch and verify print page
        $batch = app(OvenBatchService::class)->confirmBatch([$lcr->id], $this->authorizedUser, 'UAT 5 Kelompok');

        $print = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.oven-batches.print', $batch));

        $print->assertOk();
        $printHtml = $print->getContent();

        $print->assertSee('A. FITTING 304');
        $print->assertSee('B. FITTING 316');
        $print->assertSee('C. FLANGE 304');
        $print->assertSee('D. FLANGE 316');
        $print->assertSee('E. FLANGE BESI');
        $print->assertDontSee('MATERIAL BELUM TERKLASIFIKASI');

        $print->assertSee('SUBTOTAL FITTING 304');
        $print->assertSee('SUBTOTAL FITTING 316');
        $print->assertSee('SUBTOTAL FLANGE 304');
        $print->assertSee('SUBTOTAL FLANGE 316');
        $print->assertSee('SUBTOTAL FLANGE BESI');

        // Preserve existing table columns & print styles
        $print->assertSee('TUANG');
        $print->assertSee('SALDO RANGKAI');
        $print->assertSee('PROSES TGL');
        $print->assertSee('size: A4 portrait;');
        $print->assertSee('#36EB78');

        foreach (['FIT304-A1', 'FIT304-A2', 'FIT316-B1', 'FIT316-B2', 'FLG304-C1', 'FLG316-D1', 'FLGBS-E1', 'FLGBS-E2'] as $code) {
            $this->assertSame(1, substr_count($printHtml, $code), "Print should show {$code} exactly once");
        }

        // Verify section ordering & per-section NO reset + exact subtotals in print HTML
        $posA = strpos($printHtml, 'A. FITTING 304');
        $posB = strpos($printHtml, 'B. FITTING 316');
        $posC = strpos($printHtml, 'C. FLANGE 304');
        $posD = strpos($printHtml, 'D. FLANGE 316');
        $posE = strpos($printHtml, 'E. FLANGE BESI');
        $this->assertTrue($posA < $posB && $posB < $posC && $posC < $posD && $posD < $posE);

        $sectionA = substr($printHtml, $posA, $posB - $posA);
        $this->assertStringContainsString('FIT304-A1', $sectionA);
        $this->assertStringContainsString('FIT304-A2', $sectionA);
        $this->assertStringNotContainsString('FIT316-B1', $sectionA);
        $this->assertStringContainsString('<td class="text-right font-mono">2</td>', $sectionA);
        $this->assertStringContainsString('<td class="text-right font-mono">60</td>', $sectionA);

        $sectionB = substr($printHtml, $posB, $posC - $posB);
        $this->assertStringContainsString('FIT316-B1', $sectionB);
        $this->assertStringContainsString('FIT316-B2', $sectionB);
        $this->assertStringContainsString('<td class="text-center font-mono">1</td>', $sectionB);
        $this->assertStringContainsString('<td class="text-right font-mono">2</td>', $sectionB);
        $this->assertStringContainsString('<td class="text-right font-mono">45</td>', $sectionB);

        // Verify overall totals preserved & bottom summary uses 3 merged categories
        $this->assertSame(8, (int) $batch->total_tanjek);
        $this->assertSame(183, (int) $batch->total_pcs);
        $this->assertStringContainsString('<td class="text-right font-mono">183</td>', $printHtml);
        $this->assertStringContainsString('<td>FITTING</td>', $printHtml);
        $this->assertStringContainsString('<td>FL SS</td>', $printHtml);
        $this->assertStringContainsString('<td>FL BESI</td>', $printHtml);
        $this->assertStringContainsString('<td class="text-right font-mono">105</td>', $printHtml);
        $this->assertStringContainsString('<td class="text-right font-mono">56</td>', $printHtml);
        $this->assertStringContainsString('<td class="text-right font-mono">22</td>', $printHtml);
    }

    public function test_unclassified_stainless_aisi_is_preserved_in_unclassified_section_on_preview_and_print(): void
    {
        $lcr = $this->makeLcr(12);

        $this->makeTreeItem($lcr, 'FIT304-OK', 'FITTING_STAINLESS', '304', 'HEX NIPPLE', 25);
        $this->makeTreeItem($lcr, 'FIT-UNK-1', 'FITTING_STAINLESS', '201', 'SPECIAL NIPPLE', 15);
        $this->makeTreeItem($lcr, 'FLG-EMPTY-1', 'FLANGE_STAINLESS', '', 'SPECIAL FLANGE', 10);

        $preview = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.oven-batches.preview'), [
                'lcr_ids' => [$lcr->id],
            ]);

        $preview->assertOk();
        $preview->assertSee('MATERIAL BELUM TERKLASIFIKASI');
        $preview->assertSee('FIT-UNK-1');
        $preview->assertSee('FLG-EMPTY-1');
        $this->assertSame(1, substr_count($preview->getContent(), 'FIT-UNK-1'));
        $this->assertSame(1, substr_count($preview->getContent(), 'FLG-EMPTY-1'));

        $batch = app(OvenBatchService::class)->confirmBatch([$lcr->id], $this->authorizedUser);

        $print = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.oven-batches.print', $batch));

        $print->assertOk();
        $print->assertSee('F. MATERIAL BELUM TERKLASIFIKASI');
        $print->assertSee('BELUM TERKLASIFIKASI');
        $print->assertSee('FIT-UNK-1');
        $print->assertSee('FLG-EMPTY-1');
        $this->assertSame(1, substr_count($print->getContent(), 'FIT-UNK-1'));
        $this->assertSame(1, substr_count($print->getContent(), 'FLG-EMPTY-1'));
        $this->assertSame(3, (int) $batch->total_tanjek);
        $this->assertSame(50, (int) $batch->total_pcs);
    }
}
