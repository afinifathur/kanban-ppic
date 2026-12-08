<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxLayerControlReportLayer;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LayerControlReportService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxLayerControlReportPhase4HardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private LostWaxCoatingRack $rack5;

    private LostWaxCoatingRack $rack6;

    private LostWaxPrintOrderLine $printLine;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $execPerm = Permission::firstOrCreate(['name' => 'access_execution']);
        $adminRole->givePermissionTo($execPerm);

        $this->admin = User::factory()->create(['name' => 'Confirmer Awal']);
        $this->admin->assignRole($adminRole);

        $this->operator = User::factory()->create(['name' => 'Operator Hardening']);
        $this->rack5 = LostWaxCoatingRack::create(['rack_number' => 5, 'label' => 'RAK-05', 'status' => 'active']);
        $this->rack6 = LostWaxCoatingRack::create(['rack_number' => 6, 'label' => 'RAK-06', 'status' => 'active']);

        $plan = ProductionPlan::create([
            'po_number' => 'PO-HARD-1',
            'code' => 'HARD-01',
            'item_code' => 'ITEM-HARD-1',
            'item_name' => 'Elbow Hardening',
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-HARD',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);
        $this->printLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => 'HARD-01',
            'item_name' => 'Elbow Hardening',
            'aisi' => '304',
            'size' => '1"',
            'qty_ordered' => 100,
        ]);
    }

    private function makeTreeWithLayer1(int $rackId, string $date = '2026-12-08'): LostWaxTree
    {
        $n = $this->seq++;
        $tree = LostWaxTree::create([
            'barcode' => "TR-HARD-{$n}",
            'tree_number' => $n,
            'quantity' => 25,
            'lost_wax_print_order_line_id' => $this->printLine->id,
            'production_date' => $date,
            'family_code' => '1',
            'daily_sequence' => $n,
            'rack_id' => $rackId,
            'status' => 'active',
        ]);
        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->operator->id,
            'scanned_at' => $date.' 08:00:00',
        ]);

        return $tree;
    }

    public function test_report_number_collision_retries_atomically_and_does_not_retry_non_report_number_errors(): void
    {
        $existingTree = $this->makeTreeWithLayer1($this->rack5->id);
        $newTree = $this->makeTreeWithLayer1($this->rack6->id);

        // Confirm first report => LCR-20261208-0001
        $first = app(LayerControlReportService::class)
            ->confirmReport($this->rack5->id, '2026-12-08', [$existingTree->id], $this->admin);
        $this->assertSame('LCR-20261208-0001', $first->report_number);

        // Subclass service that forces a report_number collision on attempt 1, then calls parent on attempt 2
        $retryingService = new class extends LayerControlReportService
        {
            public int $calls = 0;

            protected function generateNextReportNumber(string $dateStr): string
            {
                $this->calls++;
                if ($this->calls === 1) {
                    return 'LCR-20261208-0001'; // Force unique collision on report_number
                }

                return parent::generateNextReportNumber($dateStr);
            }
        };

        $second = $retryingService->confirmReport($this->rack6->id, '2026-12-08', [$newTree->id], $this->admin);
        $this->assertSame(2, $retryingService->calls);
        $this->assertSame('LCR-20261208-0002', $second->report_number);
        $this->assertSame(2, LostWaxLayerControlReport::count());
        $this->assertSame(2, LostWaxLayerControlReportItem::count());
        $this->assertSame(14, LostWaxLayerControlReportLayer::count());

        // Non-report_number QueryException must NOT be retried
        $nonCollisionService = new class extends LayerControlReportService
        {
            public int $calls = 0;

            protected function generateNextReportNumber(string $dateStr): string
            {
                $this->calls++;
                throw new QueryException(
                    'sqlite',
                    'SELECT 1',
                    [],
                    new \Exception('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: lost_wax_layer_control_report_items.lost_wax_tree_id')
                );
            }
        };

        $t3 = $this->makeTreeWithLayer1($this->rack5->id, '2026-12-09');
        try {
            $nonCollisionService->confirmReport($this->rack5->id, '2026-12-09', [$t3->id], $this->admin);
            $this->fail('Expected QueryException');
        } catch (QueryException $e) {
            $this->assertSame(1, $nonCollisionService->calls);
        }
    }

    public function test_confirmer_name_snapshot_remains_unchanged_after_user_rename(): void
    {
        $t1 = $this->makeTreeWithLayer1($this->rack5->id);
        $report = app(LayerControlReportService::class)
            ->confirmReport($this->rack5->id, '2026-12-08', [$t1->id], $this->admin);

        $this->assertSame('Confirmer Awal', $report->confirmed_by_name_snapshot);

        // Rename confirmer account after confirmation
        $this->admin->update(['name' => 'Nama Akun Baru']);

        // View & print as another authorized user so the sidebar doesn't render the logged-in user's renamed profile
        $viewer = User::factory()->create(['name' => 'Viewer Lain']);
        $viewer->assignRole('admin');

        $this->actingAs($viewer)
            ->get(route('lost-wax.layer-control-reports.show', $report))
            ->assertOk()
            ->assertSee('Confirmer Awal')
            ->assertDontSee('Nama Akun Baru');

        $this->actingAs($viewer)
            ->get(route('lost-wax.layer-control-reports.print', $report))
            ->assertOk()
            ->assertSee('Confirmer Awal')
            ->assertDontSee('Nama Akun Baru');
    }

    public function test_header_immutability_prevents_eloquent_update_and_delete(): void
    {
        $t1 = $this->makeTreeWithLayer1($this->rack5->id);
        $report = app(LayerControlReportService::class)
            ->confirmReport($this->rack5->id, '2026-12-08', [$t1->id], $this->admin);

        try {
            $report->update(['total_pcs' => 9999]);
            $this->fail('Expected LogicException on header update');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        $this->expectException(LogicException::class);
        $report->delete();
    }

    public function test_idempotency_key_returns_same_report_for_same_context_and_rejects_different_context(): void
    {
        $t1 = $this->makeTreeWithLayer1($this->rack5->id, '2026-12-08');
        $t2 = $this->makeTreeWithLayer1($this->rack6->id, '2026-12-08');
        $t3 = $this->makeTreeWithLayer1($this->rack5->id, '2026-12-09');

        $service = app(LayerControlReportService::class);
        $r1 = $service->confirmReport($this->rack5->id, '2026-12-08', [$t1->id], $this->admin, 'same-key');
        $r2 = $service->confirmReport($this->rack5->id, '2026-12-08', [$t1->id], $this->admin, 'same-key');
        $this->assertSame($r1->id, $r2->id);
        $this->assertSame(1, LostWaxLayerControlReport::count());

        // Different rack with same idempotency_key => rejected
        try {
            $service->confirmReport($this->rack6->id, '2026-12-08', [$t2->id], $this->admin, 'same-key');
            $this->fail('Expected InvalidArgumentException for different rack');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('konteks laporan berbeda', $e->getMessage());
        }

        // Different entry_date with same idempotency_key => rejected
        try {
            $service->confirmReport($this->rack5->id, '2026-12-09', [$t3->id], $this->admin, 'same-key');
            $this->fail('Expected InvalidArgumentException for different entry_date');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('konteks laporan berbeda', $e->getMessage());
        }

        $this->assertSame(1, LostWaxLayerControlReport::count());
    }
}
