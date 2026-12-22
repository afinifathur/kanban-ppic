<?php

namespace Tests\Feature\SandCasting;

use App\Models\DefectType;
use App\Models\ProductionPlan;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingOrderLine;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\SandCastingStageExecutionDefect;
use App\Models\User;
use App\Services\SandCasting\SandCastingQcDefectReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SandCastingQcDefectReportPhaseDTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $roleAdmin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $roleAdmin->syncPermissions([$permPlanning, $permExecution]);

        $this->adminUser = User::factory()->create(['email' => 'admin_phased@peroniks.com']);
        $this->adminUser->assignRole($roleAdmin);
    }

    private function createConfirmedDefect(
        string $stage,
        DefectType $defectType,
        int $qty,
        float $unitWeightKg = 2.0,
        ?SandCastingCastingResultLine $existingLine = null,
        ?string $customCode = null
    ): SandCastingCastingResultLine {
        $today = now()->toDateString();

        if (! $existingLine) {
            $n = $this->seq++;
            $code = $customCode ?? 'SC-PD-'.$n;
            $plan = ProductionPlan::create([
                'code' => $code,
                'title' => 'PHASE D PLAN',
                'item_code' => 'IC-PD-'.$n,
                'item_name' => 'FLANGE PHASE D '.$n,
                'weight' => $unitWeightKg,
                'po_number' => 'PO-PD-'.$n,
                'po_quantity' => 100,
                'qty_planned' => 100,
                'qty_remaining' => 100,
                'line_number' => 1,
                'customer' => 'LOKAL',
                'product_scope' => 'FLANGE_STAINLESS',
                'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
                'status' => 'planning',
            ]);
            $order = SandCastingCastingOrder::create([
                'casting_order_number' => 'PCOR-PD-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'scheduled_date' => $today,
                'status' => 'ISSUED',
                'created_by' => $this->adminUser->id,
            ]);
            $orderLine = SandCastingCastingOrderLine::create([
                'sand_casting_casting_order_id' => $order->id,
                'production_plan_id' => $plan->id,
                'production_code' => $code,
                'item_name' => 'FLANGE PHASE D '.$n,
                'qty_ordered' => 100,
            ]);
            $casting = SandCastingCastingResult::create([
                'heat_number' => 'HN-PD-'.$n,
                'cast_date' => $today,
                'total_pcs' => 100,
                'total_weight_kg' => 100 * $unitWeightKg,
                'status' => 'ACTIVE',
                'recorded_by' => $this->adminUser->id,
            ]);
            $existingLine = SandCastingCastingResultLine::create([
                'sand_casting_casting_result_id' => $casting->id,
                'sand_casting_casting_order_line_id' => $orderLine->id,
                'production_plan_id' => $plan->id,
                'traveler_number' => 'KTR-PD-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'line_number' => 1,
                'qty_good' => 100,
                'qty_scrap' => 0,
                'unit_weight_kg' => $unitWeightKg,
                'total_weight_kg' => 100 * $unitWeightKg,
                'current_stage' => $stage,
                'status' => 'ACTIVE',
            ]);
        }

        $exec = SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $existingLine->id,
            'stage' => $stage,
            'checkpoint_code' => strtoupper($stage).'_'.$this->seq++,
            'input_qty' => 100,
            'defect_qty' => $qty,
            'good_qty' => 100 - $qty,
            'status' => SandCastingStageExecution::STATUS_CONFIRMED,
            'operator_id' => $this->adminUser->id,
            'qc_verified_by' => $this->adminUser->id,
            'qc_verified_at' => now(),
            'inspection_date' => $today,
            'executed_at' => now(),
        ]);

        SandCastingStageExecutionDefect::create([
            'sand_casting_stage_execution_id' => $exec->id,
            'defect_type_id' => $defectType->id,
            'qty' => $qty,
        ]);

        return $existingLine;
    }

    public function test_1_to_4_filter_options_show_16_standard_categories_with_department_labels_and_exclude_legacy(): void
    {
        foreach (DefectType::SAND_CASTING_NETTO_LEGACY_CATEGORIES as $legacyName) {
            DefectType::firstOrCreate(['department' => 'netto', 'name' => $legacyName], ['is_active' => true]);
        }
        DefectType::firstOrCreate(['department' => 'bubut_cnc', 'name' => 'SERONG BESAR'], ['is_active' => true]);

        $resp = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.index'));
        $resp->assertOk();

        $available = $resp->viewData('availableDefectTypes');
        $labels = $available->map(fn ($dt) => "{$dt->name} ({$dt->department_label})")->all();

        // 16 canonical * 6 departments = 96
        $this->assertCount(96, $available);

        // 1. 7 legacy Netto excluded from standard filter
        foreach (DefectType::SAND_CASTING_NETTO_LEGACY_CATEGORIES as $legacyName) {
            $this->assertFalse($available->contains('name', $legacyName));
        }

        // 2. SERONG BESAR excluded from standard filter
        $this->assertFalse($available->contains('name', 'SERONG BESAR'));

        // 3 & 4. RUSAK BOR present with department labels, finish displays as QC
        $this->assertContains('RUSAK BOR (BOR)', $labels);
        $this->assertContains('RUSAK BOR (NETTO)', $labels);
        $this->assertContains('KEROPOS (NETTO)', $labels);
        $this->assertContains('KEROPOS (BUBUT CNC)', $labels);
        $this->assertContains('KEROPOS (QC)', $labels);
    }

    public function test_5_to_18_multi_select_cross_dept_pareto_ktr_distinct_pdf_excel_pagination_and_legacy_history(): void
    {
        $keroposNetto = DefectType::where('department', 'netto')->where('name', 'KEROPOS')->firstOrFail();
        $pasirNetto = DefectType::where('department', 'netto')->where('name', 'PASIR JATUH')->firstOrFail();
        $keroposCnc = DefectType::where('department', 'bubut_cnc')->where('name', 'KEROPOS')->firstOrFail();
        $rusakBor = DefectType::where('department', 'bor')->where('name', 'RUSAK BOR')->firstOrFail();
        $retakOd = DefectType::where('department', 'bubut_od')->where('name', 'RETAK')->firstOrFail();
        $serongBesarCnc = DefectType::firstOrCreate(['department' => 'bubut_cnc', 'name' => 'SERONG BESAR'], ['is_active' => true]);
        $legacyNetto = DefectType::firstOrCreate(['department' => 'netto', 'name' => 'ID. BUNTU'], ['is_active' => true]);

        // KTR 1 has BOTH KEROPOS (NETTO) = 4 and KEROPOS (BUBUT CNC) = 6 -> tests global distinct KTR = 1, per-row = 1 each
        $ktr1 = $this->createConfirmedDefect('netto', $keroposNetto, 4, 2.0, null, 'SC-FIND-1');
        $this->createConfirmedDefect('bubut_cnc', $keroposCnc, 6, 2.0, $ktr1);

        // KTR 2 has PASIR JATUH (NETTO) = 5, RUSAK BOR (BOR) = 3
        $ktr2 = $this->createConfirmedDefect('netto', $pasirNetto, 5, 3.0);
        $this->createConfirmedDefect('bor', $rusakBor, 3, 3.0, $ktr2);

        // KTR 3 has RETAK (BUBUT OD) = 2
        $this->createConfirmedDefect('bubut_od', $retakOd, 2, 1.5);

        // KTR 4 & 5 have legacy SERONG BESAR (2) and ID. BUNTU (1)
        $this->createConfirmedDefect('bubut_cnc', $serongBesarCnc, 2, 1.0);
        $this->createConfirmedDefect('netto', $legacyNetto, 1, 1.0);

        $today = now()->toDateString();

        // 17 & 18. Without defect filter: legacy SERONG BESAR and ID. BUNTU are readable
        $unfiltered = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.index', [
            'date_from' => $today,
            'date_to' => $today,
        ]));
        $unfiltered->assertOk()->assertSee('SERONG BESAR')->assertSee('ID. BUNTU');

        // 5. Single selection: KEROPOS (NETTO) only
        $singleResp = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.index', [
            'date_from' => $today,
            'date_to' => $today,
            'defect_type_ids' => [$keroposNetto->id],
        ]));
        $singleResp->assertOk();
        $this->assertSame(4, $singleResp->viewData('summary')['total_defect_pcs']);
        $this->assertSame(1, $singleResp->viewData('summary')['affected_ktr_count']);

        // 6, 7, 15, 16. Multi-select cross-dept: KEROPOS (NETTO) + KEROPOS (BUBUT CNC) + RUSAK BOR (BOR)
        // Expected: 4 + 6 + 3 = 13 PCS; KG = 4*2 + 6*2 + 3*3 = 29.00 KG; global distinct KTR = 2 (ktr1 + ktr2), NOT 3!
        $multiQuery = [
            'date_from' => $today,
            'date_to' => $today,
            'defect_type_ids' => [$keroposNetto->id, $keroposCnc->id, $rusakBor->id],
        ];
        $multiResp = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.index', $multiQuery));
        $multiResp->assertOk();
        $pareto = $multiResp->viewData('paretoSummary');
        $summary = $multiResp->viewData('summary');

        $this->assertCount(3, $pareto); // KEROPOS NETTO, KEROPOS BUBUT CNC, RUSAK BOR BOR kept separate
        $this->assertSame(13, $summary['total_defect_pcs']);
        $this->assertEquals(29.00, $summary['total_estimated_kg']);
        $this->assertSame(2, $summary['affected_ktr_count']);

        // 8. Different defects in same department: KEROPOS (NETTO) + PASIR JATUH (NETTO)
        $sameDeptResp = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.index', [
            'date_from' => $today,
            'date_to' => $today,
            'defect_type_ids' => [$keroposNetto->id, $pasirNetto->id],
        ]));
        $sameDeptResp->assertOk();
        $this->assertSame(9, $sameDeptResp->viewData('summary')['total_defect_pcs']);

        // 9. Stage filter ANDed with multi-select
        $stageFilteredResp = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.index', array_merge($multiQuery, [
            'stage' => 'bubut_cnc',
        ])));
        $stageFilteredResp->assertOk();
        $this->assertSame(6, $stageFilteredResp->viewData('summary')['total_defect_pcs']);

        // 11. Search ANDed with multi-select
        $searchResp = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.index', array_merge($multiQuery, [
            'search' => 'SC-FIND-1',
        ])));
        $searchResp->assertOk();
        $this->assertSame(10, $searchResp->viewData('summary')['total_defect_pcs']);

        // 10. 45-day max date rule still enforced
        $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.index', [
            'date_from' => '2026-01-01',
            'date_to' => '2026-03-01',
            'defect_type_ids' => [$keroposNetto->id],
        ]))->assertSessionHasErrors('date_to');

        // 12. Pagination appends preserve defect_type_ids
        $paginator = $multiResp->viewData('records');
        $page2Url = $paginator->url(2);
        $this->assertStringContainsString('defect_type_ids', $page2Url);

        // 13. PDF export preserves all multi-select choices
        $pdfResp = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.export.pdf', $multiQuery));
        $pdfResp->assertOk()
            ->assertSee('KEROPOS (NETTO)')
            ->assertSee('KEROPOS (BUBUT CNC)')
            ->assertSee('RUSAK BOR (BOR)');
        $this->assertSame(13, $pdfResp->viewData('summary')['total_defect_pcs']);

        // 14. Excel export preserves all multi-select choices
        $excelResp = $this->actingAs($this->adminUser)->get(route('sand-casting.report.qc-defects.export.excel', $multiQuery));
        $excelResp->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $excelResp->headers->get('content-type')
        );
    }
}
