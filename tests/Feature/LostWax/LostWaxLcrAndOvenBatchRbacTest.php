<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxOvenBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxLcrAndOvenBatchRbacTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $ppicUser;

    private User $spvUser;

    private User $qcUser;

    private User $qcFittingUser;

    private User $salesUser;

    private User $auditorUser;

    private LostWaxLayerControlReport $report;

    private LostWaxOvenBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution']);
        $accessProdVis = Permission::firstOrCreate(['name' => 'access_production_visibility']);
        $accessAuditorVis = Permission::firstOrCreate(['name' => 'access_auditor_visibility']);

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->syncPermissions([$accessPlanning, $accessExecution]);

        $ppicRole = Role::firstOrCreate(['name' => 'ppic']);
        $ppicRole->syncPermissions([$accessPlanning, $accessExecution]);

        $spvRole = Role::firstOrCreate(['name' => 'spv']);
        $spvRole->syncPermissions([$accessExecution]);

        $qcRole = Role::firstOrCreate(['name' => 'qc']);
        $qcRole->syncPermissions([$accessExecution]);

        $qcFittingRole = Role::firstOrCreate(['name' => 'admin_qc_fitting']);
        $qcFittingRole->syncPermissions([$accessPlanning, $accessExecution]);

        $salesRole = Role::firstOrCreate(['name' => 'sales']);
        $salesRole->syncPermissions([$accessProdVis]);

        $auditorRole = Role::firstOrCreate(['name' => 'auditor']);
        $auditorRole->syncPermissions([$accessAuditorVis]);

        $this->adminUser = User::factory()->create(['email' => 'admin@test.local']);
        $this->adminUser->assignRole($adminRole);

        $this->ppicUser = User::factory()->create(['email' => 'ppic@test.local']);
        $this->ppicUser->assignRole($ppicRole);

        $this->spvUser = User::factory()->create(['email' => 'spv@test.local']);
        $this->spvUser->assignRole($spvRole);

        $this->qcUser = User::factory()->create(['email' => 'qc@test.local']);
        $this->qcUser->assignRole($qcRole);

        $this->qcFittingUser = User::factory()->create(['email' => 'qcfitting@test.local']);
        $this->qcFittingUser->assignRole($qcFittingRole);

        $this->salesUser = User::factory()->create(['email' => 'sales@test.local']);
        $this->salesUser->assignRole($salesRole);

        $this->auditorUser = User::factory()->create(['email' => 'auditor@test.local']);
        $this->auditorUser->assignRole($auditorRole);

        $rack = LostWaxCoatingRack::create([
            'rack_number' => 1,
            'label' => 'RAK-01',
            'status' => 'active',
        ]);

        $this->report = LostWaxLayerControlReport::create([
            'report_number' => 'LCR-RBAC-0001',
            'rack_id' => $rack->id,
            'rack_label_snapshot' => 'RAK-01',
            'entry_date' => now()->toDateString(),
            'status' => LostWaxLayerControlReport::STATUS_CONFIRMED,
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 10,
            'created_by' => $this->adminUser->id,
            'confirmed_by' => $this->adminUser->id,
            'confirmed_at' => now(),
        ]);

        $this->batch = LostWaxOvenBatch::create([
            'batch_number' => 'RFO-RBAC-0001',
            'status' => LostWaxOvenBatch::STATUS_CONFIRMED,
            'total_tanjek' => 1,
            'total_pcs' => 10,
            'created_by' => $this->adminUser->id,
            'confirmed_by' => $this->adminUser->id,
            'confirmed_by_name_snapshot' => $this->adminUser->name,
            'confirmed_at' => now(),
        ]);
    }

    public function test_navigation_visibility_for_admin_ppic_and_other_roles(): void
    {
        $lcrUrl = route('lost-wax.layer-control-reports.index');
        $ovenBatchUrl = route('lost-wax.oven-batches.index');

        // Admin sees both menus
        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.production-status'))
            ->assertOk()
            ->assertSee($lcrUrl, false)
            ->assertSee('Layer Control Report')
            ->assertSee($ovenBatchUrl, false)
            ->assertSee('Daftar Produk Siap Oven');

        // PPIC does not see either menu
        $this->actingAs($this->ppicUser)
            ->get(route('lost-wax.production-status'))
            ->assertOk()
            ->assertDontSee($lcrUrl, false)
            ->assertDontSee($ovenBatchUrl, false);

        // Other roles do not see either menu
        foreach ([$this->spvUser, $this->qcUser, $this->qcFittingUser, $this->salesUser, $this->auditorUser] as $user) {
            $this->actingAs($user)
                ->get(route('lost-wax.production-status'))
                ->assertOk()
                ->assertDontSee($lcrUrl, false)
                ->assertDontSee($ovenBatchUrl, false);
        }
    }

    public function test_admin_can_access_lcr_and_oven_batch_routes(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.layer-control-reports.index'))
            ->assertOk();

        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.layer-control-reports.show', $this->report))
            ->assertOk();

        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.layer-control-reports.print', $this->report))
            ->assertOk();

        $this->assertNotEquals(
            403,
            $this->actingAs($this->adminUser)
                ->post(route('lost-wax.layer-control-reports.preview'), [])
                ->getStatusCode()
        );

        $this->assertNotEquals(
            403,
            $this->actingAs($this->adminUser)
                ->post(route('lost-wax.layer-control-reports.confirm'), [])
                ->getStatusCode()
        );

        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.oven-batches.index'))
            ->assertOk();

        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.oven-batches.show', $this->batch))
            ->assertOk();

        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.oven-batches.print', $this->batch))
            ->assertOk();

        $this->assertNotEquals(
            403,
            $this->actingAs($this->adminUser)
                ->post(route('lost-wax.oven-batches.preview'), [])
                ->getStatusCode()
        );

        $this->assertNotEquals(
            403,
            $this->actingAs($this->adminUser)
                ->post(route('lost-wax.oven-batches.confirm'), [])
                ->getStatusCode()
        );
    }

    public function test_ppic_and_other_non_admin_roles_receive_403_on_all_lcr_and_oven_batch_routes(): void
    {
        $nonAdminUsers = [
            'ppic' => $this->ppicUser,
            'spv' => $this->spvUser,
            'qc' => $this->qcUser,
            'admin_qc_fitting' => $this->qcFittingUser,
            'sales' => $this->salesUser,
            'auditor' => $this->auditorUser,
        ];

        foreach ($nonAdminUsers as $roleName => $user) {
            $this->actingAs($user)
                ->get(route('lost-wax.layer-control-reports.index'))
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('lost-wax.layer-control-reports.preview'), [])
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('lost-wax.layer-control-reports.confirm'), [])
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('lost-wax.layer-control-reports.show', $this->report))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('lost-wax.layer-control-reports.print', $this->report))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('lost-wax.oven-batches.index'))
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('lost-wax.oven-batches.preview'), [])
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('lost-wax.oven-batches.confirm'), [])
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('lost-wax.oven-batches.show', $this->batch))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('lost-wax.oven-batches.print', $this->batch))
                ->assertForbidden();
        }
    }

    public function test_ppic_retains_access_to_other_lost_wax_pages(): void
    {
        $this->actingAs($this->ppicUser)
            ->get(route('lost-wax.rack-monitor.index'))
            ->assertOk();

        $this->actingAs($this->ppicUser)
            ->get(route('lost-wax.production-status'))
            ->assertOk();
    }
}
