<?php

namespace Tests\Feature;

use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanGroup;
use App\Models\User;
use App\Services\LostWaxRecoveryService;
use App\Services\Plan\PlanManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanLegacyStockOriginPhase1Test extends TestCase
{
    use RefreshDatabase;

    protected User $ppicFitting;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $ppicRole = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $ppicRole->syncPermissions([$accessPlanning, $accessExecution]);
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions([$accessPlanning, $accessExecution]);

        $this->ppicFitting = User::factory()->create([
            'email' => 'ppic_fit_leg@peroniks.com',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFitting->assignRole($ppicRole);

        $this->admin = User::factory()->create([
            'email' => 'admin_leg@peroniks.com',
            'product_scope' => null,
        ]);
        $this->admin->assignRole($adminRole);
    }

    protected function sampleRow(string $code, int $line = 1): array
    {
        return [
            'row_number' => 1,
            'code' => $code,
            'item_code' => 'IC-'.$code,
            'item_name' => 'SS304 ELBOW 90 '.$code,
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.25,
            'po_number' => 'PO-'.$code,
            'po_quantity' => 50,
            'qty_planned' => 50,
            'line_number' => $line,
            'customer' => 'LOKAL',
        ];
    }

    public function test_1_and_2_create_legacy_group_marks_group_and_plans_legacy_stock_and_rejects_sand_casting(): void
    {
        $this->actingAs($this->ppicFitting)->get(route('plan.create'))
            ->assertOk()
            ->assertSee('Rencana Stok Lama (Legacy Stock)');

        $res = $this->actingAs($this->ppicFitting)->postJson(route('plan.store'), [
            'date' => '2026-12-22',
            'title' => 'STOK LAMA - FITTING',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'is_legacy_stock' => true,
            'plans' => [
                $this->sampleRow('LEG-FIT-001'),
                $this->sampleRow('LEG-FIT-002'),
            ],
        ]);
        $res->assertOk()->assertJson(['success' => true, 'processed' => 2]);

        $group = ProductionPlanGroup::where('title', 'STOK LAMA - FITTING')->firstOrFail();
        $this->assertSame(ProductionPlan::ORIGIN_LEGACY_STOCK, $group->origin_type);
        $this->assertSame(ProductionPlan::DOMAIN_LOST_WAX, $group->production_domain);

        $plans = ProductionPlan::where('plan_group_id', $group->id)->get();
        $this->assertCount(2, $plans);
        foreach ($plans as $plan) {
            $this->assertSame(ProductionPlan::ORIGIN_LEGACY_STOCK, $plan->origin_type);
            $this->assertSame(ProductionPlan::DOMAIN_LOST_WAX, $plan->production_domain);
        }

        // Sand Casting cannot be marked as LEGACY_STOCK
        $this->actingAs($this->ppicFitting)->postJson(route('plan.store'), [
            'date' => '2026-12-22',
            'title' => 'INVALID SC LEGACY',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'is_legacy_stock' => true,
            'plans' => [$this->sampleRow('SC-LEG-001')],
        ])->assertStatus(422);
    }

    public function test_3_and_6_create_normal_group_and_non_colliding_group_keys(): void
    {
        // Same date, title, domain, scope: one NORMAL and one LEGACY_STOCK must not collide
        $this->actingAs($this->ppicFitting)->postJson(route('plan.store'), [
            'date' => '2026-12-22',
            'title' => 'BATCH DESEMBER',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'is_legacy_stock' => false,
            'plans' => [$this->sampleRow('NRM-001')],
        ])->assertOk();

        $this->actingAs($this->ppicFitting)->postJson(route('plan.store'), [
            'date' => '2026-12-22',
            'title' => 'BATCH DESEMBER',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'is_legacy_stock' => true,
            'plans' => [$this->sampleRow('LEG-001')],
        ])->assertOk();

        $normalGroup = ProductionPlanGroup::where('origin_type', ProductionPlan::ORIGIN_NORMAL)->firstOrFail();
        $legacyGroup = ProductionPlanGroup::where('origin_type', ProductionPlan::ORIGIN_LEGACY_STOCK)->firstOrFail();

        $this->assertNotSame($normalGroup->active_group_key, $legacyGroup->active_group_key);
        $this->assertSame(
            ProductionPlanGroup::computeActiveGroupKey('2026-12-22', 'BATCH DESEMBER', ProductionPlan::DOMAIN_LOST_WAX, 'FITTING_STAINLESS'),
            $normalGroup->active_group_key
        );

        $this->assertSame(ProductionPlan::ORIGIN_NORMAL, ProductionPlan::where('code', 'NRM-001')->value('origin_type'));
        $this->assertSame(ProductionPlan::ORIGIN_LEGACY_STOCK, ProductionPlan::where('code', 'LEG-001')->value('origin_type'));
    }

    public function test_4_and_5_add_items_inherits_origin_type_and_prevents_cross_origin_transfer_or_edit(): void
    {
        $service = app(PlanManagementService::class);
        $normalRes = $service->createPlanWithItems([
            'date' => '2026-12-22',
            'title' => 'G-NORMAL',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
        ], [$this->sampleRow('NRM-ADD-1')], $this->ppicFitting);

        $legacyRes = $service->createPlanWithItems([
            'date' => '2026-12-22',
            'title' => 'G-LEGACY',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_LEGACY_STOCK,
        ], [$this->sampleRow('LEG-ADD-1')], $this->ppicFitting);

        $normalGroup = $normalRes['group'];
        $legacyGroup = $legacyRes['group'];

        // Add item to legacy group via HTTP (even if request omits/fakes origin_type)
        $this->actingAs($this->ppicFitting)->postJson(route('plan.store'), [
            'plan_group_id' => $legacyGroup->id,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL, // ignored
            'plans' => [$this->sampleRow('LEG-ADD-2')],
        ])->assertOk();
        $this->assertSame(ProductionPlan::ORIGIN_LEGACY_STOCK, ProductionPlan::where('code', 'LEG-ADD-2')->value('origin_type'));

        // Add item to normal group via HTTP
        $this->actingAs($this->ppicFitting)->postJson(route('plan.store'), [
            'plan_group_id' => $normalGroup->id,
            'is_legacy_stock' => true, // ignored
            'plans' => [$this->sampleRow('NRM-ADD-2')],
        ])->assertOk();
        $this->assertSame(ProductionPlan::ORIGIN_NORMAL, ProductionPlan::where('code', 'NRM-ADD-2')->value('origin_type'));

        // Edit single plan cannot alter origin_type
        $normalPlan = ProductionPlan::where('code', 'NRM-ADD-1')->firstOrFail();
        $this->actingAs($this->ppicFitting)->put(route('plan.update', $normalPlan), [
            'line_number' => 1,
            'po_number' => 'PO-UPD',
            'item_code' => 'IC-UPD',
            'item_name' => 'Updated Name',
            'qty_planned' => 60,
            'status' => 'planning',
            'origin_type' => ProductionPlan::ORIGIN_LEGACY_STOCK,
        ])->assertRedirect();
        $this->assertSame(ProductionPlan::ORIGIN_NORMAL, $normalPlan->fresh()->origin_type);

        // Cross-origin transfer rejected
        $legacyPlan = ProductionPlan::where('code', 'LEG-ADD-1')->firstOrFail();
        $this->expectException(InvalidArgumentException::class);
        $service->transferItems([$legacyPlan->id], $normalGroup, $this->ppicFitting, 'Test cross origin');
    }

    public function test_7_print_order_pool_and_all_mutations_exclude_and_reject_legacy_stock_plans(): void
    {
        $service = app(PlanManagementService::class);
        $normalPlan = $service->createPlanWithItems([
            'date' => '2026-12-22',
            'title' => 'POOL-NORMAL',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
        ], [$this->sampleRow('POOL-NRM-1'), $this->sampleRow('POOL-NRM-2')], $this->ppicFitting)['items'][0];
        $normalPlan2 = ProductionPlan::where('code', 'POOL-NRM-2')->firstOrFail();

        $legacyPlan = $service->createPlanWithItems([
            'date' => '2026-12-22',
            'title' => 'POOL-LEGACY',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_LEGACY_STOCK,
        ], [$this->sampleRow('POOL-LEG-1')], $this->ppicFitting)['items'][0];

        // Plans page (Admin & PPIC, active/all) excludes LEGACY_STOCK
        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.plans'))
            ->assertOk()
            ->assertSee('POOL-NRM-1')
            ->assertDontSee('POOL-LEG-1');

        $this->actingAs($this->ppicFitting)->get(route('lost-wax.print-orders.plans', ['status' => 'all']))
            ->assertOk()
            ->assertSee('POOL-NRM-1')
            ->assertDontSee('POOL-LEG-1');

        // create() rejects LEGACY_STOCK
        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.print-orders.create', ['plan_ids' => [$legacyPlan->id]]))
            ->assertForbidden();

        // store() rejects LEGACY_STOCK
        $this->actingAs($this->ppicFitting)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-22',
            'print_order_number' => 'PC-LEG-REJ-1',
            'items' => [['production_plan_id' => $legacyPlan->id, 'qty_ordered' => 10]],
        ])->assertForbidden();
        $this->assertDatabaseMissing('lost_wax_print_orders', ['print_order_number' => 'PC-LEG-REJ-1']);

        // close_plan, open_plan, bulk_close_plans reject LEGACY_STOCK
        $this->actingAs($this->ppicFitting)->post(route('lost-wax.print-orders.store'), [
            'action' => 'close_plan',
            'production_plan_id' => $legacyPlan->id,
        ])->assertForbidden();
        $this->assertFalse($legacyPlan->fresh()->is_closed);

        $this->actingAs($this->ppicFitting)->post(route('lost-wax.print-orders.store'), [
            'action' => 'bulk_close_plans',
            'plan_ids' => [$normalPlan->id, $legacyPlan->id],
        ])->assertForbidden();
        $this->assertFalse($normalPlan->fresh()->is_closed);

        // Create valid NORMAL Print Order, then verify edit() and storeLine() exclude/reject LEGACY_STOCK
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-NRM-OK-1',
            'scheduled_date' => '2026-12-22',
            'status' => 'DRAFT',
            'created_by' => $this->ppicFitting->id,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $normalPlan->id,
            'code' => $normalPlan->code,
            'item_name' => $normalPlan->item_name,
            'qty_ordered' => 10,
        ]);

        $this->actingAs($this->ppicFitting)->get(route('lost-wax.print-orders.edit', $po))
            ->assertOk()
            ->assertSee('POOL-NRM-2')
            ->assertDontSee('POOL-LEG-1');

        $this->actingAs($this->ppicFitting)->post(route('lost-wax.print-orders.lines.store', $po), [
            'production_plan_id' => $legacyPlan->id,
            'qty_ordered' => 5,
        ])->assertForbidden();

        // storeReprint, closeWithoutReprint, updatePoQuantity reject LEGACY_STOCK
        $this->actingAs($this->ppicFitting)->post(route('lost-wax.print-orders.reprint.store'), [
            'production_plan_id' => $legacyPlan->id,
            'quantity' => 5,
            'reprint_reason' => 'Reject legacy',
        ])->assertForbidden();

        $this->actingAs($this->ppicFitting)->post(route('lost-wax.production-plans.close-recovery', $legacyPlan), [
            'closure_reason' => 'Reject legacy',
        ])->assertForbidden();

        $this->actingAs($this->ppicFitting)->put(route('lost-wax.production-plans.update-po', $legacyPlan), [
            'po_quantity' => 100,
        ])->assertForbidden();

        // Direct LostWaxRecoveryService also rejects LEGACY_STOCK
        $recoveryService = app(LostWaxRecoveryService::class);
        $this->expectException(InvalidArgumentException::class);
        $recoveryService->createReprint($legacyPlan, 5, 'Direct call reject', $this->ppicFitting->id);
    }
}
