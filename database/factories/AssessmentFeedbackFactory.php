<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentFeedback;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentFeedback>
 */
class AssessmentFeedbackFactory extends Factory
{
    protected $model = AssessmentFeedback::class;

    public function definition(): array
    {
        return [
            'assessment_id' => EmployeeAssessment::factory(),
            'employee_id' => Employee::factory(),
            'submitted_by' => User::factory(),
            'feedback' => $this->faker->paragraph(),
        ];
    }
}
