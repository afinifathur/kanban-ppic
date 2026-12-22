<?php

namespace Tests\Feature\Fitting;

use App\Models\FittingItem;
use App\Models\FittingLegacyStock;
use App\Models\FittingStageExecution;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingDefectService;
use App\Services\Fitting\FittingKanbanQueryService;
use App\Services\Fitting\FittingLegacyStockService;
use App\Services\Fitting\FittingProductionStatusService;
use App\Services\Fitting\FittingQuantityResolverService;
use App\Services\Fitting\FittingStageAuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FittingLegacyStockScannerEndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminPpicPf;

    /** @var array<string, User> */
    protected array $spvByStage = [];

    protected ProductionPlan $legacyPlan;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (FittingStageAuthorizationService::ALL_PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $adminPpicRole = Role::firstOrCreate(['name' => FittingStageAuthorizationService::ROLE_ADMIN_PPIC_FITTING, 'guard_name' => 'web']);
        $adminPpicRole->syncPermissions(FittingStageAuthorizationService::ADMIN_PPIC_FITTING_PERMISSIONS);

        $spvRole = Role::firstOrCreate(['name' => FittingStageAuthorizationService::ROLE_SPV_FITTING, 'guard_name' => 'web']);
        $spvRole->syncPermissions([FittingStageAuthorizationService::PERMISSION_EXECUTION]);

        $this->adminPpicPf = User::factory()->create([
            'email' => FittingStageAuthorizationService::EMAIL_ADMIN_PPIC_PF,
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->adminPpicPf->assignRole($adminPpicRole);

        foreach (FittingItem::STAGES as $stage) {
            $spv = User::factory()->create([
                'email' => "spv_{$stage}_e2e@peroniks.com",
                'assigned_stage' => $stage,
            ]);
            $spv->assignRole($spvRole);
            $this->spvByStage[$stage] = $spv;
        }

        $this->legacyPlan = ProductionPlan::create([
            'code' => 'LEG-E2E-001',
            'title' => 'STOK LAMA E2E',
            'item_code' => 'IC-LEG-E2E',
            'item_name' => 'SS304 ELBOW 90 LEGACY E2E',
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.50,
            'po_number' => 'PO-LEG-E2E',
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_LEGACY_STOCK,
            'status' => 'planning',
        ]);
    }

    public function test_end_to_end_legacy_stock_scan_from_netto_pf_to_gudang_jadi_pf_with_defect_deduction(): void
    {
        $stocks = app(FittingLegacyStockService::class)->registerBaskets([[
            'production_plan_id' => $this->legacyPlan->id,
            'item_code' => 'IC-LEG-E2E',
            'item_name' => 'SS304 ELBOW 90 LEGACY E2E',
            'aisi' => '304',
            'size' => '2"',
            'heat_number' => 'HN-E2E-01',
            'qty' => 100,
            'line_number' => 1,
            'opname_date' => '2026-12-22',
        ]], $this->adminPpicPf);

        /** @var FittingLegacyStock $stock */
        $stock = $stocks[0];
        $item = $stock->fittingItem;
        $initialItemId = $item->id;
        $travelerNumber = $item->traveler_number;

        $this->assertMatchesRegularExpression('/^PFKTR-LEG-\d{8}-\d{4}$/', $travelerNumber);
        $this->assertNull($item->fitting_transfer_id);
        $this->assertNull($item->lost_wax_kitir_id);
        $this->assertNull($item->lost_wax_casting_result_id);
        $this->assertSame(FittingItem::STAGE_NETTO_PF, $item->current_stage);

        $kanbanQuery = app(FittingKanbanQueryService::class);
        $boardNetto = $kanbanQuery->getStageKanbanData(FittingItem::STAGE_NETTO_PF);
        $this->assertTrue(collect($boardNetto['cards'])->contains('traveler_number', $travelerNumber));

        // 1. Lookup & Scan NETTO PF
        $this->actingAs($this->spvByStage[FittingItem::STAGE_NETTO_PF])
            ->getJson(route('fitting.scan.pfktr', ['travelerNumber' => $travelerNumber, 'stage' => 'netto-pf']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_eligible_for_stage', true)
            ->assertJsonPath('data.effective_input_qty', 100);

        $this->actingAs($this->spvByStage[FittingItem::STAGE_NETTO_PF])
            ->postJson(route('fitting.scan.execute', ['stage' => 'netto-pf']), [
                'traveler_number' => $travelerNumber,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.input_qty', 100)
            ->assertJsonPath('data.current_stage', FittingItem::STAGE_KIMIA);

        // Record 4 PCS defect on NETTO PF so downstream effective qty becomes 96
        $nettoExec = FittingStageExecution::where('fitting_item_id', $initialItemId)
            ->where('stage', FittingItem::STAGE_NETTO_PF)
            ->firstOrFail();
        app(FittingDefectService::class)->recordDefectQty($nettoExec, 4, $this->adminPpicPf, 'Cacat cor awal');

        // 2..6. Scan KIMIA -> MARKING -> BUBUT CNC PF -> QC PF -> GUDANG JADI PF
        $remainingStages = [
            [FittingItem::STAGE_KIMIA, 'kimia', FittingItem::STAGE_MARKING],
            [FittingItem::STAGE_MARKING, 'marking', FittingItem::STAGE_BUBUT_CNC_PF],
            [FittingItem::STAGE_BUBUT_CNC_PF, 'bubut-cnc-pf', FittingItem::STAGE_QC_PF],
            [FittingItem::STAGE_QC_PF, 'qc-pf', FittingItem::STAGE_GUDANG_JADI_PF],
            [FittingItem::STAGE_GUDANG_JADI_PF, 'gudang-jadi-pf', FittingItem::STAGE_COMPLETED],
        ];

        foreach ($remainingStages as [$stage, $slug, $expectedNext]) {
            $board = $kanbanQuery->getStageKanbanData($stage);
            $this->assertTrue(collect($board['cards'])->contains('traveler_number', $travelerNumber));

            $this->actingAs($this->spvByStage[$stage])
                ->postJson(route('fitting.scan.execute', ['stage' => $slug]), [
                    'traveler_number' => $travelerNumber,
                ])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.input_qty', 96)
                ->assertJsonPath('data.current_stage', $expectedNext);
        }

        $freshItem = $item->fresh('stageExecutions');
        $this->assertSame($initialItemId, $freshItem->id);
        $this->assertSame($travelerNumber, $freshItem->traveler_number);
        $this->assertSame(FittingItem::STAGE_COMPLETED, $freshItem->current_stage);
        $this->assertSame(FittingItem::STATUS_ACTIVE, $freshItem->status);
        $this->assertCount(6, $freshItem->stageExecutions);

        // No fake Lost Wax records created
        $this->assertDatabaseCount('lost_wax_casting_results', 0);
        $this->assertDatabaseCount('lost_wax_kitirs', 0);
        $this->assertDatabaseCount('fitting_transfers', 0);

        // Quantity resolver & Production Status reflect 96 PCS good output at Gudang Jadi PF
        $resolver = app(FittingQuantityResolverService::class);
        $this->assertSame(96, $resolver->resolveEffectiveGoodQty($freshItem, FittingItem::STAGE_GUDANG_JADI_PF));

        $statusData = app(FittingProductionStatusService::class)->getProductionStatusData(['tab' => 'completed']);
        $planRow = $statusData['rows']->getCollection()->firstWhere('code', 'LEG-E2E-001');
        $this->assertNotNull($planRow);
        $this->assertSame(96, (int) $planRow['gd']);
        $this->assertSame('COMPLETED', $planRow['status']);
    }

    public function test_negative_scanner_cases_for_legacy_stock_traveler(): void
    {
        $stocks = app(FittingLegacyStockService::class)->registerBaskets([[
            'production_plan_id' => $this->legacyPlan->id,
            'item_name' => 'SS304 ELBOW 90 LEGACY E2E',
            'heat_number' => 'HN-NEG-01',
            'qty' => 10,
            'line_number' => 1,
            'opname_date' => '2026-12-22',
        ]], $this->adminPpicPf);

        $travelerNumber = $stocks[0]->fittingItem->traveler_number;

        // 1. Scan Kimia before Netto PF -> rejected 422
        $this->actingAs($this->spvByStage[FittingItem::STAGE_KIMIA])
            ->postJson(route('fitting.scan.execute', ['stage' => 'kimia']), [
                'traveler_number' => $travelerNumber,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // 2. Invalid traveler number -> rejected 422
        $this->actingAs($this->spvByStage[FittingItem::STAGE_NETTO_PF])
            ->postJson(route('fitting.scan.execute', ['stage' => 'netto-pf']), [
                'traveler_number' => 'PKTR-INVALID-001',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->actingAs($this->spvByStage[FittingItem::STAGE_NETTO_PF])
            ->postJson(route('fitting.scan.execute', ['stage' => 'netto-pf']), [
                'traveler_number' => 'PFKTR-LEG-99999999-9999',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Scan Netto PF validly
        $this->actingAs($this->spvByStage[FittingItem::STAGE_NETTO_PF])
            ->postJson(route('fitting.scan.execute', ['stage' => 'netto-pf']), [
                'traveler_number' => $travelerNumber,
            ])
            ->assertOk();

        // 3. Duplicate scan on Netto PF -> rejected 422
        $this->actingAs($this->spvByStage[FittingItem::STAGE_NETTO_PF])
            ->postJson(route('fitting.scan.execute', ['stage' => 'netto-pf']), [
                'traveler_number' => $travelerNumber,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // 4. Zero remaining effective quantity (all 10 PCS defective at Netto PF) -> Kimia scan rejected 422
        $nettoExec = FittingStageExecution::where('fitting_item_id', $stocks[0]->fittingItem->id)
            ->where('stage', FittingItem::STAGE_NETTO_PF)
            ->firstOrFail();
        app(FittingDefectService::class)->recordDefectQty($nettoExec, 10, $this->adminPpicPf, 'Semua rusak');

        $this->actingAs($this->spvByStage[FittingItem::STAGE_KIMIA])
            ->postJson(route('fitting.scan.execute', ['stage' => 'kimia']), [
                'traveler_number' => $travelerNumber,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // 5. Scan after COMPLETED -> rejected 422 (using a fresh legacy item completed through all 6 stages)
        $stocks2 = app(FittingLegacyStockService::class)->registerBaskets([[
            'production_plan_id' => $this->legacyPlan->id,
            'item_name' => 'SS304 ELBOW 90 LEGACY E2E',
            'heat_number' => 'HN-NEG-02',
            'qty' => 5,
            'line_number' => 1,
            'opname_date' => '2026-12-22',
        ]], $this->adminPpicPf);
        $completedTraveler = $stocks2[0]->fittingItem->traveler_number;

        foreach (FittingItem::STAGES as $stage) {
            $slug = str_replace('_', '-', $stage);
            $this->actingAs($this->spvByStage[$stage])
                ->postJson(route('fitting.scan.execute', ['stage' => $slug]), [
                    'traveler_number' => $completedTraveler,
                ])
                ->assertOk();
        }

        $this->actingAs($this->spvByStage[FittingItem::STAGE_GUDANG_JADI_PF])
            ->postJson(route('fitting.scan.execute', ['stage' => 'gudang-jadi-pf']), [
                'traveler_number' => $completedTraveler,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }
}
