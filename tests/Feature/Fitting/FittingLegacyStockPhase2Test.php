<?php

namespace Tests\Feature\Fitting;

use App\Models\FittingItem;
use App\Models\FittingLegacyStock;
use App\Models\FittingStageExecution;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingStageAuthorizationService;
use App\Services\Fitting\FittingStageExecutionService;
use App\Services\Integration\MasterDataHeatNumberPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FittingLegacyStockPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminPpicPf;

    protected User $spvNetto;

    protected User $unauthorizedUser;

    protected ProductionPlan $legacyPlan;

    protected ProductionPlan $normalPlan;

    protected ProductionPlan $sandCastingPlan;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (FittingStageAuthorizationService::ALL_PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }
        Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);

        $adminPpicRole = Role::firstOrCreate(['name' => FittingStageAuthorizationService::ROLE_ADMIN_PPIC_FITTING, 'guard_name' => 'web']);
        $adminPpicRole->syncPermissions(FittingStageAuthorizationService::ADMIN_PPIC_FITTING_PERMISSIONS);

        $spvRole = Role::firstOrCreate(['name' => FittingStageAuthorizationService::ROLE_SPV_FITTING, 'guard_name' => 'web']);
        $spvRole->syncPermissions([FittingStageAuthorizationService::PERMISSION_EXECUTION]);

        $ppicRole = Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web']);
        $ppicRole->syncPermissions(['access_planning', 'access_execution']);

        $this->adminPpicPf = User::factory()->create([
            'email' => FittingStageAuthorizationService::EMAIL_ADMIN_PPIC_PF,
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->adminPpicPf->assignRole($adminPpicRole);

        $this->spvNetto = User::factory()->create([
            'email' => 'spv_netto_leg@peroniks.com',
            'assigned_stage' => FittingItem::STAGE_NETTO_PF,
        ]);
        $this->spvNetto->assignRole($spvRole);

        $this->unauthorizedUser = User::factory()->create([
            'email' => 'ppic_other@peroniks.com',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->unauthorizedUser->assignRole($ppicRole);

        $this->legacyPlan = ProductionPlan::create([
            'code' => 'LEG-PLAN-001',
            'title' => 'STOK LAMA FITTING',
            'item_code' => 'IC-LEG-1',
            'item_name' => 'SS304 ELBOW 90 LEGACY',
            'aisi' => '304',
            'size' => '2"',
            'weight' => 1.50,
            'po_number' => 'PO-LEG-1',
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

        $this->normalPlan = ProductionPlan::create([
            'code' => 'NRM-PLAN-001',
            'title' => 'NORMAL FITTING',
            'item_code' => 'IC-NRM-1',
            'item_name' => 'SS304 TEE NORMAL',
            'aisi' => '304',
            'size' => '1"',
            'weight' => 0.80,
            'po_number' => 'PO-NRM-1',
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'planning',
        ]);

        $this->sandCastingPlan = ProductionPlan::create([
            'code' => 'SC-PLAN-001',
            'title' => 'SAND CASTING',
            'item_code' => 'IC-SC-1',
            'item_name' => 'FLANGE SC',
            'aisi' => '304',
            'size' => '4"',
            'weight' => 3.00,
            'po_number' => 'PO-SC-1',
            'po_quantity' => 50,
            'qty_planned' => 50,
            'qty_remaining' => 50,
            'line_number' => 1,
            'customer' => 'LOKAL',
            'product_scope' => 'FLANGE_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'origin_type' => ProductionPlan::ORIGIN_NORMAL,
            'status' => 'planning',
        ]);
    }

    public function test_1_2_and_3_rbac_and_only_legacy_plans_selectable(): void
    {
        // 1: Admin PPIC Fitting can access index, create (autocomplete UI, no basket_code input), search-plans, search-heat
        $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.index'))->assertOk();
        $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.create'))
            ->assertOk()
            ->assertSee('plan-search-input')
            ->assertDontSee('name="items[0][basket_code]"', false);
        $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.search-plans'))
            ->assertOk()
            ->assertSee('LEG-PLAN-001')
            ->assertDontSee('NRM-PLAN-001')
            ->assertDontSee('SC-PLAN-001');
        $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.search-plans', ['q' => 'ELBOW']))
            ->assertOk()
            ->assertSee('LEG-PLAN-001')
            ->assertDontSee('NRM-PLAN-001');
        $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.search-heat', ['q' => 'HN']))->assertOk();

        // 2: Unauthorized user and SPV rejected with 403 across all routes
        foreach ([$this->unauthorizedUser, $this->spvNetto] as $actor) {
            $this->actingAs($actor)->get(route('fitting.legacy-stock.index'))->assertForbidden();
            $this->actingAs($actor)->get(route('fitting.legacy-stock.create'))->assertForbidden();
            $this->actingAs($actor)->get(route('fitting.legacy-stock.search-plans'))->assertForbidden();
            $this->actingAs($actor)->get(route('fitting.legacy-stock.search-heat'))->assertForbidden();
            $this->actingAs($actor)->post(route('fitting.legacy-stock.store'), [])->assertForbidden();
        }
    }

    public function test_4_5_11_and_12_rejects_normal_sand_casting_invalid_qty_and_invalid_line(): void
    {
        // 4: Normal plan rejected
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [[
                'production_plan_id' => $this->normalPlan->id,
                'basket_code' => 'B-REJ-1',
                'item_name' => 'Test',
                'heat_number' => 'HN-1',
                'qty' => 10,
                'line_number' => 1,
                'opname_date' => '2026-12-22',
            ]],
        ])->assertSessionHas('error');
        $this->assertDatabaseCount('fitting_legacy_stocks', 0);

        // 5: Sand Casting plan rejected
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [[
                'production_plan_id' => $this->sandCastingPlan->id,
                'basket_code' => 'B-REJ-2',
                'item_name' => 'Test',
                'heat_number' => 'HN-1',
                'qty' => 10,
                'line_number' => 1,
                'opname_date' => '2026-12-22',
            ]],
        ])->assertSessionHas('error');

        // 11: Qty 0 and negative rejected
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [[
                'production_plan_id' => $this->legacyPlan->id,
                'basket_code' => 'B-REJ-3',
                'item_name' => 'Test',
                'heat_number' => 'HN-1',
                'qty' => 0,
                'line_number' => 1,
                'opname_date' => '2026-12-22',
            ]],
        ])->assertSessionHasErrors('items.0.qty');

        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [[
                'production_plan_id' => $this->legacyPlan->id,
                'basket_code' => 'B-REJ-4',
                'item_name' => 'Test',
                'heat_number' => 'HN-1',
                'qty' => -5,
                'line_number' => 1,
                'opname_date' => '2026-12-22',
            ]],
        ])->assertSessionHasErrors('items.0.qty');

        // 12: Line number outside 1..4 rejected
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [[
                'production_plan_id' => $this->legacyPlan->id,
                'basket_code' => 'B-REJ-5',
                'item_name' => 'Test',
                'heat_number' => 'HN-1',
                'qty' => 10,
                'line_number' => 5,
                'opname_date' => '2026-12-22',
            ]],
        ])->assertSessionHasErrors('items.0.line_number');
    }

    public function test_6_to_10_13_and_19_one_basket_one_kitir_idempotency_null_cast_date_and_kpi_payload(): void
    {
        $payload = [
            'idempotency_key' => 'idem-leg-batch-001',
            'items' => [
                [
                    'production_plan_id' => $this->legacyPlan->id,
                    'basket_code' => 'B-001',
                    'item_code' => 'IC-LEG-1',
                    'item_name' => 'SS304 ELBOW 90 LEGACY',
                    'aisi' => '304',
                    'size' => '2"',
                    'heat_number' => 'HN-001',
                    'qty' => 50,
                    'line_number' => 1,
                    'opname_date' => '2026-12-22',
                    'actual_cast_date' => null,
                    'notes' => 'Opname rak lama',
                ],
                [
                    'production_plan_id' => $this->legacyPlan->id,
                    'basket_code' => 'B-002',
                    'item_code' => 'IC-LEG-1',
                    'item_name' => 'SS304 ELBOW 90 LEGACY',
                    'aisi' => '304',
                    'size' => '2"',
                    'heat_number' => 'HN-002',
                    'qty' => 40,
                    'line_number' => 2,
                    'opname_date' => '2026-12-22',
                    'actual_cast_date' => '2026-10-15',
                    'notes' => 'Ada kitir manual',
                ],
            ],
        ];

        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), $payload)->assertRedirect();

        // 10: Duplicate submit with same idempotency_key does NOT create extra records
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), $payload)->assertRedirect();

        // 6 & 7: Exactly 2 FittingLegacyStock and 2 FittingItem
        $this->assertDatabaseCount('fitting_legacy_stocks', 2);
        $this->assertDatabaseCount('fitting_items', 2);

        // 8: Zero fake Lost Wax Casting Results / Kitirs / Transfers
        $this->assertDatabaseCount('lost_wax_casting_results', 0);
        $this->assertDatabaseCount('lost_wax_kitirs', 0);
        $this->assertDatabaseCount('fitting_transfers', 0);

        $stock1 = FittingLegacyStock::where('basket_code', 'B-001')->firstOrFail();
        $stock2 = FittingLegacyStock::where('basket_code', 'B-002')->firstOrFail();
        $item1 = $stock1->fittingItem;
        $item2 = $stock2->fittingItem;

        // 9: Unique barcode with PFKTR-LEG-YYYYMMDD-XXXX format
        $this->assertMatchesRegularExpression('/^PFKTR-LEG-\d{8}-\d{4}$/', $item1->traveler_number);
        $this->assertMatchesRegularExpression('/^PFKTR-LEG-\d{8}-\d{4}$/', $item2->traveler_number);
        $this->assertNotSame($item1->traveler_number, $item2->traveler_number);
        $this->assertSame(FittingItem::ORIGIN_LEGACY_STOCK, $item1->origin_type);
        $this->assertSame(FittingItem::STAGE_NETTO_PF, $item1->current_stage);
        $this->assertSame(FittingItem::STATUS_ACTIVE, $item1->status);
        $this->assertNull($item1->fitting_transfer_id);
        $this->assertNull($item1->lost_wax_kitir_id);
        $this->assertNull($item1->lost_wax_casting_result_id);

        // 13: actual_cast_date NULL stays NULL (NOT filled with opname_date)
        $this->assertNull($stock1->actual_cast_date);
        $this->assertNull($item1->cast_date);
        $this->assertSame('2026-10-15', $item2->cast_date->format('Y-m-d'));

        // Print & Detail accessible with normal Fitting kitir layout & 6 department rows (unscanned)
        $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.show', $stock1))->assertOk()->assertSee('B-001');
        $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.print', $stock1))
            ->assertOk()
            ->assertSee('KITIR PRODUKSI - FITTING')
            ->assertSee('LEGACY STOCK')
            ->assertSee($item1->traveler_number)
            ->assertSee('NETTO PF')
            ->assertSee('KIMIA')
            ->assertSee('MARKING')
            ->assertSee('BUBUT CNC PF')
            ->assertSee('QC PF')
            ->assertSee('GUDANG JADI PF')
            ->assertDontSee('SPV NETTO');

        // 19: MasterDataHeatNumberPublisher builds valid payload without any modification to publisher
        $publisher = app(MasterDataHeatNumberPublisher::class);
        $kpiPayload1 = $publisher->buildPayloadFromFittingItem($item1);
        $kpiPayload2 = $publisher->buildPayloadFromFittingItem($item2);
        $this->assertSame($item1->traveler_number, $kpiPayload1['traveler_number']);
        $this->assertNull($kpiPayload1['heat_date']);
        $this->assertSame('2026-10-15', $kpiPayload2['heat_date']);
        $this->assertSame(50, $kpiPayload1['cor_qty']);
    }

    public function test_14_to_17_cancel_lifecycle_and_scanner_compatibility(): void
    {
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [
                [
                    'production_plan_id' => $this->legacyPlan->id,
                    'basket_code' => 'B-CAN-1',
                    'item_name' => 'SS304 ELBOW 90 LEGACY',
                    'heat_number' => 'HN-C1',
                    'qty' => 25,
                    'line_number' => 1,
                    'opname_date' => '2026-12-22',
                ],
                [
                    'production_plan_id' => $this->legacyPlan->id,
                    'basket_code' => 'B-SCN-1',
                    'item_name' => 'SS304 ELBOW 90 LEGACY',
                    'heat_number' => 'HN-S1',
                    'qty' => 30,
                    'line_number' => 1,
                    'opname_date' => '2026-12-22',
                ],
            ],
        ])->assertRedirect();

        $cancelStock = FittingLegacyStock::where('basket_code', 'B-CAN-1')->firstOrFail();
        $scanStock = FittingLegacyStock::where('basket_code', 'B-SCN-1')->firstOrFail();
        $cancelledTraveler = $cancelStock->fittingItem->traveler_number;
        $scanTraveler = $scanStock->fittingItem->traveler_number;

        // 14: Cancel before any scan succeeds
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.cancel', $cancelStock), [
            'cancellation_reason' => 'Salah input qty',
        ])->assertRedirect();

        $this->assertSame(FittingLegacyStock::STATUS_CANCELLED, $cancelStock->fresh()->status);
        $this->assertNull($cancelStock->fresh()->active_basket_code);
        $this->assertSame(FittingItem::STATUS_CANCELLED, $cancelStock->fittingItem->fresh()->status);

        // 16: Cancelled barcode is never reused on new registration
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [[
                'production_plan_id' => $this->legacyPlan->id,
                'basket_code' => 'B-CAN-1', // active_basket_code was released
                'item_name' => 'SS304 ELBOW 90 LEGACY',
                'heat_number' => 'HN-C2',
                'qty' => 26,
                'line_number' => 1,
                'opname_date' => '2026-12-22',
            ]],
        ])->assertRedirect();
        $newStock = FittingLegacyStock::where('basket_code', 'B-CAN-1')->where('status', FittingLegacyStock::STATUS_ACTIVE)->firstOrFail();
        $this->assertNotSame($cancelledTraveler, $newStock->fittingItem->traveler_number);

        // 17: Existing FittingStageExecutionService scans legacy PFKTR-LEG at netto_pf -> kimia -> marking
        $scanner = app(FittingStageExecutionService::class);
        $execNetto = $scanner->scanStage($scanTraveler, FittingItem::STAGE_NETTO_PF, $this->spvNetto);
        $this->assertInstanceOf(FittingStageExecution::class, $execNetto);
        $this->assertSame(30, (int) $execNetto->input_qty);
        $this->assertSame(FittingItem::STAGE_KIMIA, $scanStock->fittingItem->fresh()->current_stage);

        // 15: Cancel AFTER scan is strictly rejected
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.cancel', $scanStock), [
            'cancellation_reason' => 'Attempt cancel after scan',
        ])->assertSessionHas('error');
        $this->assertSame(FittingLegacyStock::STATUS_ACTIVE, $scanStock->fresh()->status);
        $this->assertSame(FittingItem::STATUS_ACTIVE, $scanStock->fittingItem->fresh()->status);

        // 18: Print kitir AFTER actual scan reflects real execution status (SPV NETTO appears, SPV KIMIA does not)
        $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.print', $scanStock))
            ->assertOk()
            ->assertSee('SPV NETTO')
            ->assertDontSee('SPV KIMIA');
    }

    public function test_21_store_without_basket_code_auto_generates_internal_basket_code_and_supports_multirow(): void
    {
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [
                [
                    'production_plan_id' => $this->legacyPlan->id,
                    'item_code' => 'IC-LEG-1',
                    'item_name' => 'SS304 ELBOW 90 LEGACY',
                    'aisi' => '304',
                    'size' => '2"',
                    'heat_number' => 'HN-AUTO-1',
                    'qty' => 20,
                    'line_number' => 1,
                    'opname_date' => '2026-12-22',
                ],
                [
                    'production_plan_id' => $this->legacyPlan->id,
                    'item_code' => 'IC-LEG-1',
                    'item_name' => 'SS304 ELBOW 90 LEGACY',
                    'aisi' => '316',
                    'size' => '3"',
                    'heat_number' => 'HN-AUTO-2',
                    'qty' => 35,
                    'line_number' => 2,
                    'opname_date' => '2026-12-22',
                ],
            ],
        ])->assertRedirect(route('fitting.legacy-stock.index'));

        $this->assertDatabaseCount('fitting_legacy_stocks', 2);
        $stocks = FittingLegacyStock::orderBy('id')->get();
        $this->assertMatchesRegularExpression('/^BSK-\d{8}-\d{4}$/', $stocks[0]->basket_code);
        $this->assertMatchesRegularExpression('/^BSK-\d{8}-\d{4}$/', $stocks[1]->basket_code);
        $this->assertNotSame($stocks[0]->basket_code, $stocks[1]->basket_code);
        $this->assertMatchesRegularExpression('/^PFKTR-LEG-\d{8}-\d{4}$/', $stocks[0]->fittingItem->traveler_number);
        $this->assertSame('316', $stocks[1]->aisi);
        $this->assertSame('3"', $stocks[1]->size);
    }

    public function test_22_print_sticker_renders_exact_90x50mm_data_rbac_and_cancelled_badge(): void
    {
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.store'), [
            'items' => [
                [
                    'production_plan_id' => $this->legacyPlan->id,
                    'item_code' => 'IC-STK-1',
                    'item_name' => 'ELBOW 90 SS304 KERANJANG A',
                    'aisi' => '304',
                    'size' => '2"',
                    'heat_number' => 'HN-STK-001',
                    'qty' => 45,
                    'line_number' => 1,
                    'opname_date' => '2026-12-23',
                ],
                [
                    'production_plan_id' => $this->legacyPlan->id,
                    'item_code' => 'IC-STK-2',
                    'item_name' => 'TEE SS316 KERANJANG LAIN',
                    'aisi' => '316',
                    'size' => '3"',
                    'heat_number' => 'HN-OTHER-999',
                    'qty' => 88,
                    'line_number' => 2,
                    'opname_date' => '2026-12-23',
                ],
            ],
        ])->assertRedirect(route('fitting.legacy-stock.index'));

        $stockA = FittingLegacyStock::where('heat_number', 'HN-STK-001')->firstOrFail();
        $stockB = FittingLegacyStock::where('heat_number', 'HN-OTHER-999')->firstOrFail();

        // 1. Print A4 page contains Cetak Stiker Keranjang button + keeps Cetak Kitir (A4 Landscape)
        $printA4Resp = $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.print', $stockA));
        $printA4Resp->assertOk();
        $printA4Resp->assertSee('Cetak Stiker Keranjang');
        $printA4Resp->assertSee(route('fitting.legacy-stock.print-sticker', $stockA), false);
        $printA4Resp->assertSee('Cetak Kitir (A4 Landscape)');

        // 2. Authorized user accesses sticker page (200 OK) with exact 90mm x 50mm CSS & isolated data
        $stickerResp = $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.print-sticker', $stockA));
        $stickerResp->assertOk();
        $stickerResp->assertSee('size: 90mm 50mm;', false);
        $stickerResp->assertSee('margin: 0;', false);
        $stickerResp->assertSee('width: 90mm;', false);
        $stickerResp->assertSee('height: 50mm;', false);
        $stickerResp->assertSee('HN-STK-001');
        $stickerResp->assertSee('ELBOW 90 SS304 KERANJANG A');
        $stickerResp->assertSee('45 PCS');
        $stickerResp->assertSee('Browser Print');
        $stickerResp->assertSee('Cetak ke TSC');
        $stickerResp->assertSee('queueDirectTsc()');
        $stickerResp->assertDontSee('HN-OTHER-999');
        $stickerResp->assertDontSee('TEE SS316 KERANJANG LAIN');
        $stickerResp->assertDontSee('DIBATALKAN');

        // 3. Unauthorized user gets 403 for sticker view & thermal queue
        $this->actingAs($this->spvNetto)
            ->get(route('fitting.legacy-stock.print-sticker', $stockA))
            ->assertForbidden();
        $this->actingAs($this->spvNetto)
            ->postJson(route('fitting.legacy-stock.print-thermal', $stockA))
            ->assertForbidden();

        // 4. Queue thermal print creates 90x50 mm TSPL PrintJob and prevents duplicate submission within 15s
        $queueResp1 = $this->actingAs($this->adminPpicPf)
            ->postJson(route('fitting.legacy-stock.print-thermal', $stockA));
        $queueResp1->assertOk()
            ->assertJson(['success' => true]);
        $jobId = $queueResp1->json('job_id');

        $job = \App\Models\PrintJob::findOrFail($jobId);
        $this->assertSame('FITTING_LEGACY_BASKET_LABEL_90X50', $job->template_type);
        $this->assertSame('pending', $job->status);
        $this->assertSame(1, $job->copies);
        $this->assertStringContainsString('SIZE 90 mm, 50 mm', $job->payload_tspl);
        $this->assertStringContainsString('HN-STK-001', $job->payload_tspl);
        $this->assertStringContainsString('ELBOW 90 SS304 KERANJANG A', $job->payload_tspl);
        $this->assertStringContainsString('45 PCS', $job->payload_tspl);
        $this->assertStringNotContainsString('DIBATALKAN', $job->payload_tspl);
        $this->assertStringNotContainsString('HN-OTHER-999', $job->payload_tspl);

        // Rapid duplicate click returns same job_id without creating a second pending job
        $queueResp2 = $this->actingAs($this->adminPpicPf)
            ->postJson(route('fitting.legacy-stock.print-thermal', $stockA));
        $queueResp2->assertOk()
            ->assertJson(['success' => true, 'job_id' => $jobId]);
        $this->assertSame(1, \App\Models\PrintJob::where('template_type', 'FITTING_LEGACY_BASKET_LABEL_90X50')->count());

        // 5. CANCELLED record can still print sticker & queue thermal print with DIBATALKAN marker
        $this->actingAs($this->adminPpicPf)->post(route('fitting.legacy-stock.cancel', $stockA), [
            'cancellation_reason' => 'Salah input opname',
        ])->assertRedirect(route('fitting.legacy-stock.index'));

        $cancelledResp = $this->actingAs($this->adminPpicPf)->get(route('fitting.legacy-stock.print-sticker', $stockA->fresh()));
        $cancelledResp->assertOk();
        $cancelledResp->assertSee('DIBATALKAN');
        $cancelledResp->assertSee('HN-STK-001');
        $cancelledResp->assertSee('45 PCS');

        $cancelledQueueResp = $this->actingAs($this->adminPpicPf)
            ->postJson(route('fitting.legacy-stock.print-thermal', $stockA->fresh()));
        $cancelledQueueResp->assertOk()->assertJson(['success' => true]);
        $cancelledJob = \App\Models\PrintJob::findOrFail($cancelledQueueResp->json('job_id'));
        $this->assertNotSame($jobId, $cancelledJob->id);
        $this->assertStringContainsString('SIZE 90 mm, 50 mm', $cancelledJob->payload_tspl);
        $this->assertStringContainsString('DIBATALKAN', $cancelledJob->payload_tspl);
        $this->assertStringContainsString('HN-STK-001', $cancelledJob->payload_tspl);
    }
}
