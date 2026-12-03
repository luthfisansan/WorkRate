<?php

namespace App\Domain\Organization\Http\Controllers;

use App\Domain\Identity\Models\Permission;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Organization\Services\PostgresRlsManager;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PlatformImpersonationController extends Controller
{
    public function store(Request $request, PostgresRlsManager $rlsManager): RedirectResponse
    {
        $rlsManager->runWith(null, $request->user()?->id, false, function (): void {
            Gate::authorize(Permission::PLATFORM_ACCESS_ALL_COMPANIES);
        });

        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
        ], [
            'company_id.required' => 'Perusahaan wajib dipilih.',
            'company_id.integer' => 'Pilihan perusahaan tidak valid.',
        ]);

        $company = Company::query()->active()->find((int) $validated['company_id']);

        if ($company === null) {
            return back()->withErrors([
                'company_id' => 'Perusahaan tidak ditemukan atau tidak aktif.',
            ]);
        }

        $request->session()->put(CompanyContext::SESSION_COMPANY_ID, $company->id);
        $request->session()->put(CompanyContext::SESSION_IMPERSONATING, true);

        $rlsManager->runWith($company->id, $request->user()->id, true, function () use ($company, $request): void {
            AuditLogger::record(
                action: 'platform.impersonate_started',
                auditable: $company,
                newValues: [
                    'company_id' => $company->id,
                    'company_code' => $company->code,
                ],
                companyId: $company->id,
                userId: $request->user()->id,
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('dashboard')
            ->with('warning', "Mode Super Admin aktif untuk {$company->name}. Seluruh aksi tercatat di audit log.");
    }

    public function destroy(Request $request, PostgresRlsManager $rlsManager): RedirectResponse
    {
        $companyId = $request->session()->get(CompanyContext::SESSION_COMPANY_ID);
        $isImpersonating = (bool) $request->session()->get(CompanyContext::SESSION_IMPERSONATING, false);

        if ($isImpersonating && $companyId !== null) {
            $company = Company::query()->find((int) $companyId);

            $rlsManager->runWith((int) $companyId, $request->user()?->id, true, function () use ($company, $companyId, $request): void {
                AuditLogger::record(
                    action: 'platform.impersonate_ended',
                    auditable: $company,
                    oldValues: ['company_id' => (int) $companyId],
                    companyId: (int) $companyId,
                    userId: $request->user()?->id,
                    ipAddress: $request->ip(),
                );
            });
        }

        $request->session()->forget([
            CompanyContext::SESSION_COMPANY_ID,
            CompanyContext::SESSION_IMPERSONATING,
        ]);

        return redirect()
            ->route('company.select')
            ->with('info', 'Anda telah keluar dari mode impersonate Super Admin.');
    }
}
