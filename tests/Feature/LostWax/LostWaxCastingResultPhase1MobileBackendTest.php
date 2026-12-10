<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCastingResult;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\LostWaxTreeDefect;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\LostWax\LostWaxCastingResultService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxCastingResultPhase1MobileBackendTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $ppicFittingUser;

    protected User $unauthorizedUser;

    protected LostWaxCastingResultService $castingResultService;

    protected static int $seq = 9100;

    protected function setUp(): void
    {
        parent::setUp();

        $accessExecution = Permission::firstOrCreate(['name' => 'access_execution']);
        $accessPlanning = Permission::firstOrCreate(['name' => 'access_planning']);

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->syncPermissions([$accessExecution, $accessPlanning]);

        $ppicRole = Role::firstOrCreate(['name' => 'ppic']);
        $ppicRole->syncPermissions([$accessPlanning, $accessExecution]);

        $salesRole = Role::firstOrCreate(['name' => 'sales']);
        $salesRole->syncPermissions([]);

        $this->adminUser = User::factory()->create(['email' => 'admin_mobile_cor@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->ppicFittingUser = User::factory()->create([
            'email' => 'ppic_fitting_cor@peroniks.com',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFittingUser->assignRole('ppic');

        $this->unauthorizedUser = User::factory()->create(['email' => 'sales_mobile_cor@peroniks.com']);
        $this->unauthorizedUser->assignRole('sales');

        $this->castingResultService = app(LostWaxCastingResultService::class);
    }

    protected function createEligibleTree(array $planAttrs = [], array $treeAttrs = [], bool $withSiapCorScan = true): LostWaxTree
    {
        $seq = self::$seq++;

        $plan = ProductionPlan::create(array_merge([
            'code' => 'CODE-MOB-'.$seq,
            'customer' => 'CUST-MOB-'.$seq,
            'item_code' => 'ITEM-MOB-'.$seq,
            'item_name' => 'Elbow 90 '.$seq,
            'aisi' => 'CF8M',
            'size' => '2 Inch',
            'weight' => 1.50,
            'po_number' => 'PO-MOB-'.$seq,
            'po_quantity' => 100,
            'qty_planned' => 100,
            'qty_remaining' => 100,
            'line_number' => 1,
            'status' => 'planning',
            'product_scope' => 'FITTING_STAINLESS',
        ], $planAttrs));

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => 'PO-LW-'.$seq,
            'scheduled_date' => Carbon::today()->toDateString(),
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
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

        $tree = LostWaxTree::create(array_merge([
            'lost_wax_print_order_line_id' => $line->id,
            'tree_number' => $seq,
            'barcode' => 'LWT-MOB-'.$seq,
            'quantity' => 25,
            'current_stage' => 'siap_cor',
            'status' => 'generated',
            'require_layer_7' => false,
            'production_date' => Carbon::today()->toDateString(),
            'family_code' => '1',
            'daily_sequence' => $seq,
        ], $treeAttrs));

        if ($withSiapCorScan) {
            LostWaxScanEvent::create([
                'tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'stage' => 'siap_cor',
                'result' => 'success',
                'operator_id' => $this->adminUser->id,
                'scanned_at' => Carbon::now()->subMinutes(10),
            ]);
        }

        return $tree->fresh();
    }

    public function test_lookup_valid_barcode_returns_expected_metadata_and_is_read_only(): void
    {
        $tree = $this->createEligibleTree();
        LostWaxTreeAllocation::create([
            'lost_wax_tree_id' => $tree->id,
            'lost_wax_print_order_line_id' => $tree->lost_wax_print_order_line_id,
            'allocated_qty' => 25,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $tree->barcode]));

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'tree_id' => $tree->id,
                    'barcode' => $tree->barcode,
                    'aisi' => 'CF8M',
                    'size' => '2 Inch',
                    'usable_quantity' => 25,
                ],
            ])
            ->assertJsonStructure([
                'success',
                'data' => [
                    'tree_id',
                    'barcode',
                    'production_code',
                    'item_name',
                    'aisi',
                    'size',
                    'usable_quantity',
                    'allocations',
                ],
            ]);

        $this->assertEquals('siap_cor', $tree->fresh()->current_stage);
        $this->assertDatabaseCount('lost_wax_casting_results', 0);
    }

    public function test_lookup_rejects_not_found_barcode(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => 'LWT-TIDAK-ADA']));

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'reason_code' => 'NOT_FOUND',
            ]);
    }

    public function test_lookup_rejects_tree_not_yet_in_siap_cor(): void
    {
        $tree = $this->createEligibleTree([], ['current_stage' => 'lapisan_7'], false);

        $response = $this->actingAs($this->adminUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $tree->barcode]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'reason_code' => 'NOT_READY_FOR_CASTING',
            ]);
    }

    public function test_lookup_rejects_tree_already_consumed_in_casting_result(): void
    {
        $tree = $this->createEligibleTree();
        $this->castingResultService->storeCastingResult([
            'heat_number' => 'A411112601',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tree->id],
        ], $this->adminUser);

        $response = $this->actingAs($this->adminUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $tree->barcode]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'reason_code' => 'ALREADY_CAST',
            ]);
        $this->assertStringContainsString('A411112601', (string) $response->json('message'));
    }

    public function test_lookup_rejects_cancelled_tree(): void
    {
        $tree = $this->createEligibleTree([], ['status' => 'cancelled']);

        $response = $this->actingAs($this->adminUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $tree->barcode]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'reason_code' => 'CANCELLED',
            ]);
    }

    public function test_lookup_rejects_zero_usable_quantity_tree(): void
    {
        $tree = $this->createEligibleTree([], ['quantity' => 10]);
        LostWaxTreeDefect::create([
            'lost_wax_tree_id' => $tree->id,
            'stage' => 'siap_cor',
            'defect_qty' => 10,
            'defect_reason' => 'Rusak',
            'recorded_by' => $this->adminUser->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $tree->barcode]));

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'reason_code' => 'ZERO_USABLE_QTY',
            ]);
    }

    public function test_lookup_blocks_out_of_scope_tree_without_leaking_metadata(): void
    {
        $flangeTree = $this->createEligibleTree(['product_scope' => 'FLANGE_STAINLESS']);

        $response = $this->actingAs($this->ppicFittingUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $flangeTree->barcode]));

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'reason_code' => 'OUT_OF_SCOPE',
            ])
            ->assertJsonMissingPath('data');
    }

    public function test_lookup_blocks_unauthorized_role(): void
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

        $tree = $this->createEligibleTree();

        $response = $this->actingAs($this->unauthorizedUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => $tree->barcode]));

        $response->assertStatus(403);
    }

    public function test_idempotency_returns_same_result_on_identical_retry_and_rejects_mismatched_payload(): void
    {
        $tree1 = $this->createEligibleTree();
        $tree2 = $this->createEligibleTree();
        $key = 'mob-cor-uuid-123456';
        $castDate = Carbon::today()->toDateString();

        $firstResponse = $this->actingAs($this->adminUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => '  a411112609 ',
                'cast_date' => $castDate,
                'idempotency_key' => $key,
                'tree_ids' => [$tree1->id],
            ]);

        $firstResponse->assertOk()->assertJson(['success' => true]);
        $createdId = $firstResponse->json('data.id');

        $this->assertDatabaseHas('lost_wax_casting_results', [
            'id' => $createdId,
            'heat_number' => 'A411112609',
            'idempotency_key' => $key,
        ]);

        // Retry with same key and equivalent payload (untrimmed lowercase heat_number)
        $retryResponse = $this->actingAs($this->adminUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => 'A411112609',
                'cast_date' => $castDate,
                'idempotency_key' => $key,
                'tree_ids' => [$tree1->id],
            ]);

        $retryResponse->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $createdId,
                ],
            ]);

        $this->assertDatabaseCount('lost_wax_casting_results', 1);
        $this->assertDatabaseCount('lost_wax_casting_result_trees', 1);

        // Retry with same key but different tree_ids must be rejected
        $mismatchTreeResponse = $this->actingAs($this->adminUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => 'A411112609',
                'cast_date' => $castDate,
                'idempotency_key' => $key,
                'tree_ids' => [$tree2->id],
            ]);

        $mismatchTreeResponse->assertStatus(422)->assertJson(['success' => false]);

        // Retry with same key but different heat_number must be rejected
        $mismatchHeatResponse = $this->actingAs($this->adminUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => 'B999999999',
                'cast_date' => $castDate,
                'idempotency_key' => $key,
                'tree_ids' => [$tree1->id],
            ]);

        $mismatchHeatResponse->assertStatus(422)->assertJson(['success' => false]);
        $this->assertDatabaseCount('lost_wax_casting_results', 1);
    }

    public function test_heat_number_duplicate_is_rejected_unless_explicitly_allowed_or_previous_was_cancelled(): void
    {
        $tree1 = $this->createEligibleTree();
        $tree2 = $this->createEligibleTree();

        $first = $this->castingResultService->storeCastingResult([
            'heat_number' => ' h-dup-01 ',
            'cast_date' => Carbon::today()->toDateString(),
            'tree_ids' => [$tree1->id],
        ], $this->adminUser);

        $this->assertEquals('H-DUP-01', $first->heat_number);

        $duplicateAttempt = $this->actingAs($this->adminUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => 'H-DUP-01',
                'cast_date' => Carbon::today()->toDateString(),
                'tree_ids' => [$tree2->id],
            ]);

        $duplicateAttempt->assertStatus(422)->assertJson(['success' => false]);
        $this->assertEquals('siap_cor', $tree2->fresh()->current_stage);

        // Under Phase 1.7A active_heat_number unique constraint, even allow_duplicate_heat cannot create a 2nd COMPLETED header
        $secondAttempt = $this->actingAs($this->adminUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => 'H-DUP-01',
                'cast_date' => Carbon::today()->toDateString(),
                'allow_duplicate_heat' => true,
                'tree_ids' => [$tree2->id],
            ]);

        $secondAttempt->assertStatus(422)->assertJson(['success' => false]);
        $this->assertDatabaseCount('lost_wax_casting_results', 1);

        // Once the first header is CANCELLED, active_heat_number is released and reuse succeeds
        $this->castingResultService->cancelCastingResult($first, $this->adminUser, 'Batal uji reuse');

        $reusedAttempt = $this->actingAs($this->adminUser)
            ->postJson(route('lost-wax.casting-results.store'), [
                'heat_number' => 'H-DUP-01',
                'cast_date' => Carbon::today()->toDateString(),
                'tree_ids' => [$tree2->id],
            ]);

        $reusedAttempt->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseCount('lost_wax_casting_results', 2);
    }

    public function test_desktop_create_and_store_remain_compatible_without_idempotency_key(): void
    {
        $tree = $this->createEligibleTree();

        $createResponse = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.casting-results.create'));
        $createResponse->assertOk()->assertSee($tree->barcode);

        $storeResponse = $this->actingAs($this->adminUser)
            ->post(route('lost-wax.casting-results.store'), [
                'heat_number' => 'a411112688',
                'cast_date' => Carbon::today()->toDateString(),
                'shift' => '1',
                'tree_ids' => [$tree->id],
            ]);

        $result = LostWaxCastingResult::first();
        $this->assertNotNull($result);
        $this->assertEquals('A411112688', $result->heat_number);
        $this->assertNull($result->idempotency_key);
        $storeResponse->assertRedirect(route('lost-wax.casting-results.show', $result));
    }

    public function test_lookup_queries_only_barcode_column_without_referencing_human_barcode_in_sql(): void
    {
        $tree = $this->createEligibleTree(['code' => 'CODE-SQL-01'], [
            'barcode' => '2031226037',
            'quantity' => 40,
        ]);

        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();

        $resp = $this->actingAs($this->adminUser)
            ->getJson(route('lost-wax.casting-results.lookup-tree', ['barcode' => '2031226037']))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'tree_id' => $tree->id,
                    'barcode' => '2031226037',
                    'human_barcode' => '2 03-12-26 037',
                    'production_code' => 'CODE-SQL-01',
                    'usable_quantity' => 40,
                ],
            ]);

        $queries = \Illuminate\Support\Facades\DB::getQueryLog();
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertNotEmpty($queries);
        foreach ($queries as $q) {
            $this->assertStringNotContainsString('human_barcode', strtolower((string) ($q['query'] ?? '')));
        }
    }
}
