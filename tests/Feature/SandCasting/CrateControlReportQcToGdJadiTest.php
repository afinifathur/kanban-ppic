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

class CrateControlReportQcToGdJadiTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private CrateControlReportService $crateService;

    private static int $seq = 9800;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution']);
        $permProdVis = Permission::firstOrCreate(['name' => 'access_production_visibility']);
        $permAuditor = Permission::firstOrCreate(['name' => 'access_auditor_visibility']);

        Role::firstOrCreate(['name' => 'admin'])->givePermissionTo([$permPlanning, $permExecution, $permProdVis, $permAuditor]);

        $this->adminUser = User::factory()->create(['email' => 'admin_qc_gd@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->crateService = app(CrateControlReportService::class);
    }

    private function createGroup(string $title = 'E02 QC TO GD'): ProductionPlanGroup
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

    private function createPlanAndOrderLine(ProductionPlanGroup $group, string $code, int $qtyPlanned): array
    {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        $plan = ProductionPlan::create([
            'code' => $code,
            'title' => $group->title,
            'plan_group_id' => $group->id,
            'item_code' => "ITM-QG-{$n}",
            'item_name' => "Flange {$code}",
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.0,
            'po_number' => "PO-QG-{$n}",
            'po_quantity' => $qtyPlanned,
            'qty_planned' => $qtyPlanned,
            'qty_remaining' => $qtyPlanned,
            'line_number' => 1,
            'customer' => 'PT QC GD Test',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
            'created_by' => $this->adminUser->id,
        ]);

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "SC-QG-{$n}",
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $orderLine = $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => $qtyPlanned,
            'code' => $code,
            'customer' => 'PT QC GD Test',
            'item_name' => "Flange {$code}",
            'size' => '2"',
            'aisi' => '304',
        ]);

        return [$plan, $orderLine];
    }

    private function createKtrWithStages(
        ProductionPlan $plan,
        $orderLine,
        string $heat,
        int $qtyGood,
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
            'production_plan_id' => $plan->id,
            'traveler_number' => "KTR-QG-{$n}",
            'qty_good' => $qtyGood,
            'qty_reject' => 0,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => (float) $qtyGood,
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

    public function test_01_single_ktr_qc_wip_vs_qc_done_vs_gudang_receive_done(): void
    {
        $group = $this->createGroup('E02 SINGLE KTR');

        // 1. Belum scan QC (BOR done = 100) -> QC WIP = 100, GD JADI = 0, PROSES WIP
        [$p1, $ol1] = $this->createPlanAndOrderLine($group, 'C-NO-QC', 100);
        $this->createKtrWithStages($p1, $ol1, 'H-01', 100, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0,
        ]);

        // 2. QC selesai, belum scan Gudang -> QC WIP = 0, GD JADI = 100, PROSES WIP
        [$p2, $ol2] = $this->createPlanAndOrderLine($group, 'C-QC-ONLY', 100);
        $this->createKtrWithStages($p2, $ol2, 'H-02', 100, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'qc' => 0,
        ]);

        // 3. QC selesai + Gudang selesai -> QC WIP = 0, GD JADI = 100 (no double count), SELESAI GUDANG JADI
        [$p3, $ol3] = $this->createPlanAndOrderLine($group, 'C-QC-GD', 100);
        $this->createKtrWithStages($p3, $ol3, 'H-03', 100, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'qc' => 0, 'gudang_jadi' => 0,
        ]);

        $report = $this->crateService->getReportData($group, $this->adminUser);
        $rows = collect($report['rows'])->keyBy('production_code');

        $r1 = $rows['C-NO-QC'];
        $this->assertSame(100, $r1['wip_by_stage']['qc']);
        $this->assertSame(0, $r1['gudang_jadi_pcs']);
        $this->assertSame('PROSES WIP', $r1['status_label']);
        $this->assertSame(100, $r1['total_wip_pcs'] + $r1['total_rusak_pcs'] + $r1['gudang_jadi_pcs']);

        $r2 = $rows['C-QC-ONLY'];
        $this->assertSame(0, $r2['wip_by_stage']['qc']);
        $this->assertSame(0, $r2['total_wip_pcs']);
        $this->assertSame(100, $r2['gudang_jadi_pcs']);
        $this->assertSame('PROSES WIP', $r2['status_label']);
        $this->assertSame(100, $r2['total_wip_pcs'] + $r2['total_rusak_pcs'] + $r2['gudang_jadi_pcs']);

        $r3 = $rows['C-QC-GD'];
        $this->assertSame(0, $r3['wip_by_stage']['qc']);
        $this->assertSame(0, $r3['total_wip_pcs']);
        $this->assertSame(100, $r3['gudang_jadi_pcs']);
        $this->assertSame('SELESAI GUDANG JADI', $r3['status_label']);
        $this->assertSame(100, $r3['total_wip_pcs'] + $r3['total_rusak_pcs'] + $r3['gudang_jadi_pcs']);
    }

    public function test_02_multi_ktr_mixed_progression_and_status_transitions(): void
    {
        $group = $this->createGroup('E02 MULTI KTR');
        [$plan, $ol] = $this->createPlanAndOrderLine($group, 'C-MULTI', 100);

        // KTR 1: QC selesai, Gudang belum scan (40 PCS)
        $ktr1 = $this->createKtrWithStages($plan, $ol, 'H-M1', 40, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'qc' => 0,
        ]);

        // KTR 2: BOR selesai, QC belum scan (30 PCS)
        $ktr2 = $this->createKtrWithStages($plan, $ol, 'H-M1', 30, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0,
        ]);

        // KTR 3: QC selesai, Gudang sudah scan (30 PCS)
        $this->createKtrWithStages($plan, $ol, 'H-M1', 30, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'qc' => 0, 'gudang_jadi' => 0,
        ]);

        // Phase A: KTR 1 (QC only 40), KTR 2 (WIP QC 30), KTR 3 (QC+GD 30) -> QC=30, GD=70, PROSES WIP
        $step1 = $this->crateService->getReportData($group, $this->adminUser)['rows'][0];
        $this->assertSame(100, $step1['cor_good_pcs']);
        $this->assertSame(30, $step1['wip_by_stage']['qc']);
        $this->assertSame(30, $step1['total_wip_pcs']);
        $this->assertSame(70, $step1['gudang_jadi_pcs']);
        $this->assertSame('PROSES WIP', $step1['status_label']);
        $this->assertSame(100, $step1['total_wip_pcs'] + $step1['total_rusak_pcs'] + $step1['gudang_jadi_pcs']);

        // Phase B: KTR 2 finishes QC (not yet GD) -> QC=0, GD=100, still PROSES WIP
        SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $ktr2->id,
            'stage' => 'qc',
            'checkpoint_code' => 'QC_FINAL_INSPECTION',
            'input_qty' => 30,
            'defect_qty' => 0,
            'good_qty' => 30,
            'status' => SandCastingStageExecution::STATUS_CONFIRMED,
            'operator_id' => $this->adminUser->id,
            'executed_at' => Carbon::now(),
            'physical_done_at' => Carbon::now(),
        ]);

        $step2 = $this->crateService->getReportData($group, $this->adminUser)['rows'][0];
        $this->assertSame(0, $step2['wip_by_stage']['qc']);
        $this->assertSame(0, $step2['total_wip_pcs']);
        $this->assertSame(100, $step2['gudang_jadi_pcs']);
        $this->assertSame('PROSES WIP', $step2['status_label']);

        // Phase C: All remaining KTRs finish GUDANG_RECEIVE -> QC=0, GD=100, SELESAI GUDANG JADI
        foreach ([$ktr1, $ktr2] as $k) {
            SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $k->id,
                'stage' => 'gudang_jadi',
                'checkpoint_code' => 'GUDANG_RECEIVE',
                'input_qty' => (int) $k->qty_good,
                'defect_qty' => 0,
                'good_qty' => (int) $k->qty_good,
                'status' => SandCastingStageExecution::STATUS_CONFIRMED,
                'operator_id' => $this->adminUser->id,
                'executed_at' => Carbon::now(),
                'physical_done_at' => Carbon::now(),
            ]);
        }

        $step3 = $this->crateService->getReportData($group, $this->adminUser)['rows'][0];
        $this->assertSame(0, $step3['wip_by_stage']['qc']);
        $this->assertSame(0, $step3['total_wip_pcs']);
        $this->assertSame(100, $step3['gudang_jadi_pcs']);
        $this->assertSame('SELESAI GUDANG JADI', $step3['status_label']);
    }

    public function test_03_department_filters_exclude_qc_done_from_qc_wip_and_keep_gudang_jadi_full(): void
    {
        $group = $this->createGroup('E02 FILTER QC');

        [$p1, $ol1] = $this->createPlanAndOrderLine($group, 'C-WIP-NETTO', 20);
        $this->createKtrWithStages($p1, $ol1, 'H-F1', 20, []);

        [$p2, $ol2] = $this->createPlanAndOrderLine($group, 'C-WIP-QC', 20);
        $this->createKtrWithStages($p2, $ol2, 'H-F2', 20, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0,
        ]);

        [$p3, $ol3] = $this->createPlanAndOrderLine($group, 'C-QC-DONE', 20);
        $this->createKtrWithStages($p3, $ol3, 'H-F3', 20, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'qc' => 0,
        ]);

        $qcNonDetail = collect($this->crateService->getReportData($group, $this->adminUser, [
            'department' => 'qc', 'detail_mode' => 'non_detail',
        ])['rows'])->pluck('production_code')->all();
        $this->assertSame(['C-WIP-QC'], $qcNonDetail);

        $qcDetail = collect($this->crateService->getReportData($group, $this->adminUser, [
            'department' => 'qc', 'detail_mode' => 'detail',
        ])['rows'])->pluck('production_code')->all();
        $this->assertSame(['C-WIP-NETTO', 'C-WIP-QC'], $qcDetail);

        $gudangJadi = collect($this->crateService->getReportData($group, $this->adminUser, [
            'department' => 'gudang_jadi',
        ])['rows'])->pluck('production_code')->all();
        $this->assertSame(['C-WIP-NETTO', 'C-WIP-QC', 'C-QC-DONE'], $gudangJadi);
    }

    public function test_04_defects_rusak_total_and_legacy_edge_cases(): void
    {
        $group = $this->createGroup('E02 DEFECTS LEGACY');

        // 1. Defect before QC + defect at QC -> GD JADI = 100 - 10 - 5 = 85
        [$p1, $ol1] = $this->createPlanAndOrderLine($group, 'C-DEF-QC', 100);
        $this->createKtrWithStages($p1, $ol1, 'H-D1', 100, [
            'netto' => 4, 'bubut_od' => 0, 'bubut_cnc' => 6, 'bor' => 0, 'qc' => 5,
        ]);

        // 2. Rusak total (all COR good lost to defects) -> RUSAK TOTAL
        [$p2, $ol2] = $this->createPlanAndOrderLine($group, 'C-RUSAK-ALL', 50);
        $this->createKtrWithStages($p2, $ol2, 'H-D2', 50, [
            'netto' => 50,
        ]);

        // 3. Legacy GUDANG_RECEIVE without QC_FINAL_INSPECTION -> safe fallback to GD JADI = 30, SELESAI GUDANG JADI
        [$p3, $ol3] = $this->createPlanAndOrderLine($group, 'C-LEG-GD', 30);
        $this->createKtrWithStages($p3, $ol3, 'H-D3', 30, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'gudang_jadi' => 0,
        ]);

        // 4. Anomalous GUDANG_RECEIVE with defect after QC -> QC output (40) remains authoritative, conservation holds
        [$p4, $ol4] = $this->createPlanAndOrderLine($group, 'C-ANOM-GD', 40);
        $this->createKtrWithStages($p4, $ol4, 'H-D4', 40, [
            'netto' => 0, 'bubut_od' => 0, 'bubut_cnc' => 0, 'bor' => 0, 'qc' => 0, 'gudang_jadi' => 3,
        ]);

        $rows = collect($this->crateService->getReportData($group, $this->adminUser)['rows'])->keyBy('production_code');

        $r1 = $rows['C-DEF-QC'];
        $this->assertSame(15, $r1['total_rusak_pcs']);
        $this->assertSame(85, $r1['gudang_jadi_pcs']);
        $this->assertSame(0, $r1['total_wip_pcs']);
        $this->assertSame('PROSES WIP', $r1['status_label']);
        $this->assertSame(100, $r1['total_wip_pcs'] + $r1['total_rusak_pcs'] + $r1['gudang_jadi_pcs']);

        $r2 = $rows['C-RUSAK-ALL'];
        $this->assertSame(50, $r2['total_rusak_pcs']);
        $this->assertSame(0, $r2['gudang_jadi_pcs']);
        $this->assertSame(0, $r2['total_wip_pcs']);
        $this->assertSame('RUSAK TOTAL', $r2['status_label']);

        $r3 = $rows['C-LEG-GD'];
        $this->assertSame(0, $r3['total_wip_pcs']);
        $this->assertSame(30, $r3['gudang_jadi_pcs']);
        $this->assertSame('SELESAI GUDANG JADI', $r3['status_label']);
        $this->assertSame(30, $r3['total_wip_pcs'] + $r3['total_rusak_pcs'] + $r3['gudang_jadi_pcs']);

        $r4 = $rows['C-ANOM-GD'];
        $this->assertSame(0, $r4['total_wip_pcs']);
        $this->assertSame(40, $r4['gudang_jadi_pcs']);
        $this->assertSame('SELESAI GUDANG JADI', $r4['status_label']);
        $this->assertSame(40, $r4['total_wip_pcs'] + $r4['total_rusak_pcs'] + $r4['gudang_jadi_pcs']);
    }
}
