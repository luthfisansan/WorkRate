<?php

namespace Database\Factories;

use App\Domain\Employee\Models\Employee;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskAssignment>
 */
class TaskAssignmentFactory extends Factory
{
    protected $model = TaskAssignment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'employee_id' => Employee::factory(),
            'contribution_points' => '5.00',
            'assigned_at' => now(),
        ];
    }
}
