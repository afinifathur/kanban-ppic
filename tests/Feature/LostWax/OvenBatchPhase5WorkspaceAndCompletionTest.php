<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\OvenBatchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OvenBatchPhase5WorkspaceAndCompletionTest extends TestCase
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

        $this->user = User::factory()->create(['name' => 'Admin PPIC P5']);
        $this->user->assignRole($adminRole);
    }

    private function makeRack(int $num): LostWaxCoatingRack
    {
        return LostWaxCoatingRack::create([
            'rack_number' => $num,
            'label' => 'Coating Rack '.str_pad((string) $num, 2, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);
    }

    private function makeLine(): LostWaxPrintOrderLine
    {
        $n = $this->seq++;
        $plan = ProductionPlan::create([
            'po_number' => 'PO-P5-'.$n,
            'code' => 'FIT-P5-'.$n,
            'item_code' => 'ITEM-P5-'.$n,
            'item_name' => 'Item P5 '.$n,
            'aisi' => '304',
            'size' => '1"',
            'qty_planned' => 200,
            'qty_remaining' => 0,
            'line_number' => $n,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-P5-'.$n,
            'scheduled_date' => '2026-12-15',
            'status' => 'ISSUED',
            'created_by' => $this->user->id,
        ]);

        return LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 200,
        ]);
    }

    private function makeLcrWithTrees(int $rackNum, int $treeCount): array
    {
        $n = $this->seq++;
        $rack = $this->makeRack($rackNum);
        $line = $this->makeLine();

        $lcr = LostWaxLayerControlReport::create([
            'report_number' => 'LCR-20261215-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'rack_id' => $rack->id,
            'rack_label_snapshot' => $rack->label,
            'entry_date' => '2026-12-15',
            'status' => 'CONFIRMED',
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => $treeCount,
            'total_pcs' => $treeCount * 10,
            'fitting_tanjek' => $treeCount,
            'fitting_pcs' => $treeCount * 10,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->user->id,
            'confirmed_by' => $this->user->id,
            'confirmed_by_name_snapshot' => $this->user->name,
            'confirmed_at' => now(),
        ]);

        $trees = [];
        for ($i = 0; $i < $treeCount; $i++) {
            $tSeq = $this->seq++;
            $tree = LostWaxTree::create([
                'lost_wax_print_order_line_id' => $line->id,
                'tree_number' => $tSeq,
                'daily_sequence' => $tSeq,
                'barcode' => sprintf('660000%04d', $tSeq),
                'production_date' => '2026-12-15',
                'family_code' => '1',
                'quantity' => 10,
                'status' => 'generated',
                'current_stage' => 'layer_6',
                'require_layer_7' => false,
                'rack_id' => $rack->id,
            ]);

            LostWaxLayerControlReportItem::create([
                'report_id' => $lcr->id,
                'lost_wax_tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'production_code_snapshot' => $line->code,
                'item_name_snapshot' => $line->item_name,
                'aisi_snapshot' => '304',
                'size_snapshot' => '1"',
                'product_category' => 'FITTING',
                'original_qty' => 10,
                'total_defect_qty' => 0,
                'isi_qty' => 10,
                'layer_1_qty' => 10,
                'layer_1_at' => '2026-12-15 08:00:00',
            ]);

            LostWaxScanEvent::create([
                'tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'stage' => 'layer_6',
                'result' => 'success',
                'scanned_qty' => 10,
                'scanned_at' => Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta'),
                'operator_id' => $this->user->id,
            ]);

            $trees[] = $tree;
        }

        return [$lcr, $trees];
    }

    private function recordOvenScan(LostWaxTree $tree, bool $voided = false, string $result = 'success'): LostWaxScanEvent
    {
        $ev = LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'oven',
            'result' => $result,
            'scanned_qty' => $tree->quantity,
            'scanned_at' => Carbon::parse('2026-12-15 14:00:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);

        if ($result === 'success' && ! $voided) {
            $tree->update(['current_stage' => 'oven']);
        }

        if ($voided) {
            LostWaxScanEventVoid::create([
                'scan_event_id' => $ev->id,
                'voided_by' => $this->user->id,
                'voided_at' => now(),
                'void_reason' => 'Void uji',
            ]);
        }

        return $ev;
    }

    public function test_oven_progress_0_39_40_duplicates_voids_outside_and_siap_cor(): void
    {
        [$lcr, $trees] = $this->makeLcrWithTrees(601, 40);
        [, $outsideTrees] = $this->makeLcrWithTrees(602, 2);

        $service = app(OvenBatchService::class);
        $batch = $service->confirmBatch([$lcr->id], $this->user);

        // 1. 0/40 -> CONFIRMED
        $map0 = $service->getBatchOvenProgressMap([$batch]);
        $this->assertSame(40, $map0[$batch->id]['total_barcodes']);
        $this->assertSame(0, $map0[$batch->id]['completed_barcodes']);
        $this->assertSame('CONFIRMED', $map0[$batch->id]['effective_status']);

        $this->actingAs($this->user)
            ->get(route('lost-wax.oven-batches.index', ['tab' => 'batches']))
            ->assertOk()
            ->assertSee('0 / 40')
            ->assertSee('CONFIRMED');

        // Outside barcode scanned -> must NOT affect batch progress
        $this->recordOvenScan($outsideTrees[0]);
        $this->recordOvenScan($outsideTrees[1]);

        // Voided scan on tree 0 -> must NOT count
        $this->recordOvenScan($trees[0], true);
        // Rejected scan on tree 1 -> must NOT count
        $this->recordOvenScan($trees[1], false, 'rejected');

        $mapAfterNoise = $service->getBatchOvenProgressMap([$batch]);
        $this->assertSame(0, $mapAfterNoise[$batch->id]['completed_barcodes']);

        // 2. Scan 39 trees (plus duplicate scan on tree 0) -> 39/40, CONFIRMED
        for ($i = 0; $i < 39; $i++) {
            $this->recordOvenScan($trees[$i]);
        }
        $this->recordOvenScan($trees[0]); // duplicate scan of same barcode

        $map39 = $service->getBatchOvenProgressMap([$batch]);
        $this->assertSame(39, $map39[$batch->id]['completed_barcodes']);
        $this->assertSame('CONFIRMED', $map39[$batch->id]['effective_status']);

        $this->actingAs($this->user)
            ->get(route('lost-wax.oven-batches.index', ['tab' => 'batches']))
            ->assertOk()
            ->assertSee('39 / 40');

        // 3. Scan 40th tree -> 40/40, COMPLETED
        $this->recordOvenScan($trees[39]);

        $map40 = $service->getBatchOvenProgressMap([$batch]);
        $this->assertSame(40, $map40[$batch->id]['completed_barcodes']);
        $this->assertSame('COMPLETED', $map40[$batch->id]['effective_status']);

        // 4. Scan Siap Cor on trees -> must NOT overwrite or remove oven history!
        foreach ($trees as $t) {
            LostWaxScanEvent::create([
                'tree_id' => $t->id,
                'barcode' => $t->barcode,
                'stage' => 'siap_cor',
                'result' => 'success',
                'scanned_qty' => $t->quantity,
                'scanned_at' => Carbon::parse('2026-12-15 16:00:00', 'Asia/Jakarta'),
                'operator_id' => $this->user->id,
            ]);
            $t->update(['current_stage' => 'siap_cor']);
        }

        // Reload page -> COMPLETED & 40/40 persists, detail & print still work
        $this->actingAs($this->user)
            ->get(route('lost-wax.oven-batches.index', ['tab' => 'batches']))
            ->assertOk()
            ->assertSee($batch->batch_number)
            ->assertSee('40 / 40')
            ->assertSee('COMPLETED')
            ->assertDontSee($lcr->report_number); // Claimed LCR is NOT in selection pool

        $this->actingAs($this->user)
            ->get(route('lost-wax.oven-batches.show', $batch))
            ->assertOk()
            ->assertSee('COMPLETED')
            ->assertSee('40 / 40');

        $this->actingAs($this->user)
            ->get(route('lost-wax.oven-batches.print', $batch))
            ->assertOk()
            ->assertSee($batch->batch_number);
    }
}
