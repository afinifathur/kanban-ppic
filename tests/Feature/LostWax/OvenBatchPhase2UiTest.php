<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxOvenBatch;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\OvenBatchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OvenBatchPhase2UiTest extends TestCase
{
    use RefreshDatabase;

    private User $authorizedUser;

    private User $unauthorizedUser;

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

        $this->authorizedUser = User::factory()->create(['name' => 'Admin PPIC UI']);
        $this->authorizedUser->assignRole($adminRole);

        $this->unauthorizedUser = User::factory()->create(['name' => 'User Tanpa Akses']);
    }

    private function makeRack(int $num): LostWaxCoatingRack
    {
        return LostWaxCoatingRack::create([
            'rack_number' => $num,
            'label' => 'Coating Rack '.str_pad((string) $num, 2, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);
    }

    private function makePlan(string $code, ?string $scope = 'FITTING_STAINLESS'): ProductionPlan
    {
        $n = $this->seq++;

        return ProductionPlan::create([
            'po_number' => 'PO-OB2-'.$n,
            'code' => $code,
            'item_code' => 'ITEM-'.$n,
            'item_name' => 'Item '.$code,
            'aisi' => '304',
            'size' => '1"',
            'qty_planned' => 100,
            'qty_remaining' => 0,
            'line_number' => $n,
            'weight' => 1.0,
            'product_scope' => $scope,
        ]);
    }

    private function makeLine(ProductionPlan $plan): LostWaxPrintOrderLine
    {
        $n = $this->seq++;
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-OB2-'.$n,
            'scheduled_date' => '2026-12-14',
            'status' => 'ISSUED',
            'created_by' => $this->authorizedUser->id,
        ]);

        return LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 100,
        ]);
    }

    private function makeLcr(int $rackNum, string $entryDate = '2026-12-14', string $status = 'CONFIRMED'): LostWaxLayerControlReport
    {
        $n = $this->seq++;
        $rack = $this->makeRack($rackNum);

        return LostWaxLayerControlReport::create([
            'report_number' => 'LCR-'.str_replace('-', '', $entryDate).'-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'rack_id' => $rack->id,
            'rack_label_snapshot' => $rack->label,
            'entry_date' => $entryDate,
            'status' => $status,
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 20,
            'fitting_tanjek' => 1,
            'fitting_pcs' => 20,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->authorizedUser->id,
            'confirmed_by' => $this->authorizedUser->id,
            'confirmed_by_name_snapshot' => $this->authorizedUser->name,
            'confirmed_at' => now(),
        ]);
    }

    private function makeTreeForLcr(
        LostWaxLayerControlReport $report,
        ?LostWaxPrintOrderLine $line = null,
        array $overrides = []
    ): LostWaxTree {
        $n = $this->seq++;
        $tree = LostWaxTree::create(array_merge([
            'lost_wax_print_order_line_id' => $line?->id,
            'tree_number' => $n,
            'daily_sequence' => $n,
            'barcode' => sprintf('990000%04d', $n),
            'production_date' => '2026-12-14',
            'family_code' => $overrides['family_code'] ?? '1',
            'quantity' => $overrides['quantity'] ?? 20,
            'status' => $overrides['status'] ?? 'generated',
            'current_stage' => $overrides['current_stage'] ?? 'layer_6',
            'require_layer_7' => $overrides['require_layer_7'] ?? false,
            'rack_id' => $report->rack_id,
        ], $overrides));

        LostWaxLayerControlReportItem::create([
            'report_id' => $report->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'production_code_snapshot' => $line?->code ?? 'LEG-CODE',
            'item_name_snapshot' => $line?->item_name ?? 'Legacy Item',
            'aisi_snapshot' => '304',
            'size_snapshot' => '1"',
            'product_category' => 'FITTING',
            'original_qty' => $tree->quantity,
            'total_defect_qty' => 0,
            'isi_qty' => $tree->quantity,
            'layer_1_qty' => $tree->quantity,
            'layer_1_at' => '2026-12-14 08:00:00',
        ]);

        return $tree;
    }

    private function recordScan(LostWaxTree $tree, string $stage, string $at): void
    {
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => $stage,
            'result' => 'success',
            'scanned_qty' => $tree->quantity,
            'scanned_at' => Carbon::parse($at, 'Asia/Jakarta'),
            'operator_id' => $this->authorizedUser->id,
        ]);
    }

    public function test_index_displays_ready_not_ready_claimed_and_enforces_permission(): void
    {
        // Enforce strict Spatie permission check on Gate (TestCase::setUp() bypasses Gate::before by default)
        $gate = Gate::getFacadeRoot();
        $ref = new \ReflectionClass($gate);
        $prop = $ref->getProperty('beforeCallbacks');
        $prop->setAccessible(true);
        $prop->setValue($gate, [
            function ($user, $ability) {
                if (method_exists($user, 'hasPermissionTo')) {
                    try {
                        return $user->hasPermissionTo($ability) ? true : null;
                    } catch (\Throwable $e) {
                        return null;
                    }
                }

                return null;
            },
        ]);

        $this->actingAs($this->unauthorizedUser)
            ->get(route('lost-wax.oven-batches.index'))
            ->assertForbidden();

        $fitLine = $this->makeLine($this->makePlan('FIT-UI-1', 'FITTING_STAINLESS'));

        // 1. Ready LCR (with one cancelled tree excluded)
        $lcrReady = $this->makeLcr(101, '2026-12-13');
        $tReady = $this->makeTreeForLcr($lcrReady, $fitLine, ['quantity' => 30, 'current_stage' => 'layer_6']);
        $this->recordScan($tReady, 'layer_6', '2026-12-14 09:00:00');
        $this->makeTreeForLcr($lcrReady, $fitLine, ['quantity' => 15, 'status' => 'cancelled', 'current_stage' => 'layer_2']);

        // 2. Not Ready LCR (tree stuck at layer_3, 0 eligible)
        $lcrNotReady = $this->makeLcr(102, '2026-12-14');
        $tBlocker = $this->makeTreeForLcr($lcrNotReady, $fitLine, ['quantity' => 25, 'current_stage' => 'layer_3']);

        // 3. Claimed LCR
        $lcrClaimed = $this->makeLcr(103, '2026-12-12');
        $tClaimed = $this->makeTreeForLcr($lcrClaimed, $fitLine, ['quantity' => 20, 'current_stage' => 'layer_6']);
        $this->recordScan($tClaimed, 'layer_6', '2026-12-13 15:00:00');
        $claimedBatch = app(OvenBatchService::class)->confirmBatch([$lcrClaimed->id], $this->authorizedUser);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.oven-batches.index'));

        $response->assertOk();
        $response->assertSee($lcrReady->report_number);
        $response->assertSee('value="'.$lcrReady->id.'"', false);
        $response->assertSee($lcrNotReady->report_number);
        $response->assertSee('data-lcr-accordion="'.$lcrNotReady->id.'"', false);
        $response->assertDontSee('data-lcr-accordion="'.$lcrNotReady->id.'" open', false);
        $response->assertSee('Penghambat: 1 barcode');
        $response->assertSee($tBlocker->barcode);
        $response->assertSee('layer_3');
        $response->assertSee('Belum mencapai Layer 6');
        $response->assertDontSee($lcrClaimed->report_number);
        $response->assertDontSee('LCR SUDAH MASUK DOKUMEN AKTIF');
        $response->assertSee($claimedBatch->batch_number);
    }

    public function test_preview_combines_multiple_dates_categories_and_writes_no_database_records(): void
    {
        $fitLine1 = $this->makeLine($this->makePlan('FIT-P1', 'FITTING_STAINLESS'));
        $fitLine2 = $this->makeLine($this->makePlan('FIT-P2', 'FITTING_STAINLESS'));
        $flSsLine = $this->makeLine($this->makePlan('FLSS-P1', 'FLANGE_STAINLESS'));
        $flBesiLine = $this->makeLine($this->makePlan('FLBS-P1', 'FLANGE_BESI'));

        // LCR 1 (2026-12-12) - Fitting + multi-allocation same category
        $lcr1 = $this->makeLcr(201, '2026-12-12');
        $tMulti = $this->makeTreeForLcr($lcr1, $fitLine1, ['quantity' => 50, 'current_stage' => 'layer_6']);
        $this->recordScan($tMulti, 'layer_6', '2026-12-13 11:00:00');
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $tMulti->id,
            'lost_wax_print_order_line_id' => $fitLine1->id,
            'allocated_qty' => 30,
        ]);
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $tMulti->id,
            'lost_wax_print_order_line_id' => $fitLine2->id,
            'allocated_qty' => 20,
        ]);

        // LCR 2 (2026-12-14) - Flange SS + Flange Besi
        $lcr2 = $this->makeLcr(202, '2026-12-14');
        $tSs = $this->makeTreeForLcr($lcr2, $flSsLine, ['quantity' => 24, 'current_stage' => 'layer_6']);
        $this->recordScan($tSs, 'layer_6', '2026-12-14 14:00:00');
        $tBesi = $this->makeTreeForLcr($lcr2, $flBesiLine, ['quantity' => 12, 'current_stage' => 'layer_6']);
        $this->recordScan($tBesi, 'layer_6', '2026-12-14 14:30:00');

        $response = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.oven-batches.preview'), [
                'lcr_ids' => [$lcr1->id, $lcr2->id],
                'notes' => 'Catatan preview uji',
            ]);

        $response->assertOk();
        $response->assertSee($lcr1->report_number);
        $response->assertSee($lcr2->report_number);
        $response->assertSee('FIT-P1');
        $response->assertSee('FIT-P2');
        $response->assertSee('FLSS-P1');
        $response->assertSee('FLBS-P1');
        $response->assertSee('A. FITTING 304');
        $response->assertSee('B. FITTING 316');
        $response->assertSee('C. FLANGE 304');
        $response->assertSee('D. FLANGE 316');
        $response->assertSee('E. FLANGE BESI');
        $response->assertSee('Catatan preview uji');

        // Total tanjek = 3 (1 multi-alloc + 1 FL SS + 1 FL Besi), Total PCS = 50 + 24 + 12 = 86
        $this->assertDatabaseCount('lost_wax_oven_batches', 0);
        $this->assertDatabaseCount('lost_wax_oven_batch_reports', 0);
        $this->assertDatabaseCount('lost_wax_oven_batch_items', 0);
    }

    public function test_confirm_validation_idempotency_and_immutable_show_detail(): void
    {
        $fitLine = $this->makeLine($this->makePlan('FIT-C1', 'FITTING_STAINLESS'));

        $lcrReady = $this->makeLcr(301, '2026-12-14');
        $tReady = $this->makeTreeForLcr($lcrReady, $fitLine, ['quantity' => 40, 'current_stage' => 'layer_6']);
        $this->recordScan($tReady, 'layer_6', '2026-12-14 16:00:00');

        $lcrNotReady = $this->makeLcr(302, '2026-12-14');
        $this->makeTreeForLcr($lcrNotReady, $fitLine, ['quantity' => 20, 'current_stage' => 'layer_4']);

        // 1. Mixed ready + not-ready fails atomically
        $failResp = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.oven-batches.confirm'), [
                'lcr_ids' => [$lcrReady->id, $lcrNotReady->id],
                'notes' => 'Harus gagal',
                'idempotency_key' => 'ui-fail-key-1',
            ]);

        $failResp->assertRedirect(route('lost-wax.oven-batches.index'));
        $failResp->assertSessionHas('error');
        $this->assertDatabaseCount('lost_wax_oven_batches', 0);

        // 2. Confirm valid LCR with idempotency key
        $idemKey = 'ui-confirm-key-1';
        $okResp = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.oven-batches.confirm'), [
                'lcr_ids' => [$lcrReady->id],
                'notes' => 'Batch Oven Shift 1',
                'idempotency_key' => $idemKey,
            ]);

        $batch = LostWaxOvenBatch::first();
        $this->assertNotNull($batch);
        $okResp->assertRedirect(route('lost-wax.oven-batches.show', $batch));

        // 3. Double submit with same idempotency key does NOT create duplicate
        $dupResp = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.oven-batches.confirm'), [
                'lcr_ids' => [$lcrReady->id],
                'notes' => 'Batch Oven Shift 1',
                'idempotency_key' => $idemKey,
            ]);

        $dupResp->assertRedirect(route('lost-wax.oven-batches.show', $batch));
        $this->assertDatabaseCount('lost_wax_oven_batches', 1);

        // 4. Re-confirming already claimed LCR with NEW idempotency key is rejected
        $reclaimResp = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.oven-batches.confirm'), [
                'lcr_ids' => [$lcrReady->id],
                'notes' => 'Ulang',
                'idempotency_key' => 'ui-confirm-key-2',
            ]);

        $reclaimResp->assertRedirect(route('lost-wax.oven-batches.index'));
        $reclaimResp->assertSessionHas('error');
        $this->assertDatabaseCount('lost_wax_oven_batches', 1);

        // 5. Mutate operational tree after confirmation (defect + oven stage) -> show page remains immutable snapshot
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tReady->id,
            'stage' => 'layer_6',
            'defect_qty' => 10,
            'defect_reason' => 'Defect setelah batch',
            'recorded_by' => $this->authorizedUser->id,
        ]);
        $tReady->update(['current_stage' => 'oven', 'quantity' => 999]);

        $showResp = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.oven-batches.show', $batch));

        $showResp->assertOk();
        $showResp->assertSee($batch->batch_number);
        $showResp->assertSee('Batch Oven Shift 1');
        $showResp->assertSee('40');
        $showResp->assertDontSee('999');
    }
}
