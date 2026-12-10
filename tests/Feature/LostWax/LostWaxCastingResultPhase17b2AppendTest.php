<?php

namespace Tests\Feature\LostWax;

use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultCorrection;
use App\Models\LostWaxCastingResultLegacyMapping;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxKitir;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingTransferService;
use App\Services\LostWax\LostWaxAccountingReportService;
use App\Services\LostWax\LostWaxCastingResultService;
use App\Services\LostWax\LostWaxKitirResolverService;
use App\Services\LostWaxProductionReportService;
use Carbon\Carbon;
use Database\Seeders\LostWaxCastingResultCorrectionPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxCastingResultPhase17b2AppendTest extends TestCase
{
    use RefreshDatabase;

    protected User $designatedUser;

    protected User $nonDesignatedAdmin;

    protected LostWaxCastingResultService $castingResultService;

    protected static int $seq = 9800;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'access_production_visibility', 'guard_name' => 'web']);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->syncPermissions([$accessExecution, $accessPlanning]);
        Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web'])->syncPermissions([$accessPlanning, $accessExecution]);

        $this->designatedUser = User::factory()->create(['email' => 'adminppicpf@peroniks.com']);
        $this->designatedUser->assignRole('ppic');

        $this->nonDesignatedAdmin = User::factory()->create(['email' => 'admin_no_corr@peroniks.com']);
        $this->nonDesignatedAdmin->assignRole('admin');

        $this->seed(LostWaxCastingResultCorrectionPermissionSeeder::class);

        $this->castingResultService = app(LostWaxCastingResultService::class);
    }

    protected function restoreStrictSpatieGate(): void
    {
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
    }

    protected function createReadyTree(string $code, int $qty = 20, array $treeOverrides = [], bool $withScan = true): LostWaxTree
    {
        $seq = self::$seq++;

        $plan = ProductionPlan::create([
            'code' => $code,
            'customer' => 'CUST-'.$seq,
            'item_code' => 'ITEM-'.$seq,
            'item_name' => 'Item '.$code,
            'aisi' => 'CF8M',
            'size' => '2 Inch',
            'weight' => 1.50,
            'po_number' => 'PO-'.$seq,
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-'.$seq,
            'scheduled_date' => Carbon::today()->toDateString(),
            'status' => 'ISSUED',
            'created_by' => $this->designatedUser->id,
        ]);

        $line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 50,
            'execution_status' => 'COMPLETED',
        ]);

        $tree = LostWaxTree::create(array_merge([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $seq,
            'barcode' => 'LWT-17B2-'.$seq,
            'human_barcode' => 'LWT17B2'.$seq,
            'quantity' => $qty,
            'current_stage' => 'siap_cor',
            'status' => 'generated',
            'require_layer_7' => false,
            'production_date' => Carbon::today()->toDateString(),
            'family_code' => '1',
            'daily_sequence' => $seq,
        ], $treeOverrides));

        if ($withScan) {
            LostWaxScanEvent::create([
                'tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'stage' => 'siap_cor',
                'result' => 'success',
                'operator_id' => $this->designatedUser->id,
                'scanned_at' => Carbon::now()->subMinutes(5),
            ]);
        }

        return $tree->fresh();
    }

    public function test_authorized_user_can_append_eligible_tree_and_unauthorized_user_gets_403(): void
    {
        $this->restoreStrictSpatieGate();

        $t1 = $this->createReadyTree('CODE-AP-01', 20);
        $t2 = $this->createReadyTree('CODE-AP-02', 30);

        $cr = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-AP-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$t1->id],
        ], $this->designatedUser);

        // Unauthorized admin cannot append
        $this->actingAs($this->nonDesignatedAdmin)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$t2->id],
                'reason' => 'Unauthorized attempt',
            ])
            ->assertStatus(403);

        // Authorized user appends t2 (no Kitir exists yet)
        $resp = $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$t2->id],
                'reason' => 'Pohon tertinggal dari tuangan Heat H-AP-01',
                'idempotency_key' => 'append-key-001',
            ]);

        $resp->assertOk()->assertJson([
            'success' => true,
            'data' => [
                'id' => $cr->id,
                'total_trees' => 2,
                'total_pcs' => 50,
            ],
        ]);

        $this->assertDatabaseCount('lost_wax_casting_results', 1);
        $this->assertEquals('cor', $t2->fresh()->current_stage);
        $this->assertDatabaseHas('lost_wax_casting_result_corrections', [
            'action' => 'APPEND',
            'to_casting_result_id' => $cr->id,
            'lost_wax_tree_id' => $t2->id,
            'barcode' => $t2->barcode,
            'production_code' => 'CODE-AP-02',
            'quantity_pcs' => 30,
            'corrected_by' => $this->designatedUser->id,
        ]);

        // Future Kitir issuance includes both trees
        $kitirs = app(LostWaxKitirResolverService::class)->issueAllKitirs($cr->fresh(), $this->designatedUser);
        $this->assertCount(2, $kitirs);

        // Four Lost Wax pages remain HTTP 200 and consistent
        $this->actingAs($this->designatedUser)->get(route('lost-wax.casting-results.index'))->assertOk()->assertSee('H-AP-01');
        $this->actingAs($this->designatedUser)->get(route('lost-wax.production-status'))->assertOk();
        $this->actingAs($this->designatedUser)->get(route('lost-wax.report.production.index'))->assertOk();
        $this->actingAs($this->designatedUser)->get(route('lost-wax.report.accounting.index'))->assertOk();
    }

    public function test_append_rejects_pending_review_legacy_secondary_and_cancelled_targets(): void
    {
        $tPri = $this->createReadyTree('CODE-TGT-1', 20);
        $tSec = $this->createReadyTree('CODE-TGT-2', 20);
        $tPend = $this->createReadyTree('CODE-TGT-3', 20);
        $tCan = $this->createReadyTree('CODE-TGT-4', 20);
        $tCand = $this->createReadyTree('CODE-CAND-1', 15);

        $primary = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-TGT-PRI',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tPri->id],
        ], $this->designatedUser);

        $secondary = LostWaxCastingResult::create([
            'heat_number' => 'H-TGT-PRI',
            'active_heat_number' => null,
            'cast_date' => Carbon::today()->toDateString(),
            'total_trees' => 1,
            'total_pcs' => 20,
            'status' => 'COMPLETED',
            'recorded_by' => $this->designatedUser->id,
        ]);
        LostWaxCastingResultLegacyMapping::create([
            'secondary_casting_result_id' => $secondary->id,
            'primary_casting_result_id' => $primary->id,
            'normalized_heat_number' => 'H-TGT-PRI',
            'classification' => LostWaxCastingResultLegacyMapping::CLASSIFICATION_OPERATIONAL_SPLIT,
            'reason' => 'Secondary test',
            'resolution_status' => LostWaxCastingResultLegacyMapping::STATUS_APPROVED,
        ]);

        $pending = LostWaxCastingResult::create([
            'heat_number' => 'H-TGT-PND',
            'active_heat_number' => null,
            'cast_date' => Carbon::today()->toDateString(),
            'total_trees' => 1,
            'total_pcs' => 20,
            'status' => 'COMPLETED',
            'recorded_by' => $this->designatedUser->id,
        ]);
        LostWaxCastingResultLegacyMapping::create([
            'secondary_casting_result_id' => $pending->id,
            'primary_casting_result_id' => null,
            'normalized_heat_number' => 'H-TGT-PND',
            'classification' => LostWaxCastingResultLegacyMapping::CLASSIFICATION_OPERATIONAL_FURNACE_MISMATCH,
            'reason' => 'Pending test',
            'resolution_status' => LostWaxCastingResultLegacyMapping::STATUS_PENDING_REVIEW,
        ]);

        $cancelled = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-TGT-CAN',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tCan->id],
        ], $this->designatedUser);
        $this->castingResultService->cancelCastingResult($cancelled, $this->designatedUser, 'Cancelled test');

        foreach ([$secondary, $pending, $cancelled] as $target) {
            $this->actingAs($this->designatedUser)
                ->postJson(route('lost-wax.casting-results.append-trees', $target), [
                    'tree_ids' => [$tCand->id],
                    'reason' => 'Should fail',
                ])
                ->assertStatus(422);
        }

        $this->assertEquals('siap_cor', $tCand->fresh()->current_stage);
    }

    public function test_append_rejects_invalid_duplicate_and_already_cast_trees_atomically(): void
    {
        $tBase = $this->createReadyTree('CODE-ATM-1', 20);
        $tValid = $this->createReadyTree('CODE-ATM-2', 25);
        $tNotReady = $this->createReadyTree('CODE-ATM-3', 15, ['current_stage' => 'lapisan_7'], false);
        $tOtherCast = $this->createReadyTree('CODE-ATM-4', 10);

        $crMain = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-ATM-MAIN',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tBase->id],
        ], $this->designatedUser);

        $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-ATM-OTHER',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tOtherCast->id],
        ], $this->designatedUser);

        // 1. Duplicate tree_id in same request
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $crMain), [
                'tree_ids' => [$tValid->id, $tValid->id],
                'reason' => 'Duplicate test',
            ])
            ->assertStatus(422);

        // 2. Tree already in active Casting Result
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $crMain), [
                'tree_ids' => [$tOtherCast->id],
                'reason' => 'Already cast test',
            ])
            ->assertStatus(422);

        // 3. Multi-tree all-or-nothing rollback when one tree is invalid (tValid + tNotReady)
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $crMain), [
                'tree_ids' => [$tValid->id, $tNotReady->id],
                'reason' => 'Atomicity test',
            ])
            ->assertStatus(422);

        $this->assertEquals('siap_cor', $tValid->fresh()->current_stage);
        $this->assertEquals(1, $crMain->fresh()->total_trees);
        $this->assertDatabaseCount('lost_wax_casting_result_corrections', 0);
    }

    public function test_append_idempotency_returns_same_result_and_rejects_mismatched_payload(): void
    {
        $tBase = $this->createReadyTree('CODE-IDM-1', 20);
        $tAdd1 = $this->createReadyTree('CODE-IDM-2', 25);
        $tAdd2 = $this->createReadyTree('CODE-IDM-3', 30);

        $cr = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-IDM-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tBase->id],
        ], $this->designatedUser);

        $key = 'append-idm-uuid-001';

        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tAdd1->id],
                'reason' => 'Idempotency test',
                'idempotency_key' => $key,
            ])
            ->assertOk()
            ->assertJson(['data' => ['total_trees' => 2, 'total_pcs' => 45]]);

        // Retry with same key and same tree_ids -> returns same result without duplicating
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tAdd1->id],
                'reason' => 'Idempotency test',
                'idempotency_key' => $key,
            ])
            ->assertOk()
            ->assertJson(['data' => ['total_trees' => 2, 'total_pcs' => 45]]);

        $this->assertDatabaseCount('lost_wax_casting_result_corrections', 1);

        // Retry with same key but different tree_ids -> rejected 422
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tAdd2->id],
                'reason' => 'Idempotency mismatch',
                'idempotency_key' => $key,
            ])
            ->assertStatus(422);
    }

    public function test_append_enforces_pfktr_scan_netto_and_transfer_boundaries_and_syncs_printed_kitir(): void
    {
        $tNetto = $this->createReadyTree('CODE-LOCKED', 20);
        $tNettoAdd = $this->createReadyTree('CODE-LOCKED', 15);
        $tTrans = $this->createReadyTree('CODE-TRANS', 25);
        $tTransAdd = $this->createReadyTree('CODE-TRANS', 10);
        $tPrint = $this->createReadyTree('CODE-PRINT', 30);
        $tPrintAdd = $this->createReadyTree('CODE-PRINT', 12);

        $cr = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-BND-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tNetto->id, $tTrans->id, $tPrint->id],
        ], $this->designatedUser);

        $kitirResolver = app(LostWaxKitirResolverService::class);
        $kNetto = $kitirResolver->issueOrGetKitir($cr, 'CODE-LOCKED', $this->designatedUser);
        $kTrans = $kitirResolver->issueOrGetKitir($cr, 'CODE-TRANS', $this->designatedUser);
        $kPrint = $kitirResolver->issueOrGetKitir($cr, 'CODE-PRINT', $this->designatedUser);
        $kPrint = $kitirResolver->recordPrint($kPrint, $this->designatedUser);
        $originalPfktr = $kPrint->traveler_number;
        $originalPrintedAt = $kPrint->printed_at;

        $transferPerm = Permission::firstOrCreate([
            'name' => \App\Services\Fitting\FittingStageAuthorizationService::PERMISSION_TRANSFER,
            'guard_name' => 'web',
        ]);
        $this->designatedUser->givePermissionTo($transferPerm);

        $transferSvc = app(FittingTransferService::class);
        $transfer = $transferSvc->transferKitirs([$kNetto->id, $kTrans->id], $this->designatedUser, null, null, null, [$kNetto->id => 1, $kTrans->id => 1]);

        $fiNetto = FittingItem::where('lost_wax_kitir_id', $kNetto->id)->firstOrFail();
        $fiTrans = FittingItem::where('lost_wax_kitir_id', $kTrans->id)->firstOrFail();

        // Complete Scan Netto on CODE-LOCKED
        FittingStageExecution::create([
            'fitting_item_id' => $fiNetto->id,
            'stage' => FittingItem::STAGE_NETTO_PF,
            'checkpoint_code' => FittingStageExecution::CHECKPOINT_NETTO,
            'input_qty' => 20,
            'defect_qty' => 0,
            'good_qty' => 20,
            'status' => FittingStageExecution::STATUS_WAITING_DEFECT,
            'operator_id' => $this->designatedUser->id,
            'executed_at' => Carbon::now(),
            'physical_done_at' => Carbon::now(),
        ]);
        $fiNetto->update(['current_stage' => FittingItem::STAGE_KIMIA]);

        // 1. Append to CODE-LOCKED (Scan Netto completed) is rejected
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tNettoAdd->id],
                'reason' => 'Locked by Netto test',
            ])
            ->assertStatus(422);

        // 2. Append to CODE-TRANS (transferred, unscanned) is rejected until transfer cancelled
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tTransAdd->id],
                'reason' => 'Transferred test',
            ])
            ->assertStatus(422);

        // 3. Cancel transfer for CODE-TRANS, then append succeeds!
        $transferSvc->cancelTransferItem($fiTrans, $this->designatedUser, 'Batal transfer untuk append');
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tTransAdd->id],
                'reason' => 'Append after cancel transfer',
            ])
            ->assertOk();

        $this->assertEquals(2, $kTrans->fresh()->tree_count);
        $this->assertEquals(35, $kTrans->fresh()->quantity_pcs);

        // 4. Append to CODE-PRINT (issued & printed, untransferred) preserves PFKTR & print history, updates qty, sets needs_reprint=true
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tPrintAdd->id],
                'reason' => 'Append to printed Kitir',
            ])
            ->assertOk();

        $freshPrint = $kPrint->fresh();
        $this->assertEquals($originalPfktr, $freshPrint->traveler_number);
        $this->assertEquals(1, $freshPrint->print_count);
        $this->assertEquals($originalPrintedAt?->timestamp, $freshPrint->printed_at?->timestamp);
        $this->assertEquals(2, $freshPrint->tree_count);
        $this->assertEquals(42, $freshPrint->quantity_pcs);
        $this->assertTrue($freshPrint->needs_reprint);

        // Reprinting clears needs_reprint
        $reprinted = $kitirResolver->recordPrint($freshPrint, $this->designatedUser);
        $this->assertEquals(2, $reprinted->print_count);
        $this->assertFalse($reprinted->needs_reprint);

        // CODE-LOCKED Kitir and FittingItem remain untouched
        $this->assertEquals(1, $kNetto->fresh()->tree_count);
        $this->assertEquals(20, $kNetto->fresh()->quantity_pcs);
        $this->assertEquals(20, $fiNetto->fresh()->qty_transferred);
    }

    public function test_append_idempotency_is_order_independent_distinguishes_same_second_batches_and_rejects_target_mismatch(): void
    {
        $tBase = $this->createReadyTree('CODE-BID-1', 20);
        $tOtherCr = $this->createReadyTree('CODE-BID-2', 20);
        $tA = $this->createReadyTree('CODE-BID-3', 15);
        $tB = $this->createReadyTree('CODE-BID-4', 25);
        $tC = $this->createReadyTree('CODE-BID-5', 10);
        $tD = $this->createReadyTree('CODE-BID-6', 12);

        $cr1 = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-BID-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tBase->id],
        ], $this->designatedUser);

        $cr2 = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-BID-02',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tOtherCr->id],
        ], $this->designatedUser);

        // 1. Multi-tree [A, B] retried as [B, A] returns same result without adding rows
        $multiKey = 'append-multi-order-key';
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                'tree_ids' => [$tA->id, $tB->id],
                'reason' => 'Multi-tree append',
                'idempotency_key' => $multiKey,
            ])
            ->assertOk()
            ->assertJson(['data' => ['total_trees' => 3, 'total_pcs' => 60]]);

        $firstBatchRows = LostWaxCastingResultCorrection::where('to_casting_result_id', $cr1->id)
            ->whereIn('lost_wax_tree_id', [$tA->id, $tB->id])
            ->get();
        $this->assertCount(2, $firstBatchRows);
        $this->assertNotNull($firstBatchRows[0]->batch_id);
        $this->assertEquals($firstBatchRows[0]->batch_id, $firstBatchRows[1]->batch_id);

        // Retry with reversed order [B, A]
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                'tree_ids' => [$tB->id, $tA->id],
                'reason' => 'Multi-tree append',
                'idempotency_key' => $multiKey,
            ])
            ->assertOk()
            ->assertJson(['data' => ['total_trees' => 3, 'total_pcs' => 60]]);

        $this->assertDatabaseCount('lost_wax_casting_result_corrections', 2);

        // 2. Same key against a different target Casting Result is rejected (422)
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr2), [
                'tree_ids' => [$tA->id, $tB->id],
                'reason' => 'Target CR mismatch',
                'idempotency_key' => $multiKey,
            ])
            ->assertStatus(422);

        // 3. Two distinct batches by same user against same Casting Result in the exact same second
        $frozenNow = Carbon::now()->startOfSecond();
        Carbon::setTestNow($frozenNow);

        try {
            $batchKey1 = 'same-second-key-1';
            $batchKey2 = 'same-second-key-2';

            $this->actingAs($this->designatedUser)
                ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                    'tree_ids' => [$tC->id],
                    'reason' => 'Same second batch 1',
                    'idempotency_key' => $batchKey1,
                ])
                ->assertOk();

            $this->actingAs($this->designatedUser)
                ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                    'tree_ids' => [$tD->id],
                    'reason' => 'Same second batch 2',
                    'idempotency_key' => $batchKey2,
                ])
                ->assertOk();

            $corrC = LostWaxCastingResultCorrection::where('lost_wax_tree_id', $tC->id)->firstOrFail();
            $corrD = LostWaxCastingResultCorrection::where('lost_wax_tree_id', $tD->id)->firstOrFail();
            $this->assertEquals($frozenNow->timestamp, $corrC->corrected_at->timestamp);
            $this->assertEquals($frozenNow->timestamp, $corrD->corrected_at->timestamp);
            $this->assertNotEquals($corrC->batch_id, $corrD->batch_id);

            // Both retries remain independently valid!
            $this->actingAs($this->designatedUser)
                ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                    'tree_ids' => [$tC->id],
                    'reason' => 'Same second batch 1',
                    'idempotency_key' => $batchKey1,
                ])
                ->assertOk();

            $this->actingAs($this->designatedUser)
                ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                    'tree_ids' => [$tD->id],
                    'reason' => 'Same second batch 2',
                    'idempotency_key' => $batchKey2,
                ])
                ->assertOk();

            $this->assertDatabaseCount('lost_wax_casting_result_corrections', 4);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_append_validates_product_scope_zero_usable_quantity_empty_reason_and_eligibility(): void
    {
        $tBase = $this->createReadyTree('CODE-VAL-1', 20);
        $tStainless = $this->createReadyTree('CODE-VAL-SS', 25);
        $tZeroUsable = $this->createReadyTree('CODE-VAL-ZERO', 15);
        $tCancelled = $this->createReadyTree('CODE-VAL-CAN', 15, ['status' => 'cancelled']);
        $tNoScan = $this->createReadyTree('CODE-VAL-NOSCAN', 15, [], false);

        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tZeroUsable->id,
            'stage' => 'siap_cor',
            'defect_qty' => 15,
            'defect_reason' => 'Retak',
            'recorded_by' => $this->designatedUser->id,
            'occurred_at' => Carbon::now(),
        ]);

        $cr = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-VAL-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tBase->id],
        ], $this->designatedUser);

        // 1. Empty / whitespace reason rejected
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tStainless->id],
                'reason' => '   ',
            ])
            ->assertStatus(422);

        // 2. Zero usable quantity rejected
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tZeroUsable->id],
                'reason' => 'Zero usable qty test',
            ])
            ->assertStatus(422);

        // 3. Cancelled tree & missing siap_cor scan rejected
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tCancelled->id],
                'reason' => 'Cancelled tree test',
            ])
            ->assertStatus(422);

        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tNoScan->id],
                'reason' => 'Missing scan test',
            ])
            ->assertStatus(422);

        // 4. Product scope mismatch rejected
        $carbonPpic = User::factory()->create([
            'email' => 'ppic_carbon_append@peroniks.com',
            'product_scope' => 'FITTING_CARBON',
        ]);
        $carbonPpic->assignRole('ppic');
        $carbonPpic->givePermissionTo('correct_lost_wax_casting_results');

        $this->actingAs($carbonPpic)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$tStainless->id],
                'reason' => 'Scope mismatch test',
            ])
            ->assertStatus(422);
    }

    public function test_append_updates_numeric_values_consistently_across_casting_results_kitir_status_and_reports(): void
    {
        $seq = self::$seq++;
        $code = 'CODE-XP-'.$seq;
        $today = Carbon::today()->toDateString();

        $plan = ProductionPlan::create([
            'code' => $code,
            'customer' => 'CUST-XP',
            'item_code' => 'ITEM-XP',
            'item_name' => 'Cross Page Fitting',
            'aisi' => 'CF8M',
            'size' => '2 Inch',
            'weight' => 2.50,
            'po_number' => 'PO-XP-'.$seq,
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-XP-'.$seq,
            'scheduled_date' => $today,
            'status' => 'ISSUED',
            'created_by' => $this->designatedUser->id,
        ]);

        $line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 100,
            'execution_status' => 'COMPLETED',
        ]);

        $t1 = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $seq * 10 + 1,
            'barcode' => 'LWT-XP-'.($seq * 10 + 1),
            'human_barcode' => 'LWTXP'.($seq * 10 + 1),
            'quantity' => 20,
            'current_stage' => 'siap_cor',
            'status' => 'generated',
            'require_layer_7' => false,
            'production_date' => $today,
            'family_code' => '1',
            'daily_sequence' => $seq * 10 + 1,
        ]);

        $t2 = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $seq * 10 + 2,
            'barcode' => 'LWT-XP-'.($seq * 10 + 2),
            'human_barcode' => 'LWTXP'.($seq * 10 + 2),
            'quantity' => 30,
            'current_stage' => 'siap_cor',
            'status' => 'generated',
            'require_layer_7' => false,
            'production_date' => $today,
            'family_code' => '1',
            'daily_sequence' => $seq * 10 + 2,
        ]);

        foreach ([$t1, $t2] as $t) {
            LostWaxScanEvent::create([
                'tree_id' => $t->id,
                'barcode' => $t->barcode,
                'stage' => 'siap_cor',
                'result' => 'success',
                'operator_id' => $this->designatedUser->id,
                'scanned_at' => Carbon::now()->subMinutes(5),
            ]);
        }

        $cr = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-XP-'.$seq,
            'cast_date' => $today,
            'tree_ids' => [$t1->id],
        ], $this->designatedUser);

        $kitirResolver = app(LostWaxKitirResolverService::class);
        $kitir = $kitirResolver->issueOrGetKitir($cr, $code, $this->designatedUser);
        $kitir = $kitirResolver->recordPrint($kitir, $this->designatedUser);
        $this->assertFalse($kitir->needs_reprint);

        // Append t2 (30 PCS) -> total becomes 2 trees, 50 PCS
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr), [
                'tree_ids' => [$t2->id],
                'reason' => 'Cross-page consistency test',
            ])
            ->assertOk();

        // 1. Casting Results
        $crFresh = $cr->fresh('activeTrees');
        $this->assertEquals(2, $crFresh->total_trees);
        $this->assertEquals(50, $crFresh->total_pcs);
        $this->assertCount(2, $crFresh->activeTrees);

        // 2. Kitir
        $kitirFresh = $kitir->fresh();
        $this->assertEquals(2, $kitirFresh->tree_count);
        $this->assertEquals(50, $kitirFresh->quantity_pcs);
        $this->assertTrue($kitirFresh->needs_reprint);

        // Reprint route records print and clears needs_reprint
        $this->actingAs($this->designatedUser)
            ->get(route('lost-wax.casting-results.kitir.print', ['castingResult' => $cr->id, 'code' => $code]))
            ->assertOk();
        $this->assertFalse($kitir->fresh()->needs_reprint);
        $this->assertEquals(2, $kitir->fresh()->print_count);

        // 3. Production Status
        $statusResp = $this->actingAs($this->designatedUser)
            ->get(route('lost-wax.production-status', ['search' => $code, 'filter' => 'all']))
            ->assertOk();
        $statusRow = collect($statusResp->viewData('rows'))->firstWhere('code', $code);
        $this->assertNotNull($statusRow);
        $this->assertEquals(2, $statusRow['tree_count']);
        $this->assertEquals(50, $statusRow['cor_qty']);

        // 4. Production Report
        $prodDataset = app(LostWaxProductionReportService::class)->getProductionDataset([
            'date_from' => $today,
            'date_to' => $today,
            'stage' => 'cor',
            'search' => $code,
        ]);
        $prodRow = collect($prodDataset['items'])->firstWhere('production_code', $code);
        $this->assertNotNull($prodRow);
        $this->assertEquals(2, $prodRow['barcode_count']);
        $this->assertEquals(50, $prodRow['qty_processed']);

        // 5. Accounting Report
        $accDataset = app(LostWaxAccountingReportService::class)->getAccountingReportData([
            'date_from' => $today,
            'date_to' => Carbon::today()->addDay()->toDateString(),
        ], $this->designatedUser);
        $accRow = collect($accDataset['pergerakan'])->firstWhere('code', $code);
        $this->assertNotNull($accRow);
        $this->assertEquals(50, $accRow['stages']['cor']['hasil']);
        $this->assertEquals(0, $accRow['stages']['cor']['rusak']);
        $this->assertEquals(50, $accRow['stages']['cor']['output']);
        $this->assertEquals(125.0, $accRow['total_weight_kg']);
    }

    public function test_append_preserves_legacy_null_batch_id_compatibility_and_rejects_different_header_collision_without_partial_data(): void
    {
        $tBase1 = $this->createReadyTree('CODE-COL-1', 20);
        $tBase2 = $this->createReadyTree('CODE-COL-2', 20);
        $tAdd1 = $this->createReadyTree('CODE-COL-3', 15);
        $tAdd2 = $this->createReadyTree('CODE-COL-4', 25);

        $cr1 = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-COL-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tBase1->id],
        ], $this->designatedUser);

        $cr2 = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-COL-02',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tBase2->id],
        ], $this->designatedUser);

        // 1. Different-header collision: cr1 succeeds, cr2 with same key is rejected 422 with zero partial data
        $sharedKey = 'diff-header-key-001';
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                'tree_ids' => [$tAdd1->id],
                'reason' => 'First header append',
                'idempotency_key' => $sharedKey,
            ])
            ->assertOk();

        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr2), [
                'tree_ids' => [$tAdd2->id],
                'reason' => 'Second header collision',
                'idempotency_key' => $sharedKey,
            ])
            ->assertStatus(422);

        $this->assertEquals('siap_cor', $tAdd2->fresh()->current_stage);
        $this->assertEquals(1, $cr2->fresh()->total_trees);
        $this->assertEquals(20, $cr2->fresh()->total_pcs);
        $this->assertDatabaseCount('lost_wax_casting_result_corrections', 1);

        // 2. Historical correction row with batch_id = NULL remains compatible on replay and mismatch
        $legacyKey = 'legacy-null-batch-key';
        LostWaxCastingResultCorrection::create([
            'action' => LostWaxCastingResultCorrection::ACTION_APPEND,
            'batch_id' => null,
            'lost_wax_tree_id' => $tAdd1->id,
            'barcode' => $tAdd1->barcode,
            'from_casting_result_id' => null,
            'to_casting_result_id' => $cr1->id,
            'production_code' => 'CODE-COL-3',
            'quantity_pcs' => 15,
            'reason' => 'Legacy pre-batch_id row',
            'corrected_by' => $this->designatedUser->id,
            'corrected_at' => Carbon::now()->subDay(),
            'idempotency_key' => $legacyKey,
        ]);

        // Replay matching historical row succeeds
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                'tree_ids' => [$tAdd1->id],
                'reason' => 'Legacy pre-batch_id row',
                'idempotency_key' => $legacyKey,
            ])
            ->assertOk()
            ->assertJson(['data' => ['id' => $cr1->id, 'total_trees' => 2, 'total_pcs' => 35]]);

        // Mismatch against historical row is rejected 422
        $this->actingAs($this->designatedUser)
            ->postJson(route('lost-wax.casting-results.append-trees', $cr1), [
                'tree_ids' => [$tAdd2->id],
                'reason' => 'Legacy mismatch',
                'idempotency_key' => $legacyKey,
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('lost_wax_casting_result_corrections', 2);
    }
}
