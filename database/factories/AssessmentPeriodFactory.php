<?php

namespace Database\Factories;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentPeriod>
 */
class AssessmentPeriodFactory extends Factory
{
    protected $model = AssessmentPeriod::class;

    public function definition(): array
    {
        return [
            'template_id' => AssessmentTemplate::factory(),
            'period_name' => 'Q1 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
            'status' => AssessmentPeriodStatus::Open,
        ];
    }
}
