<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentEvaluation;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentEvaluation>
 */
class AssessmentEvaluationFactory extends Factory
{
    protected $model = AssessmentEvaluation::class;

    public function definition(): array
    {
        return [
            'assessment_id' => EmployeeAssessment::factory(),
            'detail_id' => AssessmentDetail::factory(),
            'evaluator_id' => User::factory(),
            'indicator_value_id' => null,
            'score_value' => '4.0000',
            'system_suggested_value' => null,
            'comment' => $this->faker->sentence(),
            'override_reason' => null,
            'evaluated_at' => now('UTC'),
        ];
    }
}
