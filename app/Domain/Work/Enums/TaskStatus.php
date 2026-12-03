<?php

namespace App\Domain\Work\Enums;

enum TaskStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case InReview = 'in_review';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'Belum Dikerjakan',
            self::InProgress => 'Sedang Dikerjakan',
            self::InReview => 'Menunggu Review',
            self::Done => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Todo => 'text-bg-light border text-dark',
            self::InProgress => 'text-bg-info',
            self::InReview => 'text-bg-warning',
            self::Done => 'text-bg-success',
            self::Cancelled => 'text-bg-secondary',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(bool $asReviewer = false): array
    {
        return match ($this) {
            self::Todo => [self::InProgress, self::Cancelled],
            self::InProgress => [self::InReview, self::Todo, self::Cancelled],
            self::InReview => [self::Done, self::InProgress, self::Cancelled],
            self::Done => $asReviewer ? [self::InProgress, self::Todo] : [],
            self::Cancelled => $asReviewer ? [self::Todo] : [],
        };
    }

    public function canTransitionTo(self $target, bool $asReviewer = false): bool
    {
        if ($this === $target) {
            return false;
        }

        return in_array($target, $this->allowedTransitions($asReviewer), true);
    }
}
