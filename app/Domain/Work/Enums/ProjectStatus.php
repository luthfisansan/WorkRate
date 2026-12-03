<?php

namespace App\Domain\Work\Enums;

enum ProjectStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Direncanakan',
            self::Active => 'Aktif',
            self::OnHold => 'Ditunda',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Planned => 'text-bg-light border text-dark',
            self::Active => 'text-bg-success',
            self::OnHold => 'text-bg-warning',
            self::Completed => 'text-bg-primary',
            self::Cancelled => 'text-bg-secondary',
        };
    }
}
