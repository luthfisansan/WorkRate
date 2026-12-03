<?php

namespace App\Domain\Attendance\Policies;

use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Identity\Models\User;

class WorkSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('attendance.view') || $user->can('attendance.manage_schedules');
    }

    public function view(User $user, WorkSchedule $workSchedule): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('attendance.manage_schedules');
    }

    public function update(User $user, WorkSchedule $workSchedule): bool
    {
        return $user->can('attendance.manage_schedules');
    }

    public function delete(User $user, WorkSchedule $workSchedule): bool
    {
        return $user->can('attendance.manage_schedules');
    }

    public function assign(User $user): bool
    {
        return $user->can('attendance.manage_schedules');
    }
}
