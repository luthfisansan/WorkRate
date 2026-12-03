<?php

namespace App\Domain\Assessment\Http\Controllers;

use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Http\Requests\StoreAssessmentFeedbackRequest;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Services\AssessmentCollaborationService;
use App\Domain\Assessment\Services\AssessmentStatusService;
use App\Domain\Assessment\Services\AssessmentWorkflowService;
use App\Domain\Organization\Services\CompanyContext;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AssessmentController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly AssessmentWorkflowService $workflowService,
        private readonly AssessmentStatusService $statusService,
        private readonly AssessmentCollaborationService $collaborationService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', EmployeeAssessment::class);

        $user = $request->user();
        $actorEmployee = $user->employeeInActiveCompany();
        $periodFilter = $request->integer('period_id');
        $statusFilter = $request->string('status')->value();
        $search = trim($request->string('search')->value());

        $canSeeAll = $user->can('assessments.view_all')
            || $user->can('assessments.evaluate')
            || $user->can('assessments.approve')
            || $user->can('assessments.lock');

        $isSupervisorOnly = ! $canSeeAll && $actorEmployee !== null && $actorEmployee->directSubordinatesAt()->isNotEmpty();

        $assessments = EmployeeAssessment::query()
            ->with([
                'employee.department:id,name',
                'employee.position:id,name',
                'employee.supervisorAssignments:id,employee_id,supervisor_id,effective_from,effective_until',
                'period.template:id,name,version',
                'details:id,assessment_id,raw_value',
                'evaluations:id,assessment_id,evaluator_id',
            ])
            ->when(! $canSeeAll && ! $isSupervisorOnly, function ($query) use ($actorEmployee): void {
                if ($actorEmployee === null) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                // Karyawan biasa hanya melihat hasil miliknya yang sudah approved/locked (atau status >= calculated untuk menulis umpan balik)
                $query->where('employee_id', $actorEmployee->id)
                    ->whereIn('status', [
                        AssessmentStatus::Calculated->value,
                        AssessmentStatus::InApproval->value,
                        AssessmentStatus::Approved->value,
                        AssessmentStatus::Locked->value,
                    ]);
            })
            ->when($isSupervisorOnly && $actorEmployee !== null, function ($query) use ($actorEmployee): void {
                $subordinateIds = $actorEmployee->directSubordinatesAt()->pluck('id')->all();
                $query->whereIn('employee_id', $subordinateIds === [] ? [-1] : $subordinateIds);
            })
            ->when($periodFilter > 0, fn ($q) => $q->where('period_id', $periodFilter))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('employee', fn ($eq) => $eq->where('name', 'ilike', "%{$search}%")->orWhere('employee_number', 'ilike', "%{$search}%"));
            })
            ->orderByDesc('period_id')
            ->orderBy('employee_id')
            ->paginate(20)
            ->withQueryString();

        $periods = AssessmentPeriod::query()
            ->with('template.position:id,name')
            ->orderByDesc('start_date')
            ->get();

        return view('assessment.assessments.index', [
            'assessments' => $assessments,
            'periods' => $periods,
            'statusOptions' => AssessmentStatus::options(),
            'periodFilter' => $periodFilter,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'canSeeAll' => $canSeeAll || $isSupervisorOnly,
            'actorEmployee' => $actorEmployee,
        ]);
    }

    public function show(EmployeeAssessment $assessment): View
    {
        Gate::authorize('view', $assessment);

        $assessment->load([
            'employee.department:id,name',
            'employee.position:id,name',
            'period.template.position:id,name',
            'details.indicator.category:id,name,weight',
            'evaluations.evaluator:id,name',
            'evaluations.scaleValue',
            'evidences.uploader:id,name',
            'feedbacks.submitter:id,name',
            'approvals.approver:id,name',
            'calculationRuns.actor:id,name',
            'scoreSnapshot.locker:id,name',
        ]);

        return view('assessment.assessments.show', [
            'assessment' => $assessment,
            'timezone' => $this->companyContext->company()?->timezone ?? 'Asia/Jakarta',
        ]);
    }

    public function openPeriod(Request $request, AssessmentPeriod $assessmentPeriod): RedirectResponse
    {
        Gate::authorize('update', $assessmentPeriod);

        try {
            $created = $this->workflowService->openPeriod($assessmentPeriod, $request->user());
        } catch (DomainException $exception) {
            return back()->withErrors(['assessment' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessments.index', ['period_id' => $assessmentPeriod->id])
            ->with('status', "Periode \"{$assessmentPeriod->period_name}\" dibuka. {$created} penilaian karyawan dibuat.");
    }

    public function transitionStatus(Request $request, EmployeeAssessment $assessment): RedirectResponse
    {
        $nextStatus = AssessmentStatus::from((string) $request->validate([
            'status' => ['required', 'string'],
        ])['status']);

        if (in_array($nextStatus, [AssessmentStatus::Calculated, AssessmentStatus::InApproval, AssessmentStatus::InEvaluation], true)) {
            Gate::authorize('evaluate', $assessment);
        } elseif ($nextStatus === AssessmentStatus::Locked) {
            Gate::authorize('lock', $assessment);
        } else {
            abort(403);
        }

        try {
            if ($nextStatus === AssessmentStatus::Locked) {
                $this->workflowService->lockAssessment($assessment, $request->user());
            } else {
                $this->statusService->transition($assessment, $nextStatus, $request->user());
            }
        } catch (DomainException $exception) {
            return back()->withErrors(['assessment' => $exception->getMessage()]);
        }

        return back()->with('status', "Status penilaian berhasil diubah menjadi \"{$nextStatus->label()}\".");
    }

    public function submitFeedback(StoreAssessmentFeedbackRequest $request, EmployeeAssessment $assessment): RedirectResponse
    {
        try {
            $this->collaborationService->submitFeedback(
                assessment: $assessment,
                feedbackText: $request->validated('feedback'),
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['feedback' => $exception->getMessage()]);
        }

        return back()->with('status', 'Umpan balik karyawan berhasil dikirim.');
    }
}
