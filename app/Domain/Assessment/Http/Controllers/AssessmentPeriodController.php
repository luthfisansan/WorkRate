<?php

namespace App\Domain\Assessment\Http\Controllers;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Http\Requests\GenerateQuartersRequest;
use App\Domain\Assessment\Http\Requests\StoreAssessmentPeriodRequest;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Services\AssessmentPeriodService;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssessmentPeriodController extends Controller
{
    public function __construct(
        private readonly AssessmentPeriodService $periodService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', AssessmentPeriod::class);

        $templateFilter = $request->integer('template_id');
        $statusFilter = $request->string('status')->value();
        $search = trim($request->string('search')->value());

        $periods = AssessmentPeriod::query()
            ->with(['template.position:id,name,code'])
            ->when($templateFilter > 0, fn ($q) => $q->where('template_id', $templateFilter))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', fn ($q) => $q->where('period_name', 'ilike', "%{$search}%"))
            ->orderByDesc('start_date')
            ->orderBy('template_id')
            ->paginate(20)
            ->withQueryString();

        $activeTemplates = AssessmentTemplate::query()
            ->with('position:id,name')
            ->where('status', TemplateStatus::Active->value)
            ->orderBy('name')
            ->orderByDesc('version')
            ->get();

        $allTemplates = AssessmentTemplate::query()
            ->orderBy('name')
            ->orderByDesc('version')
            ->get(['id', 'name', 'version']);

        return view('assessment.periods.index', [
            'periods' => $periods,
            'activeTemplates' => $activeTemplates,
            'allTemplates' => $allTemplates,
            'statusOptions' => AssessmentPeriodStatus::options(),
            'templateFilter' => $templateFilter,
            'statusFilter' => $statusFilter,
            'search' => $search,
        ]);
    }

    public function store(StoreAssessmentPeriodRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        /** @var AssessmentTemplate $template */
        $template = AssessmentTemplate::query()->findOrFail($validated['template_id']);

        try {
            $period = $this->periodService->create(
                template: $template,
                periodName: $validated['period_name'],
                startDate: $validated['start_date'],
                endDate: $validated['end_date'],
                status: AssessmentPeriodStatus::from($validated['status'] ?? AssessmentPeriodStatus::Draft->value),
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['period' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessment-periods.index')
            ->with('status', "Periode \"{$period->period_name}\" berhasil dibuat.");
    }

    public function generateQuarters(GenerateQuartersRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        /** @var AssessmentTemplate $template */
        $template = AssessmentTemplate::query()->findOrFail($validated['template_id']);

        try {
            $periods = $this->periodService->createQuartersForYear(
                template: $template,
                year: (int) $validated['year'],
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['period' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessment-periods.index', ['template_id' => $template->id])
            ->with('status', $periods->count()." periode triwulan Q1–Q4 tahun {$validated['year']} berhasil dibuat.");
    }

    public function updateStatus(Request $request, AssessmentPeriod $assessmentPeriod): RedirectResponse
    {
        Gate::authorize('update', $assessmentPeriod);

        $validated = $request->validate([
            'status' => ['required', Rule::in([AssessmentPeriodStatus::Open->value, AssessmentPeriodStatus::Locked->value])],
        ]);

        try {
            $this->periodService->updateStatus(
                period: $assessmentPeriod,
                newStatus: AssessmentPeriodStatus::from($validated['status']),
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['period' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessment-periods.index')
            ->with('status', "Status periode \"{$assessmentPeriod->period_name}\" berhasil diperbarui.");
    }
}
