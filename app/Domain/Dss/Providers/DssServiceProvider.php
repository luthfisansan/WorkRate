<?php

namespace App\Domain\Dss\Providers;

use App\Domain\Dss\SawCalculator;
use Illuminate\Support\ServiceProvider;

class DssServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SawCalculator::class);
    }

    public function boot(): void
    {
        //
    }
}
