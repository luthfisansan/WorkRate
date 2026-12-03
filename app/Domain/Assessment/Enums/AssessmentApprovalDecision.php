<?php

namespace App\Domain\Assessment\Enums;

enum AssessmentApprovalDecision: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak (Kembali ke Evaluasi)',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Approved => 'text-bg-success-subtle text-success-emphasis border border-success-subtle',
            self::Rejected => 'text-bg-danger-subtle text-danger-emphasis border border-danger-subtle',
        };
    }
}
