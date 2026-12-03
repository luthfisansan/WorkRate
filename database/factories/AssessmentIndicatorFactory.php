<?php

namespace Database\Factories;

use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentIndicator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentIndicator>
 */
class AssessmentIndicatorFactory extends Factory
{
    protected $model = AssessmentIndicator::class;

    public function definition(): array
    {
        return [
            'category_id' => AssessmentCategory::factory(),
            'name' => 'Indikator '.$this->faker->unique()->words(2, true),
            'source_type' => IndicatorSourceType::Automatic,
            'calculation_type' => 'task_on_time_rate',
            'criterion_type' => CriterionType::Benefit,
            'weight' => '100.00',
            'minimum_value' => null,
            'maximum_value' => null,
        ];
    }
}
