<?php

namespace App\Domain\Assessment\Http\Requests;

use App\Domain\Assessment\Models\AssessmentTemplate;

class UpdateAssessmentTemplateRequest extends StoreAssessmentTemplateRequest
{
    public function authorize(): bool
    {
        /** @var AssessmentTemplate|null $template */
        $template = $this->route('assessment_template');

        return $template !== null && ($this->user()?->can('update', $template) ?? false);
    }
}
