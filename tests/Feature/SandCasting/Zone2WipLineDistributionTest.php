<?php

namespace Tests\Feature\SandCasting;

use App\Models\ProductionPlan;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Zone2WipLineDistributionTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $ppicBesiUser;

    private static int $seq = 7100;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->givePermissionTo([$permPlanning, $permExecution]);
        Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web'])->givePermissionTo([$permPlanning, $permExecution]);

        $this->adminUser = User::factory()->create(['email' => 'admin_z2line@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->ppicBesiUser = User::factory()->create([
            'email' => 'ppic_z2line@peroniks.com',
            'product_scope' => 'FLANGE_BESI',
        ]);
        $this->ppicBesiUser->assignRole('ppic');
    }

    private function createWipKtr(
        string $stage,
        ?int $lineNumber,
        int $qtyGood,
        float $unitWeightKg,
        string $scope = 'FLANGE_BESI'
    ): SandCastingCastingResultLine {
        $n = self::$seq++;
        $today = Carbon::today()->toDateString();

        $hasPlan = $lineNumber !== null;
        $plan = null;
        if ($hasPlan) {
            $plan = ProductionPlan::create([
                'code' => "Z2L-{$n}",
                'title' => 'Z2 LINE TEST',
                'item_code' => "ITM-Z2L-{$n}",
                'item_name' => "Item Z2L {$n}",
                'aisi' => 'FC20',
                'size' => '2"',
                'weight' => $unitWeightKg,
                'po_number' => "PO-Z2L-{$n}",
                'po_quantity' => $qtyGood,
                'qty_planned' => $qtyGood,
                'qty_remaining' => $qtyGood,
                'line_number' => $lineNumber,
                'customer' => 'PT Uji Line',
                'product_scope' => $scope,
                'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
                'status' => 'active',
            ]);
        }

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "ORD-Z2L-{$n}",
            'scheduled_date' => $today,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $orderLine = $order->lines()->create([
            'production_plan_id' => $plan?->id,
            'qty_ordered' => $qtyGood,
            'code' => $plan?->code ?? "Z2L-{$n}",
            'customer' => $plan?->customer ?? 'PT Uji Line',
            'item_name' => $plan?->item_name ?? "Item Z2L {$n}",
            'size' => $plan?->size ?? '2"',
            'aisi' => $plan?->aisi ?? 'FC20',
        ]);

        $result = SandCastingCastingResult::create([
            'heat_number' => "HT-Z2L-{$n}",
            'cast_date' => $today,
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Op',
            'recorded_by' => $this->adminUser->id,
        ]);

        return SandCastingCastingResultLine::create([
            'sand_casting_casting_result_id' => $result->id,
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $plan?->id,
            'traveler_number' => "KTR-Z2L-{$n}",
            'qty_good' => $qtyGood,
            'qty_reject' => 0,
            'unit_weight_kg' => $unitWeightKg,
            'total_weight_kg' => $qtyGood * $unitWeightKg,
            'current_stage' => $stage,
        ]);
    }

    public function test_01_reconciliation_weight_percentage_and_all_lines_present(): void
    {
        // Netto: Line 1 = 10 PCS * 50 KG = 500 KG (62.5%), Line 2 = 30 PCS * 10 KG = 300 KG (37.5%)
        // Proves percentage is weight-based (500/800 = 62.5%), NOT PCS-based (10/40 = 25%).
        $this->createWipKtr('netto', 1, 10, 50.0);
        $this->createWipKtr('netto', 2, 30, 10.0);

        // Bubut OD: Line 3 + UNASSIGNED (line_number = null)
        $this->createWipKtr('bubut_od', 3, 20, 10.0);
        $this->createWipKtr('bubut_od', null, 5, 40.0); // 200 KG unassigned

        // Bubut CNC: Line 4 + out-of-range line 9 -> UNASSIGNED
        $this->createWipKtr('bubut_cnc', 4, 15, 20.0);
        $this->createWipKtr('bubut_cnc', 9, 5, 20.0);

        // Bor: Line 1
        $this->createWipKtr('bor', 1, 8, 12.5);

        // QC: empty (0 WIP)
        // Gudang Jadi (terminal): must NOT be included in WIP
        $this->createWipKtr('gudang_jadi', 1, 100, 50.0);

        $res = $this->actingAs($this->adminUser)
            ->getJson('/sand-casting/dashboard/data?zone=2&fresh=1');

        $res->assertOk();
        $payload = $res->json();

        // Zone 2 isolation: no zone_1, zone_3, zone_4
        $this->assertArrayHasKey('zone_2', $payload);
        $this->assertArrayNotHasKey('zone_1', $payload);
        $this->assertArrayNotHasKey('zone_3', $payload);
        $this->assertArrayNotHasKey('zone_4', $payload);
        $this->assertArrayNotHasKey('aging_watchlist', $payload['zone_2']);

        $stages = collect($payload['zone_2']['wip_distribution'])->keyBy('stage');
        $this->assertCount(5, $stages);

        // Verify reconciliation across all 5 stages
        foreach (['netto', 'bubut_od', 'bubut_cnc', 'bor', 'qc'] as $stg) {
            $s = $stages[$stg];
            $lines = $s['line_distribution']['lines'];
            $unassigned = $s['line_distribution']['unassigned'];

            $this->assertCount(4, $lines);
            $this->assertSame([1, 2, 3, 4], array_column($lines, 'line_number'));

            $sumPcs = array_sum(array_column($lines, 'wip_pcs')) + $unassigned['wip_pcs'];
            $sumKg = array_sum(array_column($lines, 'weight_kg')) + $unassigned['weight_kg'];

            $this->assertSame($s['wip_pcs'], $sumPcs, "PCS mismatch on {$stg}");
            $this->assertEqualsWithDelta($s['raw_weight_kg'], $sumKg, 0.0001, "KG mismatch on {$stg}");
        }

        // Netto weight-based percentages: Line 1 = 62.5%, Line 2 = 37.5%, Line 3 & 4 = 0.0%
        $nettoLines = collect($stages['netto']['line_distribution']['lines'])->keyBy('line_number');
        $this->assertSame(62.5, (float) $nettoLines[1]['weight_pct']);
        $this->assertSame(37.5, (float) $nettoLines[2]['weight_pct']);
        $this->assertSame(0.0, (float) $nettoLines[3]['weight_pct']);
        $this->assertSame(0.0, (float) $nettoLines[4]['weight_pct']);
        $this->assertSame(0, $stages['netto']['line_distribution']['unassigned']['wip_pcs']);

        // Bubut OD UNASSIGNED preserved
        $this->assertSame(5, $stages['bubut_od']['line_distribution']['unassigned']['wip_pcs']);
        $this->assertSame(50.0, (float) $stages['bubut_od']['line_distribution']['unassigned']['weight_pct']);

        // Bubut CNC out-of-range line 9 -> UNASSIGNED
        $this->assertSame(5, $stages['bubut_cnc']['line_distribution']['unassigned']['wip_pcs']);
        $this->assertSame(25.0, (float) $stages['bubut_cnc']['line_distribution']['unassigned']['weight_pct']);

        // QC empty stage -> no division by zero
        $this->assertSame(0, $stages['qc']['wip_pcs']);
        $this->assertSame(0.0, (float) $stages['qc']['wip_ton']);
        foreach ($stages['qc']['line_distribution']['lines'] as $qcLine) {
            $this->assertSame(0, $qcLine['wip_pcs']);
            $this->assertSame(0.0, (float) $qcLine['weight_pct']);
        }
    }

    public function test_02_ppic_product_scope_and_no_double_counting_with_executions(): void
    {
        $ktrBesi = $this->createWipKtr('netto', 1, 20, 10.0, 'FLANGE_BESI');
        $this->createWipKtr('netto', 2, 50, 10.0, 'FLANGE_STAINLESS');

        // Add physical execution on ktrBesi (still in netto, DRAFT) -> should not double count
        SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $ktrBesi->id,
            'stage' => 'netto',
            'checkpoint_code' => 'NETTO',
            'status' => SandCastingStageExecution::STATUS_WAITING_QC,
            'input_qty' => 20,
            'good_qty' => 20,
            'defect_qty' => 0,
            'executed_at' => Carbon::now(),
            'operator_id' => $this->adminUser->id,
        ]);

        $res = $this->actingAs($this->ppicBesiUser)
            ->getJson('/sand-casting/dashboard/data?zone=2&fresh=1');

        $res->assertOk();
        $stages = collect($res->json('zone_2.wip_distribution'))->keyBy('stage');

        $this->assertSame(20, $stages['netto']['wip_pcs']);
        $nettoLines = collect($stages['netto']['line_distribution']['lines'])->keyBy('line_number');
        $this->assertSame(20, $nettoLines[1]['wip_pcs']);
        $this->assertSame(0, $nettoLines[2]['wip_pcs']);
    }

    public function test_03_blade_renders_five_line_cards_and_replaces_fifo_watchlist(): void
    {
        $this->createWipKtr('netto', 1, 10, 50.0);
        $this->createWipKtr('bubut_od', null, 5, 40.0);

        $resp = $this->actingAs($this->adminUser)
            ->get(route('sand-casting.dashboard', ['zone' => '2']));

        $resp->assertOk()
            ->assertSee('DISTRIBUSI WIP PER PRODUCTION LINE')
            ->assertSee('lg:grid-cols-5')
            ->assertDontSee('FIFO AGING WATCHLIST')
            ->assertDontSee('DISTRIBUSI WIP AKTIF (TON)')
            ->assertDontSee('z2-wip-direct-legend')
            ->assertSee('z2-linecard-netto-ton')
            ->assertSee('z2-linecard-bubut_od-ton')
            ->assertSee('z2-linecard-bubut_cnc-ton')
            ->assertSee('z2-linecard-bor-ton')
            ->assertSee('z2-linecard-qc-ton')
            ->assertSee('UNASSIGNED');
    }
}
