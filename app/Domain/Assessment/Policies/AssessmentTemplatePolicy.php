<?php

namespace App\Domain\Assessment\Policies;

use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Identity\Models\User;

class AssessmentTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('assessments.templates.manage')
            || $user->can('assessments.periods.manage')
            || $user->can('assessments.view_all');
    }

    public function view(User $user, AssessmentTemplate $template): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('assessments.templates.manage');
    }

    public function update(User $user, AssessmentTemplate $template): bool
    {
        return $user->can('assessments.templates.manage');
    }

    public function delete(User $user, AssessmentTemplate $template): bool
    {
        return $user->can('assessments.templates.manage');
    }
}
