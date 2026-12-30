<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InputController;
use App\Http\Controllers\KanbanController;
use App\Http\Controllers\LostWax\DashboardController as LostWaxDashboardController;
use App\Http\Controllers\LostWax\ProductionStatusController;
use App\Http\Controllers\LostWax\ScanController;
use App\Http\Controllers\LostWax\TreeController;
use App\Http\Controllers\LostWax\WorkOrderController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WipController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(['auth'])->group(function () {
    Route::get('/', function () {
        if (auth()->user() && auth()->user()->hasRole('sales')) {
            return redirect()->route('sand-casting.production-status.index');
        }

        if (auth()->user() && auth()->user()->hasRole('auditor')) {
            return redirect()->route('sand-casting.dashboard');
        }

        return redirect()->route('dashboard');
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');

    // Reports & Analytics Routes
    Route::middleware(['permission:access_planning|access_execution'])->group(function () {
        Route::get('/dashboard/defects', [\App\Http\Controllers\DefectDashboardController::class, 'index'])->name('dashboard.defects');
        Route::get('/report', [ReportController::class, 'index'])->name('report.index');
        Route::get('/report/export/{type}', [ReportController::class, 'export'])->name('report.export');
        Route::get('/report-defects', [\App\Http\Controllers\DefectReportController::class, 'index'])->name('report-defects.index');
        Route::get('/report-defects/summary', [\App\Http\Controllers\DefectReportController::class, 'summary'])->name('report-defects.summary');
        Route::get('/report-defects/export/{type}', [\App\Http\Controllers\DefectReportController::class, 'export'])->name('report-defects.export');
    });

    // Plan Routes
    Route::middleware(['permission:access_planning'])->group(function () {
        Route::get('/plan', [PlanController::class, 'index'])->name('plan.index');
        Route::get('/plan/create', [PlanController::class, 'create'])->name('plan.create');
        Route::post('/plan', [PlanController::class, 'store'])->name('plan.store');
        Route::post('/plan/transfer', [PlanController::class, 'transfer'])->name('plan.transfer');
        Route::post('/plan/update-title', [PlanController::class, 'updateTitle'])->name('plan.updateTitle');
        Route::get('/plan/{plan}/edit', [PlanController::class, 'edit'])->name('plan.edit');
        Route::put('/plan/{plan}', [PlanController::class, 'update'])->name('plan.update');
        Route::delete('/plan/{plan}', [PlanController::class, 'destroy'])->name('plan.destroy');
    });

    // Shop Floor Execution & WIP Routes (Legacy Cast Iron Tracking)
    Route::middleware(['permission:access_execution'])->group(function () {
        // Input Routes
        Route::get('/input/{dept}', [InputController::class, 'index'])->name('input.index');
        Route::get('/input/{dept}/create', [InputController::class, 'create'])->name('input.create');
        Route::post('/input/{dept}', [InputController::class, 'store'])->name('input.store');
        Route::get('/input/{dept}/{date}', [InputController::class, 'show'])->name('input.show');
        Route::patch('/input/history/{history}', [InputController::class, 'updateHistory'])->name('input.history.update');
        Route::delete('/input/history/{history}', [InputController::class, 'destroyHistory'])->name('input.history.destroy');

        // Kanban Routes
        Route::get('/kanban/{dept}', [KanbanController::class, 'index'])->name('kanban.index');
        Route::post('/kanban/move', [KanbanController::class, 'move'])->name('kanban.move');
        Route::post('/kanban/reorder', [KanbanController::class, 'reorder'])->name('kanban.reorder');

        // Defect Entry
        Route::get('/defects/{dept}', [\App\Http\Controllers\DefectController::class, 'index'])->name('defects.index');
        Route::post('/defects/{item}', [\App\Http\Controllers\DefectController::class, 'store'])->name('defects.store');

        // WIP & Heat Number Management
        Route::get('/wip', [WipController::class, 'index'])->name('wip.index');
        Route::get('/wip/{date}', [WipController::class, 'show'])->name('wip.show');
        Route::post('/wip/update', [WipController::class, 'update'])->name('wip.update');
        Route::get('/report/wip', [WipController::class, 'report'])->name('wip.report');
    });

    // Settings & Master Data Routes
    Route::prefix('settings')->name('settings.')->group(function () {
        // Defect & Customer Settings (Planning/Admin only)
        Route::middleware(['permission:access_planning'])->group(function () {
            Route::get('/defect-types', [\App\Http\Controllers\DefectTypeController::class, 'index'])->name('defect-types.index');
            Route::post('/defect-types', [\App\Http\Controllers\DefectTypeController::class, 'store'])->name('defect-types.store');
            Route::put('/defect-types/{defectType}', [\App\Http\Controllers\DefectTypeController::class, 'update'])->name('defect-types.update');

            Route::get('/customers', [\App\Http\Controllers\CustomerController::class, 'index'])->name('customers.index');
            Route::post('/customers', [\App\Http\Controllers\CustomerController::class, 'store'])->name('customers.store');
            Route::put('/customers/{customer}', [\App\Http\Controllers\CustomerController::class, 'update'])->name('customers.update');
            Route::delete('/customers/{customer}', [\App\Http\Controllers\CustomerController::class, 'destroy'])->name('customers.destroy');
        });

        // Master Foto Rangkai Settings (Planning & Assembly Execution)
        Route::middleware(['permission:access_planning|access_execution'])->group(function () {
            Route::get('/assembly-photos/index', [\App\Http\Controllers\LostWax\AssemblyPhotoController::class, 'auditIndex'])->name('assembly-photos.audit');
            Route::get('/assembly-photos', [\App\Http\Controllers\LostWax\AssemblyPhotoController::class, 'index'])->name('assembly-photos.index');
            Route::get('/assembly-photos/search', [\App\Http\Controllers\LostWax\AssemblyPhotoController::class, 'search'])->name('assembly-photos.search');
            Route::get('/assembly-photos/detail', [\App\Http\Controllers\LostWax\AssemblyPhotoController::class, 'detail'])->name('assembly-photos.detail');
            Route::post('/assembly-photos', [\App\Http\Controllers\LostWax\AssemblyPhotoController::class, 'store'])->name('assembly-photos.store');
        });
    });

    // Lost Wax Routes
    Route::prefix('lost-wax')->name('lost-wax.')->group(function () {
        Route::get('/', function () {
            if (auth()->user()->can('access_planning')) {
                return redirect()->route('lost-wax.print-orders.plans');
            }

            return redirect()->route('lost-wax.dashboard');
        });

        // Group with permission:access_planning
        Route::middleware(['permission:access_planning'])->group(function () {
            // Print Orders (Perencanaan Perintah Cetak)
            Route::get('/print-orders/plans', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'plans'])->name('print-orders.plans');
            Route::get('/print-orders', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'index'])->name('print-orders.index');
            Route::get('/print-orders/create', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'create'])->name('print-orders.create');
            Route::post('/print-orders', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'store'])->name('print-orders.store');
            Route::get('/print-orders/{printOrder}', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'show'])->name('print-orders.show');
            Route::get('/print-orders/{printOrder}/edit', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'edit'])->name('print-orders.edit');
            Route::put('/print-orders/{printOrder}', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'update'])->name('print-orders.update');
            Route::post('/print-orders/{printOrder}/status', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'updateStatus'])->name('print-orders.update-status');
            Route::get('/print-orders/{printOrder}/print', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'print'])->name('print-orders.print');
        Route::get('/print-orders/{printOrder}/print-rangkai', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'printRangkai'])->name('print-orders.print-rangkai');
            Route::delete('/print-orders/{printOrder}', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'destroy'])->name('print-orders.destroy');
            Route::post('/print-orders/{printOrder}/lines', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'storeLine'])->name('print-orders.lines.store');
            Route::delete('/print-orders/{printOrder}/lines/{line}', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'destroyLine'])->name('print-orders.lines.destroy');
            Route::post('/print-orders/reprint', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'storeReprint'])->name('print-orders.reprint.store');
            Route::post('/production-plans/{plan}/close-recovery', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'closeWithoutReprint'])->name('production-plans.close-recovery');
            Route::put('/production-plans/{plan}/update-po', [\App\Http\Controllers\LostWax\PrintOrderController::class, 'updatePoQuantity'])->name('production-plans.update-po');

            // Actual Hasil Cetak
            Route::get('/outcomes', [\App\Http\Controllers\LostWax\OutcomeController::class, 'index'])->name('outcomes.index');
            Route::get('/outcomes/{printOrder}/edit', [\App\Http\Controllers\LostWax\OutcomeController::class, 'editOutcome'])->name('outcomes.edit');
            Route::put('/outcomes/{printOrder}', [\App\Http\Controllers\LostWax\OutcomeController::class, 'updateOutcome'])->name('outcomes.update');
            Route::post('/outcomes/lines/{line}/execution', [\App\Http\Controllers\LostWax\OutcomeController::class, 'recordExecution'])->name('outcomes.lines.execution.store');
            Route::post('/outcomes/executions/{execution}/finalize', [\App\Http\Controllers\LostWax\OutcomeController::class, 'finalizeExecution'])->name('outcomes.executions.finalize');
            Route::put('/outcomes/executions/{execution}', [\App\Http\Controllers\LostWax\OutcomeController::class, 'updateExecution'])->name('outcomes.executions.update');

            // Perintah Rangkai (Assembly) & Hasil Rangkai
            Route::get('/assemblies', [\App\Http\Controllers\LostWax\AssemblyController::class, 'index'])->name('assemblies.index');
            Route::get('/assemblies/{line}/create', [\App\Http\Controllers\LostWax\AssemblyController::class, 'create'])->name('assemblies.create');
            Route::post('/assemblies/{line}', [\App\Http\Controllers\LostWax\AssemblyController::class, 'store'])->name('assemblies.store');
            Route::get('/assemblies/work-orders', [\App\Http\Controllers\LostWax\AssemblyController::class, 'workOrdersIndex'])->name('assemblies.work-orders.index');
            Route::post('/assemblies/work-orders/create-wo/{line}', [\App\Http\Controllers\LostWax\AssemblyController::class, 'storeWorkOrder'])->name('assemblies.work-orders.store');
            Route::get('/assemblies/work-orders/{workOrder}', [\App\Http\Controllers\LostWax\AssemblyController::class, 'showWorkOrder'])->name('assemblies.work-orders.show');
            Route::get('/assemblies/work-orders/{workOrder}/print', [\App\Http\Controllers\LostWax\AssemblyController::class, 'printWorkOrder'])->name('assemblies.work-orders.print');
            Route::post('/assemblies/work-orders/{workOrder}/execution', [\App\Http\Controllers\LostWax\AssemblyController::class, 'storeExecution'])->name('assemblies.work-orders.execution.store');
            Route::post('/assemblies/work-orders/{workOrder}/close-shortage', [\App\Http\Controllers\LostWax\AssemblyController::class, 'closeShortage'])->name('assemblies.work-orders.close-shortage');
            Route::post('/assemblies/lines/{line}/close-excess', [\App\Http\Controllers\LostWax\AssemblyController::class, 'closeExcess'])->name('assemblies.lines.close-excess');
            Route::post('/assemblies/executions/{execution}/cancel', [\App\Http\Controllers\LostWax\AssemblyController::class, 'cancelExecution'])->name('assemblies.executions.cancel');

            // Work Orders
            Route::get('/work-orders', [WorkOrderController::class, 'index'])->name('work-orders.index');
            Route::get('/work-orders/create', [WorkOrderController::class, 'create'])->name('work-orders.create');
            Route::post('/work-orders', [WorkOrderController::class, 'store'])->name('work-orders.store');
            Route::get('/work-orders/bulk/create', [WorkOrderController::class, 'bulkCreate'])->name('work-orders.bulk.create');
            Route::post('/work-orders/bulk', [WorkOrderController::class, 'bulkStore'])->name('work-orders.bulk.store');
            Route::get('/work-orders/{workOrder}', [WorkOrderController::class, 'show'])->name('work-orders.show');
            Route::get('/work-orders/{workOrder}/edit', [WorkOrderController::class, 'edit'])->name('work-orders.edit');
            Route::put('/work-orders/{workOrder}', [WorkOrderController::class, 'update'])->name('work-orders.update');
            Route::post('/work-orders/{workOrder}/plans', [WorkOrderController::class, 'storePlan'])->name('work-orders.plans.store');
            Route::post('/work-orders/{workOrder}/wip', [WorkOrderController::class, 'storeWip'])->name('work-orders.wip.store');
        });

        // Group with permission:access_execution
        Route::middleware(['permission:access_execution'])->group(function () {
            // Trees
            Route::get('/trees', [TreeController::class, 'index'])->name('trees.index');
            Route::get('/trees/generate/{plan}', [TreeController::class, 'generate'])->name('trees.generate');
            Route::post('/trees/generate/{plan}', [TreeController::class, 'store'])->name('trees.store');
            Route::get('/trees/{tree}/history', [ScanController::class, 'history'])->name('trees.history');
            Route::get('/trees/{tree}', [TreeController::class, 'show'])->name('trees.show');
            Route::patch('/trees/{tree}', [TreeController::class, 'update'])->name('trees.update');
            Route::post('/trees/{tree}/defects', [TreeController::class, 'storeDefect'])->name('trees.defects.store');
            Route::post('/trees/{tree}/defects/{defect}/void', [TreeController::class, 'voidDefect'])->name('trees.defects.void');
            Route::get('/trees/{tree}/traveler', [TreeController::class, 'traveler'])->name('trees.traveler');
            Route::get('/trees/{tree}/barcode', [TreeController::class, 'barcode'])->name('trees.barcode');
            Route::post('/trees/print-thermal', [TreeController::class, 'printThermal'])->name('trees.print-thermal');
            Route::post('/trees/bulk-rack', [TreeController::class, 'bulkUpdateRack'])->name('trees.bulk-rack');
            Route::patch('/trees/{tree}/rack', [TreeController::class, 'updateRack'])->name('trees.update-rack');

            // Scan
            Route::get('/scan', [ScanController::class, 'index'])->name('scan.index');
            Route::get('/scan/keepalive', [ScanController::class, 'keepalive'])->name('scan.keepalive');
            Route::post('/scan', [ScanController::class, 'process'])->name('scan.process');
            Route::post('/stage-label', [ScanController::class, 'stageLabel'])->name('stage-label');

            // Scan Oven
            Route::get('/scan-oven', [ScanController::class, 'scanOven'])->name('scan-oven.index');
            Route::post('/scan-oven', [ScanController::class, 'processOven'])->name('scan-oven.process');

            // Scan Siap Cor
            Route::get('/scan-siap-cor', [\App\Http\Controllers\LostWax\ScanSiapCorController::class, 'index'])->name('scan-siap-cor.index');
            Route::post('/scan-siap-cor/preview', [\App\Http\Controllers\LostWax\ScanSiapCorController::class, 'preview'])->name('scan-siap-cor.preview');
            Route::post('/scan-siap-cor', [\App\Http\Controllers\LostWax\ScanSiapCorController::class, 'process'])->name('scan-siap-cor.process');
            Route::post('/scan-siap-cor/confirm', [\App\Http\Controllers\LostWax\ScanSiapCorController::class, 'process'])->name('scan-siap-cor.confirm');

            // Monitoring Proses Dewaxing
            Route::get('/dewaxing-monitoring', [\App\Http\Controllers\LostWax\DewaxingMonitoringController::class, 'index'])->name('dewaxing-monitoring');

            // Void Scan Event
            Route::post('/scan-events/{event}/void', [ScanController::class, 'voidEvent'])->name('scan-events.void');

            // Dashboard
            Route::get('/dashboard', [LostWaxDashboardController::class, 'index'])->name('dashboard');

            // Rack Monitoring
            Route::get('/rack-monitor', [\App\Http\Controllers\LostWax\RackMonitorController::class, 'index'])->name('rack-monitor.index');

            // Layer Control Report Generator & Daftar Produk Siap Oven (Admin only)
            Route::middleware(['role:admin'])->group(function () {
                Route::get('/layer-control-reports', [\App\Http\Controllers\LostWax\LayerControlReportController::class, 'index'])->name('layer-control-reports.index');
                Route::post('/layer-control-reports/preview', [\App\Http\Controllers\LostWax\LayerControlReportController::class, 'preview'])->name('layer-control-reports.preview');
                Route::post('/layer-control-reports/confirm', [\App\Http\Controllers\LostWax\LayerControlReportController::class, 'confirm'])->name('layer-control-reports.confirm');
                Route::get('/layer-control-reports/{report}', [\App\Http\Controllers\LostWax\LayerControlReportController::class, 'show'])->name('layer-control-reports.show');
                Route::get('/layer-control-reports/{report}/print', [\App\Http\Controllers\LostWax\LayerControlReportController::class, 'print'])->name('layer-control-reports.print');

                // Daftar Produk Siap Oven (Phase 2 & 3)
                Route::get('/oven-batches', [\App\Http\Controllers\LostWax\OvenBatchController::class, 'index'])->name('oven-batches.index');
                Route::post('/oven-batches/preview', [\App\Http\Controllers\LostWax\OvenBatchController::class, 'preview'])->name('oven-batches.preview');
                Route::post('/oven-batches/confirm', [\App\Http\Controllers\LostWax\OvenBatchController::class, 'confirm'])->name('oven-batches.confirm');
                Route::get('/oven-batches/{batch}', [\App\Http\Controllers\LostWax\OvenBatchController::class, 'show'])->name('oven-batches.show');
                Route::get('/oven-batches/{batch}/print', [\App\Http\Controllers\LostWax\OvenBatchController::class, 'print'])->name('oven-batches.print');
            });

            // Antrean & Dokumen Barang Siap Oven
            Route::get('/reports/ready-for-oven', [\App\Http\Controllers\LostWax\ReadyForOvenController::class, 'index'])->name('reports.ready-for-oven.index');
            Route::get('/reports/ready-for-oven/print', [\App\Http\Controllers\LostWax\ReadyForOvenController::class, 'print'])->name('reports.ready-for-oven.print');

            // Antrean & Dokumen Barang Siap Cor (Phase 3)
            Route::get('/reports/ready-for-casting', [\App\Http\Controllers\LostWax\ReadyForCastingController::class, 'index'])->name('reports.ready-for-casting.index');
            Route::get('/reports/ready-for-casting/print', [\App\Http\Controllers\LostWax\ReadyForCastingController::class, 'print'])->name('reports.ready-for-casting.print');
        });

        // Lost Wax Quality & Production Reports (Execution & Auditor access)
        Route::middleware(['permission:access_execution|access_auditor_visibility'])->group(function () {
            // Quality Control - Rekap Kerusakan
            Route::get('/quality/defects', [\App\Http\Controllers\LostWax\DefectReportController::class, 'index'])->name('quality.defects.index');
            Route::get('/quality/defects/export/excel', [\App\Http\Controllers\LostWax\DefectReportController::class, 'exportExcel'])->name('quality.defects.export.excel');
            Route::get('/quality/defects/export/pdf', [\App\Http\Controllers\LostWax\DefectReportController::class, 'exportPdf'])->name('quality.defects.export.pdf');

            // Production Report - Report Produksi Lost Wax
            Route::get('/report/production', [\App\Http\Controllers\LostWax\ProductionReportController::class, 'index'])->name('report.production.index');
            Route::get('/report/production/export/excel', [\App\Http\Controllers\LostWax\ProductionReportController::class, 'exportExcel'])->name('report.production.export.excel');
            Route::get('/report/production/export/pdf', [\App\Http\Controllers\LostWax\ProductionReportController::class, 'exportPdf'])->name('report.production.export.pdf');
        });

        // Input Hasil Cor & Transaksi Heat (Phase 4) - accessible by planning and execution roles (admin, ppic, spv, admin_qc_fitting)
        Route::middleware(['permission:access_planning|access_execution'])->group(function () {
            Route::get('/casting-results', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'index'])->name('casting-results.index');
            Route::get('/casting-results/create', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'create'])->name('casting-results.create');
            Route::get('/casting-results/mobile', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'mobileCreate'])->name('casting-results.mobile');
            Route::get('/casting-results/lookup-tree', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'lookupTree'])->name('casting-results.lookup-tree');
            Route::post('/casting-results', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'store'])->name('casting-results.store');
            Route::get('/casting-results/daily-report', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'dailyReport'])->name('casting-results.daily-report');
            Route::get('/casting-results/{castingResult}', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'show'])->name('casting-results.show');
            Route::get('/casting-results/{castingResult}/print', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'print'])->name('casting-results.print');
            Route::get('/casting-results/{castingResult}/print-thermal', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'printThermal'])->name('casting-results.print-thermal');
            Route::post('/casting-results/{castingResult}/print-thermal', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'queueThermalPrint'])->name('casting-results.queue-thermal');
            Route::post('/casting-results/{castingResult}/cancel', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'cancel'])->name('casting-results.cancel');

            // Kitir Produksi Fitting (A4 Landscape) & Penerbitan Tanpa Cetak
            Route::post('/casting-results/{castingResult}/kitir-issue-all', [\App\Http\Controllers\LostWax\LostWaxKitirController::class, 'issueAll'])->name('casting-results.kitir.issue-all');
            Route::post('/casting-results/{castingResult}/kitir-issue/{code}', [\App\Http\Controllers\LostWax\LostWaxKitirController::class, 'issue'])->where('code', '.*')->name('casting-results.kitir.issue');
            Route::get('/casting-results/{castingResult}/kitir-all', [\App\Http\Controllers\LostWax\LostWaxKitirController::class, 'printAll'])->name('casting-results.kitir.all');
            Route::get('/casting-results/{castingResult}/kitir/{code}', [\App\Http\Controllers\LostWax\LostWaxKitirController::class, 'print'])->where('code', '.*')->name('casting-results.kitir.print');
        });

        // Casting Result Correction Workspace (Phase 1.7B.1 - 1.7B.2) - strictly protected by dedicated permission
        Route::middleware(['permission:'.\App\Services\LostWax\LostWaxCastingResultService::PERMISSION_CORRECT_CASTING_RESULT])->group(function () {
            Route::get('/casting-results/{castingResult}/correction-workspace', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'correctionWorkspace'])
                ->name('casting-results.correction-workspace');
            Route::post('/casting-results/{castingResult}/append-trees', [\App\Http\Controllers\LostWax\LostWaxCastingResultController::class, 'appendTrees'])
                ->name('casting-results.append-trees');
        });

        // Production Status (Lost Wax Read Model) - accessible with execution or production visibility
        Route::middleware(['permission:access_execution|access_production_visibility|access_auditor_visibility'])->group(function () {
            Route::get('/production-status', [ProductionStatusController::class, 'index'])->name('production-status');
            Route::get('/production-status/filter-options', [ProductionStatusController::class, 'filterOptions'])->name('production-status.filter-options');
            Route::get('/production-status/trees', [ProductionStatusController::class, 'trees'])->name('production-status.trees');
            Route::get('/production-status/export', [ProductionStatusController::class, 'exportXlsx'])->name('production-status.export');
        });

        // Accounting Report Routes (Lost Wax Horizontal Production Tracking)
        Route::prefix('report/accounting')->name('report.accounting.')->middleware(['permission:access_planning|access_execution|access_production_visibility|access_auditor_visibility'])->group(function () {
            Route::get('/', [\App\Http\Controllers\LostWax\LostWaxAccountingReportController::class, 'index'])->name('index');
            Route::get('/export/excel', [\App\Http\Controllers\LostWax\LostWaxAccountingReportController::class, 'exportExcel'])->name('export.excel');
            Route::get('/export/pdf', [\App\Http\Controllers\LostWax\LostWaxAccountingReportController::class, 'exportPdf'])->name('export.pdf');
        });
    });

    // Sand Casting Routes
    Route::prefix('sand-casting')->name('sand-casting.')->group(function () {
        Route::get('/', function () {
            if (auth()->user()->can('access_planning')) {
                return redirect()->route('sand-casting.casting-orders.plans');
            }

            return redirect()->route('kanban.index', 'rencana_cor');
        });

        // Group with permission:access_planning
        Route::middleware(['permission:access_planning'])->group(function () {
            // Casting Orders (Perintah Cor)
            Route::get('/casting-orders/plans', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'plans'])->name('casting-orders.plans');
            Route::get('/casting-orders', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'index'])->name('casting-orders.index');
            Route::get('/casting-orders/create', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'create'])->name('casting-orders.create');
            Route::post('/casting-orders', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'store'])->name('casting-orders.store');
            Route::get('/casting-orders/{castingOrder}', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'show'])->name('casting-orders.show');
            Route::get('/casting-orders/{castingOrder}/edit', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'edit'])->name('casting-orders.edit');
            Route::put('/casting-orders/{castingOrder}', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'update'])->name('casting-orders.update');
            Route::post('/casting-orders/{castingOrder}/status', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'updateStatus'])->name('casting-orders.update-status');
            Route::get('/casting-orders/{castingOrder}/print', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'print'])->name('casting-orders.print');
            Route::delete('/casting-orders/{castingOrder}', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'destroy'])->name('casting-orders.destroy');
            Route::post('/casting-orders/{castingOrder}/lines', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'storeLine'])->name('casting-orders.lines.store');
            Route::delete('/casting-orders/{castingOrder}/lines/{line}', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'destroyLine'])->name('casting-orders.lines.destroy');
            Route::get('/casting-orders/{castingOrder}/search-plans', [\App\Http\Controllers\SandCasting\CastingOrderController::class, 'searchPlans'])->name('casting-orders.search-plans');

            // Casting Results (Hasil Cor / Heat) - Standalone & Pool-oriented
            Route::get('/casting-results', [\App\Http\Controllers\SandCasting\CastingResultController::class, 'index'])->name('casting-results.index');
            Route::get('/casting-results/create', [\App\Http\Controllers\SandCasting\CastingResultController::class, 'create'])->name('casting-results.create');
            Route::post('/casting-results', [\App\Http\Controllers\SandCasting\CastingResultController::class, 'store'])->name('casting-results.store');
            Route::get('/casting-results/{castingResult}', [\App\Http\Controllers\SandCasting\CastingResultController::class, 'show'])->name('casting-results.show');
            Route::get('/casting-results/{castingResult}/edit', [\App\Http\Controllers\SandCasting\CastingResultController::class, 'edit'])->name('casting-results.edit');
            Route::put('/casting-results/{castingResult}', [\App\Http\Controllers\SandCasting\CastingResultController::class, 'update'])->name('casting-results.update');
            Route::get('/casting-results/{castingResult}/lines/{line}/kitir', [\App\Http\Controllers\SandCasting\CastingResultController::class, 'kitir'])->name('casting-results.kitir');

            // Backward compatibility shortcut: redirect /casting-orders/{castingOrder}/results/create to pool create with filter
            Route::get('/casting-orders/{castingOrder}/results/create', function (\App\Models\SandCastingCastingOrder $castingOrder) {
                return redirect()->route('sand-casting.casting-results.create', ['casting_order_id' => $castingOrder->id]);
            });
        });

        // Operational Kanban Routes (Sand Casting Floor)
        Route::prefix('kanban')->name('kanban.')->middleware(['permission:access_execution|access_production_visibility|access_all_sand_casting_kanban|access_auditor_visibility'])->group(function () {
            Route::get('/', [\App\Http\Controllers\SandCasting\ProductionFloorKanbanController::class, 'index'])->name('index');
            Route::post('/stage/{stage}/reorder', [\App\Http\Controllers\SandCasting\ProductionFloorKanbanController::class, 'reorder'])->name('reorder');
            Route::get('/stage/{stage}/print', [\App\Http\Controllers\SandCasting\ProductionFloorKanbanController::class, 'print'])->name('print');
            Route::get('/{stage}/print', [\App\Http\Controllers\SandCasting\ProductionFloorKanbanController::class, 'print']);
            Route::get('/stage/{stage}/export/excel', [\App\Http\Controllers\SandCasting\ProductionFloorKanbanController::class, 'exportExcel'])->name('export.excel');
            Route::get('/{stage}/export/excel', [\App\Http\Controllers\SandCasting\ProductionFloorKanbanController::class, 'exportExcel']);
            Route::get('/stage/{stage}', [\App\Http\Controllers\SandCasting\ProductionFloorKanbanController::class, 'show'])->name('stage');
            Route::get('/{stage}', [\App\Http\Controllers\SandCasting\ProductionFloorKanbanController::class, 'show'])->name('show');
        });

        // Production Floor Scanner API Endpoints (Sand Casting)
        Route::prefix('scan')->name('scan.')->middleware(['permission:access_execution'])->group(function () {
            Route::get('/', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'index'])->name('index');
            Route::get('/netto', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'scanNetto'])->name('netto');
            Route::get('/stage/{stage}', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'scanStage'])->name('stage');
            Route::get('/ktr/{travelerNumber}', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'lookupKtr'])->name('ktr');
            Route::get('/heat/{heatNumber}', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'lookupHeat'])->name('heat');
            Route::post('/{stage}/execute', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'execute'])->name('execute');
        });

        // Defect Recording Routes (Admin PPIC)
        Route::prefix('defects')->name('defects.')->group(function () {
            Route::get('/', [\App\Http\Controllers\SandCasting\DefectRecordingController::class, 'index'])->name('index');
            Route::get('/mobile', [\App\Http\Controllers\SandCasting\DefectRecordingController::class, 'mobile'])->name('mobile');
            Route::get('/lookup-ktr/{travelerNumber}', [\App\Http\Controllers\SandCasting\DefectRecordingController::class, 'lookupKtr'])->name('lookup-ktr');
            Route::post('/{execution}/mobile-submit', [\App\Http\Controllers\SandCasting\DefectRecordingController::class, 'submitMobile'])->name('mobile-submit');
            Route::post('/{execution}/record', [\App\Http\Controllers\SandCasting\DefectRecordingController::class, 'record'])->name('record');
            Route::post('/{execution}/add', [\App\Http\Controllers\SandCasting\DefectRecordingController::class, 'add'])->name('add');
            Route::post('/{execution}/adjust', [\App\Http\Controllers\SandCasting\DefectRecordingController::class, 'adjust'])->name('adjust');
        });

        // QC Defect Verification Routes (Admin QC)
        Route::prefix('qc-defects')->name('qc-defects.')->group(function () {
            Route::get('/', [\App\Http\Controllers\SandCasting\QcDefectVerificationController::class, 'index'])->name('index');
            Route::get('/mobile', [\App\Http\Controllers\SandCasting\QcDefectVerificationController::class, 'mobile'])->name('mobile');
            Route::get('/mobile/feed', [\App\Http\Controllers\SandCasting\QcDefectVerificationController::class, 'mobileFeed'])->name('mobile-feed');
            Route::get('/lookup-ktr/{travelerNumber}', [\App\Http\Controllers\SandCasting\QcDefectVerificationController::class, 'lookupKtr'])->name('lookup-ktr');
            Route::post('/{execution}/mobile-save-draft', [\App\Http\Controllers\SandCasting\QcDefectVerificationController::class, 'mobileSaveDraft'])->name('mobile-save-draft');
            Route::post('/{execution}/mobile-verify', [\App\Http\Controllers\SandCasting\QcDefectVerificationController::class, 'mobileVerify'])->name('mobile-verify');
            Route::post('/{execution}/verify', [\App\Http\Controllers\SandCasting\QcDefectVerificationController::class, 'verify'])->name('verify');
            Route::post('/{execution}/save-draft', [\App\Http\Controllers\SandCasting\QcDefectVerificationController::class, 'saveDraft'])->name('save-draft');
        });

        // Production Report Routes (Sand Casting)
        Route::prefix('report/production')->name('report.production.')->middleware(['permission:access_planning|access_execution|access_auditor_visibility'])->group(function () {
            Route::get('/', [\App\Http\Controllers\SandCasting\ProductionReportController::class, 'index'])->name('index');
            Route::get('/export/excel', [\App\Http\Controllers\SandCasting\ProductionReportController::class, 'exportExcel'])->name('export.excel');
            Route::get('/export/pdf', [\App\Http\Controllers\SandCasting\ProductionReportController::class, 'exportPdf'])->name('export.pdf');
        });

        // Accounting Report Routes (Sand Casting)
        Route::prefix('report/accounting')->name('report.accounting.')->middleware(['permission:access_planning|access_execution|access_production_visibility|access_auditor_visibility'])->group(function () {
            Route::get('/', [\App\Http\Controllers\SandCasting\SandCastingAccountingReportController::class, 'index'])->name('index');
            Route::get('/export/excel', [\App\Http\Controllers\SandCasting\SandCastingAccountingReportController::class, 'exportExcel'])->name('export.excel');
            Route::get('/export/pdf', [\App\Http\Controllers\SandCasting\SandCastingAccountingReportController::class, 'exportPdf'])->name('export.pdf');
        });

        // QC Defect Detail Report Routes (Sand Casting)
        Route::prefix('report/qc-defects')->name('report.qc-defects.')->middleware(['permission:access_planning|access_execution|access_auditor_visibility'])->group(function () {
            Route::get('/', [\App\Http\Controllers\SandCasting\QcDefectReportController::class, 'index'])->name('index');
            Route::get('/export/excel', [\App\Http\Controllers\SandCasting\QcDefectReportController::class, 'exportExcel'])->name('export.excel');
            Route::get('/export/pdf', [\App\Http\Controllers\SandCasting\QcDefectReportController::class, 'exportPdf'])->name('export.pdf');
        });

        // Crate Control Report Routes (Sand Casting V1)
        Route::prefix('report/pengendalian-peti')->name('report.pengendalian-peti.')->group(function () {
            Route::middleware(['permission:access_planning|access_execution|access_production_visibility|access_auditor_visibility|access_crate_control_report_view'])->group(function () {
                Route::get('/', [\App\Http\Controllers\SandCasting\CrateControlReportController::class, 'index'])->name('index');
                Route::get('/{planGroup}/setup', [\App\Http\Controllers\SandCasting\CrateControlReportController::class, 'setup'])->name('setup');
                Route::get('/{planGroup}/report', [\App\Http\Controllers\SandCasting\CrateControlReportController::class, 'report'])->name('report');
                Route::get('/{planGroup}/report/export/pdf', [\App\Http\Controllers\SandCasting\CrateControlReportController::class, 'exportPdf'])->name('export.pdf');
                Route::get('/{planGroup}/report/export/excel', [\App\Http\Controllers\SandCasting\CrateControlReportController::class, 'exportExcel'])->name('export.excel');
            });

            Route::middleware(['permission:access_planning|access_execution'])->group(function () {
                Route::post('/{planGroup}/setup', [\App\Http\Controllers\SandCasting\CrateControlReportController::class, 'saveSetup'])->name('save');
            });
        });

        // Production Status (Sand Casting Read Model)
        Route::middleware(['permission:access_planning|access_production_visibility|access_auditor_visibility'])->group(function () {
            Route::get('/production-status', [\App\Http\Controllers\SandCasting\ProductionStatusController::class, 'index'])->name('production-status.index');
            Route::get('/production-status/filter-options', [\App\Http\Controllers\SandCasting\ProductionStatusController::class, 'filterOptions'])->name('production-status.filter-options');
            Route::get('/production-status/export', [\App\Http\Controllers\SandCasting\ProductionStatusController::class, 'exportXlsx'])->name('production-status.export');
            Route::get('/production-status/details', [\App\Http\Controllers\SandCasting\ProductionStatusController::class, 'details'])->name('production-status.details');
        });

        // Sand Casting Dashboard (Phase 1 Backend Foundation)
        Route::middleware(['permission:access_planning|access_execution|access_auditor_visibility'])->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\SandCasting\SandCastingDashboardController::class, 'index'])->name('dashboard');
            Route::get('/dashboard/data', [\App\Http\Controllers\SandCasting\SandCastingDashboardController::class, 'data'])->name('dashboard.data');
        });
    });

    // Fitting Production Routes (Bounded Context — Authorization strictly via FittingStageAuthorizationService)
    Route::prefix('fitting')->name('fitting.')->group(function () {
        // Fitting Management Dashboard (Zone 1: Executive Overview Today)
        Route::get('/dashboard', [\App\Http\Controllers\Fitting\FittingDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/data', [\App\Http\Controllers\Fitting\FittingDashboardController::class, 'data'])->name('dashboard.data');

        Route::prefix('transfers')->name('transfers.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fitting\FittingTransferController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Fitting\FittingTransferController::class, 'store'])->name('store');
            Route::post('/items/{fittingItem}/cancel', [\App\Http\Controllers\Fitting\FittingTransferController::class, 'cancelItem'])->name('items.cancel');
            Route::post('/kitirs/{kitir}/not-continued', [\App\Http\Controllers\Fitting\FittingTransferController::class, 'markNotContinued'])->name('kitirs.not-continued');
            Route::post('/decisions/{decision}/reopen', [\App\Http\Controllers\Fitting\FittingTransferController::class, 'reopenDecision'])->name('decisions.reopen');
        });

        // Fitting Operational Kanban Floor (Phase 3)
        Route::prefix('kanban')->name('kanban.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fitting\FittingKanbanController::class, 'index'])->name('index');
            Route::post('/stage/{stage}/reorder', [\App\Http\Controllers\Fitting\FittingKanbanController::class, 'reorder'])->name('reorder');
            Route::get('/stage/{stage}/print', [\App\Http\Controllers\Fitting\FittingKanbanController::class, 'print'])->name('print');
            Route::get('/stage/{stage}/export/excel', [\App\Http\Controllers\Fitting\FittingKanbanController::class, 'exportExcel'])->name('export.excel');
            Route::get('/stage/{stage}', [\App\Http\Controllers\Fitting\FittingKanbanController::class, 'show'])->name('stage');
            Route::get('/{stage}/print', [\App\Http\Controllers\Fitting\FittingKanbanController::class, 'print']);
            Route::get('/{stage}/export/excel', [\App\Http\Controllers\Fitting\FittingKanbanController::class, 'exportExcel']);
            Route::get('/{stage}', [\App\Http\Controllers\Fitting\FittingKanbanController::class, 'show'])->name('show');
        });

        // Fitting Production Floor Scanner (Phase 3)
        Route::prefix('scan')->name('scan.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fitting\FittingScanController::class, 'index'])->name('index');
            Route::get('/stage/{stage}', [\App\Http\Controllers\Fitting\FittingScanController::class, 'scanStage'])->name('stage');
            Route::get('/pfktr/{travelerNumber}', [\App\Http\Controllers\Fitting\FittingScanController::class, 'lookupPfktr'])->where('travelerNumber', '.*')->name('pfktr');
            Route::get('/heat/{heatNumber}', [\App\Http\Controllers\Fitting\FittingScanController::class, 'lookupHeat'])->where('heatNumber', '.*')->name('heat');
            Route::post('/{stage}/execute', [\App\Http\Controllers\Fitting\FittingScanController::class, 'execute'])->name('execute');
        });

        // Fitting Defect Recording Routes (Phase 4 — Admin PPIC Fitting + System Admin)
        Route::prefix('defects')->name('defects.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fitting\FittingDefectController::class, 'index'])->name('index');
            Route::post('/{execution}/record', [\App\Http\Controllers\Fitting\FittingDefectController::class, 'record'])->name('record');
            Route::post('/{execution}/adjust', [\App\Http\Controllers\Fitting\FittingDefectController::class, 'adjust'])->name('adjust');
        });

        // Fitting QC Defect Verification Routes (Phase 4 & 4.1 — Admin QC Fitting + System Admin)
        Route::prefix('qc-defects')->name('qc-defects.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'index'])->name('index');
            Route::get('/mobile', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'mobile'])->name('mobile');
            Route::get('/mobile/feed', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'mobileFeed'])->name('mobile-feed');
            Route::get('/lookup-ktr/{travelerNumber}', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'lookupKtr'])->name('lookup-ktr');
            Route::post('/{execution}/save-draft', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'saveDraft'])->name('save-draft');
            Route::post('/{execution}/verify', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'verify'])->name('verify');
            Route::post('/{execution}/mobile-save-draft', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'mobileSaveDraft'])->name('mobile-save-draft');
            Route::post('/{execution}/mobile-verify', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'mobileVerify'])->name('mobile-verify');
            Route::post('/{execution}/reopen', [\App\Http\Controllers\Fitting\FittingQcDefectController::class, 'reopen'])->name('reopen');
        });

        // Fitting Legacy Stock Registration (Phase 2 — Admin PPIC Fitting + System Admin)
        Route::prefix('legacy-stock')->name('legacy-stock.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'create'])->name('create');
            Route::get('/search-plans', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'searchPlans'])->name('search-plans');
            Route::get('/search-heat', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'searchHeat'])->name('search-heat');
            Route::post('/', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'store'])->name('store');
            Route::get('/{legacyStock}', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'show'])->name('show');
            Route::post('/{legacyStock}/cancel', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'cancel'])->name('cancel');
            Route::get('/{legacyStock}/print', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'print'])->name('print');
            Route::get('/{legacyStock}/print-sticker', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'printSticker'])->name('print-sticker');
            Route::post('/{legacyStock}/print-thermal', [\App\Http\Controllers\Fitting\FittingLegacyStockController::class, 'queueThermalPrint'])->name('print-thermal');
        });

        // Fitting Production Status (Phase 5)
        Route::prefix('production-status')->name('production-status.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Fitting\FittingProductionStatusController::class, 'index'])->name('index');
            Route::get('/export', [\App\Http\Controllers\Fitting\FittingProductionStatusController::class, 'exportXlsx'])->name('export');
            Route::get('/details', [\App\Http\Controllers\Fitting\FittingProductionStatusController::class, 'details'])->name('details');
            Route::get('/{plan}/details', [\App\Http\Controllers\Fitting\FittingProductionStatusController::class, 'details'])->name('plan-details');
        });

        // Fitting Production Reports
        Route::prefix('report')->name('report.')->group(function () {
            Route::prefix('production')->name('production.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Fitting\FittingProductionReportController::class, 'index'])->name('index');
                Route::get('/data', [\App\Http\Controllers\Fitting\FittingProductionReportController::class, 'data'])->name('data');
                Route::get('/export/excel', [\App\Http\Controllers\Fitting\FittingProductionReportController::class, 'exportExcel'])->name('export.excel');
                Route::get('/export/pdf', [\App\Http\Controllers\Fitting\FittingProductionReportController::class, 'exportPdf'])->name('export.pdf');
                Route::get('/print', [\App\Http\Controllers\Fitting\FittingProductionReportController::class, 'exportPdf'])->name('print');
            });
            Route::prefix('qc-defects')->name('qc-defects.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Fitting\FittingQcDefectReportController::class, 'index'])->name('index');
                Route::get('/data', [\App\Http\Controllers\Fitting\FittingQcDefectReportController::class, 'data'])->name('data');
                Route::get('/export/excel', [\App\Http\Controllers\Fitting\FittingQcDefectReportController::class, 'exportExcel'])->name('export.excel');
                Route::get('/export/pdf', [\App\Http\Controllers\Fitting\FittingQcDefectReportController::class, 'exportPdf'])->name('export.pdf');
                Route::get('/print', [\App\Http\Controllers\Fitting\FittingQcDefectReportController::class, 'exportPdf'])->name('print');
            });
        });
    });

    // Generic Scanner Endpoints (Direct alias)
    Route::prefix('scan')->name('scan.')->middleware(['permission:access_execution'])->group(function () {
        Route::get('/ktr/{travelerNumber}', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'lookupKtr']);
        Route::get('/heat/{heatNumber}', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'lookupHeat']);
        Route::post('/{stage}/execute', [\App\Http\Controllers\SandCasting\ProductionFloorScanController::class, 'execute']);
    });
});

Route::get('/debug-session', function () {
    return [
        'id' => session()->getId(),
        'all' => session()->all(),
        'auth' => auth()->check(),
        'user' => auth()->user(),
    ];
});
