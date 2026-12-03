<?php

namespace App\Domain\Assessment\Enums;

enum AssessmentStatus: string
{
    case Draft = 'draft';
    case InEvaluation = 'in_evaluation';
    case Calculated = 'calculated';
    case InApproval = 'in_approval';
    case Approved = 'approved';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::InEvaluation => 'Dalam Evaluasi',
            self::Calculated => 'Terkalkulasi',
            self::InApproval => 'Menunggu Approval',
            self::Approved => 'Disetujui',
            self::Locked => 'Dikunci',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
            self::InEvaluation => 'text-bg-primary-subtle text-primary-emphasis border border-primary-subtle',
            self::Calculated => 'text-bg-info-subtle text-info-emphasis border border-info-subtle',
            self::InApproval => 'text-bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            self::Approved => 'text-bg-success-subtle text-success-emphasis border border-success-subtle',
            self::Locked => 'text-bg-dark-subtle text-dark-emphasis border border-dark-subtle',
        };
    }

    /**
     * Transisi status yang valid sesuai docs/decisions.md.
     *
     * @return list<self>
     */
    public function allowedNextStatuses(): array
    {
        return match ($this) {
            self::Draft => [self::InEvaluation],
            self::InEvaluation => [self::Calculated],
            self::Calculated => [self::InApproval, self::InEvaluation],
            self::InApproval => [self::Approved, self::InEvaluation],
            self::Approved => [self::Locked],
            self::Locked => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNextStatuses(), true);
    }

    public function isEditableEvaluation(): bool
    {
        return in_array($this, [self::Draft, self::InEvaluation, self::Calculated], true);
    }

    public function allowsFeedback(): bool
    {
        return in_array($this, [self::Calculated, self::InApproval, self::Approved], true);
    }

    public function isVisibleToEmployeeResult(): bool
    {
        return in_array($this, [self::Approved, self::Locked], true);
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
