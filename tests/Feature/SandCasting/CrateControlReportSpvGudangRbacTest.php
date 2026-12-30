<?php

namespace Tests\Feature\SandCasting;

use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\User;
use App\Services\SandCasting\CrateControlReportService;
use Carbon\Carbon;
use Database\Seeders\SpvGudangJadiCrateControlVisibilitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrateControlReportSpvGudangRbacTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $ppicUser;

    private User $auditorUser;

    private User $spvGdFl;

    private User $spvNettoFl;

    private User $spvQcFl;

    private CrateControlReportService $crateService;

    private static int $seq = 9800;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $permProdVis = Permission::firstOrCreate(['name' => 'access_production_visibility', 'guard_name' => 'web']);
        $permAuditor = Permission::firstOrCreate(['name' => 'access_auditor_visibility', 'guard_name' => 'web']);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->givePermissionTo([$permPlanning, $permExecution, $permProdVis, $permAuditor]);
        Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web'])->givePermissionTo([$permPlanning, $permExecution, $permProdVis]);
        Role::firstOrCreate(['name' => 'auditor', 'guard_name' => 'web'])->givePermissionTo([$permAuditor]);
        Role::firstOrCreate(['name' => 'spv', 'guard_name' => 'web'])->givePermissionTo([$permExecution]);
        Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web'])->givePermissionTo([$permProdVis]);
        Role::firstOrCreate(['name' => 'admin_qc_fitting', 'guard_name' => 'web'])->givePermissionTo([$permExecution]);

        $this->adminUser = User::factory()->create(['email' => 'admin_rbac_cc@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->ppicUser = User::factory()->create([
            'email' => 'ppic_rbac_cc@peroniks.com',
            'product_scope' => 'FLANGE_BESI',
        ]);
        $this->ppicUser->assignRole('ppic');

        $this->auditorUser = User::factory()->create(['email' => 'auditor_rbac_cc@peroniks.com']);
        $this->auditorUser->assignRole('auditor');

        $this->spvGdFl = User::factory()->create([
            'email' => 'spvgdfl@peroniks.com',
            'assigned_stage' => 'gudang_jadi',
            'product_scope' => 'FLANGE_BESI',
        ]);
        $this->spvGdFl->assignRole('spv');

        $this->spvNettoFl = User::factory()->create([
            'email' => 'spvnettofl@peroniks.com',
            'assigned_stage' => 'netto',
            'product_scope' => 'FLANGE_BESI',
        ]);
        $this->spvNettoFl->assignRole('spv');

        $this->spvQcFl = User::factory()->create([
            'email' => 'spvqcfl@peroniks.com',
            'assigned_stage' => 'qc',
            'product_scope' => 'FLANGE_BESI',
        ]);
        $this->spvQcFl->assignRole('spv');

        $this->seed(SpvGudangJadiCrateControlVisibilitySeeder::class);

        $this->crateService = app(CrateControlReportService::class);
    }

    private function createGroup(string $title, string $scope = 'FLANGE_BESI'): ProductionPlanGroup
    {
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

    private function createPlanWithResult(ProductionPlanGroup $group, string $code, string $heatNumber): ProductionPlan
    {
        $n = self::$seq++;
        $date = Carbon::today()->toDateString();

        $plan = ProductionPlan::create([
            'code' => $code,
            'title' => $group->title,
            'plan_group_id' => $group->id,
            'item_code' => "ITM-RBAC-{$n}",
            'item_name' => 'CI Flange 4"',
            'aisi' => 'FC20',
            'size' => '4"',
            'weight' => 2.5,
            'po_number' => "PO-RBAC-{$n}",
            'po_quantity' => 20,
            'qty_planned' => 20,
            'qty_remaining' => 20,
            'line_number' => 1,
            'customer' => 'PT Gudang Jadi',
            'product_scope' => $group->product_scope,
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
        ]);

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "SC-ORD-RBAC-{$n}",
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $orderLine = $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => 10,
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
                'furnace' => '1',
                'shift' => '1',
                'operator_name' => 'Op',
                'recorded_by' => $this->adminUser->id,
            ]
        );

        $result->lines()->create([
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => "KTR-RBAC-{$n}",
            'qty_good' => 10,
            'qty_reject' => 0,
            'unit_weight_kg' => 2.5,
            'total_weight_kg' => 25,
            'current_stage' => 'netto',
        ]);

        return $plan;
    }

    public function test_01_spvgdfl_can_open_index_sees_sidebar_menu_and_cannot_see_setup_button(): void
    {
        $besiGroup = $this->createGroup('BESI DESEMBER', 'FLANGE_BESI');
        $ssGroup = $this->createGroup('SS DESEMBER', 'FLANGE_STAINLESS');

        $this->createPlanWithResult($besiGroup, '268B001', 'B101122601');
        $this->createPlanWithResult($ssGroup, '268S001', 'A101122601');

        $response = $this->actingAs($this->spvGdFl)
            ->get(route('sand-casting.report.pengendalian-peti.index'));

        $response->assertOk()
            ->assertSee(route('sand-casting.report.pengendalian-peti.index'))
            ->assertSee('Kanban Floor')
            ->assertSee('Scanner')
            ->assertSee('Pengendalian Peti')
            ->assertDontSee('Sand Casting Dashboard')
            ->assertDontSee('Laporan Accounting')
            ->assertSee('BESI DESEMBER')
            ->assertSee('Lihat Laporan')
            ->assertDontSee('Pengaturan Peti');
    }

    public function test_02_spvgdfl_can_open_report_and_exports_within_scope_only(): void
    {
        $besiGroup = $this->createGroup('BESI JANUARI', 'FLANGE_BESI');
        $ssGroup = $this->createGroup('SS JANUARI', 'FLANGE_STAINLESS');

        $this->createPlanWithResult($besiGroup, '268B002', 'B101122602');
        $this->createPlanWithResult($ssGroup, '268S002', 'A101122602');

        $this->actingAs($this->spvGdFl)
            ->get(route('sand-casting.report.pengendalian-peti.report', $besiGroup))
            ->assertOk()
            ->assertSee('268B002')
            ->assertDontSee('Pengaturan Peti');

        $this->actingAs($this->spvGdFl)
            ->get(route('sand-casting.report.pengendalian-peti.export.pdf', $besiGroup))
            ->assertOk();

        $this->actingAs($this->spvGdFl)
            ->get(route('sand-casting.report.pengendalian-peti.export.excel', $besiGroup))
            ->assertOk();
    }

    public function test_03_spvgdfl_cannot_mutate_and_save_setup_returns_403(): void
    {
        $besiGroup = $this->createGroup('BESI MUTATE TEST', 'FLANGE_BESI');
        $this->createPlanWithResult($besiGroup, '268B003', 'B101122603');

        $this->assertFalse($this->crateService->canMutate($this->spvGdFl));

        $this->actingAs($this->spvGdFl)
            ->get(route('sand-casting.report.pengendalian-peti.setup', $besiGroup))
            ->assertOk()
            ->assertDontSee('Simpan Pengaturan Peti');

        $this->actingAs($this->spvGdFl)
            ->post(route('sand-casting.report.pengendalian-peti.save', $besiGroup), [
                'assignments' => [
                    [
                        'production_code' => '268B003',
                        'heat_number' => 'B101122603',
                        'crate_number' => 'PETI-01',
                    ],
                ],
            ])
            ->assertForbidden();
    }

    public function test_04_view_only_permission_alone_grants_view_without_mutation(): void
    {
        $besiGroup = $this->createGroup('BESI VIEW ONLY', 'FLANGE_BESI');
        $this->createPlanWithResult($besiGroup, '268B004', 'B101122604');

        $viewOnlyUser = User::factory()->create([
            'email' => 'viewonly_cc@peroniks.com',
            'product_scope' => 'FLANGE_BESI',
        ]);
        $viewOnlyUser->givePermissionTo('access_crate_control_report_view');

        $this->assertFalse($this->crateService->canMutate($viewOnlyUser));

        $this->actingAs($viewOnlyUser)
            ->get(route('sand-casting.report.pengendalian-peti.index'))
            ->assertOk()
            ->assertSee('BESI VIEW ONLY')
            ->assertDontSee('Pengaturan Peti');

        $this->actingAs($viewOnlyUser)
            ->post(route('sand-casting.report.pengendalian-peti.save', $besiGroup), [
                'assignments' => [
                    [
                        'production_code' => '268B004',
                        'heat_number' => 'B101122604',
                        'crate_number' => 'PETI-01',
                    ],
                ],
            ])
            ->assertForbidden();
    }

    public function test_05_other_sand_casting_spvs_do_not_receive_new_permission_and_keep_existing_behavior(): void
    {
        $spvRole = Role::findByName('spv', 'web');

        $this->assertFalse($spvRole->hasPermissionTo('access_crate_control_report_view'));
        $this->assertTrue($this->spvGdFl->hasDirectPermission('access_crate_control_report_view'));
        $this->assertFalse($this->spvNettoFl->hasPermissionTo('access_crate_control_report_view'));
        $this->assertFalse($this->spvQcFl->hasPermissionTo('access_crate_control_report_view'));

        $this->assertTrue($this->crateService->canMutate($this->spvNettoFl));
        $this->assertTrue($this->crateService->canMutate($this->spvQcFl));

        $otherGdSpv = User::factory()->create([
            'email' => 'spvgdss@peroniks.com',
            'assigned_stage' => 'gudang_jadi',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $otherGdSpv->assignRole('spv');
        $this->assertTrue($this->crateService->canMutate($otherGdSpv));

        $this->actingAs($this->spvNettoFl)
            ->get(route('sand-casting.kanban.show', 'netto'))
            ->assertOk()
            ->assertDontSee(route('sand-casting.report.pengendalian-peti.index'));
    }

    public function test_06_seeder_is_idempotent(): void
    {
        $this->seed(SpvGudangJadiCrateControlVisibilitySeeder::class);
        $this->seed(SpvGudangJadiCrateControlVisibilitySeeder::class);

        $this->assertSame(
            1,
            Permission::where('name', 'access_crate_control_report_view')->where('guard_name', 'web')->count()
        );
        $this->assertTrue($this->spvGdFl->fresh()->hasDirectPermission('access_crate_control_report_view'));
    }

    public function test_07_existing_roles_rbac_remain_unchanged(): void
    {
        $this->assertTrue($this->crateService->canMutate($this->adminUser));
        $this->assertTrue($this->crateService->canMutate($this->ppicUser));
        $this->assertFalse($this->crateService->canMutate($this->auditorUser));

        $salesUser = User::factory()->create(['email' => 'sales_rbac_cc@peroniks.com']);
        $salesUser->assignRole('sales');
        $this->assertFalse($this->crateService->canMutate($salesUser));

        $qcFittingUser = User::factory()->create(['email' => 'qcfitting_rbac_cc@peroniks.com']);
        $qcFittingUser->assignRole('admin_qc_fitting');
        $this->assertFalse($this->crateService->canMutate($qcFittingUser));
    }
}
