<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\EmployeeAssessment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentDetail>
 */
class AssessmentDetailFactory extends Factory
{
    protected $model = AssessmentDetail::class;

    public function definition(): array
    {
        return [
            'assessment_id' => EmployeeAssessment::factory(),
            'indicator_id' => AssessmentIndicator::factory(),
            'raw_value' => null,
            'system_value' => null,
            'normalized_score' => null,
            'weight_snapshot' => '25.0000',
            'final_contribution' => null,
        ];
    }
}
