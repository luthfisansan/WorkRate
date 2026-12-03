<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentPeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentPeriod extends Model
{
    /** @use HasFactory<AssessmentPeriodFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'template_id',
        'period_name',
        'start_date',
        'end_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => AssessmentPeriodStatus::class,
        ];
    }

    protected static function newFactory(): AssessmentPeriodFactory
    {
        return AssessmentPeriodFactory::new();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(AssessmentTemplate::class, 'template_id');
    }

    public function employeeAssessments(): HasMany
    {
        return $this->hasMany(EmployeeAssessment::class, 'period_id');
    }

    public function calculationRuns(): HasMany
    {
        return $this->hasMany(AssessmentCalculationRun::class, 'period_id')->latest('run_at')->latest('id');
    }
}
