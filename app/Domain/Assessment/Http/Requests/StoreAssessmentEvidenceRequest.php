<?php

namespace App\Domain\Assessment\Http\Requests;

use App\Domain\Assessment\Models\EmployeeAssessment;
use Illuminate\Foundation\Http\FormRequest;

class StoreAssessmentEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var EmployeeAssessment|null $assessment */
        $assessment = $this->route('assessment');

        return $assessment !== null && ($this->user()?->can('uploadEvidence', $assessment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:10240'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
