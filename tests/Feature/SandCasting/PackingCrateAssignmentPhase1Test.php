<?php

namespace Tests\Feature\SandCasting;

use App\Models\PackingCrateAssignment;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingResult;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PackingCrateAssignmentPhase1Test extends TestCase
{
    use RefreshDatabase;

    public function test_01_table_and_columns_exist_with_expected_schema(): void
    {
        $this->assertTrue(Schema::hasTable('packing_crate_assignments'));

        $expectedColumns = [
            'id',
            'plan_group_id',
            'production_plan_id',
            'casting_result_id',
            'production_code',
            'heat_number',
            'crate_number',
            'notes',
            'created_by',
            'updated_by',
            'created_at',
            'updated_at',
        ];

        foreach ($expectedColumns as $col) {
            $this->assertTrue(
                Schema::hasColumn('packing_crate_assignments', $col),
                "Column '{$col}' missing from packing_crate_assignments."
            );
        }
    }

    public function test_02_same_heat_number_with_different_production_codes_can_have_different_crates(): void
    {
        $user = User::factory()->create();
        $group = ProductionPlanGroup::create([
            'title' => 'E02 JANUARI',
            'plan_date' => '2026-01-10',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_STAINLESS',
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'active_group_key' => ProductionPlanGroup::computeActiveGroupKey('2026-01-10', 'E02 JANUARI', ProductionPlan::DOMAIN_SAND_CASTING, 'FLANGE_STAINLESS'),
            'created_by' => $user->id,
        ]);

        $plan1 = ProductionPlan::create([
            'code' => '268ET884',
            'title' => 'E02 JANUARI',
            'plan_group_id' => $group->id,
            'item_code' => 'ITM-1',
            'item_name' => 'SS304 2" JIS 10K',
            'po_number' => 'PO-1',
            'line_number' => 1,
            'qty_planned' => 20,
            'qty_remaining' => 20,
            'customer' => 'CUST',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
        ]);

        $plan2 = ProductionPlan::create([
            'code' => '268ET885',
            'title' => 'E02 JANUARI',
            'plan_group_id' => $group->id,
            'item_code' => 'ITM-2',
            'item_name' => 'SS304 8" JIS 10K',
            'po_number' => 'PO-2',
            'line_number' => 2,
            'qty_planned' => 10,
            'qty_remaining' => 10,
            'customer' => 'CUST',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
        ]);

        $result = SandCastingCastingResult::create([
            'heat_number' => 'A226122604',
            'cast_date' => '2026-12-26',
            'furnace' => '2',
            'shift' => '1',
            'operator_name' => 'Op',
            'recorded_by' => $user->id,
        ]);

        $a1 = PackingCrateAssignment::create([
            'plan_group_id' => $group->id,
            'production_plan_id' => $plan1->id,
            'casting_result_id' => $result->id,
            'production_code' => '268ET884',
            'heat_number' => 'A226122604',
            'crate_number' => '1',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $a2 = PackingCrateAssignment::create([
            'plan_group_id' => $group->id,
            'production_plan_id' => $plan2->id,
            'casting_result_id' => $result->id,
            'production_code' => '268ET885',
            'heat_number' => 'A226122604',
            'crate_number' => '2',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->assertSame('1', $a1->crate_number);
        $this->assertSame('2', $a2->crate_number);
        $this->assertSame($group->id, $a1->planGroup->id);
        $this->assertSame($plan1->id, $a1->productionPlan->id);
        $this->assertSame($result->id, $a1->castingResult->id);
        $this->assertSame($user->id, $a1->creator->id);
        $this->assertSame($user->id, $a1->updater->id);
    }

    public function test_03_duplicate_plan_group_code_and_heat_is_rejected_by_unique_constraint(): void
    {
        $user = User::factory()->create();
        $group = ProductionPlanGroup::create([
            'title' => 'E02 JANUARI',
            'plan_date' => '2026-01-10',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_STAINLESS',
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'active_group_key' => ProductionPlanGroup::computeActiveGroupKey('2026-01-10', 'E02 JANUARI', ProductionPlan::DOMAIN_SAND_CASTING, 'FLANGE_STAINLESS'),
            'created_by' => $user->id,
        ]);

        PackingCrateAssignment::create([
            'plan_group_id' => $group->id,
            'production_code' => '268ET884',
            'heat_number' => 'A226122604',
            'crate_number' => '1',
            'created_by' => $user->id,
        ]);

        $this->expectException(QueryException::class);

        PackingCrateAssignment::create([
            'plan_group_id' => $group->id,
            'production_code' => '268ET884',
            'heat_number' => 'A226122604',
            'crate_number' => '2',
            'created_by' => $user->id,
        ]);
    }

    public function test_04_stale_assignment_is_detected_when_plan_moved_to_another_group(): void
    {
        $user = User::factory()->create();
        $group1 = ProductionPlanGroup::create([
            'title' => 'GROUP 1',
            'plan_date' => '2026-01-10',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_BESI',
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'active_group_key' => ProductionPlanGroup::computeActiveGroupKey('2026-01-10', 'GROUP 1', ProductionPlan::DOMAIN_SAND_CASTING, 'FLANGE_BESI'),
            'created_by' => $user->id,
        ]);
        $group2 = ProductionPlanGroup::create([
            'title' => 'GROUP 2',
            'plan_date' => '2026-01-11',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_BESI',
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'active_group_key' => ProductionPlanGroup::computeActiveGroupKey('2026-01-11', 'GROUP 2', ProductionPlan::DOMAIN_SAND_CASTING, 'FLANGE_BESI'),
            'created_by' => $user->id,
        ]);

        $plan = ProductionPlan::create([
            'code' => '268ET999',
            'title' => 'GROUP 1',
            'plan_group_id' => $group1->id,
            'item_code' => 'ITM-999',
            'item_name' => 'Flange 4"',
            'po_number' => 'PO-999',
            'line_number' => 1,
            'qty_planned' => 10,
            'qty_remaining' => 10,
            'customer' => 'CUST',
            'product_scope' => 'FLANGE_BESI',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
        ]);

        $assignment = PackingCrateAssignment::create([
            'plan_group_id' => $group1->id,
            'production_plan_id' => $plan->id,
            'production_code' => '268ET999',
            'heat_number' => 'A226122604',
            'crate_number' => '3',
            'created_by' => $user->id,
        ]);

        $validKey = PackingCrateAssignment::makeCodeHeatKey('268ET999', 'A226122604');
        $this->assertFalse($assignment->load('productionPlan')->isStaleInPlanGroup([$validKey => true]));

        // Simulate moving ProductionPlan to group2
        $plan->update(['plan_group_id' => $group2->id, 'title' => 'GROUP 2']);
        $this->assertTrue($assignment->fresh('productionPlan')->isStaleInPlanGroup([$validKey => true]));
        $this->assertTrue($assignment->fresh('productionPlan')->isStaleInPlanGroup([]));
    }
}
