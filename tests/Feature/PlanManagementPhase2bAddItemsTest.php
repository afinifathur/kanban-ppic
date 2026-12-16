<?php

namespace Tests\Feature;

use App\Models\ProductionPlan;
use App\Models\ProductionPlanAuditLog;
use App\Models\User;
use App\Services\Plan\PlanManagementService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanManagementPhase2bAddItemsTest extends TestCase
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
            'name' => 'PPIC Fit 2B',
            'product_scope' => 'FITTING_STAINLESS',
        ]);
        $this->ppicFit->assignRole($rolePpic);
        $this->ppicFit->givePermissionTo($permPlan);

        $this->ppicFlange = User::factory()->create([
            'name' => 'PPIC Flange 2B',
            'product_scope' => 'FLANGE_STAINLESS',
        ]);
        $this->ppicFlange->assignRole($rolePpic);
        $this->ppicFlange->givePermissionTo($permPlan);

        $this->service = app(PlanManagementService::class);
    }

    public function test_detail_has_add_button_and_create_page_locks_group_header(): void
    {
        $group = $this->service->createPlanWithItems([
            'date' => '2026-12-05',
            'title' => 'RENCANA DESEMBER A',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'ADD-BASE-01',
            'item_code' => 'IT-B1',
            'item_name' => 'Item Base 1',
            'po_number' => 'PO-B1',
            'qty_planned' => 50,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        $detail = $this->actingAs($this->ppicFit)
            ->get(route('plan.index', ['plan_group_id' => $group->id]));
        $detail->assertOk();
        $detail->assertSee('Tambah Item ke Rencana Ini');
        $detail->assertSee(route('plan.create', ['plan_group_id' => $group->id]), false);

        $createPage = $this->actingAs($this->ppicFit)
            ->get(route('plan.create', ['plan_group_id' => $group->id]));
        $createPage->assertOk();
        $createPage->assertSee('Kelompok Terkunci');
        $createPage->assertSee('RENCANA DESEMBER A');
        $createPage->assertSee('2026-12-05');
        $createPage->assertSee('FITTING_STAINLESS');
        $createPage->assertSee('Batal');

        // Cross-scope user gets 403
        $this->actingAs($this->ppicFlange)
            ->get(route('plan.create', ['plan_group_id' => $group->id]))
            ->assertForbidden();
    }

    public function test_append_single_and_bulk_items_locks_header_sets_dates_and_logs_batch_audit(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:45:00', 'Asia/Jakarta'));

        $group = $this->service->createPlanWithItems([
            'date' => '2026-12-02',
            'title' => 'KELOMPOK ASLI',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
        ], [[
            'code' => 'APP-01',
            'item_code' => 'IT-01',
            'item_name' => 'Item 01',
            'po_number' => 'PO-01',
            'qty_planned' => 100,
            'line_number' => 1,
        ]], $this->ppicFit)['group'];

        // Attempt to tamper title, date, production_domain, product_scope in request -> backend ignores tampered header!
        $resp1 = $this->actingAs($this->ppicFit)
            ->postJson(route('plan.store'), [
                'plan_group_id' => $group->id,
                'title' => 'TAMPERED TITLE',
                'date' => '2026-12-25',
                'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
                'product_scope' => 'FLANGE_BESI',
                'plans' => [[
                    'row_number' => 1,
                    'code' => ' app-02 ',
                    'item_code' => 'IT-02',
                    'item_name' => 'Item 02',
                    'po_number' => 'PO-02',
                    'qty_planned' => 25,
                    'line_number' => 2,
                ]],
            ]);

        $resp1->assertOk();
        $resp1->assertJsonPath('redirect', route('plan.index', ['plan_group_id' => $group->id]));

        $item2 = ProductionPlan::where('code', 'APP-02')->first();
        $this->assertNotNull($item2);
        $this->assertSame($group->id, $item2->plan_group_id);
        $this->assertSame('KELOMPOK ASLI', $item2->title);
        $this->assertSame(ProductionPlan::DOMAIN_SAND_CASTING, $item2->production_domain);
        $this->assertSame('FITTING_STAINLESS', $item2->product_scope);
        $this->assertSame('2026-12-02', $item2->created_at->format('Y-m-d'));

        // Bulk append 2 more items
        $resp2 = $this->actingAs($this->ppicFit)
            ->postJson(route('plan.store'), [
                'plan_group_id' => $group->id,
                'plans' => [
                    [
                        'row_number' => 1,
                        'code' => 'APP-03',
                        'item_code' => 'IT-03',
                        'item_name' => 'Item 03',
                        'po_number' => 'PO-03',
                        'qty_planned' => 30,
                        'line_number' => 3,
                    ],
                    [
                        'row_number' => 2,
                        'code' => 'APP-04',
                        'item_code' => 'IT-04',
                        'item_name' => 'Item 04',
                        'po_number' => 'PO-04',
                        'qty_planned' => 45,
                        'line_number' => 4,
                    ],
                ],
            ]);

        $resp2->assertOk();
        $this->assertSame(4, ProductionPlan::where('plan_group_id', $group->id)->count());
        $this->assertSame(200, (int) ProductionPlan::where('plan_group_id', $group->id)->sum('qty_planned'));

        // Audit logs share batch_uuid for bulk insert and record actual acted_at
        $bulkLogs = ProductionPlanAuditLog::whereIn('code_snapshot', ['APP-03', 'APP-04'])
            ->where('action', ProductionPlanAuditLog::ACTION_ADD_ITEM)
            ->get();
        $this->assertCount(2, $bulkLogs);
        $this->assertSame($bulkLogs[0]->batch_uuid, $bulkLogs[1]->batch_uuid);
        $this->assertSame('2026-12-16 10:45:00', $bulkLogs[0]->acted_at->format('Y-m-d H:i:s'));

        // Detail page & Control Tower reflect updated total items & planned qty
        $detail = $this->actingAs($this->ppicFit)
            ->get(route('plan.index', ['plan_group_id' => $group->id]));
        $detail->assertOk();
        $detail->assertSee('APP-02');
        $detail->assertSee('APP-03');
        $detail->assertSee('APP-04');

        Carbon::setTestNow();
    }

    public function test_append_validation_all_or_nothing_duplicates_scope_and_archived_group(): void
    {
        $res = $this->service->createPlanWithItems([
            'date' => '2026-12-03',
            'title' => 'KELOMPOK VALIDASI',
            'production_domain' => ProductionPlan::DOMAIN_LOST_WAX,
        ], [[
            'code' => 'EX-01',
            'item_code' => 'IT-E1',
            'item_name' => 'Item E1',
            'po_number' => 'PO-E1',
            'qty_planned' => 50,
            'line_number' => 1,
        ]], $this->ppicFit);
        $group = $res['group'];
        $baseAuditCount = ProductionPlanAuditLog::count();

        // 1. Within-batch duplicate + valid row -> all-or-nothing 422, 0 rows inserted, 0 audit logs added
        $dupBatch = $this->actingAs($this->ppicFit)
            ->postJson(route('plan.store'), [
                'plan_group_id' => $group->id,
                'plans' => [
                    ['row_number' => 1, 'code' => 'NEW-OK', 'item_code' => 'I1', 'item_name' => 'N1', 'po_number' => 'P1', 'qty_planned' => 10],
                    ['row_number' => 2, 'code' => 'NEW-OK', 'item_code' => 'I2', 'item_name' => 'N2', 'po_number' => 'P2', 'qty_planned' => 10],
                ],
            ]);
        $dupBatch->assertStatus(422);
        $this->assertDatabaseMissing('production_plans', ['code' => 'NEW-OK']);
        $this->assertSame($baseAuditCount, ProductionPlanAuditLog::count());

        // 2. DB duplicate + valid row -> all-or-nothing 422
        $dupDb = $this->actingAs($this->ppicFit)
            ->postJson(route('plan.store'), [
                'plan_group_id' => $group->id,
                'plans' => [
                    ['row_number' => 1, 'code' => 'NEW-OK-2', 'item_code' => 'I1', 'item_name' => 'N1', 'po_number' => 'P1', 'qty_planned' => 10],
                    ['row_number' => 2, 'code' => 'EX-01', 'item_code' => 'I2', 'item_name' => 'N2', 'po_number' => 'P2', 'qty_planned' => 10],
                ],
            ]);
        $dupDb->assertStatus(422);
        $this->assertDatabaseMissing('production_plans', ['code' => 'NEW-OK-2']);
        $this->assertSame($baseAuditCount, ProductionPlanAuditLog::count());

        // 3. Cross-scope store attempt -> 403
        $this->actingAs($this->ppicFlange)
            ->postJson(route('plan.store'), [
                'plan_group_id' => $group->id,
                'plans' => [
                    ['row_number' => 1, 'code' => 'XSC-01', 'item_code' => 'I1', 'item_name' => 'N1', 'po_number' => 'P1', 'qty_planned' => 10],
                ],
            ])
            ->assertForbidden();

        // 4. Archived group rejects append -> 422
        $this->service->deleteItem($res['items'][0], $this->ppicFit, 'Kosongkan');
        $this->service->archiveGroup($group, $this->ppicFit, 'Arsipkan');

        $this->actingAs($this->ppicFit)
            ->postJson(route('plan.store'), [
                'plan_group_id' => $group->id,
                'plans' => [
                    ['row_number' => 1, 'code' => 'ARC-01', 'item_code' => 'I1', 'item_name' => 'N1', 'po_number' => 'P1', 'qty_planned' => 10],
                ],
            ])
            ->assertStatus(422);
    }
}
