<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentCategory>
 */
class AssessmentCategoryFactory extends Factory
{
    protected $model = AssessmentCategory::class;

    public function definition(): array
    {
        return [
            'template_id' => AssessmentTemplate::factory(),
            'name' => 'Kategori '.$this->faker->unique()->word(),
            'weight' => '100.00',
        ];
    }
}
