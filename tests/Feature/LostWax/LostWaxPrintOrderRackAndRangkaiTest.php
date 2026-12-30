<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxPrintOrderRackAndRangkaiTest extends TestCase
{
    use RefreshDatabase;

    private User $ppicFlangeSs;

    private User $ppicFitting;

    private User $adminUser;

    private static int $seq = 9100;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $ppicRole = Role::firstOrCreate(['name' => 'ppic']);
        $ppicRole->givePermissionTo($permPlanning);

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->givePermissionTo($permPlanning);

        $this->ppicFlangeSs = User::factory()->create([
            'email' => 'ppic_flange_rack@peroniks.com',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlangeSs->assignRole($ppicRole);

        $this->ppicFitting = User::factory()->create([
            'email' => 'ppic_fitting_rack@peroniks.com',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFitting->assignRole($ppicRole);

        $this->adminUser = User::factory()->create([
            'email' => 'admin_rack@peroniks.com',
            'product_scope' => null,
        ]);
        $this->adminUser->assignRole($adminRole);
    }

    private function createPlan(string $code, string $scope = 'FLANGE_STAINLESS', int $qty = 100): ProductionPlan
    {
        $n = self::$seq++;

        return ProductionPlan::create([
            'code' => $code,
            'title' => "Plan Group {$n}",
            'item_code' => "ITM-RK-{$n}",
            'item_name' => "Flange {$code}",
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.50,
            'po_number' => "PO-RK-{$n}",
            'po_quantity' => $qty,
            'qty_planned' => $qty,
            'qty_remaining' => $qty,
            'line_number' => 1,
            'customer' => 'E01',
            'product_scope' => $scope,
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'active',
            'is_closed' => false,
            'created_by' => $this->ppicFlangeSs->id,
        ]);
    }

    public function test_01_migration_adds_nullable_perkiraan_rak_column(): void
    {
        $this->assertTrue(Schema::hasColumn('lost_wax_print_order_lines', 'perkiraan_rak'));
    }

    public function test_02_store_update_storeline_and_whitespace_normalization(): void
    {
        $p1 = $this->createPlan('RK-01');
        $p2 = $this->createPlan('RK-02');
        $p3 = $this->createPlan('RK-03');
        $p4 = $this->createPlan('RK-04');

        // Store with string formats ("1-1", "  A  ", whitespace-only -> null)
        $this->actingAs($this->ppicFlangeSs)
            ->post(route('lost-wax.print-orders.store'), [
                'print_order_number' => 'PC-20261230-0001',
                'scheduled_date' => '2026-12-30',
                'items' => [
                    ['production_plan_id' => $p1->id, 'qty_ordered' => 60, 'isi_per_tanjek' => 10, 'perkiraan_rak' => '1-1'],
                    ['production_plan_id' => $p2->id, 'qty_ordered' => 40, 'isi_per_tanjek' => 8, 'perkiraan_rak' => '  A  '],
                    ['production_plan_id' => $p3->id, 'qty_ordered' => 30, 'isi_per_tanjek' => null, 'perkiraan_rak' => '   '],
                ],
            ])
            ->assertRedirect();

        $order = LostWaxPrintOrder::where('print_order_number', 'PC-20261230-0001')->firstOrFail();
        $lines = $order->lines()->orderBy('id')->get();

        $this->assertSame('1-1', $lines[0]->perkiraan_rak);
        $this->assertSame('A', $lines[1]->perkiraan_rak);
        $this->assertNull($lines[2]->perkiraan_rak);

        // Update changes perkiraan_rak without overwriting qty_ordered or isi_per_tanjek
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order), [
                'print_order_number' => 'PC-20261230-0001',
                'scheduled_date' => '2026-12-30',
                'items' => [
                    ['id' => $lines[0]->id, 'qty_ordered' => 60, 'isi_per_tanjek' => 10, 'perkiraan_rak' => '1-2'],
                    ['id' => $lines[1]->id, 'qty_ordered' => 40, 'isi_per_tanjek' => 8, 'perkiraan_rak' => 'B'],
                    ['id' => $lines[2]->id, 'qty_ordered' => 30, 'isi_per_tanjek' => null, 'perkiraan_rak' => '1'],
                ],
            ])
            ->assertRedirect();

        $lines[0]->refresh();
        $lines[1]->refresh();
        $lines[2]->refresh();
        $this->assertSame('1-2', $lines[0]->perkiraan_rak);
        $this->assertSame(60, $lines[0]->qty_ordered);
        $this->assertSame(10, $lines[0]->isi_per_tanjek);
        $this->assertSame('B', $lines[1]->perkiraan_rak);
        $this->assertSame('1', $lines[2]->perkiraan_rak);

        // storeLine saves perkiraan_rak
        $this->actingAs($this->ppicFlangeSs)
            ->post(route('lost-wax.print-orders.lines.store', $order), [
                'production_plan_id' => $p4->id,
                'qty_ordered' => 25,
                'isi_per_tanjek' => 5,
                'perkiraan_rak' => ' 2 ',
            ])
            ->assertRedirect();

        $line4 = $order->lines()->where('production_plan_id', $p4->id)->firstOrFail();
        $this->assertSame('2', $line4->perkiraan_rak);
    }

    public function test_03_show_displays_rack_and_both_print_buttons_with_authorization(): void
    {
        $p1 = $this->createPlan('RK-SHOW-1');
        $order = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-20261230-0002',
            'scheduled_date' => '2026-12-30',
            'status' => 'ISSUED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);
        $order->lines()->create([
            'production_plan_id' => $p1->id,
            'qty_ordered' => 50,
            'isi_per_tanjek' => 10,
            'perkiraan_rak' => '1-1',
            'code' => $p1->code,
            'customer' => $p1->customer,
            'item_name' => $p1->item_name,
            'size' => $p1->size,
            'aisi' => $p1->aisi,
        ]);

        // Authorized PPIC owner & Admin can view show + access print-rangkai
        $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.show', $order))
            ->assertOk()
            ->assertSee('RAK 1-1')
            ->assertSee('Print Dokumen Cetak')
            ->assertSee('Print Dokumen Rangkai')
            ->assertSee(route('lost-wax.print-orders.print', $order), false)
            ->assertSee(route('lost-wax.print-orders.print-rangkai', $order), false);

        $this->actingAs($this->adminUser)
            ->get(route('lost-wax.print-orders.print-rangkai', $order))
            ->assertOk();

        // Cross-scope PPIC cannot access print-rangkai
        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.print-orders.print-rangkai', $order))
            ->assertForbidden();
    }

    public function test_04_print_rangkai_includes_completed_zero_outstanding_items_groups_sorts_and_computes_subtotals(): void
    {
        $p1 = $this->createPlan('RK-G-1');
        $p2 = $this->createPlan('RK-G-1B');
        $p3 = $this->createPlan('RK-G-1-1');
        $p4 = $this->createPlan('RK-G-2');
        $p5 = $this->createPlan('RK-G-A');
        $p6 = $this->createPlan('RK-G-NULL');

        $order = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-20261230-0003',
            'scheduled_date' => '2026-12-30',
            'status' => 'COMPLETED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);

        // Item 1: COMPLETED (qty_outstanding = 0), RAK 1 -> MUST STILL APPEAR in Print Dokumen Rangkai!
        $order->lines()->create([
            'production_plan_id' => $p1->id,
            'qty_ordered' => 60,
            'isi_per_tanjek' => 10, // est = 6,00
            'perkiraan_rak' => '1',
            'qty_executed_good' => 60,
            'qty_executed_defect' => 0,
            'execution_status' => 'COMPLETED',
            'code' => $p1->code,
            'customer' => $p1->customer,
            'item_name' => $p1->item_name,
            'size' => $p1->size,
            'aisi' => $p1->aisi,
        ]);

        // Item 2: Also RAK 1 -> merged into RAK 1
        $order->lines()->create([
            'production_plan_id' => $p2->id,
            'qty_ordered' => 55,
            'isi_per_tanjek' => 5, // est = 11,00 -> subtotal RAK 1 = 115 pcs, 17,00
            'perkiraan_rak' => '1',
            'code' => $p2->code,
            'customer' => $p2->customer,
            'item_name' => $p2->item_name,
            'size' => $p2->size,
            'aisi' => $p2->aisi,
        ]);

        // Item 3: RAK 1-1
        $order->lines()->create([
            'production_plan_id' => $p3->id,
            'qty_ordered' => 50,
            'isi_per_tanjek' => 10, // est = 5,00
            'perkiraan_rak' => '1-1',
            'code' => $p3->code,
            'customer' => $p3->customer,
            'item_name' => $p3->item_name,
            'size' => $p3->size,
            'aisi' => $p3->aisi,
        ]);

        // Item 4: RAK 2
        $order->lines()->create([
            'production_plan_id' => $p4->id,
            'qty_ordered' => 45,
            'isi_per_tanjek' => 3, // est = 15,00
            'perkiraan_rak' => '2',
            'code' => $p4->code,
            'customer' => $p4->customer,
            'item_name' => $p4->item_name,
            'size' => $p4->size,
            'aisi' => $p4->aisi,
        ]);

        // Item 5: RAK A
        $order->lines()->create([
            'production_plan_id' => $p5->id,
            'qty_ordered' => 26,
            'isi_per_tanjek' => 2, // est = 13,00
            'perkiraan_rak' => 'A',
            'code' => $p5->code,
            'customer' => $p5->customer,
            'item_name' => $p5->item_name,
            'size' => $p5->size,
            'aisi' => $p5->aisi,
        ]);

        // Item 6: NULL perkiraan_rak & NULL isi_per_tanjek -> BELUM DITENTUKAN at the end
        $order->lines()->create([
            'production_plan_id' => $p6->id,
            'qty_ordered' => 20,
            'isi_per_tanjek' => null,
            'perkiraan_rak' => null,
            'code' => $p6->code,
            'customer' => $p6->customer,
            'item_name' => $p6->item_name,
            'size' => $p6->size,
            'aisi' => $p6->aisi,
        ]);

        // Print Dokumen Cetak existing rejects when all lines are completed, wait - p2..p6 are outstanding so print() works for them
        // Print Dokumen Rangkai includes ALL 6 items (including COMPLETED p1 with qty_outstanding = 0)
        $res = $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.print-rangkai', $order))
            ->assertOk()
            ->assertSee('FORM LAPORAN KERJA RANGKAI LILIN')
            ->assertDontSee('FORM SETTING MESIN CETAK')
            ->assertSee('RK-G-1')
            ->assertSee('RK-G-1B')
            ->assertSee('RK-G-1-1')
            ->assertSee('RK-G-2')
            ->assertSee('RK-G-A')
            ->assertSee('RK-G-NULL')
            ->assertSee('SUBTOTAL RAK 1')
            ->assertSee('17,00')
            ->assertSee('TOTAL KESELURUHAN')
            ->assertSee('256') // 60+55+50+45+26+20 = 256
            ->assertSee('50,00*') // 6+11+5+15+13 = 50,00 with * for missing isi_per_tanjek on p6
            ->assertDontSee('Operator Cetak Lilin')
            ->assertSee('Supervisor (SPV)')
            ->assertSee('Admin PPIC');

        // Verify natural sort order: RAK 1 < RAK 1-1 < RAK 2 < RAK A < BELUM DITENTUKAN
        $html = $res->getContent();
        $pos1 = strpos($html, 'RAK 1');
        $pos11 = strpos($html, 'RAK 1-1');
        $pos2 = strpos($html, 'RAK 2');
        $posA = strpos($html, 'RAK A');
        $posNull = strpos($html, 'BELUM DITENTUKAN');

        $this->assertNotFalse($pos1);
        $this->assertNotFalse($pos11);
        $this->assertNotFalse($pos2);
        $this->assertNotFalse($posA);
        $this->assertNotFalse($posNull);
        $this->assertLessThan($pos11, $pos1);
        $this->assertLessThan($pos2, $pos11);
        $this->assertLessThan($posA, $pos2);
        $this->assertLessThan($posNull, $posA);
    }

    public function test_05_print_rangkai_auto_populates_hasil_from_partial_and_multiple_executions_without_double_counting(): void
    {
        $p1 = $this->createPlan('RK-H-COMP', 'FLANGE_STAINLESS', 1100);
        $p2 = $this->createPlan('RK-H-PART', 'FLANGE_STAINLESS', 800);
        $p3 = $this->createPlan('RK-H-NONE', 'FLANGE_STAINLESS', 220);

        $order = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-20261230-0004',
            'scheduled_date' => '2026-12-30',
            'status' => 'PARTIALLY_COMPLETED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);

        // 1. Completed item: 1,100 ordered, 1,050 good, 50 defect -> HASIL shows 1,050 (NOT 1,100)
        $order->lines()->create([
            'production_plan_id' => $p1->id,
            'qty_ordered' => 1100,
            'isi_per_tanjek' => 20,
            'perkiraan_rak' => '1',
            'qty_executed_good' => 1050,
            'qty_executed_defect' => 50,
            'qty_actual_good' => 1050,
            'qty_actual_defect' => 50,
            'execution_status' => 'COMPLETED',
            'code' => $p1->code,
            'customer' => $p1->customer,
            'item_name' => $p1->item_name,
            'size' => $p1->size,
            'aisi' => $p1->aisi,
        ]);

        // 2. Partial item with 2 FINALIZED executions (300 + 250 = 550) via PrintExecutionService
        $linePartial = $order->lines()->create([
            'production_plan_id' => $p2->id,
            'qty_ordered' => 800,
            'isi_per_tanjek' => 20,
            'perkiraan_rak' => '1',
            'code' => $p2->code,
            'customer' => $p2->customer,
            'item_name' => $p2->item_name,
            'size' => $p2->size,
            'aisi' => $p2->aisi,
        ]);
        $execService = app(\App\Services\PrintExecutionService::class);
        $e1 = $execService->record($linePartial, ['qty_good' => 300, 'qty_defect' => 0, 'execution_date' => '2026-12-30'], $this->ppicFlangeSs->id);
        $execService->finalize($e1);
        $e2 = $execService->record($linePartial, ['qty_good' => 250, 'qty_defect' => 10, 'execution_date' => '2026-12-30'], $this->ppicFlangeSs->id);
        $execService->finalize($e2);

        // 3. Unrecorded item: no outcome yet -> HASIL shows '-'
        $order->lines()->create([
            'production_plan_id' => $p3->id,
            'qty_ordered' => 220,
            'isi_per_tanjek' => 20,
            'perkiraan_rak' => '2',
            'code' => $p3->code,
            'customer' => $p3->customer,
            'item_name' => $p3->item_name,
            'size' => $p3->size,
            'aisi' => $p3->aisi,
        ]);

        $res = $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.print-rangkai', $order))
            ->assertOk()
            ->assertSee('1,050')
            ->assertSee('550')
            ->assertDontSee('1,100</td><td class="border border-black text-center"></td>', false) // 1,100 is not in HASIL
            ->assertDontSee('Operator Cetak Lilin')
            ->assertSee('Supervisor (SPV)')
            ->assertSee('Admin PPIC')
            ->assertSee('2,120'); // Grand total qty_ordered = 1100+800+220 unchanged

        $html = $res->getContent();
        // Verify RK-H-NONE row has '-' in HASIL and blank RUSAK
        $this->assertMatchesRegularExpression('/RK-H-NONE.*?<td[^>]*text-right font-mono font-bold">-<\/td>\s*<td[^>]*><\/td>/s', $html);
    }

    public function test_06_print_rangkai_calculates_total_berat_and_total_bruto_per_rack_and_grand_total(): void
    {
        // 1. RAK 1: Flange SS (weight=1.00, bruto=1.20), qty_ordered=100, qty_executed_good=80 -> Total Berat=100.00, Total Bruto=120.00 (uses qty_ordered, NOT 80!)
        $p1 = $this->createPlan('RK-BR-1', 'FLANGE_STAINLESS', 100);
        $p1->update(['weight' => 1.00]);

        // 2. RAK 1: Fitting SS (weight=2.00, bruto=1.45), qty_ordered=50 -> Total Berat=100.00, Total Bruto=145.00
        // Subtotal RAK 1: qty=150, weight=200.00, bruto=265.00
        $p2 = $this->createPlan('RK-BR-2', 'FITTING_STAINLESS', 50);
        $p2->update(['weight' => 2.00]);

        // 3. BELUM DITENTUKAN: Flange SS (weight=0.50, bruto=1.20), qty_ordered=40 -> Total Berat=20.00, Total Bruto=24.00
        $p3 = $this->createPlan('RK-BR-3', 'FLANGE_STAINLESS', 40);
        $p3->update(['weight' => 0.50]);

        // 4. RAK 2: Missing weight (weight=null) -> BERAT TIDAK TERSEDIA, excluded from bruto, triggers ESTIMASI BELUM LENGKAP
        $p4 = $this->createPlan('RK-BR-NULL', 'FLANGE_STAINLESS', 20);
        $p4->update(['weight' => null]);

        $order = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-20261230-0005',
            'scheduled_date' => '2026-12-30',
            'status' => 'PARTIALLY_COMPLETED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);

        $order->lines()->create([
            'production_plan_id' => $p1->id,
            'qty_ordered' => 100,
            'isi_per_tanjek' => 10,
            'perkiraan_rak' => '1',
            'qty_executed_good' => 80,
            'qty_actual_good' => 80,
            'code' => $p1->code,
            'customer' => $p1->customer,
            'item_name' => $p1->item_name,
            'size' => $p1->size,
            'aisi' => $p1->aisi,
        ]);
        $order->lines()->create([
            'production_plan_id' => $p2->id,
            'qty_ordered' => 50,
            'isi_per_tanjek' => 10,
            'perkiraan_rak' => '1',
            'code' => $p2->code,
            'customer' => $p2->customer,
            'item_name' => $p2->item_name,
            'size' => $p2->size,
            'aisi' => $p2->aisi,
        ]);
        $order->lines()->create([
            'production_plan_id' => $p3->id,
            'qty_ordered' => 40,
            'isi_per_tanjek' => 10,
            'perkiraan_rak' => null,
            'code' => $p3->code,
            'customer' => $p3->customer,
            'item_name' => $p3->item_name,
            'size' => $p3->size,
            'aisi' => $p3->aisi,
        ]);
        $order->lines()->create([
            'production_plan_id' => $p4->id,
            'qty_ordered' => 20,
            'isi_per_tanjek' => 10,
            'perkiraan_rak' => '2',
            'code' => $p4->code,
            'customer' => $p4->customer,
            'item_name' => $p4->item_name,
            'size' => $p4->size,
            'aisi' => $p4->aisi,
        ]);

        $res = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.print-orders.print-rangkai', $order))
            ->assertOk()
            ->assertSee('TOTAL<br>BRUTO<br>(KG)', false)
            ->assertSee('120.00') // p1 bruto (100 * 1.00 * 1.20)
            ->assertSee('145.00') // p2 bruto (50 * 2.00 * 1.45)
            ->assertSee('265.00') // subtotal RAK 1 bruto
            ->assertSee('24.00')  // BELUM DITENTUKAN bruto
            ->assertSee('220.00') // grand total weight (100 + 100 + 20)
            ->assertSee('289.00') // grand total bruto (265 + 24)
            ->assertSee('BERAT TIDAK TERSEDIA')
            ->assertSee('ESTIMASI BELUM LENGKAP');

        $this->assertSame(220.0, $res->viewData('grandTotalWeight'));
        $this->assertSame(289.0, $res->viewData('grandTotalBruto'));
    }
}
