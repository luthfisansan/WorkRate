<?php

namespace App\Domain\Attendance\Models;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeApproval extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'overtime_request_id',
        'approver_id',
        'decision',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'decision' => ApprovalStatus::class,
        ];
    }

    public function overtimeRequest(): BelongsTo
    {
        return $this->belongsTo(OvertimeRequest::class, 'overtime_request_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
