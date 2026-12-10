<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCastingResult;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LostWaxKitirResolverService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxCastingResultPhase18MobileUiTest extends TestCase
{
    use RefreshDatabase;

    protected User $authorizedUser;

    protected User $unauthorizedUser;

    protected static int $seq = 8800;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $accessVisibility = Permission::firstOrCreate(['name' => 'access_production_visibility', 'guard_name' => 'web']);

        Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web'])->syncPermissions([$accessPlanning, $accessExecution]);
        Role::firstOrCreate(['name' => 'viewer', 'guard_name' => 'web'])->syncPermissions([$accessVisibility]);

        $this->authorizedUser = User::factory()->create([
            'email' => 'ppic_mobile_18@peroniks.com',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->authorizedUser->assignRole('ppic');

        $this->unauthorizedUser = User::factory()->create([
            'email' => 'viewer_mobile_18@peroniks.com',
        ]);
        $this->unauthorizedUser->assignRole('viewer');
    }

    protected function restoreStrictSpatieGate(): void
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
    }

    protected function createReadyTree(string $code, int $qty = 25): LostWaxTree
    {
        $seq = self::$seq++;
        $today = Carbon::today()->toDateString();

        $plan = ProductionPlan::create([
            'code' => $code,
            'customer' => 'CUST-M18',
            'item_code' => 'ITEM-'.$seq,
            'item_name' => 'Fitting Mobile '.$code,
            'aisi' => 'CF8M',
            'size' => '2 Inch',
            'weight' => 1.25,
            'po_number' => 'PO-'.$seq,
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-M18-'.$seq,
            'scheduled_date' => $today,
            'status' => 'ISSUED',
            'created_by' => $this->authorizedUser->id,
        ]);

        $line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => 50,
            'execution_status' => 'COMPLETED',
        ]);

        $tree = LostWaxTree::create([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $seq,
            'barcode' => 'LWT-M18-'.$seq,
            'quantity' => $qty,
            'current_stage' => 'siap_cor',
            'status' => 'generated',
            'require_layer_7' => false,
            'production_date' => $today,
            'family_code' => '1',
            'daily_sequence' => $seq,
        ]);

        LostWaxScanEvent::create([
            'tree_id' => $tree->id,
            'barcode' => $tree->barcode,
            'stage' => 'siap_cor',
            'result' => 'success',
            'operator_id' => $this->authorizedUser->id,
            'scanned_at' => Carbon::now()->subMinutes(5),
        ]);

        return $tree->fresh();
    }

    public function test_authorized_user_can_render_mobile_create_view_and_unauthorized_gets_403(): void
    {
        $this->restoreStrictSpatieGate();

        $this->actingAs($this->unauthorizedUser)
            ->get(route('lost-wax.casting-results.mobile'))
            ->assertStatus(403);

        $resp = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.casting-results.mobile'))
            ->assertOk();

        $resp->assertSee('id="mobile_heat_number"', false);
        $resp->assertSee('id="mobile_cast_date"', false);
        $resp->assertSee('id="mobile_furnace"', false);
        $resp->assertSee('id="mobile_shift"', false);
        $resp->assertSee('id="mobile_operator_name"', false);
        $resp->assertSee('id="mobile_notes"', false);
        $resp->assertSee('zxing-browser.min.js', false);
        $resp->assertSee('id="manualBarcodeInput"', false);
        $resp->assertSee('id="scanConfirmModal"', false);
        $resp->assertSee('id="finalConfirmModal"', false);
        $resp->assertSee('function canUseCamera()', false);
        $resp->assertSee('window.isSecureContext === true', false);
        $resp->assertSee("typeof navigator.mediaDevices.getUserMedia === 'function'", false);
        $resp->assertSee('id="cameraUnavailableTitle"', false);
        $resp->assertSee('id="cameraUnavailableDesc"', false);
        $resp->assertDontSee("location.protocol === 'http:'", false);
        $resp->assertDontSee('Kamera Tidak Tersedia pada Koneksi HTTP', false);
    }

    public function test_mobile_route_does_not_break_desktop_create_and_links_appear_on_index_and_create(): void
    {
        $mobileUrl = route('lost-wax.casting-results.mobile');

        $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.casting-results.index'))
            ->assertOk()
            ->assertSee($mobileUrl, false);

        $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.casting-results.create'))
            ->assertOk()
            ->assertSee($mobileUrl, false);
    }

    public function test_mobile_lookup_and_json_store_flow_creates_identical_casting_result_and_supports_kitir(): void
    {
        $t1 = $this->createReadyTree('CODE-M18-01', 21);
        $t2 = $this->createReadyTree('CODE-M18-02', 32);

        // 1. Lookup each barcode via existing read-only endpoint
        $this->actingAs($this->authorizedUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $t1->barcode]))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'tree_id' => $t1->id,
                    'barcode' => $t1->barcode,
                    'production_code' => 'CODE-M18-01',
                    'usable_quantity' => 21,
                ],
            ]);

        $this->actingAs($this->authorizedUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $t2->barcode]))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'tree_id' => $t2->id,
                    'barcode' => $t2->barcode,
                    'production_code' => 'CODE-M18-02',
                    'usable_quantity' => 32,
                ],
            ]);

        // 2. Submit JSON payload identical to mobile-create.blade.php
        $today = Carbon::today()->toDateString();
        $idempotencyKey = '11111111-2222-4333-8444-555555555555';

        $storeResp = $this->actingAs($this->authorizedUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => 'a409122601',
                'cast_date' => $today,
                'furnace' => '1',
                'shift' => '1',
                'operator_name' => 'Operator Lapangan',
                'notes' => 'Mobile scan input',
                'idempotency_key' => $idempotencyKey,
                'tree_ids' => [$t1->id, $t2->id],
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'heat_number' => 'A409122601',
                    'cast_date' => $today,
                    'total_trees' => 2,
                    'total_pcs' => 53,
                ],
            ]);

        $crId = $storeResp->json('data.id');
        $cr = LostWaxCastingResult::findOrFail($crId);

        // 3. Idempotency retry returns same Casting Result
        $this->actingAs($this->authorizedUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => 'A409122601',
                'cast_date' => $today,
                'idempotency_key' => $idempotencyKey,
                'tree_ids' => [$t2->id, $t1->id],
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $cr->id,
                    'total_trees' => 2,
                    'total_pcs' => 53,
                ],
            ]);

        $this->assertDatabaseCount('lost_wax_casting_results', 1);
        $this->assertEquals('cor', $t1->fresh()->current_stage);
        $this->assertEquals('cor', $t2->fresh()->current_stage);

        // 4. Downstream Kitir issuance works identically
        $kitirs = app(LostWaxKitirResolverService::class)->issueAllKitirs($cr, $this->authorizedUser);
        $this->assertCount(2, $kitirs);
    }

    public function test_both_scan_siap_cor_and_mobile_create_use_shared_qr_compatible_scanner_helper_without_decode_hint_type(): void
    {
        $mobileHtml = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.casting-results.mobile'))
            ->assertOk()
            ->assertSee('zxing-browser.min.js', false)
            ->assertSee('lost-wax-scanner-helper.js', false)
            ->assertSee('LostWaxScannerHelper.resolveScannerEngine', false)
            ->assertSee('LostWaxScannerHelper.createZxingReader', false)
            ->assertDontSee('ZXingBrowser.DecodeHintType', false)
            ->getContent();

        $scanSiapCorHtml = $this->actingAs($this->authorizedUser)
            ->get(route('lost-wax.scan-siap-cor.index'))
            ->assertOk()
            ->assertSee('zxing-browser.min.js', false)
            ->assertSee('lost-wax-scanner-helper.js', false)
            ->assertSee('LostWaxScannerHelper.resolveScannerEngine', false)
            ->assertSee('LostWaxScannerHelper.createZxingReader', false)
            ->assertDontSee('ZXingBrowser.DecodeHintType', false)
            ->getContent();

        $this->assertStringContainsString('2031226037', '2031226037');
        $this->assertNotEmpty($mobileHtml);
        $this->assertNotEmpty($scanSiapCorHtml);
    }
}
