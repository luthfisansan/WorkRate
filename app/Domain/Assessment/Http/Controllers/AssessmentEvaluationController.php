<?php

namespace App\Domain\Assessment\Http\Controllers;

use App\Domain\Assessment\Http\Requests\SaveAssessmentEvaluationsRequest;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Services\AssessmentEvaluationService;
use App\Domain\Organization\Services\CompanyContext;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AssessmentEvaluationController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly AssessmentEvaluationService $evaluationService,
    ) {}

    public function edit(EmployeeAssessment $assessment): View
    {
        Gate::authorize('evaluate', $assessment);

        $assessment->load([
            'employee.department:id,name',
            'employee.position:id,name',
            'period.template.position:id,name',
            'details.indicator.category:id,name,weight',
            'details.indicator.scaleValues',
            'details.indicator.formulaConfig',
            'details.latestEvaluation.evaluator:id,name',
            'evidences.uploader:id,name',
            'approvals.approver:id,name',
            'calculationRuns.actor:id,name',
        ]);

        return view('assessment.assessments.evaluate', [
            'assessment' => $assessment,
            'timezone' => $this->companyContext->company()?->timezone ?? 'Asia/Jakarta',
        ]);
    }

    public function calculate(Request $request, EmployeeAssessment $assessment): RedirectResponse
    {
        Gate::authorize('evaluate', $assessment);

        try {
            $run = $this->evaluationService->calculateAutomatic(
                assessment: $assessment,
                actor: $request->user(),
                overrideReason: $request->string('locked_override_reason')->value() ?: null,
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['assessment' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessments.evaluate.edit', $assessment)
            ->with('status', "Kalkulasi otomatis selesai (Run #{$run->id}). Nilai sistem diperbarui.");
    }

    public function store(SaveAssessmentEvaluationsRequest $request, EmployeeAssessment $assessment): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->evaluationService->saveEvaluations(
                assessment: $assessment,
                entries: $validated['entries'],
                actor: $request->user(),
                lockedOverrideReason: $validated['locked_override_reason'] ?? null,
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['assessment' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessments.evaluate.edit', $assessment)
            ->with('status', 'Nilai evaluasi berhasil disimpan.');
    }
}
