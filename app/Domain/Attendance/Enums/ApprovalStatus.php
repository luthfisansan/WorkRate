<?php

namespace App\Domain\Attendance\Enums;

enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Persetujuan',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'text-bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            self::Approved => 'text-bg-success-subtle text-success-emphasis border border-success-subtle',
            self::Rejected => 'text-bg-danger-subtle text-danger-emphasis border border-danger-subtle',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
