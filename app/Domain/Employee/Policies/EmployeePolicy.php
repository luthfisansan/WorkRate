<?php

namespace App\Domain\Employee\Policies;

use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('employees.view');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $user->can('employees.view')
            && (int) $employee->company_id === app(CompanyContext::class)->id();
    }

    public function create(User $user): bool
    {
        return $user->can('employees.manage');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->can('employees.manage')
            && (int) $employee->company_id === app(CompanyContext::class)->id();
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->can('employees.manage')
            && (int) $employee->company_id === app(CompanyContext::class)->id();
    }
}
