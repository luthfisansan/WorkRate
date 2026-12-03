<?php

namespace App\Domain\Assessment\Http\Requests;

use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Services\AssessmentTemplateValidator;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAssessmentTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AssessmentTemplate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'position_id' => [
                'required',
                'integer',
                Rule::exists('positions', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:150'],
            'status' => ['required', Rule::enum(TemplateStatus::class)],
            'categories' => ['required', 'array', 'min:1'],
            'categories.*.name' => ['required', 'string', 'max:120'],
            'categories.*.weight' => ['required', 'numeric', 'gt:0', 'max:100'],
            'categories.*.indicators' => ['required', 'array', 'min:1'],
            'categories.*.indicators.*.name' => ['required', 'string', 'max:150'],
            'categories.*.indicators.*.weight' => ['required', 'numeric', 'gt:0', 'max:100'],
            'categories.*.indicators.*.source_type' => ['required', Rule::enum(IndicatorSourceType::class)],
            'categories.*.indicators.*.criterion_type' => ['required', Rule::enum(CriterionType::class)],
            'categories.*.indicators.*.calculator_key' => ['nullable', 'string', 'max:80'],
            'categories.*.indicators.*.minimum_value' => ['nullable', 'numeric'],
            'categories.*.indicators.*.maximum_value' => ['nullable', 'numeric'],
            'categories.*.indicators.*.scale_values' => ['nullable', 'array'],
            'categories.*.indicators.*.scale_values.*.score_value' => ['required_with:categories.*.indicators.*.scale_values', 'numeric'],
            'categories.*.indicators.*.scale_values.*.label' => ['required_with:categories.*.indicators.*.scale_values', 'string', 'max:100'],
            'categories.*.indicators.*.scale_values.*.description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $status = TemplateStatus::tryFrom((string) $this->input('status', TemplateStatus::Draft->value))
                    ?? TemplateStatus::Draft;

                $result = app(AssessmentTemplateValidator::class)->validateStructure(
                    $this->input('categories', []),
                    $status,
                );

                foreach ($result['errors'] as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            },
        ];
    }
}
