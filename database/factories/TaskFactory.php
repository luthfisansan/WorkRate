<?php

namespace Database\Factories;

use App\Domain\Employee\Models\Employee;
use App\Domain\Work\Enums\TaskComplexity;
use App\Domain\Work\Enums\TaskPriority;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'created_by' => Employee::factory(),
            'task_code' => strtoupper(fake()->unique()->numerify('TSK-####')),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'priority' => TaskPriority::Medium,
            'status' => TaskStatus::Todo,
            'complexity' => TaskComplexity::Moderate,
            'effort_points' => '10.00',
            'due_at' => now()->addWeek(),
            'completed_at' => null,
        ];
    }
}
