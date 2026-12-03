<?php

namespace App\Domain\Reporting\Http\Controllers;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\DashboardMetricsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardChartController extends Controller
{
    public function __invoke(
        Request $request,
        CompanyContext $companyContext,
        DashboardMetricsService $dashboardMetricsService,
    ): JsonResponse {
        $company = $companyContext->company();

        abort_if($company === null, 403, 'Perusahaan aktif belum ditetapkan.');

        $metrics = $dashboardMetricsService->forUser($request->user(), $company);

        if (! $metrics['has_any_access']) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses data grafik dashboard.');
        }

        return response()->json([
            'company_id' => $company->id,
            'period_label' => $metrics['period_label'],
            'scopes' => $metrics['scopes'],
            'charts' => $metrics['charts'],
        ]);
    }
}
