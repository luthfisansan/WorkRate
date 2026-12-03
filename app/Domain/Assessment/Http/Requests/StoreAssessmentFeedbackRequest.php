<?php

namespace App\Domain\Assessment\Http\Requests;

use App\Domain\Assessment\Models\EmployeeAssessment;
use Illuminate\Foundation\Http\FormRequest;

class StoreAssessmentFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var EmployeeAssessment|null $assessment */
        $assessment = $this->route('assessment');

        return $assessment !== null && ($this->user()?->can('submitFeedback', $assessment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'feedback' => ['required', 'string', 'max:2000'],
        ];
    }
}
