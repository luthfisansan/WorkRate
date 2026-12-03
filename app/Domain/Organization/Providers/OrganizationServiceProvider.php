<?php

namespace App\Domain\Organization\Providers;

use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Policies\DepartmentPolicy;
use App\Domain\Organization\Policies\PositionPolicy;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class OrganizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CompanyContext::class, function (): CompanyContext {
            return new CompanyContext;
        });
    }

    public function boot(): void
    {
        Gate::policy(Department::class, DepartmentPolicy::class);
        Gate::policy(Position::class, PositionPolicy::class);
    }
}
