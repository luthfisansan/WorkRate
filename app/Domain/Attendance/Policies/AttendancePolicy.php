<?php

namespace App\Domain\Attendance\Policies;

use App\Domain\Attendance\Models\Attendance;
use App\Domain\Identity\Models\User;

class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('attendance.view') || $user->can('attendance.record');
    }

    public function view(User $user, Attendance $attendance): bool
    {
        if ($user->can('attendance.record') || $user->can('reports.view')) {
            return true;
        }

        if (! $user->can('attendance.view')) {
            return false;
        }

        $actorEmployee = $user->employeeInActiveCompany();

        if ($actorEmployee === null) {
            return false;
        }

        if ((int) $attendance->employee_id === (int) $actorEmployee->id) {
            return true;
        }

        return $attendance->employee?->supervisorAt()?->id === $actorEmployee->id;
    }

    public function record(User $user): bool
    {
        return $user->can('attendance.record');
    }
}
