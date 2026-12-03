<?php

namespace App\Domain\Employee\Models;

use App\Domain\Employee\Services\EmployeeSupervisorValidator;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\EmployeeSupervisorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSupervisor extends Model
{
    /** @use HasFactory<EmployeeSupervisorFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'employee_id',
        'supervisor_id',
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

    protected static function booted(): void
    {
        static::saving(function (EmployeeSupervisor $assignment): void {
            app(EmployeeSupervisorValidator::class)->assertValid(
                employeeId: (int) $assignment->employee_id,
                supervisorId: (int) $assignment->supervisor_id,
                effectiveFrom: $assignment->effective_from->toDateString(),
                effectiveUntil: $assignment->effective_until?->toDateString(),
                ignoreId: $assignment->exists ? (int) $assignment->id : null,
            );
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'supervisor_id');
    }

    protected static function newFactory(): EmployeeSupervisorFactory
    {
        return EmployeeSupervisorFactory::new();
    }
}
