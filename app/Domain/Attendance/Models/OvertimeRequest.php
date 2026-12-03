<?php

namespace App\Domain\Attendance\Models;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\OvertimeRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OvertimeRequest extends Model
{
    /** @use HasFactory<OvertimeRequestFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'employee_id',
        'start_at',
        'end_at',
        'approved_minutes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'approved_minutes' => 'integer',
            'status' => ApprovalStatus::class,
        ];
    }

    protected static function newFactory(): OvertimeRequestFactory
    {
        return OvertimeRequestFactory::new();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(OvertimeApproval::class, 'overtime_request_id')
            ->latest('created_at')
            ->latest('id');
    }

    public function requestedMinutes(): int
    {
        return (int) $this->start_at->diffInMinutes($this->end_at);
    }
}
