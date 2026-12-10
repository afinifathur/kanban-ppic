<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxLayerControlReportLayer;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LayerControlReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxLayerControlReportPhase3RbacScopeTest extends TestCase
{
    use RefreshDatabase;

    private User $authorizedUser;

    private User $unauthorizedUser;

    private User $operator;

    private LostWaxCoatingRack $rack5;

    private LostWaxCoatingRack $rack6;

    private LostWaxPrintOrderLine $fittingLine;

    private LostWaxPrintOrderLine $flangeLine;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $execPerm = Permission::firstOrCreate(['name' => 'access_execution']);
        $adminRole->givePermissionTo($execPerm);

        $salesRole = Role::firstOrCreate(['name' => 'sales']);

        $this->authorizedUser = User::factory()->create(['name' => 'Admin Exec']);
        $this->authorizedUser->assignRole($adminRole);

        $this->unauthorizedUser = User::factory()->create(['name' => 'Sales User']);
        $this->unauthorizedUser->assignRole($salesRole);

        $this->operator = User::factory()->create(['name' => 'Operator Andi']);

        $this->rack5 = LostWaxCoatingRack::create(['rack_number' => 5, 'label' => 'RAK-05', 'status' => 'active']);
        $this->rack6 = LostWaxCoatingRack::create(['rack_number' => 6, 'label' => 'RAK-06', 'status' => 'active']);

        $fittingPlan = ProductionPlan::create([
            'po_number' => 'PO-P3-FIT',
            'code' => 'P3-FIT-01',
            'item_code' => 'ITEM-P3-FIT',
            'item_name' => 'Elbow P3',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $flangePlan = ProductionPlan::create([
            'po_number' => 'PO-P3-FLG',
            'code' => 'P3-FLG-01',
            'item_code' => 'ITEM-P3-FLG',
            'item_name' => 'Flange P3',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 2.0,
            'product_scope' => 'FLANGE_STAINLESS',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-P3',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->authorizedUser->id,
        ]);

        $this->fittingLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $fittingPlan->id,
            'code' => 'P3-FIT-01',
            'item_name' => 'Elbow P3',
            'aisi' => '304',
            'size' => '1"',
            'qty_ordered' => 50,
        ]);
        $this->flangeLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $flangePlan->id,
            'code' => 'P3-FLG-01',
            'item_name' => 'Flange P3',
            'aisi' => '316',
            'size' => '2"',
            'qty_ordered' => 50,
        ]);
    }

    private function makeTree(LostWaxPrintOrderLine $line, int $qty, int $rackId, string $status = 'active'): LostWaxTree
    {
        $n = $this->seq++;

        return LostWaxTree::create([
            'barcode' => "TR-P3-{$n}",
            'tree_number' => $n,
            'quantity' => $qty,
            'lost_wax_print_order_line_id' => $line->id,
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'daily_sequence' => $n,
            'rack_id' => $rackId,
            'status' => $status,
        ]);
    }

    public function test_authorization_for_layer_control_report_routes(): void
    {
        $this->actingAs($this->unauthorizedUser)
            ->get(route('lost-wax.layer-control-reports.index'))
            ->assertStatus(403);

        $this->actingAs($this->unauthorizedUser)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [1],
            ])
            ->assertStatus(403);

        $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.layer-control-reports.index'))
            ->assertOk()
            ->assertSee('Layer Control Report Generator');
    }

    public function test_candidate_filtering_excludes_invalid_voided_cancelled_other_rack_and_confirmed_trees(): void
    {
        // 1. Valid candidate on rack 5 on 2026-12-08
        $valid = $this->makeTree($this->fittingLine, 20, $this->rack5->id);
        LostWaxScanEvent::create([
            'tree_id' => $valid->id,
            'barcode' => $valid->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);

        // 2. Voided Layer 1 (must be excluded)
        $voidedTree = $this->makeTree($this->fittingLine, 15, $this->rack5->id);
        $voidEv = LostWaxScanEvent::create([
            'tree_id' => $voidedTree->id,
            'barcode' => $voidedTree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:30:00',
        ]);
        LostWaxScanEventVoid::create([
            'scan_event_id' => $voidEv->id,
            'voided_by' => $this->authorizedUser->id,
            'voided_at' => '2026-12-08 08:35:00',
            'void_reason' => 'Test void',
        ]);

        // 3. Cancelled tree (must be excluded)
        $cancelled = $this->makeTree($this->fittingLine, 10, $this->rack5->id, 'cancelled');
        LostWaxScanEvent::create([
            'tree_id' => $cancelled->id,
            'barcode' => $cancelled->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 09:00:00',
        ]);

        // 4. Different rack (rack 6)
        $otherRack = $this->makeTree($this->fittingLine, 12, $this->rack6->id);
        LostWaxScanEvent::create([
            'tree_id' => $otherRack->id,
            'barcode' => $otherRack->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 09:00:00',
        ]);

        // 5. Already confirmed tree (must be excluded)
        $alreadyConfirmed = $this->makeTree($this->fittingLine, 10, $this->rack5->id);
        LostWaxScanEvent::create([
            'tree_id' => $alreadyConfirmed->id,
            'barcode' => $alreadyConfirmed->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 09:30:00',
        ]);
        app(LayerControlReportService::class)
            ->confirmReport($this->rack5->id, '2026-12-08', [$alreadyConfirmed->id], $this->authorizedUser);

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.layer-control-reports.index', [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
            ]));

        $response->assertOk()
            ->assertSee($valid->barcode)
            ->assertDontSee($otherRack->barcode);

        $candidatesData = $response->viewData('candidatesData');
        $candidateIds = collect($candidatesData['candidates'])->pluck('id')->all();
        $this->assertSame([$valid->id], $candidateIds);
    }

    public function test_preview_uses_original_qty_calculates_layers_handles_multi_allocation_and_creates_no_snapshot(): void
    {
        // Tree 1: single allocation Fitting 20 PCS, 2 defects at layer_2 => Isi=20, L1=20, L2..L7=18
        $t1 = $this->makeTree($this->fittingLine, 20, $this->rack5->id);
        LostWaxScanEvent::create([
            'tree_id' => $t1->id,
            'barcode' => $t1->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);
        LostWaxScanEvent::create([
            'tree_id' => $t1->id,
            'barcode' => $t1->barcode,
            'stage' => 'layer_2',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 12:00:00',
        ]);
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $t1->id,
            'stage' => 'layer_2',
            'defect_qty' => 2,
            'defect_reason' => 'Retak L2',
            'recorded_by' => $this->authorizedUser->id,
            'occurred_at' => '2026-12-08 12:10:00',
        ]);

        // Tree 2: multi-allocation Fitting 12 + Flange 8 = 20 PCS (1 physical Tanjek)
        $t2 = $this->makeTree($this->fittingLine, 20, $this->rack5->id);
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $t2->id,
            'lost_wax_print_order_line_id' => $this->fittingLine->id,
            'allocated_qty' => 12,
        ]);
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $t2->id,
            'lost_wax_print_order_line_id' => $this->flangeLine->id,
            'allocated_qty' => 8,
        ]);
        LostWaxScanEvent::create([
            'tree_id' => $t2->id,
            'barcode' => $t2->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:10:00',
        ]);

        // Preview individual tree (t1 only)
        $singleResp = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$t1->id],
            ]);
        $singleResp->assertOk();
        $singlePreview = $singleResp->viewData('previewData');
        $this->assertSame(1, $singlePreview['totals']['total_tanjek']);
        $this->assertSame(20, $singlePreview['totals']['total_pcs']);
        $this->assertSame(20, $singlePreview['totals']['layers'][1]);
        $this->assertSame(18, $singlePreview['totals']['layers'][2]);

        // Preview all trees (t1 + t2)
        $allResp = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.layer-control-reports.preview'), [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$t1->id, $t2->id],
            ]);
        $allResp->assertOk()
            ->assertSee('KARTU KONTROL LAPISAN (LOST WAX)')
            ->assertSee('Operator Andi');

        $preview = $allResp->viewData('previewData');
        $this->assertSame(2, $preview['totals']['total_tanjek']);
        $this->assertSame(40, $preview['totals']['total_pcs']);
        $this->assertSame(32, $preview['totals']['fitting_pcs']); // 20 + 12
        $this->assertSame(8, $preview['totals']['flange_pcs']);   // 8

        // Multi-allocation row keeps 1 physical Tanjek and 20 original PCS with separate allocation breakdown
        $multiRow = collect($preview['grouped_rows'])->firstWhere('has_multi_allocation', true);
        $this->assertNotNull($multiRow);
        $this->assertSame(1, $multiRow['tanjek']);
        $this->assertSame(20, $multiRow['isi_pcs']);
        $this->assertSame(20, $multiRow['total_pcs']);
        $this->assertCount(2, $multiRow['allocations']);
        $this->assertSame(12, $multiRow['allocations'][0]['allocated_qty']);
        $this->assertSame('FITTING', $multiRow['allocations'][0]['product_category']);
        $this->assertSame(8, $multiRow['allocations'][1]['allocated_qty']);
        $this->assertSame('FLANGE', $multiRow['allocations'][1]['product_category']);

        // Ensure preview created NO snapshot records
        $this->assertSame(0, LostWaxLayerControlReport::count());
        $this->assertSame(0, LostWaxLayerControlReportItem::count());
        $this->assertSame(0, LostWaxLayerControlReportLayer::count());
    }
}
