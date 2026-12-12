<?php

namespace Tests\Feature\SandCasting;

use App\Models\ProductionPlan;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use App\Services\SandCasting\SandCastingProductionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductionStatusPhase2UiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'ppic']);
        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $role->givePermissionTo($perm);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function seedSandCastingPlans(int $activeCount = 55, int $completedCount = 3): void
    {
        $order = SandCastingCastingOrder::create([
            'casting_order_number' => 'PCOR-P2-001',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);

        $cr = SandCastingCastingResult::create([
            'heat_number' => 'SC-H-P2-01',
            'cast_date' => '2026-12-08',
            'recorded_by' => $this->admin->id,
        ]);

        for ($i = 1; $i <= $activeCount; $i++) {
            $code = sprintf('SC-ACT-%03d', $i);
            $scope = ($i % 2 === 0) ? 'FLANGE_BESI' : 'FITTING_STAINLESS';
            $plan = ProductionPlan::create([
                'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
                'title' => ($i % 2 === 0) ? 'GROUP EVEN' : 'GROUP ODD',
                'po_number' => sprintf('PO-SC-%03d', $i),
                'code' => $code,
                'item_code' => 'ITEM-' . $code,
                'item_name' => 'SC Active Item ' . $i,
                'customer' => ($i % 2 === 0) ? 'CUST-EVEN' : 'CUST-ODD',
                'po_quantity' => 20,
                'qty_planned' => 20,
                'qty_remaining' => 20,
                'line_number' => $i,
                'weight' => 1.5,
                'product_scope' => $scope,
            ]);

            $orderLine = $order->lines()->create([
                'production_plan_id' => $plan->id,
                'qty_ordered' => 20,
                'code' => $code,
                'item_name' => 'SC Active Item ' . $i,
                'customer' => ($i % 2 === 0) ? 'CUST-EVEN' : 'CUST-ODD',
                'size' => '2"',
                'aisi' => 'FC250',
                'unit_weight_kg' => 1.5,
                'total_weight_kg' => 30.0,
                'status' => 'issued',
            ]);

            $line = SandCastingCastingResultLine::create([
                'sand_casting_casting_result_id' => $cr->id,
                'sand_casting_casting_order_line_id' => $orderLine->id,
                'production_plan_id' => $plan->id,
                'traveler_number' => 'KTR-ACT-' . $i,
                'qty_good' => 15,
                'qty_reject' => 2,
                'current_stage' => 'netto',
            ]);

            SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $line->id,
                'checkpoint_code' => 'NETTO_CUT',
                'stage' => 'netto',
                'input_qty' => 15,
                'good_qty' => 14,
                'defect_qty' => 1,
                'operator_id' => $this->admin->id,
                'executed_at' => now(),
            ]);
        }

        for ($j = 1; $j <= $completedCount; $j++) {
            $seq = $activeCount + $j;
            $code = sprintf('SC-COMP-%03d', $j);
            $plan = ProductionPlan::create([
                'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
                'title' => 'GROUP COMP',
                'po_number' => sprintf('PO-COMP-%03d', $j),
                'code' => $code,
                'item_code' => 'ITEM-' . $code,
                'item_name' => 'SC Completed Item ' . $j,
                'customer' => 'CUST-COMP',
                'po_quantity' => 10,
                'qty_planned' => 10,
                'qty_remaining' => 0,
                'line_number' => $seq,
                'weight' => 1.0,
                'product_scope' => 'FLANGE_BESI',
            ]);

            $orderLine = $order->lines()->create([
                'production_plan_id' => $plan->id,
                'qty_ordered' => 10,
                'code' => $code,
                'item_name' => 'SC Completed Item ' . $j,
                'customer' => 'CUST-COMP',
                'size' => '2"',
                'aisi' => 'FC250',
                'unit_weight_kg' => 1.0,
                'total_weight_kg' => 10.0,
                'status' => 'issued',
            ]);

            $line = SandCastingCastingResultLine::create([
                'sand_casting_casting_result_id' => $cr->id,
                'sand_casting_casting_order_line_id' => $orderLine->id,
                'production_plan_id' => $plan->id,
                'traveler_number' => 'KTR-COMP-' . $j,
                'qty_good' => 10,
                'qty_reject' => 0,
                'current_stage' => 'completed',
            ]);

            SandCastingStageExecution::create([
                'sand_casting_casting_result_line_id' => $line->id,
                'checkpoint_code' => 'GUDANG_RECEIVE',
                'stage' => 'gudang_jadi',
                'input_qty' => 10,
                'good_qty' => 10,
                'defect_qty' => 0,
                'operator_id' => $this->admin->id,
                'executed_at' => now(),
            ]);
        }
    }

    public function test_single_table_pagination_default_50_per_page_and_summary_counts(): void
    {
        $this->seedSandCastingPlans(55, 3);

        $response = $this->actingAs($this->admin)
            ->get(route('sand-casting.production-status.index'));

        $response->assertOk()
            ->assertViewHas('activeCount', 55)
            ->assertViewHas('completedCount', 3)
            ->assertViewHas('totalCount', 58)
            ->assertViewHas('perPage', 50);

        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'id="scProdStatusTable"'));
        $this->assertStringNotContainsString('class="production-status-print"', $html);

        $rows = $response->viewData('rows');
        $this->assertCount(50, $rows);
        $this->assertSame(1, substr_count($html, '>SC-ACT-001</a>'));
        $response->assertDontSee('SC-ACT-055');

        // Page 2 with per_page=25 and filter preserved
        $page2 = $this->actingAs($this->admin)
            ->get(route('sand-casting.production-status.index', [
                'filter' => 'active',
                'per_page' => 25,
                'page' => 2,
            ]));
        $page2->assertOk()
            ->assertViewHas('perPage', 25)
            ->assertViewHas('activeCount', 55);
        $this->assertCount(25, $page2->viewData('rows'));
        $page2->assertSee('SC-ACT-026');

        // per_page cap at 100
        $capped = $this->actingAs($this->admin)
            ->get(route('sand-casting.production-status.index', ['filter' => 'all', 'per_page' => 500]));
        $capped->assertOk()->assertViewHas('perPage', 100);
        $this->assertCount(58, $capped->viewData('rows'));
    }

    public function test_print_all_renders_all_filtered_rows_and_preserves_filters(): void
    {
        $this->seedSandCastingPlans(55, 3);

        $response = $this->actingAs($this->admin)
            ->get(route('sand-casting.production-status.index', [
                'filter' => 'active',
                'customers' => ['CUST-EVEN'],
                'planning_groups' => ['GROUP EVEN'],
                'print_all' => 1,
            ]));

        $response->assertOk()
            ->assertViewHas('printAll', true)
            ->assertViewHas('activeCount', 27)
            ->assertViewHas('completedCount', 0)
            ->assertViewHas('totalCount', 27)
            ->assertSee('Mode Print Semua Aktif')
            ->assertSee('SC-ACT-002')
            ->assertSee('SC-ACT-054')
            ->assertDontSee('SC-ACT-001');

        $this->assertCount(27, $response->viewData('rows'));
    }

    public function test_dynamic_filter_options_endpoint_validation_search_and_rbac(): void
    {
        $this->seedSandCastingPlans(6, 2);

        $this->actingAs($this->admin)
            ->getJson(route('sand-casting.production-status.filter-options', ['type' => 'invalid']))
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->getJson(route('sand-casting.production-status.filter-options', [
                'type' => 'codes',
                'term' => '003',
                'filter' => 'active',
            ]))
            ->assertOk()
            ->assertJsonPath('options', ['SC-ACT-003']);

        $ppicUser = User::factory()->create(['product_scope' => 'FITTING_STAINLESS']);
        $ppicUser->assignRole('ppic');

        $this->actingAs($ppicUser)
            ->getJson(route('sand-casting.production-status.filter-options', [
                'type' => 'customers',
                'filter' => 'active',
            ]))
            ->assertOk()
            ->assertJsonPath('options', ['CUST-ODD']);

        $this->actingAs($ppicUser)
            ->getJson(route('sand-casting.production-status.filter-options', [
                'type' => 'planning_groups',
                'filter' => 'active',
            ]))
            ->assertOk()
            ->assertJsonPath('options', ['GROUP ODD']);
    }

    public function test_phase_2_index_data_maintains_strict_parity_with_phase_1(): void
    {
        $this->seedSandCastingPlans(12, 3);
        $svc = app(SandCastingProductionStatusService::class);

        $directAll = $svc->getAggregatedRows(['status' => 'all'], $this->admin);
        $pageDataAll = $svc->getIndexPageData(['status' => 'all'], $this->admin, true, 0);

        $this->assertSame($directAll, $pageDataAll['rows']);
        $this->assertSame(12, $pageDataAll['summary']['active_count']);
        $this->assertSame(3, $pageDataAll['summary']['completed_count']);
        $this->assertSame(15, $pageDataAll['summary']['total_count']);
    }
}
