<?php

namespace Tests\Feature\SandCasting;

use App\Models\ProductionPlan;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\User;
use App\Services\SandCasting\SandCastingAccountingReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SandCastingAccountingReportPlanningGroupFilterTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $ppicFlangeBesi;

    protected SandCastingAccountingReportService $reportService;

    private static int $seq = 9100;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution']);
        $permProdVisibility = Permission::firstOrCreate(['name' => 'access_production_visibility']);
        $permAuditor = Permission::firstOrCreate(['name' => 'access_auditor_visibility']);

        $roleAdmin = Role::firstOrCreate(['name' => 'admin']);
        $roleAdmin->givePermissionTo([$permPlanning, $permExecution, $permProdVisibility, $permAuditor]);

        $rolePpic = Role::firstOrCreate(['name' => 'ppic']);
        $rolePpic->givePermissionTo([$permPlanning, $permExecution, $permProdVisibility]);

        $this->adminUser = User::factory()->create(['email' => 'admin_sc_pg@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->ppicFlangeBesi = User::factory()->create([
            'email' => 'ppic_fb_pg@peroniks.com',
            'product_scope' => 'FLANGE_BESI',
        ]);
        $this->ppicFlangeBesi->assignRole('ppic');

        $this->reportService = app(SandCastingAccountingReportService::class);
    }

    private function createPlan(?string $title, string $scope = 'FLANGE_BESI', string $domain = ProductionPlan::DOMAIN_SAND_CASTING): ProductionPlan
    {
        $n = self::$seq++;

        return ProductionPlan::create([
            'code' => "SC-CODE-{$n}",
            'title' => $title,
            'item_code' => "ITM-SC-{$n}",
            'item_name' => "Flange Test {$n}",
            'aisi' => 'FC250',
            'size' => '4"',
            'weight' => 2.50,
            'po_number' => "PO-SC-{$n}",
            'po_quantity' => 20,
            'qty_planned' => 20,
            'qty_remaining' => 20,
            'line_number' => 1,
            'customer' => 'PT Mitra SC',
            'product_scope' => $scope,
            'production_domain' => $domain,
            'status' => 'active',
        ]);
    }

    private function createResultLine(
        ?ProductionPlan $directPlan,
        ?ProductionPlan $orderPlan = null,
        int $qtyGood = 10,
        ?string $castDate = null
    ): SandCastingCastingResultLine {
        $n = self::$seq++;
        $date = $castDate ?? Carbon::today()->toDateString();

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "SC-ORD-{$n}",
            'scheduled_date' => $date,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $orderLine = $order->lines()->create([
            'production_plan_id' => $orderPlan?->id,
            'qty_ordered' => $qtyGood,
            'code' => $orderPlan?->code ?? $directPlan?->code ?? "ORD-CODE-{$n}",
            'customer' => 'PT Mitra SC',
            'item_name' => $orderPlan?->item_name ?? $directPlan?->item_name ?? "Item {$n}",
            'size' => '4"',
            'aisi' => 'FC250',
        ]);

        $result = SandCastingCastingResult::create([
            'heat_number' => "HEAT-PG-{$n}",
            'cast_date' => $date,
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Op',
            'total_pcs' => $qtyGood,
            'total_weight_kg' => $qtyGood * 2.5,
            'recorded_by' => $this->adminUser->id,
        ]);

        return $result->lines()->create([
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $directPlan?->id,
            'traveler_number' => "KTR-PG-{$n}",
            'qty_good' => $qtyGood,
            'qty_reject' => 0,
            'unit_weight_kg' => 2.50,
            'total_weight_kg' => $qtyGood * 2.50,
            'current_stage' => 'netto',
        ]);
    }

    public function test_01_without_filter_matches_baseline_including_null_plan_lines(): void
    {
        $planA = $this->createPlan('Kelompok A');
        $planB = $this->createPlan('Kelompok B');

        $this->createResultLine($planA, $planA, 10);
        $this->createResultLine($planB, $planB, 15);
        $this->createResultLine(null, null, 5); // Orphan line without plan

        $today = Carbon::today()->toDateString();
        $data = $this->reportService->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
        ], $this->adminUser);

        $this->assertCount(3, $data['pergerakan']);
        $this->assertSame('Semua Kelompok', $data['meta']['planning_groups_label']);
    }

    public function test_02_single_and_multi_planning_group_filter_without_duplication(): void
    {
        $planA = $this->createPlan('Kontainer Mei');
        $planB = $this->createPlan('Kontainer Juni');
        $planC = $this->createPlan('Kontainer Juli');

        $lineA = $this->createResultLine($planA, $planA, 10);
        $lineB = $this->createResultLine($planB, $planB, 15);
        $this->createResultLine($planC, $planC, 20);

        $today = Carbon::today()->toDateString();

        // Single group
        $single = $this->reportService->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
            'planning_groups' => ['Kontainer Mei'],
        ], $this->adminUser);

        $this->assertCount(1, $single['pergerakan']);
        $this->assertSame($lineA->castingResult->heat_number, $single['pergerakan'][0]['heat_number']);

        // Multi group
        $multi = $this->reportService->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
            'planning_groups' => ['Kontainer Mei', 'Kontainer Juni'],
        ], $this->adminUser);

        $this->assertCount(2, $multi['pergerakan']);
        $heats = collect($multi['pergerakan'])->pluck('heat_number')->all();
        $this->assertContains($lineA->castingResult->heat_number, $heats);
        $this->assertContains($lineB->castingResult->heat_number, $heats);
    }

    public function test_03_empty_group_filter_matches_null_plan_and_empty_title(): void
    {
        $planNamed = $this->createPlan('Kelompok Resmi');
        $planEmptyTitle = $this->createPlan('');
        $planNullTitle = $this->createPlan(null);

        $this->createResultLine($planNamed, $planNamed, 10);
        $lineEmpty = $this->createResultLine($planEmptyTitle, $planEmptyTitle, 12);
        $lineNullTitle = $this->createResultLine($planNullTitle, $planNullTitle, 14);
        $lineOrphan = $this->createResultLine(null, null, 8);

        $today = Carbon::today()->toDateString();
        $res = $this->reportService->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
            'planning_groups' => [SandCastingAccountingReportService::EMPTY_GROUP_TOKEN],
        ], $this->adminUser);

        $this->assertCount(3, $res['pergerakan']);
        $heats = collect($res['pergerakan'])->pluck('heat_number')->all();
        $this->assertContains($lineEmpty->castingResult->heat_number, $heats);
        $this->assertContains($lineNullTitle->castingResult->heat_number, $heats);
        $this->assertContains($lineOrphan->castingResult->heat_number, $heats);
    }

    public function test_04_fallback_to_casting_order_line_plan_when_direct_plan_is_null(): void
    {
        $orderPlan = $this->createPlan('Kelompok Fallback');
        $line = $this->createResultLine(null, $orderPlan, 18);

        $today = Carbon::today()->toDateString();
        $res = $this->reportService->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
            'planning_groups' => ['Kelompok Fallback'],
        ], $this->adminUser);

        $this->assertCount(1, $res['pergerakan']);
        $this->assertSame($line->castingResult->heat_number, $res['pergerakan'][0]['heat_number']);
    }

    public function test_05_direct_production_plan_takes_exclusive_priority_over_order_line_plan(): void
    {
        $directPlan = $this->createPlan('Kelompok Direct');
        $orderPlan = $this->createPlan('Kelompok Order');

        // Line has BOTH directPlan and orderPlan pointing to DIFFERENT titles
        $line = $this->createResultLine($directPlan, $orderPlan, 25);

        $today = Carbon::today()->toDateString();

        // Must appear under 'Kelompok Direct'
        $inDirect = $this->reportService->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
            'planning_groups' => ['Kelompok Direct'],
        ], $this->adminUser);
        $this->assertCount(1, $inDirect['pergerakan']);
        $this->assertSame($line->castingResult->heat_number, $inDirect['pergerakan'][0]['heat_number']);

        // Must NOT appear under 'Kelompok Order' (prevents double membership)
        $inOrder = $this->reportService->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
            'planning_groups' => ['Kelompok Order'],
        ], $this->adminUser);
        $this->assertCount(0, $inOrder['pergerakan']);
    }

    public function test_06_product_scope_and_domain_isolation_are_strictly_preserved(): void
    {
        $planFB = $this->createPlan('Group FB', 'FLANGE_BESI', ProductionPlan::DOMAIN_SAND_CASTING);
        $planFS = $this->createPlan('Group FS', 'FLANGE_STAINLESS', ProductionPlan::DOMAIN_SAND_CASTING);
        $this->createPlan('Group LostWax', 'FLANGE_BESI', ProductionPlan::DOMAIN_LOST_WAX);

        $this->createResultLine($planFB, $planFB, 10);
        $this->createResultLine($planFS, $planFS, 15);

        // Dropdown options for PPIC FLANGE_BESI must NOT include FS or LostWax
        $options = $this->reportService->getPlanningGroupOptions($this->ppicFlangeBesi);
        $this->assertContains('Group FB', $options);
        $this->assertNotContains('Group FS', $options);
        $this->assertNotContains('Group LostWax', $options);

        // Filtering for Group FS as PPIC FLANGE_BESI must return 0 rows (AND product_scope preserved)
        $today = Carbon::today()->toDateString();
        $res = $this->reportService->getAccountingReportData([
            'date_from' => $today,
            'date_to' => $today,
            'planning_groups' => ['Group FS'],
        ], $this->ppicFlangeBesi);

        $this->assertCount(0, $res['pergerakan']);
    }

    public function test_07_combined_filters_and_excel_pdf_and_wip_consistency(): void
    {
        $planTarget = $this->createPlan('Export Group A', 'FLANGE_BESI');
        $planOther = $this->createPlan('Export Group B', 'FLANGE_BESI');

        $line1 = $this->createResultLine($planTarget, $planTarget, 10);
        $line2 = $this->createResultLine($planOther, $planOther, 30);

        $today = Carbon::today()->toDateString();
        $query = [
            'date_from' => $today,
            'date_to' => $today,
            'search' => $planTarget->code,
            'product_scope' => 'FLANGE_BESI',
            'report_format' => 'summary',
            'planning_group' => 'Export Group A',
        ];

        // Web HTML: renders visible typeable combobox input + inline script (NOT @push('scripts'))
        $webResponse = $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.accounting.index', $query))
            ->assertOk()
            ->assertSee('name="planning_group"', false)
            ->assertSee('id="planning_group"', false)
            ->assertSee('id="planning_group_input"', false)
            ->assertSee('id="planning_group_panel"', false)
            ->assertSee('id="planning_group_listbox"', false)
            ->assertSee('Kosongkan = Semua Kelompok')
            ->assertSee('Ketik nama kelompok...')
            ->assertSee('Kelompok tidak ditemukan')
            ->assertSee('planning_group_combobox', false)
            ->assertDontSee('name="planning_groups[]"', false)
            ->assertSee($planTarget->code)
            ->assertDontSee($planOther->code);

        $this->assertStringContainsString('Export Group A', $webResponse->getContent());

        // Single planning_group=__EMPTY__ via HTTP
        $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.accounting.index', [
                'date_from' => $today,
                'date_to' => $today,
                'planning_group' => SandCastingAccountingReportService::EMPTY_GROUP_TOKEN,
            ]))
            ->assertOk()
            ->assertDontSee($planTarget->code);

        // PDF view
        $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.accounting.export.pdf', $query))
            ->assertOk()
            ->assertSee('Export Group A')
            ->assertSee($planTarget->code)
            ->assertDontSee($planOther->code);

        // Excel workbook
        $data = $this->reportService->getAccountingReportData($query, $this->adminUser);
        $spreadsheet = $this->reportService->buildExcelSpreadsheet($data);
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('Export Group A', $sheet->getCell('H2')->getValue());
        $this->assertSame($planTarget->code, $sheet->getCell('B6')->getValue());
        $this->assertEmpty($sheet->getCell('B7')->getValue());

        // WIP reconciliation consistency with single planning_group
        $wipOnlyA = $this->reportService->calculateWipReconciliationData([
            'date_from' => $today,
            'date_to' => $today,
            'planning_group' => 'Export Group A',
        ], $this->adminUser);
        $this->assertSame(10, (int) $wipOnlyA['summary']['inflow_cor_pcs']);
        $this->assertSame(0, (int) $wipOnlyA['summary']['discrepancy_pcs']);

        // Suppress unused warning
        $this->assertNotNull($line1);
        $this->assertNotNull($line2);
    }
}
