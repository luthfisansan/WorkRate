<?php

namespace Database\Factories;

use App\Domain\Employee\Models\Employee;
use App\Domain\Work\Enums\TaskReviewResult;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskReview;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskReview>
 */
class TaskReviewFactory extends Factory
{
    protected $model = TaskReview::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'reviewer_id' => Employee::factory(),
            'result' => TaskReviewResult::Approved,
            'notes' => fake()->sentence(),
        ];
    }
}
