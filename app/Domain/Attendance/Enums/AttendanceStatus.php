<?php

namespace App\Domain\Attendance\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Late = 'late';
    case Absent = 'absent';
    case Leave = 'leave';
    case Permit = 'permit';
    case Holiday = 'holiday';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Hadir',
            self::Late => 'Terlambat',
            self::Absent => 'Absen',
            self::Leave => 'Cuti',
            self::Permit => 'Izin',
            self::Holiday => 'Libur',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Present => 'text-bg-success-subtle text-success-emphasis border border-success-subtle',
            self::Late => 'text-bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            self::Absent => 'text-bg-danger-subtle text-danger-emphasis border border-danger-subtle',
            self::Leave => 'text-bg-info-subtle text-info-emphasis border border-info-subtle',
            self::Permit => 'text-bg-primary-subtle text-primary-emphasis border border-primary-subtle',
            self::Holiday => 'text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
        };
    }

    public function usesCheckTimes(): bool
    {
        return match ($this) {
            self::Present, self::Late => true,
            default => false,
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
