<?php

namespace App\Domain\Assessment\Enums;

enum IndicatorSourceType: string
{
    case Automatic = 'automatic';
    case Manual = 'manual';
    case Hybrid = 'hybrid';

    public function label(): string
    {
        return match ($this) {
            self::Automatic => 'Otomatis',
            self::Manual => 'Manual',
            self::Hybrid => 'Hibrida',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Automatic => 'text-bg-info-subtle text-info-emphasis border border-info-subtle',
            self::Manual => 'text-bg-primary-subtle text-primary-emphasis border border-primary-subtle',
            self::Hybrid => 'text-bg-warning-subtle text-warning-emphasis border border-warning-subtle',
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
