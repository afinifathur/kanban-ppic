<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxPrintOrderDomainIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ppicFlangeSs;

    protected static int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions([$accessPlanning, $accessExecution]);
        $ppicRole = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $ppicRole->syncPermissions([$accessPlanning, $accessExecution]);

        $this->admin = User::factory()->create([
            'email' => 'admin_domain_iso@peroniks.com',
            'product_scope' => null,
        ]);
        $this->admin->assignRole($adminRole);

        $this->ppicFlangeSs = User::factory()->create([
            'email' => 'ppic_flss_domain_iso@peroniks.com',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlangeSs->assignRole($ppicRole);
    }

    protected function makePlan(array $overrides = []): ProductionPlan
    {
        $n = self::$seq++;

        return ProductionPlan::create(array_merge([
            'code' => 'DOM-'.$n,
            'customer' => 'CUST-'.$n,
            'item_code' => 'IC-'.$n,
            'item_name' => 'Product '.$n,
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.50,
            'po_number' => 'PO-'.$n,
            'po_quantity' => 50,
            'qty_planned' => 50,
            'qty_remaining' => 50,
            'line_number' => 1,
            'status' => 'planning',
            'is_closed' => false,
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], $overrides));
    }

    public function test_plans_page_isolates_lost_wax_across_roles_statuses_search_recovery_and_pagination(): void
    {
        $lwActive = $this->makePlan([
            'code' => 'LW-ACT-01',
            'customer' => 'CUST-LW-ACT',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'product_scope' => 'FLANGE_STAINLESS',
            'is_closed' => false,
        ]);
        $lwFitting = $this->makePlan([
            'code' => 'LW-FIT-01',
            'customer' => 'CUST-LW-FIT',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'product_scope' => 'FITTING_STAINLESS',
            'is_closed' => false,
        ]);
        $lwClosed = $this->makePlan([
            'code' => 'LW-CLS-01',
            'customer' => 'CUST-LW-CLS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'product_scope' => 'FLANGE_STAINLESS',
            'is_closed' => true,
        ]);

        // Non-LOST_WAX plans that MUST NEVER appear anywhere on Lost Wax Plans
        $scActive = $this->makePlan([
            'code' => 'SC-ACT-01',
            'customer' => 'CUST-SC-ACT',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_STAINLESS',
            'is_closed' => false,
        ]);
        $scClosed = $this->makePlan([
            'code' => 'SC-CLS-01',
            'customer' => 'CUST-SC-CLS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_STAINLESS',
            'is_closed' => true,
        ]);
        $nullDom = $this->makePlan([
            'code' => 'NULL-DOM-01',
            'customer' => 'CUST-NULL-DOM',
            'production_domain' => null,
            'product_scope' => 'FLANGE_STAINLESS',
            'is_closed' => false,
        ]);
        $otherDom = $this->makePlan([
            'code' => 'OTH-DOM-01',
            'customer' => 'CUST-OTH-DOM',
            'production_domain' => 'FORGING_OTHER',
            'product_scope' => 'FLANGE_STAINLESS',
            'is_closed' => false,
        ]);

        // 1, 3, 4, 5, 6, 9: Admin active view sees LOST_WAX (both scopes), never SAND_CASTING/NULL/OTHER
        $resAdminActive = $this->actingAs($this->admin)->get(route('lost-wax.print-orders.plans'));
        $resAdminActive->assertOk()
            ->assertSee('LW-ACT-01')
            ->assertSee('LW-FIT-01')
            ->assertDontSee('SC-ACT-01')
            ->assertDontSee('CUST-SC-ACT')
            ->assertDontSee('NULL-DOM-01')
            ->assertDontSee('OTH-DOM-01');

        // 2, 3: PPIC FLANGE_STAINLESS only sees LOST_WAX FLANGE_STAINLESS, never SAND_CASTING even with matching scope
        $resPpicActive = $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.plans'));
        $resPpicActive->assertOk()
            ->assertSee('LW-ACT-01')
            ->assertDontSee('LW-FIT-01')
            ->assertDontSee('SC-ACT-01')
            ->assertDontSee('NULL-DOM-01')
            ->assertDontSee('OTH-DOM-01');

        // 7: Status closed excludes SAND_CASTING closed
        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.plans', ['status' => 'closed']))
            ->assertOk()
            ->assertSee('LW-CLS-01')
            ->assertDontSee('SC-CLS-01');

        // 8: Status all excludes SAND_CASTING, NULL, OTHER
        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.plans', ['status' => 'all']))
            ->assertOk()
            ->assertSee('LW-ACT-01')
            ->assertSee('LW-CLS-01')
            ->assertDontSee('SC-ACT-01')
            ->assertDontSee('SC-CLS-01')
            ->assertDontSee('NULL-DOM-01')
            ->assertDontSee('OTH-DOM-01');

        // 9: Search does not return SAND_CASTING
        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.plans', ['code' => 'SC-ACT-01', 'status' => 'all']))
            ->assertOk()
            ->assertDontSee('CUST-SC-ACT');

        // 10: Recovery pool does not return SAND_CASTING even if it has a print order line + defect
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-REC-ISO-1',
            'scheduled_date' => '2026-12-21',
            'status' => 'ISSUED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);
        $scLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $scActive->id,
            'code' => $scActive->code,
            'item_name' => $scActive->item_name,
            'qty_ordered' => 10,
        ]);
        $scTree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $scLine->id,
            'barcode' => '22112260001',
            'tree_number' => 1,
            'quantity' => 10,
            'status' => 'coating',
            'current_stage' => 'layer_1',
            'production_date' => '2026-12-21',
            'family_code' => '3',
            'daily_sequence' => 1,
        ]);
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $scTree->id,
            'stage' => 'layer_1',
            'defect_qty' => 2,
            'defect_reason' => 'Test defect',
            'recorded_by' => $this->ppicFlangeSs->id,
        ]);

        $this->actingAs($this->admin)->get(route('lost-wax.print-orders.plans', ['tab' => 'recovery', 'recovery_status' => 'all']))
            ->assertOk()
            ->assertDontSee('SC-ACT-01');

        // 11: Pagination across >50 LOST_WAX items never leaks SAND_CASTING on page 1 or page 2
        for ($i = 1; $i <= 55; $i++) {
            $this->makePlan([
                'code' => 'LW-PAGE-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
                'product_scope' => 'FLANGE_STAINLESS',
            ]);
        }
        $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.plans', ['plans_page' => 1]))
            ->assertOk()
            ->assertDontSee('SC-ACT-01');
        $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.plans', ['plans_page' => 2]))
            ->assertOk()
            ->assertSee('LW-ACT-01')
            ->assertDontSee('SC-ACT-01')
            ->assertDontSee('NULL-DOM-01');
    }

    public function test_create_and_store_enforce_lost_wax_domain(): void
    {
        $lwPlan = $this->makePlan(['code' => 'LW-CS-1', 'production_domain' => ProductionPlan::DOMAIN_LOST_WAX]);
        $scPlan = $this->makePlan(['code' => 'SC-CS-1', 'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING]);
        $nullPlan = $this->makePlan(['code' => 'NULL-CS-1', 'production_domain' => null]);

        // 12: Create rejects SAND_CASTING and NULL even if product_scope matches PPIC
        $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.create', ['plan_ids' => [$scPlan->id]]))
            ->assertForbidden();

        $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.create', ['plan_ids' => [$nullPlan->id]]))
            ->assertForbidden();

        $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.create', ['plan_ids' => [$lwPlan->id]]))
            ->assertOk()
            ->assertSee('LW-CS-1');

        // 14, 15, 17: Store rejects SAND_CASTING and NULL
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-21',
            'print_order_number' => 'PC-DOM-SC-1',
            'items' => [['production_plan_id' => $scPlan->id, 'qty_ordered' => 10]],
        ])->assertForbidden();
        $this->assertDatabaseMissing('lost_wax_print_orders', ['print_order_number' => 'PC-DOM-SC-1']);

        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-21',
            'print_order_number' => 'PC-DOM-NULL-1',
            'items' => [['production_plan_id' => $nullPlan->id, 'qty_ordered' => 10]],
        ])->assertForbidden();
        $this->assertDatabaseMissing('lost_wax_print_orders', ['print_order_number' => 'PC-DOM-NULL-1']);

        // 16: Mixed LOST_WAX + SAND_CASTING rejects entire transaction atomically
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-21',
            'print_order_number' => 'PC-DOM-MIX-1',
            'items' => [
                ['production_plan_id' => $lwPlan->id, 'qty_ordered' => 10],
                ['production_plan_id' => $scPlan->id, 'qty_ordered' => 10],
            ],
        ])->assertForbidden();
        $this->assertDatabaseMissing('lost_wax_print_orders', ['print_order_number' => 'PC-DOM-MIX-1']);

        // 13: Valid LOST_WAX store succeeds
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-21',
            'print_order_number' => 'PC-DOM-OK-1',
            'items' => [['production_plan_id' => $lwPlan->id, 'qty_ordered' => 10]],
        ])->assertRedirect();
        $this->assertDatabaseHas('lost_wax_print_orders', ['print_order_number' => 'PC-DOM-OK-1']);
    }

    public function test_edit_and_store_line_enforce_lost_wax_domain(): void
    {
        $lwPlan1 = $this->makePlan(['code' => 'LW-ED-1', 'production_domain' => ProductionPlan::DOMAIN_LOST_WAX]);
        $lwPlan2 = $this->makePlan(['code' => 'LW-ED-2', 'production_domain' => ProductionPlan::DOMAIN_LOST_WAX]);
        $scPlan = $this->makePlan(['code' => 'SC-ED-1', 'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING]);
        $nullPlan = $this->makePlan(['code' => 'NULL-ED-1', 'production_domain' => null]);

        $order = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-ED-DOM-1',
            'scheduled_date' => '2026-12-21',
            'status' => 'DRAFT',
            'created_by' => $this->ppicFlangeSs->id,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $order->id,
            'production_plan_id' => $lwPlan1->id,
            'code' => $lwPlan1->code,
            'item_name' => $lwPlan1->item_name,
            'qty_ordered' => 10,
        ]);

        // 18: Edit only offers LOST_WAX plans
        $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.edit', $order))
            ->assertOk()
            ->assertSee('LW-ED-2')
            ->assertDontSee('SC-ED-1')
            ->assertDontSee('NULL-ED-1');

        // 20, 21: storeLine rejects SAND_CASTING and NULL
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.lines.store', $order), [
            'production_plan_id' => $scPlan->id,
            'qty_ordered' => 5,
        ])->assertForbidden();
        $this->assertDatabaseMissing('lost_wax_print_order_lines', ['lost_wax_print_order_id' => $order->id, 'production_plan_id' => $scPlan->id]);

        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.lines.store', $order), [
            'production_plan_id' => $nullPlan->id,
            'qty_ordered' => 5,
        ])->assertForbidden();

        // 19: storeLine accepts LOST_WAX
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.lines.store', $order), [
            'production_plan_id' => $lwPlan2->id,
            'qty_ordered' => 5,
        ])->assertRedirect();
        $this->assertDatabaseHas('lost_wax_print_order_lines', ['lost_wax_print_order_id' => $order->id, 'production_plan_id' => $lwPlan2->id]);
    }

    public function test_other_plan_mutations_reject_sand_casting_and_bulk_is_atomic(): void
    {
        $lwPlan = $this->makePlan(['code' => 'LW-MUT-1', 'production_domain' => ProductionPlan::DOMAIN_LOST_WAX]);
        $scPlan = $this->makePlan(['code' => 'SC-MUT-1', 'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING]);
        $scClosed = $this->makePlan(['code' => 'SC-MUT-CLS', 'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING, 'is_closed' => true]);

        // 22: close_plan rejects SAND_CASTING
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'action' => 'close_plan',
            'production_plan_id' => $scPlan->id,
        ])->assertForbidden();
        $this->assertFalse($scPlan->fresh()->is_closed);

        // 23: open_plan rejects SAND_CASTING
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'action' => 'open_plan',
            'production_plan_id' => $scClosed->id,
        ])->assertForbidden();
        $this->assertTrue($scClosed->fresh()->is_closed);

        // 24: bulk_close_plans rejects entire batch if any plan is SAND_CASTING
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'action' => 'bulk_close_plans',
            'plan_ids' => [$lwPlan->id, $scPlan->id],
        ])->assertForbidden();
        $this->assertFalse($lwPlan->fresh()->is_closed);
        $this->assertFalse($scPlan->fresh()->is_closed);

        // 25: storeReprint rejects SAND_CASTING
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.reprint.store'), [
            'production_plan_id' => $scPlan->id,
            'quantity' => 5,
            'reprint_reason' => 'Test reprint',
        ])->assertForbidden();

        // 26: closeWithoutReprint rejects SAND_CASTING
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.production-plans.close-recovery', $scPlan), [
            'closure_reason' => 'Test closure reason',
        ])->assertForbidden();
        $this->assertFalse($scPlan->fresh()->is_closed);

        // 27: updatePoQuantity rejects SAND_CASTING
        $this->actingAs($this->ppicFlangeSs)->put(route('lost-wax.production-plans.update-po', $scPlan), [
            'po_quantity' => 999,
            'po_number' => 'PO-HACK',
        ])->assertForbidden();
        $this->assertSame(50, $scPlan->fresh()->po_quantity);
    }

    public function test_historical_print_orders_with_sand_casting_lines_remain_readable_and_printable(): void
    {
        $scPlan = $this->makePlan([
            'code' => 'HIST-SC-01',
            'item_name' => 'Historical Flange SC',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'product_scope' => 'FLANGE_STAINLESS',
        ]);

        $historicalOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-HIST-SC-001',
            'scheduled_date' => '2026-11-23',
            'status' => 'COMPLETED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);

        $historicalLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $historicalOrder->id,
            'production_plan_id' => $scPlan->id,
            'code' => $scPlan->code,
            'customer' => $scPlan->customer,
            'item_name' => $scPlan->item_name,
            'size' => $scPlan->size,
            'aisi' => $scPlan->aisi,
            'qty_ordered' => 10,
        ]);

        // 28: show() remains accessible for historical document
        $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.show', $historicalOrder))
            ->assertOk()
            ->assertSee('PC-HIST-SC-001')
            ->assertSee('HIST-SC-01');

        // 29: print() remains accessible for historical document
        $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.print', $historicalOrder))
            ->assertOk()
            ->assertSee('PC-HIST-SC-001')
            ->assertSee('HIST-SC-01');

        // 30: Historical record data untouched
        $this->assertSame(ProductionPlan::DOMAIN_SAND_CASTING, $scPlan->fresh()->production_domain);
        $this->assertSame(10, $historicalLine->fresh()->qty_ordered);
    }
}
