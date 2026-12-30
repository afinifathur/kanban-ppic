<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxPrintExecution;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxPrintOrderLineRackAllocation;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxPrintOrderParentChildRackTest extends TestCase
{
    use RefreshDatabase;

    private User $ppicFlangeSs;

    private User $adminUser;

    private static int $seq = 9400;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $ppicRole = Role::firstOrCreate(['name' => 'ppic']);
        $ppicRole->givePermissionTo($permPlanning);

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->givePermissionTo($permPlanning);

        $this->ppicFlangeSs = User::factory()->create([
            'email' => 'ppic_flange_pc@peroniks.com',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlangeSs->assignRole($ppicRole);

        $this->adminUser = User::factory()->create([
            'email' => 'admin_pc@peroniks.com',
            'product_scope' => null,
        ]);
        $this->adminUser->assignRole($adminRole);
    }

    private function createPlan(string $code, int $qty = 220, float $weight = 1.00): ProductionPlan
    {
        $n = self::$seq++;

        return ProductionPlan::create([
            'code' => $code,
            'title' => "Plan Group {$n}",
            'item_code' => "ITM-PC-{$n}",
            'item_name' => "Flange {$code}",
            'aisi' => '304',
            'size' => '2"',
            'weight' => $weight,
            'po_number' => "PO-PC-{$n}",
            'po_quantity' => $qty,
            'qty_planned' => $qty,
            'qty_remaining' => $qty,
            'line_number' => 1,
            'customer' => 'E01',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'active',
            'is_closed' => false,
            'created_by' => $this->ppicFlangeSs->id,
        ]);
    }

    private function createDraftOrderWithLine(ProductionPlan $plan, int $qtyOrdered = 180, int $isiPerTanjek = 12, ?string $rak = '1'): array
    {
        $n = self::$seq++;
        $order = LostWaxPrintOrder::create([
            'print_order_number' => "PC-20261230-{$n}",
            'scheduled_date' => '2026-12-30',
            'status' => 'DRAFT',
            'created_by' => $this->ppicFlangeSs->id,
        ]);

        $line = $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => $qtyOrdered,
            'isi_per_tanjek' => $isiPerTanjek,
            'perkiraan_rak' => $rak,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'size' => $plan->size,
            'aisi' => $plan->aisi,
        ]);

        return [$order, $line];
    }

    public function test_01_table_exists_and_parent_child_split_update_cancel_and_atomic_rollback(): void
    {
        $this->assertTrue(Schema::hasTable('lost_wax_print_order_line_rack_allocations'));

        $plan = $this->createPlan('2611UN291', 220, 1.00);
        [$order, $line] = $this->createDraftOrderWithLine($plan, 180, 12, '1');

        // 1. Validation rejects sum < parent (100 + 50 != 180) and sum > parent (100 + 90 != 180)
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order), [
                'print_order_number' => $order->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $line->id,
                    'qty_ordered' => 180,
                    'isi_per_tanjek' => 12,
                    'perkiraan_rak' => '1',
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => '1', 'qty_allocated' => 100],
                        ['perkiraan_rak' => '2', 'qty_allocated' => 50],
                    ],
                ]],
            ])
            ->assertSessionHasErrors('items');
        $this->assertCount(0, $line->fresh()->rackAllocations);

        // Atomic rollback: changing parent qty_ordered to 200 while child sum is 180 MUST NOT save 200 to parent!
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order), [
                'print_order_number' => $order->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $line->id,
                    'qty_ordered' => 200,
                    'isi_per_tanjek' => 12,
                    'perkiraan_rak' => '1',
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => '1', 'qty_allocated' => 144],
                        ['perkiraan_rak' => '2', 'qty_allocated' => 36],
                    ],
                ]],
            ])
            ->assertSessionHasErrors('items');
        $this->assertSame(180, $line->fresh()->qty_ordered);
        $this->assertCount(0, $line->fresh()->rackAllocations);

        // 2. Valid split: 144 (Rak 1) + 36 (Rak 2) = 180
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order), [
                'print_order_number' => $order->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $line->id,
                    'qty_ordered' => 180,
                    'isi_per_tanjek' => 12,
                    'perkiraan_rak' => '1',
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => ' 1 ', 'qty_allocated' => 144],
                        ['perkiraan_rak' => '2', 'qty_allocated' => 36],
                    ],
                ]],
            ])
            ->assertRedirect();

        $allocs = $line->fresh()->rackAllocations;
        $this->assertCount(2, $allocs);
        $this->assertSame('1', $allocs[0]->perkiraan_rak);
        $this->assertSame(144, $allocs[0]->qty_allocated);
        $this->assertSame('2', $allocs[1]->perkiraan_rak);
        $this->assertSame(36, $allocs[1]->qty_allocated);

        // Non-multiple of isi_per_tanjek (100 + 80 = 180) + adding 3rd child (60 + 60 + 60 = 180) is also valid
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order), [
                'print_order_number' => $order->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $line->id,
                    'qty_ordered' => 180,
                    'isi_per_tanjek' => 12,
                    'perkiraan_rak' => '1',
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => '1', 'qty_allocated' => 60],
                        ['perkiraan_rak' => '2', 'qty_allocated' => 60],
                        ['perkiraan_rak' => 'A', 'qty_allocated' => 60],
                    ],
                ]],
            ])
            ->assertRedirect();
        $this->assertCount(3, $line->fresh()->rackAllocations);

        // Show page displays child breakdown
        $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.show', $order))
            ->assertOk()
            ->assertSee('RAK 1')
            ->assertSee('RAK 2')
            ->assertSee('RAK A')
            ->assertSee('60 pcs');

        // 3. Cancel split -> deletes children, preserves parent perkiraan_rak ('1')
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order), [
                'print_order_number' => $order->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $line->id,
                    'qty_ordered' => 180,
                    'isi_per_tanjek' => 12,
                    'perkiraan_rak' => '1',
                    'split_mode' => 'single',
                ]],
            ])
            ->assertRedirect();

        $line->refresh();
        $this->assertCount(0, $line->rackAllocations);
        $this->assertSame('1', $line->perkiraan_rak);
    }

    public function test_02_guards_reject_split_when_not_draft_or_has_execution_or_actual_history(): void
    {
        $plan1 = $this->createPlan('GRD-EXEC', 100);
        [$order1, $line1] = $this->createDraftOrderWithLine($plan1, 100, 10, '1');

        // Case A: Parent has LostWaxPrintExecution record
        LostWaxPrintExecution::create([
            'lost_wax_print_order_line_id' => $line1->id,
            'execution_date' => '2026-12-30',
            'qty_gross_output' => 40,
            'qty_good' => 40,
            'qty_defect' => 0,
            'status' => 'DRAFT',
            'recorded_by' => $this->ppicFlangeSs->id,
            'recorded_at' => now(),
        ]);

        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order1), [
                'print_order_number' => $order1->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $line1->id,
                    'qty_ordered' => 100,
                    'isi_per_tanjek' => 10,
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => '1', 'qty_allocated' => 50],
                        ['perkiraan_rak' => '2', 'qty_allocated' => 50],
                    ],
                ]],
            ])
            ->assertSessionHasErrors('items');
        $this->assertCount(0, $line1->fresh()->rackAllocations);

        // Case B: Legacy actual history (qty_actual_good / qty_actual_defect non-null without execution row)
        $plan2 = $this->createPlan('GRD-HIST', 100);
        [$order2, $line2] = $this->createDraftOrderWithLine($plan2, 100, 10, '1');
        $line2->update(['qty_actual_good' => 20, 'qty_actual_defect' => 2]);

        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order2), [
                'print_order_number' => $order2->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $line2->id,
                    'qty_ordered' => 100,
                    'isi_per_tanjek' => 10,
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => '1', 'qty_allocated' => 60],
                        ['perkiraan_rak' => '2', 'qty_allocated' => 40],
                    ],
                ]],
            ])
            ->assertSessionHasErrors('items');
        $this->assertCount(0, $line2->fresh()->rackAllocations);

        // Case C: Print Order is ISSUED (not DRAFT)
        $plan3 = $this->createPlan('GRD-ISSUED', 100);
        [$order3, $line3] = $this->createDraftOrderWithLine($plan3, 100, 10, '1');
        $order3->update(['status' => 'ISSUED']);

        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order3), [
                'print_order_number' => $order3->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $line3->id,
                    'qty_ordered' => 100,
                    'isi_per_tanjek' => 10,
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => '1', 'qty_allocated' => 50],
                        ['perkiraan_rak' => '2', 'qty_allocated' => 50],
                    ],
                ]],
            ])
            ->assertRedirect(route('lost-wax.print-orders.show', $order3));
        $this->assertCount(0, $line3->fresh()->rackAllocations);
    }

    public function test_03_print_existing_unchanged_and_print_rangkai_renders_children_without_doubling_hasil_or_totals(): void
    {
        $pSplit = $this->createPlan('2611UN291', 220, 1.00);
        $pSingle = $this->createPlan('2611UN292', 100, 2.00);

        $order = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-20261230-0099',
            'scheduled_date' => '2026-12-30',
            'status' => 'PARTIALLY_COMPLETED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);

        // Parent split into Rak 1 (144) and Rak 2 (36), with actual good = 150 recorded on Parent
        $lineSplit = $order->lines()->create([
            'production_plan_id' => $pSplit->id,
            'qty_ordered' => 180,
            'isi_per_tanjek' => 12,
            'perkiraan_rak' => '1',
            'qty_executed_good' => 150,
            'qty_actual_good' => 150,
            'code' => $pSplit->code,
            'customer' => $pSplit->customer,
            'item_name' => $pSplit->item_name,
            'size' => $pSplit->size,
            'aisi' => $pSplit->aisi,
        ]);
        LostWaxPrintOrderLineRackAllocation::create([
            'lost_wax_print_order_line_id' => $lineSplit->id,
            'perkiraan_rak' => '1',
            'qty_allocated' => 144,
            'sort_order' => 0,
        ]);
        LostWaxPrintOrderLineRackAllocation::create([
            'lost_wax_print_order_line_id' => $lineSplit->id,
            'perkiraan_rak' => '2',
            'qty_allocated' => 36,
            'sort_order' => 1,
        ]);

        // Unsplit item in Rak 2 (qty = 40, weight = 2.00, bruto = 96.00, partial actual good = 20 -> outstanding 20)
        $order->lines()->create([
            'production_plan_id' => $pSingle->id,
            'qty_ordered' => 40,
            'isi_per_tanjek' => 10,
            'perkiraan_rak' => '2',
            'qty_executed_good' => 20,
            'qty_actual_good' => 20,
            'code' => $pSingle->code,
            'customer' => $pSingle->customer,
            'item_name' => $pSingle->item_name,
            'size' => $pSingle->size,
            'aisi' => $pSingle->aisi,
        ]);

        // 1. Existing Print Dokumen Cetak shows only 2 Parent rows (180 + 40 = 220), NO child rows (144 / 36)
        $printDoc = $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.print', $order))
            ->assertOk()
            ->assertSee('2611UN291')
            ->assertSee('2611UN292')
            ->assertDontSee('144')
            ->assertDontSee('36');
        $this->assertCount(2, $printDoc->viewData('printOrder')->lines);

        // 2. Print Dokumen Rangkai shows:
        // RAK 1: 2611UN291 (144 pcs, isi=12, est=12,00, berat=144.00, bruto=172.80, HASIL='-')
        // RAK 2: 2611UN291 (36 pcs, isi=12, est=3,00, berat=36.00, bruto=43.20, HASIL='-') + 2611UN292 (40 pcs, HASIL='40')
        // Grand Total: Qty = 220 (180+40, NOT doubled!), Berat = 260.00 (180*1 + 40*2), Bruto = 312.00 (260*1.20)
        // Parent actual good (150) appears ONCE in Reference block, NOT duplicated on Rak 1 & Rak 2 child rows!
        $rangkaiDoc = $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.print-rangkai', $order))
            ->assertOk()
            ->assertSee('RAK 1')
            ->assertSee('144')
            ->assertSee('12,00')
            ->assertSee('172.80')
            ->assertSee('RAK 2')
            ->assertSee('36')
            ->assertSee('3,00')
            ->assertSee('43.20')
            ->assertSee('220')
            ->assertSee('260.00')
            ->assertSee('312.00')
            ->assertSee('Referensi Hasil Cetak Aktual');

        $html = $rangkaiDoc->getContent();
        $this->assertSame(1, substr_count($html, '>150<')); // 150 appears only once (in Parent outcome reference)
        $this->assertSame(220, $rangkaiDoc->viewData('grandTotalQty'));
        $this->assertSame(260.0, $rangkaiDoc->viewData('grandTotalWeight'));
        $this->assertSame(312.0, $rangkaiDoc->viewData('grandTotalBruto'));
    }

    public function test_04_uat_guard_fixes_and_special_rack_characters(): void
    {
        // 1. DRAFT with Item 1 (single WITH history) + Item 2 (single WITHOUT history)
        // Updating Item 2 while Item 1 submits untouched split_mode='single' MUST SUCCEED
        $p1 = $this->createPlan('UAT-HIST-1', 100);
        $p2 = $this->createPlan('UAT-FREE-2', 100);
        [$order, $line1] = $this->createDraftOrderWithLine($p1, 100, 10, '1');
        $line2 = $order->lines()->create([
            'production_plan_id' => $p2->id,
            'qty_ordered' => 80,
            'isi_per_tanjek' => 10,
            'perkiraan_rak' => '2',
            'qty_actual_good' => null,
            'code' => $p2->code,
            'customer' => $p2->customer,
            'item_name' => $p2->item_name,
            'size' => $p2->size,
            'aisi' => $p2->aisi,
        ]);
        $line1->update(['qty_actual_good' => 25, 'qty_actual_defect' => 0]);

        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order), [
                'print_order_number' => $order->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [
                    ['id' => $line1->id, 'qty_ordered' => 100, 'isi_per_tanjek' => 10, 'perkiraan_rak' => '1', 'split_mode' => 'single'],
                    ['id' => $line2->id, 'qty_ordered' => 90, 'isi_per_tanjek' => 10, 'perkiraan_rak' => '3', 'split_mode' => 'single'],
                ],
            ])
            ->assertRedirect(route('lost-wax.print-orders.show', $order));
        $this->assertSame(90, $line2->fresh()->qty_ordered);
        $this->assertSame('3', $line2->fresh()->perkiraan_rak);

        // 2. Item 1 (with history) CANNOT change qty_ordered
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $order), [
                'print_order_number' => $order->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [
                    ['id' => $line1->id, 'qty_ordered' => 120, 'isi_per_tanjek' => 10, 'perkiraan_rak' => '1', 'split_mode' => 'single'],
                    ['id' => $line2->id, 'qty_ordered' => 90, 'isi_per_tanjek' => 10, 'perkiraan_rak' => '3', 'split_mode' => 'single'],
                ],
            ])
            ->assertSessionHasErrors('items');
        $this->assertSame(100, $line1->fresh()->qty_ordered);

        // 3. Parent split WITH history CANNOT modify child allocations or cancel split
        $p3 = $this->createPlan('UAT-SPLIT-HIST', 100);
        [$orderSplit, $lineSplit] = $this->createDraftOrderWithLine($p3, 100, 10, '1');
        LostWaxPrintOrderLineRackAllocation::create([
            'lost_wax_print_order_line_id' => $lineSplit->id,
            'perkiraan_rak' => '1',
            'qty_allocated' => 60,
            'sort_order' => 0,
        ]);
        LostWaxPrintOrderLineRackAllocation::create([
            'lost_wax_print_order_line_id' => $lineSplit->id,
            'perkiraan_rak' => '2',
            'qty_allocated' => 40,
            'sort_order' => 1,
        ]);
        LostWaxPrintExecution::create([
            'lost_wax_print_order_line_id' => $lineSplit->id,
            'execution_date' => '2026-12-30',
            'qty_gross_output' => 30,
            'qty_good' => 30,
            'qty_defect' => 0,
            'status' => 'FINALIZED',
            'recorded_by' => $this->ppicFlangeSs->id,
            'recorded_at' => now(),
        ]);

        // Modify allocation -> rejected
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $orderSplit), [
                'print_order_number' => $orderSplit->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $lineSplit->id,
                    'qty_ordered' => 100,
                    'isi_per_tanjek' => 10,
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => '1', 'qty_allocated' => 50],
                        ['perkiraan_rak' => '2', 'qty_allocated' => 50],
                    ],
                ]],
            ])
            ->assertSessionHasErrors('items');
        $this->assertSame(60, $lineSplit->fresh()->rackAllocations[0]->qty_allocated);

        // Cancel split -> rejected
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $orderSplit), [
                'print_order_number' => $orderSplit->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $lineSplit->id,
                    'qty_ordered' => 100,
                    'isi_per_tanjek' => 10,
                    'split_mode' => 'single',
                ]],
            ])
            ->assertSessionHasErrors('items');
        $this->assertCount(2, $lineSplit->fresh()->rackAllocations);

        // 4. Special characters in perkiraan_rak ("RAK 1", 'RAK "A"', "RAK & B") save and render safely
        $pSpecial = $this->createPlan('UAT-SPECIAL', 90);
        [$orderSpec, $lineSpec] = $this->createDraftOrderWithLine($pSpecial, 90, 10, '1');
        $this->actingAs($this->ppicFlangeSs)
            ->put(route('lost-wax.print-orders.update', $orderSpec), [
                'print_order_number' => $orderSpec->print_order_number,
                'scheduled_date' => '2026-12-30',
                'items' => [[
                    'id' => $lineSpec->id,
                    'qty_ordered' => 90,
                    'isi_per_tanjek' => 10,
                    'split_mode' => 'split',
                    'rack_allocations' => [
                        ['perkiraan_rak' => 'RAK 1', 'qty_allocated' => 30],
                        ['perkiraan_rak' => 'RAK "A"', 'qty_allocated' => 30],
                        ['perkiraan_rak' => 'RAK & B', 'qty_allocated' => 30],
                    ],
                ]],
            ])
            ->assertRedirect();

        $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.edit', $orderSpec))
            ->assertOk()
            ->assertSee('value="RAK 1"', false)
            ->assertSee('value="RAK &quot;A&quot;"', false)
            ->assertSee('value="RAK &amp; B"', false)
            ->assertDontSee('value="${rakValue}"', false);
    }
}
