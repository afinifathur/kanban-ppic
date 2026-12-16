<?php

namespace Tests\Feature;

use App\Models\FittingItem;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxKitir;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanAuditLog;
use App\Models\ProductionPlanGroup;
use App\Models\User;
use App\Services\Plan\PlanManagementService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanManagementPhase1bFoundationTest extends TestCase
{
    use RefreshDatabase;

    private User $ppicUser;

    private PlanManagementService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlan = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $rolePpic = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $rolePpic->givePermissionTo($permPlan);

        $this->ppicUser = User::factory()->create([
            'name' => 'PPIC Phase 1B',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicUser->assignRole($rolePpic);
        $this->ppicUser->givePermissionTo($permPlan);

        $this->service = app(PlanManagementService::class);
    }

    public function test_backfill_preserves_null_scope_exact_titles_and_is_idempotent(): void
    {
        $p1 = ProductionPlan::create([
            'code' => 'BF-01',
            'title' => 'LEGACY GROUP',
            'item_code' => 'IT-1',
            'item_name' => 'Item 1',
            'po_number' => 'PO-1',
            'qty_planned' => 50,
            'qty_remaining' => 50,
            'line_number' => 1,
            'product_scope' => null,
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'created_at' => '2026-02-04 08:00:00',
            'updated_at' => '2026-02-04 08:00:00',
        ]);

        $p2 = ProductionPlan::create([
            'code' => 'BF-02',
            'title' => '  SPACE TITLE  ',
            'item_code' => 'IT-2',
            'item_name' => 'Item 2',
            'po_number' => 'PO-2',
            'qty_planned' => 75,
            'qty_remaining' => 30,
            'line_number' => 1,
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'created_at' => '2026-03-10 09:00:00',
            'updated_at' => '2026-03-10 09:00:00',
        ]);

        // Clear plan_group_id to simulate pre-backfill state and run backfill migration twice
        DB::table('production_plans')->update(['plan_group_id' => null]);
        DB::table('production_plan_groups')->delete();

        $migration = require database_path('migrations/2026_12_16_100100_backfill_production_plan_groups.php');
        $migration->up();
        $migration->up(); // Idempotent second run

        $this->assertSame(2, ProductionPlanGroup::count());
        $this->assertSame(0, ProductionPlan::whereNull('plan_group_id')->count());

        $p1Fresh = $p1->fresh();
        $p2Fresh = $p2->fresh();

        $this->assertNull($p1Fresh->product_scope);
        $this->assertSame('LEGACY GROUP', $p1Fresh->title);
        $this->assertSame('2026-02-04 08:00:00', $p1Fresh->created_at->format('Y-m-d H:i:s'));

        $this->assertSame('  SPACE TITLE  ', $p2Fresh->title);
        $this->assertSame(75, (int) $p2Fresh->qty_planned);
        $this->assertSame(30, (int) $p2Fresh->qty_remaining);
        $this->assertNotSame($p1Fresh->plan_group_id, $p2Fresh->plan_group_id);
    }

    public function test_active_group_key_uniqueness_null_vs_sentinel_and_archive_restore(): void
    {
        $kNull = ProductionPlanGroup::computeActiveGroupKey('2026-12-16', 'BATCH A', 'LOST_WAX', null);
        $kSentinel = ProductionPlanGroup::computeActiveGroupKey('2026-12-16', 'BATCH A', 'LOST_WAX', '__NULL__');
        $this->assertNotSame($kNull, $kSentinel);

        $res = $this->service->createPlanWithItems([
            'date' => '2026-12-16',
            'title' => 'BATCH UNIK',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'GK-01',
            'item_code' => 'IT-GK',
            'item_name' => 'Item GK',
            'po_number' => 'PO-GK',
            'qty_planned' => 20,
            'line_number' => 1,
        ]], $this->ppicUser);

        $this->assertTrue($res['success']);
        $group = $res['group'];
        $this->assertNotNull($group->active_group_key);

        // Duplicate active group is rejected
        $this->expectException(InvalidArgumentException::class);
        $this->service->createPlanWithItems([
            'date' => '2026-12-16',
            'title' => 'BATCH UNIK',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'GK-02',
            'item_code' => 'IT-GK2',
            'item_name' => 'Item GK2',
            'po_number' => 'PO-GK2',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicUser);
    }

    public function test_archive_releases_key_and_restore_rejects_conflict(): void
    {
        $res = $this->service->createPlanWithItems([
            'date' => '2026-12-16',
            'title' => 'BATCH ARSIP',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'AR-01',
            'item_code' => 'IT-AR',
            'item_name' => 'Item AR',
            'po_number' => 'PO-AR',
            'qty_planned' => 20,
            'line_number' => 1,
        ]], $this->ppicUser);

        $group = $res['group'];
        $item = $res['items'][0];

        // Cannot archive non-empty group
        try {
            $this->service->archiveGroup($group, $this->ppicUser, 'Coba arsip');
            $this->fail('Expected archive on non-empty group to throw.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Production Code', $e->getMessage());
        }

        // Delete item -> archive succeeds & clears active_group_key
        $this->service->deleteItem($item, $this->ppicUser, 'Salah input');
        $archived = $this->service->archiveGroup($group, $this->ppicUser, 'Kosong dan tidak terpakai');
        $this->assertTrue($archived->trashed());
        $this->assertNull($archived->active_group_key);

        // Re-create same active group -> allowed because key was released
        $recreated = $this->service->createPlanWithItems([
            'date' => '2026-12-16',
            'title' => 'BATCH ARSIP',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'AR-02',
            'item_code' => 'IT-AR2',
            'item_name' => 'Item AR2',
            'po_number' => 'PO-AR2',
            'qty_planned' => 15,
            'line_number' => 1,
        ]], $this->ppicUser);
        $this->assertTrue($recreated['success']);

        // Restoring old archived group must fail due to active key conflict
        $this->expectException(InvalidArgumentException::class);
        $this->service->restoreGroup($archived, $this->ppicUser);
    }

    public function test_add_items_transfer_rename_isolation_fitting_delete_guard_and_audit_immutability(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:30:00', 'Asia/Jakarta'));

        $g1 = $this->service->createPlanWithItems([
            'date' => '2026-12-10',
            'title' => 'PLAN A',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'TR-01',
            'item_code' => 'IT-1',
            'item_name' => 'Item 1',
            'po_number' => 'PO-1',
            'qty_planned' => 100,
            'line_number' => 1,
        ]], $this->ppicUser)['group'];

        $g2 = $this->service->createPlanWithItems([
            'date' => '2026-12-10',
            'title' => 'PLAN B',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'TR-02',
            'item_code' => 'IT-2',
            'item_name' => 'Item 2',
            'po_number' => 'PO-2',
            'qty_planned' => 50,
            'line_number' => 1,
        ]], $this->ppicUser)['group'];

        // 1. ADD_ITEM uses group plan_date (2026-12-10) for created_at and actual now() (2026-12-16) for acted_at
        $added = $this->service->addItemsToExistingGroup($g1, [[
            'code' => 'TR-03',
            'item_code' => 'IT-3',
            'item_name' => 'Item 3',
            'po_number' => 'PO-3',
            'qty_planned' => 40,
            'line_number' => 2,
        ]], $this->ppicUser, 'Tambah susulan');
        $addedItem = $added['items'][0];

        $this->assertSame('2026-12-10', $addedItem->created_at->format('Y-m-d'));
        $addLog = ProductionPlanAuditLog::where('production_plan_id', $addedItem->id)
            ->where('action', ProductionPlanAuditLog::ACTION_ADD_ITEM)
            ->first();
        $this->assertNotNull($addLog);
        $this->assertSame('2026-12-16 10:30:00', $addLog->acted_at->format('Y-m-d H:i:s'));

        // 2. Transfer preserves id and created_at, updates plan_group_id and title
        $origId = $addedItem->id;
        $origCreatedAt = $addedItem->created_at->format('Y-m-d H:i:s');
        $this->service->transferItems([$origId], $g2, $this->ppicUser, 'Salah input kelompok');

        $moved = $addedItem->fresh();
        $this->assertSame($origId, $moved->id);
        $this->assertSame($origCreatedAt, $moved->created_at->format('Y-m-d H:i:s'));
        $this->assertSame($g2->id, $moved->plan_group_id);
        $this->assertSame('PLAN B', $moved->title);

        // 3. Rename PLAN A on 2026-12-10 must NOT overwrite PLAN B on the same date
        $this->actingAs($this->ppicUser)
            ->post(route('plan.updateTitle'), [
                'date' => '2026-12-10',
                'old_title' => 'PLAN A',
                'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
                'title' => 'PLAN A REVISED',
            ])
            ->assertRedirect();

        $this->assertSame('PLAN A REVISED', $g1->fresh()->title);
        $this->assertSame('PLAN B', $g2->fresh()->title);
        $this->assertSame('PLAN B', $moved->fresh()->title);

        // 4. Delete guard blocks FittingItem relation
        $res = LostWaxCastingResult::create([
            'heat_number' => 'H-GUARD-1',
            'cast_date' => '2026-12-16',
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Op',
            'total_trees' => 1,
            'total_pcs' => 10,
            'status' => 'COMPLETED',
            'recorded_by' => $this->ppicUser->id,
        ]);
        $kitir = LostWaxKitir::create([
            'lost_wax_casting_result_id' => $res->id,
            'traveler_number' => 'PFKTR-G1',
            'production_code' => $moved->code,
            'quantity_pcs' => 10,
            'tree_count' => 1,
            'issued_at' => now(),
            'issued_by' => $this->ppicUser->id,
        ]);
        $trf = FittingTransfer::create([
            'transfer_number' => 'PFTRF-G1',
            'transfer_date' => '2026-12-16',
            'transferred_by' => $this->ppicUser->id,
            'total_kitirs' => 1,
            'total_pcs' => 10,
            'total_weight_kg' => 5.0,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);
        FittingItem::create([
            'fitting_transfer_id' => $trf->id,
            'lost_wax_kitir_id' => $kitir->id,
            'active_kitir_id' => $kitir->id,
            'lost_wax_casting_result_id' => $res->id,
            'production_plan_id' => $moved->id,
            'traveler_number' => $kitir->traveler_number,
            'heat_number' => $res->heat_number,
            'cast_date' => $res->cast_date,
            'production_code' => $moved->code,
            'item_code' => $moved->item_code,
            'item_name' => $moved->item_name,
            'line_number' => 1,
            'tree_count' => 1,
            'qty_transferred' => 10,
            'unit_weight_kg' => 0.5,
            'total_weight_kg' => 5.0,
            'is_multi_allocation' => false,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);

        try {
            $this->service->deleteItem($moved, $this->ppicUser, 'Coba hapus');
            $this->fail('Expected deleteItem to block Fitting relation.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Fitting', $e->getMessage());
        }

        // 5. Audit log is immutable (cannot update or delete)
        try {
            $addLog->update(['reason' => 'Tamper']);
            $this->fail('Expected LogicException on audit log update.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        Carbon::setTestNow();
    }
}
