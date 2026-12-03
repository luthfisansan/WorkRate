<?php

namespace App\Domain\Work\Enums;

enum TaskReviewResult: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
    case NeedsRevision = 'needs_revision';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::NeedsRevision => 'Perlu Revisi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Approved => 'text-bg-success',
            self::Rejected => 'text-bg-danger',
            self::NeedsRevision => 'text-bg-warning',
        };
    }
}
