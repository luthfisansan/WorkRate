<?php

namespace Database\Factories;

use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Organization\Models\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentTemplate>
 */
class AssessmentTemplateFactory extends Factory
{
    protected $model = AssessmentTemplate::class;

    public function definition(): array
    {
        return [
            'position_id' => Position::factory(),
            'name' => 'Template '.$this->faker->unique()->words(2, true),
            'version' => 1,
            'total_weight' => '100.00',
            'status' => TemplateStatus::Active,
        ];
    }
}
