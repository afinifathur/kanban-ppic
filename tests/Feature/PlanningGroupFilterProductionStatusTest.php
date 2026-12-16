<?php

namespace Tests\Feature;

use App\Models\FittingItem;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxKitir;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\ProductionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanningGroupFilterProductionStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $permExec = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $permVis = Permission::firstOrCreate(['name' => 'access_production_visibility', 'guard_name' => 'web']);
        $rolePpic = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $this->user = User::factory()->create(['name' => 'PPIC Group Tester']);
        $this->user->assignRole($rolePpic);
        $this->user->givePermissionTo([$permExec, $permVis]);
    }

    public function test_lost_wax_planning_group_filter_options_filtering_search_pagination_and_clear(): void
    {
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-PG-001',
            'scheduled_date' => '2026-12-16',
            'status' => 'ISSUED',
            'created_by' => $this->user->id,
        ]);

        // Group A: 12 items so pagination (per_page=10) spans 2 pages
        for ($i = 1; $i <= 12; $i++) {
            $planA = ProductionPlan::create([
                'title' => 'BATCH DESEMBER CUST A',
                'po_number' => 'PO-A-'.$i,
                'code' => sprintf('LW-A-%02d', $i),
                'item_code' => 'ITM-A-'.$i,
                'item_name' => 'Nipple A '.$i,
                'aisi' => '304',
                'size' => '1"',
                'customer' => 'Customer A',
                'qty_planned' => 50,
                'qty_remaining' => 0,
                'line_number' => 1,
                'weight' => 1.0,
                'product_scope' => 'FITTING_STAINLESS',
            ]);

            LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $po->id,
                'production_plan_id' => $planA->id,
                'code' => $planA->code,
                'item_name' => $planA->item_name,
                'aisi' => '304',
                'size' => '1"',
                'qty_ordered' => 50,
                'qty_executed_good' => 40,
            ]);
        }

        // Group B: must NOT leak into Group A filter (even if code/item shares word)
        $planB = ProductionPlan::create([
            'title' => 'BATCH JANUARI CUST B',
            'po_number' => 'PO-B-1',
            'code' => 'LW-B-01',
            'item_code' => 'ITM-B-1',
            'item_name' => 'Nipple A Special',
            'aisi' => '304',
            'size' => '1"',
            'customer' => 'Customer B',
            'qty_planned' => 80,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $planB->id,
            'code' => $planB->code,
            'item_name' => $planB->item_name,
            'aisi' => '304',
            'size' => '1"',
            'qty_ordered' => 80,
            'qty_executed_good' => 70,
        ]);

        // 1. Filter options return planning groups from production_plans.title
        $optsResp = $this->actingAs($this->user)
            ->getJson(route('lost-wax.production-status.filter-options', [
                'type' => 'planning_groups',
                'filter' => 'active',
            ]));
        $optsResp->assertOk();
        $opts = $optsResp->json('options');
        $this->assertContains('BATCH DESEMBER CUST A', $opts);
        $this->assertContains('BATCH JANUARI CUST B', $opts);

        // 2. Selecting Group A shows only Group A, preserves across page 1 & 2, and combines with search
        $p1 = $this->actingAs($this->user)
            ->get(route('lost-wax.production-status', [
                'filter' => 'active',
                'planning_groups' => ['BATCH DESEMBER CUST A'],
                'per_page' => 10,
                'page' => 1,
            ]));
        $p1->assertOk();
        $p1->assertSee('LW-A-01');
        $p1->assertDontSee('LW-B-01');
        $p1->assertSee('planning_groups', false);

        $p2 = $this->actingAs($this->user)
            ->get(route('lost-wax.production-status', [
                'filter' => 'active',
                'planning_groups' => ['BATCH DESEMBER CUST A'],
                'per_page' => 10,
                'page' => 2,
            ]));
        $p2->assertOk();
        $p2->assertSee('LW-A-11');
        $p2->assertDontSee('LW-B-01');

        // Combined with search
        $combined = $this->actingAs($this->user)
            ->get(route('lost-wax.production-status', [
                'filter' => 'active',
                'planning_groups' => ['BATCH DESEMBER CUST A'],
                'search' => 'Nipple A',
            ]));
        $combined->assertOk();
        $combined->assertSee('LW-A-01');
        $combined->assertDontSee('LW-B-01');

        // 3. Clearing filter restores all data
        $cleared = $this->actingAs($this->user)
            ->get(route('lost-wax.production-status', ['filter' => 'active']));
        $cleared->assertOk();
        $cleared->assertSee('LW-A-01');
        $cleared->assertSee('LW-B-01');
    }

    public function test_fitting_planning_group_filter_options_filtering_search_pagination_and_clear(): void
    {
        $createFittingItemForPlan = function (ProductionPlan $plan, int $seq) {
            $res = LostWaxCastingResult::create([
                'heat_number' => 'H-PG-'.$seq,
                'cast_date' => '2026-12-16',
                'furnace' => '1',
                'shift' => '1',
                'operator_name' => 'Op PG',
                'total_trees' => 1,
                'total_pcs' => 30,
                'status' => 'COMPLETED',
                'recorded_by' => $this->user->id,
            ]);

            $kitir = LostWaxKitir::create([
                'lost_wax_casting_result_id' => $res->id,
                'traveler_number' => 'PFKTR-PG-'.$seq,
                'production_code' => $plan->code,
                'quantity_pcs' => 30,
                'tree_count' => 1,
                'issued_at' => Carbon::now(),
                'issued_by' => $this->user->id,
            ]);

            $transfer = FittingTransfer::create([
                'transfer_number' => 'PFTRF-PG-'.$seq,
                'transfer_date' => '2026-12-16',
                'transferred_by' => $this->user->id,
                'total_kitirs' => 1,
                'total_pcs' => 30,
                'total_weight_kg' => 13.5,
                'status' => FittingTransfer::STATUS_ACTIVE,
            ]);

            return FittingItem::create([
                'fitting_transfer_id' => $transfer->id,
                'lost_wax_kitir_id' => $kitir->id,
                'active_kitir_id' => $kitir->id,
                'lost_wax_casting_result_id' => $res->id,
                'production_plan_id' => $plan->id,
                'traveler_number' => $kitir->traveler_number,
                'heat_number' => $res->heat_number,
                'cast_date' => $res->cast_date,
                'production_code' => $plan->code,
                'item_code' => $plan->item_code,
                'item_name' => $plan->item_name,
                'customer' => $plan->customer,
                'line_number' => 1,
                'tree_count' => 1,
                'qty_transferred' => 30,
                'unit_weight_kg' => 0.45,
                'total_weight_kg' => 13.5,
                'is_multi_allocation' => false,
                'current_stage' => FittingItem::STAGE_NETTO_PF,
                'status' => FittingItem::STATUS_ACTIVE,
            ]);
        };

        // Group A: 2 items (with per_page=1 to test pagination)
        for ($i = 1; $i <= 2; $i++) {
            $planA = ProductionPlan::create([
                'title' => 'FITTING BATCH DESEMBER',
                'po_number' => 'PO-FA-'.$i,
                'code' => 'FIT-A-0'.$i,
                'item_code' => 'FITM-A-'.$i,
                'item_name' => 'Fitting Elbow A '.$i,
                'aisi' => '304',
                'size' => '1"',
                'customer' => 'Customer A',
                'qty_planned' => 50,
                'qty_remaining' => 0,
                'line_number' => 1,
                'weight' => 1.0,
                'product_scope' => 'FITTING_STAINLESS',
            ]);

            $createFittingItemForPlan($planA, $i);
        }

        // Group B: must NOT appear when Group A is filtered
        $planB = ProductionPlan::create([
            'title' => 'FITTING BATCH JANUARI',
            'po_number' => 'PO-FB-1',
            'code' => 'FIT-B-01',
            'item_code' => 'FITM-B-1',
            'item_name' => 'Fitting Elbow A Other',
            'aisi' => '304',
            'size' => '1"',
            'customer' => 'Customer B',
            'qty_planned' => 60,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $createFittingItemForPlan($planB, 99);

        // 1. Page 1 with Group A filter & per_page=1
        $p1 = $this->actingAs($this->user)
            ->get(route('fitting.production-status.index', [
                'tab' => 'active',
                'planning_groups' => ['FITTING BATCH DESEMBER'],
                'per_page' => 1,
                'page' => 1,
            ]));
        $p1->assertOk();
        $p1->assertSee('FITTING BATCH DESEMBER');
        $p1->assertSee('FITTING BATCH JANUARI'); // option in dropdown
        $p1->assertSee('FIT-A-01');
        $p1->assertDontSee('FIT-B-01');

        // 2. Page 2 preserves filter
        $p2 = $this->actingAs($this->user)
            ->get(route('fitting.production-status.index', [
                'tab' => 'active',
                'planning_groups' => ['FITTING BATCH DESEMBER'],
                'per_page' => 1,
                'page' => 2,
            ]));
        $p2->assertOk();
        $p2->assertSee('FIT-A-02');
        $p2->assertDontSee('FIT-B-01');

        // 3. Combined with search
        $combined = $this->actingAs($this->user)
            ->get(route('fitting.production-status.index', [
                'tab' => 'active',
                'planning_groups' => ['FITTING BATCH DESEMBER'],
                'search' => 'Fitting Elbow A',
            ]));
        $combined->assertOk();
        $combined->assertSee('FIT-A-01');
        $combined->assertDontSee('FIT-B-01');

        // 4. Clearing filter restores all data
        $cleared = $this->actingAs($this->user)
            ->get(route('fitting.production-status.index', ['tab' => 'active']));
        $cleared->assertOk();
        $cleared->assertSee('FIT-A-01');
        $cleared->assertSee('FIT-B-01');
    }
}
