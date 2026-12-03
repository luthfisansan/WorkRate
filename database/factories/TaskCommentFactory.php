<?php

namespace Database\Factories;

use App\Domain\Employee\Models\Employee;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskComment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskComment>
 */
class TaskCommentFactory extends Factory
{
    protected $model = TaskComment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'employee_id' => Employee::factory(),
            'comment' => fake()->sentence(),
        ];
    }
}
