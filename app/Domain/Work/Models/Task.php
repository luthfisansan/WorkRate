<?php

namespace App\Domain\Work\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use App\Domain\Work\Enums\TaskComplexity;
use App\Domain\Work\Enums\TaskPriority;
use App\Domain\Work\Enums\TaskStatus;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'project_id',
        'created_by',
        'task_code',
        'title',
        'description',
        'priority',
        'status',
        'complexity',
        'effort_points',
        'due_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'complexity' => TaskComplexity::class,
            'effort_points' => 'decimal:2',
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class);
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'task_assignments')
            ->withPivot(['id', 'contribution_points', 'assigned_at'])
            ->withTimestamps();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function worklogs(): HasMany
    {
        return $this->hasMany(TaskWorklog::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(TaskStatusHistory::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(TaskReview::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(TaskLabel::class, 'task_label_relations', 'task_id', 'task_label_id')
            ->using(TaskLabelRelation::class);
    }

    public function totalAssignedPoints(): string
    {
        $total = '0.00';
        $points = $this->assignments()->pluck('contribution_points');

        foreach ($points as $point) {
            $total = bcadd($total, (string) $point, 2);
        }

        return $total;
    }

    public function isAssignedToEmployee(int $employeeId): bool
    {
        return $this->assignments()
            ->where('employee_id', $employeeId)
            ->exists();
    }

    protected static function newFactory(): TaskFactory
    {
        return TaskFactory::new();
    }
}
