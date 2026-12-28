<?php

namespace Tests\Feature\Integration;

use App\Jobs\SyncFittingTransferToMasterDataJob;
use App\Jobs\SyncLegacyFittingItemToMasterDataJob;
use App\Jobs\SyncLostWaxKitirToMasterDataJob;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxKitir;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\LostWaxTreeAllocation;
use App\Models\ProductionPlan;
use App\Models\User;
use App\Services\Fitting\FittingLegacyStockService;
use App\Services\Fitting\FittingTransferService;
use App\Services\Integration\MasterDataHeatNumberPublisher;
use App\Services\LostWax\LostWaxCastingResultService;
use App\Services\LostWax\LostWaxKitirResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LostWaxKitirMasterDataSyncTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 2000;

    private User $ppicFitting;

    private LostWaxKitirResolverService $kitirResolver;

    private LostWaxCastingResultService $castingService;

    private FittingTransferService $transferService;

    private MasterDataHeatNumberPublisher $publisher;

    protected function setUp(): void
    {
        parent::setUp();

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
        $permLegacy = Permission::firstOrCreate(['name' => 'register_fitting_legacy_stock', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'ppic', 'guard_name' => 'web'])->syncPermissions([
            $permPlanning,
            $permExecution,
            $permTransfer,
            $permLegacy,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->ppicFitting = User::create([
            'name' => 'PPIC Fitting',
            'email' => 'ppicfitting-lw@peroniks.com',
            'password' => Hash::make('password'),
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFitting->assignRole('ppic');

        $this->kitirResolver = app(LostWaxKitirResolverService::class);
        $this->castingService = app(LostWaxCastingResultService::class);
        $this->transferService = app(FittingTransferService::class);
        $this->publisher = new MasterDataHeatNumberPublisher('masterdata_kpi', 'md_heat_numbers');

        config(['lost_wax.masterdata_sync.reconciliation_cutoff' => '2026-12-28 00:00:00']);
    }

    private function createCastingResultWithGroups(array $groups, array $headerOverrides = []): LostWaxCastingResult
    {
        $n = self::$seq++;
        $totalPcs = 0;
        $totalTrees = 0;

        $header = LostWaxCastingResult::create([
            'heat_number' => array_key_exists('heat_number', $headerOverrides) ? $headerOverrides['heat_number'] : "LW-HN-{$n}",
            'active_heat_number' => array_key_exists('heat_number', $headerOverrides) ? $headerOverrides['heat_number'] : "LW-HN-{$n}",
            'cast_date' => $headerOverrides['cast_date'] ?? '2026-12-23',
            'furnace' => 'F1',
            'shift' => '1',
            'operator_name' => 'Operator LW',
            'total_trees' => 0,
            'total_pcs' => 0,
            'status' => $headerOverrides['status'] ?? 'COMPLETED',
            'recorded_by' => $this->ppicFitting->id,
        ]);

        foreach ($groups as $g) {
            $seq = self::$seq++;
            $code = $g['production_code'] ?? "2612LW{$seq}";
            $qty = (int) ($g['qty'] ?? 100);
            $itemName = $g['item_name'] ?? 'SS304 ELBOW 90 DEG 2"';
            $itemCode = array_key_exists('item_code', $g) ? $g['item_code'] : "4.5011.{$seq}";
            $customer = $g['customer'] ?? 'E01';
            $size = array_key_exists('size', $g) ? $g['size'] : '2"';

            $plan = ProductionPlan::create([
                'code' => $code,
                'title' => 'Rencana Fitting',
                'item_code' => $itemCode ?? 'XX',
                'item_name' => $itemName,
                'aisi' => '304',
                'size' => $size,
                'weight' => 0.50,
                'po_number' => "PO-{$seq}",
                'po_quantity' => $qty,
                'qty_planned' => $qty,
                'qty_remaining' => $qty,
                'line_number' => 2,
                'customer' => $customer,
                'product_scope' => 'FITTING_STAINLESS',
                'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
                'status' => 'active',
            ]);

            $order = LostWaxPrintOrder::create([
                'print_order_number' => "LW-PO-{$seq}",
                'scheduled_date' => '2026-12-20',
                'status' => 'ISSUED',
                'created_by' => $this->ppicFitting->id,
            ]);

            $orderLine = LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $order->id,
                'production_plan_id' => $plan->id,
                'code' => $code,
                'customer' => $customer,
                'item_name' => $itemName,
                'aisi' => '304',
                'size' => $size,
                'qty_ordered' => $qty,
            ]);

            $tree = LostWaxTree::create([
                'barcode' => sprintf('26%08d', $seq),
                'lost_wax_print_order_line_id' => $orderLine->id,
                'tree_number' => $seq,
                'daily_sequence' => $seq,
                'production_date' => $headerOverrides['cast_date'] ?? '2026-12-23',
                'family_code' => '1',
                'require_layer_7' => false,
                'quantity' => $qty,
                'current_stage' => 'cor',
                'status' => 'active',
            ]);

            LostWaxTreeAllocation::create([
                'lost_wax_tree_id' => $tree->id,
                'lost_wax_print_order_line_id' => $orderLine->id,
                'allocated_qty' => $qty,
            ]);

            LostWaxCastingResultTree::create([
                'lost_wax_casting_result_id' => $header->id,
                'lost_wax_tree_id' => $tree->id,
                'active_tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'production_code' => $code,
                'customer' => $customer,
                'item_name' => $itemName,
                'quantity_pcs' => $qty,
                'status' => LostWaxCastingResultTree::STATUS_ACTIVE,
            ]);

            $totalPcs += $qty;
            $totalTrees++;
        }

        $header->updateQuietly([
            'total_trees' => $totalTrees,
            'total_pcs' => $totalPcs,
        ]);

        return $header->fresh(['activeTrees', 'trees']);
    }

    public function test_01_pfktr_is_published_immediately_after_issue(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LW01', 'qty' => 200, 'item_name' => 'SS304 REDUCED PN 16 T12 DN 80'],
        ], ['heat_number' => 'A409122606', 'cast_date' => '2026-12-23']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LW01', $this->ppicFitting, '2026-12-23');

        $this->assertStringStartsWith('PFKTR-20261223-', $kitir->traveler_number);
        $this->assertSame(LostWaxKitir::SYNC_STATUS_PENDING, $kitir->masterdata_sync_status);

        Queue::assertPushed(SyncLostWaxKitirToMasterDataJob::class, function ($job) use ($kitir) {
            return $job->lostWaxKitirId === $kitir->id;
        });

        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);

        $kitir->refresh();
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $kitir->masterdata_sync_status);
        $this->assertNotNull($kitir->masterdata_synced_at);

        $row = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitir->traveler_number)
            ->first();

        $this->assertNotNull($row);
        $this->assertSame('A409122606', $row->heat_number);
        $this->assertSame('SS304 REDUCED PN 16 T12 DN 80', $row->item_name);
        $this->assertSame(200, (int) $row->cor_qty);
        $this->assertSame('active', $row->status);
    }

    public function test_02_issue_all_publishes_all_kitirs_without_transfer(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWA1', 'qty' => 50],
            ['production_code' => '2612LWA2', 'qty' => 75],
        ]);

        $kitirs = $this->kitirResolver->issueAllKitirs($header, $this->ppicFitting, '2026-12-23');
        $this->assertCount(2, $kitirs);

        Queue::assertPushed(SyncLostWaxKitirToMasterDataJob::class, 2);

        foreach ($kitirs as $kitir) {
            (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);
        }

        $this->assertSame(2, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());
    }

    public function test_03_print_and_print_all_trigger_publication_even_for_existing_unsynced_kitirs(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWP1', 'qty' => 60],
            ['production_code' => '2612LWP2', 'qty' => 40],
        ]);

        // Pre-create one kitir in unsynced FAILED state (simulating legacy/older kitir)
        $existing = LostWaxKitir::create([
            'lost_wax_casting_result_id' => $header->id,
            'traveler_number' => 'PFKTR-20261223-9001',
            'production_code' => '2612LWP1',
            'customer' => 'E01',
            'item_name' => 'SS304 ELBOW 90 DEG 2"',
            'tree_count' => 1,
            'quantity_pcs' => 60,
            'print_count' => 0,
            'issued_at' => now(),
            'issued_by' => $this->ppicFitting->id,
            'masterdata_sync_status' => LostWaxKitir::SYNC_STATUS_FAILED,
        ]);

        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.casting-results.kitir.print', [
                'castingResult' => $header->id,
                'code' => '2612LWP1',
            ]))
            ->assertOk();

        Queue::assertPushed(SyncLostWaxKitirToMasterDataJob::class, fn ($j) => $j->lostWaxKitirId === $existing->id);

        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.casting-results.kitir.all', [
                'castingResult' => $header->id,
            ]))
            ->assertOk();

        $kitir2 = LostWaxKitir::where('lost_wax_casting_result_id', $header->id)
            ->where('production_code', '2612LWP2')
            ->firstOrFail();
        Queue::assertPushed(SyncLostWaxKitirToMasterDataJob::class, fn ($j) => $j->lostWaxKitirId === $kitir2->id);
    }

    public function test_04_deferred_when_heat_number_empty_then_auto_published_when_completed(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWDF', 'qty' => 90],
        ], ['heat_number' => '']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWDF', $this->ppicFitting, '2026-12-23');
        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);

        $kitir->refresh();
        $this->assertSame(LostWaxKitir::SYNC_STATUS_DEFERRED, $kitir->masterdata_sync_status);
        $this->assertSame(0, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());

        // Now heat_number is filled in without reprinting
        $header->update([
            'heat_number' => 'HN-COMPLETE-01',
            'active_heat_number' => 'HN-COMPLETE-01',
        ]);

        Queue::assertPushed(SyncLostWaxKitirToMasterDataJob::class, fn ($j) => $j->lostWaxKitirId === $kitir->id);

        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);

        $kitir->refresh();
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $kitir->masterdata_sync_status);
        $row = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitir->traveler_number)
            ->first();
        $this->assertNotNull($row);
        $this->assertSame('HN-COMPLETE-01', $row->heat_number);
    }

    public function test_05_pfktr_with_empty_item_code_and_valid_item_name_is_published(): void
    {
        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWNC', 'qty' => 110, 'item_code' => 'XX', 'item_name' => 'SS316 TEE BSP 1"'],
        ], ['heat_number' => 'HN-NULL-CODE']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWNC', $this->ppicFitting, '2026-12-23');
        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);

        $row = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitir->traveler_number)
            ->first();

        $this->assertNotNull($row);
        $this->assertNull($row->item_code);
        $this->assertSame('SS316 TEE BSP 1"', $row->item_name);
    }

    public function test_06_transfer_after_publication_does_not_create_duplicate(): void
    {
        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWTR', 'qty' => 150],
        ], ['heat_number' => 'HN-TR-01']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWTR', $this->ppicFitting, '2026-12-23');
        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);

        $transfer = $this->transferService->transferKitirs(
            [$kitir->id],
            $this->ppicFitting,
            null,
            null,
            '2026-12-24',
            [$kitir->id => 2]
        );
        (new SyncFittingTransferToMasterDataJob($transfer->id))->handle($this->publisher);

        $rows = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitir->traveler_number)
            ->get();

        $this->assertCount(1, $rows);
        $this->assertSame(150, (int) $rows->first()->cor_qty);
        $this->assertSame('active', $rows->first()->status);
    }

    public function test_07_source_update_and_synchronize_kitir_update_same_record(): void
    {
        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWUP', 'qty' => 80, 'item_name' => 'SS304 CAP 1"'],
        ], ['heat_number' => 'HN-UPD-1', 'cast_date' => '2026-12-22']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWUP', $this->ppicFitting, '2026-12-23');
        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);

        // Update tree qty & call synchronizeKitir
        LostWaxCastingResultTree::where('lost_wax_casting_result_id', $header->id)
            ->update(['quantity_pcs' => 120]);

        DB::transaction(function () use ($header) {
            $this->castingService->synchronizeKitir($header, '2612LWUP');
        });
        $header->update(['heat_number' => 'HN-UPD-2', 'active_heat_number' => 'HN-UPD-2', 'cast_date' => '2026-12-23']);

        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);

        $rows = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitir->traveler_number)
            ->get();

        $this->assertCount(1, $rows);
        $this->assertSame('HN-UPD-2', $rows->first()->heat_number);
        $this->assertSame('2026-12-23', $rows->first()->heat_date);
        $this->assertSame(120, (int) $rows->first()->cor_qty);
    }

    public function test_08_cancellation_sets_only_cancelled_header_kitirs_inactive_and_preserves_other_valid_kitirs(): void
    {
        $headerCancelled = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWC1', 'qty' => 45],
        ], ['heat_number' => 'HN-CAN-1']);
        $headerValid = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWV1', 'qty' => 55],
        ], ['heat_number' => 'HN-VAL-1']);

        $kitirCancelled = $this->kitirResolver->issueOrGetKitir($headerCancelled, '2612LWC1', $this->ppicFitting, '2026-12-23');
        $kitirValid = $this->kitirResolver->issueOrGetKitir($headerValid, '2612LWV1', $this->ppicFitting, '2026-12-23');

        (new SyncLostWaxKitirToMasterDataJob($kitirCancelled->id))->handle($this->publisher);
        (new SyncLostWaxKitirToMasterDataJob($kitirValid->id))->handle($this->publisher);

        $this->castingService->cancelCastingResult($headerCancelled, $this->ppicFitting, 'Salah input heat');
        (new SyncLostWaxKitirToMasterDataJob($kitirCancelled->id))->handle($this->publisher);

        $rowCancelled = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirCancelled->traveler_number)
            ->first();
        $rowValid = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitirValid->traveler_number)
            ->first();

        $this->assertNotNull($rowCancelled);
        $this->assertSame('inactive', $rowCancelled->status);
        $this->assertNotNull($rowValid);
        $this->assertSame('active', $rowValid->status);
    }

    public function test_09_retry_and_offline_failure_do_not_create_duplicates(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWRT', 'qty' => 70],
        ], ['heat_number' => 'HN-RETRY-1']);
        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWRT', $this->ppicFitting, '2026-12-23');

        $brokenPublisher = new MasterDataHeatNumberPublisher('nonexistent_conn', 'md_heat_numbers');
        try {
            (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($brokenPublisher);
            $this->fail('Expected exception when target DB connection fails');
        } catch (\Throwable $e) {
            $kitir->refresh();
            $this->assertSame(LostWaxKitir::SYNC_STATUS_FAILED, $kitir->masterdata_sync_status);
            $this->assertNotEmpty($kitir->masterdata_sync_error);
        }

        // Retry twice with healthy publisher
        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);
        (new SyncLostWaxKitirToMasterDataJob($kitir->id))->handle($this->publisher);

        $kitir->refresh();
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $kitir->masterdata_sync_status);
        $this->assertNull($kitir->masterdata_sync_error);
        $this->assertSame(1, DB::connection('masterdata_kpi')->table('md_heat_numbers')->where('traveler_number', $kitir->traveler_number)->count());
    }

    public function test_10_reconciliation_command_dry_run_and_live_execution(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWRC', 'qty' => 95],
        ], ['heat_number' => 'HN-RECON-1']);
        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWRC', $this->ppicFitting, '2026-12-23');

        // Simulate legacy/failed unsynced state
        $kitir->update(['masterdata_sync_status' => LostWaxKitir::SYNC_STATUS_FAILED]);

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);

        // Dry run must NOT write to md_heat_numbers or change status
        $dryExit = Artisan::call('kanban:sync-lost-wax-kitirs', ['--dry-run' => true]);
        $this->assertSame(0, $dryExit);
        $this->assertSame(0, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());
        $this->assertSame(LostWaxKitir::SYNC_STATUS_FAILED, $kitir->fresh()->masterdata_sync_status);

        // Live execution must sync and mark SYNCED
        $liveExit = Artisan::call('kanban:sync-lost-wax-kitirs');
        $this->assertSame(0, $liveExit);
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $kitir->fresh()->masterdata_sync_status);
        $this->assertSame(1, DB::connection('masterdata_kpi')->table('md_heat_numbers')->where('traveler_number', $kitir->traveler_number)->count());
    }

    public function test_11_pfktr_leg_continues_using_legacy_job_pathway(): void
    {
        Queue::fake();

        $seq = self::$seq++;
        $plan = ProductionPlan::create([
            'code' => "2612LEG{$seq}",
            'title' => 'Legacy Fitting',
            'item_code' => "4.5011.{$seq}",
            'item_name' => 'SS304 COUPLING 1"',
            'aisi' => '304',
            'size' => '1"',
            'weight' => 0.30,
            'po_number' => "PO-LEG-{$seq}",
            'po_quantity' => 40,
            'qty_planned' => 40,
            'qty_remaining' => 40,
            'line_number' => 1,
            'customer' => 'A00',
            'product_scope' => 'FITTING_STAINLESS',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
            'origin_type' => ProductionPlan::ORIGIN_LEGACY_STOCK,
            'status' => 'active',
        ]);

        $legacyRole = Role::firstOrCreate(['name' => \App\Services\Fitting\FittingStageAuthorizationService::ROLE_ADMIN_PPIC_FITTING, 'guard_name' => 'web']);
        $this->ppicFitting->assignRole($legacyRole);

        $legacyService = app(FittingLegacyStockService::class);
        $created = $legacyService->registerBaskets([
            [
                'production_plan_id' => $plan->id,
                'heat_number' => 'HN-LEG-01',
                'opname_date' => '2026-12-23',
                'actual_cast_date' => '2026-12-20',
                'line_number' => 1,
                'qty' => 40,
                'item_code' => $plan->item_code,
                'item_name' => $plan->item_name,
                'notes' => 'Legacy test',
            ],
        ], $this->ppicFitting);

        $this->assertCount(1, $created);
        Queue::assertPushed(SyncLegacyFittingItemToMasterDataJob::class);
    }

    public function test_failed_stale_job_does_not_overwrite_synced_status(): void
    {
        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWST1', 'qty' => 88],
        ], ['heat_number' => 'HN-STALE-1']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWST1', $this->ppicFitting, '2026-12-23');

        // Stale Eloquent instance captured before another job succeeds
        $staleKitir = LostWaxKitir::findOrFail($kitir->id);

        // Newer job succeeds and marks DB row SYNCED
        $this->publisher->publishLostWaxKitir($kitir);
        $syncedAt = $kitir->fresh()->masterdata_synced_at;
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $kitir->fresh()->masterdata_sync_status);

        // Stale job fails against offline DB
        $brokenPublisher = new MasterDataHeatNumberPublisher('nonexistent_conn', 'md_heat_numbers');
        $threw = false;
        try {
            $brokenPublisher->publishLostWaxKitir($staleKitir);
        } catch (\Throwable) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Exception must still be rethrown for Laravel queue retry');

        $fresh = $kitir->fresh();
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $fresh->masterdata_sync_status);
        $this->assertEquals($syncedAt->timestamp, $fresh->masterdata_synced_at->timestamp);
    }

    public function test_attempt_counter_increments_atomically_without_lost_update(): void
    {
        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWAT1', 'qty' => 50],
        ], ['heat_number' => 'HN-ATOM-1']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWAT1', $this->ppicFitting, '2026-12-23');
        $staleCopyA = LostWaxKitir::findOrFail($kitir->id);
        $staleCopyB = LostWaxKitir::findOrFail($kitir->id);

        $baseAttempts = (int) $kitir->fresh()->masterdata_sync_attempts;
        $this->publisher->publishLostWaxKitir($staleCopyA);
        $this->publisher->publishLostWaxKitir($staleCopyB);

        $this->assertSame($baseAttempts + 2, (int) $kitir->fresh()->masterdata_sync_attempts);
    }

    public function test_reconciliation_skips_deferred_without_heat_number(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWSK1', 'qty' => 30],
        ], ['heat_number' => '']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWSK1', $this->ppicFitting, '2026-12-23');
        $this->publisher->publishLostWaxKitir($kitir);
        $this->assertSame(LostWaxKitir::SYNC_STATUS_DEFERRED, $kitir->fresh()->masterdata_sync_status);
        $attemptsBefore = (int) $kitir->fresh()->masterdata_sync_attempts;

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);

        $this->assertSame(0, Artisan::call('kanban:sync-lost-wax-kitirs'));
        $this->assertSame($attemptsBefore, (int) $kitir->fresh()->masterdata_sync_attempts);

        // Even with explicit --status=DEFERRED, empty heat_number must not wastefully attempt sync
        $this->assertSame(0, Artisan::call('kanban:sync-lost-wax-kitirs', ['--status' => 'DEFERRED']));
        $this->assertSame($attemptsBefore, (int) $kitir->fresh()->masterdata_sync_attempts);
    }

    public function test_reconciliation_processes_deferred_once_heat_number_is_available(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWAV1', 'qty' => 65],
        ], ['heat_number' => '']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWAV1', $this->ppicFitting, '2026-12-23');
        $this->publisher->publishLostWaxKitir($kitir);
        $this->assertSame(LostWaxKitir::SYNC_STATUS_DEFERRED, $kitir->fresh()->masterdata_sync_status);

        // Simulate heat_number populated quietly in DB (e.g. direct/legacy update without event)
        LostWaxCastingResult::where('id', $header->id)->update(['heat_number' => 'HN-RECON-READY']);

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);
        $this->assertSame(0, Artisan::call('kanban:sync-lost-wax-kitirs'));

        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $kitir->fresh()->masterdata_sync_status);
        $row = DB::connection('masterdata_kpi')->table('md_heat_numbers')
            ->where('traveler_number', $kitir->traveler_number)
            ->first();
        $this->assertNotNull($row);
        $this->assertSame('HN-RECON-READY', $row->heat_number);
    }

    public function test_reconciliation_uses_chunking_and_respects_limit(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWL1', 'qty' => 10],
            ['production_code' => '2612LWL2', 'qty' => 20],
            ['production_code' => '2612LWL3', 'qty' => 30],
        ], ['heat_number' => 'HN-LIM-1']);

        $kitirs = $this->kitirResolver->issueAllKitirs($header, $this->ppicFitting, '2026-12-23');
        $this->assertCount(3, $kitirs);

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);
        $exit = Artisan::call('kanban:sync-lost-wax-kitirs', ['--limit' => 2]);

        $this->assertSame(0, $exit);
        $this->assertSame(2, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());
        $this->assertSame(2, LostWaxKitir::where('masterdata_sync_status', LostWaxKitir::SYNC_STATUS_SYNCED)->count());
        $this->assertSame(1, LostWaxKitir::where('masterdata_sync_status', LostWaxKitir::SYNC_STATUS_PENDING)->count());
    }

    public function test_repeated_print_does_not_flood_queue_with_duplicate_jobs(): void
    {
        Queue::fake();

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWPR1', 'qty' => 44],
        ], ['heat_number' => 'HN-PRINT-1']);

        // Initial issue dispatches 1 job; status is fresh PENDING
        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWPR1', $this->ppicFitting, '2026-12-23');
        Queue::assertPushed(SyncLostWaxKitirToMasterDataJob::class, 1);

        // Repeated print() calls while initial PENDING job is recent must not flood queue
        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.casting-results.kitir.print', ['castingResult' => $header->id, 'code' => '2612LWPR1']))
            ->assertOk();
        $this->actingAs($this->ppicFitting)
            ->get(route('lost-wax.casting-results.kitir.print', ['castingResult' => $header->id, 'code' => '2612LWPR1']))
            ->assertOk();

        Queue::assertPushed(SyncLostWaxKitirToMasterDataJob::class, 1);
    }

    public function test_job_can_be_processed_again_after_without_overlapping_lock_releases(): void
    {
        $healthyMasterConfig = config('database.connections.masterdata_kpi');

        config([
            'database.connections.masterdata_kpi' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => '65500',
                'database' => 'nonexistent',
                'username' => 'invalid',
                'password' => 'invalid',
            ],
        ]);
        DB::purge('masterdata_kpi');

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWLCK1', 'qty' => 55],
        ], ['heat_number' => 'HN-LOCK-1']);

        // First run triggered by issueOrGetKitir (QUEUE_CONNECTION=sync) must fail and release WithoutOverlapping lock
        try {
            $this->kitirResolver->issueOrGetKitir($header, '2612LWLCK1', $this->ppicFitting, '2026-12-23');
            $this->fail('Expected first job run to fail');
        } catch (\Throwable) {
            // Expected failure
        }

        $kitir = LostWaxKitir::where('lost_wax_casting_result_id', $header->id)
            ->where('production_code', '2612LWLCK1')
            ->firstOrFail();
        $this->assertSame(LostWaxKitir::SYNC_STATUS_FAILED, $kitir->masterdata_sync_status);

        // Restore healthy masterdata_kpi connection; lock must be released so second dispatch succeeds
        config(['database.connections.masterdata_kpi' => $healthyMasterConfig]);
        DB::purge('masterdata_kpi');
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
        });

        \Illuminate\Support\Facades\Bus::dispatchSync(new SyncLostWaxKitirToMasterDataJob($kitir->id));

        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $kitir->fresh()->masterdata_sync_status);
        $this->assertSame(1, DB::connection('masterdata_kpi')->table('md_heat_numbers')->where('traveler_number', $kitir->traveler_number)->count());
    }

    public function test_historical_pending_pfktr_is_not_auto_reconciled_and_new_pfktr_is_synced(): void
    {
        Queue::fake();
        config(['lost_wax.masterdata_sync.reconciliation_cutoff' => '2026-12-28 12:00:00']);

        $histHeader = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWH1', 'qty' => 40],
            ['production_code' => '2612LWH2', 'qty' => 50],
            ['production_code' => '2612LWH3', 'qty' => 60],
        ], ['heat_number' => 'HN-HIST-1', 'cast_date' => '2026-12-23']);

        $histKitirs = $this->kitirResolver->issueAllKitirs($histHeader, $this->ppicFitting, '2026-12-23');
        foreach ($histKitirs as $hk) {
            LostWaxKitir::where('id', $hk->id)->update([
                'issued_at' => '2026-12-23 18:00:00',
                'created_at' => '2026-12-23 18:00:00',
                'masterdata_sync_status' => LostWaxKitir::SYNC_STATUS_PENDING,
            ]);
        }

        $newHeader = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWNW1', 'qty' => 75],
        ], ['heat_number' => 'HN-NEW-1', 'cast_date' => '2026-12-28']);
        $newKitir = $this->kitirResolver->issueOrGetKitir($newHeader, '2612LWNW1', $this->ppicFitting, '2026-12-28');
        LostWaxKitir::where('id', $newKitir->id)->update([
            'issued_at' => '2026-12-28 13:00:00',
        ]);

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);
        $exit = Artisan::call('kanban:sync-lost-wax-kitirs');
        $this->assertSame(0, $exit);

        // Only the post-cutoff kitir is synced; all 3 historical rows remain untouched PENDING
        $this->assertSame(1, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $newKitir->fresh()->masterdata_sync_status);
        foreach ($histKitirs as $hk) {
            $this->assertSame(LostWaxKitir::SYNC_STATUS_PENDING, $hk->fresh()->masterdata_sync_status);
        }
    }

    public function test_historical_pfktr_can_be_reconciled_explicitly_with_include_historical_flag(): void
    {
        Queue::fake();
        config(['lost_wax.masterdata_sync.reconciliation_cutoff' => '2026-12-28 12:00:00']);

        $histHeader = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWHM1', 'qty' => 80],
        ], ['heat_number' => 'HN-HIST-MAN', 'cast_date' => '2026-12-23']);

        $histKitir = $this->kitirResolver->issueOrGetKitir($histHeader, '2612LWHM1', $this->ppicFitting, '2026-12-23');
        LostWaxKitir::where('id', $histKitir->id)->update([
            'issued_at' => '2026-12-23 18:00:00',
            'created_at' => '2026-12-23 18:00:00',
            'masterdata_sync_status' => LostWaxKitir::SYNC_STATUS_PENDING,
        ]);

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);
        $exit = Artisan::call('kanban:sync-lost-wax-kitirs', ['--include-historical' => true]);

        $this->assertSame(0, $exit);
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $histKitir->fresh()->masterdata_sync_status);
        $this->assertSame(1, DB::connection('masterdata_kpi')->table('md_heat_numbers')->where('traveler_number', $histKitir->traveler_number)->count());
    }

    public function test_empty_cutoff_fails_closed_without_processing_any_kitir(): void
    {
        Queue::fake();
        config(['lost_wax.masterdata_sync.reconciliation_cutoff' => null]);

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWFC1', 'qty' => 50],
        ], ['heat_number' => 'HN-FC-1', 'cast_date' => '2026-12-28']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWFC1', $this->ppicFitting, '2026-12-28');

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);
        $exit = Artisan::call('kanban:sync-lost-wax-kitirs');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('fail-closed', Artisan::output());
        $this->assertSame(LostWaxKitir::SYNC_STATUS_PENDING, $kitir->fresh()->masterdata_sync_status);
        $this->assertSame(0, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());
    }

    public function test_pfktr_filter_without_include_historical_still_respects_cutoff_and_dry_run(): void
    {
        Queue::fake();
        config(['lost_wax.masterdata_sync.reconciliation_cutoff' => '2026-12-28 19:00:00']);

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWPF1', 'qty' => 45],
        ], ['heat_number' => 'HN-PF-1', 'cast_date' => '2026-12-28']);

        $kitir = $this->kitirResolver->issueOrGetKitir($header, '2612LWPF1', $this->ppicFitting, '2026-12-28');
        LostWaxKitir::where('id', $kitir->id)->update([
            'issued_at' => '2026-12-28 18:59:59',
            'created_at' => '2026-12-28 18:59:59',
        ]);

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);

        // --pfktr without --include-historical must respect cutoff and skip pre-cutoff row
        $this->assertSame(0, Artisan::call('kanban:sync-lost-wax-kitirs', ['--pfktr' => $kitir->traveler_number]));
        $this->assertSame(LostWaxKitir::SYNC_STATUS_PENDING, $kitir->fresh()->masterdata_sync_status);
        $this->assertSame(0, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());

        // --pfktr with --include-historical --dry-run must not write
        $this->assertSame(0, Artisan::call('kanban:sync-lost-wax-kitirs', [
            '--pfktr' => $kitir->traveler_number,
            '--include-historical' => true,
            '--dry-run' => true,
        ]));
        $this->assertSame(LostWaxKitir::SYNC_STATUS_PENDING, $kitir->fresh()->masterdata_sync_status);
        $this->assertSame(0, DB::connection('masterdata_kpi')->table('md_heat_numbers')->count());

        // --pfktr with --include-historical live syncs
        $this->assertSame(0, Artisan::call('kanban:sync-lost-wax-kitirs', [
            '--pfktr' => $kitir->traveler_number,
            '--include-historical' => true,
        ]));
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $kitir->fresh()->masterdata_sync_status);
    }

    public function test_null_issued_at_uses_created_at_fallback_against_wib_cutoff(): void
    {
        Queue::fake();
        config(['lost_wax.masterdata_sync.reconciliation_cutoff' => '2026-12-28 19:00:00']);

        $header = $this->createCastingResultWithGroups([
            ['production_code' => '2612LWFB1', 'qty' => 25],
            ['production_code' => '2612LWFB2', 'qty' => 35],
        ], ['heat_number' => 'HN-FB-1', 'cast_date' => '2026-12-28']);

        $kitirs = $this->kitirResolver->issueAllKitirs($header, $this->ppicFitting, '2026-12-28');
        $before = $kitirs[0];
        $after = $kitirs[1];

        LostWaxKitir::where('id', $before->id)->update([
            'issued_at' => null,
            'created_at' => '2026-12-28 18:30:00',
        ]);
        LostWaxKitir::where('id', $after->id)->update([
            'issued_at' => null,
            'created_at' => '2026-12-28 19:05:00',
        ]);

        $this->app->instance(MasterDataHeatNumberPublisher::class, $this->publisher);
        $this->assertSame(0, Artisan::call('kanban:sync-lost-wax-kitirs'));

        $this->assertSame(LostWaxKitir::SYNC_STATUS_PENDING, $before->fresh()->masterdata_sync_status);
        $this->assertSame(LostWaxKitir::SYNC_STATUS_SYNCED, $after->fresh()->masterdata_sync_status);
    }
}
