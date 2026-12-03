<?php

namespace App\Domain\Attendance\Models;

use App\Domain\Attendance\Services\EmployeeScheduleValidator;
use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\EmployeeScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSchedule extends Model
{
    /** @use HasFactory<EmployeeScheduleFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'employee_id',
        'work_schedule_id',
        'effective_from',
        'effective_until',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
        ];
    }

    protected static function newFactory(): EmployeeScheduleFactory
    {
        return EmployeeScheduleFactory::new();
    }

    protected static function booted(): void
    {
        static::saving(function (EmployeeSchedule $schedule): void {
            app(EmployeeScheduleValidator::class)->assertValid(
                employeeId: (int) $schedule->employee_id,
                effectiveFrom: $schedule->effective_from->toDateString(),
                effectiveUntil: $schedule->effective_until?->toDateString(),
                ignoreId: $schedule->exists ? (int) $schedule->id : null,
            );
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function workSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }
}
