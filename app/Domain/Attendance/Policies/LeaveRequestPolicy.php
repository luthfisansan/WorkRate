<?php

namespace App\Domain\Attendance\Policies;

use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Identity\Models\User;

class LeaveRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('attendance.view')
            || $user->can('leave.request')
            || $user->can('leave.approve');
    }

    public function view(User $user, LeaveRequest $leaveRequest): bool
    {
        if ($user->can('leave.approve') || $user->can('attendance.record')) {
            return true;
        }

        $actorEmployee = $user->employeeInActiveCompany();

        return $actorEmployee !== null && (int) $leaveRequest->employee_id === (int) $actorEmployee->id;
    }

    public function create(User $user): bool
    {
        return $user->can('leave.request') && $user->employeeInActiveCompany() !== null;
    }

    public function approve(User $user, LeaveRequest $leaveRequest): bool
    {
        $actorEmployee = $user->employeeInActiveCompany();

        if ($actorEmployee !== null && (int) $leaveRequest->employee_id === (int) $actorEmployee->id) {
            return false;
        }

        if ($user->can('leave.approve')) {
            return true;
        }

        return $actorEmployee !== null
            && $leaveRequest->employee?->supervisorAt()?->id === $actorEmployee->id;
    }
}
