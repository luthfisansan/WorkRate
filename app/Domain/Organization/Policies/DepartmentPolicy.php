<?php

namespace App\Domain\Organization\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Services\CompanyContext;

class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('organization.view');
    }

    public function view(User $user, Department $department): bool
    {
        return $user->can('organization.view')
            && (int) $department->company_id === app(CompanyContext::class)->id();
    }

    public function create(User $user): bool
    {
        return $user->can('organization.manage');
    }

    public function update(User $user, Department $department): bool
    {
        return $user->can('organization.manage')
            && (int) $department->company_id === app(CompanyContext::class)->id();
    }

    public function delete(User $user, Department $department): bool
    {
        return $user->can('organization.manage')
            && (int) $department->company_id === app(CompanyContext::class)->id();
    }
}
