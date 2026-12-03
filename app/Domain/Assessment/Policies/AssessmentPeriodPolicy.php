<?php

namespace App\Domain\Assessment\Policies;

use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Identity\Models\User;

class AssessmentPeriodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('assessments.periods.manage') || $user->can('assessments.view_all');
    }

    public function view(User $user, AssessmentPeriod $period): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('assessments.periods.manage');
    }

    public function update(User $user, AssessmentPeriod $period): bool
    {
        return $user->can('assessments.periods.manage');
    }
}
