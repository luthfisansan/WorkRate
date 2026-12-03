<?php

namespace App\Domain\Work\Enums;

enum TaskComplexity: string
{
    case Simple = 'simple';
    case Moderate = 'moderate';
    case Complex = 'complex';

    public function label(): string
    {
        return match ($this) {
            self::Simple => 'Sederhana',
            self::Moderate => 'Menengah',
            self::Complex => 'Kompleks',
        };
    }
}
