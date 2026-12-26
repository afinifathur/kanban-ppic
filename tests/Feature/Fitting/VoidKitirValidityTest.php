<?php

namespace Tests\Feature\Fitting;

use App\Models\FittingItem;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxKitir;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingKanbanQueryService;
use App\Services\Fitting\FittingStageAuthorizationService;
use App\Services\LostWax\LostWaxCastingResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VoidKitirValidityTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    /** @var array<string, User> */
    protected array $spvByStage = [];

    protected ProductionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExec = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        foreach (FittingStageAuthorizationService::ALL_PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions(array_merge([$permPlanning, $permExec], FittingStageAuthorizationService::ALL_PERMISSIONS));

        $spvRole = Role::firstOrCreate(['name' => FittingStageAuthorizationService::ROLE_SPV_FITTING, 'guard_name' => 'web']);
        $spvRole->syncPermissions([FittingStageAuthorizationService::PERMISSION_EXECUTION]);

        $this->adminUser = User::factory()->create(['email' => 'admin_void_kitir@peroniks.com']);
        $this->adminUser->assignRole($adminRole);

        foreach (FittingItem::STAGES as $stage) {
            $spv = User::factory()->create([
                'email' => "spv_{$stage}_void@peroniks.com",
                'assigned_stage' => $stage,
            ]);
            $spv->assignRole($spvRole);
            $this->spvByStage[$stage] = $spv;
        }

        $this->plan = ProductionPlan::create([
            'code' => 'E238',
            'title' => 'BATCH E238',
            'item_code' => 'IC-E238',
            'item_name' => 'SS316 EQUAL TEE ISO4144 BSP 3/4"',
            'aisi' => '316',
            'size' => '3/4"',
            'weight' => 0.13,
            'po_number' => 'PO-E238',
            'po_quantity' => 144,
            'qty_planned' => 144,
            'qty_remaining' => 0,
            'line_number' => 1,
            'customer' => 'E01',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'active',
        ]);
    }

    public function test_void_kitir_cannot_be_printed_or_scanned_while_reused_tree_and_new_kitir_work_end_to_end(): void
    {
        // 1. Create tree at siap_cor -> cor in Casting Result #1 (Heat P405122605)
        $tree = LostWaxTree::create([
            'barcode' => '2281126038',
            'tree_number' => 1,
            'daily_sequence' => 1,
            'production_date' => '2026-12-10',
            'family_code' => '2',
            'require_layer_7' => false,
            'quantity' => 144,
            'current_stage' => 'cor',
            'status' => 'active',
            'created_by' => $this->adminUser->id,
        ]);

        $crVoid = LostWaxCastingResult::create([
            'heat_number' => 'P405122605',
            'active_heat_number' => 'P405122605',
            'cast_date' => '2026-12-10',
            'furnace' => '200',
            'shift' => '1',
            'operator_name' => 'OP',
            'total_trees' => 1,
            'total_pcs' => 144,
            'status' => 'COMPLETED',
            'recorded_by' => $this->adminUser->id,
        ]);

        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $crVoid->id,
            'lost_wax_tree_id' => $tree->id,
            'active_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'production_code' => 'E238',
            'customer' => 'E01',
            'item_name' => $this->plan->item_name,
            'quantity_pcs' => 144,
            'gross_pcs' => 144,
            'defect_pcs' => 0,
            'status' => 'ACTIVE',
        ]);

        $voidKitir = LostWaxKitir::create([
            'lost_wax_casting_result_id' => $crVoid->id,
            'traveler_number' => 'PFKTR-20261210-0010',
            'production_code' => 'E238',
            'customer' => 'E01',
            'item_name' => $this->plan->item_name,
            'tree_count' => 1,
            'quantity_pcs' => 144,
            'print_count' => 1,
            'issued_at' => now(),
            'printed_at' => now(),
            'issued_by' => $this->adminUser->id,
        ]);

        // 2. VOID Casting Result #1 -> tree returns to siap_cor, active_tree_id cleared
        app(LostWaxCastingResultService::class)->cancelCastingResult($crVoid, $this->adminUser, 'REVISI');
        $crVoid->refresh();
        $tree->refresh();
        $this->assertSame('CANCELLED', $crVoid->status);
        $this->assertSame('siap_cor', $tree->current_stage);
        $this->assertDatabaseHas('lost_wax_casting_result_trees', [
            'lost_wax_casting_result_id' => $crVoid->id,
            'lost_wax_tree_id' => $tree->id,
            'active_tree_id' => null,
        ]);

        // 3. VOID kitir CANNOT be printed via print() or printAll() and print_count does NOT change
        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', ['castingResult' => $crVoid, 'code' => 'E238']))
            ->assertRedirect(route('lost-wax.casting-results.show', $crVoid))
            ->assertSessionHasErrors('general');
        $this->assertSame(1, $voidKitir->fresh()->print_count);

        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.all', $crVoid))
            ->assertRedirect(route('lost-wax.casting-results.show', $crVoid))
            ->assertSessionHasErrors('general');
        $this->assertSame(1, $voidKitir->fresh()->print_count);

        // 4. Scan VOID PFKTR is rejected with explicit VOID message across netto_pf, kimia, marking, bubut_cnc_pf
        $expectedVoidMsg = 'KITIR [PFKTR-20261210-0010] berasal dari Hasil Cor Heat [P405122605] yang telah DIBATALKAN (VOID) dan tidak boleh digunakan. Gunakan kitir baru dari transaksi aktif.';

        foreach (['netto_pf', 'kimia', 'marking', 'bubut_cnc_pf'] as $stg) {
            $slug = str_replace('_', '-', $stg);
            $lookup = $this->actingAs($this->spvByStage[$stg])
                ->getJson(route('fitting.scan.pfktr', ['travelerNumber' => 'PFKTR-20261210-0010', 'stage' => $stg]));
            $lookup->assertOk()
                ->assertJsonPath('data.is_eligible_for_stage', false)
                ->assertJsonPath('data.ineligible_reason', $expectedVoidMsg);

            $execResp = $this->actingAs($this->spvByStage[$stg])
                ->postJson(route('fitting.scan.execute', $slug), ['traveler_number' => 'PFKTR-20261210-0010']);
            $execResp->assertStatus(422)
                ->assertJsonPath('message', $expectedVoidMsg);
        }

        // 5. Unknown non-VOID PFKTR retains existing not-found error message
        $this->actingAs($this->spvByStage['netto_pf'])
            ->getJson(route('fitting.scan.pfktr', ['travelerNumber' => 'PFKTR-99999999-9999', 'stage' => 'netto_pf']))
            ->assertNotFound();
        $this->actingAs($this->spvByStage['netto_pf'])
            ->postJson(route('fitting.scan.execute', 'netto-pf'), ['traveler_number' => 'PFKTR-99999999-9999'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Nomor Kitir [PFKTR-99999999-9999] tidak ditemukan pada antrean aktif Fitting Production.');

        // 6. Reuse same Tree in Casting Result #2 with new PFKTR-20261210-0014
        $tree->update(['current_stage' => 'cor']);
        $crActive = LostWaxCastingResult::create([
            'heat_number' => 'P405122605',
            'active_heat_number' => 'P405122605',
            'cast_date' => '2026-12-10',
            'furnace' => '200',
            'shift' => '1',
            'operator_name' => 'OP',
            'total_trees' => 1,
            'total_pcs' => 144,
            'status' => 'COMPLETED',
            'recorded_by' => $this->adminUser->id,
        ]);

        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $crActive->id,
            'lost_wax_tree_id' => $tree->id,
            'active_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'production_code' => 'E238',
            'customer' => 'E01',
            'item_name' => $this->plan->item_name,
            'quantity_pcs' => 144,
            'gross_pcs' => 144,
            'defect_pcs' => 0,
            'status' => 'ACTIVE',
        ]);

        $activeKitir = LostWaxKitir::create([
            'lost_wax_casting_result_id' => $crActive->id,
            'traveler_number' => 'PFKTR-20261210-0014',
            'production_code' => 'E238',
            'customer' => 'E01',
            'item_name' => $this->plan->item_name,
            'tree_count' => 1,
            'quantity_pcs' => 144,
            'print_count' => 0,
            'issued_at' => now(),
            'issued_by' => $this->adminUser->id,
        ]);

        // Active kitir print, reprint, and thermal print work normally
        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', ['castingResult' => $crActive, 'code' => 'E238']))
            ->assertOk()
            ->assertSee('PFKTR-20261210-0014');
        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.kitir.print', ['castingResult' => $crActive, 'code' => 'E238']))
            ->assertOk();
        $this->assertSame(2, $activeKitir->fresh()->print_count);

        $this->actingAs($this->adminUser)
            ->postJson(route('lost-wax.casting-results.queue-thermal', $crActive))
            ->assertOk()
            ->assertJson(['success' => true]);

        // Transfer new kitir to FittingItem and scan full 6-stage flow to completed
        $transfer = FittingTransfer::create([
            'transfer_number' => 'TRF-20261211-0001',
            'transfer_date' => '2026-12-11',
            'transferred_by' => $this->adminUser->id,
            'total_items' => 1,
            'total_pcs' => 144,
            'total_weight_kg' => 18.72,
        ]);
        $fittingItem = FittingItem::create([
            'origin_type' => FittingItem::ORIGIN_LOST_WAX_TRANSFER,
            'fitting_transfer_id' => $transfer->id,
            'lost_wax_kitir_id' => $activeKitir->id,
            'active_kitir_id' => $activeKitir->id,
            'lost_wax_casting_result_id' => $crActive->id,
            'production_plan_id' => $this->plan->id,
            'traveler_number' => 'PFKTR-20261210-0014',
            'heat_number' => 'P405122605',
            'cast_date' => '2026-12-10',
            'production_code' => 'E238',
            'item_code' => $this->plan->item_code,
            'item_name' => $this->plan->item_name,
            'customer' => 'E01',
            'line_number' => 1,
            'tree_count' => 1,
            'qty_transferred' => 144,
            'unit_weight_kg' => 0.13,
            'total_weight_kg' => 18.72,
            'is_multi_allocation' => false,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);

        // Scanner UI contains Heat confirmation warning text
        $this->actingAs($this->spvByStage['netto_pf'])
            ->get(route('fitting.scan.stage', 'netto-pf'))
            ->assertOk()
            ->assertSee('Pastikan nomor PFKTR pada kitir fisik sama dengan nomor PFKTR yang akan dipilih.');

        foreach (FittingItem::STAGES as $stg) {
            $slug = str_replace('_', '-', $stg);
            $this->actingAs($this->spvByStage[$stg])
                ->postJson(route('fitting.scan.execute', $slug), ['traveler_number' => 'PFKTR-20261210-0014'])
                ->assertOk()
                ->assertJson(['success' => true]);
        }

        $this->assertSame(FittingItem::STAGE_COMPLETED, $fittingItem->fresh()->current_stage);
    }
}
