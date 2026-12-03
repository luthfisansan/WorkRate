<?php

namespace App\Domain\Assessment\Http\Controllers;

use App\Domain\Assessment\Calculators\IndicatorCalculatorRegistry;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Http\Requests\StoreAssessmentTemplateRequest;
use App\Domain\Assessment\Http\Requests\UpdateAssessmentTemplateRequest;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Services\AssessmentTemplateService;
use App\Domain\Organization\Models\Position;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AssessmentTemplateController extends Controller
{
    public function __construct(
        private readonly AssessmentTemplateService $templateService,
        private readonly IndicatorCalculatorRegistry $calculatorRegistry,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', AssessmentTemplate::class);

        $search = trim($request->string('search')->value());
        $positionFilter = $request->integer('position_id');
        $statusFilter = $request->string('status')->value();

        $templates = AssessmentTemplate::query()
            ->with(['position:id,name,code'])
            ->withCount(['categories', 'periods'])
            ->when($search !== '', fn ($q) => $q->where('name', 'ilike', "%{$search}%"))
            ->when($positionFilter > 0, fn ($q) => $q->where('position_id', $positionFilter))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->orderBy('name')
            ->orderByDesc('version')
            ->paginate(20)
            ->withQueryString();

        $positions = Position::query()->orderBy('name')->get(['id', 'name', 'code']);

        return view('assessment.templates.index', [
            'templates' => $templates,
            'positions' => $positions,
            'statusOptions' => TemplateStatus::options(),
            'search' => $search,
            'positionFilter' => $positionFilter,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', AssessmentTemplate::class);

        return view('assessment.templates.editor', [
            'template' => null,
            'positions' => Position::query()->orderBy('name')->get(['id', 'name', 'code']),
            'calculators' => $this->calculatorRegistry->options(),
            'sourceTypes' => IndicatorSourceType::options(),
            'criterionTypes' => CriterionType::options(),
            'statusOptions' => TemplateStatus::options(),
            'initialCategories' => $this->defaultEditorCategories(),
            'isUsedInPeriod' => false,
        ]);
    }

    public function store(StoreAssessmentTemplateRequest $request): RedirectResponse
    {
        try {
            $template = $this->templateService->create($request->validated(), $request->user());
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['categories_weight_sum' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessment-templates.edit', $template)
            ->with('status', "Template \"{$template->name}\" (v{$template->version}) berhasil dibuat.");
    }

    public function edit(AssessmentTemplate $assessmentTemplate): View
    {
        Gate::authorize('view', $assessmentTemplate);

        $assessmentTemplate->load([
            'position:id,name,code',
            'categories.indicators.scaleValues',
            'categories.indicators.formulaConfig',
        ]);

        return view('assessment.templates.editor', [
            'template' => $assessmentTemplate,
            'positions' => Position::query()->orderBy('name')->get(['id', 'name', 'code']),
            'calculators' => $this->calculatorRegistry->options(),
            'sourceTypes' => IndicatorSourceType::options(),
            'criterionTypes' => CriterionType::options(),
            'statusOptions' => TemplateStatus::options(),
            'initialCategories' => $this->serializeCategoriesForEditor($assessmentTemplate),
            'isUsedInPeriod' => $assessmentTemplate->isUsedInPeriod(),
        ]);
    }

    public function update(UpdateAssessmentTemplateRequest $request, AssessmentTemplate $assessmentTemplate): RedirectResponse
    {
        try {
            $result = $this->templateService->update($assessmentTemplate, $request->validated(), $request->user());
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['categories_weight_sum' => $exception->getMessage()]);
        }

        $saved = $result['template'];
        $message = $result['forked']
            ? "Template sebelumnya sudah dipakai periode, sehingga perubahan disimpan sebagai versi baru v{$saved->version}."
            : "Template \"{$saved->name}\" (v{$saved->version}) berhasil diperbarui.";

        return redirect()
            ->route('assessment-templates.edit', $saved)
            ->with('status', $message);
    }

    public function activate(Request $request, AssessmentTemplate $assessmentTemplate): RedirectResponse
    {
        Gate::authorize('update', $assessmentTemplate);

        try {
            $this->templateService->activate($assessmentTemplate, $request->user());
        } catch (DomainException $exception) {
            return back()->withErrors(['template' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessment-templates.edit', $assessmentTemplate)
            ->with('status', "Template \"{$assessmentTemplate->name}\" (v{$assessmentTemplate->version}) berhasil diaktifkan.");
    }

    public function version(Request $request, AssessmentTemplate $assessmentTemplate): RedirectResponse
    {
        Gate::authorize('create', AssessmentTemplate::class);

        $copy = $this->templateService->createVersionCopy($assessmentTemplate, $request->user());

        return redirect()
            ->route('assessment-templates.edit', $copy)
            ->with('status', "Versi baru v{$copy->version} berhasil dibuat dari salinan template.");
    }

    public function destroy(Request $request, AssessmentTemplate $assessmentTemplate): RedirectResponse
    {
        Gate::authorize('delete', $assessmentTemplate);

        try {
            $name = $assessmentTemplate->name;
            $this->templateService->delete($assessmentTemplate, $request->user());
        } catch (DomainException $exception) {
            return back()->withErrors(['template' => $exception->getMessage()]);
        }

        return redirect()
            ->route('assessment-templates.index')
            ->with('status', "Template \"{$name}\" berhasil dihapus.");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function defaultEditorCategories(): array
    {
        return [
            [
                'name' => 'Produktivitas Kerja',
                'weight' => '60.00',
                'indicators' => [
                    [
                        'name' => 'Ketepatan Waktu Task',
                        'weight' => '60.00',
                        'source_type' => IndicatorSourceType::Automatic->value,
                        'criterion_type' => CriterionType::Benefit->value,
                        'calculator_key' => 'task_on_time_rate',
                        'minimum_value' => '',
                        'maximum_value' => '',
                        'scale_values' => [],
                    ],
                    [
                        'name' => 'Poin Kontribusi Selesai',
                        'weight' => '40.00',
                        'source_type' => IndicatorSourceType::Automatic->value,
                        'criterion_type' => CriterionType::Benefit->value,
                        'calculator_key' => 'task_points_completed',
                        'minimum_value' => '',
                        'maximum_value' => '',
                        'scale_values' => [],
                    ],
                ],
            ],
            [
                'name' => 'Kedisiplinan & Perilaku',
                'weight' => '40.00',
                'indicators' => [
                    [
                        'name' => 'Tingkat Kehadiran',
                        'weight' => '50.00',
                        'source_type' => IndicatorSourceType::Automatic->value,
                        'criterion_type' => CriterionType::Benefit->value,
                        'calculator_key' => 'attendance_rate',
                        'minimum_value' => '',
                        'maximum_value' => '',
                        'scale_values' => [],
                    ],
                    [
                        'name' => 'Inisiatif & Kolaborasi',
                        'weight' => '50.00',
                        'source_type' => IndicatorSourceType::Manual->value,
                        'criterion_type' => CriterionType::Benefit->value,
                        'calculator_key' => '',
                        'minimum_value' => '1',
                        'maximum_value' => '5',
                        'scale_values' => [
                            ['score_value' => '1', 'label' => 'Sangat Kurang', 'description' => 'Butuh pendampingan penuh'],
                            ['score_value' => '3', 'label' => 'Baik', 'description' => 'Memenuhi ekspektasi tim'],
                            ['score_value' => '5', 'label' => 'Istimewa', 'description' => 'Proaktif membantu lintas tim'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function serializeCategoriesForEditor(AssessmentTemplate $template): array
    {
        return $template->categories->map(function ($category): array {
            return [
                'name' => $category->name,
                'weight' => (string) $category->weight,
                'indicators' => $category->indicators->map(function ($indicator): array {
                    return [
                        'name' => $indicator->name,
                        'weight' => (string) $indicator->weight,
                        'source_type' => $indicator->source_type->value,
                        'criterion_type' => $indicator->criterion_type->value,
                        'calculator_key' => (string) ($indicator->formulaConfig?->calculator_key ?? $indicator->calculation_type ?? ''),
                        'minimum_value' => $indicator->minimum_value !== null ? rtrim(rtrim((string) $indicator->minimum_value, '0'), '.') : '',
                        'maximum_value' => $indicator->maximum_value !== null ? rtrim(rtrim((string) $indicator->maximum_value, '0'), '.') : '',
                        'scale_values' => $indicator->scaleValues->map(fn ($v): array => [
                            'score_value' => rtrim(rtrim((string) $v->score_value, '0'), '.'),
                            'label' => $v->label,
                            'description' => $v->description ?? '',
                        ])->values()->all(),
                    ];
                })->values()->all(),
            ];
        })->values()->all();
    }
}
