<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportRevision;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LayerControlReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxLayerControlReportPhaseLcr3aTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected LostWaxCoatingRack $rack;

    protected LostWaxPrintOrderLine $line;

    protected static int $seq = 6100;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->syncPermissions([$accessPlanning, $accessExecution]);

        $this->user = User::factory()->create(['email' => 'admin_lcr3a@peroniks.com']);
        $this->user->assignRole('admin');

        $this->rack = LostWaxCoatingRack::create([
            'rack_number' => 5,
            'label' => 'RAK-05',
            'status' => 'active',
        ]);

        $plan = ProductionPlan::create([
            'code' => 'FIT-LCR3A-01',
            'customer' => 'CUST-LCR3A',
            'item_code' => 'ITEM-LCR3A',
            'item_name' => 'Elbow 3A',
            'aisi' => 'CF8M',
            'size' => '2 Inch',
            'weight' => 1.5,
            'po_number' => 'PO-LCR3A',
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-LCR3A',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->user->id,
        ]);

        $this->line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 100,
            'execution_status' => 'COMPLETED',
        ]);
    }

    protected function createReadyTree(string $entryDate = '2026-12-08'): LostWaxTree
    {
        $seq = self::$seq++;

        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $this->line->id,
            'rack_id' => $this->rack->id,
            'tree_number' => $seq,
            'barcode' => 'LWT-3A-'.$seq,
            'quantity' => 40,
            'current_stage' => 'layer_1',
            'status' => 'generated',
            'require_layer_7' => false,
            'production_date' => $entryDate,
            'family_code' => '1',
            'daily_sequence' => $seq,
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->user->id,
            'scanned_at' => Carbon::parse($entryDate.' 09:00:00', LayerControlReportService::TIMEZONE),
        ]);

        return $tree;
    }

    public function test_index_renders_sand_selection_without_default_and_preview_button_disabled(): void
    {
        $this->createReadyTree();

        $resp = $this->actingAs($this->user)
            ->get(route('lost-wax.layer-control-reports.index', [
                'entry_date' => '2026-12-08',
                'rack_id' => $this->rack->id,
            ]))
            ->assertOk();

        $resp->assertSee('Pilih Formula SAND', false);
        $resp->assertSee('Option A — ZIRCON', false);
        $resp->assertSee('Option B — AURORA', false);
        $resp->assertSee('Option C — MANUAL', false);
        $resp->assertSee('id="btnPreviewReport" disabled', false);
        $this->assertNull($resp->viewData('selectedSandOption'));
    }

    public function test_missing_or_invalid_sand_option_is_rejected_on_preview_and_confirm(): void
    {
        $tree = $this->createReadyTree();

        // Missing on preview
        $this->actingAs($this->user)
            ->postJson(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'tree_ids' => [$tree->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sand_formula_option']);

        // Invalid on preview
        $this->actingAs($this->user)
            ->postJson(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'INVALID_SAND',
                'tree_ids' => [$tree->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sand_formula_option']);

        // Missing on confirm
        $this->actingAs($this->user)
            ->postJson(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'tree_ids' => [$tree->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sand_formula_option']);
    }

    public function test_preview_returns_exact_seven_sand_values_for_zircon_aurora_and_manual(): void
    {
        $tree = $this->createReadyTree();

        // ZIRCON
        $respZircon = $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$tree->id],
            ])
            ->assertOk();

        $previewZircon = $respZircon->viewData('previewData');
        $this->assertEquals('ZIRCON', $previewZircon['sand_formula_option']);
        $this->assertSame([
            'ZIRCON',
            'ZIRCON / 60 S',
            '60 S / 35 S',
            '60 S / 35 S / 22 S',
            '35 S / 22 S',
            '22 S / MF',
            'MF',
        ], array_column($previewZircon['layers'], 'sand_value'));

        // AURORA
        $respAurora = $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'AURORA',
                'tree_ids' => [$tree->id],
            ])
            ->assertOk();

        $previewAurora = $respAurora->viewData('previewData');
        $this->assertEquals('AURORA', $previewAurora['sand_formula_option']);
        $this->assertSame([
            'AURORA',
            '60 S / 35 S',
            '35 S',
            '35 S / 22 S',
            '22 S',
            '22 S / MF',
            'MF',
        ], array_column($previewAurora['layers'], 'sand_value'));

        // MANUAL
        $respManual = $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'MANUAL',
                'tree_ids' => [$tree->id],
            ])
            ->assertOk();

        $previewManual = $respManual->viewData('previewData');
        $this->assertEquals('MANUAL', $previewManual['sand_formula_option']);
        $this->assertSame(['', '', '', '', '', '', ''], array_column($previewManual['layers'], 'sand_value'));
    }

    public function test_confirm_persists_selected_sand_formula_and_initial_rev_00_atomically(): void
    {
        $tree = $this->createReadyTree();

        $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'AURORA',
                'tree_ids' => [$tree->id],
                'idempotency_key' => 'lcr-3a-confirm-aurora',
            ])
            ->assertRedirect();

        $report = LostWaxLayerControlReport::firstOrFail();
        $this->assertEquals('AURORA', $report->sand_formula_option);

        $rev0 = LostWaxLayerControlReportRevision::where('report_id', $report->id)->firstOrFail();
        $this->assertEquals(0, $rev0->revision_number);
        $this->assertEquals('AURORA', $rev0->new_sand_option);
        $this->assertEquals('AURORA', $rev0->snapshot_payload['sand_values'][1]);
    }

    /**
     * Extract table cell text rows from rendered HTML using DOMXPath.
     *
     * @return array<int, array<int, string>>
     */
    protected function extractTableRows(string $html, string $tableXpath): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($dom);
        $rows = [];
        foreach ($xpath->query($tableXpath.'//tbody/tr') as $tr) {
            $cells = [];
            foreach ($xpath->query('./td', $tr) as $td) {
                $cells[] = trim(preg_replace('/\s+/', ' ', $td->textContent));
            }
            if (! empty($cells)) {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    public function test_rendered_preview_places_sand_only_in_sand_column_for_aurora_zircon_and_manual(): void
    {
        $tree = $this->createReadyTree();

        // 1. AURORA preview
        $htmlAurora = $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'AURORA',
                'tree_ids' => [$tree->id],
            ])
            ->assertOk()
            ->getContent();

        $rowsAurora = $this->extractTableRows($htmlAurora, "//table[.//th[normalize-space()='Viscosity']]");
        $this->assertCount(7, $rowsAurora);
        $this->assertSame(['AURORA', '60 S / 35 S', '35 S', '35 S / 22 S', '22 S', '22 S / MF', 'MF'], array_column($rowsAurora, 4));
        $this->assertSame(['', '', '', '', '', '', ''], array_column($rowsAurora, 3)); // Viscosity empty
        $this->assertSame(['', '', '', '', '', '', ''], array_column($rowsAurora, 6)); // Room Temp empty

        // 2. ZIRCON preview
        $htmlZircon = $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$tree->id],
            ])
            ->assertOk()
            ->getContent();

        $rowsZircon = $this->extractTableRows($htmlZircon, "//table[.//th[normalize-space()='Viscosity']]");
        $this->assertSame(['ZIRCON', 'ZIRCON / 60 S', '60 S / 35 S', '60 S / 35 S / 22 S', '35 S / 22 S', '22 S / MF', 'MF'], array_column($rowsZircon, 4));
        $this->assertSame(['', '', '', '', '', '', ''], array_column($rowsZircon, 3));
        $this->assertSame(['', '', '', '', '', '', ''], array_column($rowsZircon, 6));

        // 3. MANUAL preview
        $htmlManual = $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'MANUAL',
                'tree_ids' => [$tree->id],
            ])
            ->assertOk()
            ->getContent();

        $rowsManual = $this->extractTableRows($htmlManual, "//table[.//th[normalize-space()='Viscosity']]");
        $this->assertSame(['', '', '', '', '', '', ''], array_column($rowsManual, 4));
    }

    public function test_rendered_pdf_uses_saved_and_active_revision_sand_formula_and_kabag_fitting_signature(): void
    {
        $service = app(LayerControlReportService::class);
        $this->user->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate([
            'name' => LayerControlReportService::PERMISSION_REVISE_REPORT,
            'guard_name' => 'web',
        ]));

        // 1. AURORA confirm -> print
        $tAurora = $this->createReadyTree();
        $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'AURORA',
                'tree_ids' => [$tAurora->id],
            ])
            ->assertRedirect();

        $repAurora = LostWaxLayerControlReport::latest('id')->firstOrFail();
        $pdfAurora = $this->actingAs($this->user)
            ->get(route('lost-wax.layer-control-reports.print', $repAurora))
            ->assertOk()
            ->assertSee('Kabag Fitting')
            ->assertDontSee('Leader Lapisan')
            ->getContent();

        $auroraSandRows = $this->extractTableRows($pdfAurora, "//table[contains(@class, 'lower-table')]");
        $this->assertCount(7, $auroraSandRows);
        $this->assertSame(['AURORA', '60 S / 35 S', '35 S', '35 S / 22 S', '22 S', '22 S / MF', 'MF'], array_column($auroraSandRows, 4));

        // 2. ZIRCON confirm -> print -> revise to MANUAL -> print uses active revision MANUAL
        $tZircon = $this->createReadyTree();
        $this->actingAs($this->user)
            ->post(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$tZircon->id],
            ])
            ->assertRedirect();

        $repZircon = LostWaxLayerControlReport::latest('id')->firstOrFail();
        $pdfZircon = $this->actingAs($this->user)
            ->get(route('lost-wax.layer-control-reports.print', $repZircon))
            ->assertOk()
            ->getContent();
        $zirconSandRows = $this->extractTableRows($pdfZircon, "//table[contains(@class, 'lower-table')]");
        $this->assertSame(['ZIRCON', 'ZIRCON / 60 S', '60 S / 35 S', '60 S / 35 S / 22 S', '35 S / 22 S', '22 S / MF', 'MF'], array_column($zirconSandRows, 4));

        $service->createRevision($repZircon, 'MANUAL', 'Ubah ke manual lapangan', $this->user);
        $pdfManualRev = $this->actingAs($this->user)
            ->get(route('lost-wax.layer-control-reports.print', $repZircon))
            ->assertOk()
            ->getContent();
        $manualSandRows = $this->extractTableRows($pdfManualRev, "//table[contains(@class, 'lower-table')]");
        $this->assertSame(['', '', '', '', '', '', ''], array_column($manualSandRows, 4));

        // 3. Historical NULL report prints safely without modifying DB
        $tLegacy = $this->createReadyTree();
        $legacyReport = $service->confirmReport($this->rack->id, '2026-12-08', [$tLegacy->id], $this->user, null, null);
        $this->assertNull($legacyReport->sand_formula_option);

        $this->actingAs($this->user)
            ->get(route('lost-wax.layer-control-reports.print', $legacyReport))
            ->assertOk()
            ->assertSee('Kabag Fitting');
        $this->assertNull($legacyReport->fresh()->sand_formula_option);
    }

    public function test_print_and_preview_calculate_isi_as_total_pcs_divided_by_tanjek_without_altering_totals_or_layers(): void
    {
        $service = app(LayerControlReportService::class);
        $entryDate = '2026-12-08';

        $createGroupTrees = function (string $code, int $tanjekCount, int $qtyPerTree) use ($entryDate): array {
            $plan = ProductionPlan::create([
                'code' => $code,
                'customer' => 'CUST-ISI',
                'item_code' => 'ITEM-'.$code,
                'item_name' => 'Item '.$code,
                'aisi' => 'CF8M',
                'size' => '2 Inch',
                'weight' => 1.5,
                'po_number' => 'PO-'.$code,
                'po_quantity' => 500,
                'qty_planned' => 500,
                'qty_remaining' => 500,
                'line_number' => 1,
                'status' => 'planning',
                'product_scope' => 'FITTING_STAINLESS',
            ]);

            $po = LostWaxPrintOrder::create([
                'print_order_number' => 'PO-LW-'.$code,
                'scheduled_date' => $entryDate,
                'status' => 'ISSUED',
                'created_by' => $this->user->id,
            ]);

            $line = LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $po->id,
                'production_plan_id' => $plan->id,
                'code' => $plan->code,
                'customer' => $plan->customer,
                'item_name' => $plan->item_name,
                'aisi' => $plan->aisi,
                'size' => $plan->size,
                'qty_ordered' => 500,
                'execution_status' => 'COMPLETED',
            ]);

            $ids = [];
            for ($i = 0; $i < $tanjekCount; $i++) {
                $seq = self::$seq++;
                $tree = LostWaxTree::create([
                    'lost_wax_print_order_line_id' => $line->id,
                    'rack_id' => $this->rack->id,
                    'tree_number' => $seq,
                    'barcode' => 'LWT-ISI-'.$seq,
                    'quantity' => $qtyPerTree,
                    'current_stage' => 'layer_1',
                    'status' => 'generated',
                    'require_layer_7' => false,
                    'production_date' => $entryDate,
                    'family_code' => '1',
                    'daily_sequence' => $seq,
                ]);
                LostWaxScanEvent::create([
                    'tree_id' => $tree->id,
                    'barcode' => $tree->barcode,
                    'stage' => 'layer_1',
                    'result' => 'success',
                    'operator_id' => $this->user->id,
                    'scanned_at' => Carbon::parse($entryDate.' 09:00:00', LayerControlReportService::TIMEZONE),
                ]);
                $ids[] = $tree->id;
            }

            return $ids;
        };

        // 4 tanjek * 48 = 192 PCS (ISI = 48)
        // 2 tanjek * 12 = 24 PCS  (ISI = 12)
        // 8 tanjek * 16 = 128 PCS (ISI = 16)
        $treeIds = array_merge(
            $createGroupTrees('ISI-CODE-192', 4, 48),
            $createGroupTrees('ISI-CODE-024', 2, 12),
            $createGroupTrees('ISI-CODE-128', 8, 16)
        );

        $report = $service->confirmReport($this->rack->id, $entryDate, $treeIds, $this->user, null, 'ZIRCON');

        $html = $this->actingAs($this->user)
            ->get(route('lost-wax.layer-control-reports.print', $report))
            ->assertOk()
            ->getContent();

        $upperRows = $this->extractTableRows($html, "//table[contains(@class, 'excel-table') and .//th[normalize-space()='TANJEK']]");
        $byCode = [];
        foreach ($upperRows as $r) {
            $byCode[$r[1]] = $r;
        }

        // Columns: 0=NO, 1=KODE, 2=ITEM, 3=AISI, 4=SIZE, 5=TANJEK, 6=ISI, 7=TOTAL(PCS), 8..14=L1..L7
        $this->assertEquals('4', $byCode['ISI-CODE-192'][5]);
        $this->assertEquals('48', $byCode['ISI-CODE-192'][6]);
        $this->assertEquals('192', $byCode['ISI-CODE-192'][7]);
        $this->assertEquals('192', $byCode['ISI-CODE-192'][8]);

        $this->assertEquals('2', $byCode['ISI-CODE-024'][5]);
        $this->assertEquals('12', $byCode['ISI-CODE-024'][6]);
        $this->assertEquals('24', $byCode['ISI-CODE-024'][7]);
        $this->assertEquals('24', $byCode['ISI-CODE-024'][8]);

        $this->assertEquals('8', $byCode['ISI-CODE-128'][5]);
        $this->assertEquals('16', $byCode['ISI-CODE-128'][6]);
        $this->assertEquals('128', $byCode['ISI-CODE-128'][7]);
        $this->assertEquals('128', $byCode['ISI-CODE-128'][8]);

        // Edge cases: zero tanjek & non-exact division (no silent rounding)
        $zeroCalc = $service->resolveGroupedIsiPerTanjek(100, 0);
        $this->assertNull($zeroCalc['isi_pcs']);
        $this->assertSame('-', $zeroCalc['isi_display']);
        $this->assertFalse($zeroCalc['is_exact_division']);

        $nonExactCalc = $service->resolveGroupedIsiPerTanjek(97, 2);
        $this->assertSame(48.5, $nonExactCalc['isi_pcs']);
        $this->assertSame('48.5', $nonExactCalc['isi_display']);
        $this->assertFalse($nonExactCalc['is_exact_division']);
    }
}
