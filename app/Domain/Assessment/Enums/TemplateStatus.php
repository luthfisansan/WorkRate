<?php

namespace App\Domain\Assessment\Enums;

enum TemplateStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Active => 'Aktif',
            self::Archived => 'Diarsipkan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
            self::Active => 'text-bg-success-subtle text-success-emphasis border border-success-subtle',
            self::Archived => 'text-bg-dark-subtle text-dark-emphasis border border-dark-subtle',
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
