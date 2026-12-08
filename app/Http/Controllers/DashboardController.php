<?php

namespace App\Http\Controllers;

use App\Services\ExecutiveDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected ExecutiveDashboardService $executiveDashboardService
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();

        if ($user && $user->hasRole('sales')) {
            return redirect()->route('sand-casting.production-status.index');
        }

        if ($user && $user->hasRole('auditor')) {
            return redirect()->route('sand-casting.dashboard');
        }

        $dashboardData = $this->executiveDashboardService->getData($user);

        return view('dashboard', compact('dashboardData'));
    }

    public function data(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user && ($user->hasRole('sales') || $user->hasRole('auditor'))) {
            abort(403, 'Anda tidak memiliki wewenang untuk mengakses Executive Dashboard.');
        }

        $bypassCache = $request->boolean('refresh');
        $payload = $this->executiveDashboardService->getData($user, $bypassCache);

        return response()->json($payload);
    }
}
