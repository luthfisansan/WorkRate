<?php

namespace App\Domain\Assessment\Http\Requests;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssessmentPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AssessmentPeriod::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'template_id' => [
                'required',
                'integer',
                Rule::exists('assessment_templates', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
            ],
            'period_name' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', Rule::in([AssessmentPeriodStatus::Draft->value, AssessmentPeriodStatus::Open->value])],
        ];
    }
}
