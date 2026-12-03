<?php

namespace App\Domain\Identity\Providers;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\PermissionRegistrar;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PermissionRegistrar::class, static fn (): PermissionRegistrar => new PermissionRegistrar);
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::transliterate(Str::lower($request->string('email')).'|'.$request->ip())
            );
        });

        Gate::before(function (User $user, string $ability): ?bool {
            if (! $user->isActive()) {
                return false;
            }

            $registrar = app(PermissionRegistrar::class);

            if ($ability === Permission::PLATFORM_ACCESS_ALL_COMPANIES) {
                return $registrar->hasPlatformPermission($user, $ability);
            }

            if (! str_contains($ability, '.')) {
                return null;
            }

            $companyContext = app(CompanyContext::class);
            $companyId = $companyContext->id();

            if ($companyId === null) {
                return false;
            }

            if ($companyContext->isImpersonating() && $registrar->hasPlatformPermission($user, Permission::PLATFORM_ACCESS_ALL_COMPANIES)) {
                return true;
            }

            return $registrar->hasCompanyPermission($user, $companyId, $ability);
        });
    }
}
