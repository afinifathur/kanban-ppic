<?php

namespace Tests\Feature\SandCasting;

use App\Models\PackingCrateAssignment;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrateControlReportPhase2Test extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $ppicFlangeSs;

    private User $auditorUser;

    private User $salesUser;

    private static int $seq = 9200;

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
        Role::firstOrCreate(['name' => 'sales']);

        $this->adminUser = User::factory()->create(['email' => 'admin_crate_p2@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->ppicFlangeSs = User::factory()->create([
            'email' => 'ppic_crate_p2@peroniks.com',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlangeSs->assignRole('ppic');

        $this->auditorUser = User::factory()->create(['email' => 'auditor_crate_p2@peroniks.com']);
        $this->auditorUser->assignRole('auditor');

        $this->salesUser = User::factory()->create(['email' => 'sales_crate_p2@peroniks.com']);
        $this->salesUser->assignRole('sales');
    }

    private function createGroup(string $title, string $domain = ProductionPlan::DOMAIN_SAND_CASTING, string $scope = 'FLANGE_STAINLESS'): ProductionPlanGroup
    {
        $n = self::$seq++;
        $date = Carbon::today()->subDays($n % 10)->toDateString();

        return ProductionPlanGroup::create([
            'title' => $title,
            'plan_date' => $date,
            'production_domain' => $domain,
            'product_scope' => $scope,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'active_group_key' => ProductionPlanGroup::computeActiveGroupKey($date, $title, $domain, $scope),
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
            'item_code' => "ITM-{$n}",
            'item_name' => $itemName,
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.50,
            'po_number' => "PO-{$n}",
            'po_quantity' => 50,
            'qty_planned' => 50,
            'qty_remaining' => 50,
            'line_number' => 1,
            'customer' => 'PT Mitra Peti',
            'product_scope' => $group->product_scope,
            'production_domain' => $group->production_domain,
            'status' => 'active',
        ]);
    }

    private function createResultLine(
        ?ProductionPlan $directPlan,
        string $heatNumber,
        int $qtyGood,
        int $qtyReject = 0,
        ?ProductionPlan $orderPlan = null
    ): SandCastingCastingResultLine {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "SC-ORD-CR-{$n}",
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $effectiveOrderPlan = $orderPlan ?? $directPlan;
        $orderLine = $order->lines()->create([
            'production_plan_id' => $effectiveOrderPlan?->id,
            'qty_ordered' => $qtyGood,
            'code' => $effectiveOrderPlan?->code ?? "ORD-{$n}",
            'customer' => 'PT Mitra Peti',
            'item_name' => $effectiveOrderPlan?->item_name ?? "Item {$n}",
            'size' => '2"',
            'aisi' => '304',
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

        return $result->lines()->create([
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $directPlan?->id,
            'traveler_number' => "KTR-CR-{$n}",
            'qty_good' => $qtyGood,
            'qty_reject' => $qtyReject,
            'unit_weight_kg' => 1.50,
            'total_weight_kg' => $qtyGood * 1.50,
            'current_stage' => 'netto',
        ]);
    }

    public function test_01_index_only_lists_sand_casting_groups_within_scope(): void
    {
        $scGroup = $this->createGroup('E02 JANUARI', ProductionPlan::DOMAIN_SAND_CASTING, 'FLANGE_STAINLESS');
        $otherScopeGroup = $this->createGroup('BESI JANUARI', ProductionPlan::DOMAIN_SAND_CASTING, 'FLANGE_BESI');
        $lwGroup = $this->createGroup('LW JANUARI', ProductionPlan::DOMAIN_LOST_WAX, 'FLANGE_STAINLESS');

        $res = $this->actingAs($this->ppicFlangeSs)
            ->getJson(route('sand-casting.report.pengendalian-peti.index'))
            ->assertOk()
            ->json('data.groups');

        $ids = collect($res)->pluck('id')->all();
        $this->assertContains($scGroup->id, $ids);
        $this->assertNotContains($otherScopeGroup->id, $ids);
        $this->assertNotContains($lwGroup->id, $ids);

        // Lost Wax group cannot be accessed directly
        $this->actingAs($this->adminUser)
            ->getJson(route('sand-casting.report.pengendalian-peti.setup', $lwGroup))
            ->assertNotFound();
    }

    public function test_02_same_heat_with_two_codes_and_same_code_with_multiple_heats_work_independently(): void
    {
        $group = $this->createGroup('E02 JANUARI');
        $plan1 = $this->createPlan($group, '268ET884', 'SS304 2" JIS 10K');
        $plan2 = $this->createPlan($group, '268ET885', 'SS304 8" JIS 10K');

        $this->createResultLine($plan1, 'A226122604', 20);
        $this->createResultLine($plan2, 'A226122604', 15);
        $this->createResultLine($plan1, 'A226122605', 10);

        $this->actingAs($this->ppicFlangeSs)
            ->postJson(route('sand-casting.report.pengendalian-peti.save', $group), [
                'assignments' => [
                    ['production_code' => '268ET884', 'heat_number' => 'A226122604', 'crate_number' => '1'],
                    ['production_code' => '268ET885', 'heat_number' => 'A226122604', 'crate_number' => '2'],
                    ['production_code' => '268ET884', 'heat_number' => 'A226122605', 'crate_number' => '3'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.saved_count', 3);

        $report = $this->actingAs($this->ppicFlangeSs)
            ->getJson(route('sand-casting.report.pengendalian-peti.report', $group))
            ->assertOk()
            ->json('data');

        $this->assertCount(3, $report['crate_groups']);
        $this->assertSame('1', $report['crate_groups'][0]['crate_number']);
        $this->assertSame('268ET884', $report['crate_groups'][0]['items'][0]['production_code']);
        $this->assertSame('2', $report['crate_groups'][1]['crate_number']);
        $this->assertSame('268ET885', $report['crate_groups'][1]['items'][0]['production_code']);
        $this->assertSame('3', $report['crate_groups'][2]['crate_number']);
        $this->assertSame('A226122605', $report['crate_groups'][2]['items'][0]['heat_number']);
    }

    public function test_03_multi_ktr_on_same_code_heat_aggregates_without_double_counting_and_conserves_qty(): void
    {
        $group = $this->createGroup('E02 MULTI KTR');
        $plan = $this->createPlan($group, '268ET900');

        // KTR-1: 30 good, 2 reject at cor; netto done defect 3 -> wip at bubut_od = 27
        $ktr1 = $this->createResultLine($plan, 'A226122610', 30, 2);
        SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $ktr1->id,
            'stage' => 'netto',
            'checkpoint_code' => 'NETTO_CUT',
            'input_qty' => 30,
            'defect_qty' => 3,
            'good_qty' => 27,
            'status' => SandCastingStageExecution::STATUS_CONFIRMED,
            'operator_id' => $this->adminUser->id,
            'executed_at' => Carbon::now(),
            'physical_done_at' => Carbon::now(),
        ]);

        // KTR-2 (fallback via castingOrderLine, direct production_plan_id NULL): 20 good, netto+od+cnc+bor+qc+gd done, defect 1 at qc -> gudang_jadi = 19
        $ktr2 = $this->createResultLine(null, 'A226122610', 20, 0, $plan);
        foreach ([
            ['netto', 'NETTO_CUT', 20, 0, 20],
            ['bubut_od', 'OD_TURNING', 20, 0, 20],
            ['bubut_cnc', 'CNC_MACHINING', 20, 0, 20],
            ['bor', 'BOR_DRILLING', 20, 0, 20],
            ['qc', 'QC_FINAL_INSPECTION', 20, 1, 19],
            ['gudang_jadi', 'GUDANG_RECEIVE', 19, 0, 19],
        ] as [$stg, $cp, $in, $def, $gd]) {
            SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $ktr2->id,
                'stage' => $stg,
                'checkpoint_code' => $cp,
                'input_qty' => $in,
                'defect_qty' => $def,
                'good_qty' => $gd,
                'status' => SandCastingStageExecution::STATUS_CONFIRMED,
                'operator_id' => $this->adminUser->id,
                'executed_at' => Carbon::now(),
                'physical_done_at' => Carbon::now(),
            ]);
        }

        $this->actingAs($this->ppicFlangeSs)
            ->postJson(route('sand-casting.report.pengendalian-peti.save', $group), [
                'assignments' => [
                    ['production_code' => '268ET900', 'heat_number' => 'A226122610', 'crate_number' => '1'],
                ],
            ])
            ->assertOk();

        $report = $this->actingAs($this->ppicFlangeSs)
            ->getJson(route('sand-casting.report.pengendalian-peti.report', $group))
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $report['rows']);
        $row = $report['rows'][0];

        // 30 + 20 = 50 COR Good; 2 COR Reject separated
        $this->assertSame(2, $row['ktr_count']);
        $this->assertSame(50, $row['cor_good_pcs']);
        $this->assertSame(2, $row['cor_reject_pcs']);
        $this->assertSame(19, $row['gudang_jadi_pcs']);
        $this->assertSame(27, $row['total_wip_pcs']);
        $this->assertSame(27, $row['wip_by_stage']['bubut_od']);
        $this->assertSame(4, $row['total_rusak_pcs']); // 3 (netto KTR1) + 1 (qc KTR2)

        // Strict conservation: COR Good == Gudang Jadi + Total WIP + Total Rusak
        $this->assertSame(
            $row['cor_good_pcs'],
            $row['gudang_jadi_pcs'] + $row['total_wip_pcs'] + $row['total_rusak_pcs']
        );

        // Production transactions untouched
        $this->assertSame(30, $ktr1->fresh()->qty_good);
        $this->assertSame(20, $ktr2->fresh()->qty_good);
    }

    public function test_04_empty_crate_deletes_active_assignment_and_invalid_combo_is_rejected(): void
    {
        $group = $this->createGroup('E02 CLEAR');
        $plan = $this->createPlan($group, '268ET910');
        $this->createResultLine($plan, 'A226122611', 10);

        // Save
        $this->actingAs($this->ppicFlangeSs)
            ->postJson(route('sand-casting.report.pengendalian-peti.save', $group), [
                'assignments' => [
                    ['production_code' => '268ET910', 'heat_number' => 'A226122611', 'crate_number' => '5'],
                ],
            ])
            ->assertOk();
        $this->assertDatabaseCount('packing_crate_assignments', 1);

        // Clear via empty crate_number
        $this->actingAs($this->ppicFlangeSs)
            ->postJson(route('sand-casting.report.pengendalian-peti.save', $group), [
                'assignments' => [
                    ['production_code' => '268ET910', 'heat_number' => 'A226122611', 'crate_number' => ''],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 1);
        $this->assertDatabaseCount('packing_crate_assignments', 0);

        // Invalid Code+Heat rejected
        $this->actingAs($this->ppicFlangeSs)
            ->postJson(route('sand-casting.report.pengendalian-peti.save', $group), [
                'assignments' => [
                    ['production_code' => 'UNKNOWN-CODE', 'heat_number' => 'A226122611', 'crate_number' => '1'],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_05_stale_assignment_from_moved_plan_or_changed_code_is_isolated_and_not_auto_deleted(): void
    {
        $group1 = $this->createGroup('GROUP ASAL');
        $group2 = $this->createGroup('GROUP TUJUAN');

        $planMoved = $this->createPlan($group1, '268ET920');
        $planRenamed = $this->createPlan($group1, '268ET921');
        $this->createResultLine($planMoved, 'A226122620', 12);
        $this->createResultLine($planRenamed, 'A226122621', 14);

        $this->actingAs($this->ppicFlangeSs)
            ->postJson(route('sand-casting.report.pengendalian-peti.save', $group1), [
                'assignments' => [
                    ['production_code' => '268ET920', 'heat_number' => 'A226122620', 'crate_number' => '1'],
                    ['production_code' => '268ET921', 'heat_number' => 'A226122621', 'crate_number' => '2'],
                ],
            ])
            ->assertOk();

        // 1) Move planMoved to group2; 2) Rename production_code on planRenamed
        $planMoved->update(['plan_group_id' => $group2->id, 'title' => $group2->title]);
        $planRenamed->update(['code' => '268ET921-REV']);

        $report = $this->actingAs($this->ppicFlangeSs)
            ->getJson(route('sand-casting.report.pengendalian-peti.report', $group1))
            ->assertOk()
            ->json('data');

        // Stale assignments must NOT be used as active crates in report, and must NOT be auto-deleted
        $this->assertCount(0, $report['crate_groups']);
        $this->assertCount(2, $report['stale_assignments']);
        $this->assertDatabaseCount('packing_crate_assignments', 2);

        // Renamed plan row appears under Belum Masuk Peti (not silently mapped to crate 2)
        $this->assertCount(1, $report['unassigned_rows']);
        $this->assertSame('268ET921-REV', $report['unassigned_rows'][0]['production_code']);
    }

    public function test_06_rbac_auditor_can_view_only_and_unauthorized_cannot_mutate(): void
    {
        $group = $this->createGroup('E02 RBAC');
        $plan = $this->createPlan($group, '268ET930');
        $this->createResultLine($plan, 'A226122630', 10);

        // Auditor can view index, setup, report
        $this->actingAs($this->auditorUser)->getJson(route('sand-casting.report.pengendalian-peti.index'))->assertOk();
        $this->actingAs($this->auditorUser)->getJson(route('sand-casting.report.pengendalian-peti.setup', $group))->assertOk();
        $this->actingAs($this->auditorUser)->getJson(route('sand-casting.report.pengendalian-peti.report', $group))->assertOk();

        // Auditor & Sales cannot mutate
        foreach ([$this->auditorUser, $this->salesUser] as $user) {
            $this->actingAs($user)
                ->postJson(route('sand-casting.report.pengendalian-peti.save', $group), [
                    'assignments' => [
                        ['production_code' => '268ET930', 'heat_number' => 'A226122630', 'crate_number' => '1'],
                    ],
                ])
                ->assertForbidden();
        }
    }
}
