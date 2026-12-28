<?php

namespace App\Http\Controllers\SandCasting;

use App\Http\Controllers\Controller;
use App\Models\ProductionPlanGroup;
use App\Services\SandCasting\CrateControlReportService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrateControlReportController extends Controller
{
    public function __construct(
        private readonly CrateControlReportService $crateService
    ) {}

    /**
     * List Sand Casting Plan Groups with crate assignment completeness.
     */
    public function index(Request $request): View|JsonResponse
    {
        try {
            $filters = [
                'search' => trim((string) $request->query('search', '')),
            ];
            $groups = $this->crateService->listPlanGroups($request->user(), $filters);
            $canMutate = $this->crateService->canMutate($request->user());

            if ($request->wantsJson() || $request->ajax() || ! view()->exists('sand-casting.report.crate-control.index')) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'groups' => $groups,
                        'filters' => $filters,
                    ],
                ]);
            }

            return view('sand-casting.report.crate-control.index', compact('groups', 'filters', 'canMutate'));
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        }
    }

    /**
     * Show crate assignment setup data for a Sand Casting Plan Group.
     */
    public function setup(Request $request, ProductionPlanGroup $planGroup): View|JsonResponse
    {
        try {
            $data = $this->crateService->getSetupData($planGroup, $request->user());
            $canMutate = $this->crateService->canMutate($request->user());

            if ($request->wantsJson() || $request->ajax() || ! view()->exists('sand-casting.report.crate-control.setup')) {
                return response()->json([
                    'success' => true,
                    'data' => $data,
                ]);
            }

            return view('sand-casting.report.crate-control.setup', compact('planGroup', 'data', 'canMutate'));
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
            }
            abort(404, $e->getMessage());
        }
    }

    /**
     * Batch save crate number assignments for a Sand Casting Plan Group.
     */
    public function saveSetup(Request $request, ProductionPlanGroup $planGroup): JsonResponse|RedirectResponse
    {
        try {
            $validated = $request->validate([
                'assignments' => 'required|array|min:1',
                'assignments.*.production_code' => 'required|string|max:100',
                'assignments.*.heat_number' => 'required|string|max:60',
                'assignments.*.crate_number' => 'nullable|string|max:50',
                'assignments.*.notes' => 'nullable|string|max:500',
            ]);

            $result = $this->crateService->saveAssignments(
                $planGroup,
                $validated['assignments'],
                $request->user()
            );

            $message = "Pengaturan peti berhasil disimpan ({$result['saved_count']} disimpan, {$result['deleted_count']} dikosongkan).";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => $result,
                ]);
            }

            return redirect()
                ->route('sand-casting.report.pengendalian-peti.setup', $planGroup)
                ->with('success', $message);
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi pengaturan peti gagal.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withInput()->withErrors($e->validator);
        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Validate report filter query parameters (department & detail_mode).
     *
     * @return array{department: string, detail_mode: string}
     *
     * @throws ValidationException
     */
    protected function validateReportFilters(Request $request): array
    {
        $validated = $request->validate([
            'department' => 'nullable|string|in:netto,bubut_od,bubut_cnc,bor,qc,gudang_jadi',
            'detail_mode' => 'nullable|string|in:non_detail,detail',
        ], [
            'department.in' => 'Pilihan departemen tidak valid.',
            'detail_mode.in' => 'Pilihan mode detail tidak valid.',
        ]);

        return [
            'department' => ! empty($validated['department']) ? (string) $validated['department'] : 'gudang_jadi',
            'detail_mode' => ! empty($validated['detail_mode']) ? (string) $validated['detail_mode'] : 'non_detail',
        ];
    }

    /**
     * Show live Crate Control Report grouped by Nomor Peti for a Sand Casting Plan Group.
     */
    public function report(Request $request, ProductionPlanGroup $planGroup): View|JsonResponse
    {
        try {
            $filters = $this->validateReportFilters($request);
            $data = $this->crateService->getReportData($planGroup, $request->user(), $filters);
            $canMutate = $this->crateService->canMutate($request->user());

            if ($request->wantsJson() || $request->ajax() || ! view()->exists('sand-casting.report.crate-control.report')) {
                return response()->json([
                    'success' => true,
                    'data' => $data,
                ]);
            }

            return view('sand-casting.report.crate-control.report', compact('planGroup', 'data', 'canMutate', 'filters'));
        } catch (AuthorizationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
            }
            abort(403, $e->getMessage());
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Parameter filter tidak valid.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withErrors($e->validator);
        } catch (InvalidArgumentException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
            }
            abort(404, $e->getMessage());
        }
    }

    /**
     * Printable A4 Landscape PDF view for Crate Control Report.
     */
    public function exportPdf(Request $request, ProductionPlanGroup $planGroup): View|RedirectResponse
    {
        try {
            $filters = $this->validateReportFilters($request);
            $data = $this->crateService->getReportData($planGroup, $request->user(), $filters);

            return view('sand-casting.report.crate-control.print', compact('planGroup', 'data', 'filters'));
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (ValidationException $e) {
            return back()->withErrors($e->validator);
        } catch (InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        }
    }

    /**
     * Export 3-sheet XLSX workbook for Crate Control Report.
     */
    public function exportExcel(Request $request, ProductionPlanGroup $planGroup): StreamedResponse
    {
        try {
            $data = $this->crateService->getReportData($planGroup, $request->user());
            $spreadsheet = $this->crateService->buildExcelSpreadsheet($data);
            $safeTitle = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) $planGroup->title);
            $filename = "Pengendalian_Peti_{$safeTitle}_".date('Ymd_His').'.xlsx';

            return new StreamedResponse(function () use ($spreadsheet) {
                $writer = new Xlsx($spreadsheet);
                $writer->save('php://output');
            }, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'max-age=0',
            ]);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        }
    }
}
