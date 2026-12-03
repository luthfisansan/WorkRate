<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentDetailFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AssessmentDetail extends Model
{
    /** @use HasFactory<AssessmentDetailFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'assessment_id',
        'indicator_id',
        'raw_value',
        'system_value',
        'normalized_score',
        'weight_snapshot',
        'final_contribution',
    ];

    protected function casts(): array
    {
        return [
            'raw_value' => 'decimal:4',
            'system_value' => 'decimal:4',
            'normalized_score' => 'decimal:4',
            'weight_snapshot' => 'decimal:4',
            'final_contribution' => 'decimal:4',
        ];
    }

    protected static function newFactory(): AssessmentDetailFactory
    {
        return AssessmentDetailFactory::new();
    }

    protected static function booted(): void
    {
        static::updating(function (AssessmentDetail $detail): void {
            if ($detail->isDirty('weight_snapshot')) {
                throw new DomainException('weight_snapshot tidak boleh diubah setelah detail penilaian dibuat.');
            }
        });
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssessment::class, 'assessment_id');
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(AssessmentIndicator::class, 'indicator_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(AssessmentEvaluation::class, 'detail_id')->latest('evaluated_at')->latest('id');
    }

    public function latestEvaluation(): HasOne
    {
        return $this->hasOne(AssessmentEvaluation::class, 'detail_id')->latestOfMany('id');
    }
}
