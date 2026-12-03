<?php

namespace App\Domain\Work\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\TaskAssignmentFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAssignment extends Model
{
    /** @use HasFactory<TaskAssignmentFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'task_id',
        'employee_id',
        'contribution_points',
        'assigned_at',
    ];

    protected function casts(): array
    {
        return [
            'contribution_points' => 'decimal:2',
            'assigned_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (TaskAssignment $assignment): void {
            $points = number_format((float) $assignment->contribution_points, 2, '.', '');

            if (bccomp($points, '0.00', 2) < 0) {
                throw new DomainException('Poin kontribusi tidak boleh bernilai negatif.');
            }

            $task = Task::query()->findOrFail($assignment->task_id);
            $effortPoints = number_format((float) $task->effort_points, 2, '.', '');

            $otherTotal = '0.00';
            $otherPoints = self::query()
                ->where('task_id', $assignment->task_id)
                ->when($assignment->exists, fn ($query) => $query->where('id', '!=', $assignment->id))
                ->pluck('contribution_points');

            foreach ($otherPoints as $other) {
                $otherTotal = bcadd($otherTotal, number_format((float) $other, 2, '.', ''), 2);
            }

            $newTotal = bcadd($otherTotal, $points, 2);

            if (bccomp($newTotal, $effortPoints, 2) > 0) {
                throw new DomainException(
                    "Total poin kontribusi ({$newTotal}) melebihi poin task ({$effortPoints})."
                );
            }
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected static function newFactory(): TaskAssignmentFactory
    {
        return TaskAssignmentFactory::new();
    }
}
