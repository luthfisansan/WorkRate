<?php

namespace App\Domain\Employee\Providers;

use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Employee\Policies\EmployeePolicy;
use App\Domain\Employee\Policies\EmployeeSupervisorPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class EmployeeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(EmployeeSupervisor::class, EmployeeSupervisorPolicy::class);
    }
}
