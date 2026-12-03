<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentIndicatorValueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentIndicatorValue extends Model
{
    /** @use HasFactory<AssessmentIndicatorValueFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'indicator_id',
        'score_value',
        'label',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'score_value' => 'decimal:4',
        ];
    }

    protected static function newFactory(): AssessmentIndicatorValueFactory
    {
        return AssessmentIndicatorValueFactory::new();
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(AssessmentIndicator::class, 'indicator_id');
    }
}
