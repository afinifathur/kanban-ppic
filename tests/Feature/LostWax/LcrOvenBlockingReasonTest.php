<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxScanEventVoid;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LcrOvenReadinessService;
use App\Services\LostWax\OvenBatchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LcrOvenBlockingReasonTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private LcrOvenReadinessService $readinessService;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $permExecution = Permission::firstOrCreate([
            'name' => 'access_execution',
            'guard_name' => 'web',
        ]);
        $adminRole = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]);
        $adminRole->givePermissionTo($permExecution);

        $this->user = User::factory()->create(['name' => 'Admin Reason Tester']);
        $this->user->assignRole($adminRole);

        $this->readinessService = app(LcrOvenReadinessService::class);
    }

    private function createLcrWithTree(string $currentStage): array
    {
        $n = $this->seq++;

        $rack = LostWaxCoatingRack::create([
            'rack_number' => $n,
            'label' => 'Coating Rack '.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);

        $report = LostWaxLayerControlReport::create([
            'report_number' => 'LCR-20261216-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'rack_id' => $rack->id,
            'rack_label_snapshot' => $rack->label,
            'entry_date' => '2026-12-16',
            'status' => 'CONFIRMED',
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 20,
            'fitting_tanjek' => 1,
            'fitting_pcs' => 20,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->user->id,
            'confirmed_by' => $this->user->id,
            'confirmed_by_name_snapshot' => $this->user->name,
            'confirmed_at' => now(),
        ]);

        $plan = ProductionPlan::create([
            'po_number' => 'PO-BR-'.$n,
            'code' => 'BR-CODE-'.$n,
            'item_code' => 'ITM-BR-'.$n,
            'item_name' => 'Hex Nipple '.$n,
            'aisi' => '304',
            'size' => '1"',
            'qty_planned' => 100,
            'qty_remaining' => 0,
            'line_number' => $n,
            'weight' => 1.0,
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-BR-'.$n,
            'scheduled_date' => '2026-12-16',
            'status' => 'ISSUED',
            'created_by' => $this->user->id,
        ]);

        $line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'item_name' => $plan->item_name,
            'aisi' => '304',
            'size' => '1"',
            'qty_ordered' => 100,
        ]);

        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $n,
            'daily_sequence' => $n,
            'barcode' => sprintf('990000%04d', $n),
            'production_date' => '2026-12-16',
            'family_code' => '1',
            'quantity' => 20,
            'status' => 'generated',
            'current_stage' => $currentStage,
            'require_layer_7' => false,
            'rack_id' => $rack->id,
        ]);

        LostWaxLayerControlReportItem::create([
            'report_id' => $report->id,
            'lost_wax_tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'production_code_snapshot' => $line->code,
            'item_name_snapshot' => $line->item_name,
            'aisi_snapshot' => '304',
            'size_snapshot' => '1"',
            'product_category' => 'FITTING',
            'original_qty' => 20,
            'total_defect_qty' => 0,
            'isi_qty' => 20,
            'layer_1_qty' => 20,
            'layer_1_at' => '2026-12-16 08:00:00',
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_6',
            'result' => 'success',
            'scanned_qty' => 20,
            'scanned_at' => Carbon::parse('2026-12-16 10:00:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);

        return [$report, $tree];
    }

    public function test_blocking_reasons_reflect_actual_stage_and_preserve_eligibility_rules(): void
    {
        // 1. current_stage = oven
        [$rOven, $tOven] = $this->createLcrWithTree('oven');

        // 2. current_stage = siap_cor + active oven success
        [$rSiapCor, $tSiapCor] = $this->createLcrWithTree('siap_cor');
        LostWaxScanEvent::create([
            'tree_id' => $tSiapCor->id,
            'barcode' => $tSiapCor->barcode,
            'stage' => 'oven',
            'result' => 'success',
            'scanned_qty' => 20,
            'scanned_at' => Carbon::parse('2026-12-16 11:00:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);

        // 3. current_stage = completed + active oven success
        [$rCompleted, $tCompleted] = $this->createLcrWithTree('completed');
        LostWaxScanEvent::create([
            'tree_id' => $tCompleted->id,
            'barcode' => $tCompleted->barcode,
            'stage' => 'oven',
            'result' => 'success',
            'scanned_qty' => 20,
            'scanned_at' => Carbon::parse('2026-12-16 11:05:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);

        // 4. current_stage = hasil_cor + active oven success
        [$rHasilCor, $tHasilCor] = $this->createLcrWithTree('hasil_cor');
        LostWaxScanEvent::create([
            'tree_id' => $tHasilCor->id,
            'barcode' => $tHasilCor->barcode,
            'stage' => 'oven',
            'result' => 'success',
            'scanned_qty' => 20,
            'scanned_at' => Carbon::parse('2026-12-16 11:10:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);

        // 5. Event oven rejected only (layer_6) -> ELIGIBLE
        [$rRejectedOnly, $tRejectedOnly] = $this->createLcrWithTree('layer_6');
        LostWaxScanEvent::create([
            'tree_id' => $tRejectedOnly->id,
            'barcode' => $tRejectedOnly->barcode,
            'stage' => 'oven',
            'result' => 'rejected',
            'scanned_qty' => 20,
            'scanned_at' => Carbon::parse('2026-12-16 09:00:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);

        // 6. Event oven success voided (layer_6) -> ELIGIBLE
        [$rVoidedOven, $tVoidedOven] = $this->createLcrWithTree('layer_6');
        $voidedEvent = LostWaxScanEvent::create([
            'tree_id' => $tVoidedOven->id,
            'barcode' => $tVoidedOven->barcode,
            'stage' => 'oven',
            'result' => 'success',
            'scanned_qty' => 20,
            'scanned_at' => Carbon::parse('2026-12-16 11:15:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);
        LostWaxScanEventVoid::create([
            'scan_event_id' => $voidedEvent->id,
            'voided_by' => $this->user->id,
            'voided_at' => now(),
            'void_reason' => 'Salah scan',
        ]);

        // 7. Active oven success while current_stage = layer_6 -> BLOCKED with fallback reason
        [$rActiveOtherStage, $tActiveOtherStage] = $this->createLcrWithTree('layer_6');
        LostWaxScanEvent::create([
            'tree_id' => $tActiveOtherStage->id,
            'barcode' => $tActiveOtherStage->barcode,
            'stage' => 'oven',
            'result' => 'success',
            'scanned_qty' => 20,
            'scanned_at' => Carbon::parse('2026-12-16 11:20:00', 'Asia/Jakarta'),
            'operator_id' => $this->user->id,
        ]);

        $evals = $this->readinessService->evaluateReports([
            $rOven->id,
            $rSiapCor->id,
            $rCompleted->id,
            $rHasilCor->id,
            $rRejectedOnly->id,
            $rVoidedOven->id,
            $rActiveOtherStage->id,
        ]);

        // Verify exact blocking reasons & ineligibility
        $this->assertFalse($evals[$rOven->id]['is_ready']);
        $this->assertSame('Sudah masuk tahap oven, belum mencapai Siap Cor.', $evals[$rOven->id]['blocking_items'][0]['reason']);

        $this->assertFalse($evals[$rSiapCor->id]['is_ready']);
        $this->assertSame('Sudah selesai oven dan mencapai tahap Siap Cor.', $evals[$rSiapCor->id]['blocking_items'][0]['reason']);

        $this->assertFalse($evals[$rCompleted->id]['is_ready']);
        $this->assertSame('Proses produksi sudah selesai.', $evals[$rCompleted->id]['blocking_items'][0]['reason']);

        $this->assertFalse($evals[$rHasilCor->id]['is_ready']);
        $this->assertSame('Sudah masuk tahap hasil cor.', $evals[$rHasilCor->id]['blocking_items'][0]['reason']);

        $this->assertFalse($evals[$rActiveOtherStage->id]['is_ready']);
        $this->assertSame('Sudah memiliki riwayat oven berhasil.', $evals[$rActiveOtherStage->id]['blocking_items'][0]['reason']);

        // Rejected-only & voided-oven remain ELIGIBLE
        $this->assertTrue($evals[$rRejectedOnly->id]['is_ready']);
        $this->assertEmpty($evals[$rRejectedOnly->id]['blocking_items']);

        $this->assertTrue($evals[$rVoidedOven->id]['is_ready']);
        $this->assertEmpty($evals[$rVoidedOven->id]['blocking_items']);

        // Confirming RFO batch must reject every blocked LCR
        $ovenBatchService = app(OvenBatchService::class);
        foreach ([$rOven, $rSiapCor, $rCompleted, $rHasilCor, $rActiveOtherStage] as $blockedReport) {
            try {
                $ovenBatchService->confirmBatch([$blockedReport->id], $this->user);
                $this->fail("Blocked LCR {$blockedReport->report_number} should not be eligible for RFO");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('belum siap oven', $e->getMessage());
            }
        }

        // UI index page shows clarified reason for siap_cor
        $this->actingAs($this->user)
            ->get(route('lost-wax.oven-batches.index'))
            ->assertOk()
            ->assertSee('Sudah selesai oven dan mencapai tahap Siap Cor.')
            ->assertSee('Sudah masuk tahap oven, belum mencapai Siap Cor.');
    }
}
