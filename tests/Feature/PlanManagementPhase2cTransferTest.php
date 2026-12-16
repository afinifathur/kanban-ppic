<?php

namespace Tests\Feature;

use App\Models\FittingItem;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxKitir;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanAuditLog;
use App\Models\ProductionPlanGroup;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingOrderLine;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\User;
use App\Services\Plan\PlanManagementService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanManagementPhase2cTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $ppicFit;

    private User $ppicFlange;

    private PlanManagementService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlan = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $rolePpic = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $rolePpic->givePermissionTo($permPlan);

        $this->ppicFit = User::factory()->create([
            'name' => 'PPIC Fit 2C',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFit->assignRole($rolePpic);
        $this->ppicFit->givePermissionTo($permPlan);

        $this->ppicFlange = User::factory()->create([
            'name' => 'PPIC Flange 2C',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlange->assignRole($rolePpic);
        $this->ppicFlange->givePermissionTo($permPlan);

        $this->service = app(PlanManagementService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_detail_ui_shows_transfer_controls_closed_badge_and_scoped_active_targets(): void
    {
        $source = $this->service->createPlanWithItems([
            'date' => '2026-12-01',
            'title' => 'KELOMPOK ASAL',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [
            [
                'code' => 'UI-OPEN-01',
                'item_code' => 'IT-O1',
                'item_name' => 'Open Item',
                'po_number' => 'PO-O1',
                'qty_planned' => 25,
                'line_number' => 1,
            ],
            [
                'code' => 'UI-CLOSED-01',
                'item_code' => 'IT-C1',
                'item_name' => 'Closed Item',
                'po_number' => 'PO-C1',
                'qty_planned' => 30,
                'line_number' => 2,
            ],
        ], $this->ppicFit)['group'];

        $closedPlan = ProductionPlan::where('code', 'UI-CLOSED-01')->firstOrFail();
        $closedPlan->is_closed = true;
        $closedPlan->save();

        $validTarget = $this->service->createPlanWithItems([
            'date' => '2026-12-10',
            'title' => 'KELOMPOK TUJUAN VALID',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'UI-TGT-01',
            'item_code' => 'IT-T1',
            'item_name' => 'Target Item',
            'po_number' => 'PO-T1',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $otherDomain = $this->service->createPlanWithItems([
            'date' => '2026-12-10',
            'title' => 'KELOMPOK SAND CASTING',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
        ], [[
            'code' => 'UI-SC-01',
            'item_code' => 'IT-SC1',
            'item_name' => 'SC Item',
            'po_number' => 'PO-SC1',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $otherScope = $this->service->createPlanWithItems([
            'date' => '2026-12-10',
            'title' => 'KELOMPOK FLANGE',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'UI-FL-01',
            'item_code' => 'IT-FL1',
            'item_name' => 'Flange Item',
            'po_number' => 'PO-FL1',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFlange)['group'];

        $archivedTarget = $this->service->createPlanWithItems([
            'date' => '2026-12-11',
            'title' => 'KELOMPOK ARSIP',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'UI-ARC-01',
            'item_code' => 'IT-ARC1',
            'item_name' => 'Archived Item',
            'po_number' => 'PO-ARC1',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];
        $archivedTarget->update(['active_group_key' => null]);
        $archivedTarget->delete();

        $response = $this->actingAs($this->ppicFit)
            ->get(route('plan.index', ['plan_group_id' => $source->id]));

        $response->assertOk();
        $response->assertSee('Pindah ke Rencana Lain');
        $response->assertSee('selectAllTransfer', false);
        $response->assertSee('transferModal', false);
        $response->assertSee('CLOSED');
        $response->assertSee('KELOMPOK TUJUAN VALID');
        $response->assertDontSee($otherDomain->title);
        $response->assertDontSee($otherScope->title);
        $response->assertDontSee($archivedTarget->title);
    }

    public function test_single_bulk_cross_date_and_reverse_transfer_preserve_id_and_created_at(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:15:00', 'Asia/Jakarta'));
        $sourceResult = $this->service->createPlanWithItems([
            'date' => '2026-12-01',
            'title' => 'RENCANA AWAL',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [
            [
                'code' => 'TRF-01',
                'item_code' => 'IT-1',
                'item_name' => 'Item 1',
                'po_number' => 'PO-1',
                'qty_planned' => 40,
                'line_number' => 1,
            ],
            [
                'code' => 'TRF-02',
                'item_code' => 'IT-2',
                'item_name' => 'Item 2',
                'po_number' => 'PO-2',
                'qty_planned' => 50,
                'line_number' => 2,
            ],
            [
                'code' => 'TRF-03',
                'item_code' => 'IT-3',
                'item_name' => 'Item 3',
                'po_number' => 'PO-3',
                'qty_planned' => 60,
                'line_number' => 3,
            ],
        ], $this->ppicFit);

        $source = $sourceResult['group'];
        $p1 = ProductionPlan::where('code', 'TRF-01')->firstOrFail();
        $p2 = ProductionPlan::where('code', 'TRF-02')->firstOrFail();
        $p3 = ProductionPlan::where('code', 'TRF-03')->firstOrFail();

        $p1OriginalId = $p1->id;
        $p2OriginalId = $p2->id;
        $p3OriginalId = $p3->id;
        $p1OriginalCreatedAt = $p1->created_at->toIso8601String();
        $p2OriginalCreatedAt = $p2->created_at->toIso8601String();
        $p3OriginalCreatedAt = $p3->created_at->toIso8601String();

        Carbon::setTestNow(Carbon::parse('2026-12-16 14:00:00', 'Asia/Jakarta'));
        $target = $this->service->createPlanWithItems([
            'date' => '2026-12-20',
            'title' => 'RENCANA BARU DESEMBER',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'TRF-TGT',
            'item_code' => 'IT-T',
            'item_name' => 'Item Target',
            'po_number' => 'PO-T',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        // 1) Single transfer via HTTP
        $singleResponse = $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $target->id,
            'plan_ids' => [$p1->id],
            'reason' => 'Salah masuk batch awal',
        ]);
        $singleResponse->assertRedirect(route('plan.index', ['plan_group_id' => $target->id]));
        $singleResponse->assertSessionHas('success');

        $p1->refresh();
        $this->assertSame($p1OriginalId, $p1->id);
        $this->assertSame($p1OriginalCreatedAt, $p1->created_at->toIso8601String());
        $this->assertSame($target->id, (int) $p1->plan_group_id);
        $this->assertSame('RENCANA BARU DESEMBER', $p1->title);

        // 2) Bulk transfer via HTTP
        $bulkResponse = $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $target->id,
            'plan_ids' => [$p2->id, $p3->id],
            'reason' => 'Gabung pengiriman customer',
        ]);
        $bulkResponse->assertRedirect(route('plan.index', ['plan_group_id' => $target->id]));

        $p2->refresh();
        $p3->refresh();
        $this->assertSame($p2OriginalId, $p2->id);
        $this->assertSame($p3OriginalId, $p3->id);
        $this->assertSame($p2OriginalCreatedAt, $p2->created_at->toIso8601String());
        $this->assertSame($p3OriginalCreatedAt, $p3->created_at->toIso8601String());
        $this->assertSame($target->id, (int) $p2->plan_group_id);
        $this->assertSame($target->id, (int) $p3->plan_group_id);

        $bulkLogs = ProductionPlanAuditLog::whereIn('production_plan_id', [$p2->id, $p3->id])
            ->where('action', ProductionPlanAuditLog::ACTION_TRANSFER)
            ->get();
        $this->assertCount(2, $bulkLogs);
        $this->assertSame($bulkLogs[0]->batch_uuid, $bulkLogs[1]->batch_uuid);
        $this->assertSame('RENCANA AWAL', $bulkLogs[0]->from_title_snapshot);
        $this->assertSame('RENCANA BARU DESEMBER', $bulkLogs[0]->to_title_snapshot);
        $this->assertSame('Gabung pengiriman customer', $bulkLogs[0]->reason);
        $this->assertSame('PPIC Fit 2C', $bulkLogs[0]->acted_by_name_snapshot);

        // 3) Reverse transfer back to source
        $reverseResponse = $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $target->id,
            'target_group_id' => $source->id,
            'plan_ids' => [$p1->id],
            'reason' => 'Kembalikan ke rencana asal',
        ]);
        $reverseResponse->assertRedirect(route('plan.index', ['plan_group_id' => $source->id]));

        $p1->refresh();
        $this->assertSame($p1OriginalId, $p1->id);
        $this->assertSame($p1OriginalCreatedAt, $p1->created_at->toIso8601String());
        $this->assertSame($source->id, (int) $p1->plan_group_id);
        $this->assertSame('RENCANA AWAL', $p1->title);
    }

    public function test_rejects_invalid_transfers_and_rolls_back_atomically_with_zero_audit_logs(): void
    {
        $source = $this->service->createPlanWithItems([
            'date' => '2026-12-05',
            'title' => 'SRC GROUP',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [
            [
                'code' => 'VAL-OPEN-01',
                'item_code' => 'IT-VO1',
                'item_name' => 'Open',
                'po_number' => 'PO-VO1',
                'qty_planned' => 20,
                'line_number' => 1,
            ],
            [
                'code' => 'VAL-CLOSED-01',
                'item_code' => 'IT-VC1',
                'item_name' => 'Closed',
                'po_number' => 'PO-VC1',
                'qty_planned' => 20,
                'line_number' => 2,
            ],
        ], $this->ppicFit)['group'];

        $openPlan = ProductionPlan::where('code', 'VAL-OPEN-01')->firstOrFail();
        $closedPlan = ProductionPlan::where('code', 'VAL-CLOSED-01')->firstOrFail();
        $closedPlan->is_closed = true;
        $closedPlan->save();

        $sameScopeTarget = $this->service->createPlanWithItems([
            'date' => '2026-12-06',
            'title' => 'VALID TGT',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'VAL-TGT-01',
            'item_code' => 'IT-VT1',
            'item_name' => 'Target',
            'po_number' => 'PO-VT1',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];
        $foreignPlan = ProductionPlan::where('code', 'VAL-TGT-01')->firstOrFail();

        $otherDomain = $this->service->createPlanWithItems([
            'date' => '2026-12-06',
            'title' => 'OTHER DOMAIN',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
        ], [[
            'code' => 'VAL-SC-01',
            'item_code' => 'IT-SC',
            'item_name' => 'SC',
            'po_number' => 'PO-SC',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $otherScope = $this->service->createPlanWithItems([
            'date' => '2026-12-06',
            'title' => 'OTHER SCOPE',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'VAL-FL-01',
            'item_code' => 'IT-FL',
            'item_name' => 'FL',
            'po_number' => 'PO-FL',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFlange)['group'];

        $archivedTarget = $this->service->createPlanWithItems([
            'date' => '2026-12-06',
            'title' => 'ARCHIVED TGT',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'VAL-AR-01',
            'item_code' => 'IT-AR',
            'item_name' => 'AR',
            'po_number' => 'PO-AR',
            'qty_planned' => 10,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];
        $archivedTarget->update(['active_group_key' => null]);
        $archivedTarget->delete();

        // Cross-domain rejected
        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $otherDomain->id,
            'plan_ids' => [$openPlan->id],
            'reason' => 'Test cross domain',
        ])->assertSessionHas('error');

        // Cross-scope rejected (403)
        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $otherScope->id,
            'plan_ids' => [$openPlan->id],
            'reason' => 'Test cross scope',
        ])->assertForbidden();

        // Archived target rejected
        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $archivedTarget->id,
            'plan_ids' => [$openPlan->id],
            'reason' => 'Test archived',
        ])->assertSessionHas('error');

        // Same group rejected
        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $source->id,
            'plan_ids' => [$openPlan->id],
            'reason' => 'Test same group',
        ])->assertSessionHas('error');

        // Closed item rejected
        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $sameScopeTarget->id,
            'plan_ids' => [$closedPlan->id],
            'reason' => 'Test closed',
        ])->assertSessionHas('error');

        // Foreign item not in source_group_id rejected
        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $sameScopeTarget->id,
            'plan_ids' => [$foreignPlan->id],
            'reason' => 'Test wrong source',
        ])->assertSessionHas('error');

        // Mixed open + closed atomic rollback
        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $sameScopeTarget->id,
            'plan_ids' => [$openPlan->id, $closedPlan->id],
            'reason' => 'Test mixed atomic rollback',
        ])->assertSessionHas('error');

        // Empty reason validation
        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $source->id,
            'target_group_id' => $sameScopeTarget->id,
            'plan_ids' => [$openPlan->id],
            'reason' => '   ',
        ])->assertSessionHasErrors('reason');

        $openPlan->refresh();
        $closedPlan->refresh();
        $this->assertSame($source->id, (int) $openPlan->plan_group_id);
        $this->assertSame($source->id, (int) $closedPlan->plan_group_id);
        $this->assertSame(0, ProductionPlanAuditLog::where('action', ProductionPlanAuditLog::ACTION_TRANSFER)->count());
    }

    public function test_downstream_relations_and_production_status_kelompok_filters_stay_consistent_across_all_modules(): void
    {
        $permExec = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $permVis = Permission::firstOrCreate(['name' => 'access_production_visibility', 'guard_name' => 'web']);
        $this->ppicFit->givePermissionTo([$permExec, $permVis]);

        // 1. LOST WAX + FITTING downstream + Production Status Kelompok Filter
        $lwSrc = $this->service->createPlanWithItems([
            'date' => '2026-12-02',
            'title' => 'LW KELOMPOK LAMA',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'LW-DS-01',
            'item_code' => 'IT-LW1',
            'item_name' => 'Tee 1 Inch',
            'po_number' => 'PO-LW1',
            'customer' => 'CUST A',
            'size' => '1"',
            'aisi' => '304',
            'qty_planned' => 100,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $lwTgt = $this->service->createPlanWithItems([
            'date' => '2026-12-08',
            'title' => 'LW KELOMPOK BARU',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'LW-TGT-01',
            'item_code' => 'IT-LWT',
            'item_name' => 'Elbow 1 Inch',
            'po_number' => 'PO-LWT',
            'customer' => 'CUST A',
            'size' => '1"',
            'aisi' => '304',
            'qty_planned' => 50,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $lwPlan = ProductionPlan::where('code', 'LW-DS-01')->firstOrFail();

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'SPK-LW-2C-001',
            'scheduled_date' => '2026-12-03',
            'status' => 'ISSUED',
            'created_by' => $this->ppicFit->id,
        ]);
        $printLine = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $lwPlan->id,
            'qty_ordered' => 60,
            'qty_executed_good' => 45,
            'qty_executed_defect' => 5,
            'code' => $lwPlan->code,
            'customer' => $lwPlan->customer,
            'item_name' => $lwPlan->item_name,
            'size' => $lwPlan->size,
            'aisi' => $lwPlan->aisi,
        ]);

        $lwCasting = LostWaxCastingResult::create([
            'heat_number' => 'H-2C-001',
            'active_heat_number' => 'H-2C-001',
            'cast_date' => '2026-12-03',
            'furnace' => 'F1',
            'shift' => '1',
            'operator_name' => 'Op LW',
            'total_trees' => 1,
            'total_pcs' => 45,
            'status' => 'COMPLETED',
            'recorded_by' => $this->ppicFit->id,
        ]);
        $lwKitir = LostWaxKitir::create([
            'lost_wax_casting_result_id' => $lwCasting->id,
            'traveler_number' => 'PFKTR-2C-001',
            'production_code' => $lwPlan->code,
            'customer' => $lwPlan->customer,
            'item_name' => $lwPlan->item_name,
            'tree_count' => 1,
            'quantity_pcs' => 45,
            'print_count' => 1,
            'needs_reprint' => false,
            'issued_at' => now(),
            'printed_at' => now(),
            'issued_by' => $this->ppicFit->id,
            'last_printed_by' => $this->ppicFit->id,
        ]);
        $fittingTransfer = FittingTransfer::create([
            'transfer_number' => 'FT-2C-001',
            'transfer_date' => '2026-12-04',
            'transferred_by' => $this->ppicFit->id,
            'total_kitirs' => 1,
            'total_pcs' => 45,
            'total_weight_kg' => 22.50,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);
        $fittingItem = FittingItem::create([
            'fitting_transfer_id' => $fittingTransfer->id,
            'lost_wax_kitir_id' => $lwKitir->id,
            'active_kitir_id' => $lwKitir->id,
            'lost_wax_casting_result_id' => $lwCasting->id,
            'production_plan_id' => $lwPlan->id,
            'traveler_number' => 'PFKTR-2C-001',
            'heat_number' => 'H-2C-001',
            'cast_date' => '2026-12-03',
            'production_code' => $lwPlan->code,
            'item_code' => $lwPlan->item_code,
            'item_name' => $lwPlan->item_name,
            'customer' => $lwPlan->customer,
            'line_number' => $lwPlan->line_number,
            'tree_count' => 1,
            'qty_transferred' => 45,
            'unit_weight_kg' => 0.5000,
            'total_weight_kg' => 22.50,
            'current_stage' => FittingItem::STAGE_NETTO_PF,
            'status' => FittingItem::STATUS_ACTIVE,
        ]);

        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $lwSrc->id,
            'target_group_id' => $lwTgt->id,
            'plan_ids' => [$lwPlan->id],
            'reason' => 'Perapian kelompok Lost Wax & Fitting',
        ])->assertRedirect(route('plan.index', ['plan_group_id' => $lwTgt->id]));

        $printLine->refresh();
        $fittingItem->refresh();
        $this->assertSame($lwPlan->id, (int) $printLine->production_plan_id);
        $this->assertSame(60, (int) $printLine->qty_ordered);
        $this->assertSame(45, (int) $printLine->qty_executed_good);
        $this->assertSame($lwPlan->id, (int) $fittingItem->production_plan_id);
        $this->assertSame(45, (int) $fittingItem->qty_transferred);

        // Lost Wax Production Status Kelompok filter (HTTP)
        $lwHttpNew = $this->actingAs($this->ppicFit)->get('/lost-wax/production-status?'.http_build_query([
            'planning_groups' => ['LW KELOMPOK BARU'],
            'filter' => 'all',
        ]));
        $lwHttpNew->assertOk();
        $lwHttpNew->assertSee('LW-DS-01');

        $lwHttpOld = $this->actingAs($this->ppicFit)->get('/lost-wax/production-status?'.http_build_query([
            'planning_groups' => ['LW KELOMPOK LAMA'],
            'filter' => 'all',
        ]));
        $lwHttpOld->assertOk();
        $lwHttpOld->assertDontSee('LW-DS-01');

        // Fitting Production Status Kelompok filter (HTTP)
        $fitHttpNew = $this->actingAs($this->ppicFit)->get('/fitting/production-status?'.http_build_query([
            'planning_groups' => ['LW KELOMPOK BARU'],
            'tab' => 'all',
        ]));
        $fitHttpNew->assertOk();
        $fitHttpNew->assertSee('LW-DS-01');

        $fitHttpOld = $this->actingAs($this->ppicFit)->get('/fitting/production-status?'.http_build_query([
            'planning_groups' => ['LW KELOMPOK LAMA'],
            'tab' => 'all',
        ]));
        $fitHttpOld->assertOk();
        $fitHttpOld->assertDontSee('LW-DS-01');

        // 2. SAND CASTING downstream + Production Status Kelompok Filter
        $scSrc = $this->service->createPlanWithItems([
            'date' => '2026-12-02',
            'title' => 'SC KELOMPOK LAMA',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
        ], [[
            'code' => 'SC-DS-01',
            'item_code' => 'IT-SC1',
            'item_name' => 'Flange 2 Inch',
            'po_number' => 'PO-SC1',
            'customer' => 'CUST B',
            'size' => '2"',
            'aisi' => '316',
            'qty_planned' => 80,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $scTgt = $this->service->createPlanWithItems([
            'date' => '2026-12-09',
            'title' => 'SC KELOMPOK BARU',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
        ], [[
            'code' => 'SC-TGT-01',
            'item_code' => 'IT-SCT',
            'item_name' => 'Flange 3 Inch',
            'po_number' => 'PO-SCT',
            'customer' => 'CUST B',
            'size' => '3"',
            'aisi' => '316',
            'qty_planned' => 40,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $scPlan = ProductionPlan::where('code', 'SC-DS-01')->firstOrFail();

        $scOrder = SandCastingCastingOrder::create([
            'casting_order_number' => 'CO-SC-2C-001',
            'scheduled_date' => '2026-12-03',
            'status' => 'OPEN',
            'created_by' => $this->ppicFit->id,
        ]);
        $scOrderLine = SandCastingCastingOrderLine::create([
            'sand_casting_casting_order_id' => $scOrder->id,
            'production_plan_id' => $scPlan->id,
            'qty_ordered' => 50,
            'code' => $scPlan->code,
            'customer' => $scPlan->customer,
            'item_name' => $scPlan->item_name,
            'size' => $scPlan->size,
            'aisi' => $scPlan->aisi,
        ]);
        $scResult = SandCastingCastingResult::create([
            'heat_number' => 'HSC-2C-001',
            'cast_date' => '2026-12-04',
            'furnace' => 'F1',
            'shift' => '1',
            'operator_name' => 'Op Test',
            'recorded_by' => $this->ppicFit->id,
        ]);
        $scResultLine = SandCastingCastingResultLine::create([
            'sand_casting_casting_result_id' => $scResult->id,
            'sand_casting_casting_order_line_id' => $scOrderLine->id,
            'production_plan_id' => $scPlan->id,
            'traveler_number' => 'TRV-SC-2C-001',
            'qty_good' => 38,
            'qty_reject' => 2,
            'unit_weight_kg' => 1.50,
            'total_weight_kg' => 57.00,
            'current_stage' => 'netto',
        ]);

        $this->actingAs($this->ppicFit)->post(route('plan.transfer'), [
            'source_group_id' => $scSrc->id,
            'target_group_id' => $scTgt->id,
            'plan_ids' => [$scPlan->id],
            'reason' => 'Perapian kelompok Sand Casting',
        ])->assertRedirect(route('plan.index', ['plan_group_id' => $scTgt->id]));

        $scOrderLine->refresh();
        $scResultLine->refresh();
        $this->assertSame($scPlan->id, (int) $scOrderLine->production_plan_id);
        $this->assertSame(50, (int) $scOrderLine->qty_ordered);
        $this->assertSame($scPlan->id, (int) $scResultLine->production_plan_id);
        $this->assertSame(38, (int) $scResultLine->qty_good);
        $this->assertSame(2, (int) $scResultLine->qty_reject);
        $this->assertSame('netto', $scResultLine->current_stage);

        $scHttpNew = $this->actingAs($this->ppicFit)->get('/sand-casting/production-status?'.http_build_query([
            'planning_groups' => ['SC KELOMPOK BARU'],
            'tab' => 'all',
        ]));
        $scHttpNew->assertOk();
        $scHttpNew->assertSee('SC-DS-01');

        $scHttpOld = $this->actingAs($this->ppicFit)->get('/sand-casting/production-status?'.http_build_query([
            'planning_groups' => ['SC KELOMPOK LAMA'],
            'tab' => 'all',
        ]));
        $scHttpOld->assertOk();
        $scHttpOld->assertDontSee('SC-DS-01');
    }
}
