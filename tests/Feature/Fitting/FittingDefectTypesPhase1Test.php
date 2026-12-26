<?php

namespace Tests\Feature\Fitting;

use App\Models\DefectType;
use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Models\FittingStageExecutionDefect;
use App\Models\FittingTransfer;
use App\Models\ProductionPlan;
use App\Models\User;
use Database\Seeders\FittingDefectTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FittingDefectTypesPhase1Test extends TestCase
{
    use RefreshDatabase;

    public function test_all_17_canonical_categories_exist_and_seeder_is_idempotent(): void
    {
        // Pre-seed legacy categories to simulate existing production data
        $legacyRusakView = DefectType::create(['department' => 'fitting', 'name' => 'RUSAK VIEW', 'is_active' => true]);
        $legacyPutus = DefectType::create(['department' => 'fitting', 'name' => 'PUTUS', 'is_active' => true]);
        $legacyRangkaianBocor = DefectType::create(['department' => 'fitting', 'name' => 'RANGKAIAN BOCOR', 'is_active' => true]);
        $legacyBocorTes = DefectType::create(['department' => 'fitting', 'name' => 'BOCOR TES', 'is_active' => true]);
        $legacyDratBlong = DefectType::create(['department' => 'fitting', 'name' => 'DRAT BLONG', 'is_active' => true]);

        // Sand Casting master must remain completely isolated and untouched
        $scKeropos = DefectType::create(['department' => 'netto', 'name' => 'KEROPOS', 'is_active' => true]);
        $scSerong = DefectType::create(['department' => 'bor', 'name' => 'SERONG BESAR', 'is_active' => false]);

        // Run seeder twice
        (new FittingDefectTypesSeeder)->run();
        $countAfterFirst = DefectType::fittingDepartment()->count();
        (new FittingDefectTypesSeeder)->run();
        $countAfterSecond = DefectType::fittingDepartment()->count();

        $this->assertSame($countAfterFirst, $countAfterSecond);
        $this->assertSame(22, $countAfterSecond); // 17 canonical + 4 legacy aliases + 1 retired RUSAK VIEW

        $canonicalActive = DefectType::fittingCanonicalActive()->pluck('name')->all();
        $this->assertCount(17, $canonicalActive);
        $this->assertEqualsCanonicalizing(DefectType::FITTING_STANDARD_CATEGORIES, $canonicalActive);

        // Legacy IDs preserved and not deleted
        $this->assertDatabaseHas('defect_types', ['id' => $legacyPutus->id, 'name' => 'PUTUS']);
        $this->assertDatabaseHas('defect_types', ['id' => $legacyRangkaianBocor->id, 'name' => 'RANGKAIAN BOCOR']);
        $this->assertDatabaseHas('defect_types', ['id' => $legacyBocorTes->id, 'name' => 'BOCOR TES']);
        $this->assertDatabaseHas('defect_types', ['id' => $legacyDratBlong->id, 'name' => 'DRAT BLONG']);

        // Retired RUSAK VIEW keeps old ID but becomes inactive and excluded from canonical active list
        $this->assertDatabaseHas('defect_types', [
            'id' => $legacyRusakView->id,
            'name' => 'RUSAK VIEW',
            'is_active' => false,
        ]);
        $this->assertNotContains('RUSAK VIEW', $canonicalActive);

        // Fitting query does not mix other departments (Sand Casting)
        $fittingNames = DefectType::fittingDepartment()->pluck('name')->all();
        $this->assertNotContains('SERONG BESAR', $fittingNames);
        $this->assertDatabaseHas('defect_types', ['id' => $scKeropos->id, 'department' => 'netto', 'is_active' => true]);
        $this->assertDatabaseHas('defect_types', ['id' => $scSerong->id, 'department' => 'bor', 'is_active' => false]);
    }

    public function test_fitting_canonical_aliases_and_retired_rusak_view_resolution(): void
    {
        $this->assertSame('PUTUS COR', DefectType::resolveFittingCanonicalName('PUTUS'));
        $this->assertSame('PUTUS COR', DefectType::resolveFittingCanonicalName('PUTUS COR'));
        $this->assertSame('BOCOR', DefectType::resolveFittingCanonicalName('RANGKAIAN BOCOR'));
        $this->assertSame('BOCOR', DefectType::resolveFittingCanonicalName('BOCOR TES'));
        $this->assertSame('BOCOR', DefectType::resolveFittingCanonicalName('BOCOR'));
        $this->assertSame('RUSAK DRAT', DefectType::resolveFittingCanonicalName('DRAT BLONG'));
        $this->assertSame('RUSAK DRAT', DefectType::resolveFittingCanonicalName('RUSAK DRAT'));

        // Legacy RUSAK VIEW must NEVER map to BARANG, LOGO, or KASAR
        $this->assertNull(DefectType::canonicalFittingIndex('RUSAK VIEW'));
        $this->assertNull(DefectType::resolveFittingCanonicalName('RUSAK VIEW'));

        // Exact indices 0..16
        $this->assertSame(0, DefectType::canonicalFittingIndex('KEROPOS'));
        $this->assertSame(16, DefectType::canonicalFittingIndex('LAINNYA'));
    }

    public function test_historical_rusak_view_transaction_remains_readable_and_unmodified(): void
    {
        $user = User::factory()->create();
        $plan = ProductionPlan::create([
            'code' => 'FIT-HIST-01',
            'title' => 'HIST PLAN',
            'item_code' => 'IC-HIST',
            'item_name' => 'ELBOW HIST',
            'qty_planned' => 20,
            'qty_remaining' => 0,
            'po_number' => 'PO-HIST',
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'status' => 'active',
        ]);
        $transfer = FittingTransfer::create([
            'transfer_number' => 'TRF-HIST-01',
            'transfer_date' => '2026-12-24',
            'transferred_by' => $user->id,
            'total_items' => 1,
            'total_pcs' => 20,
            'total_weight_kg' => 20,
        ]);
        $item = FittingItem::create([
            'origin_type' => FittingItem::ORIGIN_LOST_WAX_TRANSFER,
            'fitting_transfer_id' => $transfer->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => 'PFKTR-20261224-0001',
            'heat_number' => 'HN-HIST',
            'production_code' => 'FIT-HIST-01',
            'item_code' => 'IC-HIST',
            'item_name' => 'ELBOW HIST',
            'customer' => 'LOKAL',
            'line_number' => 1,
            'tree_count' => 1,
            'qty_transferred' => 20,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => 20.0,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);
        $exec = FittingStageExecution::create([
            'fitting_item_id' => $item->id,
            'stage' => FittingItem::STAGE_NETTO_PF,
            'checkpoint_code' => 'PF_NETTO',
            'input_qty' => 20,
            'defect_qty' => 3,
            'good_qty' => 17,
            'status' => FittingStageExecution::STATUS_CONFIRMED,
            'operator_id' => $user->id,
            'executed_at' => now(),
            'physical_done_at' => now(),
        ]);

        $rusakView = DefectType::create(['department' => 'fitting', 'name' => 'RUSAK VIEW', 'is_active' => true]);
        $defRecord = FittingStageExecutionDefect::create([
            'fitting_stage_execution_id' => $exec->id,
            'defect_type_id' => $rusakView->id,
            'qty' => 3,
        ]);

        (new FittingDefectTypesSeeder)->run();

        $freshDef = FittingStageExecutionDefect::with('defectType')->findOrFail($defRecord->id);
        $this->assertSame($rusakView->id, $freshDef->defect_type_id);
        $this->assertSame('RUSAK VIEW', $freshDef->defectType->name);
        $this->assertSame(3, $freshDef->qty);
        $this->assertFalse((bool) $freshDef->defectType->is_active);
    }
}
