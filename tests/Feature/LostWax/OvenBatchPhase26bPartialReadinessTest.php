<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxOvenBatch;
use App\Models\LostWaxOvenBatchItem;
use App\Models\LostWaxOvenBatchTreeClaim;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LcrOvenReadinessService;
use App\Services\LostWax\OvenBatchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OvenBatchPhase26bPartialReadinessTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private LcrOvenReadinessService $readinessService;

    private OvenBatchService $ovenBatchService;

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

        $this->user = User::factory()->create(['name' => 'Admin 26B']);
        $this->user->assignRole($adminRole);

        $this->readinessService = app(LcrOvenReadinessService::class);
        $this->ovenBatchService = app(OvenBatchService::class);
    }

    private function makeLcr(int $rackNum): LostWaxLayerControlReport
    {
        $n = $this->seq++;
        $rack = LostWaxCoatingRack::create([
            'rack_number' => $rackNum,
            'label' => 'Coating Rack '.str_pad((string) $rackNum, 2, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);

        return LostWaxLayerControlReport::create([
            'report_number' => 'LCR-20261216-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'rack_id' => $rack->id,
            'rack_label_snapshot' => $rack->label,
            'entry_date' => '2026-12-16',
            'status' => 'CONFIRMED',
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 20,
            'fitting_tanjek' => 1,
            'fitting_pcs' => 20,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->user->id,
            'confirmed_by' => $this->user->id,
            'confirmed_by_name_snapshot' => $this->user->name,
            'confirmed_at' => now(),
        ]);
    }

    private function addTreeToLcr(
        LostWaxLayerControlReport $report,
        string $stage = 'layer_6',
        bool $recordStageScan = true,
        bool $requireLayer7 = false,
        string $status = 'generated',
        bool $multiAllocation = false,
        int $qty = 20
    ): LostWaxTree {
        $n = $this->seq++;
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-26B-'.$n,
            'scheduled_date' => '2026-12-16',
            'status' => 'ISSUED',
            'created_by' => $this->user->id,
        ]);

        $plan1 = ProductionPlan::create([
            'po_number' => 'PO-26B-'.$n,
            'code' => 'P26B-'.$n,
            'item_code' => 'ITM-26B-'.$n,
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
            'barcode' => sprintf('26B000%04d', $n),
            'production_date' => '2026-12-16',
            'family_code' => '1',
            'quantity' => $qty,
            'status' => $status,
            'current_stage' => $stage,
            'require_layer_7' => $requireLayer7,
            'rack_id' => $report->rack_id,
        ]);

        if ($multiAllocation) {
            $plan2 = ProductionPlan::create([
                'po_number' => 'PO-26B-M-'.$n,
                'code' => 'P26B-M-'.$n,
                'item_code' => 'ITM-26B-M-'.$n,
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
                'allocated_qty' => (int) floor($qty / 2),
            ]);
            LostWaxTreeAllocation::create([
                'lost_wax_tree_id' => $tree->id,
                'lost_wax_print_order_line_id' => $line2->id,
                'allocated_qty' => $qty - (int) floor($qty / 2),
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
            'original_qty' => $qty,
            'total_defect_qty' => 0,
            'isi_qty' => $qty,
            'layer_1_qty' => $qty,
            'layer_1_at' => '2026-12-16 08:00:00',
        ]);

        if ($recordStageScan) {
            LostWaxScanEvent::create([
                'tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'stage' => $stage,
                'result' => 'success',
                'scanned_qty' => $qty,
                'scanned_at' => Carbon::parse('2026-12-16 10:00:00', 'Asia/Jakarta'),
                'operator_id' => $this->user->id,
            ]);
        }

        return $tree;
    }

    public function test_partial_lcr_5_of_30_and_25_of_30_can_be_claimed_sequentially(): void
    {
        // 1 & 2. LCR with 30 barcodes: 5 eligible (layer_6), 25 waiting coating (layer_5)
        $lcr = $this->makeLcr(21);
        $eligible5 = [];
        $waiting25 = [];

        for ($i = 0; $i < 5; $i++) {
            $eligible5[] = $this->addTreeToLcr($lcr, 'layer_6', true);
        }
        for ($i = 0; $i < 25; $i++) {
            $waiting25[] = $this->addTreeToLcr($lcr, 'layer_5', true);
        }

        $eval1 = $this->readinessService->evaluateReports([$lcr->id])[$lcr->id];
        $this->assertTrue($eval1['is_ready']);
        $this->assertFalse($eval1['is_fully_ready']);
        $this->assertSame(5, $eval1['status_counts'][LcrOvenReadinessService::STATUS_ELIGIBLE]);
        $this->assertSame(25, $eval1['status_counts'][LcrOvenReadinessService::STATUS_WAITING_COATING]);

        // Claim the 5 eligible barcodes into RFO-1
        $rfo1 = $this->ovenBatchService->confirmBatch(
            [$lcr->id],
            $this->user,
            '5 urgent',
            null,
            array_map(fn ($t) => $t->id, $eligible5)
        );

        $this->assertSame(5, $rfo1->total_tanjek);
        $this->assertSame(100, $rfo1->total_pcs);
        $this->assertSame(5, LostWaxOvenBatchTreeClaim::where('batch_id', $rfo1->id)->where('claim_status', 'ACTIVE')->count());

        // Now LCR has 0 eligible, 5 claimed, 25 waiting coating
        $eval2 = $this->readinessService->evaluateReports([$lcr->id])[$lcr->id];
        $this->assertFalse($eval2['is_ready']);
        $this->assertSame(5, $eval2['status_counts'][LcrOvenReadinessService::STATUS_CLAIMED]);
        $this->assertSame(25, $eval2['status_counts'][LcrOvenReadinessService::STATUS_WAITING_COATING]);

        // Later, remaining 25 complete layer_6 -> become ELIGIBLE and enter RFO-2
        foreach ($waiting25 as $t) {
            $t->update(['current_stage' => 'layer_6']);
            LostWaxScanEvent::create([
                'tree_id' => $t->id,
                'barcode' => $t->barcode,
                'stage' => 'layer_6',
                'result' => 'success',
                'scanned_qty' => 20,
                'scanned_at' => Carbon::parse('2026-12-16 12:00:00', 'Asia/Jakarta'),
                'operator_id' => $this->user->id,
            ]);
        }

        $eval3 = $this->readinessService->evaluateReports([$lcr->id])[$lcr->id];
        $this->assertTrue($eval3['is_ready']);
        $this->assertSame(25, $eval3['status_counts'][LcrOvenReadinessService::STATUS_ELIGIBLE]);

        $rfo2 = $this->ovenBatchService->confirmBatch(
            [$lcr->id],
            $this->user,
            '25 sisa',
            null,
            array_map(fn ($t) => $t->id, $waiting25)
        );
        $this->assertSame(25, $rfo2->total_tanjek);
        $this->assertSame(500, $rfo2->total_pcs);
        // LCR still retains all 30 original items
        $this->assertSame(30, LostWaxLayerControlReportItem::where('report_id', $lcr->id)->count());
    }

    public function test_mixed_statuses_layer7_released_reclaim_multi_alloc_and_historical_no_rfo(): void
    {
        // 3. Mixed statuses in 1 LCR + 4. require_layer_7 + 5. layer_6 not layer_7 + 6. oven success + 9. inactive + 15. historical no RFO
        $lcr = $this->makeLcr(22);

        $tElig = $this->addTreeToLcr($lcr, 'layer_6', true, false, 'generated', true, 24); // 10. multi-allocation
        $tL7Ok = $this->addTreeToLcr($lcr, 'layer_7', true, true); // 4. require_layer_7 = true & layer_7 done
        $tL6NeedL7 = $this->addTreeToLcr($lcr, 'layer_6', true, true); // 5. require_layer_7 = true, only layer_6 -> WAITING_COATING
        $tOven = $this->addTreeToLcr($lcr, 'oven', true, false); // 6 & 15. historical oven without RFO -> PAST_OVEN
        $tCancelled = $this->addTreeToLcr($lcr, 'layer_6', false, false, 'cancelled'); // 9. inactive -> EXCEPTION

        $eval = $this->readinessService->evaluateReports([$lcr->id])[$lcr->id];
        $this->assertTrue($eval['is_ready']);
        $this->assertSame(2, $eval['status_counts'][LcrOvenReadinessService::STATUS_ELIGIBLE]);
        $this->assertSame(1, $eval['status_counts'][LcrOvenReadinessService::STATUS_WAITING_COATING]);
        $this->assertSame(1, $eval['status_counts'][LcrOvenReadinessService::STATUS_PAST_OVEN]);
        $this->assertSame(1, $eval['status_counts'][LcrOvenReadinessService::STATUS_EXCEPTION]);

        // 11. Combine partial selection from LCR-1 + another LCR-2 into 1 RFO
        $lcr2 = $this->makeLcr(23);
        $tLcr2Elig = $this->addTreeToLcr($lcr2, 'layer_6', true, false, 'generated', false, 30);
        $tLcr2Wait = $this->addTreeToLcr($lcr2, 'layer_4', true, false);

        $preview = $this->actingAs($this->user)->post(route('lost-wax.oven-batches.preview'), [
            'lcr_ids' => [$lcr->id, $lcr2->id],
            'tree_ids' => [$tElig->id, $tLcr2Elig->id],
        ]);
        $preview->assertOk();
        $preview->assertSee('name="tree_ids[]" value="'.$tElig->id.'"', false);
        $preview->assertSee('name="tree_ids[]" value="'.$tLcr2Elig->id.'"', false);
        $preview->assertDontSee('name="tree_ids[]" value="'.$tL7Ok->id.'"', false);
        $preview->assertSee($tElig->printOrderLine->code);
        $preview->assertDontSee($tL7Ok->printOrderLine->code); // unselected eligible tree must NOT leak

        // 13. Duplicate tree_ids sent by browser are deduplicated cleanly; multi-allocation produces 2 items + 1 claim
        $batch = $this->ovenBatchService->confirmBatch(
            [$lcr->id, $lcr2->id],
            $this->user,
            'Partial multi-LCR',
            null,
            [$tElig->id, $tElig->id, $tLcr2Elig->id]
        );

        $this->assertSame(2, $batch->total_tanjek);
        $this->assertSame(54, $batch->total_pcs);
        $this->assertSame(2, LostWaxOvenBatchItem::where('batch_id', $batch->id)->where('lost_wax_tree_id', $tElig->id)->count());
        $this->assertSame(1, LostWaxOvenBatchTreeClaim::where('batch_id', $batch->id)->where('lost_wax_tree_id', $tElig->id)->where('claim_status', 'ACTIVE')->count());
        $this->assertSame(0, LostWaxOvenBatchTreeClaim::where('lost_wax_tree_id', $tOven->id)->count());

        // 7. Already claimed barcode cannot be selected again
        try {
            $this->ovenBatchService->confirmBatch([$lcr->id], $this->user, null, null, [$tElig->id]);
            $this->fail('Already claimed tree must be rejected');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('active claim', $e->getMessage());
        }

        // 12. Browser sending ineligible tree_ids (waiting coating / past oven / inactive) rejected
        foreach ([$tL6NeedL7, $tOven, $tCancelled, $tLcr2Wait] as $badTree) {
            try {
                $this->ovenBatchService->confirmBatch([$lcr->id, $lcr2->id], $this->user, null, null, [$badTree->id]);
                $this->fail("Ineligible tree {$badTree->barcode} must be rejected");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('tidak eligible', $e->getMessage());
            }
        }

        // 8. Cancel batch releases ACTIVE claim -> barcode becomes ELIGIBLE again and can enter new RFO
        $this->ovenBatchService->cancelBatch($batch, $this->user, 'Batal uji');
        $this->assertSame('RELEASED', LostWaxOvenBatchTreeClaim::where('batch_id', $batch->id)->where('lost_wax_tree_id', $tElig->id)->value('claim_status'));

        $batchNew = $this->ovenBatchService->confirmBatch([$lcr->id], $this->user, 'Reclaim after release', null, [$tElig->id]);
        $this->assertSame(1, LostWaxOvenBatchTreeClaim::where('batch_id', $batchNew->id)->where('lost_wax_tree_id', $tElig->id)->where('claim_status', 'ACTIVE')->count());
        $this->assertSame(2, LostWaxOvenBatchTreeClaim::where('lost_wax_tree_id', $tElig->id)->count());
    }

    public function test_pilih_barcode_and_blocking_table_display_item_names_and_fallback(): void
    {
        $lcrReady = $this->makeLcr(30);
        $treeA = $this->addTreeToLcr($lcrReady, 'layer_6', true, false, 'generated', false, 36);
        $treeB = $this->addTreeToLcr($lcrReady, 'layer_5', true, false, 'generated', false, 24);

        // Give distinct item_name_snapshot values vs missing fallback
        $lcrReady->items()->where('lost_wax_tree_id', $treeA->id)->update(['item_name_snapshot' => 'Flange SS304 PN16 DN100']);
        $lcrReady->items()->where('lost_wax_tree_id', $treeB->id)->update(['item_name_snapshot' => 'Elbow 90 2 Inch 316']);

        $lcrNotReady = $this->makeLcr(31);
        $treeBlocker = $this->addTreeToLcr($lcrNotReady, 'layer_5', true, false, 'generated', false, 18);
        $treeNoName = $this->addTreeToLcr($lcrNotReady, 'layer_4', true, false, 'generated', false, 12);
        $lcrNotReady->items()->where('lost_wax_tree_id', $treeBlocker->id)->update(['item_name_snapshot' => 'Tee Equal 1-1/2 Inch']);
        $lcrNotReady->items()->where('lost_wax_tree_id', $treeNoName->id)->update(['item_name_snapshot' => '-']);
        $treeNoName->printOrderLine()->update(['item_name' => '']);

        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();

        $res = $this->actingAs($this->user)->get(route('lost-wax.oven-batches.index'));
        $queryCount = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $res->assertOk();
        // Pilih Barcode displays item names
        $res->assertSee('Flange SS304 PN16 DN100');
        $res->assertSee('Elbow 90 2 Inch 316');
        // Daftar Barcode Penghambat displays Nama Item column + values + fallback
        $res->assertSee('<th class="px-3 py-2 text-left">Nama Item</th>', false);
        $res->assertSee('Tee Equal 1-1/2 Inch');
        $res->assertSee('Nama item tidak tersedia');
        // Partial checkbox still works
        $res->assertSee('name="tree_ids[]" value="'.$treeA->id.'"', false);
        // Bounded query count (no N+1)
        $this->assertLessThan(25, $queryCount);
    }
}
