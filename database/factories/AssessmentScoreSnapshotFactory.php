<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentScoreSnapshot;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentScoreSnapshot>
 */
class AssessmentScoreSnapshotFactory extends Factory
{
    protected $model = AssessmentScoreSnapshot::class;

    public function definition(): array
    {
        return [
            'assessment_id' => EmployeeAssessment::factory(),
            'snapshot_data' => ['status' => 'locked'],
            'locked_by' => User::factory(),
            'locked_at' => now('UTC'),
        ];
    }
}
