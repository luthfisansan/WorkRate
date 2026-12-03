<?php

namespace App\Domain\Work\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\TaskWorklogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskWorklog extends Model
{
    /** @use HasFactory<TaskWorklogFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'task_id',
        'employee_id',
        'duration_minutes',
        'work_date',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'work_date' => 'date',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected static function newFactory(): TaskWorklogFactory
    {
        return TaskWorklogFactory::new();
    }
}
