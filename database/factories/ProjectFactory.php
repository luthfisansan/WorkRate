<?php

namespace Database\Factories;

use App\Domain\Organization\Models\Department;
use App\Domain\Work\Enums\ProjectStatus;
use App\Domain\Work\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => 'Proyek '.fake()->words(2, true),
            'code' => strtoupper(fake()->unique()->lexify('PRJ???')),
            'description' => fake()->sentence(),
            'status' => ProjectStatus::Active,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
        ];
    }
}
