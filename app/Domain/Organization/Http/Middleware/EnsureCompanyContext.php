<?php

namespace App\Domain\Organization\Http\Middleware;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Services\PermissionRegistrar;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Organization\Services\PostgresRlsManager;
use App\Domain\Reporting\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyContext
{
    public function __construct(private readonly CompanyContext $companyContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $rlsManager = app(PostgresRlsManager::class);
        $rlsManager->setUser($user->id);

        try {
            $sessionCompanyId = $request->session()->get(CompanyContext::SESSION_COMPANY_ID);
            $isImpersonating = (bool) $request->session()->get(CompanyContext::SESSION_IMPERSONATING, false);

            if ($sessionCompanyId === null) {
                return $this->resolveInitialCompany($request, $next);
            }

            $companyId = (int) $sessionCompanyId;
            $company = Company::query()->active()->find($companyId);

            if ($isImpersonating) {
                if (! $user->can(Permission::PLATFORM_ACCESS_ALL_COMPANIES) || $company === null) {
                    $this->clearSessionContext($request);
                    abort(403, 'Anda tidak memiliki izin akses lintas perusahaan untuk perusahaan ini.');
                }

                $this->companyContext->set($company, true);

                try {
                    $response = $next($request);
                } finally {
                    AuditLogger::record(
                        action: 'platform.impersonated_request',
                        auditable: $company,
                        newValues: [
                            'method' => $request->method(),
                            'path' => $request->path(),
                            'route' => $request->route()?->getName(),
                        ],
                        companyId: $company->id,
                        userId: $user->id,
                        ipAddress: $request->ip(),
                    );
                    $this->companyContext->clear();
                }

                return $response;
            }

            if ($company === null || ! $user->hasActiveCompanyMembership($companyId)) {
                $this->clearSessionContext($request);
                abort(403, 'Anda bukan anggota aktif dari perusahaan yang dipilih.');
            }

            $this->companyContext->set($company, false);

            try {
                return $next($request);
            } finally {
                $this->companyContext->clear();
            }
        } finally {
            $rlsManager->reset();
        }
    }

    private function resolveInitialCompany(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $activeCompanies = $user->activeCompanies()->get();

        if ($activeCompanies->count() === 1) {
            $company = $activeCompanies->first();
            $request->session()->put(CompanyContext::SESSION_COMPANY_ID, $company->id);
            $request->session()->put(CompanyContext::SESSION_IMPERSONATING, false);
            $this->companyContext->set($company, false);

            try {
                return $next($request);
            } finally {
                $this->companyContext->clear();
            }
        }

        if ($activeCompanies->count() > 1 || $user->can(Permission::PLATFORM_ACCESS_ALL_COMPANIES)) {
            if ($request->expectsJson()) {
                abort(403, 'Perusahaan aktif belum dipilih.');
            }

            return redirect()->route('company.select');
        }

        abort(403, 'Anda belum memiliki keanggotaan perusahaan yang aktif.');
    }

    private function clearSessionContext(Request $request): void
    {
        $request->session()->forget([
            CompanyContext::SESSION_COMPANY_ID,
            CompanyContext::SESSION_IMPERSONATING,
        ]);
        $this->companyContext->clear();
        app(PermissionRegistrar::class)->flush();
    }
}
