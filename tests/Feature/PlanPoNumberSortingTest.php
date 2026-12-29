<?php

namespace Tests\Feature;

use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanPoNumberSortingTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private ProductionPlanGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $role = Role::firstOrCreate(['name' => 'admin']);
        $role->givePermissionTo($perm);

        $this->adminUser = User::factory()->create(['email' => 'admin_plan_sort@peroniks.com']);
        $this->adminUser->assignRole($role);

        $date = Carbon::today()->toDateString();
        $this->group = ProductionPlanGroup::create([
            'title' => 'E01 PO SORT',
            'plan_date' => $date,
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_STAINLESS',
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'active_group_key' => ProductionPlanGroup::computeActiveGroupKey($date, 'E01 PO SORT', ProductionPlan::DOMAIN_SAND_CASTING, 'FLANGE_STAINLESS'),
            'created_by' => $this->adminUser->id,
        ]);
    }

    private function createPlan(string $code, string $poNumber, int $lineNumber, int $qtyPlanned): ProductionPlan
    {
        return ProductionPlan::create([
            'code' => $code,
            'title' => $this->group->title,
            'plan_group_id' => $this->group->id,
            'item_code' => "ITM-{$code}",
            'item_name' => "Flange {$code}",
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.0,
            'po_number' => $poNumber,
            'po_quantity' => $qtyPlanned,
            'qty_planned' => $qtyPlanned,
            'qty_remaining' => $qtyPlanned,
            'line_number' => $lineNumber,
            'customer' => 'E01',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
            'created_by' => $this->adminUser->id,
        ]);
    }

    public function test_01_po_number_sorting_asc_and_desc_with_natural_order_and_ui_display(): void
    {
        $this->createPlan('C-05', 'SE-2026-100', 1, 50);
        $this->createPlan('C-01', 'SE-2025-120', 2, 20);
        $this->createPlan('C-03', 'SE-2026-099', 1, 30);
        $this->createPlan('C-06', '-', 1, 10);
        $this->createPlan('C-02', 'SE-2026-028', 3, 40);
        $this->createPlan('C-04', 'SE-2026-126', 2, 60);

        // ASC: SE-2025-120 < SE-2026-028 < SE-2026-099 < SE-2026-100 < SE-2026-126 < '-'
        $ascResp = $this->actingAs($this->adminUser)
            ->get(route('plan.index', [
                'plan_group_id' => $this->group->id,
                'sort' => 'po_number',
                'direction' => 'asc',
            ]))
            ->assertOk()
            ->assertSee('P.O Number')
            ->assertSee('E01')
            ->assertSee('sort=po_number', false)
            ->assertSee('plan_group_id=' . $this->group->id, false)
            ->assertDontSee('sort=customer', false);

        $ascCodes = $ascResp->viewData('plans')->pluck('code')->all();
        $this->assertSame(['C-01', 'C-02', 'C-03', 'C-05', 'C-04', 'C-06'], $ascCodes);

        // DESC: SE-2026-126 > SE-2026-100 > SE-2026-099 > SE-2026-028 > SE-2025-120, '-' at bottom
        $descResp = $this->actingAs($this->adminUser)
            ->get(route('plan.index', [
                'plan_group_id' => $this->group->id,
                'sort' => 'po_number',
                'direction' => 'desc',
            ]))
            ->assertOk();

        $descCodes = $descResp->viewData('plans')->pluck('code')->all();
        $this->assertSame(['C-04', 'C-05', 'C-03', 'C-02', 'C-01', 'C-06'], $descCodes);
    }

    public function test_02_other_sort_columns_work_and_disallowed_sort_keys_are_safely_ignored(): void
    {
        $this->createPlan('C-B', 'SE-2026-020', 2, 100);
        $this->createPlan('C-A', 'SE-2026-010', 1, 50);

        // Other allowed sort columns work
        $codeDesc = $this->actingAs($this->adminUser)
            ->get(route('plan.index', [
                'plan_group_id' => $this->group->id,
                'sort' => 'code',
                'direction' => 'desc',
            ]))
            ->assertOk();
        $this->assertSame(['C-B', 'C-A'], $codeDesc->viewData('plans')->pluck('code')->all());

        $qtyAsc = $this->actingAs($this->adminUser)
            ->get(route('plan.index', [
                'plan_group_id' => $this->group->id,
                'sort' => 'qty_planned',
                'direction' => 'asc',
            ]))
            ->assertOk();
        $this->assertSame(['C-A', 'C-B'], $qtyAsc->viewData('plans')->pluck('code')->all());

        // Disallowed sort keys (customer / arbitrary) are ignored safely, keeping default line_number asc, id asc
        foreach (['customer', 'invalid_column', 'password'] as $badSort) {
            $resp = $this->actingAs($this->adminUser)
                ->get(route('plan.index', [
                    'plan_group_id' => $this->group->id,
                    'sort' => $badSort,
                    'direction' => 'desc',
                ]))
                ->assertOk();
            $this->assertNull($resp->viewData('sort'));
            $this->assertSame(['C-A', 'C-B'], $resp->viewData('plans')->pluck('code')->all());
        }
    }
}
