<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentEvaluationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentEvaluation extends Model
{
    /** @use HasFactory<AssessmentEvaluationFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'assessment_id',
        'detail_id',
        'evaluator_id',
        'indicator_value_id',
        'score_value',
        'system_suggested_value',
        'comment',
        'override_reason',
        'evaluated_at',
    ];

    protected function casts(): array
    {
        return [
            'score_value' => 'decimal:4',
            'system_suggested_value' => 'decimal:4',
            'evaluated_at' => 'datetime',
        ];
    }

    protected static function newFactory(): AssessmentEvaluationFactory
    {
        return AssessmentEvaluationFactory::new();
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssessment::class, 'assessment_id');
    }

    public function detail(): BelongsTo
    {
        return $this->belongsTo(AssessmentDetail::class, 'detail_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }

    public function scaleValue(): BelongsTo
    {
        return $this->belongsTo(AssessmentIndicatorValue::class, 'indicator_value_id');
    }
}
