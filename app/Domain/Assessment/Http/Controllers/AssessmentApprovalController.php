<?php

namespace App\Domain\Assessment\Http\Controllers;

use App\Domain\Assessment\Enums\AssessmentApprovalDecision;
use App\Domain\Assessment\Http\Requests\DecideAssessmentApprovalRequest;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Services\AssessmentApprovalService;
use App\Domain\Organization\Services\CompanyContext;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AssessmentApprovalController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly AssessmentApprovalService $approvalService,
    ) {}

    public function show(EmployeeAssessment $assessment): View
    {
        Gate::authorize('approve', $assessment);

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
        ]);

        return view('assessment.assessments.approve', [
            'assessment' => $assessment,
            'timezone' => $this->companyContext->company()?->timezone ?? 'Asia/Jakarta',
        ]);
    }

    public function decide(DecideAssessmentApprovalRequest $request, EmployeeAssessment $assessment): RedirectResponse
    {
        $validated = $request->validated();
        $decision = AssessmentApprovalDecision::from($validated['decision']);

        try {
            $this->approvalService->decide(
                assessment: $assessment,
                decision: $decision,
                notes: $validated['notes'] ?? null,
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['approval' => $exception->getMessage()]);
        }

        $label = $decision === AssessmentApprovalDecision::Approved
            ? 'disetujui'
            : 'ditolak dan dikembalikan ke tahap evaluasi';

        return redirect()
            ->route('assessments.index', ['period_id' => $assessment->period_id])
            ->with('status', "Penilaian {$assessment->employee->name} berhasil {$label}.");
    }
}
