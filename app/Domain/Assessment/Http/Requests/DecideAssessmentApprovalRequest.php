<?php

namespace App\Domain\Assessment\Http\Requests;

use App\Domain\Assessment\Enums\AssessmentApprovalDecision;
use App\Domain\Assessment\Models\EmployeeAssessment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideAssessmentApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var EmployeeAssessment|null $assessment */
        $assessment = $this->route('assessment');

        return $assessment !== null && ($this->user()?->can('approve', $assessment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(AssessmentApprovalDecision::class)],
            'notes' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
