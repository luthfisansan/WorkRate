<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentFeedbackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentFeedback extends Model
{
    /** @use HasFactory<AssessmentFeedbackFactory> */
    use BelongsToCompany, HasFactory;

    protected $table = 'assessment_feedbacks';

    protected $fillable = [
        'assessment_id',
        'employee_id',
        'submitted_by',
        'feedback',
    ];

    protected static function newFactory(): AssessmentFeedbackFactory
    {
        return AssessmentFeedbackFactory::new();
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssessment::class, 'assessment_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
