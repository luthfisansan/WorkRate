<?php

namespace App\Domain\Dss\Http\Controllers;

use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Dss\Services\SawPeriodService;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Services\CompanyContext;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DssRankingController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly SawPeriodService $sawPeriodService,
    ) {}

    public function index(Request $request): View
    {
        $periods = AssessmentPeriod::query()
            ->with('template.position:id,name')
            ->orderByDesc('start_date')
            ->orderBy('template_id')
            ->get();

        $selectedPeriodId = $request->integer('period_id');
        /** @var AssessmentPeriod|null $selectedPeriod */
        $selectedPeriod = $selectedPeriodId > 0
            ? $periods->firstWhere('id', $selectedPeriodId)
            : ($periods->firstWhere('status.value', 'open') ?? $periods->first());

        $departmentId = $request->integer('department_id') ?: null;
        $positionId = $request->integer('position_id') ?: null;

        $rankingData = $selectedPeriod !== null
            ? $this->sawPeriodService->rankingsForPeriod($selectedPeriod, $departmentId, $positionId)
            : ['rows' => [], 'latest_run' => null, 'warnings' => []];

        $departments = Department::query()->orderBy('name')->get(['id', 'name']);
        $positions = Position::query()->orderBy('name')->get(['id', 'name']);

        return view('dss.rankings.index', [
            'periods' => $periods,
            'selectedPeriod' => $selectedPeriod,
            'rows' => $rankingData['rows'],
            'latestRun' => $rankingData['latest_run'],
            'warnings' => $rankingData['warnings'],
            'departments' => $departments,
            'positions' => $positions,
            'departmentFilter' => $departmentId,
            'positionFilter' => $positionId,
            'timezone' => $this->companyContext->company()?->timezone ?? 'Asia/Jakarta',
        ]);
    }

    public function calculate(Request $request, AssessmentPeriod $assessmentPeriod): RedirectResponse
    {
        try {
            $result = $this->sawPeriodService->calculatePeriod($assessmentPeriod, $request->user());
        } catch (DomainException $exception) {
            return redirect()
                ->route('dss.rankings.index', ['period_id' => $assessmentPeriod->id])
                ->withErrors(['saw' => $exception->getMessage()]);
        }

        return redirect()
            ->route('dss.rankings.index', ['period_id' => $assessmentPeriod->id])
            ->with('status', "Perhitungan SAW periode \"{$assessmentPeriod->period_name}\" selesai untuk {$result['updated_count']} karyawan (Run #{$result['run']->id}).");
    }
}
