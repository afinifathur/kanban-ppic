<?php

namespace Tests\Feature\LostWax;

use App\Models\DefectType;
use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Models\FittingStageExecutionDefect;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxKitir;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LostWaxKitirResolverService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxKitirDefectMatrixPhase4Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected static int $seq = 9500;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo([$permPlanning, $permExecution]);

        $this->adminUser = User::factory()->create(['email' => 'admin_phase4@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->bypassRoleGateFix();
    }

    protected function bypassRoleGateFix(): void
    {
        $gate = Gate::getFacadeRoot();
        $ref = new \ReflectionClass($gate);
        $prop = $ref->getProperty('beforeCallbacks');
        $prop->setAccessible(true);
        $prop->setValue($gate, [
            function ($user, $ability) {
                if (method_exists($user, 'hasPermissionTo')) {
                    try {
                        return $user->hasPermissionTo($ability) ? true : null;
                    } catch (\Throwable $e) {
                        return null;
                    }
                }

                return null;
            },
        ]);
    }

    protected function createKitirFixture(int $qty = 100, int $treeCount = 1): array
    {
        $n = self::$seq++;
        $prodCode = "CODE-P4-{$n}";
        $castDate = Carbon::today()->format('Y-m-d');

        $plan = ProductionPlan::create([
            'code' => $prodCode,
            'title' => 'Rencana Fitting Phase 4',
            'item_code' => "ITM-{$n}",
            'item_name' => 'Elbow 90 2" SS304',
            'aisi' => '304',
            'size' => '2"',
            'weight' => 0.50,
            'po_number' => "PO-{$n}",
            'po_quantity' => $qty,
            'qty_planned' => $qty,
            'qty_remaining' => $qty,
            'line_number' => 1,
            'customer' => 'PT Peroni Fitting Test',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'status' => 'active',
        ]);

        $order = LostWaxPrintOrder::create([
            'print_order_number' => "LW-PO-{$n}",
            'scheduled_date' => $castDate,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $order->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'aisi' => '304',
            'size' => $plan->size,
            'qty_ordered' => $qty,
        ]);

        $castingResult = LostWaxCastingResult::create([
            'heat_number' => "H-P4-{$n}",
            'cast_date' => $castDate,
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Tester',
            'total_trees' => $treeCount,
            'total_pcs' => $qty,
            'status' => 'COMPLETED',
            'recorded_by' => $this->adminUser->id,
        ]);

        $trees = [];
        $perTreeQty = (int) floor($qty / $treeCount);
        for ($i = 1; $i <= $treeCount; $i++) {
            $tSeq = self::$seq++;
            $tQty = $i === $treeCount ? ($qty - ($perTreeQty * ($treeCount - 1))) : $perTreeQty;
            $tree = LostWaxTree::create([
                'lost_wax_print_order_line_id' => $line->id,
                'barcode' => sprintf('26%08d', $tSeq),
                'tree_number' => $i,
                'daily_sequence' => $i,
                'production_date' => $castDate,
                'family_code' => '1',
                'require_layer_7' => false,
                'quantity' => $tQty,
                'current_stage' => 'cor',
                'status' => 'active',
                'created_by' => $this->adminUser->id,
            ]);

            LostWaxCastingResultTree::create([
                'lost_wax_casting_result_id' => $castingResult->id,
                'lost_wax_tree_id' => $tree->id,
                'active_tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'production_code' => $prodCode,
                'customer' => $plan->customer,
                'item_name' => $plan->item_name,
                'quantity_pcs' => $tQty,
                'gross_pcs' => $tQty,
                'defect_pcs' => 0,
                'tree_number' => $i,
                'gross_weight' => 50.0,
                'defect_qty' => 0,
            ]);

            $trees[] = $tree;
        }

        $resolver = app(LostWaxKitirResolverService::class);
        $kitir = $resolver->issueOrGetKitir($castingResult, $prodCode, $this->adminUser);

        return [$castingResult, $kitir, $plan, $trees];
    }

    protected function attachFittingItem(
        LostWaxKitir $kitir,
        ProductionPlan $plan,
        int $qty = 100,
        string $status = FittingItem::STATUS_ACTIVE,
        ?string $suffix = null
    ): FittingItem {
        $n = self::$seq++;

        $transfer = FittingTransfer::create([
            'transfer_number' => "TRF-P4-{$n}",
            'transfer_date' => Carbon::today()->format('Y-m-d'),
            'transferred_by' => $this->adminUser->id,
            'total_kitirs' => 1,
            'total_pcs' => $qty,
            'total_weight_kg' => 50.0,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);

        return FittingItem::create([
            'fitting_transfer_id' => $transfer->id,
            'lost_wax_kitir_id' => $kitir->id,
            'active_kitir_id' => $status === FittingItem::STATUS_ACTIVE ? $kitir->id : null,
            'lost_wax_casting_result_id' => $kitir->lost_wax_casting_result_id,
            'production_plan_id' => $plan->id,
            'traveler_number' => $kitir->traveler_number . ($suffix ?? ''),
            'production_code' => $kitir->production_code,
            'heat_number' => $kitir->castingResult->heat_number,
            'item_name' => $plan->item_name,
            'aisi' => '304',
            'size' => '2"',
            'customer' => $plan->customer,
            'qty_transferred' => $qty,
            'weight_kg' => 50.0,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => $status,
        ]);
    }

    protected function createFittingDefectType(string $name, string $department = DefectType::FITTING_CANONICAL_DEPARTMENT, bool $active = true): DefectType
    {
        return DefectType::firstOrCreate(
            ['name' => $name, 'department' => $department],
            ['description' => $name, 'is_active' => $active]
        );
    }

    protected function createExecution(
        FittingItem $item,
        string $stage,
        string $status,
        array $defects = []
    ): FittingStageExecution {
        $totalDefects = array_sum(array_map(fn ($d) => (int) $d['qty'], $defects));

        $exec = FittingStageExecution::create([
            'fitting_item_id' => $item->id,
            'stage' => $stage,
            'checkpoint_code' => $stage . '_' . (self::$seq++),
            'input_qty' => $item->qty_transferred,
            'good_qty' => max(0, $item->qty_transferred - $totalDefects),
            'defect_qty' => $totalDefects,
            'status' => $status,
            'operator_id' => $this->adminUser->id,
            'executed_at' => Carbon::now(),
        ]);

        foreach ($defects as $d) {
            FittingStageExecutionDefect::create([
                'fitting_stage_execution_id' => $exec->id,
                'defect_type_id' => $d['type']->id,
                'qty' => $d['qty'],
            ]);
        }

        return $exec;
    }

    /**
     * Extract all 17 cell values for a given row label from #section-rincian-kerusakan HTML.
     *
     * @return array<int, string>
     */
    protected function extractRowCellsFromHtml(string $html, string $rowLabel): array
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);
        $rows = $xpath->query("//div[@id='section-rincian-kerusakan']//tbody/tr");

        foreach ($rows as $row) {
            $cells = $xpath->query('./td', $row);
            if ($cells->length === 0) {
                continue;
            }
            $label = trim($cells->item(0)->textContent);
            if ($label === $rowLabel) {
                $values = [];
                for ($i = 1; $i < $cells->length; $i++) {
                    $values[] = trim($cells->item($i)->textContent);
                }

                return $values;
            }
        }

        $this->fail("Row '{$rowLabel}' not found in #section-rincian-kerusakan.");
    }

    public function test_01_kitir_renders_rincian_jenis_kerusakan_section_and_17_canonical_columns(): void
    {
        [$castingResult, $kitir] = $this->createKitirFixture();

        $singleResponse = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $singleResponse->assertOk();

        $allResponse = $this->actingAs($this->adminUser)
            ->get("/lost-wax/casting-results/{$castingResult->id}/kitir-all");
        $allResponse->assertOk();

        foreach ([$singleResponse->getContent(), $allResponse->getContent()] as $html) {
            $this->assertStringContainsString('RINCIAN JENIS KERUSAKAN (PCS)', $html);
            $this->assertStringContainsString('id="section-rincian-kerusakan"', $html);
            $this->assertStringContainsString('RUSAK POTONG', $html);
            $this->assertStringContainsString('RUSAK GERINDA', $html);
            $this->assertStringContainsString('RUSAK VIEW', $html);
            $this->assertStringContainsString('BARANG', $html);
            $this->assertStringContainsString('LOGO', $html);
            $this->assertStringContainsString('KASAR', $html);
            $this->assertStringContainsString('KEROPOS', $html);
            $this->assertStringContainsString('PUTUS COR', $html);
            $this->assertStringContainsString('LAINNYA', $html);

            // Verify 17 numeric columns exist per row
            $cells = $this->extractRowCellsFromHtml($html, 'NETTO');
            $this->assertCount(17, $cells);
        }
    }

    public function test_02_rows_render_in_exact_order_netto_kimia_marking_bubut_cnc_qc_gudang_jadi(): void
    {
        [$castingResult, $kitir] = $this->createKitirFixture();

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($response->getContent());
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);
        $rows = $xpath->query("//div[@id='section-rincian-kerusakan']//tbody/tr");

        $labels = [];
        foreach ($rows as $row) {
            $td = $xpath->query('./td[1]', $row)->item(0);
            $labels[] = trim($td->textContent);
        }

        $this->assertSame(['NETTO', 'KIMIA', 'MARKING', 'BUBUT CNC', 'QC', 'GUDANG JADI'], $labels);
    }

    public function test_03_confirmed_stage_execution_defects_populate_exact_cells_on_both_print_and_print_all(): void
    {
        [$castingResult, $kitir, $plan] = $this->createKitirFixture(100);
        $item = $this->attachFittingItem($kitir, $plan, 100);

        $keropos = $this->createFittingDefectType('KEROPOS');
        $rusakViewLogo = $this->createFittingDefectType('RUSAK VIEW - LOGO');
        $bocor = $this->createFittingDefectType('BOCOR');

        $this->createExecution($item, FittingItem::STAGE_NETTO_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $keropos, 'qty' => 3],
            ['type' => $rusakViewLogo, 'qty' => 2],
        ]);
        $this->createExecution($item, FittingItem::STAGE_QC_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $bocor, 'qty' => 4],
        ]);

        foreach ([
            route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]),
            "/lost-wax/casting-results/{$castingResult->id}/kitir-all",
        ] as $url) {
            $response = $this->actingAs($this->adminUser)->get($url);
            $response->assertOk();

            $nettoCells = $this->extractRowCellsFromHtml($response->getContent(), 'NETTO');
            $this->assertSame('3', $nettoCells[0]); // KEROPOS = index 0
            $this->assertSame('2', $nettoCells[5]); // RUSAK VIEW - LOGO = index 5

            $qcCells = $this->extractRowCellsFromHtml($response->getContent(), 'QC');
            $this->assertSame('4', $qcCells[15]); // BOCOR = index 15
        }
    }

    public function test_04_multiple_defects_for_same_stage_and_canonical_column_are_summed(): void
    {
        [$castingResult, $kitir, $plan] = $this->createKitirFixture(100);
        $item = $this->attachFittingItem($kitir, $plan, 100);

        $bocor = $this->createFittingDefectType('BOCOR');
        $bocorTesAlias = $this->createFittingDefectType('BOCOR TES');

        $this->createExecution($item, FittingItem::STAGE_QC_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $bocor, 'qty' => 2],
            ['type' => $bocorTesAlias, 'qty' => 5],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $qcCells = $this->extractRowCellsFromHtml($response->getContent(), 'QC');
        $this->assertSame('7', $qcCells[15]); // BOCOR index 15 = 2 + 5
    }

    public function test_05_zero_cells_render_blank_without_zero_or_dash(): void
    {
        [$castingResult, $kitir, $plan] = $this->createKitirFixture(100);
        $item = $this->attachFittingItem($kitir, $plan, 100);
        $keropos = $this->createFittingDefectType('KEROPOS');

        $this->createExecution($item, FittingItem::STAGE_NETTO_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $keropos, 'qty' => 1],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $nettoCells = $this->extractRowCellsFromHtml($response->getContent(), 'NETTO');
        $this->assertSame('1', $nettoCells[0]);
        for ($i = 1; $i < 17; $i++) {
            $this->assertSame('', $nettoCells[$i]);
        }

        $kimiaCells = $this->extractRowCellsFromHtml($response->getContent(), 'KIMIA');
        foreach ($kimiaCells as $cell) {
            $this->assertSame('', $cell);
        }
    }

    public function test_06_non_confirmed_executions_draft_or_pending_qc_are_excluded(): void
    {
        [$castingResult, $kitir, $plan] = $this->createKitirFixture(100);
        $item = $this->attachFittingItem($kitir, $plan, 100);

        $keropos = $this->createFittingDefectType('KEROPOS');
        $oval = $this->createFittingDefectType('OVAL');

        $this->createExecution($item, FittingItem::STAGE_NETTO_PF, FittingStageExecution::STATUS_WAITING_DEFECT, [
            ['type' => $keropos, 'qty' => 9],
        ]);
        $this->createExecution($item, FittingItem::STAGE_BUBUT_CNC_PF, FittingStageExecution::STATUS_WAITING_QC, [
            ['type' => $oval, 'qty' => 6],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $nettoCells = $this->extractRowCellsFromHtml($response->getContent(), 'NETTO');
        $this->assertSame('', $nettoCells[0]);

        $cncCells = $this->extractRowCellsFromHtml($response->getContent(), 'BUBUT CNC');
        $this->assertSame('', $cncCells[14]);
    }

    public function test_07_historical_aliases_map_to_canonical_columns(): void
    {
        [$castingResult, $kitir, $plan] = $this->createKitirFixture(100);
        $item = $this->attachFittingItem($kitir, $plan, 100);

        $putus = $this->createFittingDefectType('PUTUS');
        $rangkaianBocor = $this->createFittingDefectType('RANGKAIAN BOCOR');
        $dratBlong = $this->createFittingDefectType('DRAT BLONG');

        $this->createExecution($item, FittingItem::STAGE_NETTO_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $putus, 'qty' => 2],
            ['type' => $rangkaianBocor, 'qty' => 3],
        ]);
        $this->createExecution($item, FittingItem::STAGE_BUBUT_CNC_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $dratBlong, 'qty' => 4],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $nettoCells = $this->extractRowCellsFromHtml($response->getContent(), 'NETTO');
        $this->assertSame('2', $nettoCells[1]);  // PUTUS COR = index 1
        $this->assertSame('3', $nettoCells[15]); // BOCOR = index 15

        $cncCells = $this->extractRowCellsFromHtml($response->getContent(), 'BUBUT CNC');
        $this->assertSame('4', $cncCells[11]); // RUSAK DRAT = index 11
    }

    public function test_08_retired_rusak_view_is_excluded_from_matrix(): void
    {
        [$castingResult, $kitir, $plan] = $this->createKitirFixture(100);
        $item = $this->attachFittingItem($kitir, $plan, 100);

        $retiredRusakView = $this->createFittingDefectType('RUSAK VIEW', DefectType::FITTING_CANONICAL_DEPARTMENT, false);

        $this->createExecution($item, FittingItem::STAGE_KIMIA, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $retiredRusakView, 'qty' => 5],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $kimiaCells = $this->extractRowCellsFromHtml($response->getContent(), 'KIMIA');
        foreach ($kimiaCells as $cell) {
            $this->assertSame('', $cell);
        }
    }

    public function test_09_sand_casting_defect_types_are_excluded_from_matrix(): void
    {
        [$castingResult, $kitir, $plan] = $this->createKitirFixture(100);
        $item = $this->attachFittingItem($kitir, $plan, 100);

        $sandCastingKeropos = $this->createFittingDefectType('KEROPOS', 'netto', true);

        $this->createExecution($item, FittingItem::STAGE_NETTO_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $sandCastingKeropos, 'qty' => 8],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $nettoCells = $this->extractRowCellsFromHtml($response->getContent(), 'NETTO');
        $this->assertSame('', $nettoCells[0]);
    }

    public function test_10_cancelled_or_void_fitting_item_is_excluded_only_active_fitting_item_is_counted(): void
    {
        [$castingResult, $kitir, $plan] = $this->createKitirFixture(100);

        $cancelledItem = $this->attachFittingItem($kitir, $plan, 100, FittingItem::STATUS_CANCELLED, '-OLD');
        $activeItem = $this->attachFittingItem($kitir, $plan, 100, FittingItem::STATUS_ACTIVE, '-ACT');

        $keropos = $this->createFittingDefectType('KEROPOS');

        $this->createExecution($cancelledItem, FittingItem::STAGE_NETTO_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $keropos, 'qty' => 11],
        ]);
        $this->createExecution($activeItem, FittingItem::STAGE_NETTO_PF, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $keropos, 'qty' => 2],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $nettoCells = $this->extractRowCellsFromHtml($response->getContent(), 'NETTO');
        $this->assertSame('2', $nettoCells[0]);
    }

    public function test_11_lost_wax_tree_defects_are_ignored_in_favor_of_fitting_stage_execution_defects(): void
    {
        [$castingResult, $kitir, $plan, $trees] = $this->createKitirFixture(100);
        $this->attachFittingItem($kitir, $plan, 100);

        $this->createFittingDefectType('KEROPOS');
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $trees[0]->id,
            'stage' => 'cor',
            'defect_context' => LostWaxTreeDefect::CONTEXT_PRE_SIAP_COR,
            'defect_qty' => 15,
            'defect_reason' => 'KEROPOS',
            'recorded_by' => $this->adminUser->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $kitir->production_code]));
        $response->assertOk();

        $nettoCells = $this->extractRowCellsFromHtml($response->getContent(), 'NETTO');
        $this->assertSame('', $nettoCells[0]);
    }

    public function test_12_multi_tree_single_kitir_does_not_double_count_defects(): void
    {
        [$castingResult, $kitir, $plan, $trees] = $this->createKitirFixture(120, 3);
        $this->assertCount(3, $trees);

        $item = $this->attachFittingItem($kitir, $plan, 120);
        $rusakCor = $this->createFittingDefectType('RUSAK COR');

        $this->createExecution($item, FittingItem::STAGE_MARKING, FittingStageExecution::STATUS_CONFIRMED, [
            ['type' => $rusakCor, 'qty' => 3],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get("/lost-wax/casting-results/{$castingResult->id}/kitir-all");
        $response->assertOk();

        $markingCells = $this->extractRowCellsFromHtml($response->getContent(), 'MARKING');
        $this->assertSame('3', $markingCells[8]); // RUSAK COR = index 8, counted once (not 3x3=9)
    }
}
