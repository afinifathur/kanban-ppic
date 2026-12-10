<?php

namespace Tests\Feature\LostWax;

use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultLegacyMapping;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxKitir;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LostWaxCastingResultService;
use App\Services\LostWax\LostWaxKitirResolverService;
use Carbon\Carbon;
use Database\Seeders\LostWaxCastingResultCorrectionPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxCastingResultPhase17b1WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected User $designatedPpicUser;

    protected User $nonDesignatedAdmin;

    protected User $nonDesignatedPpic;

    protected User $unauthorizedSales;

    protected LostWaxCastingResultService $castingResultService;

    protected static int $seq = 9700;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->syncPermissions([$accessExecution, $accessPlanning]);
        Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web'])->syncPermissions([$accessPlanning, $accessExecution]);
        Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']);

        $this->designatedPpicUser = User::factory()->create(['email' => 'adminppicpf@peroniks.com']);
        $this->designatedPpicUser->assignRole('ppic');

        $this->nonDesignatedAdmin = User::factory()->create(['email' => 'other_admin@peroniks.com']);
        $this->nonDesignatedAdmin->assignRole('admin');

        $this->nonDesignatedPpic = User::factory()->create(['email' => 'other_ppic@peroniks.com']);
        $this->nonDesignatedPpic->assignRole('ppic');

        $this->unauthorizedSales = User::factory()->create(['email' => 'sales_17b1@peroniks.com']);
        $this->unauthorizedSales->assignRole('sales');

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

    protected function createReadyTree(string $code, int $qty = 20): LostWaxTree
    {
        $seq = self::$seq++;

        $plan = ProductionPlan::create([
            'code' => $code,
            'customer' => 'CUST-17B1-'.$seq,
            'item_code' => 'ITEM-17B1-'.$seq,
            'item_name' => 'Item '.$code,
            'aisi' => 'CF8M',
            'size' => '2 Inch',
            'weight' => 1.50,
            'po_number' => 'PO-17B1-'.$seq,
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-17B1-'.$seq,
            'scheduled_date' => Carbon::today()->toDateString(),
            'status' => 'ISSUED',
            'created_by' => $this->designatedPpicUser->id,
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

        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $seq,
            'barcode' => 'LWT-17B1-'.$seq,
            'human_barcode' => 'LWT17B1'.$seq,
            'quantity' => $qty,
            'current_stage' => 'siap_cor',
            'status' => 'generated',
            'require_layer_7' => false,
            'production_date' => Carbon::today()->toDateString(),
            'family_code' => '1',
            'daily_sequence' => $seq,
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'siap_cor',
            'result' => 'success',
            'operator_id' => $this->designatedPpicUser->id,
            'scanned_at' => Carbon::now()->subMinutes(5),
        ]);

        return $tree->fresh();
    }

    public function test_authorized_user_can_access_workspace_and_unauthorized_users_receive_403(): void
    {
        $this->restoreStrictSpatieGate();

        $tree = $this->createReadyTree('CODE-AUTH-01');
        $cr = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-AUTH-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tree->id],
        ], $this->designatedPpicUser);

        $url = route('lost-wax.casting-results.correction-workspace', $cr);

        $this->actingAs($this->designatedPpicUser)->get($url)
            ->assertOk()
            ->assertSee('H-AUTH-01')
            ->assertSee('Coming in Phase 1.7B.3–1.7B.4');

        $this->actingAs($this->designatedPpicUser)->get(route('lost-wax.casting-results.index'))
            ->assertOk()
            ->assertSee($url);

        $this->actingAs($this->nonDesignatedAdmin)->get($url)->assertStatus(403);
        $this->actingAs($this->nonDesignatedPpic)->get($url)->assertStatus(403);
        $this->actingAs($this->unauthorizedSales)->get($url)->assertStatus(403);

        $this->actingAs($this->nonDesignatedAdmin)->get(route('lost-wax.casting-results.index'))
            ->assertOk()
            ->assertDontSee($url);
    }

    public function test_pending_review_and_legacy_primary_secondary_badges_display_correctly(): void
    {
        $tPri = $this->createReadyTree('CODE-PRI-01');
        $tSec = $this->createReadyTree('CODE-SEC-01');
        $tPend = $this->createReadyTree('CODE-PND-01');

        $primary = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-LEG-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tPri->id],
        ], $this->designatedPpicUser);

        $secondary = LostWaxCastingResult::create([
            'heat_number' => 'H-LEG-01',
            'active_heat_number' => null,
            'cast_date' => Carbon::today()->toDateString(),
            'total_trees' => 1,
            'total_pcs' => 20,
            'status' => 'COMPLETED',
            'recorded_by' => $this->designatedPpicUser->id,
        ]);

        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $secondary->id,
            'lost_wax_tree_id' => $tSec->id,
            'active_tree_id' => $tSec->id,
            'barcode' => $tSec->barcode,
            'production_code' => 'CODE-SEC-01',
            'quantity_pcs' => 20,
            'gross_pcs' => 20,
            'defect_pcs' => 0,
            'status' => LostWaxCastingResultTree::STATUS_ACTIVE,
        ]);

        LostWaxCastingResultLegacyMapping::create([
            'secondary_casting_result_id' => $secondary->id,
            'primary_casting_result_id' => $primary->id,
            'normalized_heat_number' => 'H-LEG-01',
            'classification' => LostWaxCastingResultLegacyMapping::CLASSIFICATION_OPERATIONAL_SPLIT,
            'reason' => 'Approved split test',
            'resolution_status' => LostWaxCastingResultLegacyMapping::STATUS_APPROVED,
        ]);

        $pending = LostWaxCastingResult::create([
            'heat_number' => 'H-PEND-01',
            'active_heat_number' => null,
            'cast_date' => Carbon::today()->toDateString(),
            'total_trees' => 1,
            'total_pcs' => 20,
            'status' => 'COMPLETED',
            'recorded_by' => $this->designatedPpicUser->id,
        ]);

        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $pending->id,
            'lost_wax_tree_id' => $tPend->id,
            'active_tree_id' => $tPend->id,
            'barcode' => $tPend->barcode,
            'production_code' => 'CODE-PND-01',
            'quantity_pcs' => 20,
            'gross_pcs' => 20,
            'defect_pcs' => 0,
            'status' => LostWaxCastingResultTree::STATUS_ACTIVE,
        ]);

        LostWaxCastingResultLegacyMapping::create([
            'secondary_casting_result_id' => $pending->id,
            'primary_casting_result_id' => null,
            'normalized_heat_number' => 'H-PEND-01',
            'classification' => LostWaxCastingResultLegacyMapping::CLASSIFICATION_OPERATIONAL_FURNACE_MISMATCH,
            'reason' => 'Furnace mismatch test',
            'resolution_status' => LostWaxCastingResultLegacyMapping::STATUS_PENDING_REVIEW,
        ]);

        // Index displays all 3 badges without hiding secondary
        $this->actingAs($this->designatedPpicUser)
            ->get(route('lost-wax.casting-results.index'))
            ->assertOk()
            ->assertSee('Legacy Primary')
            ->assertSee('Legacy Secondary')
            ->assertSee('PENDING_REVIEW');

        // Workspace views
        $this->actingAs($this->designatedPpicUser)
            ->get(route('lost-wax.casting-results.correction-workspace', $primary))
            ->assertOk()
            ->assertSee('Legacy Primary');

        $this->actingAs($this->designatedPpicUser)
            ->get(route('lost-wax.casting-results.correction-workspace', $secondary))
            ->assertOk()
            ->assertSee('Legacy Secondary');

        $this->actingAs($this->designatedPpicUser)
            ->get(route('lost-wax.casting-results.correction-workspace', $pending))
            ->assertOk()
            ->assertSee('PENDING_REVIEW')
            ->assertSee('diblokir');
    }

    public function test_mixed_pfktr_eligibilities_and_removed_tree_exclusion_display_accurately(): void
    {
        $tNetto = $this->createReadyTree('CODE-NETTO', 20);
        $tTrans = $this->createReadyTree('CODE-TRANS', 25);
        $tPrint = $this->createReadyTree('CODE-PRINT', 30);
        $tFree = $this->createReadyTree('CODE-FREE', 15);
        $tRem = $this->createReadyTree('CODE-REM', 10);

        $cr = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-MIX-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tNetto->id, $tTrans->id, $tPrint->id, $tFree->id, $tRem->id],
        ], $this->designatedPpicUser);

        // Mark tRem as REMOVED and keep header totals consistent (90 PCS)
        LostWaxCastingResultTree::where('lost_wax_casting_result_id', $cr->id)
            ->where('lost_wax_tree_id', $tRem->id)
            ->update([
                'status' => LostWaxCastingResultTree::STATUS_REMOVED,
                'active_tree_id' => null,
                'removed_at' => Carbon::now(),
                'removed_by' => $this->designatedPpicUser->id,
            ]);
        $cr->update(['total_trees' => 4, 'total_pcs' => 90]);

        $kitirResolver = app(LostWaxKitirResolverService::class);
        $kNetto = $kitirResolver->issueOrGetKitir($cr, 'CODE-NETTO', $this->designatedPpicUser);
        $kTrans = $kitirResolver->issueOrGetKitir($cr, 'CODE-TRANS', $this->designatedPpicUser);
        $kPrint = $kitirResolver->issueOrGetKitir($cr, 'CODE-PRINT', $this->designatedPpicUser);
        $kitirResolver->recordPrint($kPrint, $this->designatedPpicUser);

        $transfer = FittingTransfer::create([
            'transfer_number' => 'PFTRF-TEST-0001',
            'transfer_date' => Carbon::today()->toDateString(),
            'transferred_by' => $this->designatedPpicUser->id,
            'total_kitirs' => 2,
            'total_pcs' => 45,
            'total_weight_kg' => 67.5,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);

        $fiNetto = FittingItem::create([
            'fitting_transfer_id' => $transfer->id,
            'lost_wax_kitir_id' => $kNetto->id,
            'active_kitir_id' => $kNetto->id,
            'lost_wax_casting_result_id' => $cr->id,
            'traveler_number' => $kNetto->traveler_number,
            'heat_number' => $cr->heat_number,
            'cast_date' => $cr->cast_date,
            'production_code' => 'CODE-NETTO',
            'line_number' => 1,
            'tree_count' => 1,
            'qty_transferred' => 20,
            'current_stage' => FittingItem::STAGE_KIMIA,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);

        FittingStageExecution::create([
            'fitting_item_id' => $fiNetto->id,
            'stage' => FittingItem::STAGE_NETTO_PF,
            'checkpoint_code' => FittingStageExecution::CHECKPOINT_NETTO,
            'input_qty' => 20,
            'defect_qty' => 0,
            'good_qty' => 20,
            'status' => FittingStageExecution::STATUS_WAITING_DEFECT,
            'operator_id' => $this->designatedPpicUser->id,
            'executed_at' => Carbon::now(),
            'physical_done_at' => Carbon::now(),
        ]);

        FittingItem::create([
            'fitting_transfer_id' => $transfer->id,
            'lost_wax_kitir_id' => $kTrans->id,
            'active_kitir_id' => $kTrans->id,
            'lost_wax_casting_result_id' => $cr->id,
            'traveler_number' => $kTrans->traveler_number,
            'heat_number' => $cr->heat_number,
            'cast_date' => $cr->cast_date,
            'production_code' => 'CODE-TRANS',
            'line_number' => 1,
            'tree_count' => 1,
            'qty_transferred' => 25,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);

        $workspace = $this->castingResultService->getCorrectionWorkspaceData($cr);

        $this->assertEquals(4, $workspace['activeTreeCount']);
        $this->assertEquals(90, $workspace['activeTotalPcs']); // 20 + 25 + 30 + 15 = 90 (excludes 10 REMOVED)
        $this->assertEquals(1, $workspace['removedTreeCount']);

        $response = $this->actingAs($this->designatedPpicUser)
            ->get(route('lost-wax.casting-results.correction-workspace', $cr));

        $response->assertOk()
            ->assertSee('LOCKED — NETTO COMPLETED')
            ->assertSee('TRANSFERRED — CANCEL TRANSFER REQUIRED')
            ->assertSee('ISSUED / PRINTED — NOT TRANSFERRED')
            ->assertSee('NOT TRANSFERRED')
            ->assertSee('REMOVED');
    }

    public function test_daily_report_and_thermal_print_remain_compatible_with_active_trees(): void
    {
        $t1 = $this->createReadyTree('CODE-DR-01', 20);
        $cr = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-DR-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$t1->id],
        ], $this->designatedPpicUser);

        $this->actingAs($this->designatedPpicUser)
            ->get(route('lost-wax.casting-results.daily-report', ['date' => Carbon::today()->toDateString()]))
            ->assertOk()
            ->assertSee('H-DR-01')
            ->assertSee('CODE-DR-01');

        $this->actingAs($this->designatedPpicUser)
            ->get(route('lost-wax.casting-results.print-thermal', $cr))
            ->assertOk()
            ->assertSee('H-DR-01');
    }
}
