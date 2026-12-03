<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentIndicatorValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentIndicatorValue>
 */
class AssessmentIndicatorValueFactory extends Factory
{
    protected $model = AssessmentIndicatorValue::class;

    public function definition(): array
    {
        return [
            'indicator_id' => AssessmentIndicator::factory(),
            'score_value' => '5.0000',
            'label' => 'Sangat Baik',
            'description' => 'Melampaui standar kualitas dan ketepatan waktu.',
        ];
    }
}
