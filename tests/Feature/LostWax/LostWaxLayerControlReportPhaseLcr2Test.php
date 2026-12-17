<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportRevision;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LayerControlReportService;
use Carbon\Carbon;
use Database\Seeders\LostWaxLayerControlReportRevisionPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxLayerControlReportPhaseLcr2Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminPpic;

    protected User $unauthorizedSpv;

    protected User $unauthorizedAdmin;

    protected LayerControlReportService $service;

    protected static int $seq = 7100;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);

        Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web'])->syncPermissions([$accessPlanning, $accessExecution]);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->syncPermissions([$accessPlanning, $accessExecution]);
        Role::firstOrCreate(['name' => 'spv', 'guard_name' => 'web'])->syncPermissions([$accessExecution]);

        $this->adminPpic = User::factory()->create([
            'name' => 'Admin PPIC PF',
            'email' => 'adminppicpf@peroniks.com',
        ]);
        $this->adminPpic->assignRole('admin');

        $this->unauthorizedSpv = User::factory()->create([
            'name' => 'SPV Lapisan',
            'email' => 'spv_lcr@peroniks.com',
        ]);
        $this->unauthorizedSpv->assignRole('spv');

        $this->unauthorizedAdmin = User::factory()->create([
            'name' => 'Other Admin',
            'email' => 'admin_other_lcr@peroniks.com',
        ]);
        $this->unauthorizedAdmin->assignRole('admin');

        $this->seed(LostWaxLayerControlReportRevisionPermissionSeeder::class);

        $this->service = app(LayerControlReportService::class);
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

    protected function createConfirmedReport(?string $sandOption = 'ZIRCON'): LostWaxLayerControlReport
    {
        $seq = self::$seq++;
        $entryDate = '2026-12-08';

        $rack = LostWaxCoatingRack::create([
            'rack_number' => $seq,
            'label' => 'RAK-'.$seq,
            'status' => 'active',
        ]);

        $plan = ProductionPlan::create([
            'code' => 'FIT-LCR-'.$seq,
            'customer' => 'CUST-LCR',
            'item_code' => 'ITEM-'.$seq,
            'item_name' => 'Elbow 2 Inch',
            'aisi' => 'CF8M',
            'size' => '2 Inch',
            'weight' => 1.5,
            'po_number' => 'PO-'.$seq,
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-'.$seq,
            'scheduled_date' => $entryDate,
            'status' => 'ISSUED',
            'created_by' => $this->adminPpic->id,
        ]);

        $line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 100,
            'execution_status' => 'COMPLETED',
        ]);

        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'rack_id' => $rack->id,
            'tree_number' => $seq,
            'barcode' => 'LWT-LCR2-'.$seq,
            'quantity' => 50,
            'current_stage' => 'layer_2',
            'status' => 'generated',
            'require_layer_7' => false,
            'production_date' => $entryDate,
            'family_code' => '1',
            'daily_sequence' => $seq,
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_1',
            'result' => 'success',
            'operator_id' => $this->adminPpic->id,
            'scanned_at' => Carbon::parse($entryDate.' 08:30:00', LayerControlReportService::TIMEZONE),
        ]);

        return $this->service->confirmReport($rack->id, $entryDate, [$tree->id], $this->adminPpic, null, $sandOption);
    }

    public function test_sand_formula_resolution_for_zircon_aurora_manual_and_invalid_option(): void
    {
        $options = $this->service->getSandFormulaOptions();
        $this->assertArrayHasKey('ZIRCON', $options);
        $this->assertArrayHasKey('AURORA', $options);
        $this->assertArrayHasKey('MANUAL', $options);

        $this->assertSame([
            1 => 'ZIRCON',
            2 => 'ZIRCON / 60 S',
            3 => '60 S / 35 S',
            4 => '60 S / 35 S / 22 S',
            5 => '35 S / 22 S',
            6 => '22 S / MF',
            7 => 'MF',
        ], $this->service->resolveSandFormula('ZIRCON'));

        $this->assertSame([
            1 => 'AURORA',
            2 => '60 S / 35 S',
            3 => '35 S',
            4 => '35 S / 22 S',
            5 => '22 S',
            6 => '22 S / MF',
            7 => 'MF',
        ], $this->service->resolveSandFormula('aurora'));

        $this->assertSame([
            1 => '',
            2 => '',
            3 => '',
            4 => '',
            5 => '',
            6 => '',
            7 => '',
        ], $this->service->resolveSandFormula('MANUAL'));

        $this->expectException(InvalidArgumentException::class);
        $this->service->resolveSandFormula('INVALID_FORMULA');
    }

    public function test_revision_requires_explicit_admin_ppic_permission_and_non_empty_reason(): void
    {
        $this->restoreStrictSpatieGate();

        $report = $this->createConfirmedReport('ZIRCON');

        // Unauthorized SPV & non-designated Admin cannot revise
        foreach ([$this->unauthorizedSpv, $this->unauthorizedAdmin] as $unauth) {
            try {
                $this->service->createRevision($report, 'AURORA', 'Alasan tidak sah', $unauth);
                $this->fail('Expected AuthorizationException for '.$unauth->email);
            } catch (AuthorizationException $e) {
                $this->assertStringContainsString('izin', $e->getMessage());
            }
        }

        // Empty reason rejected
        $this->expectException(InvalidArgumentException::class);
        $this->service->createRevision($report, 'AURORA', '   ', $this->adminPpic);
    }

    public function test_authorized_admin_ppic_creates_append_only_revisions_with_idempotency_and_immutable_snapshots(): void
    {
        $this->restoreStrictSpatieGate();

        $report = $this->createConfirmedReport('ZIRCON');
        $originalTotalPcs = $report->total_pcs;
        $originalItem = $report->items->first();

        // Rev. 00 created automatically with initial sand_formula_option
        $rev0 = $this->service->getActiveRevision($report);
        $this->assertNotNull($rev0);
        $this->assertEquals(0, $rev0->revision_number);
        $this->assertEquals('Rev. 00', $rev0->revision_code);
        $this->assertEquals('ZIRCON', $rev0->new_sand_option);

        // Simulate printing and live defect mutation AFTER confirmation
        $this->actingAs($this->adminPpic)
            ->get(route('lost-wax.layer-control-reports.print', $report))
            ->assertOk();

        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $originalItem->lost_wax_tree_id,
            'stage' => 'layer_2',
            'defect_qty' => 10,
            'defect_reason' => 'Live defect after report confirmation',
            'recorded_by' => $this->adminPpic->id,
            'occurred_at' => Carbon::now(),
        ]);

        // Revision 1 (after print!) with idempotency_key
        $rev1 = $this->service->createRevision(
            $report,
            'AURORA',
            'Koreksi formula pasir ke Aurora sesuai aktual lantai produksi',
            $this->adminPpic,
            'lcr-rev-key-001'
        );

        $this->assertEquals(1, $rev1->revision_number);
        $this->assertEquals('Rev. 01', $rev1->revision_code);
        $this->assertEquals('ZIRCON', $rev1->previous_sand_option);
        $this->assertEquals('AURORA', $rev1->new_sand_option);
        $this->assertEquals($this->adminPpic->id, $rev1->revised_by);
        $this->assertEquals($this->adminPpic->name, $rev1->revised_by_name_snapshot);
        $this->assertEquals($originalTotalPcs, $rev1->snapshot_payload['totals']['total_pcs']);
        $this->assertEquals(50, $rev1->snapshot_payload['grouped_rows'][0]['layers'][2]); // Live defect NOT recalculated!
        $this->assertEquals('AURORA', $rev1->snapshot_payload['sand_values'][1]);

        // Idempotent retry returns same Rev. 01 without duplicating
        $retryRev1 = $this->service->createRevision(
            $report,
            'AURORA',
            'Koreksi formula pasir ke Aurora sesuai aktual lantai produksi',
            $this->adminPpic,
            'lcr-rev-key-001'
        );
        $this->assertEquals($rev1->id, $retryRev1->id);
        $this->assertCount(2, $this->service->getRevisionHistory($report));

        // Mismatched idempotency payload rejected
        try {
            $this->service->createRevision($report, 'MANUAL', 'Mismatch test', $this->adminPpic, 'lcr-rev-key-001');
            $this->fail('Expected InvalidArgumentException on mismatched idempotency key');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Idempotency key', $e->getMessage());
        }

        // Revision 2 -> MANUAL
        $rev2 = $this->service->createRevision($report, 'MANUAL', 'Pengisian manual di lapangan', $this->adminPpic, 'lcr-rev-key-002');
        $this->assertEquals(2, $rev2->revision_number);
        $this->assertEquals('Rev. 02', $rev2->revision_code);
        $this->assertEquals('AURORA', $rev2->previous_sand_option);
        $this->assertEquals('MANUAL', $rev2->new_sand_option);
        $this->assertEquals('', $rev2->snapshot_payload['sand_values'][1]);

        // Active revision is Rev. 02; original header/items/layers remain untouched
        $this->assertEquals($rev2->id, $this->service->getActiveRevision($report)->id);
        $this->assertEquals('ZIRCON', $report->fresh()->sand_formula_option);
        $this->assertEquals($originalTotalPcs, $report->fresh()->total_pcs);

        // Revision model itself is immutable
        try {
            $rev1->update(['new_sand_option' => 'MANUAL']);
            $this->fail('Expected LogicException on revision update');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            $rev1->delete();
            $this->fail('Expected LogicException on revision delete');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }

    public function test_historical_report_with_null_sand_option_remains_compatible_on_revision(): void
    {
        $this->restoreStrictSpatieGate();

        // Simulate legacy report confirmed without sand_formula_option and without Rev. 00 row
        $legacyReport = $this->createConfirmedReport(null);
        $this->assertNull($legacyReport->sand_formula_option);
        $this->assertNull($this->service->getActiveRevision($legacyReport));
        $this->assertCount(0, $this->service->getRevisionHistory($legacyReport));

        // Revising historical report materializes Rev. 00 (LEGACY_UNSPECIFIED) + Rev. 01
        $rev1 = $this->service->createRevision(
            $legacyReport,
            'ZIRCON',
            'Penetapan formula ZIRCON untuk laporan historis',
            $this->adminPpic
        );

        $history = $this->service->getRevisionHistory($legacyReport);
        $this->assertCount(2, $history);
        $this->assertEquals(0, $history[0]->revision_number);
        $this->assertEquals(LostWaxLayerControlReportRevision::SAND_LEGACY_UNSPECIFIED, $history[0]->new_sand_option);
        $this->assertNull($history[0]->snapshot_payload['sand_values']);

        $this->assertEquals(1, $rev1->revision_number);
        $this->assertNull($rev1->previous_sand_option);
        $this->assertEquals('ZIRCON', $rev1->new_sand_option);
        $this->assertEquals('ZIRCON', $rev1->snapshot_payload['sand_values'][1]);
    }

    public function test_revision_idempotency_enforces_report_formula_reason_normalization_and_author(): void
    {
        $this->restoreStrictSpatieGate();

        $report1 = $this->createConfirmedReport('ZIRCON');
        $report2 = $this->createConfirmedReport('ZIRCON');

        $secondAdminPpic = User::factory()->create([
            'name' => 'Admin PPIC 2',
            'email' => 'adminppic2_lcr@peroniks.com',
        ]);
        $secondAdminPpic->assignRole('ppic');
        $secondAdminPpic->givePermissionTo(LayerControlReportService::PERMISSION_REVISE_REPORT);

        $key = 'lcr-22-idm-key-001';
        $rev1 = $this->service->createRevision(
            $report1,
            'AURORA',
            'Koreksi formula pasir lapangan',
            $this->adminPpic,
            $key
        );

        // 1. Whitespace-only difference in reason replays the exact same revision without overwriting reason
        $replay = $this->service->createRevision(
            $report1,
            'AURORA',
            "  Koreksi formula pasir lapangan \n",
            $this->adminPpic,
            $key
        );
        $this->assertEquals($rev1->id, $replay->id);
        $this->assertEquals('Koreksi formula pasir lapangan', $replay->fresh()->revision_reason);
        $this->assertCount(2, $this->service->getRevisionHistory($report1));

        // 2. Same key + different reason -> rejected
        try {
            $this->service->createRevision($report1, 'AURORA', 'Alasan berbeda', $this->adminPpic, $key);
            $this->fail('Expected InvalidArgumentException for different reason');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Idempotency key', $e->getMessage());
        }

        // 3. Same key + different formula -> rejected
        try {
            $this->service->createRevision($report1, 'MANUAL', 'Koreksi formula pasir lapangan', $this->adminPpic, $key);
            $this->fail('Expected InvalidArgumentException for different formula');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Idempotency key', $e->getMessage());
        }

        // 4. Same key + different report -> rejected
        try {
            $this->service->createRevision($report2, 'AURORA', 'Koreksi formula pasir lapangan', $this->adminPpic, $key);
            $this->fail('Expected InvalidArgumentException for different report');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Idempotency key', $e->getMessage());
        }

        // 5. Same key + different author -> rejected
        try {
            $this->service->createRevision($report1, 'AURORA', 'Koreksi formula pasir lapangan', $secondAdminPpic, $key);
            $this->fail('Expected InvalidArgumentException for different author');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Idempotency key', $e->getMessage());
        }
    }
}
