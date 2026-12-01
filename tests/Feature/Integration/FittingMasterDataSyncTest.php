<?php

namespace Tests\Feature\Integration;

use App\Jobs\SyncFittingTransferToMasterDataJob;
use App\Models\FittingItem;
use App\Models\FittingTransfer;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxKitir;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingTransferService;
use App\Services\Integration\MasterDataHeatNumberPublisher;
use App\Services\LostWax\LostWaxKitirResolverService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FittingMasterDataSyncTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 1000;

    private User $ppicFitting;

    private LostWaxKitirResolverService $kitirResolver;

    private FittingTransferService $transferService;

    private MasterDataHeatNumberPublisher $publisher;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup isolated in-memory masterdata_kpi connection matching schema AFTER nullable item_code migration
        config([
            'database.connections.masterdata_kpi' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
        ]);

        Schema::connection('masterdata_kpi')->dropIfExists('md_heat_numbers');
        Schema::connection('masterdata_kpi')->create('md_heat_numbers', function ($table) {
            $table->id();
            $table->string('traveler_number', 60)->nullable()->unique();
            $table->string('kode_produksi', 50)->nullable();
            $table->date('heat_date')->nullable();
            $table->string('item_code', 50)->nullable();
            $table->string('item_name', 200)->nullable();
            $table->string('heat_number', 50);
            $table->integer('cor_qty')->default(0);
            $table->string('size', 20)->nullable();
            $table->string('customer', 50)->nullable();
            $table->string('line', 20)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->index('heat_number');
            $table->index('item_code');
        });

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        $permTransfer = Permission::firstOrCreate(['name' => 'transfer_fitting_kitir', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web'])->syncPermissions([
            $permPlanning,
            $permExecution,
            $permTransfer,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->ppicFitting = User::create([
            'name' => 'PPIC Fitting',
            'email' => 'ppicfitting@peroniks.com',
            'password' => Hash::make('password'),
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFitting->assignRole('ppic');

        $this->kitirResolver = app(LostWaxKitirResolverService::class);
        $this->transferService = app(FittingTransferService::class);
        $this->publisher = new MasterDataHeatNumberPublisher('masterdata_kpi', 'md_heat_numbers');
    }

    /**
     * Helper: Create a Lost Wax ProductionPlan + PrintOrderLine.
     *
     * @return array{0: ProductionPlan, 1: LostWaxPrintOrderLine}
     */
    private function createPlanWithPrintLine(array $overrides = []): array
    {
        $n = self::$seq++;
        $code = $overrides['code'] ?? "2611CR{$n}";

        $plan = ProductionPlan::create([
            'code' => $code,
            'title' => 'Rencana Fitting',
            'item_code' => array_key_exists('item_code', $overrides)
                ? ($overrides['item_code'] ?? 'XX')
                : "4.5011.{$n}",
            'item_name' => array_key_exists('item_name', $overrides) ? $overrides['item_name'] : 'SS304 ELBOW 90 DEG 2"',
            'aisi' => $overrides['aisi'] ?? '304',
            'size' => array_key_exists('size', $overrides) ? $overrides['size'] : '2"',
            'weight' => array_key_exists('weight', $overrides) ? $overrides['weight'] : 0.50,
            'po_number' => $overrides['po_number'] ?? "PO-{$n}",
            'po_quantity' => $overrides['po_quantity'] ?? 500,
            'qty_planned' => $overrides['qty_planned'] ?? 500,
            'qty_remaining' => $overrides['qty_remaining'] ?? 500,
            'line_number' => array_key_exists('line_number', $overrides) ? $overrides['line_number'] : 2,
            'customer' => array_key_exists('customer', $overrides) ? $overrides['customer'] : 'PT CUSTOMER TEST',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'status' => 'active',
        ]);

        $printOrder = LostWaxPrintOrder::create([
            'print_order_number' => "LW-PO-{$n}",
            'scheduled_date' => '2026-11-30',
            'status' => 'ISSUED',
            'created_by' => $this->ppicFitting->id,
        ]);

        $line = LostWaxPrintOrderLine::create([
            'lost_wax_print_order_id' => $printOrder->id,
            'production_plan_id' => $plan->id,
            'code' => $plan->code,
            'customer' => $plan->customer ?? '-',
            'item_name' => $plan->item_name ?? '-',
            'aisi' => $plan->aisi,
            'size' => $plan->size,
            'qty_ordered' => $plan->qty_planned,
        ]);

        return [$plan, $line];
    }

    /**
     * Helper: Create a COMPLETED LostWaxCastingResult and issue LostWaxKitir(s).
     */
    private function createIssuedKitirFromSpecs(
        array $treeSpecs,
        string $heatNumber = 'A427112614',
        string $castDate = '2026-11-30'
    ): array {
        $totalPcs = array_sum(array_column($treeSpecs, 'qty'));

        $result = LostWaxCastingResult::create([
            'heat_number' => $heatNumber,
            'cast_date' => $castDate,
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Op Cor',
            'total_trees' => count($treeSpecs),
            'total_pcs' => $totalPcs,
            'status' => 'COMPLETED',
            'recorded_by' => $this->ppicFitting->id,
        ]);

        $issuedKitirs = [];

        foreach ($treeSpecs as $idx => $spec) {
            $tNum = self::$seq++;
            $barcode = sprintf('26%08d', $tNum);
            $printLine = $spec['print_line'] ?? null;
            $allocSpecs = $spec['allocations'] ?? [];

            $physTree = LostWaxTree::create([
                'lost_wax_print_order_line_id' => $printLine?->id ?? ($allocSpecs[0]['print_line']->id ?? null),
                'barcode' => $barcode,
                'tree_number' => $idx + 1,
                'daily_sequence' => $tNum,
                'production_date' => $castDate,
                'family_code' => '1',
                'require_layer_7' => false,
                'quantity' => $spec['qty'],
                'current_stage' => 'cor',
                'status' => 'active',
            ]);

            if (! empty($allocSpecs)) {
                $codes = [];
                $custs = [];
                $items = [];
                foreach ($allocSpecs as $as) {
                    LostWaxTreeAllocation::create([
                        'lost_wax_tree_id' => $physTree->id,
                        'lost_wax_print_order_line_id' => $as['print_line']->id,
                        'allocated_qty' => $as['allocated_qty'],
                    ]);
                    $p = $as['print_line']->productionPlan;
                    $codes[] = $p?->code ?? $as['print_line']->code;
                    $custs[] = $p?->customer ?? $as['print_line']->customer;
                    $items[] = $p?->item_name ?? $as['print_line']->item_name;
                }
                $codeStr = implode(', ', array_unique($codes));
                $custStr = implode(', ', array_unique($custs));
                $itemStr = implode(', ', array_unique($items));
            } else {
                $p = $printLine?->productionPlan;
                $codeStr = $p?->code ?? $printLine?->code ?? "CODE-{$tNum}";
                $custStr = $p?->customer ?? $printLine?->customer ?? 'PT TEST';
                $itemStr = $p?->item_name ?? $printLine?->item_name ?? 'Elbow SS';
            }

            LostWaxCastingResultTree::create([
                'lost_wax_casting_result_id' => $result->id,
                'lost_wax_tree_id' => $physTree->id,
                'active_tree_id' => $physTree->id,
                'barcode' => $barcode,
                'production_code' => $codeStr,
                'customer' => $custStr,
                'item_name' => $itemStr,
                'quantity_pcs' => $spec['qty'],
                'gross_pcs' => $spec['qty'],
                'defect_pcs' => 0,
            ]);
        }

        $result = $result->fresh(['trees.tree']);
        $uniqueCodes = $result->trees->pluck('production_code')->unique()->values();
        foreach ($uniqueCodes as $prodCode) {
            $issuedKitirs[] = $this->kitirResolver->issueOrGetKitir($result, $prodCode, $this->ppicFitting);
        }

        return [$result, $issuedKitirs];
    }

    public function test_01_fitting_transfer_dispatches_sync_job_after_commit(): void
    {
        Queue::fake();

        [, $line] = $this->createPlanWithPrintLine([
            'code' => '2610CR116',
            'item_code' => '4.50111PCBSP.A0015A',
            'item_name' => 'SS304 1-PC SCREWED END BALL VALVE 1000WOG BSP 1/2" BODY',
            'size' => '1/2"',
            'customer' => 'E05',
            'line_number' => 2,
        ]);

        [, $kitirs] = $this->createIssuedKitirFromSpecs([
            ['qty' => 64, 'print_line' => $line],
        ]);

        $transfer = $this->transferService->transferKitirs(
            [$kitirs[0]->id],
            $this->ppicFitting,
            'Transfer batch 1',
            'idem-key-transfer-01',
            '2026-11-30',
            [$kitirs[0]->id => 2]
        );

        Queue::assertPushed(SyncFittingTransferToMasterDataJob::class, function ($job) use ($transfer) {
            return $job->fittingTransferId === $transfer->id
                && $job->afterCommit === true
                && $job->tries === 3
                && $job->backoff === [60, 300, 900];
        });

        // Idempotent retry with same idempotency_key must NOT push duplicate jobs
        $this->transferService->transferKitirs(
            [$kitirs[0]->id],
            $this->ppicFitting,
            'Transfer batch 1',
            'idem-key-transfer-01',
            '2026-11-30',
            [$kitirs[0]->id => 2]
        );

        Queue::assertPushed(SyncFittingTransferToMasterDataJob::class, 1);
    }

    public function test_02_sync_job_is_not_dispatched_if_transfer_fails_or_rolls_back(): void
    {
        Queue::fake();

        try {
            $this->transferService->transferKitirs(
                [999999],
                $this->ppicFitting,
                null,
                null,
                '2026-11-30',
                [999999 => 1]
            );
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        Queue::assertNotPushed(SyncFittingTransferToMasterDataJob::class);
    }

    public function test_03_sync_job_publishes_accurate_pfktr_data_for_single_and_multi_spk(): void
    {
        // Single-SPK Kitir
        [, $singleLine] = $this->createPlanWithPrintLine([
            'code' => '2610CR116',
            'item_code' => '4.50111PCBSP.A0015A',
            'item_name' => 'SS304 1-PC SCREWED END BALL VALVE 1000WOG BSP 1/2" BODY',
            'size' => '1/2"',
            'customer' => 'CUST-A',
            'line_number' => 1,
        ]);

        // Multi-SPK Kitir sharing same item_code and size
        [, $multiLineSmall] = $this->createPlanWithPrintLine([
            'code' => '2610CR201',
            'item_code' => '4.5022.A0025',
            'item_name' => 'SS316 REDUCED UNION DN 25',
            'size' => '1"',
            'customer' => 'CUST-B',
            'line_number' => 3,
        ]);
        [, $multiLineLarge] = $this->createPlanWithPrintLine([
            'code' => '2610CR202',
            'item_code' => '4.5022.A0025',
            'item_name' => 'SS316 REDUCED UNION DN 25',
            'size' => '1"',
            'customer' => 'CUST-C',
            'line_number' => 3,
        ]);

        [, $kitirs] = $this->createIssuedKitirFromSpecs([
            ['qty' => 50, 'print_line' => $singleLine],
            [
                'qty' => 80,
                'allocations' => [
                    ['print_line' => $multiLineSmall, 'allocated_qty' => 20],
                    ['print_line' => $multiLineLarge, 'allocated_qty' => 60],
                ],
            ],
        ], 'A427112614', '2026-11-30');

        $transfer = $this->transferService->transferKitirs(
            [$kitirs[0]->id, $kitirs[1]->id],
            $this->ppicFitting,
            null,
            null,
            '2026-11-30',
            [$kitirs[0]->id => 1, $kitirs[1]->id => 3]
        );

        $job = new SyncFittingTransferToMasterDataJob($transfer->id);
        $job->handle($this->publisher);

        $this->assertEquals(2, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());

        $rowSingle = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirs[0]->traveler_number)
            ->first();
        $this->assertNotNull($rowSingle);
        $this->assertEquals('A427112614', $rowSingle->heat_number);
        $this->assertEquals('4.50111PCBSP.A0015A', $rowSingle->item_code);
        $this->assertEquals('SS304 1-PC SCREWED END BALL VALVE 1000WOG BSP 1/2" BODY', $rowSingle->item_name);
        $this->assertEquals('1/2"', $rowSingle->size);
        $this->assertEquals('CUST-A', $rowSingle->customer);
        $this->assertEquals('2610CR116', $rowSingle->kode_produksi);
        $this->assertEquals(50, $rowSingle->cor_qty);
        $this->assertNull($rowSingle->line); // Explicitly NULL per Fitting Master Data contract
        $this->assertEquals('active', $rowSingle->status);
        $this->assertEquals('2026-11-30', $rowSingle->heat_date);

        // Multi-SPK produces 1 row in Master Data ordered by largest allocated qty first (2610CR202 -> 60, 2610CR201 -> 20)
        $rowMulti = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirs[1]->traveler_number)
            ->first();
        $this->assertNotNull($rowMulti);
        $this->assertEquals('4.5022.A0025', $rowMulti->item_code);
        $this->assertEquals('1"', $rowMulti->size);
        $this->assertEquals('2610CR202, 2610CR201', $rowMulti->kode_produksi);
        $this->assertEquals('CUST-C, CUST-B', $rowMulti->customer);
        $this->assertEquals(80, $rowMulti->cor_qty);
        $this->assertNull($rowMulti->line);
        $this->assertEquals('active', $rowMulti->status);
    }

    public function test_04_multiple_pfktrs_under_same_heat_number_create_distinct_rows_by_traveler_number(): void
    {
        [, $line1] = $this->createPlanWithPrintLine([
            'code' => 'SPK-SAME-HN-1',
            'item_code' => null,
            'item_name' => 'SS304 ELBOW 1"',
        ]);
        [, $line2] = $this->createPlanWithPrintLine([
            'code' => 'SPK-SAME-HN-2',
            'item_code' => null,
            'item_name' => 'SS304 ELBOW 1"',
        ]);

        // Same heat_number, same item_name, both item_code = NULL, two distinct PFKTR baskets
        [, $kitirs] = $this->createIssuedKitirFromSpecs([
            ['qty' => 30, 'print_line' => $line1],
            ['qty' => 45, 'print_line' => $line2],
        ], 'HN-SHARED-99', '2026-11-30');

        $transfer = $this->transferService->transferKitirs(
            [$kitirs[0]->id, $kitirs[1]->id],
            $this->ppicFitting,
            null,
            null,
            '2026-11-30',
            [$kitirs[0]->id => 1, $kitirs[1]->id => 1]
        );

        $this->publisher->publishFittingTransfer($transfer);

        $rows = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('heat_number', 'HN-SHARED-99')
            ->orderBy('cor_qty')
            ->get();

        $this->assertCount(2, $rows);
        $this->assertEquals($kitirs[0]->traveler_number, $rows[0]->traveler_number);
        $this->assertEquals(30, $rows[0]->cor_qty);
        $this->assertEquals($kitirs[1]->traveler_number, $rows[1]->traveler_number);
        $this->assertEquals(45, $rows[1]->cor_qty);
        $this->assertNotEquals($rows[0]->traveler_number, $rows[1]->traveler_number);
    }

    public function test_05_initial_backfill_command_syncs_all_active_pfktr_without_record_cap(): void
    {
        // Create 105 ACTIVE FittingItems (exceeding Sand Casting's 100 default limit) + 1 CANCELLED item
        $dummyTransfer = FittingTransfer::create([
            'transfer_number' => 'PFTRF-20261130-0001',
            'transfer_date' => '2026-11-30',
            'transferred_by' => $this->ppicFitting->id,
            'total_kitirs' => 106,
            'total_pcs' => 1060,
            'total_weight_kg' => 106.0,
            'status' => FittingTransfer::STATUS_ACTIVE,
        ]);

        $castingResult = LostWaxCastingResult::create([
            'heat_number' => 'HN-BULK-105',
            'cast_date' => '2026-11-30',
            'total_trees' => 1,
            'total_pcs' => 1060,
            'status' => 'COMPLETED',
            'recorded_by' => $this->ppicFitting->id,
        ]);

        for ($i = 1; $i <= 106; $i++) {
            $pfktr = sprintf('PFKTR-20261130-%04d', $i);
            $kitir = LostWaxKitir::create([
                'lost_wax_casting_result_id' => $castingResult->id,
                'traveler_number' => $pfktr,
                'production_code' => "BULK-SPK-{$i}",
                'customer' => 'PT BULK',
                'item_name' => "FITTING PART {$i}",
                'tree_count' => 1,
                'quantity_pcs' => 10,
                'issued_by' => $this->ppicFitting->id,
                'issued_at' => now(),
            ]);

            $isCancelled = ($i === 106);

            FittingItem::create([
                'fitting_transfer_id' => $dummyTransfer->id,
                'lost_wax_kitir_id' => $kitir->id,
                'active_kitir_id' => $isCancelled ? null : $kitir->id,
                'lost_wax_casting_result_id' => $castingResult->id,
                'traveler_number' => $pfktr,
                'heat_number' => 'HN-BULK-105',
                'cast_date' => '2026-11-30',
                'production_code' => "BULK-SPK-{$i}",
                'item_code' => null,
                'item_name' => "FITTING PART {$i}",
                'customer' => 'PT BULK',
                'line_number' => 1,
                'tree_count' => 1,
                'qty_transferred' => 10,
                'unit_weight_kg' => 1.0,
                'total_weight_kg' => 10.0,
                'is_multi_allocation' => false,
                'current_stage' => $isCancelled ? null : FittingItem::STAGE_NETTO_PF,
                'status' => $isCancelled ? FittingItem::STATUS_CANCELLED : FittingItem::STATUS_ACTIVE,
            ]);
        }

        // Bind custom publisher using our in-memory sqlite masterdata_kpi connection into container
        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);

        $this->artisan('kanban:sync-fitting-heat-numbers')
            ->expectsOutputToContain('Found 105 ACTIVE Fitting PFKTR item(s) to synchronize.')
            ->expectsOutputToContain('Synchronization Complete! Synced: 105')
            ->assertExitCode(0);

        // All 105 ACTIVE items synced (no 100-row cap), and the 106th CANCELLED item is NOT sent
        $this->assertEquals(105, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());
        $this->assertDatabaseMissing('md_heat_numbers', [
            'traveler_number' => 'PFKTR-20261130-0106',
        ], 'masterdata_kpi');
    }

    public function test_06_backfill_command_and_job_are_idempotent_preserving_created_at_and_updating_updated_at(): void
    {
        // Simulate pre-existing historical transfer created before automatic sync was deployed
        Queue::fake();

        [, $line] = $this->createPlanWithPrintLine([
            'code' => 'IDEM-SPK-01',
            'item_code' => null,
            'item_name' => 'SS304 Y-STRAINER SCREWED END BSP 2" BODY',
            'size' => '2"',
        ]);

        [, $kitirs] = $this->createIssuedKitirFromSpecs([
            ['qty' => 25, 'print_line' => $line],
        ]);

        $transfer = $this->transferService->transferKitirs(
            [$kitirs[0]->id],
            $this->ppicFitting,
            null,
            null,
            '2026-11-30',
            [$kitirs[0]->id => 2]
        );

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);

        Carbon::setTestNow('2026-11-30 10:00:00');
        $this->artisan('kanban:sync-fitting-heat-numbers')->assertExitCode(0);

        $firstRow = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirs[0]->traveler_number)
            ->first();
        $this->assertNotNull($firstRow);
        $this->assertNotNull($firstRow->created_at);
        $this->assertEquals('2026-11-30 10:00:00', $firstRow->created_at);
        $this->assertEquals('2026-11-30 10:00:00', $firstRow->updated_at);

        // Run backfill command a second time 2 hours later -> count stays 1, created_at preserved, updated_at refreshed
        Carbon::setTestNow('2026-11-30 12:00:00');
        $this->artisan('kanban:sync-fitting-heat-numbers')->assertExitCode(0);

        $this->assertEquals(1, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());

        $secondRow = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirs[0]->traveler_number)
            ->first();
        $this->assertEquals('2026-11-30 10:00:00', $secondRow->created_at);
        $this->assertEquals('2026-11-30 12:00:00', $secondRow->updated_at);

        // Run SyncFittingTransferToMasterDataJob 2 hours later -> still 1 row, created_at preserved, updated_at refreshed
        Carbon::setTestNow('2026-11-30 14:00:00');
        $job = new SyncFittingTransferToMasterDataJob($transfer->id);
        $job->handle($this->publisher);

        $this->assertEquals(1, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());

        $thirdRow = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirs[0]->traveler_number)
            ->first();
        $this->assertEquals('2026-11-30 10:00:00', $thirdRow->created_at);
        $this->assertEquals('2026-11-30 14:00:00', $thirdRow->updated_at);

        Carbon::setTestNow();
    }

    public function test_07_pfktr_supports_null_item_code_and_null_size_while_ktr_still_requires_item_code(): void
    {
        [, $line] = $this->createPlanWithPrintLine([
            'code' => 'NULL-META-01',
            'item_code' => null,
            'item_name' => 'SS304 1-PC SCREWED END BALL VALVE 1000WOG BSP 1/2" TUTUP',
            'size' => null,
            'customer' => null,
        ]);

        [, $kitirs] = $this->createIssuedKitirFromSpecs([
            ['qty' => 42, 'print_line' => $line],
        ], 'HN-NULL-01', '2026-11-30');

        $transfer = $this->transferService->transferKitirs(
            [$kitirs[0]->id],
            $this->ppicFitting,
            null,
            null,
            '2026-11-30',
            [$kitirs[0]->id => 1]
        );

        $outcome = $this->publisher->publishFittingTransfer($transfer);
        $this->assertTrue($outcome['success']);
        $this->assertEquals(1, $outcome['synced_count']);

        $row = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirs[0]->traveler_number)
            ->first();
        $this->assertNotNull($row);
        $this->assertNull($row->item_code);
        $this->assertNull($row->size);
        $this->assertNull($row->customer);
        $this->assertNull($row->line);
        $this->assertEquals('SS304 1-PC SCREWED END BALL VALVE 1000WOG BSP 1/2" TUTUP', $row->item_name);

        // Verify Sand Casting KTR rule is preserved: KTR without item_code MUST still be rejected
        $invalidKtrOutcome = $this->publisher->publishPayloads([[
            'traveler_number' => 'KTR-20261130-0001',
            'heat_number' => 'HN-SC-01',
            'item_code' => null,
            'item_name' => 'FLANGE JIS 10K',
            'cor_qty' => 10,
            'status' => 'active',
        ]]);
        $this->assertFalse($invalidKtrOutcome['success']);
        $this->assertEquals(0, $invalidKtrOutcome['synced_count']);
        $this->assertDatabaseMissing('md_heat_numbers', [
            'traveler_number' => 'KTR-20261130-0001',
        ], 'masterdata_kpi');
    }

    public function test_08_conflicting_item_code_and_conflicting_size_across_allocations_resolve_to_null(): void
    {
        [, $lineA] = $this->createPlanWithPrintLine([
            'code' => 'CONFLICT-SPK-A',
            'item_code' => '4.50111PCBSP.A0015A',
            'item_name' => 'SS304 BALL VALVE 1/2" BODY',
            'size' => '1/2"',
            'customer' => 'CUST-1',
        ]);
        [, $lineB] = $this->createPlanWithPrintLine([
            'code' => 'CONFLICT-SPK-B',
            'item_code' => '4.50111PCBSP.A0015B',
            'item_name' => 'SS304 BALL VALVE 3/4" TUTUP',
            'size' => '3/4"',
            'customer' => 'CUST-1',
        ]);

        [, $kitirs] = $this->createIssuedKitirFromSpecs([
            [
                'qty' => 40,
                'allocations' => [
                    ['print_line' => $lineA, 'allocated_qty' => 20],
                    ['print_line' => $lineB, 'allocated_qty' => 20],
                ],
            ],
        ], 'HN-CONFLICT-01', '2026-11-30');

        $transfer = $this->transferService->transferKitirs(
            [$kitirs[0]->id],
            $this->ppicFitting,
            null,
            null,
            '2026-11-30',
            [$kitirs[0]->id => 2]
        );

        // FittingItem local snapshot stores comma-joined item_code, but publisher MUST resolve conflicts to NULL
        $fittingItem = $transfer->items->first();
        $this->assertStringContainsString(',', (string) $fittingItem->item_code);

        $this->publisher->publishFittingTransfer($transfer);

        $row = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirs[0]->traveler_number)
            ->first();

        $this->assertNotNull($row);
        $this->assertNull($row->item_code); // No fake or comma-concatenated item_code
        $this->assertNull($row->size);      // Conflicting sizes (1/2" vs 3/4") -> NULL
    }

    public function test_09_cancellation_does_not_dispatch_job_nor_modify_or_delete_published_record(): void
    {
        [, $line] = $this->createPlanWithPrintLine([
            'code' => 'CANCEL-SPK-01',
            'item_code' => '4.5011.C01',
            'item_name' => 'SS304 TEE 1"',
            'size' => '1"',
        ]);

        [, $kitirs] = $this->createIssuedKitirFromSpecs([
            ['qty' => 35, 'print_line' => $line],
        ], 'HN-CANCEL-01', '2026-11-30');

        $transfer = $this->transferService->transferKitirs(
            [$kitirs[0]->id],
            $this->ppicFitting,
            null,
            null,
            '2026-11-30',
            [$kitirs[0]->id => 1]
        );

        // Publish initial ACTIVE transfer
        $this->publisher->publishFittingTransfer($transfer);

        $fittingItem = $transfer->items->first();
        $pfktr = $fittingItem->traveler_number;

        $this->assertDatabaseHas('md_heat_numbers', [
            'traveler_number' => $pfktr,
            'status' => 'active',
            'cor_qty' => 35,
        ], 'masterdata_kpi');

        // Fake queue to assert cancelTransferItem dispatches ZERO jobs
        Queue::fake();

        $this->transferService->cancelTransferItem($fittingItem, $this->ppicFitting, 'Salah pilih line');

        Queue::assertNothingPushed();

        // Even if the delayed job or manual command runs AFTER cancellation, the published Master Data row
        // is neither deleted nor flipped to CANCELLED/inactive
        $this->publisher->publishFittingTransferById($transfer->id);
        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);
        $this->artisan('kanban:sync-fitting-heat-numbers')->assertExitCode(0);

        $rowAfterCancel = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $pfktr)
            ->first();
        $this->assertNotNull($rowAfterCancel);
        $this->assertEquals('active', $rowAfterCancel->status);
        $this->assertEquals(35, $rowAfterCancel->cor_qty);
    }

    public function test_10_column_bounds_and_offline_master_data_isolation(): void
    {
        $longName = 'SS304 1-PC SCREWED END BALL VALVE '.str_repeat('HEAVY DUTY INDUSTRIAL SERIES ', 8); // > 200 chars
        $longCustomer = 'PT INTERNATIONAL PERONIKS STAINLESS STEEL INDONESIA TBK CABANG UTAMA'; // > 50 chars

        [, $line1] = $this->createPlanWithPrintLine(['code' => '2611LONGSPK001', 'item_code' => str_repeat('X', 55), 'item_name' => $longName, 'size' => str_repeat('S', 25), 'customer' => $longCustomer]);
        [, $line2] = $this->createPlanWithPrintLine(['code' => '2611LONGSPK002', 'item_code' => null, 'item_name' => $longName, 'size' => null, 'customer' => 'PT KEDUA PANJANG SEKALI']);
        [, $line3] = $this->createPlanWithPrintLine(['code' => '2611LONGSPK003', 'item_code' => null, 'item_name' => $longName, 'size' => null, 'customer' => 'PT KETIGA PANJANG SEKALI']);
        [, $line4] = $this->createPlanWithPrintLine(['code' => '2611LONGSPK004', 'item_code' => null, 'item_name' => $longName, 'size' => null, 'customer' => 'PT KEEMPAT PANJANG SEKALI']);

        [, $kitirs] = $this->createIssuedKitirFromSpecs([
            [
                'qty' => 100,
                'allocations' => [
                    ['print_line' => $line1, 'allocated_qty' => 40],
                    ['print_line' => $line2, 'allocated_qty' => 20],
                    ['print_line' => $line3, 'allocated_qty' => 20],
                    ['print_line' => $line4, 'allocated_qty' => 20],
                ],
            ],
        ], 'HN-BOUNDS-01', '2026-11-30');

        // Transfer succeeds locally regardless of Master Data connection state
        $transfer = $this->transferService->transferKitirs(
            [$kitirs[0]->id],
            $this->ppicFitting,
            null,
            null,
            '2026-11-30',
            [$kitirs[0]->id => 4]
        );

        // Simulate offline Master Data connection during job execution -> throws for queue retry, local transfer intact
        $offlinePublisher = new MasterDataHeatNumberPublisher('non_existent_masterdata_conn');
        $job = new SyncFittingTransferToMasterDataJob($transfer->id);
        try {
            $job->handle($offlinePublisher);
            $this->fail('Expected exception when Master Data connection is offline.');
        } catch (\Throwable $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertDatabaseHas('fitting_transfers', ['id' => $transfer->id]);

        // Now publish to healthy Master Data connection and assert strict column bounds
        $job->handle($this->publisher);

        $row = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirs[0]->traveler_number)
            ->first();

        $this->assertNotNull($row);
        $this->assertLessThanOrEqual(200, mb_strlen((string) $row->item_name));
        $this->assertLessThanOrEqual(50, mb_strlen((string) $row->customer));
        $this->assertLessThanOrEqual(50, mb_strlen((string) $row->kode_produksi));
        $this->assertEquals('2611LONGSPK001 (+3 SPK)', $row->kode_produksi);
        $this->assertNull($row->item_code); // > 50 chars item_code is safely NULL, never truncated into a fake code
        $this->assertNull($row->size);      // > 20 chars size is safely NULL
    }
}
