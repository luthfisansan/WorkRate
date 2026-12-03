<?php

namespace App\Domain\Work\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Models\Project;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('projects.view') || $user->can('projects.manage');
    }

    public function view(User $user, Project $project): bool
    {
        if ((int) $project->company_id !== app(CompanyContext::class)->id()) {
            return false;
        }

        if (! $this->viewAny($user)) {
            return false;
        }

        if ($this->hasBroadVisibility($user)) {
            return true;
        }

        $employee = $user->employeeInActiveCompany();

        if ($employee === null) {
            return false;
        }

        return $project->members()->where('employee_id', $employee->id)->exists()
            || $project->tasks()->whereHas('assignments', fn ($q) => $q->where('employee_id', $employee->id))->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('projects.manage');
    }

    public function update(User $user, Project $project): bool
    {
        return $user->can('projects.manage')
            && (int) $project->company_id === app(CompanyContext::class)->id();
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->can('projects.manage')
            && (int) $project->company_id === app(CompanyContext::class)->id();
    }

    public function manageMembers(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    public function hasBroadVisibility(User $user): bool
    {
        return $user->can('projects.manage')
            || $user->can('tasks.manage')
            || $user->can('tasks.assign')
            || $user->can('tasks.review');
    }
}
