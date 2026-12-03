<?php

namespace App\Domain\Assessment\Enums;

enum AssessmentPeriodStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Open => 'Terbuka',
            self::Locked => 'Dikunci',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
            self::Open => 'text-bg-success-subtle text-success-emphasis border border-success-subtle',
            self::Locked => 'text-bg-dark-subtle text-dark-emphasis border border-dark-subtle',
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
