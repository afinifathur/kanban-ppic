<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxRackAssignmentLockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private LostWaxCoatingRack $rack1;

    private LostWaxCoatingRack $rack2;

    private LostWaxPrintOrderLine $printLine;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::firstOrCreate(['name' => 'admin']);
        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $role->givePermissionTo($perm);

        $this->user = User::factory()->create();
        $this->user->assignRole('admin');

        $this->rack1 = LostWaxCoatingRack::create(['rack_number' => 1, 'label' => 'RAK-01', 'status' => 'active']);
        $this->rack2 = LostWaxCoatingRack::create(['rack_number' => 2, 'label' => 'RAK-02', 'status' => 'active']);

        $plan = ProductionPlan::create([
            'po_number' => 'PO-LOCK-1',
            'code' => 'LOCK-01',
            'item_code' => 'ITEM-LOCK-1',
            'item_name' => 'Test Lock Item',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 1.0,
        ]);
        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-LOCK-1',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->user->id,
        ]);
        $this->printLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => 'LOCK-01',
            'item_name' => 'Test Lock Item',
            'qty_ordered' => 50,
        ]);
    }

    private function makeTree(?int $rackId = null): LostWaxTree
    {
        $n = $this->seq++;

        return LostWaxTree::create([
            'barcode' => "TR-LOCK-{$n}",
            'tree_number' => $n,
            'quantity' => 10,
            'lost_wax_print_order_line_id' => $this->printLine->id,
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'daily_sequence' => $n,
            'rack_id' => $rackId,
            'status' => 'active',
        ]);
    }

    public function test_tree_without_layer1_scan_can_assign_change_and_clear_rack(): void
    {
        $tree = $this->makeTree();

        // Assign rack 1
        $this->actingAs($this->user)
            ->patchJson(route('lost-wax.trees.update-rack', $tree), ['rack_id' => $this->rack1->id])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertSame($this->rack1->id, $tree->fresh()->rack_id);

        // Change to rack 2
        $this->actingAs($this->user)
            ->patchJson(route('lost-wax.trees.update-rack', $tree), ['rack_id' => $this->rack2->id])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertSame($this->rack2->id, $tree->fresh()->rack_id);

        // Clear rack
        $this->actingAs($this->user)
            ->patchJson(route('lost-wax.trees.update-rack', $tree), ['rack_id' => null])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertNull($tree->fresh()->rack_id);
    }

    public function test_tree_with_valid_layer1_scan_is_locked_in_single_and_bulk(): void
    {
        $tree = $this->makeTree($this->rack1->id);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'scanned_qty' => 10,
            'operator_id' => $this->user->id,
            'scanned_at' => '2026-12-08 09:00:00',
        ]);

        // Single: cannot change rack
        $this->actingAs($this->user)
            ->patchJson(route('lost-wax.trees.update-rack', $tree), ['rack_id' => $this->rack2->id])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertSame($this->rack1->id, $tree->fresh()->rack_id);

        // Single: cannot clear rack
        $this->actingAs($this->user)
            ->patchJson(route('lost-wax.trees.update-rack', $tree), ['rack_id' => null])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertSame($this->rack1->id, $tree->fresh()->rack_id);

        // Bulk: cannot change rack
        $this->actingAs($this->user)
            ->postJson(route('lost-wax.trees.bulk-rack'), [
                'tree_ids' => [$tree->id],
                'rack_id' => $this->rack2->id,
            ])
            ->assertOk()
            ->assertJson([
                'success_count' => 0,
                'fail_count' => 1,
            ]);
        $this->assertSame($this->rack1->id, $tree->fresh()->rack_id);
    }

    public function test_voided_layer1_scan_unlocks_tree_unless_another_valid_layer1_exists(): void
    {
        $tree = $this->makeTree($this->rack1->id);

        $voidedEvent = LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'scanned_qty' => 10,
            'operator_id' => $this->user->id,
            'scanned_at' => '2026-12-08 09:00:00',
        ]);
        LostWaxScanEventVoid::create([
            'scan_event_id' => $voidedEvent->id,
            'voided_by' => $this->user->id,
            'voided_at' => '2026-12-08 09:05:00',
            'void_reason' => 'Test void',
        ]);

        // Only voided Layer 1 exists -> unlocked
        $this->actingAs($this->user)
            ->patchJson(route('lost-wax.trees.update-rack', $tree), ['rack_id' => $this->rack2->id])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertSame($this->rack2->id, $tree->fresh()->rack_id);

        // Add another valid Layer 1 scan -> locked again
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'scanned_qty' => 10,
            'operator_id' => $this->user->id,
            'scanned_at' => '2026-12-08 09:10:00',
        ]);

        $this->actingAs($this->user)
            ->patchJson(route('lost-wax.trees.update-rack', $tree), ['rack_id' => $this->rack1->id])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertSame($this->rack2->id, $tree->fresh()->rack_id);
    }

    public function test_bulk_assignment_updates_unlocked_and_rejects_locked_trees(): void
    {
        $unlocked = $this->makeTree();
        $locked = $this->makeTree($this->rack1->id);

        LostWaxScanEvent::create([
            'tree_id' => $locked->id,
            'barcode' => $locked->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'scanned_qty' => 10,
            'operator_id' => $this->user->id,
            'scanned_at' => '2026-12-08 09:00:00',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('lost-wax.trees.bulk-rack'), [
                'tree_ids' => [$unlocked->id, $locked->id],
                'rack_id' => $this->rack2->id,
            ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'success_count' => 1,
                'fail_count' => 1,
                'success_list' => [$unlocked->barcode],
            ]);

        $failures = $response->json('failures');
        $this->assertCount(1, $failures);
        $this->assertSame($locked->id, $failures[0]['id']);
        $this->assertSame($locked->barcode, $failures[0]['barcode']);

        $this->assertSame($this->rack2->id, $unlocked->fresh()->rack_id);
        $this->assertSame($this->rack1->id, $locked->fresh()->rack_id);
    }

    public function test_bulk_assignment_processes_tree_ids_in_ascending_order_and_uses_transaction(): void
    {
        $t1 = $this->makeTree();
        $t2 = $this->makeTree();
        $t3 = $this->makeTree($this->rack1->id);

        LostWaxScanEvent::create([
            'tree_id' => $t3->id,
            'barcode' => $t3->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'scanned_qty' => 10,
            'operator_id' => $this->user->id,
            'scanned_at' => '2026-12-08 09:00:00',
        ]);

        // Pass IDs in reverse/unsorted order with a duplicate ID
        $response = $this->actingAs($this->user)
            ->postJson(route('lost-wax.trees.bulk-rack'), [
                'tree_ids' => [$t3->id, $t2->id, $t1->id, $t2->id],
                'rack_id' => $this->rack2->id,
            ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'success_count' => 2,
                'fail_count' => 1,
                // Deterministic ascending ID order: t1 then t2
                'success_list' => [$t1->barcode, $t2->barcode],
            ]);

        $this->assertSame($this->rack2->id, $t1->fresh()->rack_id);
        $this->assertSame($this->rack2->id, $t2->fresh()->rack_id);
        $this->assertSame($this->rack1->id, $t3->fresh()->rack_id);
    }
}
