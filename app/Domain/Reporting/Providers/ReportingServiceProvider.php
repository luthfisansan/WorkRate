<?php

namespace App\Domain\Reporting\Providers;

use App\Domain\Reporting\Console\Commands\CleanupExpiredReportsCommand;
use App\Domain\Reporting\Models\GeneratedReport;
use App\Domain\Reporting\Policies\GeneratedReportPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(GeneratedReport::class, GeneratedReportPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                CleanupExpiredReportsCommand::class,
            ]);
        }
    }
}
