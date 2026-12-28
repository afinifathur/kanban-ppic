<?php

namespace Tests\Feature\SandCasting;

use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\User;
use App\Services\SandCasting\CrateControlReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrateControlReportPhase3Test extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $ppicFlangeSs;

    private User $auditorUser;

    private CrateControlReportService $crateService;

    private static int $seq = 9400;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution']);
        $permProdVis = Permission::firstOrCreate(['name' => 'access_production_visibility']);
        $permAuditor = Permission::firstOrCreate(['name' => 'access_auditor_visibility']);

        Role::firstOrCreate(['name' => 'admin'])->givePermissionTo([$permPlanning, $permExecution, $permProdVis, $permAuditor]);
        Role::firstOrCreate(['name' => 'ppic'])->givePermissionTo([$permPlanning, $permExecution, $permProdVis]);
        Role::firstOrCreate(['name' => 'auditor'])->givePermissionTo([$permAuditor]);

        $this->adminUser = User::factory()->create(['email' => 'admin_crate_p3@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->ppicFlangeSs = User::factory()->create([
            'email' => 'ppic_crate_p3@peroniks.com',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlangeSs->assignRole('ppic');

        $this->auditorUser = User::factory()->create(['email' => 'auditor_crate_p3@peroniks.com']);
        $this->auditorUser->assignRole('auditor');

        $this->crateService = app(CrateControlReportService::class);
    }

    private function createGroup(string $title, string $scope = 'FLANGE_STAINLESS'): ProductionPlanGroup
    {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        return ProductionPlanGroup::create([
            'title' => $title,
            'plan_date' => $date,
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => $scope,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'active_group_key' => ProductionPlanGroup::computeActiveGroupKey($date, $title, ProductionPlan::DOMAIN_SAND_CASTING, $scope),
            'created_by' => $this->adminUser->id,
        ]);
    }

    private function createPlan(ProductionPlanGroup $group, string $code, string $itemName = 'SS304 Flange'): ProductionPlan
    {
        $n = self::$seq++;

        return ProductionPlan::create([
            'code' => $code,
            'title' => $group->title,
            'plan_group_id' => $group->id,
            'item_code' => "ITM-P3-{$n}",
            'item_name' => $itemName,
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.25,
            'po_number' => "PO-P3-{$n}",
            'po_quantity' => 40,
            'qty_planned' => 40,
            'qty_remaining' => 40,
            'line_number' => 1,
            'customer' => 'PT Uji Peti',
            'product_scope' => $group->product_scope,
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
        ]);
    }

    private function createResultLine(ProductionPlan $plan, string $heatNumber, int $qtyGood): void
    {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "SC-ORD-P3-{$n}",
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $orderLine = $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => $qtyGood,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'size' => $plan->size,
            'aisi' => $plan->aisi,
        ]);

        $result = SandCastingCastingResult::firstOrCreate(
            ['heat_number' => $heatNumber],
            [
                'cast_date' => $date,
                'furnace' => '2',
                'shift' => '1',
                'operator_name' => 'Op',
                'recorded_by' => $this->adminUser->id,
            ]
        );

        $result->lines()->create([
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => "KTR-P3-{$n}",
            'qty_good' => $qtyGood,
            'qty_reject' => 0,
            'unit_weight_kg' => 1.25,
            'total_weight_kg' => $qtyGood * 1.25,
            'current_stage' => 'netto',
        ]);
    }

    public function test_01_index_setup_report_html_views_and_sidebar_render_cleanly(): void
    {
        $group = $this->createGroup('E02 JANUARI');
        $otherScope = $this->createGroup('BESI JANUARI', 'FLANGE_BESI');

        $plan1 = $this->createPlan($group, '268ET884', 'SS304 2" JIS 10K');
        $plan2 = $this->createPlan($group, '268ET885', 'SS304 8" JIS 10K');
        $planUncast = $this->createPlan($group, '268ET886', 'SS304 10" Belum Dicor');

        // Same heat on two different codes + second heat on plan1
        $this->createResultLine($plan1, 'A226122604', 20);
        $this->createResultLine($plan2, 'A226122604', 15);
        $this->createResultLine($plan1, 'A226122605', 10);

        // Index page
        $this->actingAs($this->ppicFlangeSs)
            ->get(route('sand-casting.report.pengendalian-peti.index'))
            ->assertOk()
            ->assertSee('Pengendalian Peti')
            ->assertSee('E02 JANUARI')
            ->assertDontSee('BESI JANUARI')
            ->assertSee('Pengaturan Peti')
            ->assertSee('Lihat Laporan');

        // Setup page
        $this->actingAs($this->ppicFlangeSs)
            ->get(route('sand-casting.report.pengendalian-peti.setup', $group))
            ->assertOk()
            ->assertSee('268ET884')
            ->assertSee('268ET885')
            ->assertSee('A226122604')
            ->assertSee('A226122605')
            ->assertSee('268ET886')
            ->assertSee('Belum Dicor')
            ->assertSee('Simpan Pengaturan Peti');

        // Save batch via web form POST (including crate 10 & 2 for natural sort test)
        $this->actingAs($this->ppicFlangeSs)
            ->post(route('sand-casting.report.pengendalian-peti.save', $group), [
                'assignments' => [
                    ['production_code' => '268ET884', 'heat_number' => 'A226122604', 'crate_number' => '10'],
                    ['production_code' => '268ET885', 'heat_number' => 'A226122604', 'crate_number' => '2'],
                ],
            ])
            ->assertRedirect(route('sand-casting.report.pengendalian-peti.setup', $group));

        // Report page: Peti 2 before Peti 10 (natural sort), A226122605 under Belum Masuk Peti
        $reportResp = $this->actingAs($this->ppicFlangeSs)
            ->get(route('sand-casting.report.pengendalian-peti.report', $group))
            ->assertOk()
            ->assertSee('PETI 2')
            ->assertSee('PETI 10')
            ->assertSee('Belum Masuk Peti')
            ->assertSee('A226122605');

        $html = $reportResp->getContent();
        $this->assertLessThan(strpos($html, 'PETI 10'), strpos($html, 'PETI 2'));
        $this->assertNotNull($otherScope);
        $this->assertNotNull($planUncast);
    }

    public function test_02_stale_assignment_pdf_and_excel_export_consistency(): void
    {
        $group = $this->createGroup('E02 EXPORT');
        $groupOther = $this->createGroup('E02 OTHER');

        $planActive = $this->createPlan($group, '268ET901', 'Flange Active');
        $planStale = $this->createPlan($group, '268ET902', 'Flange Moved');

        $this->createResultLine($planActive, 'A226122650', 25);
        $this->createResultLine($planStale, 'A226122651', 15);

        $this->actingAs($this->ppicFlangeSs)
            ->post(route('sand-casting.report.pengendalian-peti.save', $group), [
                'assignments' => [
                    ['production_code' => '268ET901', 'heat_number' => 'A226122650', 'crate_number' => '1'],
                    ['production_code' => '268ET902', 'heat_number' => 'A226122651', 'crate_number' => '2'],
                ],
            ])
            ->assertRedirect();

        // Move planStale to groupOther -> creates stale assignment on $group
        $planStale->update(['plan_group_id' => $groupOther->id, 'title' => $groupOther->title]);

        // Report shows stale warning separately
        $this->actingAs($this->ppicFlangeSs)
            ->get(route('sand-casting.report.pengendalian-peti.report', $group))
            ->assertOk()
            ->assertSee('PETI 1')
            ->assertSee('268ET901')
            ->assertSee('Stale Assignment')
            ->assertSee('268ET902');

        // PDF Export: single header, #17365D, #E5E7EB separator, #DCFCE7 qty-positive
        $pdfResp = $this->actingAs($this->auditorUser)
            ->get(route('sand-casting.report.pengendalian-peti.export.pdf', $group))
            ->assertOk()
            ->assertSee('LAPORAN PENGENDALIAN PETI')
            ->assertSee('E02 EXPORT')
            ->assertSee('PETI 1')
            ->assertSee('268ET901')
            ->assertSee('STALE ASSIGNMENT')
            ->assertSee('268ET902')
            ->assertSee('#17365D')
            ->assertSee('#E5E7EB')
            ->assertSee('#DCFCE7')
            ->assertSee('qty-positive')
            ->assertSee('display: table-header-group', false);

        // Column header appears once in HTML <thead> and repeats per page via table-header-group
        $this->assertSame(1, substr_count($pdfResp->getContent(), 'PROD CODE'));

        // Excel Export HTTP
        $excelResp = $this->actingAs($this->auditorUser)
            ->get(route('sand-casting.report.pengendalian-peti.export.excel', $group))
            ->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $excelResp->headers->get('content-type')
        );

        // Excel workbook 3 sheets + numeric cells + exact parity with report data
        $reportData = $this->crateService->getReportData($group, $this->auditorUser);
        $spreadsheet = $this->crateService->buildExcelSpreadsheet($reportData);

        $this->assertSame(3, $spreadsheet->getSheetCount());
        $this->assertSame('Ringkasan Peti', $spreadsheet->getSheet(0)->getTitle());
        $this->assertSame('Detail Produksi', $spreadsheet->getSheet(1)->getTitle());
        $this->assertSame('Stale Assignment', $spreadsheet->getSheet(2)->getTitle());

        // Sheet 1: numeric COR Good = 25
        $this->assertSame('Peti 1', $spreadsheet->getSheet(0)->getCell('A5')->getValue());
        $this->assertSame(25, $spreadsheet->getSheet(0)->getCell('C5')->getValue());
        $this->assertSame(25, $spreadsheet->getSheet(0)->getCell('C6')->getValue()); // TOTAL row

        // Sheet 2: Detail Produksi
        $this->assertEquals('1', $spreadsheet->getSheet(1)->getCell('A5')->getValue());
        $this->assertSame('268ET901', $spreadsheet->getSheet(1)->getCell('B5')->getValue());
        $this->assertSame(25, $spreadsheet->getSheet(1)->getCell('H5')->getValue());
        $this->assertNull($spreadsheet->getSheet(1)->getCell('I5')->getValue()); // COR Reject = 0 -> blank cell

        // Sheet 3: Stale Assignment
        $this->assertSame('268ET902', $spreadsheet->getSheet(2)->getCell('B5')->getValue());
        $this->assertSame('A226122651', $spreadsheet->getSheet(2)->getCell('C5')->getValue());
    }

    public function test_03_auditor_sees_readonly_setup_and_cannot_access_outside_scope_for_ppic(): void
    {
        $groupBesi = $this->createGroup('BESI ONLY', 'FLANGE_BESI');
        $plan = $this->createPlan($groupBesi, '268ET999');
        $this->createResultLine($plan, 'A226122699', 10);

        // Auditor can view setup without Save button
        $this->actingAs($this->auditorUser)
            ->get(route('sand-casting.report.pengendalian-peti.setup', $groupBesi))
            ->assertOk()
            ->assertDontSee('Simpan Pengaturan Peti');

        // PPIC FLANGE_STAINLESS cannot view FLANGE_BESI group
        $this->actingAs($this->ppicFlangeSs)
            ->get(route('sand-casting.report.pengendalian-peti.report', $groupBesi))
            ->assertForbidden();
    }

    public function test_04_per_department_rsk_columns_conservation_multi_ktr_pdf_and_excel(): void
    {
        $group = $this->createGroup('E01 DESEMBER RSK');
        $plan1 = $this->createPlan($group, '268ET701', 'Flange 100 PCS');
        $plan2 = $this->createPlan($group, '268ET702', 'Flange Multi-KTR');

        $date = Carbon::today()->toDateString();

        // Combo 1: COR GOOD = 100, COR REJECT = 5, RSK NETTO = 1, RSK CNC = 25, GD JADI = 74, WIP = 0
        $order1 = SandCastingCastingOrder::create([
            'casting_order_number' => 'SC-ORD-RSK-1',
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);
        $ol1 = $order1->lines()->create([
            'production_plan_id' => $plan1->id,
            'qty_ordered' => 100,
            'code' => $plan1->code,
            'customer' => $plan1->customer,
            'item_name' => $plan1->item_name,
            'size' => '2"',
            'aisi' => '304',
        ]);
        $res1 = SandCastingCastingResult::create([
            'heat_number' => 'A226122671',
            'cast_date' => $date,
            'furnace' => '2',
            'shift' => '1',
            'operator_name' => 'Op',
            'recorded_by' => $this->adminUser->id,
        ]);
        $ktr1 = $res1->lines()->create([
            'sand_casting_casting_order_line_id' => $ol1->id,
            'production_plan_id' => $plan1->id,
            'traveler_number' => 'KTR-RSK-001',
            'qty_good' => 100,
            'qty_reject' => 5,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 100.0,
            'current_stage' => 'completed',
        ]);

        foreach ([
            ['netto', 'NETTO_CUT', 100, 1, 99],
            ['bubut_od', 'OD_TURNING', 99, 0, 99],
            ['bubut_cnc', 'CNC_MACHINING', 99, 25, 74],
            ['bor', 'BOR_DRILLING', 74, 0, 74],
            ['qc', 'QC_FINAL_INSPECTION', 74, 0, 74],
            ['gudang_jadi', 'GUDANG_RECEIVE', 74, 0, 74],
        ] as [$stg, $cp, $in, $def, $gd]) {
            \App\Models\SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $ktr1->id,
                'stage' => $stg,
                'checkpoint_code' => $cp,
                'input_qty' => $in,
                'defect_qty' => $def,
                'good_qty' => $gd,
                'status' => \App\Models\SandCastingStageExecution::STATUS_CONFIRMED,
                'operator_id' => $this->adminUser->id,
                'executed_at' => Carbon::now(),
                'physical_done_at' => Carbon::now(),
            ]);
        }

        // Combo 2 (multi-KTR): KTR-A has RSK OD = 2, KTR-B has RSK BOR = 3 & RSK QC = 4 (WIP at GD/QC)
        $order2 = SandCastingCastingOrder::create([
            'casting_order_number' => 'SC-ORD-RSK-2',
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);
        $ol2 = $order2->lines()->create([
            'production_plan_id' => $plan2->id,
            'qty_ordered' => 60,
            'code' => $plan2->code,
            'customer' => $plan2->customer,
            'item_name' => $plan2->item_name,
            'size' => '2"',
            'aisi' => '304',
        ]);
        $res2 = SandCastingCastingResult::create([
            'heat_number' => 'A226122672',
            'cast_date' => $date,
            'furnace' => '2',
            'shift' => '1',
            'operator_name' => 'Op',
            'recorded_by' => $this->adminUser->id,
        ]);
        $ktr2a = $res2->lines()->create([
            'sand_casting_casting_order_line_id' => $ol2->id,
            'production_plan_id' => $plan2->id,
            'traveler_number' => 'KTR-RSK-002A',
            'qty_good' => 30,
            'qty_reject' => 0,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 30.0,
            'current_stage' => 'bubut_cnc',
        ]);
        $ktr2b = $res2->lines()->create([
            'sand_casting_casting_order_line_id' => $ol2->id,
            'production_plan_id' => $plan2->id,
            'traveler_number' => 'KTR-RSK-002B',
            'qty_good' => 30,
            'qty_reject' => 1,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 30.0,
            'current_stage' => 'qc',
        ]);

        foreach ([
            ['netto', 'NETTO_CUT', 30, 0, 30],
            ['bubut_od', 'OD_TURNING', 30, 2, 28],
        ] as [$stg, $cp, $in, $def, $gd]) {
            \App\Models\SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $ktr2a->id,
                'stage' => $stg,
                'checkpoint_code' => $cp,
                'input_qty' => $in,
                'defect_qty' => $def,
                'good_qty' => $gd,
                'status' => \App\Models\SandCastingStageExecution::STATUS_CONFIRMED,
                'operator_id' => $this->adminUser->id,
                'executed_at' => Carbon::now(),
                'physical_done_at' => Carbon::now(),
            ]);
        }

        foreach ([
            ['netto', 'NETTO_CUT', 30, 0, 30],
            ['bubut_od', 'OD_TURNING', 30, 0, 30],
            ['bubut_cnc', 'CNC_MACHINING', 30, 0, 30],
            ['bor', 'BOR_DRILLING', 30, 3, 27],
            ['qc', 'QC_FINAL_INSPECTION', 27, 4, 23],
        ] as [$stg, $cp, $in, $def, $gd]) {
            \App\Models\SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $ktr2b->id,
                'stage' => $stg,
                'checkpoint_code' => $cp,
                'input_qty' => $in,
                'defect_qty' => $def,
                'good_qty' => $gd,
                'status' => \App\Models\SandCastingStageExecution::STATUS_CONFIRMED,
                'operator_id' => $this->adminUser->id,
                'executed_at' => Carbon::now(),
                'physical_done_at' => Carbon::now(),
            ]);
        }

        $this->actingAs($this->ppicFlangeSs)
            ->post(route('sand-casting.report.pengendalian-peti.save', $group), [
                'assignments' => [
                    ['production_code' => '268ET701', 'heat_number' => 'A226122671', 'crate_number' => '1'],
                    ['production_code' => '268ET702', 'heat_number' => 'A226122672', 'crate_number' => '1'],
                ],
            ])
            ->assertRedirect();

        $reportData = $this->crateService->getReportData($group, $this->auditorUser);
        $row1 = collect($reportData['rows'])->firstWhere('production_code', '268ET701');
        $row2 = collect($reportData['rows'])->firstWhere('production_code', '268ET702');

        // Row 1 exact verification
        $this->assertSame(100, $row1['cor_good_pcs']);
        $this->assertSame(5, $row1['cor_reject_pcs']);
        $this->assertSame(1, $row1['rusak_by_stage']['netto']);
        $this->assertSame(0, $row1['rusak_by_stage']['bubut_od']);
        $this->assertSame(25, $row1['rusak_by_stage']['bubut_cnc']);
        $this->assertSame(0, $row1['rusak_by_stage']['bor']);
        $this->assertSame(0, $row1['rusak_by_stage']['qc']);
        $this->assertSame(26, $row1['total_rusak_pcs']);
        $this->assertSame(74, $row1['gudang_jadi_pcs']);
        $this->assertSame(0, $row1['total_wip_pcs']);
        $this->assertSame(100, $row1['gudang_jadi_pcs'] + $row1['total_wip_pcs'] + array_sum($row1['rusak_by_stage']));

        // Row 2 multi-KTR verification (no double counting)
        $this->assertSame(60, $row2['cor_good_pcs']);
        $this->assertSame(1, $row2['cor_reject_pcs']);
        $this->assertSame(0, $row2['rusak_by_stage']['netto']);
        $this->assertSame(2, $row2['rusak_by_stage']['bubut_od']);
        $this->assertSame(0, $row2['rusak_by_stage']['bubut_cnc']);
        $this->assertSame(3, $row2['rusak_by_stage']['bor']);
        $this->assertSame(4, $row2['rusak_by_stage']['qc']);
        $this->assertSame(9, $row2['total_rusak_pcs']);
        $this->assertSame(28, $row2['total_wip_pcs']); // 28 (cnc); ktr2b finished QC -> 23 GD JADI
        $this->assertSame(23, $row2['gudang_jadi_pcs']);
        $this->assertSame('PROSES WIP', $row2['status_label']);
        $this->assertSame(60, $row2['gudang_jadi_pcs'] + $row2['total_wip_pcs'] + array_sum($row2['rusak_by_stage']));

        // PDF contains 17 columns & rsk-positive
        $this->actingAs($this->auditorUser)
            ->get(route('sand-casting.report.pengendalian-peti.export.pdf', $group))
            ->assertOk()
            ->assertSee('COR REJECT')
            ->assertSee('RSK NETTO')
            ->assertSee('RSK CNC')
            ->assertSee('rsk-positive');

        // Excel Detail Produksi matches identical numbers and leaves 0 cells blank
        $sheet2 = $this->crateService->buildExcelSpreadsheet($reportData)->getSheet(1);
        $this->assertSame('268ET701', $sheet2->getCell('B5')->getValue());
        $this->assertSame(100, $sheet2->getCell('H5')->getValue()); // COR Good
        $this->assertSame(5, $sheet2->getCell('I5')->getValue());   // COR Reject
        $this->assertNull($sheet2->getCell('J5')->getValue());       // Netto WIP = 0 -> blank
        $this->assertSame(1, $sheet2->getCell('K5')->getValue());   // RSK Netto
        $this->assertNull($sheet2->getCell('M5')->getValue());       // RSK OD = 0 -> blank
        $this->assertSame(25, $sheet2->getCell('O5')->getValue());  // RSK CNC
        $this->assertSame(74, $sheet2->getCell('T5')->getValue());  // GD Jadi
    }
}
