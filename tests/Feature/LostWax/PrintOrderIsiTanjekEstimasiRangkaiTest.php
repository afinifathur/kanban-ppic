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

class PrintOrderIsiTanjekEstimasiRangkaiTest extends TestCase
{
    use RefreshDatabase;

    protected User $ppicFlangeSs;

    protected static int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $ppicRole = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $ppicRole->syncPermissions([$accessPlanning, $accessExecution]);

        $this->ppicFlangeSs = User::factory()->create([
            'email' => 'ppic_isi_tanjek@peroniks.com',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlangeSs->assignRole($ppicRole);
    }

    protected function makePlan(array $overrides = []): ProductionPlan
    {
        $n = self::$seq++;

        return ProductionPlan::create(array_merge([
            'code' => 'TANJEK-'.$n,
            'customer' => 'CUST-T',
            'item_code' => 'IC-T-'.$n,
            'item_name' => 'Flange Test '.$n,
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.50,
            'po_number' => 'PO-T-'.$n,
            'po_quantity' => 500,
            'qty_planned' => 500,
            'qty_remaining' => 500,
            'line_number' => 1,
            'status' => 'planning',
            'is_closed' => false,
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], $overrides));
    }

    public function test_a_create_stores_valid_and_null_isi_per_tanjek_and_rejects_invalid_values(): void
    {
        $plan1 = $this->makePlan(['code' => 'TJK-1']);
        $plan2 = $this->makePlan(['code' => 'TJK-2']);

        // 8: estimasi_rangkai is NOT stored as a DB column
        $this->assertFalse(Schema::hasColumn('lost_wax_print_order_lines', 'estimasi_rangkai'));
        $this->assertTrue(Schema::hasColumn('lost_wax_print_order_lines', 'isi_per_tanjek'));

        // Create view renders Isi per Tanjek & Estimasi Rangkai columns
        $this->actingAs($this->ppicFlangeSs)
            ->get(route('lost-wax.print-orders.create', ['plan_ids' => [$plan1->id, $plan2->id]]))
            ->assertOk()
            ->assertSee('Isi per Tanjek')
            ->assertSee('Estimasi Rangkai');

        // 5: 0 rejected
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-22',
            'print_order_number' => 'PC-TJK-ZERO',
            'items' => [['production_plan_id' => $plan1->id, 'qty_ordered' => 220, 'isi_per_tanjek' => 0]],
        ])->assertSessionHasErrors('items.0.isi_per_tanjek');

        // 6: negative rejected
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-22',
            'print_order_number' => 'PC-TJK-NEG',
            'items' => [['production_plan_id' => $plan1->id, 'qty_ordered' => 220, 'isi_per_tanjek' => -5]],
        ])->assertSessionHasErrors('items.0.isi_per_tanjek');

        // 7: decimal rejected
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-22',
            'print_order_number' => 'PC-TJK-DEC',
            'items' => [['production_plan_id' => $plan1->id, 'qty_ordered' => 220, 'isi_per_tanjek' => 12.5]],
        ])->assertSessionHasErrors('items.0.isi_per_tanjek');

        // 1 & 2: Valid integer (20) and NULL both stored cleanly
        $this->actingAs($this->ppicFlangeSs)->post(route('lost-wax.print-orders.store'), [
            'scheduled_date' => '2026-12-22',
            'print_order_number' => 'PC-TJK-OK-1',
            'items' => [
                ['production_plan_id' => $plan1->id, 'qty_ordered' => 220, 'isi_per_tanjek' => 20],
                ['production_plan_id' => $plan2->id, 'qty_ordered' => 220, 'isi_per_tanjek' => null],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('lost_wax_print_order_lines', [
            'production_plan_id' => $plan1->id,
            'qty_ordered' => 220,
            'isi_per_tanjek' => 20,
        ]);
        $this->assertDatabaseHas('lost_wax_print_order_lines', [
            'production_plan_id' => $plan2->id,
            'qty_ordered' => 220,
            'isi_per_tanjek' => null,
        ]);
    }

    public function test_b_edit_displays_updates_clears_and_preserves_other_lines(): void
    {
        $plan1 = $this->makePlan(['code' => 'EDT-1']);
        $plan2 = $this->makePlan(['code' => 'EDT-2']);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-EDT-TJK-1',
            'scheduled_date' => '2026-12-22',
            'status' => 'DRAFT',
            'created_by' => $this->ppicFlangeSs->id,
        ]);

        $line1 = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan1->id,
            'code' => $plan1->code,
            'item_name' => $plan1->item_name,
            'qty_ordered' => 220,
            'isi_per_tanjek' => 20,
        ]);

        $line2 = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan2->id,
            'code' => $plan2->code,
            'item_name' => $plan2->item_name,
            'qty_ordered' => 220,
            'isi_per_tanjek' => 18,
        ]);

        // 9: Edit page displays existing isi_per_tanjek and computed estimasi (11,00 & 12,22)
        $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.edit', $po))
            ->assertOk()
            ->assertSee('value="20"', false)
            ->assertSee('value="18"', false)
            ->assertSee('11,00')
            ->assertSee('12,22');

        // 10, 11, 13: Update line1 to null, preserve line2 (18) untouched
        $this->actingAs($this->ppicFlangeSs)->put(route('lost-wax.print-orders.update', $po), [
            'scheduled_date' => '2026-12-22',
            'print_order_number' => 'PC-EDT-TJK-1',
            'items' => [
                ['id' => $line1->id, 'qty_ordered' => 220, 'isi_per_tanjek' => null],
                ['id' => $line2->id, 'qty_ordered' => 220, 'isi_per_tanjek' => 18],
            ],
        ])->assertRedirect();

        $this->assertNull($line1->fresh()->isi_per_tanjek);
        $this->assertSame(18, $line2->fresh()->isi_per_tanjek);

        // 10 & 12: Update line1 to 18 and qty to 360 -> 20,00 on edit & print
        $this->actingAs($this->ppicFlangeSs)->put(route('lost-wax.print-orders.update', $po), [
            'scheduled_date' => '2026-12-22',
            'print_order_number' => 'PC-EDT-TJK-1',
            'items' => [
                ['id' => $line1->id, 'qty_ordered' => 360, 'isi_per_tanjek' => 18],
                ['id' => $line2->id, 'qty_ordered' => 220],
            ],
        ])->assertRedirect();

        $this->assertSame(18, $line1->fresh()->isi_per_tanjek);
        $this->assertSame(18, $line2->fresh()->isi_per_tanjek);

        $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.edit', $po))
            ->assertOk()
            ->assertSee('20,00')
            ->assertSee('12,22');
    }

    public function test_c_print_removes_total_netto_and_renders_isi_per_tanjek_and_estimasi_rangkai(): void
    {
        $plan1 = $this->makePlan(['code' => 'PRT-1', 'weight' => 1.00]);
        $plan2 = $this->makePlan(['code' => 'PRT-2', 'weight' => 1.00]);
        $plan3 = $this->makePlan(['code' => 'PRT-3', 'weight' => 1.00]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-PRT-TJK-1',
            'scheduled_date' => '2026-12-22',
            'status' => 'DRAFT',
            'created_by' => $this->ppicFlangeSs->id,
        ]);

        // 3: 220 / 20 = 11,00
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan1->id,
            'code' => $plan1->code,
            'item_name' => $plan1->item_name,
            'qty_ordered' => 220,
            'isi_per_tanjek' => 20,
        ]);

        // 4: 220 / 18 = 12,22
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan2->id,
            'code' => $plan2->code,
            'item_name' => $plan2->item_name,
            'qty_ordered' => 220,
            'isi_per_tanjek' => 18,
        ]);

        // 18: NULL -> "-"
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $po->id,
            'production_plan_id' => $plan3->id,
            'code' => $plan3->code,
            'item_name' => $plan3->item_name,
            'qty_ordered' => 100,
            'isi_per_tanjek' => null,
        ]);

        $res = $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.print', $po));
        $res->assertOk()
            ->assertDontSee('TOTAL<br>NETTO<br>(KG)', false)
            ->assertDontSee('TOTAL NETTO')
            ->assertSee('ISI<br>PER<br>TANJEK', false)
            ->assertSee('ESTIMASI<br>RANGKAI', false)
            ->assertSee('11,00')
            ->assertSee('12,22')
            // 11.00 + 12.2222... = 23.22, with 1 NULL line => marked with *
            ->assertSee('23,22*')
            ->assertSee('size: A4 portrait;', false)
            ->assertSee('DRAFT')
            ->assertSee('Operator Cetak Lilin')
            ->assertSee('FORM SETTING MESIN CETAK');
    }

    public function test_d_print_total_estimasi_rangkai_handles_all_valid_and_all_null(): void
    {
        $plan1 = $this->makePlan(['code' => 'TOT-1', 'weight' => 1.00]);
        $plan2 = $this->makePlan(['code' => 'TOT-2', 'weight' => 1.00]);

        // All valid: 220/20 (11.00) + 220/18 (12.2222...) = 23,22 (no *)
        $poValid = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-TOT-VAL-1',
            'scheduled_date' => '2026-12-22',
            'status' => 'ISSUED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $poValid->id,
            'production_plan_id' => $plan1->id,
            'code' => $plan1->code,
            'item_name' => $plan1->item_name,
            'qty_ordered' => 220,
            'isi_per_tanjek' => 20,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $poValid->id,
            'production_plan_id' => $plan2->id,
            'code' => $plan2->code,
            'item_name' => $plan2->item_name,
            'qty_ordered' => 220,
            'isi_per_tanjek' => 18,
        ]);

        $resValid = $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.print', $poValid));
        $resValid->assertOk()
            ->assertSee('23,22')
            ->assertDontSee('23,22*');

        // All NULL: total displays "-"
        $poNull = LostWaxPrintOrder::create([
            'print_order_number' => 'PC-TOT-NUL-1',
            'scheduled_date' => '2026-12-22',
            'status' => 'ISSUED',
            'created_by' => $this->ppicFlangeSs->id,
        ]);
        LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $poNull->id,
            'production_plan_id' => $plan1->id,
            'code' => $plan1->code,
            'item_name' => $plan1->item_name,
            'qty_ordered' => 220,
            'isi_per_tanjek' => null,
        ]);

        $resNull = $this->actingAs($this->ppicFlangeSs)->get(route('lost-wax.print-orders.print', $poNull));
        $resNull->assertOk()
            ->assertSee('<td class="border border-black px-1 py-1 text-right font-mono">-</td>', false);
    }
}
