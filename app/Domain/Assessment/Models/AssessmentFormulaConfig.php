<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentFormulaConfigFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentFormulaConfig extends Model
{
    /** @use HasFactory<AssessmentFormulaConfigFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'indicator_id',
        'calculator_key',
        'config',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array',
        ];
    }

    protected static function newFactory(): AssessmentFormulaConfigFactory
    {
        return AssessmentFormulaConfigFactory::new();
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(AssessmentIndicator::class, 'indicator_id');
    }
}
