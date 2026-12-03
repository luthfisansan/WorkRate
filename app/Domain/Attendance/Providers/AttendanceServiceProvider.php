<?php

namespace App\Domain\Attendance\Providers;

use App\Domain\Attendance\Contracts\LockedPeriodChecker;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\EmployeeSchedule;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Attendance\Policies\AttendancePolicy;
use App\Domain\Attendance\Policies\LeaveRequestPolicy;
use App\Domain\Attendance\Policies\OvertimeRequestPolicy;
use App\Domain\Attendance\Policies\WorkSchedulePolicy;
use App\Domain\Attendance\Services\DatabaseLockedPeriodChecker;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AttendanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LockedPeriodChecker::class, DatabaseLockedPeriodChecker::class);
    }

    public function boot(): void
    {
        Gate::policy(WorkSchedule::class, WorkSchedulePolicy::class);
        Gate::policy(EmployeeSchedule::class, WorkSchedulePolicy::class);
        Gate::policy(Attendance::class, AttendancePolicy::class);
        Gate::policy(LeaveRequest::class, LeaveRequestPolicy::class);
        Gate::policy(OvertimeRequest::class, OvertimeRequestPolicy::class);
    }
}
