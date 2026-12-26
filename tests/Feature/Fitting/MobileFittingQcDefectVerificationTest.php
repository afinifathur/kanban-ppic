<?php

namespace Tests\Feature\Fitting;

use App\Models\DefectType;
use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxKitir;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingDefectService;
use Carbon\Carbon;
use Database\Seeders\AuditorUserSeeder;
use Database\Seeders\FittingDefectTypesSeeder;
use Database\Seeders\FittingSpvUserSeeder;
use Database\Seeders\QcFittingUserSeeder;
use Database\Seeders\SalesVisibilityUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MobileFittingQcDefectVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $adminQcFitting;

    private User $ppicUser;

    private User $spvNetto;

    private User $auditor;

    private User $sales;

    private FittingDefectService $defectService;

    private static int $seq = 9900;

    protected function setUp(): void
    {
        parent::setUp();

        putenv('AUDITOR_INITIAL_PASSWORD=AudPass123!');
        putenv('SALES_INITIAL_PASSWORD=SalesPass123!');
        putenv('FITTING_SPV_INITIAL_PASSWORD=FitPass123!');

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'verify_fitting_qc', 'guard_name' => 'web']);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo([$permPlanning, $permExecution]);
        $ppicRole = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $ppicRole->givePermissionTo([$permPlanning, $permExecution]);

        (new FittingDefectTypesSeeder)->run();
        (new QcFittingUserSeeder)->run();
        (new FittingSpvUserSeeder)->run();
        (new AuditorUserSeeder)->run();
        (new SalesVisibilityUserSeeder)->run();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->adminUser = User::create([
            'name' => 'System Admin',
            'email' => 'sysadmin_mobqc@peroniks.com',
            'password' => Hash::make('password'),
        ]);
        $this->adminUser->assignRole('admin');

        $this->ppicUser = User::create([
            'name' => 'PPIC Fitting',
            'email' => 'ppic_mobqc@peroniks.com',
            'password' => Hash::make('password'),
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicUser->assignRole('ppic');

        $this->adminQcFitting = User::where('email', 'adminqcfitting@peroniks.com')->firstOrFail();
        $this->spvNetto = User::where('email', 'spvnettopf@peroniks.com')->firstOrFail();
        $this->auditor = User::where('email', 'auditor@peroniks.com')->firstOrFail();
        $this->sales = User::where('email', 'sales@peroniks.com')->firstOrFail();

        $this->defectService = app(FittingDefectService::class);
    }

    protected function tearDown(): void
    {
        foreach (['AUDITOR_INITIAL_PASSWORD', 'SALES_INITIAL_PASSWORD', 'FITTING_SPV_INITIAL_PASSWORD'] as $key) {
            putenv($key);
        }
        parent::tearDown();
    }

    private function createItemAndExecution(
        int $qty = 50,
        string $stage = FittingItem::STAGE_NETTO_PF,
        string $itemStatus = FittingItem::STATUS_ACTIVE,
        ?string $traveler = null
    ): array {
        $n = self::$seq++;
        $pfktr = $traveler ?? "PFKTR-MOB-{$n}";

        $plan = ProductionPlan::create([
            'code' => "CODE-MOB-{$n}",
            'title' => "Plan Mobile {$n}",
            'item_code' => "ITM-MOB-{$n}",
            'item_name' => 'Elbow 90 1" SS304',
            'aisi' => '304',
            'size' => '1"',
            'weight' => 0.4,
            'po_number' => "PO-MOB-{$n}",
            'po_quantity' => $qty,
            'qty_planned' => $qty,
            'qty_remaining' => $qty,
            'line_number' => 2,
            'customer' => 'PT Peroni Mobile QC',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'status' => 'active',
        ]);

        $castingResult = LostWaxCastingResult::create([
            'heat_number' => "H-MOB-{$n}",
            'cast_date' => Carbon::today()->toDateString(),
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Op',
            'total_trees' => 1,
            'total_pcs' => $qty,
            'status' => 'COMPLETED',
            'recorded_by' => $this->adminUser->id,
        ]);

        $kitir = LostWaxKitir::create([
            'lost_wax_casting_result_id' => $castingResult->id,
            'traveler_number' => $pfktr,
            'production_code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'tree_count' => 1,
            'quantity_pcs' => $qty,
            'issued_at' => Carbon::now(),
            'issued_by' => $this->adminUser->id,
        ]);

        $transfer = FittingTransfer::create([
            'transfer_number' => "TRF-MOB-{$n}",
            'transfer_date' => Carbon::today()->toDateString(),
            'transferred_by' => $this->adminUser->id,
            'total_kitirs' => 1,
            'total_pcs' => $qty,
            'total_weight_kg' => 20.0,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);

        $item = FittingItem::create([
            'fitting_transfer_id' => $transfer->id,
            'lost_wax_kitir_id' => $kitir->id,
            'active_kitir_id' => $itemStatus === FittingItem::STATUS_ACTIVE ? $kitir->id : null,
            'lost_wax_casting_result_id' => $castingResult->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => $pfktr,
            'production_code' => $plan->code,
            'heat_number' => $castingResult->heat_number,
            'item_name' => $plan->item_name,
            'aisi' => '304',
            'size' => '1"',
            'customer' => $plan->customer,
            'qty_transferred' => $qty,
            'weight_kg' => 20.0,
            'current_stage' => $stage,
            'status' => $itemStatus,
        ]);

        $exec = FittingStageExecution::create([
            'fitting_item_id' => $item->id,
            'stage' => $stage,
            'checkpoint_code' => "CP-{$stage}-{$n}",
            'input_qty' => $qty,
            'good_qty' => $qty,
            'defect_qty' => 0,
            'status' => FittingStageExecution::STATUS_WAITING_DEFECT,
            'operator_id' => $this->spvNetto->id,
            'executed_at' => Carbon::now(),
        ]);

        return [$item, $exec];
    }

    public function test_01_rbac_and_authorization(): void
    {
        [, $exec] = $this->createItemAndExecution();
        $this->defectService->recordDefectQty($exec, 5, $this->adminUser);
        $keropos = DefectType::where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)->where('name', 'KEROPOS')->firstOrFail();

        // Authorized: admin_qc_fitting & admin
        $this->actingAs($this->adminQcFitting)->get(route('fitting.qc-defects.mobile'))->assertOk();
        $this->actingAs($this->adminUser)->get(route('fitting.qc-defects.mobile'))->assertOk();
        $this->actingAs($this->adminQcFitting)->getJson(route('fitting.qc-defects.mobile-feed'))->assertOk();

        // Unauthorized: ppic, spv, auditor, sales
        foreach ([$this->ppicUser, $this->spvNetto, $this->auditor, $this->sales] as $unauth) {
            $this->actingAs($unauth)->get(route('fitting.qc-defects.mobile'))->assertForbidden();
            $this->actingAs($unauth)->getJson(route('fitting.qc-defects.mobile-feed'))->assertForbidden();
            $this->actingAs($unauth)->getJson(route('fitting.qc-defects.lookup-ktr', 'PFKTR-ANY'))->assertForbidden();
            $this->actingAs($unauth)->postJson(route('fitting.qc-defects.mobile-save-draft', $exec), [
                'defects' => [['defect_type_id' => $keropos->id, 'qty' => 1]],
            ])->assertForbidden();
            $this->actingAs($unauth)->postJson(route('fitting.qc-defects.mobile-verify', $exec), [
                'defects' => [['defect_type_id' => $keropos->id, 'qty' => 5]],
            ])->assertForbidden();
        }
    }

    public function test_02_feed_waiting_qc_and_confirmed_history_and_cancelled_item_exclusion(): void
    {
        [$activeItem, $waitingExec] = $this->createItemAndExecution(50, FittingItem::STAGE_NETTO_PF, FittingItem::STATUS_ACTIVE, 'PFKTR-WAIT-01');
        $this->defectService->recordDefectQty($waitingExec, 6, $this->adminUser);

        [, $confirmedExec] = $this->createItemAndExecution(40, FittingItem::STAGE_QC_PF, FittingItem::STATUS_ACTIVE, 'PFKTR-CONF-01');
        $this->defectService->recordDefectQty($confirmedExec, 4, $this->adminUser);
        $keropos = DefectType::where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)->where('name', 'KEROPOS')->firstOrFail();
        $this->defectService->verifyQcBreakdown($confirmedExec, [['defect_type_id' => $keropos->id, 'qty' => 4]], $this->adminQcFitting);

        [, $cancelledExec] = $this->createItemAndExecution(30, FittingItem::STAGE_NETTO_PF, FittingItem::STATUS_CANCELLED, 'PFKTR-CANC-01');
        $cancelledExec->update(['defect_qty' => 5, 'status' => FittingStageExecution::STATUS_WAITING_QC]);

        $res = $this->actingAs($this->adminQcFitting)
            ->getJson(route('fitting.qc-defects.mobile-feed'))
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $res['summary']['waiting_count']);
        $this->assertSame(6, $res['summary']['waiting_pcs']);
        $this->assertSame(1, $res['summary']['today_verified_count']);
        $this->assertCount(1, $res['queue']);
        $this->assertSame('PFKTR-WAIT-01', $res['queue'][0]['traveler_number']);
        $this->assertCount(1, $res['recent_confirmed']);
        $this->assertSame('PFKTR-CONF-01', $res['recent_confirmed'][0]['traveler_number']);

        // Lookup active vs cancelled
        $this->actingAs($this->adminQcFitting)
            ->getJson(route('fitting.qc-defects.lookup-ktr', $activeItem->traveler_number))
            ->assertOk()
            ->assertJsonPath('data.traveler_number', 'PFKTR-WAIT-01')
            ->assertJsonCount(1, 'data.executions');

        $this->actingAs($this->adminQcFitting)
            ->getJson(route('fitting.qc-defects.lookup-ktr', 'PFKTR-CANC-01'))
            ->assertNotFound();
    }

    public function test_03_mobile_uses_17_canonical_categories_and_rejects_alias_retired_and_sand_casting(): void
    {
        [, $exec] = $this->createItemAndExecution();
        $this->defectService->recordDefectQty($exec, 5, $this->adminUser);

        $viewRes = $this->actingAs($this->adminQcFitting)->get(route('fitting.qc-defects.mobile'))->assertOk();
        $defectTypesMap = $viewRes->viewData('defectTypesMap');
        $this->assertCount(17, $defectTypesMap[FittingItem::STAGE_NETTO_PF]);
        $this->assertSame(
            DefectType::FITTING_STANDARD_CATEGORIES,
            array_column($defectTypesMap[FittingItem::STAGE_NETTO_PF], 'name')
        );

        // No "Kembalikan ke PPIC" button on mobile
        $viewRes->assertDontSee('Kembalikan ke PPIC');

        // Alias rejected
        $alias = DefectType::firstOrCreate(
            ['department' => DefectType::FITTING_CANONICAL_DEPARTMENT, 'name' => 'PUTUS'],
            ['is_active' => true]
        );
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.mobile-save-draft', $exec), [
            'defects' => [['defect_type_id' => $alias->id, 'qty' => 2]],
        ])->assertStatus(422);

        // Retired RUSAK VIEW rejected
        $retired = DefectType::firstOrCreate(
            ['department' => DefectType::FITTING_CANONICAL_DEPARTMENT, 'name' => 'RUSAK VIEW'],
            ['is_active' => false]
        );
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.mobile-verify', $exec), [
            'defects' => [['defect_type_id' => $retired->id, 'qty' => 5]],
        ])->assertStatus(422);

        // Sand Casting rejected
        $sc = DefectType::firstOrCreate(['department' => 'netto', 'name' => 'KEROPOS'], ['is_active' => true]);
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.mobile-verify', $exec), [
            'defects' => [['defect_type_id' => $sc->id, 'qty' => 5]],
        ])->assertStatus(422);
    }

    public function test_04_draft_partial_verify_exact_and_validation_boundaries(): void
    {
        [, $exec] = $this->createItemAndExecution();
        $this->defectService->recordDefectQty($exec, 5, $this->adminUser);
        $keropos = DefectType::where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)->where('name', 'KEROPOS')->firstOrFail();
        $bocor = DefectType::where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)->where('name', 'BOCOR')->firstOrFail();

        // Draft > defect_qty rejected
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.mobile-save-draft', $exec), [
            'defects' => [['defect_type_id' => $keropos->id, 'qty' => 6]],
        ])->assertStatus(422);

        // Partial draft succeeds and stays WAITING_QC
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.mobile-save-draft', $exec), [
            'defects' => [['defect_type_id' => $keropos->id, 'qty' => 2]],
        ])->assertOk()->assertJsonPath('data.draft_qty', 2)->assertJsonPath('data.status', FittingStageExecution::STATUS_WAITING_QC);

        // Verify < defect_qty rejected
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.mobile-verify', $exec), [
            'defects' => [['defect_type_id' => $keropos->id, 'qty' => 4]],
        ])->assertStatus(422);

        // Verify > defect_qty rejected
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.mobile-verify', $exec), [
            'defects' => [['defect_type_id' => $keropos->id, 'qty' => 6]],
        ])->assertStatus(422);

        // Verify exact match succeeds -> CONFIRMED
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.mobile-verify', $exec), [
            'defects' => [
                ['defect_type_id' => $keropos->id, 'qty' => 2],
                ['defect_type_id' => $bocor->id, 'qty' => 3],
            ],
        ])->assertOk()->assertJsonPath('data.status', FittingStageExecution::STATUS_CONFIRMED);

        // Reopen still works and logs audit trail
        $this->actingAs($this->adminQcFitting)->postJson(route('fitting.qc-defects.reopen', $exec), [
            'reason' => 'Koreksi dari mobile test',
        ])->assertOk()->assertJsonPath('data.status', FittingStageExecution::STATUS_REOPENED_FOR_CORRECTION);

        $this->assertGreaterThanOrEqual(2, $exec->defectLogs()->count());
    }

    public function test_05_concurrency_409_and_idempotency_replay_and_mismatch(): void
    {
        [, $exec] = $this->createItemAndExecution();
        $this->defectService->recordDefectQty($exec, 5, $this->adminUser);
        $keropos = DefectType::where('department', DefectType::FITTING_CANONICAL_DEPARTMENT)->where('name', 'KEROPOS')->firstOrFail();

        // Concurrency: PPIC adjusted defect_qty from 5 -> 7 while mobile expected 5
        $this->defectService->adjustDefectQty($exec, 2, $this->adminUser, 'Tambah 2 PCS');

        $this->actingAs($this->adminQcFitting)
            ->postJson(route('fitting.qc-defects.mobile-verify', $exec), [
                'expected_defect_qty' => 5,
                'defects' => [['defect_type_id' => $keropos->id, 'qty' => 5]],
            ], ['X-Idempotency-Key' => 'idem-conflict-1'])
            ->assertStatus(409)
            ->assertJsonPath('conflict', true)
            ->assertJsonPath('latest_defect_qty', 7)
            ->assertJsonPath('latest_status', FittingStageExecution::STATUS_WAITING_QC);

        // Idempotency replay with same key & same payload
        $payload = [
            'expected_defect_qty' => 7,
            'defects' => [['defect_type_id' => $keropos->id, 'qty' => 7]],
        ];

        $this->actingAs($this->adminQcFitting)
            ->postJson(route('fitting.qc-defects.mobile-verify', $exec), $payload, ['X-Idempotency-Key' => 'idem-ok-1'])
            ->assertOk()
            ->assertJsonPath('data.action', 'VERIFIED');

        $this->actingAs($this->adminQcFitting)
            ->postJson(route('fitting.qc-defects.mobile-verify', $exec), $payload, ['X-Idempotency-Key' => 'idem-ok-1'])
            ->assertOk()
            ->assertJsonPath('data.action', 'IDEMPOTENT_REPLAY');

        $this->assertSame(1, $exec->defects()->count());

        // Same key with different payload -> 422
        $this->actingAs($this->adminQcFitting)
            ->postJson(route('fitting.qc-defects.mobile-verify', $exec), [
                'expected_defect_qty' => 7,
                'defects' => [['defect_type_id' => $keropos->id, 'qty' => 6]],
            ], ['X-Idempotency-Key' => 'idem-ok-1'])
            ->assertStatus(422);
    }
}
