<?php

namespace App\Http\Controllers;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\DashboardMetricsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        CompanyContext $companyContext,
        DashboardMetricsService $dashboardMetricsService,
    ): View {
        $company = $companyContext->company();
        $dashboard = $company !== null
            ? $dashboardMetricsService->forUser($request->user(), $company)
            : null;

        return view('dashboard.index', [
            'activeCompany' => $company,
            'isImpersonating' => $companyContext->isImpersonating(),
            'dashboard' => $dashboard,
        ]);
    }
}
