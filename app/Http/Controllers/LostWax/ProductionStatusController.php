<?php

namespace App\Http\Controllers\LostWax;

use App\Http\Controllers\Controller;
use App\Models\LostWaxPrintOrderLine;
use App\Models\LostWaxScanEvent;
use App\Models\LostWaxTree;
use App\Models\LostWaxWorkOrder;
use App\Services\LostWax\ProductionStatusQueryService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ProductionStatusController extends Controller
{
    protected function authorizeAccess(Request $request): void
    {
        $user = $request->user();
        if ($user && ! empty($user->assigned_stage)) {
            abort(403, 'Akses ditolak. Halaman status produksi ini khusus untuk lini Lost Wax.');
        }
    }

    public function index(Request $request)
    {
        $this->authorizeAccess($request);

        $search = trim($request->input('search', ''));
        $filter = $request->input('filter', 'active');

        $codes = $this->parseFilterInput($request->input('codes') ?? $request->input('code'));
        $customers = $this->parseFilterInput($request->input('customers') ?? $request->input('customer'));
        $po_numbers = $this->parseFilterInput($request->input('po_numbers') ?? $request->input('po_number'));
        $aisis = $this->parseFilterInput($request->input('aisis') ?? $request->input('aisi'));
        $planning_groups = $this->parseFilterInput($request->input('planning_groups') ?? $request->input('planning_group') ?? $request->input('plan_titles') ?? $request->input('plan_title') ?? $request->input('title'));

        $printAll = $request->boolean('print_all');
        $perPage = $printAll
            ? 0
            : min(100, max(10, $request->integer('per_page', 50)));
        $page = max(1, $request->integer('page', 1));

        $pageData = app(ProductionStatusQueryService::class)->getPaginatedPageData(
            $search,
            $filter,
            $codes,
            $customers,
            $po_numbers,
            $aisis,
            $perPage,
            $page,
            $request->url(),
            $request->except('page'),
            false,
            $planning_groups
        );

        return view('lost-wax.production-status.index', array_merge(
            $pageData,
            compact('search', 'filter', 'codes', 'customers', 'po_numbers', 'aisis', 'planning_groups', 'printAll', 'perPage')
        ));
    }

    public function filterOptions(Request $request)
    {
        $this->authorizeAccess($request);

        $type = (string) $request->input('type', '');
        if (! in_array($type, ['planning_groups', 'codes', 'customers', 'po_numbers', 'aisis'], true)) {
            return response()->json(['message' => 'Tipe filter tidak valid.'], 422);
        }

        $term = trim((string) $request->input('term', ''));
        $search = trim((string) $request->input('search', ''));
        $filter = (string) $request->input('filter', 'active');
        $codes = $this->parseFilterInput($request->input('codes') ?? $request->input('code'));
        $customers = $this->parseFilterInput($request->input('customers') ?? $request->input('customer'));
        $po_numbers = $this->parseFilterInput($request->input('po_numbers') ?? $request->input('po_number'));
        $aisis = $this->parseFilterInput($request->input('aisis') ?? $request->input('aisi'));
        $planning_groups = $this->parseFilterInput($request->input('planning_groups') ?? $request->input('planning_group') ?? $request->input('plan_titles') ?? $request->input('plan_title') ?? $request->input('title'));
        $limit = min(100, max(10, $request->integer('limit', 100)));

        $options = app(ProductionStatusQueryService::class)->getFilterOptions(
            $type,
            $term,
            $search,
            $filter,
            $codes,
            $customers,
            $po_numbers,
            $aisis,
            $limit,
            $planning_groups
        );

        return response()->json(['options' => $options]);
    }

    public static function isCompletedStatus(string $status): bool
    {
        return str_starts_with($status, 'COMPLETED') || $status === 'CLOSED (MANUAL)';
    }

    public function trees(Request $request)
    {
        $this->authorizeAccess($request);

        $woId = $request->input('work_order_id');
        $lineId = $request->input('print_order_line_id');

        if ($woId) {
            $wo = LostWaxWorkOrder::with('itemReference')->find($woId);

            if (! $wo) {
                return response()->json(['trees' => []]);
            }

            $trees = LostWaxTree::with(['workOrder.itemReference', 'activeCastingResultTree.castingResult', 'activeHistoricalCutoffTree.cutoff'])
                ->where('work_order_id', $wo->id)
                ->orderBy('tree_number')
                ->get();

            $etCode = $wo->et_code;
            $itemName = optional($wo->itemReference)->item_name_snapshot;
        } elseif ($lineId) {
            $line = LostWaxPrintOrderLine::find($lineId);

            if (! $line) {
                return response()->json(['trees' => []]);
            }

            // Get all trees for this print order line's plan
            $lineIds = LostWaxPrintOrderLine::where('production_plan_id', $line->production_plan_id)
                ->pluck('id')
                ->toArray();

            $trees = LostWaxTree::with(['printOrderLine.printOrder', 'printOrderLine.productionPlan', 'activeCastingResultTree.castingResult', 'activeHistoricalCutoffTree.cutoff'])
                ->whereIn('lost_wax_print_order_line_id', $lineIds)
                ->orderBy('tree_number')
                ->get();

            $etCode = $line->code;
            $itemName = $line->item_name;
        } else {
            return response()->json(['trees' => []]);
        }

        $treeIds = $trees->pluck('id')->toArray();
        $latestEvents = collect();

        if ($treeIds !== []) {
            $latestEventIds = LostWaxScanEvent::whereIn('tree_id', $treeIds)
                ->where('result', 'success')
                ->whereDoesntHave('void')
                ->selectRaw('tree_id, MAX(id) as event_id')
                ->groupBy('tree_id');

            $latestEvents = LostWaxScanEvent::joinSub($latestEventIds, 'latest', function ($join) {
                $join->on('lost_wax_scan_events.id', '=', 'latest.event_id');
            })
                ->get()
                ->keyBy('tree_id');
        }

        return response()->json([
            'et_code' => $etCode,
            'item_name' => $itemName,
            'trees' => $trees->map(function ($tree) use ($latestEvents) {
                $event = $latestEvents->get($tree->id);

                $rawStatus = trim((string) ($tree->status ?? 'generated'));
                $statusLower = strtolower($rawStatus);
                $isCancelled = ($statusLower === 'cancelled');
                $isCutoff = ($statusLower === 'historical_cutoff' || $tree->activeHistoricalCutoffTree !== null);
                $validActiveStatuses = ['generated', 'in_coating', 'ready_for_coating', 'in_dewaxing', 'active', 'in_process', 'completed'];
                $isUnknownStatus = (! $isCancelled && ! $isCutoff && ! in_array($statusLower, $validActiveStatuses, true));

                $hasActiveCor = $tree->activeCastingResultTree !== null
                    && $tree->activeCastingResultTree->castingResult?->status === 'COMPLETED';

                $rawStage = $tree->current_stage;
                $isUnknownStage = false;

                if ($isCancelled) {
                    $stageKey = 'cancelled';
                    $stageLabel = 'DIBATALKAN';
                    $isUnknownStage = false;
                    $isAnomaly = false;
                } elseif ($isCutoff) {
                    $stageKey = 'historical_cutoff';
                    $stageLabel = 'HISTORICAL CUTOFF';
                    $isUnknownStage = false;
                    $isAnomaly = false;
                } else {
                    if ($hasActiveCor) {
                        $stageKey = 'cor';
                        $stageLabel = 'Cor';
                    } elseif ($rawStage === 'siap_cor') {
                        $stageKey = 'siap_cor';
                        $stageLabel = 'Siap Cor';
                    } elseif ($rawStage === 'oven') {
                        $stageKey = 'oven';
                        $stageLabel = 'Oven';
                    } elseif (is_string($rawStage) && in_array($rawStage, ['layer_1', 'layer_2', 'layer_3', 'layer_4', 'layer_5', 'layer_6', 'layer_7'], true)) {
                        $stageKey = $rawStage;
                        $stageLabel = $tree->current_stage_label;
                    } elseif ($rawStage === null || $rawStage === '' || $rawStage === 'sebelum_scan') {
                        $stageKey = 'sebelum_scan';
                        $stageLabel = 'Sebelum Lapisan 1';
                    } else {
                        $stageKey = 'unknown';
                        $stageLabel = 'ANOMALI: '.$rawStage;
                        $isUnknownStage = true;
                    }

                    if ($isUnknownStatus) {
                        $stageLabel .= ' (STATUS: '.$rawStatus.')';
                    }

                    $isAnomaly = $isUnknownStage || $isUnknownStatus;
                }

                $cutoffDetail = $tree->activeHistoricalCutoffTree;

                return [
                    'id' => $tree->id,
                    'barcode' => $tree->barcode,
                    'tree_number' => $tree->tree_number,
                    'quantity' => $tree->quantity,
                    'current_stage' => $stageKey,
                    'current_stage_label' => $stageLabel,
                    'status' => $rawStatus,
                    'is_cancelled' => $isCancelled,
                    'is_cutoff' => $isCutoff,
                    'is_anomaly' => $isAnomaly,
                    'cutoff_number' => $cutoffDetail?->cutoff?->cutoff_number,
                    'cutoff_cor_date' => $cutoffDetail?->cor_date?->format('d/m/Y'),
                    'cutoff_cor_date_source' => $cutoffDetail?->cor_date_source,
                    'cutoff_siap_cor_date' => $cutoffDetail?->siap_cor_date?->format('d/m/Y'),
                    'cutoff_siap_cor_date_source' => $cutoffDetail?->siap_cor_date_source,
                    'last_scan_at' => $tree->last_scan_at?->format('d/m/Y H:i'),
                    'aging_minutes' => $event->aging_minutes ?? null,
                    'aging_status' => $event->aging_status ?? null,
                    'aging_label' => $event->aging_label ?? null,
                ];
            }),
            'tree_count' => $trees->count(),
        ]);
    }

    public function exportXlsx(Request $request)
    {
        $this->authorizeAccess($request);

        $search = trim($request->input('search', ''));
        $filter = $request->input('filter', 'active');

        $codes = $this->parseFilterInput($request->input('codes') ?? $request->input('code'));
        $customers = $this->parseFilterInput($request->input('customers') ?? $request->input('customer'));
        $po_numbers = $this->parseFilterInput($request->input('po_numbers') ?? $request->input('po_number'));
        $aisis = $this->parseFilterInput($request->input('aisis') ?? $request->input('aisi'));
        $planning_groups = $this->parseFilterInput($request->input('planning_groups') ?? $request->input('planning_group') ?? $request->input('plan_titles') ?? $request->input('plan_title') ?? $request->input('title'));

        $rows = app(ProductionStatusQueryService::class)->getAggregatedRows($search, $filter, $codes, $customers, $po_numbers, $aisis, $planning_groups);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Production Status');

        // Page Setup
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);

        // Metadata rows
        $sheet->setCellValue('A1', 'Lost Wax Production Status');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $sheet->setCellValue('A2', 'Generated:');
        $sheet->setCellValue('B2', now()->format('Y-m-d H:i:s'));
        $sheet->setCellValue('A3', 'Filter:');
        $sheet->setCellValue('B3', strtoupper($filter));

        $sheet->getStyle('A2:A3')->getFont()->setBold(true);

        // Active filters summary
        $sheet->setCellValue('A4', 'Search:');
        $sheet->setCellValue('B4', $search ?: '-');
        $sheet->setCellValue('D4', 'Customer:');
        $sheet->setCellValue('E4', empty($customers) ? '-' : implode(', ', $customers));
        $sheet->setCellValue('G4', 'PO:');
        $sheet->setCellValue('H4', empty($po_numbers) ? '-' : implode(', ', $po_numbers));
        $sheet->setCellValue('J4', 'AISI:');
        $sheet->setCellValue('K4', empty($aisis) ? '-' : implode(', ', $aisis));
        $sheet->setCellValue('M4', 'Kode Produksi:');
        $sheet->setCellValue('N4', empty($codes) ? '-' : implode(', ', $codes));

        $sheet->getStyle('A4')->getFont()->setBold(true);
        $sheet->getStyle('D4')->getFont()->setBold(true);
        $sheet->getStyle('G4')->getFont()->setBold(true);
        $sheet->getStyle('J4')->getFont()->setBold(true);
        $sheet->getStyle('M4')->getFont()->setBold(true);

        // Metadata font styling
        $sheet->getStyle('A2:P4')->getFont()->setSize(9);

        // Table Headers (Row 6)
        $headers = [
            'Kode Produksi', 'Product Name', 'AISI', 'PO Qty', 'Plan Qty',
            'Total (pcs)', 'Total Rusak (pcs)', 'Cetak (pcs)', 'Rangkai (pcs)',
            'Lapisan 1 (pcs)', 'Lapisan 2 (pcs)', 'Lapisan 3 (pcs)', 'Lapisan 4 (pcs)',
            'Lapisan 5 (pcs)', 'Lapisan 6 (pcs)', 'Lapisan 7 (pcs)', 'Oven (pcs)',
            'Siap Cor (pcs)', 'Siap Cor Historis (pcs)', 'Cor (pcs)', 'Kecukupan',
        ];

        $headerRow = 6;
        $sheet->fromArray($headers, null, 'A'.$headerRow);

        // Header Styling
        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1F2937'], // slate-800
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '4B5563'],
                ],
            ],
        ];
        $sheet->getStyle('A'.$headerRow.':U'.$headerRow)->applyFromArray($headerStyle);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        // Data Rows
        $startRow = 7;
        $currentRow = $startRow;

        foreach ($rows as $row) {
            $sheet->setCellValueExplicit('A'.$currentRow, (string) ($row['code'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue('B'.$currentRow, $row['product_name']);
            $sheet->setCellValue('C'.$currentRow, $row['aisi']);
            $sheet->setCellValue('D'.$currentRow, $row['po_quantity'] !== null && $row['po_quantity'] > 0 ? $row['po_quantity'] : '-');
            $sheet->setCellValue('E'.$currentRow, $row['planned_qty']);
            $sheet->setCellValue('F'.$currentRow, $row['total_lap']);
            $sheet->setCellValue('G'.$currentRow, $row['overall_defect']);
            $sheet->setCellValue('H'.$currentRow, $row['ctk_display']);
            $sheet->setCellValue('I'.$currentRow, $row['rgki_display']);
            $sheet->setCellValue('J'.$currentRow, $row['layer_1']);
            $sheet->setCellValue('K'.$currentRow, $row['layer_2']);
            $sheet->setCellValue('L'.$currentRow, $row['layer_3']);
            $sheet->setCellValue('M'.$currentRow, $row['layer_4']);
            $sheet->setCellValue('N'.$currentRow, $row['layer_5']);
            $sheet->setCellValue('O'.$currentRow, $row['layer_6']);
            $sheet->setCellValue('P'.$currentRow, $row['layer_7']);
            $sheet->setCellValue('Q'.$currentRow, $row['oven_qty']);
            $sheet->setCellValue('R'.$currentRow, ($row['siap_cor_qty'] ?? 0) > 0 ? $row['siap_cor_qty'] : '-');
            $sheet->setCellValue('S'.$currentRow, ($row['siap_cor_historical_qty'] ?? 0) > 0 ? $row['siap_cor_historical_qty'] : '-');
            $sheet->setCellValue('T'.$currentRow, ($row['cor_qty'] ?? 0) > 0 ? $row['cor_qty'] : '-');
            $sheet->setCellValue('U'.$currentRow, $row['quality_status'] ?? 'WATCH');

            // Zebra styling
            if ($currentRow % 2 === 0) {
                $sheet->getStyle('A'.$currentRow.':U'.$currentRow)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F8FAFC'); // slate-50
            }

            // Cell borders
            $sheet->getStyle('A'.$currentRow.':U'.$currentRow)->getBorders()
                ->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E2E8F0');

            $currentRow++;
        }

        $lastRow = $currentRow - 1;

        if ($lastRow >= $startRow) {
            // Force Text format on Kode Produksi column to prevent scientific notation (e.g. 268E56)
            $sheet->getStyle('A'.$startRow.':A'.$lastRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

            // Number formatting for numeric columns (D to T)
            $sheet->getStyle('D'.$startRow.':T'.$lastRow)->getNumberFormat()->setFormatCode('#,##0;(#,##0);"-"');

            // Alignments
            $sheet->getStyle('A'.$startRow.':A'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('C'.$startRow.':C'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('D'.$startRow.':T'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('U'.$startRow.':U'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Auto filter
            $sheet->setAutoFilter('A'.$headerRow.':U'.$lastRow);
        }

        // Freeze pane (keep header row visible)
        $sheet->freezePane('A'.($headerRow + 1));

        // Auto widths & wrap text for Product Name
        foreach (range('A', 'U') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getColumnDimension('B')->setAutoSize(false)->setWidth(32);
        if ($lastRow >= $startRow) {
            $sheet->getStyle('B'.$startRow.':B'.$lastRow)->getAlignment()->setWrapText(true);
        }

        $filename = 'lost-wax-production-status-'.now()->format('Ymd-His').'.xlsx';

        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'max-age=0',
        ];

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, $headers);
    }

    private function getAggregatedRows(string $search = '', string $filter = 'all', array $codes = [], array $customers = [], array $po_numbers = [], array $aisis = [], array $planning_groups = []): array
    {
        return app(ProductionStatusQueryService::class)->getAggregatedRows($search, $filter, $codes, $customers, $po_numbers, $aisis, $planning_groups);
    }

    private function getDistinctFieldValues(string $field): array
    {
        if (app()->runningUnitTests()) {
            return [];
        }

        $scope = auth()->user()->product_scope;

        if ($field === 'code') {
            $legacyQuery = LostWaxWorkOrder::whereNotNull('et_code')->distinct();
            $newFlowQuery = ProductionPlan::whereHas('printOrderLines.printOrder', function ($q) {
                $q->where('status', '!=', 'CANCELLED');
            })->whereNotNull('code')->distinct();

            if (auth()->user()->hasRole('ppic') && $scope) {
                if ($scope === 'FLANGE_STAINLESS') {
                    $legacyQuery->whereIn('family_code', ['3', '4']);
                } elseif ($scope === 'FLANGE_BESI') {
                    $legacyQuery->whereIn('family_code', ['6']);
                } elseif ($scope === 'FITTING_STAINLESS') {
                    $legacyQuery->whereIn('family_code', ['1', '2']);
                } else {
                    $legacyQuery->whereRaw('1=0');
                }

                $newFlowQuery->where('product_scope', $scope);
            }

            $legacy = $legacyQuery->pluck('et_code')->toArray();
            $newFlow = $newFlowQuery->pluck('code')->toArray();

            return array_values(array_unique(array_filter(array_merge($legacy, $newFlow))));
        }

        if ($field === 'customer') {
            $legacyQuery = LostWaxWorkOrder::whereNotNull('customer_name')->distinct();
            $newFlowQuery = ProductionPlan::whereHas('printOrderLines.printOrder', function ($q) {
                $q->where('status', '!=', 'CANCELLED');
            })->whereNotNull('customer')->distinct();

            if (auth()->user()->hasRole('ppic') && $scope) {
                if ($scope === 'FLANGE_STAINLESS') {
                    $legacyQuery->whereIn('family_code', ['3', '4']);
                } elseif ($scope === 'FLANGE_BESI') {
                    $legacyQuery->whereIn('family_code', ['6']);
                } elseif ($scope === 'FITTING_STAINLESS') {
                    $legacyQuery->whereIn('family_code', ['1', '2']);
                } else {
                    $legacyQuery->whereRaw('1=0');
                }

                $newFlowQuery->where('product_scope', $scope);
            }

            $legacy = $legacyQuery->pluck('customer_name')->toArray();
            $newFlow = $newFlowQuery->pluck('customer')->toArray();

            return array_values(array_unique(array_filter(array_merge($legacy, $newFlow))));
        }

        if ($field === 'po_number') {
            $legacyQuery = LostWaxWorkOrder::whereNotNull('po_number')->distinct();
            $newFlowQuery = ProductionPlan::whereHas('printOrderLines.printOrder', function ($q) {
                $q->where('status', '!=', 'CANCELLED');
            })->whereNotNull('po_number')->distinct();

            if (auth()->user()->hasRole('ppic') && $scope) {
                if ($scope === 'FLANGE_STAINLESS') {
                    $legacyQuery->whereIn('family_code', ['3', '4']);
                } elseif ($scope === 'FLANGE_BESI') {
                    $legacyQuery->whereIn('family_code', ['6']);
                } elseif ($scope === 'FITTING_STAINLESS') {
                    $legacyQuery->whereIn('family_code', ['1', '2']);
                } else {
                    $legacyQuery->whereRaw('1=0');
                }

                $newFlowQuery->where('product_scope', $scope);
            }

            $legacy = $legacyQuery->pluck('po_number')->toArray();
            $newFlow = $newFlowQuery->pluck('po_number')->toArray();

            return array_values(array_unique(array_filter(array_merge($legacy, $newFlow))));
        }

        if ($field === 'aisi') {
            $legacyQuery = \App\Models\LostWaxItemReference::whereNotNull('aisi_snapshot')->distinct();
            $newFlowQuery = ProductionPlan::whereHas('printOrderLines.printOrder', function ($q) {
                $q->where('status', '!=', 'CANCELLED');
            })->whereNotNull('aisi')->distinct();

            if (auth()->user()->hasRole('ppic') && $scope) {
                $legacyQuery->whereHas('workOrders', function ($q) use ($scope) {
                    if ($scope === 'FLANGE_STAINLESS') {
                        $q->whereIn('family_code', ['3', '4']);
                    } elseif ($scope === 'FLANGE_BESI') {
                        $q->whereIn('family_code', ['6']);
                    } elseif ($scope === 'FITTING_STAINLESS') {
                        $q->whereIn('family_code', ['1', '2']);
                    } else {
                        $q->whereRaw('1=0');
                    }
                });

                $newFlowQuery->where('product_scope', $scope);
            }

            $legacy = $legacyQuery->pluck('aisi_snapshot')->toArray();
            $newFlow = $newFlowQuery->pluck('aisi')->toArray();

            return array_values(array_unique(array_filter(array_merge($legacy, $newFlow))));
        }

        return [];
    }

    private function parseFilterInput($input): array
    {
        if (is_array($input)) {
            return array_filter(array_map('trim', $input));
        }
        if (is_string($input) && trim($input) !== '') {
            return array_filter(array_map('trim', explode(',', $input)));
        }

        return [];
    }
}
