<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentIndicatorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AssessmentIndicator extends Model
{
    /** @use HasFactory<AssessmentIndicatorFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'category_id',
        'name',
        'source_type',
        'calculation_type',
        'criterion_type',
        'weight',
        'minimum_value',
        'maximum_value',
    ];

    protected function casts(): array
    {
        return [
            'source_type' => IndicatorSourceType::class,
            'criterion_type' => CriterionType::class,
            'weight' => 'decimal:2',
            'minimum_value' => 'decimal:4',
            'maximum_value' => 'decimal:4',
        ];
    }

    protected static function newFactory(): AssessmentIndicatorFactory
    {
        return AssessmentIndicatorFactory::new();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssessmentCategory::class, 'category_id');
    }

    public function scaleValues(): HasMany
    {
        return $this->hasMany(AssessmentIndicatorValue::class, 'indicator_id')->orderBy('score_value');
    }

    public function formulaConfig(): HasOne
    {
        return $this->hasOne(AssessmentFormulaConfig::class, 'indicator_id');
    }

    /**
     * Hitung bobot akhir indikator = bobot kategori x bobot indikator / 100 (presisi 4 desimal).
     */
    public function finalWeight(?string $categoryWeight = null): string
    {
        $catWeight = number_format((float) ($categoryWeight ?? $this->category?->weight ?? 0), 4, '.', '');
        $indWeight = number_format((float) $this->weight, 4, '.', '');

        return bcdiv(bcmul($catWeight, $indWeight, 8), '100', 4);
    }
}
