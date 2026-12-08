<?php

namespace Tests\Feature;

use App\Models\FittingItem;
use App\Models\FittingStageExecution;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingOrderLine;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use App\Services\ExecutiveDashboardService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00:00', 'Asia/Jakarta'));

        foreach (['admin', 'ppic', 'sales', 'auditor', 'operator'] as $role) {
            Role::firstOrCreate(['name' => $role]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_executive_dashboard_calculates_lost_wax_sand_casting_and_fitting_today(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $yesterday = Carbon::now('Asia/Jakarta')->subDay()->toDateString();

        // 1. Lost Wax: 10 good + 2 NG, unit weight 2.5 kg => 12 PCS, 30.0 KG
        $lwPlan = ProductionPlan::create([
            'po_number' => 'PO-LW-001',
            'code' => 'LW-001',
            'item_code' => 'ITEM-LW-1',
            'item_name' => 'Elbow LW',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 2.5,
            'product_scope' => 'FITTING_SS',
        ]);
        $printOrder = LostWaxPrintOrder::create(['print_order_number' => 'PO-LW-1', 'scheduled_date' => $today, 'status' => 'ISSUED', 'created_by' => $admin->id]);
        $printLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $lwPlan->id,
            'code' => 'LW-001',
            'item_name' => 'Elbow LW',
            'qty_ordered' => 50,
        ]);
        $tree = LostWaxTree::create([
            'barcode' => 'TR-001',
            'tree_number' => 1, 'quantity' => 10,
            'quantity' => 12,
            'lost_wax_print_order_line_id' => $printLine->id, 'production_date' => $today, 'family_code' => 'FAM-1', 'daily_sequence' => 1,
            'production_date' => $today, 'family_code' => 'FAM-1', 'daily_sequence' => 1,
            'current_stage' => 'oven',
        ]);
        $lwResultToday = LostWaxCastingResult::create([
            'heat_number' => 'H-LW-1',
            'cast_date' => $today,
            'status' => 'COMPLETED',
            'recorded_by' => $admin->id,
        ]);
        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $lwResultToday->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => 'TR-001',
            'tree_number' => 1, 'quantity' => 10,
            'quantity' => 12,
            'production_code' => 'LW-001',
            'quantity_pcs' => 10,
            'gross_pcs' => 12,
            'defect_pcs' => 2,
        ]);
        // Yesterday's Lost Wax (must be excluded)
        $lwResultYesterday = LostWaxCastingResult::create([
            'heat_number' => 'H-LW-OLD',
            'cast_date' => $yesterday,
            'status' => 'COMPLETED',
            'recorded_by' => $admin->id,
        ]);
        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $lwResultYesterday->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => 'TR-001',
            'tree_number' => 1, 'quantity' => 10,
            'quantity' => 12,
            'production_code' => 'LW-001',
            'quantity_pcs' => 99,
            'gross_pcs' => 99,
            'defect_pcs' => 0,
        ]);

        // 2. Sand Casting: QC stage today 20 good + 5 NG, unit weight 3.0 kg => 25 PCS, 75.0 KG
        $scPlan = ProductionPlan::create([
            'po_number' => 'PO-SC-001',
            'code' => 'SC-001',
            'item_code' => 'ITEM-SC-1',
            'item_name' => 'Flange SC',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 3.0,
            'product_scope' => 'FLANGE_BESI',
        ]);
        $scOrder = SandCastingCastingOrder::create(['casting_order_number' => 'PCOR-1', 'scheduled_date' => $today, 'status' => 'OPEN', 'created_by' => $admin->id]);
        $scOrderLine = SandCastingCastingOrderLine::create([
            'sand_casting_casting_order_id' => $scOrder->id,
            'production_plan_id' => $scPlan->id,
            'item_name' => 'Flange SC',
            'qty_ordered' => 50,
        ]);
        $scResult = SandCastingCastingResult::create(['heat_number' => 'H-SC-1', 'cast_date' => $today, 'recorded_by' => $admin->id]);
        $scLine = SandCastingCastingResultLine::create([
            'sand_casting_casting_result_id' => $scResult->id,
            'sand_casting_casting_order_line_id' => $scOrderLine->id,
            'production_plan_id' => $scPlan->id,
            'traveler_number' => 'KTR-20261208-0001',
            'qty_good' => 25,
            'qty_reject' => 0,
            'unit_weight_kg' => 3.0,
            'total_weight_kg' => 75.0,
            'current_stage' => 'qc',
        ]);
        SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $scLine->id,
            'stage' => 'qc', 'checkpoint_code' => 'SC_QC',
            'operator_id' => $admin->id,
            'input_qty' => 25,
            'good_qty' => 20,
            'defect_qty' => 5,
            'status' => 'CONFIRMED',
            'physical_done_at' => $today.' 09:00:00', 'executed_at' => $today.' 09:00:00',
        ]);

        // 3. Production Fitting: qc_pf today with 2 executions for same fitting_item_id (last() wins, no double count)
        $ftTransfer = FittingTransfer::create([
            'transfer_number' => 'FT-001',
            'transfer_date' => $today,
            'transferred_by' => $admin->id,
            'total_kitirs' => 1,
            'total_pcs' => 15,
            'total_weight_kg' => 30.0,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);
        $lwKitir = \App\Models\LostWaxKitir::create([
            'lost_wax_casting_result_id' => $lwResultToday->id,
            'traveler_number' => 'PFKTR-20261208-0001',
            'production_code' => 'FT-001',
            'tree_count' => 1,
            'quantity_pcs' => 15,
            'issued_at' => $today.' 07:00:00',
        ]);
        $ftItem = FittingItem::create([
            'fitting_transfer_id' => $ftTransfer->id,
            'lost_wax_kitir_id' => $lwKitir->id,
            'lost_wax_casting_result_id' => $lwResultToday->id,
            'traveler_number' => 'PFKTR-20261208-0001',
            'heat_number' => 'H-LW-1',
            'cast_date' => $today,
            'production_code' => 'FT-001',
            'item_code' => 'ITEM-FT-1',
            'item_name' => 'Tee Fitting',
            'line_number' => 1,
            'qty_transferred' => 15,
            'unit_weight_kg' => 2.0,
            'total_weight_kg' => 30.0,
            'current_stage' => FittingItem::STAGE_QC_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);
        // Final execution: 12 good + 3 NG = 15 PCS, 30.0 KG
        FittingStageExecution::create([
            'fitting_item_id' => $ftItem->id,
            'stage' => FittingItem::STAGE_QC_PF,
            'checkpoint_code' => FittingStageExecution::CHECKPOINT_QC,
            'operator_id' => $admin->id,
            'input_qty' => 15,
            'good_qty' => 12,
            'defect_qty' => 3,
            'status' => FittingStageExecution::STATUS_CONFIRMED,
            'physical_done_at' => $today.' 09:30:00', 'executed_at' => $today.' 09:30:00',
        ]);

        $service = app(ExecutiveDashboardService::class);
        $data = $service->getData($admin, true);

        // Assert Lost Wax
        $lw = $data['cards']['lost_wax'];
        $this->assertTrue($lw['authorized']);
        $this->assertSame(10, $lw['good_pcs']);
        $this->assertSame(2, $lw['ng_pcs']);
        $this->assertSame(12, $lw['total_pcs']);
        $this->assertSame(25.0, $lw['good_kg']);
        $this->assertSame(5.0, $lw['ng_kg']);
        $this->assertSame(30.0, $lw['total_kg']);
        $this->assertSame('complete', $lw['kg_status']);

        // Assert Sand Casting
        $sc = $data['cards']['sand_casting'];
        $this->assertTrue($sc['authorized']);
        $this->assertSame(20, $sc['good_pcs']);
        $this->assertSame(5, $sc['ng_pcs']);
        $this->assertSame(25, $sc['total_pcs']);
        $this->assertSame(60.0, $sc['good_kg']);
        $this->assertSame(15.0, $sc['ng_kg']);
        $this->assertSame(75.0, $sc['total_kg']);
        $this->assertSame('complete', $sc['kg_status']);

        // Assert Fitting (no double count)
        $ft = $data['cards']['fitting'];
        $this->assertTrue($ft['authorized']);
        $this->assertSame(12, $ft['good_pcs']);
        $this->assertSame(3, $ft['ng_pcs']);
        $this->assertSame(15, $ft['total_pcs']);
        $this->assertSame(24.0, $ft['good_kg']);
        $this->assertSame(6.0, $ft['ng_kg']);
        $this->assertSame(30.0, $ft['total_kg']);
        $this->assertSame('complete', $ft['kg_status']);
    }

    public function test_missing_unit_weight_marks_kg_status_as_unavailable_or_partial(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $lwPlanNoWeight = ProductionPlan::create([
            'po_number' => 'PO-LW-NOWT',
            'code' => 'LW-NOWT',
            'item_code' => 'ITEM-NOWT',
            'item_name' => 'No Weight Item',
            'qty_planned' => 50,
            'qty_remaining' => 50,
            'line_number' => 1,
            'weight' => null,
        ]);
        $printOrder = LostWaxPrintOrder::create(['print_order_number' => 'PO-LW-NW', 'scheduled_date' => $today, 'status' => 'ISSUED', 'created_by' => $admin->id]);
        $printLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $lwPlanNoWeight->id,
            'code' => 'LW-NOWT',
            'item_name' => 'No Weight Item',
            'qty_ordered' => 20,
        ]);
        $tree = LostWaxTree::create(['barcode' => 'TR-NW', 'tree_number' => 1, 'quantity' => 10, 'lost_wax_print_order_line_id' => $printLine->id, 'production_date' => $today, 'family_code' => 'FAM-1', 'daily_sequence' => 1, 'current_stage' => 'oven']);
        $lwResult = LostWaxCastingResult::create(['heat_number' => 'H-NW', 'cast_date' => $today, 'status' => 'COMPLETED', 'recorded_by' => $admin->id]);
        LostWaxCastingResultTree::create([
            'lost_wax_casting_result_id' => $lwResult->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => 'TR-NW', 'tree_number' => 1, 'quantity' => 10,
            'production_code' => 'LW-NOWT',
            'quantity_pcs' => 10,
            'gross_pcs' => 10,
            'defect_pcs' => 0,
        ]);

        $data = app(ExecutiveDashboardService::class)->getData($admin, true);
        $lw = $data['cards']['lost_wax'];

        $this->assertSame(10, $lw['total_pcs']);
        $this->assertNull($lw['total_kg']);
        $this->assertSame('unavailable', $lw['kg_status']);
        $this->assertSame(1, $lw['missing_weight_count']);
    }

    public function test_cache_isolation_by_product_scope_and_unauthorized_access(): void
    {
        $ppicLocal = User::factory()->create(['product_scope' => 'LOCAL']);
        $ppicLocal->assignRole('ppic');

        $ppicExport = User::factory()->create(['product_scope' => 'EXPORT']);
        $ppicExport->assignRole('ppic');

        $operator = User::factory()->create();
        $operator->assignRole('operator');

        $service = app(ExecutiveDashboardService::class);
        $localData = $service->getData($ppicLocal);
        $exportData = $service->getData($ppicExport);
        $opData = $service->getData($operator);

        $this->assertSame('LOCAL', $localData['meta']['scope']);
        $this->assertSame('EXPORT', $exportData['meta']['scope']);
        $this->assertFalse($opData['cards']['lost_wax']['authorized']);
        $this->assertFalse($opData['cards']['sand_casting']['authorized']);

        // Sales & Auditor redirects and 403 on /dashboard/data
        $sales = User::factory()->create();
        $sales->assignRole('sales');
        $this->actingAs($sales)->get('/dashboard')->assertRedirect(route('sand-casting.production-status.index'));
        $this->actingAs($sales)->getJson('/dashboard/data')->assertStatus(403);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Executive Production Dashboard');
        $this->actingAs($admin)->getJson('/dashboard/data')->assertOk()->assertJsonStructure([
            'meta' => ['date', 'last_updated', 'cache_ttl_seconds'],
            'cards' => ['lost_wax', 'sand_casting', 'fitting'],
        ]);
    }
}
