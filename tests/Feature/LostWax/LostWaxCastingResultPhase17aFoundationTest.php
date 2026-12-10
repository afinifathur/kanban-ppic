<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultCorrection;
use App\Models\LostWaxCastingResultLegacyMapping;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Barcode\Renderers\LostWaxBasketLabelTsplRenderer;
use App\Services\ExecutiveDashboardService;
use App\Services\LostWax\LostWaxAccountingReportService;
use App\Services\LostWax\LostWaxCastingResultService;
use App\Services\LostWax\LostWaxKitirResolverService;
use App\Services\LostWaxProductionReportService;
use Carbon\Carbon;
use Database\Seeders\LostWaxCastingResultCorrectionPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxCastingResultPhase17aFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $ppicUser;

    protected LostWaxCastingResultService $castingResultService;

    protected static int $seq = 9500;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions([$accessExecution, $accessPlanning]);

        $ppicRole = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $ppicRole->syncPermissions([$accessPlanning, $accessExecution]);

        Role::firstOrCreate(['name' => 'spv', 'guard_name' => 'web'])->syncPermissions([$accessExecution]);
        Role::firstOrCreate(['name' => 'admin_qc_fitting', 'guard_name' => 'web'])->syncPermissions([$accessExecution, $accessPlanning]);
        Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']);

        $this->adminUser = User::factory()->create(['email' => 'admin_17a@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->ppicUser = User::factory()->create(['email' => 'ppic_17a@peroniks.com']);
        $this->ppicUser->assignRole('ppic');

        $this->castingResultService = app(LostWaxCastingResultService::class);
    }

    protected function createReadyTree(array $planAttrs = []): LostWaxTree
    {
        $seq = self::$seq++;

        $plan = ProductionPlan::create(array_merge([
            'code' => 'CODE-17A-'.$seq,
            'customer' => 'CUST-17A-'.$seq,
            'item_code' => 'ITEM-17A-'.$seq,
            'item_name' => 'Flange 17A '.$seq,
            'aisi' => 'CF8M',
            'size' => '2 Inch',
            'weight' => 2.00,
            'po_number' => 'PO-17A-'.$seq,
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ], $planAttrs));

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-17A-'.$seq,
            'scheduled_date' => Carbon::today()->toDateString(),
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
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
            'barcode' => 'LWT-17A-'.$seq,
            'human_barcode' => 'LWT17A'.$seq,
            'quantity' => 20,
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
            'operator_id' => $this->adminUser->id,
            'scanned_at' => Carbon::now()->subMinutes(5),
        ]);

        return $tree->fresh();
    }

    public function test_schema_columns_and_correction_table_exist_and_details_default_to_active(): void
    {
        $this->assertTrue(Schema::hasColumn('lost_wax_casting_results', 'active_heat_number'));
        $this->assertTrue(Schema::hasColumns('lost_wax_casting_result_trees', ['status', 'removed_at', 'removed_by']));
        $this->assertTrue(Schema::hasTable('lost_wax_casting_result_corrections'));

        $tree = $this->createReadyTree();
        $result = $this->castingResultService->storeCastingResult([
            'heat_number' => ' a412092601 ',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tree->id],
        ], $this->adminUser);

        $this->assertEquals('A412092601', $result->heat_number);
        $this->assertEquals('A412092601', $result->active_heat_number);
        $this->assertEquals(LostWaxCastingResultTree::STATUS_ACTIVE, $result->activeTrees()->first()->status);

        // Verify correction model can store append-only audit row
        $correction = LostWaxCastingResultCorrection::create([
            'action' => LostWaxCastingResultCorrection::ACTION_APPEND,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'to_casting_result_id' => $result->id,
            'production_code' => $result->activeTrees()->first()->production_code,
            'quantity_pcs' => 20,
            'reason' => 'Audit schema verification',
            'corrected_by' => $this->adminUser->id,
            'corrected_at' => Carbon::now(),
        ]);

        $this->assertDatabaseHas('lost_wax_casting_result_corrections', [
            'id' => $correction->id,
            'action' => 'APPEND',
        ]);
    }

    public function test_active_heat_number_is_unique_and_reusable_after_cancelled(): void
    {
        $tree1 = $this->createReadyTree();
        $tree2 = $this->createReadyTree();

        $first = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-UNIQ-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tree1->id],
        ], $this->adminUser);

        // Database unique constraint blocks second COMPLETED row with same active_heat_number
        $this->expectException(QueryException::class);
        LostWaxCastingResult::create([
            'heat_number' => 'H-UNIQ-01',
            'active_heat_number' => 'H-UNIQ-01',
            'cast_date' => Carbon::today()->toDateString(),
            'total_trees' => 1,
            'total_pcs' => 20,
            'status' => 'COMPLETED',
            'recorded_by' => $this->adminUser->id,
        ]);
    }

    public function test_heat_number_can_be_reused_after_header_is_cancelled(): void
    {
        $tree1 = $this->createReadyTree();
        $tree2 = $this->createReadyTree();

        $first = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-REUSE-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tree1->id],
        ], $this->adminUser);

        $cancelled = $this->castingResultService->cancelCastingResult($first, $this->adminUser, 'Batal untuk uji reuse');

        $this->assertEquals('CANCELLED', $cancelled->status);
        $this->assertNull($cancelled->active_heat_number);
        $this->assertCount(1, $cancelled->allTreesHistory);
        $this->assertCount(1, $cancelled->trees);

        $reused = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-REUSE-01',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tree2->id],
        ], $this->adminUser);

        $this->assertEquals('COMPLETED', $reused->status);
        $this->assertEquals('H-REUSE-01', $reused->active_heat_number);
    }

    public function test_migration_preflight_blocks_unique_index_when_historical_duplicate_exists(): void
    {
        $migration = require base_path('database/migrations/2026_12_09_100000_add_active_heat_number_to_lost_wax_casting_results_table.php');
        $migration->down();

        $this->assertFalse(Schema::hasColumn('lost_wax_casting_results', 'active_heat_number'));

        // Insert two historical COMPLETED rows with normalized duplicate heat_number
        DB::table('lost_wax_casting_results')->insert([
            [
                'heat_number' => ' h-dup-hist ',
                'cast_date' => Carbon::today()->toDateString(),
                'total_trees' => 1,
                'total_pcs' => 10,
                'status' => 'COMPLETED',
                'recorded_by' => $this->adminUser->id,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
            [
                'heat_number' => 'H-DUP-HIST',
                'cast_date' => Carbon::today()->toDateString(),
                'total_trees' => 1,
                'total_pcs' => 10,
                'status' => 'COMPLETED',
                'recorded_by' => $this->adminUser->id,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
        ]);

        try {
            $migration->up();
            $this->fail('Expected RuntimeException when historical duplicate COMPLETED heat_number exists.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('H-DUP-HIST', $e->getMessage());
            $this->assertFalse(Schema::hasColumn('lost_wax_casting_results', 'active_heat_number'));
            $this->assertDatabaseCount('lost_wax_casting_results', 2);
        }
    }

    public function test_removed_details_are_excluded_from_operational_queries_and_reports_but_kept_in_history(): void
    {
        $today = Carbon::today()->toDateString();
        $activeTree = $this->createReadyTree(['code' => 'CODE-ACT-01', 'item_name' => 'Active Item']);
        $removedTree = $this->createReadyTree(['code' => 'CODE-REM-01', 'item_name' => 'Removed Item']);

        $result = $this->castingResultService->storeCastingResult([
            'heat_number' => 'H-GUARD-01',
            'cast_date' => $today,
            'tree_ids' => [$activeTree->id, $removedTree->id],
        ], $this->adminUser);

        // Simulate a REMOVED detail row as will occur in Phase 1.7B
        $removedDetail = LostWaxCastingResultTree::where('lost_wax_casting_result_id', $result->id)
            ->where('lost_wax_tree_id', $removedTree->id)
            ->firstOrFail();

        $removedDetail->update([
            'status' => LostWaxCastingResultTree::STATUS_REMOVED,
            'active_tree_id' => null,
            'removed_at' => Carbon::now(),
            'removed_by' => $this->adminUser->id,
        ]);

        // Header totals adjusted to match remaining active tree (20 PCS)
        $result->update([
            'total_trees' => 1,
            'total_pcs' => 20,
        ]);

        $freshResult = $result->fresh();

        // 1. Relations: activeTrees vs allTreesHistory
        $this->assertCount(1, $freshResult->activeTrees);
        $this->assertCount(1, $freshResult->trees);
        $this->assertCount(2, $freshResult->allTreesHistory);

        // 2. Kitir Resolver only includes ACTIVE trees
        $kitirGroups = app(LostWaxKitirResolverService::class)->resolveGroups($freshResult);
        $this->assertCount(1, $kitirGroups);
        $this->assertEquals('CODE-ACT-01', $kitirGroups->first()['production_code']);

        // 3. Thermal Label only renders ACTIVE trees
        $tspl = app(LostWaxBasketLabelTsplRenderer::class)->render($freshResult);
        $this->assertStringContainsString('Active Item', $tspl);
        $this->assertStringNotContainsString('Removed Item', $tspl);

        // 4. Executive Dashboard excludes REMOVED
        $dashboard = app(ExecutiveDashboardService::class)->getData($this->adminUser, true);
        $this->assertEquals(20, $dashboard['cards']['lost_wax']['good_pcs']);

        // 5. Production Report excludes REMOVED
        $prodReport = app(LostWaxProductionReportService::class)->getProductionDataset([
            'date_from' => $today,
            'date_to' => $today,
            'stage' => 'cor',
        ], $this->adminUser);
        $prodCodes = collect($prodReport['items'] ?? [])->pluck('production_code')->all();
        $this->assertContains('CODE-ACT-01', $prodCodes);
        $this->assertNotContains('CODE-REM-01', $prodCodes);

        // 6. Accounting Report excludes REMOVED
        $accReport = app(LostWaxAccountingReportService::class)->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
        ], $this->adminUser);
        $accRowRemoved = collect($accReport['rows'] ?? [])->firstWhere('code', 'CODE-REM-01');
        $this->assertTrue($accRowRemoved === null || (int) ($accRowRemoved['stages']['cor']['good'] ?? 0) === 0);
    }

    public function test_correction_permission_is_not_granted_to_other_roles_automatically(): void
    {
        $designatedUser = User::factory()->create(['email' => 'adminppicpf@peroniks.com']);
        $designatedUser->assignRole('ppic');

        $spvUser = User::factory()->create(['email' => 'spv_17a@peroniks.com']);
        $spvUser->assignRole('spv');

        $qcFittingUser = User::factory()->create(['email' => 'qc_17a@peroniks.com']);
        $qcFittingUser->assignRole('admin_qc_fitting');

        $salesUser = User::factory()->create(['email' => 'sales_17a@peroniks.com']);
        $salesUser->assignRole('sales');

        $beforeUserCount = User::count();

        // Run twice to verify idempotency and zero user creation
        $this->seed(LostWaxCastingResultCorrectionPermissionSeeder::class);
        $this->seed(LostWaxCastingResultCorrectionPermissionSeeder::class);

        $this->assertEquals($beforeUserCount, User::count());

        $perm = LostWaxCastingResultService::PERMISSION_CORRECT_CASTING_RESULT;

        // Only explicitly designated PPIC/Admin PPIC user receives the permission
        $this->assertTrue($designatedUser->fresh()->hasPermissionTo($perm));

        // Non-designated admin, ppic, spv, admin_qc_fitting, and sales users do NOT receive it
        $this->assertFalse($this->adminUser->fresh()->hasPermissionTo($perm));
        $this->assertFalse($this->ppicUser->fresh()->hasPermissionTo($perm));
        $this->assertFalse($spvUser->fresh()->hasPermissionTo($perm));
        $this->assertFalse($qcFittingUser->fresh()->hasPermissionTo($perm));
        $this->assertFalse($salesUser->fresh()->hasPermissionTo($perm));
    }

    public function test_unresolved_pending_review_legacy_heat_blocks_new_casting_result_and_secondary_remains_in_reports(): void
    {
        $today = Carbon::today()->toDateString();
        $tree1 = $this->createReadyTree(['code' => 'CODE-LEG-01']);
        $tree2 = $this->createReadyTree(['code' => 'CODE-LEG-02']);

        $legacyRow = LostWaxCastingResult::create([
            'heat_number' => 'P427112604',
            'active_heat_number' => null,
            'cast_date' => $today,
            'total_trees' => 1,
            'total_pcs' => 20,
            'status' => 'COMPLETED',
            'recorded_by' => $this->adminUser->id,
        ]);

        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $legacyRow->id,
            'lost_wax_tree_id' => $tree1->id,
            'active_tree_id' => $tree1->id,
            'barcode' => $tree1->barcode,
            'production_code' => 'CODE-LEG-01',
            'customer' => 'CUST-LEG',
            'item_name' => 'Legacy Item',
            'quantity_pcs' => 20,
            'gross_pcs' => 20,
            'defect_pcs' => 0,
            'status' => LostWaxCastingResultTree::STATUS_ACTIVE,
        ]);

        LostWaxCastingResultLegacyMapping::create([
            'secondary_casting_result_id' => $legacyRow->id,
            'primary_casting_result_id' => null,
            'normalized_heat_number' => 'P427112604',
            'classification' => LostWaxCastingResultLegacyMapping::CLASSIFICATION_OPERATIONAL_FURNACE_MISMATCH,
            'reason' => 'Unresolved test mapping',
            'resolution_status' => LostWaxCastingResultLegacyMapping::STATUS_PENDING_REVIEW,
        ]);

        // 1. Secondary/unresolved COMPLETED header with active_heat_number = NULL still appears in reports & dashboard
        $prodReport = app(LostWaxProductionReportService::class)->getProductionDataset([
            'date_from' => $today,
            'date_to' => $today,
            'stage' => 'cor',
        ], $this->adminUser);
        $prodCodes = collect($prodReport['items'] ?? [])->pluck('production_code')->all();
        $this->assertContains('CODE-LEG-01', $prodCodes);

        $dashboard = app(ExecutiveDashboardService::class)->getData($this->adminUser, true);
        $this->assertEquals(20, $dashboard['cards']['lost_wax']['good_pcs']);

        // 2. Creating a new Casting Result with unresolved PENDING_REVIEW Heat Number is blocked
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('PENDING_REVIEW');

        $this->castingResultService->storeCastingResult([
            'heat_number' => 'p427112604',
            'cast_date' => $today,
            'tree_ids' => [$tree2->id],
        ], $this->adminUser);
    }
}
