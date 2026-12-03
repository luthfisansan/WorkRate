<?php

namespace App\Domain\Attendance\Policies;

use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Identity\Models\User;

class OvertimeRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('attendance.view')
            || $user->can('overtime.request')
            || $user->can('overtime.approve');
    }

    public function view(User $user, OvertimeRequest $overtimeRequest): bool
    {
        if ($user->can('overtime.approve') || $user->can('attendance.record')) {
            return true;
        }

        $actorEmployee = $user->employeeInActiveCompany();

        return $actorEmployee !== null && (int) $overtimeRequest->employee_id === (int) $actorEmployee->id;
    }

    public function create(User $user): bool
    {
        return $user->can('overtime.request') && $user->employeeInActiveCompany() !== null;
    }

    public function approve(User $user, OvertimeRequest $overtimeRequest): bool
    {
        $actorEmployee = $user->employeeInActiveCompany();

        if ($actorEmployee !== null && (int) $overtimeRequest->employee_id === (int) $actorEmployee->id) {
            return false;
        }

        if ($user->can('overtime.approve')) {
            return true;
        }

        return $actorEmployee !== null
            && $overtimeRequest->employee?->supervisorAt()?->id === $actorEmployee->id;
    }
}
