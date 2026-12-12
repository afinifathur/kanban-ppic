<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxItemReference;
use App\Models\LostWaxPrintOrder;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxTree;
use App\Models\LostWaxCastingResult;
use App\Models\LostWaxCastingResultTree;
use App\Models\LostWaxWorkOrder;
use App\Models\LostWaxWorkOrderPlan;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductionStatusPhase3UiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'ppic']);
        $perm = Permission::firstOrCreate(['name' => 'access_planning']);
        $adminRole->givePermissionTo($perm);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function seedPlans(int $activeCount = 55, int $completedCount = 3): void
    {
        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-P3-01',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);

        for ($i = 1; $i <= $activeCount; $i++) {
            $code = sprintf('P3-ACT-%03d', $i);
            $scope = ($i % 2 === 0) ? 'FLANGE_STAINLESS' : 'FITTING_STAINLESS';
            $plan = ProductionPlan::create([
                'po_number' => sprintf('PO-ACT-%03d', $i),
                'code' => $code,
                'item_code' => 'ITEM-' . $code,
                'item_name' => 'Active Item ' . $i,
                'aisi' => ($i % 2 === 0) ? '316' : '304',
                'customer' => ($i % 2 === 0) ? 'CUST-EVEN' : 'CUST-ODD',
                'po_quantity' => 10,
                'qty_planned' => 10,
                'qty_remaining' => 10,
                'line_number' => $i,
                'weight' => 1.0,
                'product_scope' => $scope,
            ]);

            $line = LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $po->id,
                'production_plan_id' => $plan->id,
                'code' => $code,
                'item_name' => 'Active Item ' . $i,
                'qty_ordered' => 10,
                'qty_executed_good' => 10,
            ]);

            LostWaxTree::create([
                'lost_wax_print_order_line_id' => $line->id,
                'tree_number' => $i,
                'daily_sequence' => $i,
                'barcode' => sprintf('900000%04d', $i),
                'production_date' => '2026-12-08',
                'family_code' => ($scope === 'FLANGE_STAINLESS') ? '3' : '1',
                'quantity' => 10,
                'status' => 'generated',
                'current_stage' => 'layer_1',
            ]);
        }

        $cor = LostWaxCastingResult::create([
            'heat_number' => 'A408122699',
            'active_heat_number' => 'A408122699',
            'cast_date' => '2026-12-08',
            'status' => 'COMPLETED',
            'recorded_by' => $this->admin->id,
        ]);

        for ($j = 1; $j <= $completedCount; $j++) {
            $seq = $activeCount + $j;
            $code = sprintf('P3-COMP-%03d', $j);
            $plan = ProductionPlan::create([
                'po_number' => sprintf('PO-COMP-%03d', $j),
                'code' => $code,
                'item_code' => 'ITEM-' . $code,
                'item_name' => 'Completed Item ' . $j,
                'aisi' => '304',
                'customer' => 'CUST-COMP',
                'po_quantity' => 10,
                'qty_planned' => 10,
                'qty_remaining' => 0,
                'line_number' => $seq,
                'weight' => 1.0,
                'product_scope' => 'FITTING_STAINLESS',
            ]);

            $line = LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $po->id,
                'production_plan_id' => $plan->id,
                'code' => $code,
                'item_name' => 'Completed Item ' . $j,
                'qty_ordered' => 10,
                'qty_executed_good' => 10,
            ]);

            $tree = LostWaxTree::create([
                'lost_wax_print_order_line_id' => $line->id,
                'tree_number' => $seq,
                'daily_sequence' => $seq,
                'barcode' => sprintf('910000%04d', $j),
                'production_date' => '2026-12-08',
                'family_code' => '1',
                'quantity' => 10,
                'status' => 'completed',
                'current_stage' => 'oven',
            ]);

            LostWaxCastingResultTree::create([
                'lost_wax_casting_result_id' => $cor->id,
                'lost_wax_tree_id' => $tree->id,
                'active_tree_id' => $tree->id,
                'barcode' => $tree->barcode,
                'production_code' => $code,
                'quantity_pcs' => 10,
                'gross_pcs' => 10,
                'defect_pcs' => 0,
                'status' => 'ACTIVE',
            ]);
        }
    }

    public function test_single_table_rendered_with_all_columns_and_default_50_pagination(): void
    {
        $this->seedPlans(55, 3);

        $response = $this->actingAs($this->admin)
            ->get(route('lost-wax.production-status'));

        $response->assertOk()
            ->assertViewHas('activeCount', 55)
            ->assertViewHas('completedCount', 3)
            ->assertViewHas('totalCount', 58)
            ->assertViewHas('perPage', 50);

        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'id="prodStatusTable"'));
        $this->assertStringNotContainsString('class="production-status-print"', $html);

        // Verify key columns present
        foreach (['Kode Produksi', 'Product Name', 'AISI', 'PO Qty', 'Plan Qty', 'Total', 'Tot Rsk', 'CTK', 'RGKI', 'L1', 'L7', 'Oven', 'Siap Cor', 'Cor', 'Kecukupan'] as $col) {
            $response->assertSee($col);
        }

        // Page 1 has 50 rows, no duplicate row rendering
        $rows = $response->viewData('rows');
        $this->assertCount(50, $rows);
        $this->assertSame(1, substr_count($html, '>P3-ACT-001</a>'));
        $response->assertSee('P3-ACT-001');
        $response->assertDontSee('P3-ACT-055');

        // Page 2 has remaining 5 rows and preserves filter/search
        $page2 = $this->actingAs($this->admin)
            ->get(route('lost-wax.production-status', ['filter' => 'active', 'page' => 2]));
        $page2->assertOk();
        $this->assertCount(5, $page2->viewData('rows'));
        $page2->assertSee('P3-ACT-055');
    }

    public function test_per_page_is_capped_at_100(): void
    {
        $this->seedPlans(120, 0);

        $response = $this->actingAs($this->admin)
            ->get(route('lost-wax.production-status', ['per_page' => 9999]));

        $response->assertOk()
            ->assertViewHas('perPage', 100);
        $this->assertCount(100, $response->viewData('rows'));
    }

    public function test_print_all_renders_all_filtered_rows_and_preserves_summary_and_filters(): void
    {
        $this->seedPlans(55, 3);

        $response = $this->actingAs($this->admin)
            ->get(route('lost-wax.production-status', [
                'filter' => 'active',
                'customers' => ['CUST-EVEN'],
                'print_all' => 1,
            ]));

        $response->assertOk()
            ->assertViewHas('printAll', true)
            ->assertViewHas('activeCount', 27)
            ->assertViewHas('completedCount', 0)
            ->assertViewHas('totalCount', 27)
            ->assertSee('Mode Print Semua Aktif')
            ->assertSee('P3-ACT-002')
            ->assertSee('P3-ACT-054')
            ->assertDontSee('P3-ACT-001');

        $this->assertCount(27, $response->viewData('rows'));
    }

    public function test_dynamic_filter_options_endpoint_supports_search_validation_and_rbac(): void
    {
        $this->seedPlans(6, 2);

        // Invalid type -> 422
        $this->actingAs($this->admin)
            ->getJson(route('lost-wax.production-status.filter-options', ['type' => 'invalid']))
            ->assertStatus(422);

        // Valid search on codes
        $res = $this->actingAs($this->admin)
            ->getJson(route('lost-wax.production-status.filter-options', [
                'type' => 'codes',
                'term' => '003',
                'filter' => 'active',
            ]));

        $res->assertOk()
            ->assertJsonPath('options', ['P3-ACT-003']);

        // RBAC scope restriction for PPIC user (FITTING_STAINLESS only -> odd active plans)
        $ppicUser = User::factory()->create(['product_scope' => 'FITTING_STAINLESS']);
        $ppicUser->assignRole('ppic');

        $scopedRes = $this->actingAs($ppicUser)
            ->getJson(route('lost-wax.production-status.filter-options', [
                'type' => 'customers',
                'filter' => 'active',
            ]));

        $scopedRes->assertOk()
            ->assertJsonPath('options', ['CUST-ODD']);
    }

    public function test_export_xlsx_preserves_scientific_notation_like_and_leading_zero_codes_as_string(): void
    {
        $itemRef = LostWaxItemReference::create([
            'master_item_key' => 'KEY-XLSX-LEG',
            'item_code_snapshot' => 'ITEM-XLSX-LEG',
            'item_name_snapshot' => 'Legacy Fitting Test',
            'aisi_snapshot' => '304',
        ]);

        $wo = LostWaxWorkOrder::create([
            'et_code' => 'LWDEMO001',
            'po_number' => 'PO-XLSX-LEG',
            'customer_name' => 'CUST-LEG',
            'item_reference_id' => $itemRef->id,
            'po_quantity' => 10,
            'net_requirement_quantity' => 10,
            'family_code' => '1',
            'status' => 'active',
        ]);

        LostWaxWorkOrderPlan::create([
            'work_order_id' => $wo->id,
            'wave_number' => 1,
            'plan_type' => 'initial',
            'planned_quantity' => 10,
        ]);

        $po = LostWaxPrintOrder::create([
            'print_order_number' => 'PR-XLSX-STR-01',
            'scheduled_date' => '2026-12-08',
            'status' => 'ISSUED',
            'created_by' => $this->admin->id,
        ]);

        $testCodes = [
            '268E56' => 'Elbow 268E56',
            '268E172' => 'Flange 268E172',
            '00268E56' => 'Tee Leading Zero',
            'AB-268E99' => 'Alphanumeric Code',
        ];

        $seq = 1;
        foreach ($testCodes as $code => $itemName) {
            $plan = ProductionPlan::create([
                'po_number' => 'PO-STR-' . $seq,
                'code' => $code,
                'item_code' => 'ITEM-' . $seq,
                'item_name' => $itemName,
                'aisi' => '304',
                'customer' => 'CUST-STR',
                'po_quantity' => 10,
                'qty_planned' => 10,
                'qty_remaining' => 10,
                'line_number' => $seq,
                'weight' => 1.0,
                'product_scope' => 'FITTING_STAINLESS',
            ]);

            LostWaxPrintOrderLine::create([
                'lost_wax_print_order_id' => $po->id,
                'production_plan_id' => $plan->id,
                'code' => $code,
                'item_name' => $itemName,
                'qty_ordered' => 10,
                'qty_executed_good' => 10,
            ]);

            $seq++;
        }

        $response = $this->actingAs($this->admin)
            ->get(route('lost-wax.production-status.export', ['filter' => 'all']));

        $response->assertOk();
        $content = $response->streamedContent();

        $tempDir = storage_path('framework/testing');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0777, true);
        }
        $tempFile = $tempDir . '/test_xlsx_string_codes_' . uniqid() . '.xlsx';
        file_put_contents($tempFile, $content);

        try {
            $spreadsheet = IOFactory::load($tempFile);
            $sheet = $spreadsheet->getActiveSheet();

            $highestRow = $sheet->getHighestRow();
            $this->assertSame(5, $highestRow - 6); // 1 legacy + 4 new flow

            $expected = array_merge(['LWDEMO001' => 'Legacy Fitting Test'], $testCodes);
            $actual = [];

            for ($r = 7; $r <= $highestRow; $r++) {
                $cellA = $sheet->getCell('A' . $r);
                $cellB = $sheet->getCell('B' . $r);

                $this->assertSame(DataType::TYPE_STRING, $cellA->getDataType(), "Row {$r} must be TYPE_STRING");
                $this->assertSame(
                    NumberFormat::FORMAT_TEXT,
                    $sheet->getStyle('A' . $r)->getNumberFormat()->getFormatCode(),
                    "Row {$r} must have @ text format"
                );
                $this->assertIsString($cellA->getValue());

                $actual[$cellA->getValue()] = $cellB->getValue();
            }

            $this->assertSame($expected, $actual);
        } finally {
            @unlink($tempFile);
        }
    }
}
