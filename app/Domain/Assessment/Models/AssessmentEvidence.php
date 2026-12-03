<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentEvidenceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentEvidence extends Model
{
    /** @use HasFactory<AssessmentEvidenceFactory> */
    use BelongsToCompany, HasFactory;

    protected $table = 'assessment_evidences';

    protected $fillable = [
        'assessment_id',
        'uploaded_by',
        'file_path',
        'original_name',
        'mime_type',
        'description',
    ];

    protected static function newFactory(): AssessmentEvidenceFactory
    {
        return AssessmentEvidenceFactory::new();
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAssessment::class, 'assessment_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
