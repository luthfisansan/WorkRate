<?php

namespace App\Domain\Reporting\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Concerns\BelongsToCompany;
use App\Domain\Reporting\Enums\ReportStatus;
use App\Domain\Reporting\Enums\ReportType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeneratedReport extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'user_id',
        'report_type',
        'parameters',
        'file_path',
        'original_name',
        'mime_type',
        'status',
        'error_message',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'report_type' => ReportType::class,
            'status' => ReportStatus::class,
            'parameters' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isDownloadable(): bool
    {
        return $this->status === ReportStatus::Completed
            && ! $this->isExpired()
            && filled($this->file_path);
    }
}
