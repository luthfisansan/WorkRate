<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\AssessmentApprovalDecision;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentApprovalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentApproval extends Model
{
    /** @use HasFactory<AssessmentApprovalFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'assessment_id',
        'approver_id',
        'decision',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'decision' => AssessmentApprovalDecision::class,
        ];
    }

    protected static function newFactory(): AssessmentApprovalFactory
    {
        return AssessmentApprovalFactory::new();
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssessment::class, 'assessment_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
