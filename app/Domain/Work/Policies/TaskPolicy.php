<?php

namespace App\Domain\Work\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Models\ProjectMember;
use App\Domain\Work\Models\Task;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('tasks.view');
    }

    public function view(User $user, Task $task): bool
    {
        if ((int) $task->company_id !== app(CompanyContext::class)->id()) {
            return false;
        }

        if (! $user->can('tasks.view')) {
            return false;
        }

        if ($this->hasBroadVisibility($user)) {
            return true;
        }

        $employee = $user->employeeInActiveCompany();

        if ($employee === null) {
            return false;
        }

        if ($task->isAssignedToEmployee($employee->id)) {
            return true;
        }

        return ProjectMember::query()
            ->where('project_id', $task->project_id)
            ->where('employee_id', $employee->id)
            ->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('tasks.create') || $user->can('tasks.manage');
    }

    public function update(User $user, Task $task): bool
    {
        if ((int) $task->company_id !== app(CompanyContext::class)->id()) {
            return false;
        }

        if ($user->can('tasks.manage')) {
            return true;
        }

        if (! $user->can('tasks.create')) {
            return false;
        }

        $employee = $user->employeeInActiveCompany();

        return $employee !== null && (int) $task->created_by === (int) $employee->id;
    }

    public function assign(User $user, Task $task): bool
    {
        return (int) $task->company_id === app(CompanyContext::class)->id()
            && ($user->can('tasks.assign') || $user->can('tasks.manage'));
    }

    public function changeStatus(User $user, Task $task): bool
    {
        if ((int) $task->company_id !== app(CompanyContext::class)->id()) {
            return false;
        }

        if ($user->can('tasks.manage') || $user->can('tasks.assign') || $this->review($user, $task)) {
            return true;
        }

        $employee = $user->employeeInActiveCompany();

        return $employee !== null && $task->isAssignedToEmployee($employee->id);
    }

    public function review(User $user, Task $task): bool
    {
        if ((int) $task->company_id !== app(CompanyContext::class)->id()) {
            return false;
        }

        if ($user->can('tasks.review')) {
            return true;
        }

        $actorEmployee = $user->employeeInActiveCompany();

        if ($actorEmployee === null) {
            return false;
        }

        $subordinateIds = $actorEmployee->directSubordinatesAt()->pluck('id')->all();

        if ($subordinateIds === []) {
            return false;
        }

        return $task->assignments()
            ->whereIn('employee_id', $subordinateIds)
            ->exists();
    }

    public function logWorklog(User $user, Task $task): bool
    {
        if ((int) $task->company_id !== app(CompanyContext::class)->id()) {
            return false;
        }

        if (! $user->can('worklogs.create')) {
            return false;
        }

        $employee = $user->employeeInActiveCompany();

        return $employee !== null && $task->isAssignedToEmployee($employee->id);
    }

    public function comment(User $user, Task $task): bool
    {
        return $this->view($user, $task) && $user->employeeInActiveCompany() !== null;
    }

    public function attach(User $user, Task $task): bool
    {
        return $this->view($user, $task) && $user->employeeInActiveCompany() !== null;
    }

    public function hasBroadVisibility(User $user): bool
    {
        return $user->can('projects.manage')
            || $user->can('tasks.manage')
            || $user->can('tasks.assign')
            || $user->can('tasks.review');
    }
}
