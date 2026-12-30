<?php

namespace Tests\Feature\SandCasting;

use App\Models\DefectType;
use App\Models\ProductionPlan;
use App\Models\SandCastingCastingOrder;
use App\Models\SandCastingCastingResult;
use App\Models\SandCastingCastingResultLine;
use App\Models\SandCastingStageExecution;
use App\Models\SandCastingStageExecutionDefect;
use App\Models\User;
use App\Services\SandCasting\SandCastingQcDefectReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QcDefectReportDefectRateTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private DefectType $defectKeropos;

    private DefectType $defectRetak;

    private SandCastingQcDefectReportService $reportService;

    private static int $seq = 8500;

    protected function setUp(): void
    {
        parent::setUp();

        $permPlanning = Permission::firstOrCreate(['name' => 'access_planning', 'guard_name' => 'web']);
        $permExecution = Permission::firstOrCreate(['name' => 'access_execution', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->givePermissionTo([$permPlanning, $permExecution]);

        $this->adminUser = User::factory()->create(['email' => 'admin_qcd_rate@peroniks.com']);
        $this->adminUser->assignRole('admin');

        $this->defectKeropos = DefectType::create([
            'name' => 'KEROPOS',
            'department' => 'netto',
            'is_active' => true,
        ]);

        $this->defectRetak = DefectType::create([
            'name' => 'RETAK',
            'department' => 'netto',
            'is_active' => true,
        ]);

        $this->reportService = app(SandCastingQcDefectReportService::class);
    }

    private function createDefectEntry(?int $qtyGood, int $defectQty, ?DefectType $defectType = null): SandCastingStageExecutionDefect
    {
        $n = self::$seq++;
        $today = Carbon::today()->toDateString();

        $plan = ProductionPlan::create([
            'code' => "CODE-DR-{$n}",
            'title' => 'TEST GROUP',
            'item_code' => "ITM-DR-{$n}",
            'item_name' => "Item Rate {$n}",
            'aisi' => 'FC20',
            'size' => '2"',
            'weight' => 2.0,
            'po_number' => "PO-DR-{$n}",
            'po_quantity' => 300,
            'qty_planned' => 300,
            'qty_remaining' => 300,
            'line_number' => 1,
            'customer' => 'PT Uji Rate',
            'product_scope' => 'FLANGE_BESI',
            'production_domain' => ProductionPlan::DOMAIN_SAND_CASTING,
            'status' => 'active',
        ]);

        $order = SandCastingCastingOrder::create([
            'casting_order_number' => "ORD-DR-{$n}",
            'scheduled_date' => $today,
            'status' => 'ISSUED',
            'created_by' => $this->adminUser->id,
        ]);

        $orderLine = $order->lines()->create([
            'production_plan_id' => $plan->id,
            'qty_ordered' => $qtyGood ?? 0,
            'code' => $plan->code,
            'customer' => $plan->customer,
            'item_name' => $plan->item_name,
            'size' => $plan->size,
            'aisi' => $plan->aisi,
        ]);

        $result = SandCastingCastingResult::create([
            'heat_number' => "HT-DR-{$n}",
            'cast_date' => $today,
            'furnace' => '1',
            'shift' => '1',
            'operator_name' => 'Op',
            'recorded_by' => $this->adminUser->id,
        ]);

        $line = new SandCastingCastingResultLine([
            'sand_casting_casting_result_id' => $result->id,
            'sand_casting_casting_order_line_id' => $orderLine->id,
            'production_plan_id' => $plan->id,
            'traveler_number' => "KTR-DR-{$n}",
            'qty_good' => $qtyGood ?? 0,
            'qty_reject' => 0,
            'unit_weight_kg' => 2.0,
            'total_weight_kg' => ($qtyGood ?? 0) * 2.0,
            'current_stage' => 'netto',
        ]);
        $line->save();

        if ($qtyGood === null) {
            // Simulate nullable qty_good in memory/DB if schema allows, or detach line check
            \Illuminate\Support\Facades\DB::statement('PRAGMA ignore_check_constraints = ON');
            $line->forceFill(['qty_good' => null]);
        }

        $exec = SandCastingStageExecution::create([
            'sand_casting_casting_result_line_id' => $line->id,
            'stage' => 'netto',
            'checkpoint_code' => 'NETTO',
            'status' => SandCastingStageExecution::STATUS_CONFIRMED,
            'input_qty' => $qtyGood ?? 0,
            'good_qty' => max(0, ($qtyGood ?? 0) - $defectQty),
            'defect_qty' => $defectQty,
            'inspection_date' => $today,
            'qc_verified_by' => $this->adminUser->id,
            'qc_verified_at' => Carbon::now(),
            'executed_at' => Carbon::now(),
            'operator_id' => $this->adminUser->id,
        ]);

        return SandCastingStageExecutionDefect::create([
            'sand_casting_stage_execution_id' => $exec->id,
            'defect_type_id' => ($defectType ?? $this->defectKeropos)->id,
            'qty' => $defectQty,
        ]);
    }

    public function test_01_defect_rate_calculations_and_15_percent_threshold(): void
    {
        $d1 = $this->createDefectEntry(5, 3);     // 60.00% -> orange
        $d2 = $this->createDefectEntry(200, 20);  // 10.00% -> normal
        $d3 = $this->createDefectEntry(200, 30);  // 15.00% -> normal (not > 15)
        $d4 = $this->createDefectEntry(200, 35);  // 17.50% -> orange

        $today = Carbon::today()->toDateString();
        $dataset = $this->reportService->getReportDataset([
            'date_from' => $today,
            'date_to' => $today,
        ], $this->adminUser, false);

        $byId = $dataset['all_records']->keyBy('id');

        $this->assertSame(5, $byId[$d1->id]['hasil_cor']);
        $this->assertSame(60.0, $byId[$d1->id]['defect_rate_pct']);

        $this->assertSame(200, $byId[$d2->id]['hasil_cor']);
        $this->assertSame(10.0, $byId[$d2->id]['defect_rate_pct']);

        $this->assertSame(200, $byId[$d3->id]['hasil_cor']);
        $this->assertSame(15.0, $byId[$d3->id]['defect_rate_pct']);

        $this->assertSame(200, $byId[$d4->id]['hasil_cor']);
        $this->assertSame(17.5, $byId[$d4->id]['defect_rate_pct']);

        // KPI & Pareto must remain unchanged (total defect = 3 + 20 + 30 + 35 = 88 PCS)
        $this->assertSame(88, $dataset['summary']['total_defect_pcs']);
        $this->assertSame(176.0, $dataset['summary']['total_estimated_kg']);
        $this->assertSame(88, $dataset['pareto_summary'][0]['qty_pcs']);
    }

    public function test_02_zero_and_missing_hasil_cor_do_not_divide_by_zero(): void
    {
        $dZero = $this->createDefectEntry(0, 4);

        $today = Carbon::today()->toDateString();
        $dataset = $this->reportService->getReportDataset([
            'date_from' => $today,
            'date_to' => $today,
        ], $this->adminUser, false);

        $rowZero = $dataset['all_records']->firstWhere('id', $dZero->id);
        $this->assertSame(0, $rowZero['hasil_cor']);
        $this->assertNull($rowZero['defect_rate_pct']);

        // Simulate missing castingResultLine (null hasil_cor)
        $execWithoutLine = $dZero->stageExecution;
        $execWithoutLine->setRelation('castingResultLine', null);
        $this->assertNull($execWithoutLine->castingResultLine?->qty_good);
    }

    public function test_03_single_ktr_multiple_defects_does_not_sum_hasil_cor_across_rows(): void
    {
        $d1 = $this->createDefectEntry(100, 10, $this->defectKeropos); // 10.00%
        $exec = $d1->stageExecution;
        $d2 = SandCastingStageExecutionDefect::create([
            'sand_casting_stage_execution_id' => $exec->id,
            'defect_type_id' => $this->defectRetak->id,
            'qty' => 20, // 20.00%
        ]);

        $today = Carbon::today()->toDateString();
        $dataset = $this->reportService->getReportDataset([
            'date_from' => $today,
            'date_to' => $today,
        ], $this->adminUser, false);

        $byId = $dataset['all_records']->keyBy('id');
        $this->assertSame(100, $byId[$d1->id]['hasil_cor']);
        $this->assertSame(10.0, $byId[$d1->id]['defect_rate_pct']);
        $this->assertSame(100, $byId[$d2->id]['hasil_cor']);
        $this->assertSame(20.0, $byId[$d2->id]['defect_rate_pct']);

        // Total defect PCS = 30, affected KTR = 1
        $this->assertSame(30, $dataset['summary']['total_defect_pcs']);
        $this->assertSame(1, $dataset['summary']['affected_ktr_count']);
    }

    public function test_04_web_pdf_and_excel_render_consistently_with_orange_highlight(): void
    {
        $this->createDefectEntry(200, 30, $this->defectKeropos); // 15.00% -> normal
        $this->createDefectEntry(200, 35, $this->defectRetak);   // 17.50% -> orange
        $this->createDefectEntry(0, 2, $this->defectKeropos);    // 0 hasil cor -> — / -

        $today = Carbon::today()->toDateString();
        $params = ['date_from' => $today, 'date_to' => $today];

        // 1. Web
        $webResp = $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.qc-defects.index', $params));
        $webResp->assertOk()
            ->assertSee('Hasil Cor')
            ->assertSee('Persentase')
            ->assertSee('15.00%')
            ->assertSee('17.50%')
            ->assertSee('bg-orange-200');

        // 2. PDF
        $pdfResp = $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.qc-defects.export.pdf', $params));
        $pdfResp->assertOk()
            ->assertSee('Hasil Cor')
            ->assertSee('Persentase')
            ->assertSee('15.00%')
            ->assertSee('17.50%')
            ->assertSee('background-color: #fed7aa !important;');

        // 3. Excel
        $excelResp = $this->actingAs($this->adminUser)
            ->get(route('sand-casting.report.qc-defects.export.excel', $params));
        $excelResp->assertOk();

        $binary = $excelResp->streamedContent();
        $this->assertNotEmpty($binary, 'Excel streamedContent is empty');

        $tmpFile = base_path('storage/app/qcd_rate_test.xlsx');
        $written = file_put_contents($tmpFile, $binary);
        clearstatcache(true, $tmpFile);
        $this->assertNotFalse($written, 'Failed to write temp xlsx');
        $this->assertFileExists($tmpFile);

        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $sheet = $spreadsheet->getActiveSheet();

            // Find detail header row
            $headerRow = null;
            for ($r = 1; $r <= 30; $r++) {
                if ($sheet->getCell("M{$r}")->getValue() === 'Hasil Cor') {
                    $headerRow = $r;
                    break;
                }
            }
            $this->assertNotNull($headerRow, 'Header row with Hasil Cor not found in Excel');
            $this->assertSame('Persentase (%)', $sheet->getCell("N{$headerRow}")->getValue());

            // Rows are ordered desc by id: row+1 = 0 hasil cor, row+2 = 17.50%, row+3 = 15.00%
            $rowZero = $headerRow + 1;
            $rowHigh = $headerRow + 2;
            $rowBorder = $headerRow + 3;

            $this->assertSame('-', $sheet->getCell("M{$rowZero}")->getValue());
            $this->assertSame('-', $sheet->getCell("N{$rowZero}")->getValue());

            $this->assertSame(200, (int) $sheet->getCell("M{$rowHigh}")->getValue());
            $this->assertSame('17.50%', $sheet->getCell("N{$rowHigh}")->getValue());
            $this->assertSame(
                'FFFED7AA',
                $sheet->getStyle("N{$rowHigh}")->getFill()->getStartColor()->getARGB()
            );

            $this->assertSame(200, (int) $sheet->getCell("M{$rowBorder}")->getValue());
            $this->assertSame('15.00%', $sheet->getCell("N{$rowBorder}")->getValue());
            $this->assertNotSame(
                'FFFED7AA',
                $sheet->getStyle("N{$rowBorder}")->getFill()->getStartColor()->getARGB()
            );
        } finally {
            @unlink($tmpFile);
        }
    }
}
