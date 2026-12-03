<?php

namespace App\Domain\Attendance\Enums;

enum LeaveType: string
{
    case Annual = 'annual';
    case Sick = 'sick';
    case Permit = 'permit';
    case Unpaid = 'unpaid';

    public function label(): string
    {
        return match ($this) {
            self::Annual => 'Cuti Tahunan',
            self::Sick => 'Sakit',
            self::Permit => 'Izin',
            self::Unpaid => 'Cuti Tanpa Gaji',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Annual => 'text-bg-info-subtle text-info-emphasis border border-info-subtle',
            self::Sick => 'text-bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            self::Permit => 'text-bg-primary-subtle text-primary-emphasis border border-primary-subtle',
            self::Unpaid => 'text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
        };
    }

    public function attendanceStatus(): AttendanceStatus
    {
        return match ($this) {
            self::Permit => AttendanceStatus::Permit,
            default => AttendanceStatus::Leave,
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
