<?php

namespace App\Domain\Work\Enums;

enum TaskPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Rendah',
            self::Medium => 'Sedang',
            self::High => 'Tinggi',
            self::Urgent => 'Mendesak',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Low => 'text-bg-light border text-dark',
            self::Medium => 'text-bg-info',
            self::High => 'text-bg-warning',
            self::Urgent => 'text-bg-danger',
        };
    }
}
