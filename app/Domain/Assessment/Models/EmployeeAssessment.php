<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\EmployeeAssessmentFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmployeeAssessment extends Model
{
    /** @use HasFactory<EmployeeAssessmentFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'employee_id',
        'period_id',
        'final_score',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'final_score' => 'decimal:4',
            'status' => AssessmentStatus::class,
        ];
    }

    protected static function newFactory(): EmployeeAssessmentFactory
    {
        return EmployeeAssessmentFactory::new();
    }

    protected static function booted(): void
    {
        static::deleting(function (EmployeeAssessment $assessment): void {
            if ($assessment->status === AssessmentStatus::Locked) {
                throw new DomainException('Data penilaian yang sudah dikunci tidak boleh dihapus.');
            }
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class, 'period_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(AssessmentDetail::class, 'assessment_id')->orderBy('id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(AssessmentEvaluation::class, 'assessment_id')->latest('evaluated_at')->latest('id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(AssessmentEvidence::class, 'assessment_id')->latest('created_at');
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(AssessmentFeedback::class, 'assessment_id')->latest('created_at');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(AssessmentApproval::class, 'assessment_id')->latest('created_at')->latest('id');
    }

    public function calculationRuns(): HasMany
    {
        return $this->hasMany(AssessmentCalculationRun::class, 'assessment_id')->latest('run_at')->latest('id');
    }

    public function scoreSnapshot(): HasOne
    {
        return $this->hasOne(AssessmentScoreSnapshot::class, 'assessment_id')->latestOfMany('id');
    }

    public function isLocked(): bool
    {
        return $this->status === AssessmentStatus::Locked;
    }

    /**
     * Hitung progres indikator yang sudah memiliki raw_value: ['filled' => int, 'total' => int].
     *
     * @return array{filled: int, total: int}
     */
    public function progressCounts(): array
    {
        $details = $this->relationLoaded('details') ? $this->details : $this->details()->get(['id', 'raw_value']);
        $total = $details->count();
        $filled = $details->filter(static fn (AssessmentDetail $detail): bool => $detail->raw_value !== null)->count();

        return ['filled' => $filled, 'total' => $total];
    }
}
