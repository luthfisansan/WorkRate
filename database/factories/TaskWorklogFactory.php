<?php

namespace Database\Factories;

use App\Domain\Employee\Models\Employee;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskWorklog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskWorklog>
 */
class TaskWorklogFactory extends Factory
{
    protected $model = TaskWorklog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'employee_id' => Employee::factory(),
            'duration_minutes' => 60,
            'work_date' => now()->toDateString(),
            'description' => fake()->sentence(),
        ];
    }
}
