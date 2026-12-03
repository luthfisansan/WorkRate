<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentCalculationRun;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentCalculationRun>
 */
class AssessmentCalculationRunFactory extends Factory
{
    protected $model = AssessmentCalculationRun::class;

    public function definition(): array
    {
        return [
            'period_id' => AssessmentPeriod::factory(),
            'assessment_id' => EmployeeAssessment::factory(),
            'triggered_by' => User::factory(),
            'formula_version' => 'calculator-registry-v1/template-v1',
            'summary_inputs' => ['indicators' => []],
            'run_at' => now('UTC'),
        ];
    }
}
