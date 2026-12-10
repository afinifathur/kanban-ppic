<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxLayerControlReportPhase4RbacScopeTest extends TestCase
{
    use RefreshDatabase;

    private User $authorizedUser;

    private User $unauthorizedUser;

    private User $operator;

    private LostWaxCoatingRack $rack5;

    private LostWaxCoatingRack $rack6;

    private ProductionPlan $fittingPlan;

    private ProductionPlan $flangePlan;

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

        $this->authorizedUser = User::factory()->create(['name' => 'Admin PPIC']);
        $this->authorizedUser->assignRole($adminRole);

        $this->unauthorizedUser = User::factory()->create(['name' => 'Sales User']);
        $this->unauthorizedUser->assignRole($salesRole);

        $this->operator = User::factory()->create(['name' => 'Operator Joko']);

        $this->rack5 = LostWaxCoatingRack::create(['rack_number' => 5, 'label' => 'RAK-05', 'status' => 'active']);
        $this->rack6 = LostWaxCoatingRack::create(['rack_number' => 6, 'label' => 'RAK-06', 'status' => 'active']);

        $this->fittingPlan = ProductionPlan::create([
            'po_number' => 'PO-P4-FIT',
            'code' => 'P4-FIT-01',
            'item_code' => 'ITEM-P4-FIT',
            'item_name' => 'Elbow P4',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->flangePlan = ProductionPlan::create([
            'po_number' => 'PO-P4-FLG',
            'code' => 'P4-FLG-01',
            'item_code' => 'ITEM-P4-FLG',
            'item_name' => 'Flange P4',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 2.0,
            'product_scope' => 'FLANGE_STAINLESS',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-P4',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->authorizedUser->id,
        ]);

        $this->fittingLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $this->fittingPlan->id,
            'code' => 'P4-FIT-01',
            'item_name' => 'Elbow P4',
            'aisi' => '304',
            'size' => '1"',
            'qty_ordered' => 100,
        ]);
        $this->flangeLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $this->flangePlan->id,
            'code' => 'P4-FLG-01',
            'item_name' => 'Flange P4',
            'aisi' => '316',
            'size' => '2"',
            'qty_ordered' => 100,
        ]);
    }

    private function makeTree(LostWaxPrintOrderLine $line, int $qty, int $rackId): LostWaxTree
    {
        $n = $this->seq++;

        return LostWaxTree::create([
            'barcode' => "TR-P4-{$n}",
            'tree_number' => $n,
            'quantity' => $qty,
            'lost_wax_print_order_line_id' => $line->id,
            'production_date' => '2026-12-08',
            'family_code' => '1',
            'daily_sequence' => $n,
            'rack_id' => $rackId,
            'status' => 'active',
        ]);
    }

    public function test_unauthorized_user_cannot_confirm_view_or_print(): void
    {
        $t1 = $this->makeTree($this->fittingLine, 50, $this->rack5->id);
        LostWaxScanEvent::create([
            'tree_id' => $t1->id,
            'barcode' => $t1->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);

        $this->actingAs($this->unauthorizedUser)
            ->post(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$t1->id],
            ])
            ->assertStatus(403);

        // Confirm as authorized user
        $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$t1->id],
            ])
            ->assertRedirect();

        $report = LostWaxLayerControlReport::firstOrFail();

        $this->actingAs($this->unauthorizedUser)
            ->get(route('lost-wax.layer-control-reports.show', $report))
            ->assertStatus(403);

        $this->actingAs($this->unauthorizedUser)
            ->get(route('lost-wax.layer-control-reports.print', $report))
            ->assertStatus(403);
    }

    public function test_confirm_detail_print_reprint_immutability_and_multi_allocation(): void
    {
        // Tree 1: single allocation Fitting 50 PCS, 5 defects at layer_2
        $t1 = $this->makeTree($this->fittingLine, 50, $this->rack5->id);
        $l1Event = LostWaxScanEvent::create([
            'tree_id' => $t1->id,
            'barcode' => $t1->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $t1->id,
            'stage' => 'layer_2',
            'defect_qty' => 5,
            'defect_reason' => 'Defect L2',
            'recorded_by' => $this->authorizedUser->id,
            'occurred_at' => '2026-12-08 10:00:00',
        ]);

        // Tree 2: multi-allocation Fitting 60 + Flange 40 = 100 PCS (1 Tanjek)
        $t2 = $this->makeTree($this->fittingLine, 100, $this->rack5->id);
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $t2->id,
            'lost_wax_print_order_line_id' => $this->fittingLine->id,
            'allocated_qty' => 60,
        ]);
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $t2->id,
            'lost_wax_print_order_line_id' => $this->flangeLine->id,
            'allocated_qty' => 40,
        ]);
        LostWaxScanEvent::create([
            'tree_id' => $t2->id,
            'barcode' => $t2->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:15:00',
        ]);

        // Confirm with idempotency key (ignoring any forged browser totals)
        $resp1 = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$t1->id, $t2->id],
                'idempotency_key' => 'p4-idem-1',
            ]);

        $report = LostWaxLayerControlReport::firstOrFail();
        $resp1->assertRedirect(route('lost-wax.layer-control-reports.show', $report));
        $this->assertSame('LCR-20261208-0001', $report->report_number);
        $this->assertSame(2, $report->total_tanjek);
        $this->assertSame(150, $report->total_pcs);
        $this->assertSame(110, $report->fitting_pcs); // 50 + 60
        $this->assertSame(40, $report->flange_pcs);   // 40

        // Duplicate idempotent POST returns same report, does not create LCR-20261208-0002
        $resp2 = $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$t1->id, $t2->id],
                'idempotency_key' => 'p4-idem-1',
            ]);
        $resp2->assertRedirect(route('lost-wax.layer-control-reports.show', $report));
        $this->assertSame(1, LostWaxLayerControlReport::count());

        // Detail & Print pages before live mutation
        $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.layer-control-reports.show', $report))
            ->assertOk()
            ->assertSee('LCR-20261208-0001')
            ->assertSee('Operator Joko')
            ->assertSee('Multi-Allocation (1 Tanjek: '.$t2->barcode.')');

        $printResp = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.layer-control-reports.print', $report));
        $printResp->assertOk()
            ->assertSee('size: A4 portrait;', false)
            ->assertSee('KARTU KONTROL ITEM LAPISAN')
            ->assertSee('JUMLAH PCS/LAPISAN')
            ->assertSee('ZIRCON FLOUR')
            ->assertSee('MOULD FLOUR')
            ->assertSee('ZIRCON / 60 S')
            ->assertSee('CATATAN:')
            ->assertSee('LCR-20261208-0001')
            ->assertSee('Operator Joko')
            ->assertSee('Admin PPIC')
            ->assertSee('Kabag Fitting')
            ->assertSee('SPV')
            ->assertSee('150');

        // Mutate live source data AFTER confirmation:
        // 1. Change live tree quantity & rack_id
        $t1->update(['quantity' => 999, 'rack_id' => $this->rack6->id]);
        // 2. Rename live product & operator
        $this->fittingPlan->update(['item_name' => 'CHANGED LIVE NAME']);
        $this->fittingLine->update(['item_name' => 'CHANGED LIVE NAME']);
        $this->operator->update(['name' => 'CHANGED OPERATOR']);
        // 3. Void Layer 1 scan and add new defect
        LostWaxScanEventVoid::create([
            'scan_event_id' => $l1Event->id,
            'voided_by' => $this->authorizedUser->id,
            'voided_at' => '2026-12-08 18:00:00',
            'void_reason' => 'Post-report void',
        ]);
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $t1->id,
            'stage' => 'layer_3',
            'defect_qty' => 30,
            'defect_reason' => 'Post-report defect',
            'recorded_by' => $this->authorizedUser->id,
            'occurred_at' => '2026-12-08 18:05:00',
        ]);

        // Reprint MUST remain 100% identical to snapshot!
        $reprintResp = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.layer-control-reports.print', $report));
        $reprintResp->assertOk()
            ->assertSee('LCR-20261208-0001')
            ->assertSee('Elbow P4')
            ->assertSee('Operator Joko')
            ->assertSee('150')
            ->assertDontSee('CHANGED LIVE NAME')
            ->assertDontSee('CHANGED OPERATOR')
            ->assertDontSee('999');
    }

    public function test_confirmation_rejects_atomically_if_rack_or_layer1_invalid(): void
    {
        $valid = $this->makeTree($this->fittingLine, 20, $this->rack5->id);
        $wrongRack = $this->makeTree($this->fittingLine, 20, $this->rack6->id);

        LostWaxScanEvent::create([
            'tree_id' => $valid->id,
            'barcode' => $valid->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);
        LostWaxScanEvent::create([
            'tree_id' => $wrongRack->id,
            'barcode' => $wrongRack->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => '2026-12-08 08:00:00',
        ]);

        $this->actingAs($this->authorizedUser)
            ->post(route('lost-wax.layer-control-reports.confirm'), [
                'rack_id' => $this->rack5->id,
                'entry_date' => '2026-12-08',
                'sand_formula_option' => 'ZIRCON',
                'tree_ids' => [$valid->id, $wrongRack->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, LostWaxLayerControlReport::count());
    }
}
