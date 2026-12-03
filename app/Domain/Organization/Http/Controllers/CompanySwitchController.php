<?php

namespace App\Domain\Organization\Http\Controllers;

use App\Domain\Identity\Models\Permission;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $memberCompanies = $user->activeCompanies()->orderBy('name')->get();
        $canAccessAllCompanies = $user->can(Permission::PLATFORM_ACCESS_ALL_COMPANIES);
        $allCompanies = $canAccessAllCompanies
            ? Company::query()->active()->orderBy('name')->get()
            : collect();

        return view('organization.companies.select', [
            'memberCompanies' => $memberCompanies,
            'allCompanies' => $allCompanies,
            'canAccessAllCompanies' => $canAccessAllCompanies,
            'activeCompanyId' => $request->session()->get(CompanyContext::SESSION_COMPANY_ID),
            'isImpersonating' => (bool) $request->session()->get(CompanyContext::SESSION_IMPERSONATING, false),
        ]);
    }

    public function switch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
        ], [
            'company_id.required' => 'Perusahaan wajib dipilih.',
            'company_id.integer' => 'Pilihan perusahaan tidak valid.',
        ]);

        $user = $request->user();
        $companyId = (int) $validated['company_id'];
        $company = Company::query()->active()->find($companyId);

        if ($company === null || ! $user->hasActiveCompanyMembership($companyId)) {
            abort(403, 'Anda bukan anggota aktif dari perusahaan tersebut.');
        }

        $previousCompanyId = $request->session()->get(CompanyContext::SESSION_COMPANY_ID);

        $request->session()->put(CompanyContext::SESSION_COMPANY_ID, $company->id);
        $request->session()->put(CompanyContext::SESSION_IMPERSONATING, false);

        AuditLogger::record(
            action: 'company.switched',
            auditable: $company,
            oldValues: $previousCompanyId ? ['company_id' => (int) $previousCompanyId] : null,
            newValues: ['company_id' => $company->id, 'company_code' => $company->code],
            companyId: $company->id,
            userId: $user->id,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('dashboard')
            ->with('success', "Perusahaan aktif diganti ke {$company->name}.");
    }
}
