<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use Database\Factories\AssessmentCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentCategory extends Model
{
    /** @use HasFactory<AssessmentCategoryFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'template_id',
        'name',
        'weight',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'decimal:2',
        ];
    }

    protected static function newFactory(): AssessmentCategoryFactory
    {
        return AssessmentCategoryFactory::new();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(AssessmentTemplate::class, 'template_id');
    }

    public function indicators(): HasMany
    {
        return $this->hasMany(AssessmentIndicator::class, 'category_id')->orderBy('id');
    }
}
