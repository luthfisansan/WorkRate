<?php

namespace App\Domain\Assessment\Http\Requests;

use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateQuartersRequest extends FormRequest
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
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
        ];
    }
}
