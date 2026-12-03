<?php

namespace Database\Factories;

use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeAssessment>
 */
class EmployeeAssessmentFactory extends Factory
{
    protected $model = EmployeeAssessment::class;

    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'period_id' => AssessmentPeriod::factory(),
            'final_score' => null,
            'status' => AssessmentStatus::Draft,
        ];
    }
}
