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
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrateControlReportUncastPlansTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private CrateControlReportService $crateService;

    private static int $seq = 9980;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution']);
        $permProdVis = Permission::firstOrCreate(['name' => 'access_production_visibility']);
        $permAuditor = Permission::firstOrCreate(['name' => 'access_auditor_visibility']);

        Role::firstOrCreate(['name' => 'admin'])->givePermissionTo([$permPlanning, $permExecution, $permProdVis, $permAuditor]);

        $this->adminUser = User::factory()->create(['email' => 'admin_uncast@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->crateService = app(CrateControlReportService::class);
    }

    private function createGroup(string $title = 'E02 UNCAST TEST'): ProductionPlanGroup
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

    private function createPlan(ProductionPlanGroup $group, string $code, bool $isClosed = false, float $weight = 2.0): ProductionPlan
    {
        $n = self::$seq++;

        return ProductionPlan::create([
            'code' => $code,
            'title' => $group->title,
            'plan_group_id' => $group->id,
            'item_code' => "ITM-UC-{$n}",
            'item_name' => "Flange {$code}",
            'aisi' => '304',
            'size' => '2"',
            'weight' => $weight,
            'po_number' => "PO-UC-{$n}",
            'po_quantity' => 50,
            'qty_planned' => 55,
            'qty_remaining' => 55,
            'line_number' => 1,
            'customer' => 'PT Uncast Test',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
            'is_closed' => $isClosed,
            'created_by' => $this->adminUser->id,
        ]);
    }

    private function createOrderLine(ProductionPlan $plan)
    {
        $n = self::$seq++;
        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "SC-UC-{$n}",
            'scheduled_date' => Carbon::today()->toDateString(),
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        return $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => 50,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'size' => $plan->size,
            'aisi' => $plan->aisi,
        ]);
    }

    private function createResultLine(ProductionPlan $plan, $orderLine, string $heat, int $qtyGood): void
    {
        $n = self::$seq++;
        $res = SandCastingCastingResult::create([
            'heat_number' => $heat,
            'cast_date' => Carbon::today()->toDateString(),
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Op',
            'recorded_by' => $this->adminUser->id,
        ]);

        $res->lines()->create([
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => "KTR-UC-{$n}",
            'qty_good' => $qtyGood,
            'qty_reject' => 0,
            'unit_weight_kg' => (float) $plan->weight,
            'total_weight_kg' => round($qtyGood * (float) $plan->weight, 2),
            'current_stage' => 'netto',
        ]);
    }

    public function test_01_uncast_plans_is_closed_cast_transitions_and_multi_heat(): void
    {
        $group = $this->createGroup('E02 UNCAST CORE');

        // 1. Plan without CastingOrderLine -> BELUM DICOR
        $this->createPlan($group, 'C-NO-ORDER');

        // 2. Plan with CastingOrderLine but without ResultLine -> BELUM DICOR
        $pWithOrder = $this->createPlan($group, 'C-ORDER-ONLY');
        $this->createOrderLine($pWithOrder);

        // 3. Plan with is_closed=true and no ResultLine -> MUST NOT appear
        $this->createPlan($group, 'C-CLOSED-UNCAST', true);

        // 4. Plan with 1 Heat -> appears once with Heat, NO extra BELUM DICOR row
        $pOneHeat = $this->createPlan($group, 'C-ONE-HEAT', false, 2.5);
        $olOne = $this->createOrderLine($pOneHeat);
        $this->createResultLine($pOneHeat, $olOne, 'H-ONE', 20);

        // 5. Plan with 2 Heats -> appears twice (per Code+Heat), NO BELUM DICOR row
        $pMulti = $this->createPlan($group, 'C-MULTI-HEAT', false, 3.0);
        $olMulti = $this->createOrderLine($pMulti);
        $this->createResultLine($pMulti, $olMulti, 'H-M1', 10);
        $this->createResultLine($pMulti, $olMulti, 'H-M2', 15);

        $data = $this->crateService->getReportData($group, $this->adminUser);

        // Closed uncast plan excluded
        $codes = collect($data['rows'])->pluck('production_code')->all();
        $this->assertNotContains('C-CLOSED-UNCAST', $codes);

        // Cast items do not get extra uncast rows
        $uncastCodes = collect($data['rows'])->where('is_uncast', true)->pluck('production_code')->all();
        $this->assertSame(['C-NO-ORDER', 'C-ORDER-ONLY'], $uncastCodes);

        // Unassigned rows: 3 with Heat first, then 2 BELUM DICOR at the end
        $this->assertCount(5, $data['unassigned_rows']);
        $this->assertFalse($data['unassigned_rows'][0]['is_uncast']);
        $this->assertFalse($data['unassigned_rows'][1]['is_uncast']);
        $this->assertFalse($data['unassigned_rows'][2]['is_uncast']);
        $this->assertTrue($data['unassigned_rows'][3]['is_uncast']);
        $this->assertTrue($data['unassigned_rows'][4]['is_uncast']);

        // KPI counts separated: 3 physical items with Heat, 2 uncast plans
        $this->assertSame(3, $data['summary']['item_count']);
        $this->assertSame(2, $data['summary']['uncast_count']);

        // plan_group_summary unaffected by BELUM DICOR rows (only actual cast items: 20+10+15 = 45 pcs netto)
        $this->assertSame(45, $data['plan_group_summary']['wip_by_stage']['netto']);
        $this->assertEquals(125.0, $data['plan_group_summary']['wip_weight_by_stage']['netto']); // 20*2.5 + 25*3.0

        // Heat empty cannot be assigned a crate
        try {
            $this->crateService->saveAssignments($group, [
                ['production_code' => 'C-NO-ORDER', 'heat_number' => '', 'crate_number' => '1'],
            ], $this->adminUser);
            $this->fail('Expected InvalidArgumentException for empty heat_number.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('wajib diisi', $e->getMessage());
        }

        // Once first Heat Number is recorded for C-NO-ORDER, its BELUM DICOR row disappears automatically
        $pNoOrder = ProductionPlan::where('code', 'C-NO-ORDER')->firstOrFail();
        $olNoOrder = $this->createOrderLine($pNoOrder);
        $this->createResultLine($pNoOrder, $olNoOrder, 'H-NEW-01', 12);

        $afterCast = $this->crateService->getReportData($group, $this->adminUser);
        $afterUncast = collect($afterCast['rows'])->where('is_uncast', true)->pluck('production_code')->all();
        $this->assertSame(['C-ORDER-ONLY'], $afterUncast);
        $this->assertSame(4, $afterCast['summary']['item_count']);
        $this->assertSame(1, $afterCast['summary']['uncast_count']);
    }

    public function test_02_department_filters_and_web_pdf_excel_consistency(): void
    {
        $group = $this->createGroup('E02 UNCAST VIEWS');
        $this->createPlan($group, 'C-UNCAST-1');

        $pCast = $this->createPlan($group, 'C-CAST-NETTO', false, 2.0);
        $olCast = $this->createOrderLine($pCast);
        $this->createResultLine($pCast, $olCast, 'H-CN1', 25);

        // Department filters netto..qc (Non-Detail and Detail) MUST NOT include BELUM DICOR
        foreach (['netto', 'bubut_od', 'bubut_cnc', 'bor', 'qc'] as $dept) {
            foreach (['non_detail', 'detail'] as $mode) {
                $res = $this->crateService->getReportData($group, $this->adminUser, [
                    'department' => $dept,
                    'detail_mode' => $mode,
                ]);
                $uncast = collect($res['rows'])->where('is_uncast', true)->count();
                $this->assertSame(0, $uncast, "BELUM DICOR leaked into {$dept} ({$mode})");
            }
        }

        // Web view renders separated KPI, COR badge, and BELUM DICOR status
        $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.pengendalian-peti.report', $group))
            ->assertOk()
            ->assertSee('Belum Dicor')
            ->assertSee('1 Kode')
            ->assertSee('C-UNCAST-1')
            ->assertSee('BELUM DICOR')
            ->assertSee('>COR<', false);

        // PDF view renders cor-uncast COR cell and BELUM DICOR status
        $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.pengendalian-peti.export.pdf', $group))
            ->assertOk()
            ->assertSee('C-UNCAST-1')
            ->assertSee('class="cor-uncast">COR<', false)
            ->assertSee('BELUM DICOR')
            ->assertSee('Belum Dicor: 1 Item');

        // Excel Sheet 2 Detail Produksi includes BELUM DICOR with COR and blank qty cells; Sheet 1 item_count stays 1
        $fullData = $this->crateService->getReportData($group, $this->adminUser);
        $spreadsheet = $this->crateService->buildExcelSpreadsheet($fullData);
        $sheet1 = $spreadsheet->getSheet(0);
        $sheet2 = $spreadsheet->getSheet(1);

        $this->assertSame(1, $sheet1->getCell('B5')->getValue()); // Belum Masuk Peti physical item_count = 1
        $this->assertSame('C-CAST-NETTO', $sheet2->getCell('B5')->getValue());
        $this->assertSame('C-UNCAST-1', $sheet2->getCell('B6')->getValue());
        $this->assertSame('', $sheet2->getCell('C6')->getValue()); // Heat blank
        $this->assertSame('COR', $sheet2->getCell('H6')->getValue()); // COR GOOD = COR
        $this->assertNull($sheet2->getCell('I6')->getValue()); // COR REJECT blank
        $this->assertNull($sheet2->getCell('J6')->getValue()); // NETTO blank
        $this->assertSame('BELUM DICOR', $sheet2->getCell('U6')->getValue());
    }

    public function test_03_duplicate_production_code_in_same_plan_group_is_not_silently_deduplicated(): void
    {
        $group = $this->createGroup('E02 DUP CODE');
        $this->createPlan($group, 'C-DUP-01');
        $this->createPlan($group, 'C-DUP-01');

        $data = $this->crateService->getReportData($group, $this->adminUser);
        $uncast = collect($data['rows'])->where('is_uncast', true)->values();

        // Both records are preserved without silent merging/deduplication
        $this->assertCount(2, $uncast);
        $this->assertNotSame($uncast[0]['production_plan_id'], $uncast[1]['production_plan_id']);
    }
}
