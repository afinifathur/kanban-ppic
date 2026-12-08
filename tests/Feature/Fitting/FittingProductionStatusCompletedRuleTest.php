<?php

namespace Tests\Feature\Fitting;

use App\Models\FittingItem;
use App\Models\FittingItemAllocation;
use App\Models\FittingStageExecution;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxKitir;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingProductionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FittingProductionStatusCompletedRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private LostWaxCastingResult $castingResult;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::firstOrCreate(['name' => 'admin']);
        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $role->givePermissionTo($perm);

        $this->user = User::factory()->create();
        $this->user->assignRole('admin');

        $this->castingResult = LostWaxCastingResult::create([
            'heat_number' => 'H-FT-RULE-1',
            'cast_date' => '2026-12-08',
            'status' => 'COMPLETED',
            'recorded_by' => $this->user->id,
        ]);
    }

    private function makePlan(string $code, int $poQty = 100): ProductionPlan
    {
        return ProductionPlan::create([
            'po_number' => 'PO-'.$code,
            'code' => $code,
            'item_code' => 'ITEM-'.$code,
            'item_name' => 'Fitting '.$code,
            'customer' => 'CUST-FT',
            'po_quantity' => $poQty,
            'qty_planned' => $poQty,
            'qty_remaining' => 0,
            'line_number' => 1,
            'weight' => 1.0,
        ]);
    }

    private function makeItem(?ProductionPlan $plan, int $qty, string $stage, string $status = FittingItem::STATUS_ACTIVE, bool $multi = false): FittingItem
    {
        $n = $this->seq++;
        $cr = LostWaxCastingResult::create([
            'heat_number' => "H-FT-RULE-{$n}",
            'cast_date' => '2026-12-08',
            'status' => 'COMPLETED',
            'recorded_by' => $this->user->id,
        ]);
        $kitir = LostWaxKitir::create([
            'lost_wax_casting_result_id' => $cr->id,
            'traveler_number' => "PFKTR-20261208-00{$n}",
            'production_code' => $plan?->code ?? 'MULTI',
            'tree_count' => 1,
            'quantity_pcs' => $qty,
            'issued_at' => '2026-12-08 08:00:00',
        ]);
        $transfer = FittingTransfer::create([
            'transfer_number' => "FT-RULE-{$n}",
            'transfer_date' => '2026-12-08',
            'transferred_by' => $this->user->id,
            'total_kitirs' => 1,
            'total_pcs' => $qty,
            'total_weight_kg' => $qty * 1.0,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);

        return FittingItem::create([
            'fitting_transfer_id' => $transfer->id,
            'lost_wax_kitir_id' => $kitir->id,
            'lost_wax_casting_result_id' => $cr->id,
            'production_plan_id' => $multi ? null : $plan?->id,
            'traveler_number' => $kitir->traveler_number,
            'heat_number' => $cr->heat_number,
            'cast_date' => '2026-12-08',
            'production_code' => $plan?->code ?? 'MULTI',
            'item_code' => $plan?->item_code ?? 'MULTI',
            'item_name' => $plan?->item_name ?? 'Multi',
            'line_number' => 1,
            'qty_transferred' => $qty,
            'unit_weight_kg' => 1.0,
            'total_weight_kg' => $qty * 1.0,
            'is_multi_allocation' => $multi,
            'current_stage' => $stage,
            'status' => $status,
        ]);
    }

    public function test_all_eight_completed_status_scenarios_and_tab_completed(): void
    {
        $service = app(FittingProductionStatusService::class);

        // 1. All PFKTR completed, GD meets PO => COMPLETED
        $p1 = $this->makePlan('FT-S1', 50);
        $this->makeItem($p1, 50, FittingItem::STAGE_COMPLETED);

        // 2. All PFKTR completed, with reject so GD < PO => COMPLETED (remaining_po > 0)
        $p2 = $this->makePlan('FT-S2', 50);
        $i2 = $this->makeItem($p2, 50, FittingItem::STAGE_COMPLETED);
        FittingStageExecution::create([
            'fitting_item_id' => $i2->id,
            'stage' => FittingItem::STAGE_QC_PF,
            'checkpoint_code' => FittingStageExecution::CHECKPOINT_QC,
            'operator_id' => $this->user->id,
            'input_qty' => 50,
            'good_qty' => 45,
            'defect_qty' => 5,
            'status' => FittingStageExecution::STATUS_CONFIRMED,
            'physical_done_at' => '2026-12-08 09:00:00',
            'executed_at' => '2026-12-08 09:00:00',
        ]);

        // 3. All PFKTR completed, transfer < PO => COMPLETED
        $p3 = $this->makePlan('FT-S3', 100);
        $this->makeItem($p3, 60, FittingItem::STAGE_COMPLETED);

        // 4. One PFKTR still in gudang_jadi_pf => ACTIVE
        $p4 = $this->makePlan('FT-S4', 50);
        $this->makeItem($p4, 50, FittingItem::STAGE_GUDANG_JADI_PF);

        // 5. One PFKTR still in another production stage (qc_pf) => ACTIVE
        $p5 = $this->makePlan('FT-S5', 50);
        $this->makeItem($p5, 50, FittingItem::STAGE_QC_PF);

        // 6. All PFKTR CANCELLED => not auto COMPLETED (excluded by query, and calculatePlanStatusRow returns ACTIVE)
        $p6 = $this->makePlan('FT-S6', 50);
        $this->makeItem($p6, 50, FittingItem::STAGE_COMPLETED, FittingItem::STATUS_CANCELLED);
        $p6->load(['fittingItems', 'fittingItemAllocations']);
        $this->assertSame('ACTIVE', $service->calculatePlanStatusRow($p6)['status']);

        // 7. Multiple PFKTRs: one completed, one still in bubut_cnc_pf => ACTIVE
        $p7 = $this->makePlan('FT-S7', 100);
        $this->makeItem($p7, 60, FittingItem::STAGE_COMPLETED);
        $this->makeItem($p7, 40, FittingItem::STAGE_BUBUT_CNC_PF);

        // 8. Multi-allocation: parent PFKTR completed => both plans COMPLETED; parent not completed => ACTIVE
        $p8a = $this->makePlan('FT-S8A', 100);
        $p8b = $this->makePlan('FT-S8B', 100);
        $multiCompleted = $this->makeItem(null, 80, FittingItem::STAGE_COMPLETED, FittingItem::STATUS_ACTIVE, true);
        FittingItemAllocation::create([
            'fitting_item_id' => $multiCompleted->id,
            'production_plan_id' => $p8a->id,
            'production_code' => $p8a->code,
            'item_code' => $p8a->item_code,
            'item_name' => $p8a->item_name,
            'line_number' => 1,
            'allocated_qty_transferred' => 50,
            'unit_weight_kg' => 1.0,
            'allocated_weight_kg' => 50.0,
        ]);
        FittingItemAllocation::create([
            'fitting_item_id' => $multiCompleted->id,
            'production_plan_id' => $p8b->id,
            'production_code' => $p8b->code,
            'item_code' => $p8b->item_code,
            'item_name' => $p8b->item_name,
            'line_number' => 1,
            'allocated_qty_transferred' => 30,
            'unit_weight_kg' => 1.0,
            'allocated_weight_kg' => 30.0,
        ]);

        // Assert service data & tab counts
        $data = $service->getProductionStatusData(['tab' => 'completed'], $this->user);
        $completedCodes = collect($data['rows']->items())->pluck('code')->all();

        $this->assertSame(5, $data['tab_counts']['completed']); // S1, S2, S3, S8A, S8B
        $this->assertSame(3, $data['tab_counts']['active']);    // S4, S5, S7
        $this->assertEqualsCanonicalizing(['FT-S1', 'FT-S2', 'FT-S3', 'FT-S8A', 'FT-S8B'], $completedCodes);

        // Assert S2 preserves remaining_po > 0 and gd = 45
        $s2Row = collect($data['rows']->items())->firstWhere('code', 'FT-S2');
        $this->assertSame(45, $s2Row['gd']);
        $this->assertSame(5, $s2Row['remaining_po']);
        $this->assertSame('COMPLETED', $s2Row['status']);

        // Assert HTTP Tab Completed page
        $this->actingAs($this->user)
            ->get('/fitting/production-status?tab=completed')
            ->assertOk()
            ->assertSee('FT-S1')
            ->assertSee('FT-S2')
            ->assertSee('FT-S3')
            ->assertSee('FT-S8A')
            ->assertDontSee('FT-S4')
            ->assertDontSee('FT-S5')
            ->assertDontSee('FT-S7');
    }
}
