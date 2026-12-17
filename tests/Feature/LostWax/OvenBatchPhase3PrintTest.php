<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\LostWaxLayerControlReportItem;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\OvenBatchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OvenBatchPhase3PrintTest extends TestCase
{
    use RefreshDatabase;

    private User $authorizedUser;

    private User $unauthorizedUser;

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

        $this->authorizedUser = User::factory()->create(['name' => 'Admin PPIC Print']);
        $this->authorizedUser->assignRole($adminRole);

        $this->unauthorizedUser = User::factory()->create(['name' => 'Unauthorized Print']);
    }

    private function makeRack(int $num): LostWaxCoatingRack
    {
        return LostWaxCoatingRack::create([
            'rack_number' => $num,
            'label' => 'Coating Rack '.str_pad((string) $num, 2, '0', STR_PAD_LEFT),
            'status' => 'active',
        ]);
    }

    private function makePlan(string $code, string $scope, string $itemName = null): ProductionPlan
    {
        $n = $this->seq++;

        return ProductionPlan::create([
            'po_number' => 'PO-PR-'.$n,
            'code' => $code,
            'item_code' => 'ITEM-'.$n,
            'item_name' => $itemName ?? ('Item '.$code),
            'aisi' => '304',
            'size' => '1"',
            'qty_planned' => 100,
            'qty_remaining' => 0,
            'line_number' => $n,
            'weight' => 1.0,
            'product_scope' => $scope,
        ]);
    }

    private function makeLine(ProductionPlan $plan): LostWaxPrintOrderLine
    {
        $n = $this->seq++;
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-P3-'.$n,
            'scheduled_date' => '2026-12-14',
            'status' => 'ISSUED',
            'created_by' => $this->authorizedUser->id,
        ]);

        return LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 100,
        ]);
    }

    private function makeLcr(int $rackNum, string $entryDate = '2026-12-14'): LostWaxLayerControlReport
    {
        $n = $this->seq++;
        $rack = $this->makeRack($rackNum);

        return LostWaxLayerControlReport::create([
            'report_number' => 'LCR-'.str_replace('-', '', $entryDate).'-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'rack_id' => $rack->id,
            'rack_label_snapshot' => $rack->label,
            'entry_date' => $entryDate,
            'status' => 'CONFIRMED',
            'sand_formula_option' => 'ZIRCON',
            'total_tanjek' => 1,
            'total_pcs' => 20,
            'fitting_tanjek' => 1,
            'fitting_pcs' => 20,
            'flange_tanjek' => 0,
            'flange_pcs' => 0,
            'created_by' => $this->authorizedUser->id,
            'confirmed_by' => $this->authorizedUser->id,
            'confirmed_by_name_snapshot' => $this->authorizedUser->name,
            'confirmed_at' => now(),
        ]);
    }

    private function makeTreeForLcr(
        LostWaxLayerControlReport $report,
        LostWaxPrintOrderLine $line,
        int $qty = 24
    ): LostWaxTree {
        $n = $this->seq++;
        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $n,
            'daily_sequence' => $n,
            'barcode' => sprintf('770000%04d', $n),
            'production_date' => '2026-12-14',
            'family_code' => '1',
            'quantity' => $qty,
            'status' => 'generated',
            'current_stage' => 'layer_6',
            'require_layer_7' => false,
            'rack_id' => $report->rack_id,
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
            'original_qty' => $qty,
            'total_defect_qty' => 0,
            'isi_qty' => $qty,
            'layer_1_qty' => $qty,
            'layer_1_at' => '2026-12-14 08:00:00',
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'layer_6',
            'result' => 'success',
            'scanned_qty' => $qty,
            'scanned_at' => Carbon::parse('2026-12-14 13:30:00', 'Asia/Jakarta'),
            'operator_id' => $this->authorizedUser->id,
        ]);

        return $tree;
    }

    public function test_print_authorization_and_404_behavior(): void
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

        $lcr = $this->makeLcr(501);
        $line = $this->makeLine($this->makePlan('FIT-AUTH', 'FITTING_STAINLESS'));
        $this->makeTreeForLcr($lcr, $line, 20);
        $batch = app(OvenBatchService::class)->confirmBatch([$lcr->id], $this->authorizedUser);

        $this->actingAs($this->unauthorizedUser)
            ->get(route('lost-wax.oven-batches.print', $batch))
            ->assertForbidden();

        $this->actingAs($this->authorizedUser)
            ->get('/lost-wax/oven-batches/999999/print')
            ->assertNotFound();

        $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.oven-batches.print', $batch))
            ->assertOk();
    }

    public function test_print_renders_snapshot_categories_empty_manual_columns_and_performs_zero_writes(): void
    {
        $lcr = $this->makeLcr(502, '2026-12-14');
        $tFit = $this->makeTreeForLcr($lcr, $this->makeLine($this->makePlan('FIT-PRT-1', 'FITTING_STAINLESS', 'HEX NIPPLE 304')), 40);
        $this->makeTreeForLcr($lcr, $this->makeLine($this->makePlan('FLSS-PRT-1', 'FLANGE_STAINLESS', 'SQUARE FLANGE 316')), 32);
        $this->makeTreeForLcr($lcr, $this->makeLine($this->makePlan('FLBS-PRT-1', 'FLANGE_BESI', 'JIS 10K NS')), 10);

        $batch = app(OvenBatchService::class)->confirmBatch([$lcr->id], $this->authorizedUser, 'Catatan cetak A4');

        // Mutate operational tree after confirmation -> must NOT affect print snapshot
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tFit->id,
            'stage' => 'layer_6',
            'defect_qty' => 15,
            'defect_reason' => 'Defect pasca konfirmasi',
            'recorded_by' => $this->authorizedUser->id,
        ]);
        $tFit->update(['quantity' => 888, 'current_stage' => 'oven']);

        $writeQueries = [];
        DB::listen(function ($query) use (&$writeQueries) {
            $sql = ltrim(strtolower($query->sql));
            if (str_starts_with($sql, 'insert') || str_starts_with($sql, 'update') || str_starts_with($sql, 'delete')) {
                $writeQueries[] = $query->sql;
            }
        });

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.oven-batches.print', $batch));

        $response->assertOk();
        $this->assertEmpty($writeQueries, 'Halaman print tidak boleh melakukan query tulis ke database.');

        $html = $response->getContent();
        $response->assertSee('PT. PERONI KARYA SENTRA');
        $response->assertSee('DAFTAR PRODUK SIAP OVEN');
        $response->assertSee($batch->batch_number);
        $response->assertSee('A. FITTING 304');
        $response->assertSee('B. FITTING 316');
        $response->assertSee('C. FLANGE 304');
        $response->assertSee('D. FLANGE 316');
        $response->assertSee('E. FLANGE BESI');
        $response->assertSee('FIT-PRT-1');
        $response->assertSee('FLSS-PRT-1');
        $response->assertSee('FLBS-PRT-1');
        $response->assertSee('FLANGE 304');
        $response->assertSee('Catatan cetak A4');
        $response->assertSee('KA. BAGIAN');
        $response->assertSee('SPV. LAPISAN');
        $response->assertSee('OPERATOR OVEN');
        $response->assertSee('82');
        $response->assertDontSee('888');

        // Verify TUANG, SALDO RANGKAI, and PROSES TGL cells are all empty on data rows
        $this->assertMatchesRegularExpression(
            '/<td class="text-right font-mono font-bold">40<\/td>\s*<td><\/td>\s*<td><\/td>\s*<td><\/td>/',
            $html
        );
    }

    public function test_cancelled_batch_remains_printable_as_historical_document(): void
    {
        $lcr = $this->makeLcr(503);
        $this->makeTreeForLcr($lcr, $this->makeLine($this->makePlan('FIT-CAN', 'FITTING_STAINLESS')), 25);

        $service = app(OvenBatchService::class);
        $batch = $service->confirmBatch([$lcr->id], $this->authorizedUser);
        $cancelled = $service->cancelBatch($batch, $this->authorizedUser, 'Salah pilih LCR');

        $response = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.oven-batches.print', $cancelled));

        $response->assertOk();
        $response->assertSee('DOKUMEN DIBATALKAN');
        $response->assertSee('Salah pilih LCR');
        $response->assertSee($cancelled->batch_number);
        $response->assertSee('FIT-CAN');
    }
}
