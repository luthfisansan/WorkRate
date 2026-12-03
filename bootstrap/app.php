<?php

use App\Domain\Identity\Http\Middleware\EnsurePermission;
use App\Domain\Organization\Http\Middleware\EnsureCompanyContext;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeadersMiddleware::class);

        $middleware->alias([
            'company.context' => EnsureCompanyContext::class,
            'permission' => EnsurePermission::class,
        ]);

        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            EnsureCompanyContext::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
