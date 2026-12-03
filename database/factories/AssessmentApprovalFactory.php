<?php

namespace Database\Factories;

use App\Domain\Assessment\Enums\AssessmentApprovalDecision;
use App\Domain\Assessment\Models\AssessmentApproval;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentApproval>
 */
class AssessmentApprovalFactory extends Factory
{
    protected $model = AssessmentApproval::class;

    public function definition(): array
    {
        return [
            'assessment_id' => EmployeeAssessment::factory(),
            'approver_id' => User::factory(),
            'decision' => AssessmentApprovalDecision::Approved,
            'notes' => 'Disetujui sesuai capaian periode.',
        ];
    }
}
