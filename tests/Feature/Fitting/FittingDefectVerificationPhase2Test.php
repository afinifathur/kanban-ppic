<?php

namespace Tests\Feature\Fitting;

use App\Models\DefectType;
use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Models\FittingStageExecutionDefect;
use App\Models\FittingTransfer;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingDefectService;
use App\Services\Fitting\FittingStageAuthorizationService;
use App\Services\Fitting\FittingStageExecutionService;
use Database\Seeders\FittingDefectTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FittingDefectVerificationPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected User $ppicFitting;

    protected User $adminQcFitting;

    protected User $systemAdmin;

    protected FittingStageExecutionService $scanService;

    protected FittingDefectService $defectService;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (FittingStageAuthorizationService::ALL_PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $ppicRole = Role::firstOrCreate(['name' => FittingStageAuthorizationService::ROLE_ADMIN_PPIC_FITTING, 'guard_name' => 'web']);
        $ppicRole->syncPermissions(FittingStageAuthorizationService::ADMIN_PPIC_FITTING_PERMISSIONS);

        $qcRole = Role::firstOrCreate(['name' => 'admin_qc_fitting', 'guard_name' => 'web']);
        $qcRole->syncPermissions([
            FittingStageAuthorizationService::PERMISSION_VERIFY_QC,
            FittingStageAuthorizationService::PERMISSION_ALL_KANBAN,
            FittingStageAuthorizationService::PERMISSION_VISIBILITY,
        ]);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions(FittingStageAuthorizationService::ALL_PERMISSIONS);

        $this->ppicFitting = User::factory()->create(['email' => FittingStageAuthorizationService::EMAIL_ADMIN_PPIC_PF]);
        $this->ppicFitting->assignRole($ppicRole);

        $this->adminQcFitting = User::factory()->create(['email' => 'qc_fitting_p2@peroniks.com']);
        $this->adminQcFitting->assignRole($qcRole);

        $this->systemAdmin = User::factory()->create(['email' => 'admin_fitting_p2@peroniks.com']);
        $this->systemAdmin->assignRole($adminRole);

        $this->scanService = app(FittingStageExecutionService::class);
        $this->defectService = app(FittingDefectService::class);
    }

    protected function createItemAndNettoExec(int $qty = 50, string $code = 'FIT-P2-01'): FittingStageExecution
    {
        $plan = ProductionPlan::create([
            'code' => $code,
            'title' => 'PHASE 2 PLAN',
            'item_code' => 'IC-P2',
            'item_name' => 'ELBOW P2',
            'qty_planned' => $qty,
            'qty_remaining' => 0,
            'po_number' => 'PO-P2',
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'status' => 'active',
        ]);
        $transfer = FittingTransfer::create([
            'transfer_number' => 'TRF-'.$code,
            'transfer_date' => '2026-12-24',
            'transferred_by' => $this->ppicFitting->id,
            'total_items' => 1,
            'total_pcs' => $qty,
            'total_weight_kg' => $qty,
        ]);
        $item = FittingItem::create([
            'origin_type' => FittingItem::ORIGIN_LOST_WAX_TRANSFER,
            'fitting_transfer_id' => $transfer->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => 'PFKTR-20261224-'.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'heat_number' => 'HN-'.$code,
            'production_code' => $code,
            'item_code' => 'IC-P2',
            'item_name' => 'ELBOW P2',
            'customer' => 'LOKAL',
            'line_number' => 1,
            'tree_count' => 1,
            'qty_transferred' => $qty,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => (float) $qty,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);

        return $this->scanService->scanStage($item->traveler_number, FittingItem::STAGE_NETTO_PF, $this->systemAdmin);
    }

    public function test_qc_dropdown_shows_only_17_canonical_categories_and_excludes_aliases_and_retired(): void
    {
        $legacyRusakView = DefectType::create(['department' => 'fitting', 'name' => 'RUSAK VIEW', 'is_active' => true]);
        $legacyPutus = DefectType::create(['department' => 'fitting', 'name' => 'PUTUS', 'is_active' => true]);
        $legacyRangkaianBocor = DefectType::create(['department' => 'fitting', 'name' => 'RANGKAIAN BOCOR', 'is_active' => true]);
        $legacyBocorTes = DefectType::create(['department' => 'fitting', 'name' => 'BOCOR TES', 'is_active' => true]);
        $legacyDratBlong = DefectType::create(['department' => 'fitting', 'name' => 'DRAT BLONG', 'is_active' => true]);

        (new FittingDefectTypesSeeder)->run();

        $resp = $this->actingAs($this->adminQcFitting)->get(route('fitting.qc-defects.index'));
        $resp->assertOk();

        $map = $resp->viewData('defectTypesMap');
        foreach (FittingItem::STAGES as $stage) {
            $names = array_column($map[$stage], 'name');
            $this->assertCount(17, $names);
            $this->assertSame(DefectType::FITTING_STANDARD_CATEGORIES, $names);
            $this->assertContains('PUTUS COR', $names);
            $this->assertContains('BOCOR', $names);
            $this->assertContains('RUSAK DRAT', $names);
            $this->assertNotContains('PUTUS', $names);
            $this->assertNotContains('RANGKAIAN BOCOR', $names);
            $this->assertNotContains('BOCOR TES', $names);
            $this->assertNotContains('DRAT BLONG', $names);
            $this->assertNotContains('RUSAK VIEW', $names);
        }

        // Legacy IDs preserved
        $this->assertDatabaseHas('defect_types', ['id' => $legacyRusakView->id, 'is_active' => false]);
        $this->assertDatabaseHas('defect_types', ['id' => $legacyPutus->id, 'name' => 'PUTUS']);
        $this->assertDatabaseHas('defect_types', ['id' => $legacyRangkaianBocor->id, 'name' => 'RANGKAIAN BOCOR']);
        $this->assertDatabaseHas('defect_types', ['id' => $legacyBocorTes->id, 'name' => 'BOCOR TES']);
        $this->assertDatabaseHas('defect_types', ['id' => $legacyDratBlong->id, 'name' => 'DRAT BLONG']);
    }

    public function test_backend_rejects_alias_and_inactive_categories_while_accepting_all_17_canonical(): void
    {
        $legacyRusakView = DefectType::create(['department' => 'fitting', 'name' => 'RUSAK VIEW', 'is_active' => true]);
        $legacyPutus = DefectType::create(['department' => 'fitting', 'name' => 'PUTUS', 'is_active' => true]);
        $legacyBocorTes = DefectType::create(['department' => 'fitting', 'name' => 'BOCOR TES', 'is_active' => true]);
        $scDefect = DefectType::create(['department' => 'netto', 'name' => 'KEROPOS', 'is_active' => true]);

        (new FittingDefectTypesSeeder)->run();

        $exec = $this->createItemAndNettoExec(50, 'FIT-P2-VAL');
        $this->defectService->recordDefectQty($exec, 17, $this->ppicFitting);

        // Reject alias IDs and retired inactive ID via HTTP verify & save-draft
        foreach ([$legacyPutus->id, $legacyBocorTes->id, $legacyRusakView->id, $scDefect->id] as $badId) {
            $this->actingAs($this->adminQcFitting)
                ->postJson(route('fitting.qc-defects.verify', $exec), [
                    'defects' => [['defect_type_id' => $badId, 'qty' => 17]],
                ])
                ->assertStatus(422);

            $this->actingAs($this->adminQcFitting)
                ->postJson(route('fitting.qc-defects.save-draft', $exec), [
                    'defects' => [['defect_type_id' => $badId, 'qty' => 17]],
                ])
                ->assertStatus(422);
        }

        // Accept all 17 canonical categories (1 PCS each = 17 PCS)
        $canonicalPayload = DefectType::fittingCanonicalActive()->get()
            ->map(fn ($dt) => ['defect_type_id' => $dt->id, 'qty' => 1])
            ->values()
            ->all();

        $this->actingAs($this->adminQcFitting)
            ->postJson(route('fitting.qc-defects.save-draft', $exec), ['defects' => $canonicalPayload])
            ->assertOk();

        $this->actingAs($this->adminQcFitting)
            ->postJson(route('fitting.qc-defects.verify', $exec), ['defects' => $canonicalPayload])
            ->assertOk();

        $this->assertSame(FittingStageExecution::STATUS_CONFIRMED, $exec->fresh()->status);
        $this->assertSame(17, (int) $exec->defects()->sum('qty'));

        // Reopen workflow remains intact while "Kembalikan ke PPIC" UI & endpoint are removed
        $this->actingAs($this->adminQcFitting)
            ->postJson(route('fitting.qc-defects.reopen', $exec), ['reason' => 'Uji reopen'])
            ->assertOk();
        $this->assertSame(FittingStageExecution::STATUS_REOPENED_FOR_CORRECTION, $exec->fresh()->status);

        $exec2 = $this->createItemAndNettoExec(20, 'FIT-P2-RET');
        $this->defectService->recordDefectQty($exec2, 4, $this->ppicFitting);

        $this->actingAs($this->adminQcFitting)
            ->get(route('fitting.qc-defects.index'))
            ->assertOk()
            ->assertDontSee('Kembalikan ke PPIC')
            ->assertDontSee('qcReturnModal');

        $this->assertFalse(\Illuminate\Support\Facades\Route::has('fitting.qc-defects.return'));
        $this->actingAs($this->adminQcFitting)
            ->postJson("/fitting/qc-defects/{$exec2->id}/return", ['reason' => 'Koreksi PPIC'])
            ->assertNotFound();
        $this->assertSame(FittingStageExecution::STATUS_WAITING_QC, $exec2->fresh()->status);
    }

    public function test_historical_non_canonical_defect_remains_readable_on_qc_page(): void
    {
        $legacyRusakView = DefectType::create(['department' => 'fitting', 'name' => 'RUSAK VIEW', 'is_active' => true]);
        (new FittingDefectTypesSeeder)->run();

        $exec = $this->createItemAndNettoExec(20, 'FIT-P2-HIST');
        $this->defectService->recordDefectQty($exec, 3, $this->ppicFitting);

        FittingStageExecutionDefect::create([
            'fitting_stage_execution_id' => $exec->id,
            'defect_type_id' => $legacyRusakView->id,
            'qty' => 3,
        ]);
        $exec->update(['status' => FittingStageExecution::STATUS_CONFIRMED, 'qc_verified_at' => now(), 'qc_verified_by' => $this->adminQcFitting->id]);

        $resp = $this->actingAs($this->adminQcFitting)->get(route('fitting.qc-defects.index', ['mode' => 'confirmed']));
        $resp->assertOk()->assertSee('RUSAK VIEW:');
    }
}
