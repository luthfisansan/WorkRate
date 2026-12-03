<?php

namespace App\Domain\Assessment\Enums;

enum CriterionType: string
{
    case Benefit = 'benefit';
    case Cost = 'cost';

    public function label(): string
    {
        return match ($this) {
            self::Benefit => 'Benefit (makin tinggi makin baik)',
            self::Cost => 'Cost (makin rendah makin baik)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Benefit => 'Benefit',
            self::Cost => 'Cost',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Benefit => 'text-bg-success-subtle text-success-emphasis border border-success-subtle',
            self::Cost => 'text-bg-danger-subtle text-danger-emphasis border border-danger-subtle',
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
