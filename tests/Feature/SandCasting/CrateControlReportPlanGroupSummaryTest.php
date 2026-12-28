<?php

namespace Tests\Feature\SandCasting;

use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use App\Services\SandCasting\CrateControlReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrateControlReportPlanGroupSummaryTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private CrateControlReportService $crateService;

    private static int $seq = 9950;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution']);
        $permProdVis = Permission::firstOrCreate(['name' => 'access_production_visibility']);
        $permAuditor = Permission::firstOrCreate(['name' => 'access_auditor_visibility']);

        Role::firstOrCreate(['name' => 'admin'])->givePermissionTo([$permPlanning, $permExecution, $permProdVis, $permAuditor]);

        $this->adminUser = User::factory()->create(['email' => 'admin_pg_sum@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->crateService = app(CrateControlReportService::class);
    }

    private function createGroup(string $title = 'E02 PG SUMMARY'): ProductionPlanGroup
    {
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

    private function createPlanAndOrder(ProductionPlanGroup $group, string $code, int $qtyPlanned, ?float $planWeight): array
    {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        $plan = ProductionPlan::create([
            'code' => $code,
            'title' => $group->title,
            'plan_group_id' => $group->id,
            'item_code' => "ITM-PS-{$n}",
            'item_name' => "Flange {$code}",
            'aisi' => '304',
            'size' => '2"',
            'weight' => $planWeight,
            'po_number' => "PO-PS-{$n}",
            'po_quantity' => $qtyPlanned,
            'qty_planned' => $qtyPlanned,
            'qty_remaining' => $qtyPlanned,
            'line_number' => 1,
            'customer' => 'PT Summary Test',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
            'created_by' => $this->adminUser->id,
        ]);

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "SC-PS-{$n}",
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $orderLine = $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => $qtyPlanned,
            'code' => $code,
            'customer' => 'PT Summary Test',
            'item_name' => "Flange {$code}",
            'size' => '2"',
            'aisi' => '304',
        ]);

        return [$plan, $orderLine];
    }

    private function createKtr(
        ?ProductionPlan $directPlan,
        $orderLine,
        string $heat,
        int $qtyGood,
        ?float $lineUnitWeight,
        array $stagesWithDefects
    ): SandCastingCastingResultLine {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        $result = SandCastingCastingResult::create([
            'heat_number' => $heat,
            'cast_date' => $date,
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Op',
            'recorded_by' => $this->adminUser->id,
        ]);

        $ktr = $result->lines()->create([
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $directPlan?->id,
            'traveler_number' => "KTR-PS-{$n}",
            'qty_good' => $qtyGood,
            'qty_reject' => 0,
            'unit_weight_kg' => $lineUnitWeight ?? 0.0,
            'total_weight_kg' => round($qtyGood * ($lineUnitWeight ?? 0.0), 2),
            'current_stage' => 'netto',
        ]);

        $checkpoints = [
            'netto' => 'NETTO_CUT',
            'bubut_od' => 'OD_TURNING',
            'bubut_cnc' => 'CNC_MACHINING',
            'bor' => 'BOR_DRILLING',
            'qc' => 'QC_FINAL_INSPECTION',
            'gudang_jadi' => 'GUDANG_RECEIVE',
        ];

        $running = $qtyGood;
        foreach ($stagesWithDefects as $stg => $def) {
            $def = (int) $def;
            $good = max(0, $running - $def);
            SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $ktr->id,
                'stage' => $stg,
                'checkpoint_code' => $checkpoints[$stg],
                'input_qty' => $running,
                'defect_qty' => $def,
                'good_qty' => $good,
                'status' => SandCastingStageExecution::STATUS_CONFIRMED,
                'operator_id' => $this->adminUser->id,
                'executed_at' => Carbon::now(),
                'physical_done_at' => Carbon::now(),
            ]);
            $running = $good;
        }

        return $ktr;
    }

    public function test_01_plan_group_summary_pcs_kg_crated_uncrated_and_weight_fallbacks(): void
    {
        $group = $this->createGroup('E02 PG WEIGHTS');

        // 1. Crated item at NETTO: 20 pcs * 2.50 kg (from line.unit_weight_kg; plan.weight=1.0, qty_planned=999 ignored)
        [$pNetto, $olNetto] = $this->createPlanAndOrder($group, 'C-SUM-NETTO', 999, 1.00);
        $this->createKtr($pNetto, $olNetto, 'H-S1', 20, 2.50, []);

        // 2. Uncrated item at OD: 15 pcs * 3.20 kg (line.unit_weight_kg=null -> fallback to plan.weight=3.20)
        [$pOd, $olOd] = $this->createPlanAndOrder($group, 'C-SUM-OD', 500, 3.20);
        $this->createKtr($pOd, $olOd, 'H-S2', 15, null, ['netto' => 0]);

        // 3. Fallback via castingOrderLine->productionPlan->weight when direct production_plan_id IS NULL (CNC: 10 pcs * 4.50 kg)
        [, $olCnc] = $this->createPlanAndOrder($group, 'C-SUM-CNC', 300, 4.50);
        $this->createKtr(null, $olCnc, 'H-S3', 10, null, ['netto' => 0, 'bubut_od' => 0]);

        // 4. Item at BOR with NULL/0 weight: 12 pcs * 0.0 kg -> must not error
        [$pBor, $olBor] = $this->createPlanAndOrder($group, 'C-SUM-BOR', 100, null);
        $this->createKtr($pBor, $olBor, 'H-S4', 12, 0.0, ['netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0]);

        // 5. Item at QC: 8 pcs * 1.25 kg
        [$pQc, $olQc] = $this->createPlanAndOrder($group, 'C-SUM-QC', 100, 1.25);
        $this->createKtr($pQc, $olQc, 'H-S5', 8, null, ['netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0]);

        // 6. Multi-KTR GD JADI (same Code+Heat, different unit weights, one with GUDANG_RECEIVE -> no double count):
        // KTR-A: QC done 10 pcs * 2.10 kg = 21.00 kg
        // KTR-B: QC + GUDANG_RECEIVE done 5 pcs * 2.40 kg = 12.00 kg
        [$pGd, $olGd] = $this->createPlanAndOrder($group, 'C-SUM-GD', 100, 1.00);
        $this->createKtr($pGd, $olGd, 'H-S6', 10, 2.10, ['netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'qc' => 0]);
        $this->createKtr($pGd, $olGd, 'H-S6', 5, 2.40, ['netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'qc' => 0, 'gudang_jadi' => 0]);

        // Assign only C-SUM-NETTO and C-SUM-GD to crates; leave OD, CNC, BOR, QC unassigned
        $this->crateService->saveAssignments($group, [
            ['production_code' => 'C-SUM-NETTO', 'heat_number' => 'H-S1', 'crate_number' => '1'],
            ['production_code' => 'C-SUM-GD', 'heat_number' => 'H-S6', 'crate_number' => '2'],
        ], $this->adminUser);

        $default = $this->crateService->getReportData($group, $this->adminUser);
        $pg = $default['plan_group_summary'];

        $this->assertSame([
            'netto' => 20,
            'bubut_od' => 15,
            'bubut_cnc' => 10,
            'bor' => 12,
            'qc' => 8,
        ], $pg['wip_by_stage']);

        $this->assertEquals([
            'netto' => 50.0,
            'bubut_od' => 48.0,
            'bubut_cnc' => 45.0,
            'bor' => 0.0,
            'qc' => 10.0,
        ], $pg['wip_weight_by_stage']);

        $this->assertSame(15, $pg['gudang_jadi_pcs']);
        $this->assertEquals(33.0, $pg['gudang_jadi_kg']);

        // Independent of department filter: BOR Non-Detail filters rows, but plan_group_summary stays identical!
        $borFiltered = $this->crateService->getReportData($group, $this->adminUser, [
            'department' => 'bor',
            'detail_mode' => 'non_detail',
        ]);
        $this->assertCount(1, $borFiltered['rows']);
        $this->assertSame($pg, $borFiltered['plan_group_summary']);

        $qcFiltered = $this->crateService->getReportData($group, $this->adminUser, [
            'department' => 'qc',
            'detail_mode' => 'detail',
        ]);
        $this->assertSame($pg, $qcFiltered['plan_group_summary']);
    }

    public function test_02_pdf_renders_summary_once_inside_tbody_aligned_with_17_columns_across_multipage_dataset(): void
    {
        $group = $this->createGroup('E02 MULTIPAGE PDF');

        // Create 45 items across multiple crates so printed output spans multiple pages
        $assignments = [];
        for ($i = 1; $i <= 45; $i++) {
            $code = sprintf('C-MP-%02d', $i);
            $heat = sprintf('H-MP-%02d', $i);
            [$p, $ol] = $this->createPlanAndOrder($group, $code, 20, 1.50);
            $this->createKtr($p, $ol, $heat, 20, null, $i % 2 === 0 ? ['netto' => 0] : []);
            $assignments[] = [
                'production_code' => $code,
                'heat_number' => $heat,
                'crate_number' => (string) (($i % 5) + 1),
            ];
        }
        $this->crateService->saveAssignments($group, $assignments, $this->adminUser);

        $response = $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.pengendalian-peti.export.pdf', [
                'planGroup' => $group,
                'department' => 'bubut_od',
                'detail_mode' => 'non_detail',
            ]))
            ->assertOk();

        $html = $response->getContent();

        // 1. Summary row appears once (inside tbody, NOT inside thead)
        $this->assertSame(1, substr_count($html, 'TOTAL PLAN GROUP'));
        $this->assertStringContainsString('display: table-header-group;', $html);

        $theadStart = strpos($html, '<thead>');
        $theadEnd = strpos($html, '</thead>');
        $tbodyStart = strpos($html, '<tbody>');
        $summaryPos = strpos($html, 'TOTAL PLAN GROUP');

        $this->assertNotFalse($theadStart);
        $this->assertNotFalse($theadEnd);
        $this->assertNotFalse($tbodyStart);
        $this->assertNotFalse($summaryPos);
        $this->assertGreaterThan($theadEnd, $summaryPos);
        $this->assertGreaterThan($tbodyStart, $summaryPos);

        // 2. Verify exact 17-column alignment in the summary row (colspan="3" + 14 <td> = 17 columns)
        preg_match('/<tr class="plan-group-summary-row">(.*?)<\/tr>/s', $html, $matches);
        $this->assertNotEmpty($matches[1] ?? '');
        $tdCount = substr_count($matches[1], '<td');
        $this->assertSame(15, $tdCount); // 1 colspan="3" + 14 single columns = 17 columns

        // 3. Verify unfiltered Plan Group totals appear even under BOR/OD filter:
        // 23 odd items at NETTO (460 PCS, 690.00 KG), 22 even items at OD (440 PCS, 660.00 KG)
        $this->assertStringContainsString('460 PCS', $matches[1]);
        $this->assertStringContainsString('690.00 KG', $matches[1]);
        $this->assertStringContainsString('440 PCS', $matches[1]);
        $this->assertStringContainsString('660.00 KG', $matches[1]);
    }
}
