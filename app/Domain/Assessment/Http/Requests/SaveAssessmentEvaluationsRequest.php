<?php

namespace App\Domain\Assessment\Http\Requests;

use App\Domain\Assessment\Models\EmployeeAssessment;
use Illuminate\Foundation\Http\FormRequest;

class SaveAssessmentEvaluationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var EmployeeAssessment|null $assessment */
        $assessment = $this->route('assessment');

        return $assessment !== null && ($this->user()?->can('evaluate', $assessment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.indicator_value_id' => ['nullable', 'integer'],
            'entries.*.score_value' => ['nullable', 'numeric'],
            'entries.*.comment' => ['nullable', 'string', 'max:1000'],
            'entries.*.override_reason' => ['nullable', 'string', 'max:1000'],
            'locked_override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
