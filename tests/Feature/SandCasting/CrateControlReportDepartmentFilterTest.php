<?php

namespace Tests\Feature\SandCasting;

use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use App\Services\SandCasting\CrateControlReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrateControlReportDepartmentFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private CrateControlReportService $crateService;

    private static int $seq = 9600;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution']);
        $permProdVis = Permission::firstOrCreate(['name' => 'access_production_visibility']);
        $permAuditor = Permission::firstOrCreate(['name' => 'access_auditor_visibility']);

        Role::firstOrCreate(['name' => 'admin'])->givePermissionTo([$permPlanning, $permExecution, $permProdVis, $permAuditor]);

        $this->adminUser = User::factory()->create(['email' => 'admin_dept_filter@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->crateService = app(CrateControlReportService::class);
    }

    private function createGroup(string $title = 'E02 FILTER TEST'): ProductionPlanGroup
    {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        return ProductionPlanGroup::create([
            'title' => $title,
            'plan_date' => $date,
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_STAINLESS',
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'active_group_key' => ProductionPlanGroup::computeActiveGroupKey($date, $title, ProductionPlan::DOMAIN_SAND_CASTING, 'FLANGE_STAINLESS'),
            'created_by' => $this->adminUser->id,
        ]);
    }

    private function createItemAtStage(
        ProductionPlanGroup $group,
        string $code,
        string $heat,
        int $qtyGood,
        ?string $highestDoneStage,
        array $defectsByStage = [],
        int $corReject = 0
    ): ProductionPlan {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        $plan = ProductionPlan::create([
            'code' => $code,
            'title' => $group->title,
            'plan_group_id' => $group->id,
            'item_code' => "ITM-DF-{$n}",
            'item_name' => "Flange {$code}",
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.0,
            'po_number' => "PO-DF-{$n}",
            'po_quantity' => $qtyGood,
            'qty_planned' => $qtyGood,
            'qty_remaining' => $qtyGood,
            'line_number' => 1,
            'customer' => 'PT Filter Test',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
        ]);

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "SC-ORD-DF-{$n}",
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $ol = $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => $qtyGood,
            'code' => $code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'size' => '2"',
            'aisi' => '304',
        ]);

        $res = SandCastingCastingResult::firstOrCreate(
            ['heat_number' => $heat],
            [
                'cast_date' => $date,
                'furnace' => '2',
                'shift' => '1',
                'operator_name' => 'Op',
                'recorded_by' => $this->adminUser->id,
            ]
        );

        $ktr = $res->lines()->create([
            'sand_casting_casting_order_line_id' => $ol->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => "KTR-DF-{$n}",
            'qty_good' => $qtyGood,
            'qty_reject' => $corReject,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => $qtyGood,
            'current_stage' => 'netto',
        ]);

        if ($highestDoneStage !== null) {
            $pipeline = [
                'netto' => 'NETTO_CUT',
                'bubut_od' => 'OD_TURNING',
                'bubut_cnc' => 'CNC_MACHINING',
                'bor' => 'BOR_DRILLING',
                'qc' => 'QC_FINAL_INSPECTION',
                'gudang_jadi' => 'GUDANG_RECEIVE',
            ];

            $running = $qtyGood;
            foreach ($pipeline as $stg => $cp) {
                $def = (int) ($defectsByStage[$stg] ?? 0);
                $good = max(0, $running - $def);
                SandCastingStageExecution::create([
                    'sand_casting_casting_result_line_id' => $ktr->id,
                    'stage' => $stg,
                    'checkpoint_code' => $cp,
                    'input_qty' => $running,
                    'defect_qty' => $def,
                    'good_qty' => $good,
                    'status' => SandCastingStageExecution::STATUS_CONFIRMED,
                    'operator_id' => $this->adminUser->id,
                    'executed_at' => Carbon::now(),
                    'physical_done_at' => Carbon::now(),
                ]);
                $running = $good;
                if ($stg === $highestDoneStage) {
                    break;
                }
            }
        }

        return $plan;
    }

    public function test_01_all_six_departments_non_detail_and_detail_and_gudang_jadi(): void
    {
        $group = $this->createGroup('E02 6-DEPT');

        // 1 item at each WIP position + 1 completed Gudang Jadi (sharing Heat on two codes for natural key verification)
        $this->createItemAtStage($group, 'C-NETTO', 'H-01', 20, null);                   // WIP at netto
        $this->createItemAtStage($group, 'C-OD', 'H-01', 30, 'netto', ['netto' => 1]);   // WIP at bubut_od (29)
        $this->createItemAtStage($group, 'C-CNC', 'H-02', 10, 'bubut_od');               // WIP at bubut_cnc (10)
        $this->createItemAtStage($group, 'C-BOR', 'H-03', 20, 'bubut_cnc');              // WIP at bor (20)
        $this->createItemAtStage($group, 'C-QC', 'H-04', 10, 'bor');                     // WIP at qc (10)
        $this->createItemAtStage($group, 'C-GD', 'H-05', 20, 'gudang_jadi');             // Completed GD Jadi (20)

        // Default (gudang_jadi) returns all 6 items
        $default = $this->crateService->getReportData($group, $this->adminUser);
        $this->assertCount(6, $default['rows']);
        $this->assertSame('gudang_jadi', $default['meta']['department']);

        // Gudang Jadi ignores detail_mode
        $gdDetail = $this->crateService->getReportData($group, $this->adminUser, ['department' => 'gudang_jadi', 'detail_mode' => 'detail']);
        $this->assertCount(6, $gdDetail['rows']);

        $expectedNonDetail = [
            'netto' => ['C-NETTO'],
            'bubut_od' => ['C-OD'],
            'bubut_cnc' => ['C-CNC'],
            'bor' => ['C-BOR'],
            'qc' => ['C-QC'],
        ];
        $expectedDetail = [
            'netto' => ['C-NETTO'],
            'bubut_od' => ['C-NETTO', 'C-OD'],
            'bubut_cnc' => ['C-NETTO', 'C-OD', 'C-CNC'],
            'bor' => ['C-NETTO', 'C-OD', 'C-CNC', 'C-BOR'],
            'qc' => ['C-NETTO', 'C-OD', 'C-CNC', 'C-BOR', 'C-QC'],
        ];

        foreach ($expectedNonDetail as $dept => $codes) {
            $res = $this->crateService->getReportData($group, $this->adminUser, ['department' => $dept, 'detail_mode' => 'non_detail']);
            $actual = collect($res['rows'])->pluck('production_code')->all();
            $this->assertSame($codes, $actual, "Non-Detail mismatch for {$dept}");
        }

        foreach ($expectedDetail as $dept => $codes) {
            $res = $this->crateService->getReportData($group, $this->adminUser, ['department' => $dept, 'detail_mode' => 'detail']);
            $actual = collect($res['rows'])->pluck('production_code')->all();
            $this->assertSame($codes, $actual, "Detail mismatch for {$dept}");
        }
    }

    public function test_02_crate_grouping_kpi_unassigned_stale_and_excel_unfiltered_behavior(): void
    {
        $group = $this->createGroup('E02 CRATE KPI');
        $otherGroup = $this->createGroup('E02 OTHER');

        // Peti 1: 1 item in BOR (20 good, 2 rusak netto -> 18 WIP at bor), 1 item in GD Jadi (30 good)
        $this->createItemAtStage($group, 'C-P1-BOR', 'H-10', 20, 'bubut_cnc', ['netto' => 2], 1);
        $this->createItemAtStage($group, 'C-P1-GD', 'H-11', 30, 'gudang_jadi', [], 0);

        // Peti 2: only 1 item in GD Jadi (should vanish when filtering BOR)
        $this->createItemAtStage($group, 'C-P2-GD', 'H-12', 40, 'gudang_jadi');

        // Unassigned: 1 item in BOR (15 good), 1 item in GD Jadi (25 good)
        $this->createItemAtStage($group, 'C-UN-BOR', 'H-13', 15, 'bubut_cnc');
        $this->createItemAtStage($group, 'C-UN-GD', 'H-14', 25, 'gudang_jadi');

        // Stale item (moved to otherGroup after assignment)
        $stalePlan = $this->createItemAtStage($group, 'C-STALE', 'H-15', 10, 'bubut_cnc');

        $this->crateService->saveAssignments($group, [
            ['production_code' => 'C-P1-BOR', 'heat_number' => 'H-10', 'crate_number' => '1'],
            ['production_code' => 'C-P1-GD', 'heat_number' => 'H-11', 'crate_number' => '1'],
            ['production_code' => 'C-P2-GD', 'heat_number' => 'H-12', 'crate_number' => '2'],
            ['production_code' => 'C-STALE', 'heat_number' => 'H-15', 'crate_number' => '3'],
        ], $this->adminUser);

        $stalePlan->update(['plan_group_id' => $otherGroup->id, 'title' => $otherGroup->title]);

        // Filter: BOR + Non-Detail
        $filtered = $this->crateService->getReportData($group, $this->adminUser, [
            'department' => 'bor',
            'detail_mode' => 'non_detail',
        ]);

        // Peti 2 has 0 passing items -> omitted; only Peti 1 remains with 1 item
        $this->assertCount(1, $filtered['crate_groups']);
        $this->assertSame('1', $filtered['crate_groups'][0]['crate_number']);
        $this->assertSame(1, $filtered['crate_groups'][0]['totals']['item_count']);
        $this->assertSame(20, $filtered['crate_groups'][0]['totals']['cor_good_pcs']);
        $this->assertSame(18, $filtered['crate_groups'][0]['totals']['total_wip_pcs']);
        $this->assertSame(2, $filtered['crate_groups'][0]['totals']['total_rusak_pcs']);
        $this->assertSame(0, $filtered['crate_groups'][0]['totals']['gudang_jadi_pcs']);

        // Belum Masuk Peti follows filter (only C-UN-BOR)
        $this->assertCount(1, $filtered['unassigned_rows']);
        $this->assertSame('C-UN-BOR', $filtered['unassigned_rows'][0]['production_code']);

        // KPI recalculated from 2 passing items (C-P1-BOR + C-UN-BOR)
        $this->assertSame(2, $filtered['summary']['item_count']);
        $this->assertSame(35, $filtered['summary']['cor_good_pcs']);
        $this->assertSame(1, $filtered['summary']['cor_reject_pcs']);
        $this->assertSame(33, $filtered['summary']['total_wip_pcs']);
        $this->assertSame(2, $filtered['summary']['total_rusak_pcs']);
        $this->assertSame(0, $filtered['summary']['gudang_jadi_pcs']);

        // Conservation holds
        $this->assertSame(
            $filtered['summary']['cor_good_pcs'],
            $filtered['summary']['gudang_jadi_pcs'] + $filtered['summary']['total_wip_pcs'] + $filtered['summary']['total_rusak_pcs']
        );

        // Stale Assignment stays separated
        $this->assertCount(1, $filtered['stale_assignments']);
        $this->assertSame('C-STALE', $filtered['stale_assignments'][0]['production_code']);

        // Controller HTTP report & PDF follow filter; invalid parameter returns 422
        $this->actingAs($this->adminUser)
            ->getJson(route('sand-casting.report.pengendalian-peti.report', ['planGroup' => $group, 'department' => 'bor', 'detail_mode' => 'non_detail']))
            ->assertOk()
            ->assertJsonPath('data.summary.item_count', 2)
            ->assertJsonPath('data.crate_groups.0.totals.item_count', 1);

        $this->actingAs($this->adminUser)
            ->getJson(route('sand-casting.report.pengendalian-peti.report', ['planGroup' => $group, 'department' => 'invalid_dept']))
            ->assertStatus(422);

        $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.pengendalian-peti.export.pdf', ['planGroup' => $group, 'department' => 'bor', 'detail_mode' => 'non_detail']))
            ->assertOk()
            ->assertSee('C-P1-BOR')
            ->assertDontSee('C-P2-GD');

        // Excel export remains COMPLETE & UNFILTERED (all 5 active items)
        $excelFull = $this->crateService->getReportData($group, $this->adminUser);
        $this->assertSame(5, $excelFull['summary']['item_count']);
        $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.pengendalian-peti.export.excel', ['planGroup' => $group, 'department' => 'bor', 'detail_mode' => 'non_detail']))
            ->assertOk();
    }

    public function test_03_multi_ktr_on_same_code_heat_filters_correctly_without_double_counting(): void
    {
        $group = $this->createGroup('E02 MULTI KTR FILTER');
        $date = Carbon::today()->toDateString();

        $plan = ProductionPlan::create([
            'code' => 'C-MKTR',
            'title' => $group->title,
            'plan_group_id' => $group->id,
            'item_code' => 'ITM-MKTR',
            'item_name' => 'Flange Multi KTR',
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.0,
            'po_number' => 'PO-MKTR',
            'po_quantity' => 50,
            'qty_planned' => 50,
            'qty_remaining' => 50,
            'line_number' => 1,
            'customer' => 'PT Multi',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
        ]);

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => 'SC-ORD-MKTR',
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);
        $ol = $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => 50,
            'code' => 'C-MKTR',
            'customer' => 'PT Multi',
            'item_name' => 'Flange Multi KTR',
            'size' => '2"',
            'aisi' => '304',
        ]);
        $res = SandCastingCastingResult::create([
            'heat_number' => 'H-MKTR',
            'cast_date' => $date,
            'furnace' => '2',
            'shift' => '1',
            'operator_name' => 'Op',
            'recorded_by' => $this->adminUser->id,
        ]);

        // KTR-A: 30 pcs at BOR (netto->od->cnc done)
        $ktrA = $res->lines()->create([
            'sand_casting_casting_order_line_id' => $ol->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => 'KTR-MKTR-A',
            'qty_good' => 30,
            'qty_reject' => 0,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 30.0,
            'current_stage' => 'bor',
        ]);
        foreach ([['netto', 'NETTO_CUT'], ['bubut_od', 'OD_TURNING'], ['bubut_cnc', 'CNC_MACHINING']] as [$s, $cp]) {
            SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $ktrA->id,
                'stage' => $s,
                'checkpoint_code' => $cp,
                'input_qty' => 30,
                'defect_qty' => 0,
                'good_qty' => 30,
                'status' => SandCastingStageExecution::STATUS_CONFIRMED,
                'operator_id' => $this->adminUser->id,
                'executed_at' => Carbon::now(),
                'physical_done_at' => Carbon::now(),
            ]);
        }

        // KTR-B: 20 pcs completed GD Jadi
        $ktrB = $res->lines()->create([
            'sand_casting_casting_order_line_id' => $ol->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => 'KTR-MKTR-B',
            'qty_good' => 20,
            'qty_reject' => 0,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 20.0,
            'current_stage' => 'completed',
        ]);
        foreach ([
            ['netto', 'NETTO_CUT'],
            ['bubut_od', 'OD_TURNING'],
            ['bubut_cnc', 'CNC_MACHINING'],
            ['bor', 'BOR_DRILLING'],
            ['qc', 'QC_FINAL_INSPECTION'],
            ['gudang_jadi', 'GUDANG_RECEIVE'],
        ] as [$s, $cp]) {
            SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $ktrB->id,
                'stage' => $s,
                'checkpoint_code' => $cp,
                'input_qty' => 20,
                'defect_qty' => 0,
                'good_qty' => 20,
                'status' => SandCastingStageExecution::STATUS_CONFIRMED,
                'operator_id' => $this->adminUser->id,
                'executed_at' => Carbon::now(),
                'physical_done_at' => Carbon::now(),
            ]);
        }

        $borRes = $this->crateService->getReportData($group, $this->adminUser, ['department' => 'bor', 'detail_mode' => 'non_detail']);
        $this->assertCount(1, $borRes['rows']);
        $this->assertSame(50, $borRes['rows'][0]['cor_good_pcs']);
        $this->assertSame(30, $borRes['rows'][0]['total_wip_pcs']);
        $this->assertSame(20, $borRes['rows'][0]['gudang_jadi_pcs']);
        $this->assertSame(50, $borRes['rows'][0]['gudang_jadi_pcs'] + $borRes['rows'][0]['total_wip_pcs'] + $borRes['rows'][0]['total_rusak_pcs']);
    }

    public function test_04_web_filter_ui_pdf_link_and_excel_unfiltered_integration(): void
    {
        $group = $this->createGroup('E02 UI FILTER');
        $this->createItemAtStage($group, 'C-UI-NETTO', 'H-21', 10, null);
        $this->createItemAtStage($group, 'C-UI-BOR', 'H-22', 20, 'bubut_cnc');
        $this->createItemAtStage($group, 'C-UI-GD', 'H-23', 30, 'gudang_jadi');

        $this->crateService->saveAssignments($group, [
            ['production_code' => 'C-UI-NETTO', 'heat_number' => 'H-21', 'crate_number' => '1'],
            ['production_code' => 'C-UI-BOR', 'heat_number' => 'H-22', 'crate_number' => '1'],
            ['production_code' => 'C-UI-GD', 'heat_number' => 'H-23', 'crate_number' => '2'],
        ], $this->adminUser);

        // 1. Default page: Gudang Jadi selected, detail_mode disabled + hint visible, all 3 items shown
        $defaultResp = $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.pengendalian-peti.report', $group))
            ->assertOk()
            ->assertSee('name="department"', false)
            ->assertSee('name="detail_mode"', false)
            ->assertSee('Terapkan Filter')
            ->assertSee('Reset')
            ->assertSee('Pilihan Detail tidak berpengaruh untuk Gudang Jadi')
            ->assertSee('C-UI-NETTO')
            ->assertSee('C-UI-BOR')
            ->assertSee('C-UI-GD');

        // Default PDF shows Departemen: Gudang Jadi | Mode: Semua Departemen
        $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.pengendalian-peti.export.pdf', $group))
            ->assertOk()
            ->assertSee('Departemen: <strong>Gudang Jadi</strong>', false)
            ->assertSee('Mode: <strong>Semua Departemen</strong>', false);

        // 2. Active filter: department=bor&detail_mode=detail -> shows C-UI-NETTO & C-UI-BOR, excludes C-UI-GD
        $filteredResp = $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.pengendalian-peti.report', [
                'planGroup' => $group,
                'department' => 'bor',
                'detail_mode' => 'detail',
            ]))
            ->assertOk()
            ->assertSee('C-UI-NETTO')
            ->assertSee('C-UI-BOR')
            ->assertDontSee('C-UI-GD');

        $html = $filteredResp->getContent();
        $expectedPdfUrl = route('sand-casting.report.pengendalian-peti.export.pdf', [
            'planGroup' => $group,
            'department' => 'bor',
            'detail_mode' => 'detail',
        ]);
        $expectedExcelUrl = route('sand-casting.report.pengendalian-peti.export.excel', $group);

        // PDF button carries active filter params; Excel button carries NO filter params
        $this->assertStringContainsString(str_replace('&', '&amp;', $expectedPdfUrl), $html);
        $this->assertStringContainsString('href="'.$expectedExcelUrl.'"', $html);

        // Filtered PDF renders Departemen: BOR | Mode: Detail and excludes C-UI-GD
        $this->actingAs($this->adminUser)
            ->get($expectedPdfUrl)
            ->assertOk()
            ->assertSee('Departemen: <strong>BOR</strong>', false)
            ->assertSee('Mode: <strong>Detail</strong>', false)
            ->assertSee('C-UI-NETTO')
            ->assertSee('C-UI-BOR')
            ->assertDontSee('C-UI-GD');

        // Excel remains full (all 3 items, zero cells blank)
        $fullData = $this->crateService->getReportData($group, $this->adminUser);
        $sheet2 = $this->crateService->buildExcelSpreadsheet($fullData)->getSheet(1);
        $this->assertSame('C-UI-NETTO', $sheet2->getCell('B5')->getValue());
        $this->assertSame('C-UI-BOR', $sheet2->getCell('B6')->getValue());
        $this->assertSame('C-UI-GD', $sheet2->getCell('B7')->getValue());
        $this->assertNull($sheet2->getCell('I5')->getValue()); // 0 -> blank
        $this->assertNotNull($defaultResp);
    }
}
