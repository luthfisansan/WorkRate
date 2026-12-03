<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentEvidence;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentEvidence>
 */
class AssessmentEvidenceFactory extends Factory
{
    protected $model = AssessmentEvidence::class;

    public function definition(): array
    {
        return [
            'assessment_id' => EmployeeAssessment::factory(),
            'uploaded_by' => User::factory(),
            'file_path' => 'assessment-evidences/1/1/bukti.pdf',
            'original_name' => 'bukti-kinerja.pdf',
            'mime_type' => 'application/pdf',
            'description' => $this->faker->sentence(),
        ];
    }
}
