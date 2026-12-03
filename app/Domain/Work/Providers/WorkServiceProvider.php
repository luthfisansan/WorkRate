<?php

namespace App\Domain\Work\Providers;

use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Policies\ProjectPolicy;
use App\Domain\Work\Policies\TaskPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class WorkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
    }
}
