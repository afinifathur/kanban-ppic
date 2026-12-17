<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxOvenBatch;
use App\Models\LostWaxOvenBatchItem;
use App\Models\LostWaxOvenBatchItemTransfer;
use App\Models\LostWaxOvenBatchReport;
use App\Models\LostWaxOvenBatchRevision;
use App\Models\LostWaxOvenBatchTreeClaim;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\OvenBatchService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OvenBatchPhase26aFoundationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $permExecution = Permission::firstOrCreate([
            'name' => 'access_execution',
            'guard_name' => 'web',
        ]);
        $adminRole = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]);
        $adminRole->givePermissionTo($permExecution);

        $this->user = User::factory()->create(['name' => 'Admin 26A']);
        $this->user->assignRole($adminRole);
    }

    private function createReadyLcrWithTree(bool $multiAllocation = false): array
    {
        $n = $this->seq++;
        $rack = LostWaxCoatingRack::create([
            'rack_number' => $n,
            'label' => 'Coating Rack '.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);

        $report = LostWaxLayerControlReport::create([
            'report_number' => 'LCR-20261216-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'rack_id' => $rack->id,
            'rack_label_snapshot' => $rack->label,
            'entry_date' => '2026-12-16',
            'status' => 'CONFIRMED',
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 24,
            'fitting_tanjek' => 1,
            'fitting_pcs' => 24,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->user->id,
            'confirmed_by' => $this->user->id,
            'confirmed_by_name_snapshot' => $this->user->name,
            'confirmed_at' => now(),
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-26A-'.$n,
            'scheduled_date' => '2026-12-16',
            'status' => 'ISSUED',
            'created_by' => $this->user->id,
        ]);

        $plan1 = ProductionPlan::create([
            'po_number' => 'PO-26A-1-'.$n,
            'code' => 'P26A-1-'.$n,
            'item_code' => 'ITM-1-'.$n,
            'item_name' => 'Hex Nipple '.$n,
            'aisi' => '304',
            'size' => '1"',
            'qty_planned' => 100,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $line1 = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan1->id,
            'code' => $plan1->code,
            'item_name' => $plan1->item_name,
            'aisi' => '304',
            'size' => '1"',
            'qty_ordered' => 100,
        ]);

        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line1->id,
            'tree_number' => $n,
            'daily_sequence' => $n,
            'barcode' => sprintf('260000%04d', $n),
            'production_date' => '2026-12-16',
            'family_code' => '1',
            'quantity' => 24,
            'status' => 'generated',
            'current_stage' => 'layer_6',
            'require_layer_7' => false,
            'rack_id' => $rack->id,
        ]);

        if ($multiAllocation) {
            $plan2 = ProductionPlan::create([
                'po_number' => 'PO-26A-2-'.$n,
                'code' => 'P26A-2-'.$n,
                'item_code' => 'ITM-2-'.$n,
                'item_name' => 'Elbow 90 '.$n,
                'aisi' => '304',
                'size' => '1"',
                'qty_planned' => 100,
                'qty_remaining' => 0,
                'line_number' => 2,
                'weight' => 1.0,
                'product_scope' => 'FITTING_STAINLESS',
            ]);

            $line2 = LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $po->id,
                'production_plan_id' => $plan2->id,
                'code' => $plan2->code,
                'item_name' => $plan2->item_name,
                'aisi' => '304',
                'size' => '1"',
                'qty_ordered' => 100,
            ]);

            LostWaxTreeAllocation::create([
                'lost_wax_tree_id' => $tree->id,
                'lost_wax_print_order_line_id' => $line1->id,
                'allocated_qty' => 12,
            ]);
            LostWaxTreeAllocation::create([
                'lost_wax_tree_id' => $tree->id,
                'lost_wax_print_order_line_id' => $line2->id,
                'allocated_qty' => 12,
            ]);
        }

        LostWaxLayerControlReportItem::create([
            'report_id' => $report->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'production_code_snapshot' => $line1->code,
            'item_name_snapshot' => $line1->item_name,
            'aisi_snapshot' => '304',
            'size_snapshot' => '1"',
            'product_category' => 'FITTING',
            'original_qty' => 24,
            'total_defect_qty' => 0,
            'isi_qty' => 24,
            'layer_1_qty' => 24,
            'layer_1_at' => '2026-12-16 08:00:00',
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_6',
            'result' => 'success',
            'scanned_qty' => 24,
            'scanned_at' => Carbon::parse('2026-12-16 10:00:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);

        return [$report, $tree];
    }

    public function test_revision_uniqueness_and_immutability_guards(): void
    {
        [$report] = $this->createReadyLcrWithTree();
        $batch = app(OvenBatchService::class)->confirmBatch([$report->id], $this->user);

        // 1. Revision Rev.00 created automatically and has unique (batch_id, revision_number)
        $rev0 = $batch->currentRevision;
        $this->assertNotNull($rev0);
        $this->assertSame(0, $rev0->revision_number);

        $this->expectException(QueryException::class);
        LostWaxOvenBatchRevision::create([
            'batch_id' => $batch->id,
            'revision_number' => 0,
            'status' => LostWaxOvenBatchRevision::STATUS_DRAFT,
            'created_by' => $this->user->id,
        ]);
    }

    public function test_confirmed_revision_and_transfer_are_immutable_and_undeletable(): void
    {
        [$report1, $tree1] = $this->createReadyLcrWithTree();
        [$report2] = $this->createReadyLcrWithTree();
        $service = app(OvenBatchService::class);
        $batch1 = $service->confirmBatch([$report1->id], $this->user);
        $batch2 = $service->confirmBatch([$report2->id], $this->user);

        $rev0 = $batch1->currentRevision;

        // 2. Revision cannot be mutated after CONFIRMED
        try {
            $rev0->update(['total_pcs' => 999]);
            $this->fail('Expected LogicException mutating CONFIRMED revision');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            $rev0->delete();
            $this->fail('Expected LogicException deleting revision');
        } catch (LogicException $e) {
            $this->assertStringContainsString('dihapus', $e->getMessage());
        }

        // 8. Transfer record references valid source & destination and is immutable
        $transfer = LostWaxOvenBatchItemTransfer::create([
            'lost_wax_tree_id' => $tree1->id,
            'barcode' => $tree1->barcode,
            'source_batch_id' => $batch1->id,
            'destination_batch_id' => $batch2->id,
            'source_revision_id' => $rev0->id,
            'destination_revision_id' => null,
            'source_lcr_report_id' => $report1->id,
            'destination_lcr_report_id' => $report2->id,
            'transfer_reason' => 'Urgent batch move',
            'transferred_by' => $this->user->id,
            'transferred_at' => now(),
            'idempotency_key' => 'trf-26a-001',
        ]);

        $this->assertSame($batch1->id, $transfer->sourceBatch->id);
        $this->assertSame($batch2->id, $transfer->destinationBatch->id);

        try {
            $transfer->update(['transfer_reason' => 'Tampered']);
            $this->fail('Expected LogicException mutating transfer log');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }

    public function test_active_tree_claim_uniqueness_release_reclaim_and_immutability(): void
    {
        [$report1, $tree] = $this->createReadyLcrWithTree();
        [$report2] = $this->createReadyLcrWithTree();
        $service = app(OvenBatchService::class);
        $batch1 = $service->confirmBatch([$report1->id], $this->user);
        $batch2 = $service->confirmBatch([$report2->id], $this->user);

        $rev1 = $batch1->currentRevision;
        $claim1 = $batch1->treeClaims()->where('lost_wax_tree_id', $tree->id)->firstOrFail();

        // 3. One tree cannot have two ACTIVE claims
        try {
            LostWaxOvenBatchTreeClaim::create([
                'lost_wax_tree_id' => $tree->id,
                'batch_id' => $batch2->id,
                'lcr_report_id' => $report1->id,
                'initial_revision_id' => $rev1->id,
                'claim_status' => LostWaxOvenBatchTreeClaim::STATUS_ACTIVE,
                'claimed_by' => $this->user->id,
                'claimed_at' => now(),
            ]);
            $this->fail('Expected QueryException for duplicate active tree claim');
        } catch (QueryException $e) {
            $this->assertNotNull($e->getMessage());
        }

        // 6. initial_revision_id cannot be mutated
        try {
            $claim1->update(['initial_revision_id' => null]);
            $this->fail('Expected LogicException mutating initial_revision_id');
        } catch (LogicException $e) {
            $this->assertStringContainsString('identitas asal', $e->getMessage());
        }

        // 4 & 5. Closing claim as RELEASED preserves history and allows new ACTIVE episode
        $claim1->refresh()->update([
            'claim_status' => LostWaxOvenBatchTreeClaim::STATUS_RELEASED,
            'released_by' => $this->user->id,
            'released_at' => now(),
            'release_reason' => 'Dikeluarkan dari batch',
        ]);

        $claim2 = LostWaxOvenBatchTreeClaim::create([
            'lost_wax_tree_id' => $tree->id,
            'batch_id' => $batch2->id,
            'lcr_report_id' => $report1->id,
            'initial_revision_id' => $rev1->id,
            'claim_status' => LostWaxOvenBatchTreeClaim::STATUS_ACTIVE,
            'claimed_by' => $this->user->id,
            'claimed_at' => now(),
        ]);

        $this->assertSame(2, LostWaxOvenBatchTreeClaim::where('lost_wax_tree_id', $tree->id)->count());
        $this->assertSame(LostWaxOvenBatchTreeClaim::STATUS_RELEASED, $claim1->fresh()->claim_status);
        $this->assertSame(LostWaxOvenBatchTreeClaim::STATUS_ACTIVE, $claim2->fresh()->claim_status);

        // Closed claim is completely immutable
        try {
            $claim1->fresh()->update(['release_reason' => 'Changed']);
            $this->fail('Expected LogicException mutating closed claim');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }

    public function test_backfill_is_idempotent_handles_multi_allocation_and_preserves_legacy_print(): void
    {
        [$reportMulti, $treeMulti] = $this->createReadyLcrWithTree(multiAllocation: true);
        [$reportLegacy, $treeLegacy] = $this->createReadyLcrWithTree(multiAllocation: false);

        // Historical tree with oven + siap_cor without RFO must remain untouched
        LostWaxScanEvent::create([
            'tree_id' => $treeLegacy->id,
            'barcode' => $treeLegacy->barcode,
            'stage' => 'oven',
            'result' => 'success',
            'scanned_qty' => 24,
            'scanned_at' => Carbon::parse('2026-12-16 11:00:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);
        $treeLegacy->update(['current_stage' => 'siap_cor']);

        // Confirm batch for multi-allocation tree (produces 2 rows in lost_wax_oven_batch_items for 1 tree)
        $batch = app(OvenBatchService::class)->confirmBatch([$reportMulti->id], $this->user, 'Multi-alloc backfill test');
        $this->assertSame(2, LostWaxOvenBatchItem::where('batch_id', $batch->id)->where('lost_wax_tree_id', $treeMulti->id)->count());

        // Clear revision_id & claims to simulate pre-2.6A existing RFO, then run backfill migration twice
        DB::table('lost_wax_oven_batch_tree_claims')->delete();
        DB::table('lost_wax_oven_batch_items')->update(['revision_id' => null]);
        DB::table('lost_wax_oven_batch_reports')->update(['revision_id' => null]);
        DB::table('lost_wax_oven_batches')->update(['current_revision_id' => null]);
        DB::table('lost_wax_oven_batch_revisions')->delete();

        $migration = require base_path('database/migrations/2026_12_16_200100_backfill_lost_wax_oven_batch_foundation.php');
        $migration->up();
        $migration->up(); // 9. Idempotent re-run

        // 7. Multi-allocation tree gets exactly ONE active claim, items untouched
        $this->assertSame(1, LostWaxOvenBatchTreeClaim::where('lost_wax_tree_id', $treeMulti->id)->where('claim_status', 'ACTIVE')->count());
        $this->assertSame(2, LostWaxOvenBatchItem::where('batch_id', $batch->id)->where('lost_wax_tree_id', $treeMulti->id)->count());

        $batch->refresh();
        $this->assertNotNull($batch->current_revision_id);
        $this->assertSame(0, $batch->current_revision_number);
        $this->assertSame(1, LostWaxOvenBatchRevision::where('batch_id', $batch->id)->count());

        // 10. Historical tree without RFO gets zero claims and zero scan changes
        $this->assertSame(0, LostWaxOvenBatchTreeClaim::where('lost_wax_tree_id', $treeLegacy->id)->count());
        $this->assertSame('siap_cor', $treeLegacy->fresh()->current_stage);

        // 11. Legacy RFO list, detail, and print remain readable
        $this->actingAs($this->user)->get(route('lost-wax.oven-batches.index'))->assertOk();
        $this->actingAs($this->user)->get(route('lost-wax.oven-batches.show', $batch))->assertOk();
        $this->actingAs($this->user)->get(route('lost-wax.oven-batches.print', $batch))->assertOk();
    }
}
