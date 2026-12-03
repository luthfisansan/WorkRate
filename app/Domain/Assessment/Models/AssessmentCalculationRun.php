<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentCalculationRunFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentCalculationRun extends Model
{
    /** @use HasFactory<AssessmentCalculationRunFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'period_id',
        'assessment_id',
        'triggered_by',
        'formula_version',
        'summary_inputs',
        'run_at',
    ];

    protected function casts(): array
    {
        return [
            'summary_inputs' => 'array',
            'run_at' => 'datetime',
        ];
    }

    protected static function newFactory(): AssessmentCalculationRunFactory
    {
        return AssessmentCalculationRunFactory::new();
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new DomainException('Log eksekusi kalkulasi penilaian bersifat immutable dan tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new DomainException('Log eksekusi kalkulasi penilaian tidak boleh dihapus.');
        });
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class, 'period_id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssessment::class, 'assessment_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
