<?php

namespace Tests\Feature\SandCasting;

use App\Models\DefectType;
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

class MobileQcDefectVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $qcUser;

    private User $ppicUser;

    private User $adminUser;

    private User $salesUser;

    private DefectType $keropos;

    private DefectType $retak;

    private DefectType $dimensi;

    private SandCastingStageExecutionService $executionService;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $permExec = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $permVis = Permission::firstOrCreate(['name' => 'access_production_visibility', 'guard_name' => 'web']);

        $roleQc = Role::firstOrCreate(['name' => 'qc', 'guard_name' => 'web']);
        $rolePpic = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $roleAdmin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $roleSales = Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']);

        $this->qcUser = User::factory()->create(['name' => 'QC Mobile']);
        $this->qcUser->assignRole($roleQc);
        $this->qcUser->givePermissionTo($permExec);

        $this->ppicUser = User::factory()->create(['name' => 'PPIC Mobile']);
        $this->ppicUser->assignRole($rolePpic);
        $this->ppicUser->givePermissionTo($permExec);

        $this->adminUser = User::factory()->create(['name' => 'Admin Mobile']);
        $this->adminUser->assignRole($roleAdmin);
        $this->adminUser->givePermissionTo($permExec);

        $this->salesUser = User::factory()->create(['name' => 'Sales Mobile']);
        $this->salesUser->assignRole($roleSales);
        $this->salesUser->givePermissionTo($permVis);

        $this->keropos = DefectType::firstOrCreate(['department' => 'netto', 'name' => 'KEROPOS'], ['is_active' => true]);
        $this->retak = DefectType::firstOrCreate(['department' => 'netto', 'name' => 'RETAK'], ['is_active' => true]);
        $this->dimensi = DefectType::firstOrCreate(['department' => 'netto', 'name' => 'TEBAL SEBELAH'], ['is_active' => true]);

        $this->executionService = app(SandCastingStageExecutionService::class);
    }

    private function createKtrAtStage(string $stage = 'netto', int $qtyGood = 100): array
    {
        $n = $this->seq++;
        $plan = ProductionPlan::create([
            'title' => 'PLAN QC MOBILE',
            'po_number' => 'PO-QCM-'.$n,
            'code' => 'QCM-CODE-'.$n,
            'item_code' => 'ITM-QCM-'.$n,
            'item_name' => 'Flange QC '.$n,
            'aisi' => '304',
            'size' => '2"',
            'customer' => 'Customer QC',
            'qty_planned' => $qtyGood,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.5,
            'product_scope' => 'FLANGE_STAINLESS',
        ]);

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => 'CO-QCM-'.$n,
            'scheduled_date' => '2026-12-17',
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
            'heat_number' => 'H-QCM-'.$n,
            'cast_date' => '2026-12-17',
            'recorded_by' => $this->ppicUser->id,
        ]);

        $ktrNumber = 'KTR-QCM-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        $line = SandCastingCastingResultLine::create([
            'sand_casting_casting_result_id' => $result->id,
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => $ktrNumber,
            'qty_good' => $qtyGood,
            'qty_reject' => 0,
            'current_stage' => $stage,
        ]);

        $exec = SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $line->id,
            'stage' => $stage,
            'checkpoint_code' => strtoupper($stage).'_DONE',
            'input_qty' => $qtyGood,
            'defect_qty' => 0,
            'good_qty' => $qtyGood,
            'status' => SandCastingStageExecution::STATUS_WAITING_DEFECT,
            'executed_at' => now(),
            'physical_done_at' => now(),
            'operator_id' => $this->ppicUser->id,
        ]);

        return [$line, $exec];
    }

    public function test_ppic_defect_appears_in_qc_feed_and_qc_can_partial_draft_and_confirm(): void
    {
        [$line, $exec] = $this->createKtrAtStage('netto', 100);

        // 1. PPIC records 5 PCS defect
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $exec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 5,
                'expected_current_defect_qty' => 0,
            ])
            ->assertOk();

        // Data immediately appears in QC mobile feed
        $feed = $this->actingAs($this->qcUser)
            ->getJson(route('sand-casting.qc-defects.mobile-feed'))
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $feed['summary']['waiting_qc_count']);
        $this->assertSame(5, $feed['summary']['waiting_qc_defect_pcs']);
        $this->assertSame($line->traveler_number, $feed['queue'][0]['traveler_number']);
        $this->assertSame($exec->id, $feed['queue'][0]['id']);
        $this->assertSame($exec->id, $feed['queue'][0]['execution_id']);

        // 3. Partial draft (2/5 PCS) keeps WAITING_QC
        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-save-draft', $exec), [
                'expected_defect_qty' => 5,
                'defects' => [
                    ['defect_type_id' => $this->keropos->id, 'qty' => 2],
                ],
                'idempotency_key' => 'draft-1',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', SandCastingStageExecution::STATUS_WAITING_QC)
            ->assertJsonPath('data.draft_qty', 2);

        // 4. Exceeding PPIC defect qty (6 > 5) is rejected (422)
        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-save-draft', $exec), [
                'expected_defect_qty' => 5,
                'defects' => [
                    ['defect_type_id' => $this->keropos->id, 'qty' => 6],
                ],
            ])
            ->assertStatus(422);

        // 5. Incomplete total (3 < 5) cannot be confirmed (422)
        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-verify', $exec), [
                'expected_defect_qty' => 5,
                'defects' => [
                    ['defect_type_id' => $this->keropos->id, 'qty' => 2],
                    ['defect_type_id' => $this->retak->id, 'qty' => 1],
                ],
            ])
            ->assertStatus(422);

        $ppicLogsBefore = SandCastingStageExecutionDefectLog::where('sand_casting_stage_execution_id', $exec->id)->count();

        // 2. Full classification (2 + 1 + 2 = 5 PCS) confirms execution
        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-verify', $exec), [
                'expected_defect_qty' => 5,
                'defects' => [
                    ['defect_type_id' => $this->keropos->id, 'qty' => 2],
                    ['defect_type_id' => $this->retak->id, 'qty' => 1],
                    ['defect_type_id' => $this->dimensi->id, 'qty' => 2],
                ],
                'idempotency_key' => 'verify-1',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', SandCastingStageExecution::STATUS_CONFIRMED)
            ->assertJsonPath('data.draft_qty', 5);

        // PPIC defect log history is untouched by QC verification
        $this->assertSame(
            $ppicLogsBefore,
            SandCastingStageExecutionDefectLog::where('sand_casting_stage_execution_id', $exec->id)->count()
        );
    }

    public function test_ppic_add_or_correct_qty_triggers_409_conflict_and_idempotency_prevents_duplicates(): void
    {
        [$line, $exec] = $this->createKtrAtStage('netto', 100);
        $this->executionService->recordDefectQty($exec, 5, $this->ppicUser->id);

        // 6. PPIC adds +2 PCS (5 -> 7) while QC still expects 5
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $exec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => 2,
                'expected_current_defect_qty' => 5,
            ])
            ->assertOk();

        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-verify', $exec), [
                'expected_defect_qty' => 5,
                'defects' => [
                    ['defect_type_id' => $this->keropos->id, 'qty' => 5],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('conflict', true)
            ->assertJsonPath('latest_defect_qty', 7);

        // 7. PPIC corrects -3 PCS (7 -> 4) while QC expects 7
        $this->actingAs($this->ppicUser)
            ->postJson(route('sand-casting.defects.mobile-submit', $exec), [
                'traveler_number' => $line->traveler_number,
                'stage' => 'netto',
                'adjustment_qty' => -3,
                'expected_current_defect_qty' => 7,
                'notes' => 'Koreksi fisik ulang',
            ])
            ->assertOk();

        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-verify', $exec), [
                'expected_defect_qty' => 7,
                'defects' => [
                    ['defect_type_id' => $this->keropos->id, 'qty' => 7],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('conflict', true)
            ->assertJsonPath('latest_defect_qty', 4);

        // 8. Synced submit with idempotency key + replay
        $payload = [
            'expected_defect_qty' => 4,
            'defects' => [
                ['defect_type_id' => $this->keropos->id, 'qty' => 4],
            ],
            'idempotency_key' => 'verify-idem-4',
        ];

        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-verify', $exec), $payload)
            ->assertOk()
            ->assertJsonPath('data.action', 'VERIFIED');

        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-verify', $exec), $payload)
            ->assertOk()
            ->assertJsonPath('data.action', 'IDEMPOTENT_REPLAY');

        $this->assertSame(1, $exec->fresh()->defects()->count());
    }

    public function test_same_ktr_multi_stage_and_different_ktrs_stay_isolated(): void
    {
        [$lineA, $execNettoA] = $this->createKtrAtStage('netto', 100);
        $execOdA = SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $lineA->id,
            'stage' => 'bubut_od',
            'checkpoint_code' => 'OD_DONE',
            'input_qty' => 97,
            'defect_qty' => 0,
            'good_qty' => 97,
            'status' => SandCastingStageExecution::STATUS_WAITING_DEFECT,
            'executed_at' => now(),
            'physical_done_at' => now(),
            'operator_id' => $this->ppicUser->id,
        ]);
        [$lineB, $execNettoB] = $this->createKtrAtStage('netto', 80);

        $this->executionService->recordDefectQty($execNettoA, 3, $this->ppicUser->id);
        $this->executionService->recordDefectQty($execOdA, 2, $this->ppicUser->id);
        $this->executionService->recordDefectQty($execNettoB, 4, $this->ppicUser->id);

        $odType = DefectType::firstOrCreate(['department' => 'bubut_od', 'name' => 'RUSAK BUBUT'], ['is_active' => true]);

        // Lookup KTR A returns both stages independently
        $lookupA = $this->actingAs($this->qcUser)
            ->getJson(route('sand-casting.qc-defects.lookup-ktr', $lineA->traveler_number))
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $lookupA['executions']);
        $this->assertSame($execNettoA->id, $lookupA['executions'][0]['id']);
        $this->assertSame($execNettoA->id, $lookupA['executions'][0]['execution_id']);
        $this->assertSame($execOdA->id, $lookupA['executions'][1]['id']);
        $this->assertSame($execOdA->id, $lookupA['executions'][1]['execution_id']);

        // Confirm only OD on KTR A; Netto on KTR A & Netto on KTR B stay WAITING_QC
        $this->actingAs($this->qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-verify', $execOdA), [
                'expected_defect_qty' => 2,
                'defects' => [['defect_type_id' => $odType->id, 'qty' => 2]],
            ])
            ->assertOk();

        $this->assertSame(SandCastingStageExecution::STATUS_CONFIRMED, $execOdA->fresh()->status);
        $this->assertSame(SandCastingStageExecution::STATUS_WAITING_QC, $execNettoA->fresh()->status);
        $this->assertSame(SandCastingStageExecution::STATUS_WAITING_QC, $execNettoB->fresh()->status);
    }

    public function test_rbac_restricts_mobile_qc_to_qc_and_admin_only(): void
    {
        [$line, $exec] = $this->createKtrAtStage('netto', 50);
        $this->executionService->recordDefectQty($exec, 2, $this->ppicUser->id);

        foreach ([$this->qcUser, $this->adminUser] as $allowed) {
            $this->actingAs($allowed)->get(route('sand-casting.qc-defects.mobile'))->assertOk();
            $this->actingAs($allowed)->getJson(route('sand-casting.qc-defects.mobile-feed'))->assertOk();
            $this->actingAs($allowed)->getJson(route('sand-casting.qc-defects.lookup-ktr', $line->traveler_number))->assertOk();
        }

        foreach ([$this->ppicUser, $this->salesUser] as $denied) {
            $this->actingAs($denied)->get(route('sand-casting.qc-defects.mobile'))->assertForbidden();
            $this->actingAs($denied)->getJson(route('sand-casting.qc-defects.mobile-feed'))->assertForbidden();
            $this->actingAs($denied)->getJson(route('sand-casting.qc-defects.lookup-ktr', $line->traveler_number))->assertForbidden();
            $this->actingAs($denied)->postJson(route('sand-casting.qc-defects.mobile-save-draft', $exec), [
                'defects' => [['defect_type_id' => $this->keropos->id, 'qty' => 1]],
            ])->assertForbidden();
            $this->actingAs($denied)->postJson(route('sand-casting.qc-defects.mobile-verify', $exec), [
                'defects' => [['defect_type_id' => $this->keropos->id, 'qty' => 2]],
            ])->assertForbidden();
        }

        // PPIC still retains mobile PPIC defect page access
        $this->actingAs($this->ppicUser)->get(route('sand-casting.defects.mobile'))->assertOk();
    }

    public function test_invalid_execution_id_is_rejected_and_mobile_ui_has_id_guard(): void
    {
        foreach (['undefined', '0', '999999999'] as $badId) {
            $this->actingAs($this->qcUser)
                ->postJson("/sand-casting/qc-defects/{$badId}/mobile-save-draft", [
                    'defects' => [['defect_type_id' => $this->keropos->id, 'qty' => 1]],
                ])
                ->assertNotFound();

            $this->actingAs($this->qcUser)
                ->postJson("/sand-casting/qc-defects/{$badId}/mobile-verify", [
                    'defects' => [['defect_type_id' => $this->keropos->id, 'qty' => 1]],
                ])
                ->assertNotFound();
        }

        $this->actingAs($this->qcUser)
            ->get(route('sand-casting.qc-defects.mobile'))
            ->assertOk()
            ->assertSee('function getExecId(item)', false)
            ->assertSee('if (!execId)', false);
    }
}
