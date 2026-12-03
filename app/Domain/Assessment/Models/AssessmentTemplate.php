<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use App\Domain\Organization\Models\Position;
use Database\Factories\AssessmentTemplateFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AssessmentTemplate extends Model
{
    /** @use HasFactory<AssessmentTemplateFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $fillable = [
        'position_id',
        'name',
        'version',
        'total_weight',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'total_weight' => 'decimal:2',
            'status' => TemplateStatus::class,
        ];
    }

    protected static function newFactory(): AssessmentTemplateFactory
    {
        return AssessmentTemplateFactory::new();
    }

    protected static function booted(): void
    {
        static::updating(function (AssessmentTemplate $template): void {
            if ($template->periods()->exists()) {
                throw new DomainException('Template yang sudah dipakai periode penilaian tidak boleh diubah; buat versi baru dari salinan.');
            }
        });

        static::deleting(function (AssessmentTemplate $template): void {
            if ($template->periods()->exists()) {
                throw new DomainException('Template yang sudah dipakai periode penilaian tidak dapat dihapus.');
            }
        });
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(AssessmentCategory::class, 'template_id')->orderBy('id');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(AssessmentPeriod::class, 'template_id')->orderBy('start_date');
    }

    public function isUsedInPeriod(): bool
    {
        return $this->periods()->exists();
    }
}
