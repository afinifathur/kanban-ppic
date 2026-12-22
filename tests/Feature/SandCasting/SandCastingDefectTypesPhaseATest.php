<?php

namespace Tests\Feature\SandCasting;

use App\Models\DefectType;
use App\Models\ProductionPlan;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingOrderLine;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\SandCastingStageExecutionDefect;
use App\Models\User;
use App\Services\SandCasting\SandCastingProductionFloorQueryService;
use Database\Seeders\SandCastingDefectTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SandCastingDefectTypesPhaseATest extends TestCase
{
    use RefreshDatabase;

    public function test_canonical_list_has_exact_16_categories_and_exact_positions_13_to_16(): void
    {
        $list = DefectType::SAND_CASTING_STANDARD_CATEGORIES;

        $this->assertCount(16, $list);
        $this->assertSame('RUSAK BOR', $list[12]);      // #13
        $this->assertSame('TEBAL SEBELAH', $list[13]);  // #14
        $this->assertSame('BOCOR', $list[14]);          // #15
        $this->assertSame('LAINNYA', $list[15]);        // #16
        $this->assertNotContains('SERONG BESAR', $list);
    }

    public function test_all_six_departments_have_all_sixteen_standard_categories_rusak_bor_and_no_duplicates(): void
    {
        foreach (DefectType::SAND_CASTING_CANONICAL_DEPARTMENTS as $dept) {
            $rows = DefectType::query()
                ->where('department', $dept)
                ->where('is_active', true)
                ->get();

            foreach (DefectType::SAND_CASTING_STANDARD_CATEGORIES as $std) {
                $aliases = DefectType::aliasesForStandardCategory($std);
                $matches = $rows->filter(function ($row) use ($aliases) {
                    return in_array(strtoupper(trim((string) $row->name)), $aliases, true);
                });

                $this->assertCount(
                    1,
                    $matches,
                    "Expected exactly 1 active record for standard category [{$std}] in department [{$dept}], found {$matches->count()}."
                );
            }

            // RUSAK BOR exists on every department
            $this->assertTrue(
                $rows->contains(fn ($r) => strtoupper(trim((string) $r->name)) === 'RUSAK BOR'),
                "RUSAK BOR missing in department [{$dept}]."
            );
        }

        // Verify query service resolves exact 16 items in exact canonical order 1..16 (and excludes SERONG BESAR & legacy Netto)
        $queryService = app(SandCastingProductionFloorQueryService::class);
        foreach (['netto', 'bubut_od', 'bubut_cnc', 'bor', 'qc', 'gudang_jadi'] as $stage) {
            $stageTypes = $queryService->getStageDefectTypes($stage);
            $this->assertCount(16, $stageTypes, "Stage [{$stage}] must return exactly 16 canonical defect types.");

            $names = $stageTypes->pluck('name')->values()->all();
            $this->assertSame('RUSAK BOR', $names[12]);
            $this->assertSame('TEBAL SEBELAH', $names[13]);
            $this->assertSame('BOCOR', $names[14]);
            $this->assertSame('LAINNYA', $names[15]);
            $this->assertNotContains('SERONG BESAR', $names);
        }
    }

    public function test_qc_desktop_and_mobile_share_identical_canonical_dropdown_and_exclude_legacy_netto_and_serong_besar(): void
    {
        // Seed legacy Netto + SERONG BESAR + TEBAL OLENG + KEBOCORAN in DB
        foreach (DefectType::SAND_CASTING_NETTO_LEGACY_CATEGORIES as $legacyName) {
            DefectType::firstOrCreate(['department' => 'netto', 'name' => $legacyName], ['is_active' => true]);
        }
        DefectType::firstOrCreate(['department' => 'bubut_cnc', 'name' => 'SERONG BESAR'], ['is_active' => true]);
        DefectType::firstOrCreate(['department' => 'finish', 'name' => 'SERONG BESAR'], ['is_active' => true]);
        DefectType::firstOrCreate(['department' => 'finish', 'name' => 'TEBAL OLENG'], ['is_active' => true]);
        DefectType::firstOrCreate(['department' => 'finish', 'name' => 'KEBOCORAN'], ['is_active' => true]);

        Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $roleQc = Role::firstOrCreate(['name' => 'qc', 'guard_name' => 'web']);
        $roleQc->givePermissionTo('access_execution');
        $qcUser = User::factory()->create(['email' => 'qc_phase_b@peroniks.com']);
        $qcUser->assignRole($roleQc);

        $desktopResp = $this->actingAs($qcUser)->get(route('sand-casting.qc-defects.index'));
        $desktopResp->assertOk();
        $desktopMap = $desktopResp->viewData('defectTypesMap');

        $mobileResp = $this->actingAs($qcUser)->get(route('sand-casting.qc-defects.mobile'));
        $mobileResp->assertOk();
        $mobileMap = $mobileResp->viewData('defectTypesMap');

        $this->assertSame($desktopMap, $mobileMap);

        foreach (['netto', 'bubut_od', 'bubut_cnc', 'bor', 'qc', 'gudang_jadi'] as $stage) {
            $this->assertCount(16, $desktopMap[$stage]);
            $stageNames = array_column($desktopMap[$stage], 'name');
            $this->assertSame('RUSAK BOR', $stageNames[12]);
            $this->assertSame('LAINNYA', $stageNames[15]);
            $this->assertNotContains('SERONG BESAR', $stageNames);
        }

        // Netto dropdown excludes 7 legacy Netto categories while DB retains them
        $nettoNames = array_column($desktopMap['netto'], 'name');
        foreach (DefectType::SAND_CASTING_NETTO_LEGACY_CATEGORIES as $legacyName) {
            $this->assertNotContains($legacyName, $nettoNames);
            $this->assertDatabaseHas('defect_types', [
                'department' => 'netto',
                'name' => $legacyName,
                'is_active' => 1,
            ]);
        }

        // finish dropdown excludes TEBAL OLENG & KEBOCORAN while DB retains them separately
        $qcNames = array_column($desktopMap['qc'], 'name');
        $this->assertNotContains('TEBAL OLENG', $qcNames);
        $this->assertNotContains('KEBOCORAN', $qcNames);
        $this->assertDatabaseHas('defect_types', ['department' => 'finish', 'name' => 'TEBAL OLENG', 'is_active' => 1]);
        $this->assertDatabaseHas('defect_types', ['department' => 'finish', 'name' => 'KEBOCORAN', 'is_active' => 1]);
    }

    public function test_backend_rejects_non_standard_defects_for_new_qc_input_while_preserving_historical_reads(): void
    {
        Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $roleQc = Role::firstOrCreate(['name' => 'qc', 'guard_name' => 'web']);
        $roleQc->givePermissionTo('access_execution');
        $qcUser = User::factory()->create(['email' => 'qc_val@peroniks.com']);
        $qcUser->assignRole($roleQc);

        $serongBesarCnc = DefectType::firstOrCreate(['department' => 'bubut_cnc', 'name' => 'SERONG BESAR'], ['is_active' => true]);
        $legacyNetto = DefectType::firstOrCreate(['department' => 'netto', 'name' => 'ID. BUNTU'], ['is_active' => true]);
        $standardNetto = DefectType::where('department', 'netto')->where('name', 'KEROPOS')->firstOrFail();

        $plan = ProductionPlan::create([
            'code' => 'SC-PHB-01',
            'title' => 'PHB TEST',
            'item_code' => 'IC-PHB-01',
            'item_name' => 'FLANGE PHB',
            'po_number' => 'PO-PHB-1',
            'po_quantity' => 20,
            'qty_planned' => 20,
            'qty_remaining' => 20,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'planning',
        ]);
        $order = SandCastingCastingOrder::create([
            'casting_order_number' => 'PCOR-PHB-9991',
            'scheduled_date' => '2026-12-22',
            'status' => 'ISSUED',
            'created_by' => $qcUser->id,
        ]);
        $orderLine = SandCastingCastingOrderLine::create([
            'sand_casting_casting_order_id' => $order->id,
            'production_plan_id' => $plan->id,
            'production_code' => 'SC-PHB-01',
            'item_name' => 'FLANGE PHB',
            'qty_ordered' => 20,
        ]);
        $casting = SandCastingCastingResult::create([
            'heat_number' => 'HN-PHB-01',
            'cast_date' => '2026-12-22',
            'total_pcs' => 20,
            'total_weight_kg' => 20,
            'status' => 'ACTIVE',
            'recorded_by' => $qcUser->id,
        ]);
        $line = SandCastingCastingResultLine::create([
            'sand_casting_casting_result_id' => $casting->id,
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => 'KTR-PHB-0001',
            'line_number' => 1,
            'qty_good' => 20,
            'qty_scrap' => 0,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 20.0,
            'current_stage' => 'bubut_cnc',
            'status' => 'ACTIVE',
        ]);

        // Historical CONFIRMED execution on bubut_cnc with SERONG BESAR remains readable
        $histExec = SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $line->id,
            'stage' => 'bubut_cnc',
            'checkpoint_code' => 'CNC_1',
            'input_qty' => 20,
            'defect_qty' => 2,
            'good_qty' => 18,
            'status' => SandCastingStageExecution::STATUS_CONFIRMED,
            'operator_id' => $qcUser->id,
            'executed_at' => now(),
        ]);
        $histDefect = SandCastingStageExecutionDefect::create([
            'sand_casting_stage_execution_id' => $histExec->id,
            'defect_type_id' => $serongBesarCnc->id,
            'qty' => 2,
            'notes' => 'Histori SERONG BESAR',
        ]);
        $this->assertSame('SERONG BESAR', $histDefect->fresh()->defectType->name);

        // New WAITING_QC execution on netto
        $newExec = SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $line->id,
            'stage' => 'netto',
            'checkpoint_code' => 'NETTO',
            'input_qty' => 20,
            'defect_qty' => 3,
            'good_qty' => 17,
            'status' => SandCastingStageExecution::STATUS_WAITING_QC,
            'operator_id' => $qcUser->id,
            'executed_at' => now(),
        ]);

        // Reject legacy non-standard defect (ID. BUNTU) on Desktop & Mobile endpoints
        $this->actingAs($qcUser)
            ->postJson(route('sand-casting.qc-defects.save-draft', $newExec), [
                'defects' => [['defect_type_id' => $legacyNetto->id, 'qty' => 3]],
            ])
            ->assertStatus(422);

        $this->actingAs($qcUser)
            ->postJson(route('sand-casting.qc-defects.verify', $newExec), [
                'defects' => [['defect_type_id' => $legacyNetto->id, 'qty' => 3]],
            ])
            ->assertStatus(422);

        $this->actingAs($qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-save-draft', $newExec), [
                'defects' => [['defect_type_id' => $legacyNetto->id, 'qty' => 3]],
                'expected_defect_qty' => 3,
            ])
            ->assertStatus(422);

        $this->actingAs($qcUser)
            ->postJson(route('sand-casting.qc-defects.mobile-verify', $newExec), [
                'defects' => [['defect_type_id' => $serongBesarCnc->id, 'qty' => 3]],
                'expected_defect_qty' => 3,
            ])
            ->assertStatus(422);

        // Accept canonical standard defect (KEROPOS)
        $this->actingAs($qcUser)
            ->postJson(route('sand-casting.qc-defects.verify', $newExec), [
                'defects' => [['defect_type_id' => $standardNetto->id, 'qty' => 3]],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_seeder_is_strictly_idempotent_and_preserves_existing_ids_aliases_and_history(): void
    {
        $aliasCnc = DefectType::firstOrCreate(['department' => 'bubut_cnc', 'name' => 'ID. BLONG'], ['is_active' => true]);
        $countBefore = DefectType::count();

        (new SandCastingDefectTypesSeeder)->run();
        (new SandCastingDefectTypesSeeder)->run();

        $this->assertSame($countBefore, DefectType::count());
        $this->assertSame($aliasCnc->id, DefectType::where('department', 'bubut_cnc')->where('name', 'ID. BLONG')->value('id'));
        $this->assertSame(1, DB::table('defect_types')->where('department', 'bor')->where('name', 'RUSAK BOR')->count());
    }
}
