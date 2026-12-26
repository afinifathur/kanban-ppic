<?php

namespace Tests\Feature\Fitting;

use App\Models\DefectType;
use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Models\FittingStageExecutionDefect;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LostWaxKitirResolverService;
use Carbon\Carbon;
use Database\Seeders\FittingDefectTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FittingDefectStandardizationPhase5IntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected static int $seq = 9800;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FittingDefectTypesSeeder::class);

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $permVerifyQc = Permission::firstOrCreate(['name' => 'verify_fitting_qc', 'guard_name' => 'web']);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo([$permPlanning, $permExecution, $permVerifyQc]);

        $this->adminUser = User::factory()->create(['email' => 'admin_phase5@peroniks.com']);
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
            if (trim($cells->item(0)->textContent) === $rowLabel) {
                $values = [];
                for ($i = 1; $i < $cells->length; $i++) {
                    $values[] = trim($cells->item($i)->textContent);
                }

                return $values;
            }
        }

        $this->fail("Row '{$rowLabel}' not found in #section-rincian-kerusakan.");
    }

    public function test_phase5_end_to_end_ppic_qc_report_and_kitir_reconciliation(): void
    {
        // A. Master Consistency Check + Seeder Idempotency
        $this->seed(FittingDefectTypesSeeder::class);

        $activeCanonical = DefectType::query()
            ->where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)
            ->where('is_active', true)
            ->pluck('name')
            ->all();

        $this->assertCount(17, $activeCanonical);
        foreach (DefectType::FITTING_STANDARD_CATEGORIES as $expectedName) {
            $this->assertContains($expectedName, $activeCanonical);
        }

        $retiredRusakView = DefectType::where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)
            ->where('name', 'RUSAK VIEW')
            ->first();
        if ($retiredRusakView) {
            $this->assertFalse((bool) $retiredRusakView->is_active);
        }

        // B. Create Lost Wax -> Fitting Kitir Fixture
        $n = self::$seq++;
        $qty = 100;
        $castDate = Carbon::today()->format('Y-m-d');
        $prodCode = "CODE-P5-{$n}";

        $plan = ProductionPlan::create([
            'code' => $prodCode,
            'title' => 'Rencana Phase 5 Integration',
            'item_code' => "ITM-P5-{$n}",
            'item_name' => 'Tee Equal 1" SS304',
            'aisi' => '304',
            'size' => '1"',
            'weight' => 0.40,
            'po_number' => "PO-P5-{$n}",
            'po_quantity' => $qty,
            'qty_planned' => $qty,
            'qty_remaining' => $qty,
            'line_number' => 1,
            'customer' => 'PT Peroni Phase 5',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'status' => 'active',
        ]);

        $order = LostWaxPrintOrder::create([
            'print_order_number' => "LW-PO-P5-{$n}",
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
            'heat_number' => "H-P5-{$n}",
            'cast_date' => $castDate,
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Tester P5',
            'total_trees' => 1,
            'total_pcs' => $qty,
            'status' => 'COMPLETED',
            'recorded_by' => $this->adminUser->id,
        ]);

        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'barcode' => sprintf('26%08d', $n),
            'tree_number' => 1,
            'daily_sequence' => 1,
            'production_date' => $castDate,
            'family_code' => '1',
            'require_layer_7' => false,
            'quantity' => $qty,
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
            'quantity_pcs' => $qty,
            'gross_pcs' => $qty,
            'defect_pcs' => 0,
            'tree_number' => 1,
            'gross_weight' => 40.0,
            'defect_qty' => 0,
        ]);

        $kitir = app(LostWaxKitirResolverService::class)->issueOrGetKitir($castingResult, $prodCode, $this->adminUser);

        $transfer = FittingTransfer::create([
            'transfer_number' => "TRF-P5-{$n}",
            'transfer_date' => $castDate,
            'transferred_by' => $this->adminUser->id,
            'total_kitirs' => 1,
            'total_pcs' => $qty,
            'total_weight_kg' => 40.0,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);

        $fittingItem = FittingItem::create([
            'fitting_transfer_id' => $transfer->id,
            'lost_wax_kitir_id' => $kitir->id,
            'active_kitir_id' => $kitir->id,
            'lost_wax_casting_result_id' => $castingResult->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => $kitir->traveler_number,
            'production_code' => $prodCode,
            'heat_number' => $castingResult->heat_number,
            'item_name' => $plan->item_name,
            'aisi' => '304',
            'size' => '1"',
            'customer' => $plan->customer,
            'qty_transferred' => $qty,
            'weight_kg' => 40.0,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);

        $nettoExec = FittingStageExecution::create([
            'fitting_item_id' => $fittingItem->id,
            'stage' => FittingItem::STAGE_NETTO_PF,
            'checkpoint_code' => FittingStageExecution::CHECKPOINT_NETTO,
            'input_qty' => $qty,
            'good_qty' => $qty,
            'defect_qty' => 0,
            'status' => FittingStageExecution::STATUS_WAITING_DEFECT,
            'operator_id' => $this->adminUser->id,
            'executed_at' => Carbon::now(),
        ]);

        // Step 1: PPIC records defect_qty = 5 on NETTO -> WAITING_QC
        $this->actingAs($this->adminUser)
            ->postJson(route('fitting.defects.record', $nettoExec), [
                'defect_qty' => 5,
                'inspection_date' => $castDate,
            ])
            ->assertOk();

        $nettoExec->refresh();
        $this->assertSame(FittingStageExecution::STATUS_WAITING_QC, $nettoExec->status);
        $this->assertSame(5, (int) $nettoExec->defect_qty);

        // Step 2: Before QC CONFIRMED -> Report & Kitir must both show 0 defect
        $preReport = $this->actingAs($this->adminUser)
            ->getJson(route('fitting.report.qc-defects.data', ['date_from' => $castDate, 'date_to' => $castDate]))
            ->assertOk()
            ->json();
        $this->assertSame(0, (int) ($preReport['summary']['total_defect_pcs'] ?? 0));

        $preKitirHtml = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', [$castingResult, $prodCode]))
            ->assertOk()
            ->getContent();
        foreach ($this->extractRowCellsFromHtml($preKitirHtml, 'NETTO') as $cell) {
            $this->assertSame('', $cell);
        }

        // Step 3: QC breakdown exceeding defect_qty (6 > 5) must be rejected
        $keropos = DefectType::where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)->where('name', 'KEROPOS')->firstOrFail();
        $rusakViewLogo = DefectType::where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)->where('name', 'RUSAK VIEW - LOGO')->firstOrFail();

        $this->actingAs($this->adminUser)
            ->postJson(route('fitting.qc-defects.verify', $nettoExec), [
                'defects' => [
                    ['defect_type_id' => $keropos->id, 'qty' => 3],
                    ['defect_type_id' => $rusakViewLogo->id, 'qty' => 3],
                ],
            ])
            ->assertStatus(422);

        // Step 4: QC confirms exact breakdown (2 + 3 = 5) -> CONFIRMED
        $this->actingAs($this->adminUser)
            ->postJson(route('fitting.qc-defects.verify', $nettoExec), [
                'defects' => [
                    ['defect_type_id' => $keropos->id, 'qty' => 2],
                    ['defect_type_id' => $rusakViewLogo->id, 'qty' => 3],
                ],
            ])
            ->assertOk();
        $this->assertSame(FittingStageExecution::STATUS_CONFIRMED, $nettoExec->fresh()->status);

        // Step 5: Add a second CONFIRMED execution on QC stage with historical alias BOCOR TES (4 PCS)
        $bocorTesAlias = DefectType::firstOrCreate(
            ['name' => 'BOCOR TES', 'department' => DefectType::FITTING_CANONICAL_DEPARTMENT],
            ['description' => 'Alias historis', 'is_active' => false]
        );
        $qcExec = FittingStageExecution::create([
            'fitting_item_id' => $fittingItem->id,
            'stage' => FittingItem::STAGE_QC_PF,
            'checkpoint_code' => FittingStageExecution::CHECKPOINT_QC,
            'input_qty' => 95,
            'good_qty' => 91,
            'defect_qty' => 4,
            'status' => FittingStageExecution::STATUS_CONFIRMED,
            'operator_id' => $this->adminUser->id,
            'executed_at' => Carbon::now(),
            'inspection_date' => $castDate,
            'qc_verified_at' => Carbon::now(),
            'qc_verified_by' => $this->adminUser->id,
        ]);
        FittingStageExecutionDefect::create([
            'fitting_stage_execution_id' => $qcExec->id,
            'defect_type_id' => $bocorTesAlias->id,
            'qty' => 4,
        ]);

        // Step 6: Reconcile Source vs Report (Web, Excel, PDF) vs Print Kitir (single & kitir-all)
        $sourceTotal = (int) FittingStageExecutionDefect::query()
            ->whereHas('stageExecution', function ($q) use ($fittingItem) {
                $q->where('fitting_item_id', $fittingItem->id)
                    ->where('status', FittingStageExecution::STATUS_CONFIRMED);
            })
            ->sum('qty');
        $this->assertSame(9, $sourceTotal);

        $reportData = $this->actingAs($this->adminUser)
            ->getJson(route('fitting.report.qc-defects.data', ['date_from' => $castDate, 'date_to' => $castDate]))
            ->assertOk()
            ->json();

        $this->assertSame(9, (int) $reportData['summary']['total_defect_pcs']);

        $paretoByCat = collect($reportData['pareto_summary'])->pluck('qty_pcs', 'defect_name')->all();
        $this->assertSame(2, (int) ($paretoByCat['KEROPOS'] ?? 0));
        $this->assertSame(3, (int) ($paretoByCat['RUSAK VIEW - LOGO'] ?? 0));
        $this->assertSame(4, (int) ($paretoByCat['BOCOR'] ?? 0));
        $this->assertArrayNotHasKey('BOCOR TES', $paretoByCat);

        // Excel & PDF endpoints return 200
        $this->actingAs($this->adminUser)
            ->get(route('fitting.report.qc-defects.export.excel', ['date_from' => $castDate, 'date_to' => $castDate]))
            ->assertOk();
        $this->actingAs($this->adminUser)
            ->get(route('fitting.report.qc-defects.export.pdf', ['date_from' => $castDate, 'date_to' => $castDate]))
            ->assertOk();

        // Single Kitir & Kitir-All reconciliation
        foreach ([
            route('lost-wax.casting-results.kitir.print', [$castingResult, $prodCode]),
            "/lost-wax/casting-results/{$castingResult->id}/kitir-all",
        ] as $kitirUrl) {
            $html = $this->actingAs($this->adminUser)->get($kitirUrl)->assertOk()->getContent();
            $nettoCells = $this->extractRowCellsFromHtml($html, 'NETTO');
            $qcCells = $this->extractRowCellsFromHtml($html, 'QC');

            $this->assertSame('2', $nettoCells[0]); // KEROPOS
            $this->assertSame('3', $nettoCells[5]); // RUSAK VIEW - LOGO
            $this->assertSame('4', $qcCells[15]);   // BOCOR (from BOCOR TES alias)

            $kitirSum = 0;
            foreach (['NETTO', 'KIMIA', 'MARKING', 'BUBUT CNC', 'QC', 'GUDANG JADI'] as $label) {
                foreach ($this->extractRowCellsFromHtml($html, $label) as $val) {
                    $kitirSum += $val === '' ? 0 : (int) $val;
                }
            }
            $this->assertSame(9, $kitirSum);
        }
    }
}
