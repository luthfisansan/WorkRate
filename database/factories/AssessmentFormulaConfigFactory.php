<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentFormulaConfig;
use App\Domain\Assessment\Models\AssessmentIndicator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentFormulaConfig>
 */
class AssessmentFormulaConfigFactory extends Factory
{
    protected $model = AssessmentFormulaConfig::class;

    public function definition(): array
    {
        return [
            'indicator_id' => AssessmentIndicator::factory(),
            'calculator_key' => 'task_on_time_rate',
            'config' => null,
        ];
    }
}
