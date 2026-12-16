<?php

namespace Tests\Feature;

use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Plan\PlanManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanManagementPhase2aNavigationTest extends TestCase
{
    use RefreshDatabase;

    private User $ppicFit;

    private User $ppicFlange;

    private PlanManagementService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlan = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $rolePpic = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $rolePpic->givePermissionTo($permPlan);

        $this->ppicFit = User::factory()->create([
            'name' => 'PPIC Fitting',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFit->assignRole($rolePpic);
        $this->ppicFit->givePermissionTo($permPlan);

        $this->ppicFlange = User::factory()->create([
            'name' => 'PPIC Flange',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlange->assignRole($rolePpic);
        $this->ppicFlange->givePermissionTo($permPlan);

        $this->service = app(PlanManagementService::class);
    }

    public function test_control_tower_uses_plan_group_id_and_cross_date_transferred_items_stay_together(): void
    {
        $gA = $this->service->createPlanWithItems([
            'date' => '2026-12-01',
            'title' => 'KELOMPOK DESEMBER A',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'NAV-A1',
            'item_code' => 'IT-A1',
            'item_name' => 'Item A1',
            'po_number' => 'PO-A1',
            'qty_planned' => 50,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $gBRes = $this->service->createPlanWithItems([
            'date' => '2026-12-10',
            'title' => 'KELOMPOK DESEMBER B',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'NAV-B1',
            'item_code' => 'IT-B1',
            'item_name' => 'Item B1',
            'po_number' => 'PO-B1',
            'qty_planned' => 30,
            'line_number' => 1,
        ]], $this->ppicFit);
        $gB = $gBRes['group'];
        $itemB1 = $gBRes['items'][0];

        // Transfer item from 2026-12-10 (Group B) into 2026-12-01 (Group A)
        $this->service->transferItems([$itemB1->id], $gA, $this->ppicFit, 'Gabung ke batch A');

        // 1. Control Tower links use plan_group_id
        $indexResp = $this->actingAs($this->ppicFit)->get(route('plan.index'));
        $indexResp->assertOk();
        $indexResp->assertSee('plan_group_id='.$gA->id, false);
        $indexResp->assertSee('KELOMPOK DESEMBER A');

        // 2. Detail page for Group A shows BOTH NAV-A1 (2026-12-01) and NAV-B1 (2026-12-10) together!
        $detailResp = $this->actingAs($this->ppicFit)
            ->get(route('plan.index', ['plan_group_id' => $gA->id]));
        $detailResp->assertOk();
        $detailResp->assertSee('KELOMPOK DESEMBER A');
        $detailResp->assertSee('NAV-A1');
        $detailResp->assertSee('NAV-B1');
        $detailResp->assertSee('name="plan_group_id" value="'.$gA->id.'"', false);

        // 3. Edit item redirects back to plan_group_id
        $updateResp = $this->actingAs($this->ppicFit)
            ->put(route('plan.update', $itemB1->id), [
                'line_number' => 1,
                'customer' => 'CUST A',
                'po_number' => 'PO-B1',
                'item_code' => 'IT-B1',
                'item_name' => 'Item B1 Updated',
                'qty_planned' => 35,
                'status' => 'planning',
                'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            ]);
        $updateResp->assertRedirect(route('plan.index', ['plan_group_id' => $gA->id]));

        // 4. Legacy URL fallback still works
        $legacyResp = $this->actingAs($this->ppicFit)->get(route('plan.index', [
            'date' => '2026-12-01',
            'title' => 'KELOMPOK DESEMBER A',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'product_scope' => 'FITTING_STAINLESS',
        ]));
        $legacyResp->assertOk();
        $legacyResp->assertSee('NAV-A1');
    }

    public function test_archived_group_cannot_be_opened_scope_enforced_rename_isolated_and_delete_guarded(): void
    {
        $g1Res = $this->service->createPlanWithItems([
            'date' => '2026-12-12',
            'title' => 'GRUP SATU',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'GR-01',
            'item_code' => 'IT-G1',
            'item_name' => 'Item G1',
            'po_number' => 'PO-G1',
            'qty_planned' => 20,
            'line_number' => 1,
        ]], $this->ppicFit);
        $g1 = $g1Res['group'];
        $item1 = $g1Res['items'][0];

        $g2 = $this->service->createPlanWithItems([
            'date' => '2026-12-12',
            'title' => 'GRUP DUA',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'GR-02',
            'item_code' => 'IT-G2',
            'item_name' => 'Item G2',
            'po_number' => 'PO-G2',
            'qty_planned' => 25,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        // Cross-scope access is 403
        $this->actingAs($this->ppicFlange)
            ->get(route('plan.index', ['plan_group_id' => $g1->id]))
            ->assertForbidden();

        // Rename via plan_group_id only touches GRUP SATU, not GRUP DUA on same date
        $this->actingAs($this->ppicFit)
            ->post(route('plan.updateTitle'), [
                'plan_group_id' => $g1->id,
                'title' => 'GRUP SATU BARU',
            ])
            ->assertRedirect();
        $this->assertSame('GRUP SATU BARU', $g1->fresh()->title);
        $this->assertSame('GRUP DUA', $g2->fresh()->title);

        // Delete guard blocks item with SPK
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-NAV-1',
            'scheduled_date' => '2026-12-16',
            'status' => 'ISSUED',
            'created_by' => $this->ppicFit->id,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $item1->id,
            'code' => $item1->code,
            'item_name' => $item1->item_name,
            'qty_ordered' => 10,
        ]);

        $this->actingAs($this->ppicFit)
            ->delete(route('plan.destroy', $item1->id))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('production_plans', ['id' => $item1->id]);

        // Archived empty group returns 404 on normal detail route
        $emptyGroup = $this->service->createPlanWithItems([
            'date' => '2026-12-13',
            'title' => 'GRUP ARSIP NAV',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'GR-03',
            'item_code' => 'IT-G3',
            'item_name' => 'Item G3',
            'po_number' => 'PO-G3',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFit);
        $this->service->deleteItem($emptyGroup['items'][0], $this->ppicFit, 'Kosongkan untuk arsip');
        $this->service->archiveGroup($emptyGroup['group'], $this->ppicFit, 'Arsipkan');

        $this->actingAs($this->ppicFit)
            ->get(route('plan.index', ['plan_group_id' => $emptyGroup['group']->id]))
            ->assertNotFound();
    }
}
