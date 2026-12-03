<?php

namespace App\Domain\Attendance\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceAudit extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = [
        'attendance_id',
        'changed_by',
        'old_values',
        'new_values',
        'reason',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new DomainException('Riwayat audit absensi tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new DomainException('Riwayat audit absensi tidak dapat dihapus.');
        });
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
