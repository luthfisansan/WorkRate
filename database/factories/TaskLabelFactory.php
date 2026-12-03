<?php

namespace Database\Factories;

use App\Domain\Work\Models\TaskLabel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskLabel>
 */
class TaskLabelFactory extends Factory
{
    protected $model = TaskLabel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'color' => '#1e3a5f',
        ];
    }
}
