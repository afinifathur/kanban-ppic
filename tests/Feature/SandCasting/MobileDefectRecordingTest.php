<?php

namespace Tests\Feature\SandCasting;

use App\Models\ProductionPlan;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingOrderLine;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\SandCastingStageExecutionDefectLog;
use App\Models\User;
use App\Services\SandCasting\SandCastingStageExecutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MobileDefectRecordingTest extends TestCase
{
    use RefreshDatabase;

    private User $ppicUser;

    private User $operatorUser;

    private SandCastingStageExecutionService $executionService;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $permExec = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $rolePpic = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $roleOperator = Role::firstOrCreate(['name' => 'operator', 'guard_name' => 'web']);

        $this->ppicUser = User::factory()->create(['name' => 'PPIC Mobile Defect']);
        $this->ppicUser->assignRole($rolePpic);
        $this->ppicUser->givePermissionTo($permExec);

        $this->operatorUser = User::factory()->create(['name' => 'Operator Floor']);
        $this->operatorUser->assignRole($roleOperator);
        $this->operatorUser->givePermissionTo($permExec);

        $this->executionService = app(SandCastingStageExecutionService::class);
    }

    private function createKtrAtNettoDone(int $qtyGood = 100): array
    {
        $n = $this->seq++;

        $plan = ProductionPlan::create([
            'title' => 'PLAN MOBILE DEFECT',
            'po_number' => 'PO-MD-'.$n,
            'code' => 'MD-CODE-'.$n,
            'item_code' => 'ITM-MD-'.$n,
            'item_name' => 'Flange Mobile '.$n,
            'aisi' => '304',
            'size' => '2"',
            'customer' => 'Customer Mobile',
            'qty_planned' => $qtyGood,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.5,
            'product_scope' => 'FLANGE_STAINLESS',
        ]);

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => 'CO-MD-'.$n,
            'scheduled_date' => '2026-12-15',
            'status' => 'OPEN',
            'created_by' => $this->ppicUser->id,
        ]);

        $orderLine = SandCastingCastingOrderLine::create([
            'sand_casting_casting_order_id' => $order->id,
            'production_plan_id' => $plan->id,
            'qty_ordered' => $qtyGood,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'size' => $plan->size,
            'aisi' => $plan->aisi,
        ]);

        $result = SandCastingCastingResult::create([
            'heat_number' => 'H-MD-'.$n,
            'cast_date' => '2026-12-15',
            'furnace' => 'F1',
            'shift' => '1',
            'operator_name' => 'Op Cor',
            'recorded_by' => $this->ppicUser->id,
        ]);

        $line = SandCastingCastingResultLine::create([
            'sand_casting_casting_result_id' => $result->id,
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => sprintf('KTR-MD-%04d', $n),
            'qty_good' => $qtyGood,
            'qty_reject' => 0,
            'unit_weight_kg' => 1.50,
            'total_weight_kg' => $qtyGood * 1.50,
            'current_stage' => 'netto',
        ]);

        $nettoExec = $this->executionService->markPhysicalDone($line->traveler_number, 'netto', $this->operatorUser->id);

        return [$line->fresh(), $nettoExec->fresh()];
    }

    public function test_mobile_page_lookup_valid_not_found_and_403_authorization(): void
    {
        [$line, $nettoExec] = $this->createKtrAtNettoDone(100);

        // Desktop page includes authorized Mobile Defect Scanner link in new tab
        $this->actingAs($this->ppicUser)
            ->get(route('sand-casting.defects.index'))
            ->assertOk()
            ->assertSee('Mobile Defect Scanner')
            ->assertSee(route('sand-casting.defects.mobile'), false)
            ->assertSee('target="_blank"', false);

        // Authorized PPIC opens mobile page
        $this->actingAs($this->ppicUser)
            ->get(route('sand-casting.defects.mobile'))
            ->assertOk()
            ->assertSee('Input Defect Mobile');

        // 1. Lookup KTR valid
        $lookup = $this->actingAs($this->ppicUser)
            ->getJson(route('sand-casting.defects.lookup-ktr', $line->traveler_number));
        $lookup->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.traveler_number', $line->traveler_number)
            ->assertJsonPath('data.production_code', $line->productionPlan->code)
            ->assertJsonPath('data.qty_cor', 100)
            ->assertJsonPath('data.checkpoints.0.execution_id', $nettoExec->id)
            ->assertJsonPath('data.checkpoints.0.effective_input_qty', 100)
            ->assertJsonPath('data.checkpoints.0.defect_qty', 0);

        // 2. Lookup KTR not found
        $this->actingAs($this->ppicUser)
            ->getJson(route('sand-casting.defects.lookup-ktr', 'KTR-TIDAK-ADA'))
            ->assertStatus(404)
            ->assertJsonPath('success', false);

        // 3. Unauthorized operator receives 403 on page, lookup, and submit
        $this->actingAs($this->operatorUser)
            ->get(route('sand-casting.defects.mobile'))
            ->assertForbidden();

        $this->actingAs($this->operatorUser)
            ->getJson(route('sand-casting.defects.lookup-ktr', $line->traveler_number))
            ->assertForbidden();

        $this->actingAs($this->operatorUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 2,
                'expected_current_defect_qty' => 0,
            ])
            ->assertForbidden();
    }

    public function test_initial_add_subtract_zero_delta_validation_and_idempotency(): void
    {
        [$line, $nettoExec] = $this->createKtrAtNettoDone(100);

        // 4. Initial record 0 -> 5 + 12. Initial idempotency
        $initKey = 'init-uuid-001';
        $r1 = $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 5,
                'expected_current_defect_qty' => 0,
                'idempotency_key' => $initKey,
            ]);
        $r1->assertOk()
            ->assertJsonPath('data.action', 'INITIAL_RECORD')
            ->assertJsonPath('data.new_defect_qty', 5)
            ->assertJsonPath('data.effective_good_qty', 95);

        // Replay initial with same idempotency key does not fail or duplicate
        $r1Replay = $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 5,
                'expected_current_defect_qty' => 0,
                'idempotency_key' => $initKey,
            ]);
        $r1Replay->assertOk()
            ->assertJsonPath('data.action', 'IDEMPOTENT_REPLAY')
            ->assertJsonPath('data.new_defect_qty', 5);
        $this->assertSame(1, SandCastingStageExecutionDefectLog::where('sand_casting_stage_execution_id', $nettoExec->id)->count());

        // 5. Addition 5 -> 7 via delta +2 + 13. Adjustment idempotency
        $adjKey = 'adj-uuid-002';
        $r2 = $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 2,
                'expected_current_defect_qty' => 5,
                'idempotency_key' => $adjKey,
            ]);
        $r2->assertOk()
            ->assertJsonPath('data.action', 'ADJUST')
            ->assertJsonPath('data.delta_qty', 2)
            ->assertJsonPath('data.new_defect_qty', 7)
            ->assertJsonPath('data.effective_good_qty', 93);

        // Replay adjustment with same idempotency key
        $r2Replay = $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 2,
                'expected_current_defect_qty' => 5,
                'idempotency_key' => $adjKey,
            ]);
        $r2Replay->assertOk()
            ->assertJsonPath('data.action', 'IDEMPOTENT_REPLAY')
            ->assertJsonPath('data.new_defect_qty', 7);
        $this->assertSame(2, SandCastingStageExecutionDefectLog::where('sand_casting_stage_execution_id', $nettoExec->id)->count());

        // 7. Subtraction without reason rejected
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => -2,
                'expected_current_defect_qty' => 7,
                'notes' => '',
            ])
            ->assertStatus(422);

        // 6. Subtraction 7 -> 5 (or 5 -> 3): first 7 -> 5 with reason, then 5 -> 3 with reason
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => -2,
                'expected_current_defect_qty' => 7,
                'notes' => 'QC revisi 2 pcs masih layak',
            ])
            ->assertOk()
            ->assertJsonPath('data.new_defect_qty', 5)
            ->assertJsonPath('data.effective_good_qty', 95);

        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => -2,
                'expected_current_defect_qty' => 5,
                'notes' => 'Koreksi tambahan 2 pcs layak',
            ])
            ->assertOk()
            ->assertJsonPath('data.new_defect_qty', 3)
            ->assertJsonPath('data.effective_good_qty', 97);

        // 8. Zero delta creates no new log
        $logsBeforeZero = SandCastingStageExecutionDefectLog::where('sand_casting_stage_execution_id', $nettoExec->id)->count();
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 0,
                'expected_current_defect_qty' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('data.action', 'NO_CHANGE')
            ->assertJsonPath('data.no_change', true)
            ->assertJsonPath('data.new_defect_qty', 3);
        $this->assertSame($logsBeforeZero, SandCastingStageExecutionDefectLog::where('sand_casting_stage_execution_id', $nettoExec->id)->count());

        // 9. Total defect cannot be negative
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => -5,
                'expected_current_defect_qty' => 3,
                'notes' => 'Melebihi defect',
            ])
            ->assertStatus(422);

        // 10. Total defect cannot exceed effective input (100)
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 98,
                'expected_current_defect_qty' => 3,
            ])
            ->assertStatus(422);
    }

    public function test_optimistic_concurrency_mismatch_ktr_lock_and_upstream_downstream_isolation(): void
    {
        [$line, $nettoExec] = $this->createKtrAtNettoDone(20);
        [$otherLine] = $this->createKtrAtNettoDone(20);

        // Record Netto = 2
        $this->executionService->recordDefectQty($nettoExec, 2, $this->ppicUser->id);

        // 11. Optimistic concurrency conflict (409) when expected_current_defect_qty is stale
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 1,
                'expected_current_defect_qty' => 0,
            ])
            ->assertStatus(409)
            ->assertJsonPath('conflict', true);

        // 15. Validate KTR & stage match execution
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $otherLine->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 1,
                'expected_current_defect_qty' => 2,
            ])
            ->assertStatus(422);

        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'bubut_od',
                'adjustment_qty' => 1,
                'expected_current_defect_qty' => 2,
            ])
            ->assertStatus(422);

        // 16. Advance to bubut_od and record OD defect = 10 (effective input = 18)
        $odExec = $this->executionService->markPhysicalDone($line->traveler_number, 'bubut_od', $this->operatorUser->id);
        $this->executionService->recordDefectQty($odExec, 10, $this->ppicUser->id);

        // Now increase upstream Netto defect by +10 (total Netto = 12 => OD effective input becomes 8 < OD defect 10)
        // Must NOT auto-modify OD defect, and must return downstream warning
        $upstreamRes = $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 10,
                'expected_current_defect_qty' => 2,
            ]);
        $upstreamRes->assertOk()
            ->assertJsonPath('data.new_defect_qty', 12);
        $this->assertNotEmpty($upstreamRes->json('data.downstream_warnings'));
        $this->assertSame(10, (int) $odExec->fresh()->defect_qty);

        // 14. Quality lock when KTR completed (GUDANG_RECEIVE physical_done_at set)
        $line->current_stage = 'completed';
        $line->save();
        SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $line->id,
            'stage' => 'gudang_jadi',
            'checkpoint_code' => 'GUDANG_RECEIVE',
            'input_qty' => 0,
            'defect_qty' => 0,
            'good_qty' => 0,
            'status' => SandCastingStageExecution::STATUS_WAITING_DEFECT,
            'operator_id' => $this->operatorUser->id,
            'physical_done_at' => now(),
            'executed_at' => now(),
        ]);

        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $nettoExec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 1,
                'expected_current_defect_qty' => 12,
            ])
            ->assertStatus(422);
    }
}
