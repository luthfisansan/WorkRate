<?php

namespace App\Domain\Employee\Policies;

use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;

class EmployeeSupervisorPolicy
{
    public function create(User $user): bool
    {
        return $user->can('employees.manage');
    }

    public function delete(User $user, EmployeeSupervisor $assignment): bool
    {
        return $user->can('employees.manage')
            && (int) $assignment->company_id === app(CompanyContext::class)->id();
    }
}
