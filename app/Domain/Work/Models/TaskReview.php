<?php

namespace App\Domain\Work\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use App\Domain\Work\Enums\TaskReviewResult;
use Database\Factories\TaskReviewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskReview extends Model
{
    /** @use HasFactory<TaskReviewFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'task_id',
        'reviewer_id',
        'result',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'result' => TaskReviewResult::class,
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewer_id');
    }

    protected static function newFactory(): TaskReviewFactory
    {
        return TaskReviewFactory::new();
    }
}
