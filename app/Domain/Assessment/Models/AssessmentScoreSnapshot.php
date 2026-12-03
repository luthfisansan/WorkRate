<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentScoreSnapshotFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentScoreSnapshot extends Model
{
    /** @use HasFactory<AssessmentScoreSnapshotFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'assessment_id',
        'snapshot_data',
        'locked_by',
        'locked_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_data' => 'array',
            'locked_at' => 'datetime',
        ];
    }

    protected static function newFactory(): AssessmentScoreSnapshotFactory
    {
        return AssessmentScoreSnapshotFactory::new();
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new DomainException('Snapshot nilai penilaian yang dikunci bersifat immutable.');
        });

        static::deleting(function (): void {
            throw new DomainException('Snapshot nilai penilaian yang dikunci tidak boleh dihapus.');
        });
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssessment::class, 'assessment_id');
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }
}
