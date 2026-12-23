<?php

namespace Tests\Feature;

use App\Models\FittingItem;
use App\Models\FittingTransfer;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingOrderLine;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\User;
use App\Services\Fitting\FittingProductionStatusService;
use App\Services\Fitting\FittingStageAuthorizationService;
use App\Services\LostWax\ProductionStatusQueryService;
use App\Services\Plan\PlanManagementService;
use App\Services\SandCasting\SandCastingProductionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShipmentPlanTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $ppicFitting;

    private User $ppicSandCasting;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permVis = Permission::firstOrCreate(['name' => 'access_production_visibility', 'guard_name' => 'web']);
        foreach (FittingStageAuthorizationService::ALL_PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $roleAdmin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $roleAdmin->syncPermissions(array_merge([$permPlanning, $permVis], FittingStageAuthorizationService::ALL_PERMISSIONS));

        $rolePpic = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $rolePpic->syncPermissions([$permPlanning, $permVis]);

        $rolePpicFitting = Role::firstOrCreate(['name' => FittingStageAuthorizationService::ROLE_ADMIN_PPIC_FITTING, 'guard_name' => 'web']);
        $rolePpicFitting->syncPermissions(array_merge([$permPlanning, $permVis], FittingStageAuthorizationService::ADMIN_PPIC_FITTING_PERMISSIONS));

        $this->adminUser = User::factory()->create(['email' => 'admin_spt@peroniks.com']);
        $this->adminUser->assignRole($roleAdmin);

        $this->ppicFitting = User::factory()->create([
            'email' => FittingStageAuthorizationService::EMAIL_ADMIN_PPIC_PF,
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFitting->assignRole($rolePpic);
        $this->ppicFitting->assignRole($rolePpicFitting);

        $this->ppicSandCasting = User::factory()->create([
            'email' => 'ppic_sc_spt@peroniks.com',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicSandCasting->assignRole($rolePpic);
    }

    public function test_lost_wax_shows_plans_without_print_order_as_ctk_excludes_legacy_and_handles_null_source_id(): void
    {
        $planNoPo = ProductionPlan::create([
            'code' => 'LW-NOPO-001',
            'title' => 'GROUP LW A',
            'item_code' => 'IC-LW-1',
            'item_name' => 'ELBOW 90 LW NO PO',
            'qty_planned' => 120,
            'qty_remaining' => 120,
            'po_number' => 'PO-LW-1',
            'po_quantity' => 120,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'planning',
        ]);

        $planWithPo = ProductionPlan::create([
            'code' => 'LW-WITHPO-001',
            'title' => 'GROUP LW A',
            'item_code' => 'IC-LW-2',
            'item_name' => 'TEE LW WITH PO',
            'qty_planned' => 80,
            'qty_remaining' => 0,
            'po_number' => 'PO-LW-2',
            'po_quantity' => 80,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'active',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-20261223-0001',
            'scheduled_date' => '2026-12-23',
            'created_by' => $this->adminUser->id,
            'status' => 'IN_PROGRESS',
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $planWithPo->id,
            'code' => $planWithPo->code,
            'item_name' => $planWithPo->item_name,
            'qty_ordered' => 80,
            'qty_executed_good' => 50,
            'qty_executed_defect' => 2,
        ]);

        // LEGACY_STOCK without Print Order must NOT appear in Lost Wax
        ProductionPlan::create([
            'code' => 'LW-LEG-HIDDEN',
            'title' => 'GROUP LEGACY',
            'item_code' => 'IC-LEG-H',
            'item_name' => 'LEGACY ONLY',
            'qty_planned' => 30,
            'qty_remaining' => 30,
            'po_number' => 'PO-LEG-H',
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_LEGACY_STOCK,
            'status' => 'planning',
        ]);

        // SAND_CASTING must NOT appear in Lost Wax
        ProductionPlan::create([
            'code' => 'SC-HIDDEN-LW',
            'title' => 'GROUP SC',
            'item_code' => 'IC-SC-H',
            'item_name' => 'FLANGE SC',
            'qty_planned' => 10,
            'qty_remaining' => 10,
            'po_number' => 'PO-SC-H',
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'planning',
        ]);

        $this->actingAs($this->adminUser);
        $service = app(ProductionStatusQueryService::class);
        $rows = collect($service->getAggregatedRows('', 'active', [], [], [], [], ['GROUP LW A']))->keyBy('code');

        $this->assertTrue($rows->has('LW-NOPO-001'));
        $this->assertSame(0, $rows['LW-NOPO-001']['scheduled_qty']);
        $this->assertSame(120, $rows['LW-NOPO-001']['planned_qty']);
        $this->assertSame('CTK', $rows['LW-NOPO-001']['initial_stage_badge']);
        $this->assertNull($rows['LW-NOPO-001']['source_id']);

        $this->assertTrue($rows->has('LW-WITHPO-001'));
        $this->assertSame(80, $rows['LW-WITHPO-001']['scheduled_qty']);
        $this->assertSame(50, $rows['LW-WITHPO-001']['ctk_display']);
        $this->assertNull($rows['LW-WITHPO-001']['initial_stage_badge']);

        $allCodes = collect($service->getAggregatedRows('', 'all'))->pluck('code')->all();
        $this->assertNotContains('LW-LEG-HIDDEN', $allCodes);
        $this->assertNotContains('SC-HIDDEN-LW', $allCodes);

        // Blade renders CTK badge & null source_id endpoint returns empty trees safely
        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.production-status'))
            ->assertOk()
            ->assertSee('LW-NOPO-001')
            ->assertSee('CTK');

        $this->actingAs($this->adminUser)
            ->getJson(route('lost-wax.production-status.trees', ['print_order_line_id' => '']))
            ->assertOk()
            ->assertJson(['trees' => []]);
    }

    public function test_fitting_shows_plans_without_fitting_item_as_cor_and_excludes_other_domains(): void
    {
        $fitNoItem = ProductionPlan::create([
            'code' => 'FIT-NOITEM-001',
            'title' => 'GROUP FIT A',
            'item_code' => 'IC-FIT-1',
            'item_name' => 'ELBOW 90 FIT NO ITEM',
            'qty_planned' => 90,
            'qty_remaining' => 90,
            'po_number' => 'PO-FIT-1',
            'po_quantity' => 90,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'planning',
        ]);

        $fitWithItem = ProductionPlan::create([
            'code' => 'FIT-WITHITEM-001',
            'title' => 'GROUP FIT A',
            'item_code' => 'IC-FIT-2',
            'item_name' => 'TEE FIT WITH ITEM',
            'qty_planned' => 60,
            'qty_remaining' => 0,
            'po_number' => 'PO-FIT-2',
            'po_quantity' => 60,
            'line_number' => 2,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'active',
        ]);

        $transfer = FittingTransfer::create([
            'transfer_number' => 'TRF-20261223-0001',
            'transfer_date' => '2026-12-23',
            'transferred_by' => $this->ppicFitting->id,
            'total_items' => 1,
            'total_pcs' => 60,
            'total_weight_kg' => 60.0,
        ]);
        FittingItem::create([
            'origin_type' => FittingItem::ORIGIN_LOST_WAX_TRANSFER,
            'fitting_transfer_id' => $transfer->id,
            'production_plan_id' => $fitWithItem->id,
            'traveler_number' => 'PFKTR-20261223-0001',
            'heat_number' => 'HN-FIT-1',
            'production_code' => $fitWithItem->code,
            'item_code' => $fitWithItem->item_code,
            'item_name' => $fitWithItem->item_name,
            'customer' => $fitWithItem->customer,
            'line_number' => 2,
            'tree_count' => 1,
            'qty_transferred' => 60,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 60.0,
            'is_multi_allocation' => false,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);

        // Flange Stainless (Sand Casting) must NOT appear in Fitting
        ProductionPlan::create([
            'code' => 'SC-FLANGE-HIDDEN',
            'title' => 'GROUP FIT A',
            'item_code' => 'IC-FL-H',
            'item_name' => 'FLANGE HIDDEN',
            'qty_planned' => 25,
            'qty_remaining' => 25,
            'po_number' => 'PO-FL-H',
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'planning',
        ]);

        $service = app(FittingProductionStatusService::class);
        $data = $service->getProductionStatusData(['tab' => 'active'], $this->ppicFitting);
        $rows = $data['rows']->getCollection()->keyBy('code');

        $this->assertTrue($rows->has('FIT-NOITEM-001'));
        $this->assertSame(0, $rows['FIT-NOITEM-001']['kitir_transfer']);
        $this->assertSame(90, $rows['FIT-NOITEM-001']['planned_qty']);
        $this->assertSame('COR', $rows['FIT-NOITEM-001']['initial_stage_badge']);

        $this->assertTrue($rows->has('FIT-WITHITEM-001'));
        $this->assertSame(60, $rows['FIT-WITHITEM-001']['kitir_transfer']);
        $this->assertSame(60, $rows['FIT-WITHITEM-001']['wip_netto']);
        $this->assertNull($rows['FIT-WITHITEM-001']['initial_stage_badge']);

        $this->assertFalse($rows->has('SC-FLANGE-HIDDEN'));

        // Does NOT auto-create FittingItem for FIT-NOITEM-001
        $this->assertSame(1, FittingItem::count());

        $this->actingAs($this->ppicFitting)
            ->get(route('fitting.production-status.index'))
            ->assertOk()
            ->assertSee('FIT-NOITEM-001')
            ->assertSee('COR');
    }

    public function test_sand_casting_shows_items_without_casting_result_as_cor_and_items_with_result_actual(): void
    {
        $scNoResult = ProductionPlan::create([
            'code' => 'SC-NORES-001',
            'title' => 'GROUP SC A',
            'item_code' => 'IC-SC-1',
            'item_name' => 'FLANGE NO RESULT',
            'qty_planned' => 40,
            'qty_remaining' => 40,
            'po_number' => 'PO-SC-1',
            'po_quantity' => 40,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'planning',
        ]);

        $scWithResult = ProductionPlan::create([
            'code' => 'SC-WITHRES-001',
            'title' => 'GROUP SC A',
            'item_code' => 'IC-SC-2',
            'item_name' => 'FLANGE WITH RESULT',
            'qty_planned' => 30,
            'qty_remaining' => 0,
            'po_number' => 'PO-SC-2',
            'po_quantity' => 30,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'active',
        ]);
        $order = SandCastingCastingOrder::create([
            'casting_order_number' => 'PCOR-SPT-0001',
            'scheduled_date' => '2026-12-23',
            'status' => 'ISSUED',
            'created_by' => $this->ppicSandCasting->id,
        ]);
        $orderLine = SandCastingCastingOrderLine::create([
            'sand_casting_casting_order_id' => $order->id,
            'production_plan_id' => $scWithResult->id,
            'production_code' => $scWithResult->code,
            'item_name' => $scWithResult->item_name,
            'qty_ordered' => 30,
        ]);
        $res = SandCastingCastingResult::create([
            'heat_number' => 'HN-SC-SPT-1',
            'cast_date' => '2026-12-23',
            'total_pcs' => 30,
            'total_weight_kg' => 30,
            'status' => 'ACTIVE',
            'recorded_by' => $this->ppicSandCasting->id,
        ]);
        SandCastingCastingResultLine::create([
            'sand_casting_casting_result_id' => $res->id,
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $scWithResult->id,
            'traveler_number' => 'KTR-SPT-0001',
            'line_number' => 1,
            'qty_good' => 30,
            'qty_scrap' => 0,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 30.0,
            'current_stage' => 'netto',
            'status' => 'ACTIVE',
        ]);

        $service = app(SandCastingProductionStatusService::class);
        $rows = collect($service->getAggregatedRows(['status' => 'active'], $this->ppicSandCasting))->keyBy('code');

        $this->assertTrue($rows->has('SC-NORES-001'));
        $this->assertSame('COR', $rows['SC-NORES-001']['cor_indicator']);
        $this->assertSame(0, $rows['SC-NORES-001']['cast_good_total']);

        $this->assertTrue($rows->has('SC-WITHRES-001'));
        $this->assertSame(30, $rows['SC-WITHRES-001']['cast_good_total']);
        $this->assertSame(30, $rows['SC-WITHRES-001']['netto']);
    }

    public function test_global_add_item_and_transfer_reflect_immediately_without_duplication_and_preserve_ids(): void
    {
        $planMgmt = app(PlanManagementService::class);

        // Create Plan Group A and Plan Group B for Fitting (LOST_WAX + FITTING_STAINLESS)
        $resA = $planMgmt->createPlanWithItems([
            'date' => '2026-12-23',
            'title' => 'CONTAINER 25T - A',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => '2612SPT01',
            'item_code' => 'IC-SPT-1',
            'item_name' => 'ELBOW SPT 1',
            'po_number' => 'PO-SPT-1',
            'po_quantity' => 100,
            'qty_planned' => 100,
            'line_number' => 1,
            'customer' => 'CUST A',
        ]], $this->ppicFitting);

        $resB = $planMgmt->createPlanWithItems([
            'date' => '2026-12-23',
            'title' => 'CONTAINER 25T - B',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => '2612SPT02',
            'item_code' => 'IC-SPT-2',
            'item_name' => 'TEE SPT 2',
            'po_number' => 'PO-SPT-2',
            'po_quantity' => 50,
            'qty_planned' => 50,
            'line_number' => 1,
            'customer' => 'CUST B',
        ]], $this->ppicFitting);

        /** @var ProductionPlanGroup $groupA */
        $groupA = $resA['group'];
        /** @var ProductionPlanGroup $groupB */
        $groupB = $resB['group'];
        /** @var ProductionPlan $plan1 */
        $plan1 = $resA['items'][0];
        $originalPlan1Id = $plan1->id;

        // ADD_ITEM: add 2 more items to Group A
        $addRes = $planMgmt->addItemsToExistingGroup($groupA, [
            [
                'code' => '2612SPT03',
                'item_code' => 'IC-SPT-3',
                'item_name' => 'SOCKET SPT 3',
                'po_number' => 'PO-SPT-3',
                'po_quantity' => 75,
                'qty_planned' => 75,
                'line_number' => 1,
                'customer' => 'CUST A',
            ],
            [
                'code' => '2612SPT04',
                'item_code' => 'IC-SPT-4',
                'item_name' => 'NIPPLE SPT 4',
                'po_number' => 'PO-SPT-4',
                'po_quantity' => 60,
                'qty_planned' => 60,
                'line_number' => 1,
                'customer' => 'CUST A',
            ],
        ], $this->ppicFitting);
        $this->assertTrue($addRes['success']);

        // Both Lost Wax & Fitting immediately see all 3 items in CONTAINER 25T - A without duplication
        $lwService = app(ProductionStatusQueryService::class);
        $fitService = app(FittingProductionStatusService::class);

        $lwGroupARows = collect($lwService->getAggregatedRows('', 'active', [], [], [], [], ['CONTAINER 25T - A']));
        $this->assertCount(3, $lwGroupARows);
        $this->assertEqualsCanonicalizing(['2612SPT01', '2612SPT03', '2612SPT04'], $lwGroupARows->pluck('code')->all());

        $fitGroupARows = $fitService->getProductionStatusData(['tab' => 'active', 'planning_groups' => ['CONTAINER 25T - A']], $this->ppicFitting)['rows']->getCollection();
        $this->assertCount(3, $fitGroupARows);

        // TRANSFER: move 2612SPT01 from Group A to Group B
        $planMgmt->transferItems([$plan1->id], $groupB, $this->ppicFitting, 'Rebalancing container', $groupA);
        $this->assertSame($originalPlan1Id, $plan1->fresh()->id);

        // Group A now has 2 items (2612SPT03, 2612SPT04); Group B has 2 items (2612SPT01, 2612SPT02)
        $lwAfterA = collect($lwService->getAggregatedRows('', 'active', [], [], [], [], ['CONTAINER 25T - A']))->pluck('code')->all();
        $lwAfterB = collect($lwService->getAggregatedRows('', 'active', [], [], [], [], ['CONTAINER 25T - B']))->pluck('code')->all();
        $this->assertEqualsCanonicalizing(['2612SPT03', '2612SPT04'], $lwAfterA);
        $this->assertEqualsCanonicalizing(['2612SPT01', '2612SPT02'], $lwAfterB);

        $fitAfterA = $fitService->getProductionStatusData(['tab' => 'active', 'planning_groups' => ['CONTAINER 25T - A']], $this->ppicFitting)['rows']->getCollection()->pluck('code')->all();
        $fitAfterB = $fitService->getProductionStatusData(['tab' => 'active', 'planning_groups' => ['CONTAINER 25T - B']], $this->ppicFitting)['rows']->getCollection()->pluck('code')->all();
        $this->assertEqualsCanonicalizing(['2612SPT03', '2612SPT04'], $fitAfterA);
        $this->assertEqualsCanonicalizing(['2612SPT01', '2612SPT02'], $fitAfterB);
    }
}
