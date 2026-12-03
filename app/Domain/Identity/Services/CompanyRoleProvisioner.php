<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\PostgresRlsManager;

class CompanyRoleProvisioner
{
    public function provisionForCompany(Company $company): void
    {
        app(PostgresRlsManager::class)->runWith($company->id, null, true, function () use ($company): void {
            $templateRoles = Role::platformTemplates()
                ->whereIn('code', RbacCatalog::COMPANY_DEFAULT_ROLE_CODES)
                ->with('permissions:id')
                ->get();

            foreach ($templateRoles as $templateRole) {
                $companyRole = Role::query()->firstOrCreate(
                    [
                        'company_id' => $company->id,
                        'code' => $templateRole->code,
                    ],
                    [
                        'name' => $templateRole->name,
                    ],
                );

                $permissionIds = $templateRole->permissions->pluck('id')->all();

                if ($permissionIds !== []) {
                    $companyRole->permissions()->syncWithoutDetaching($permissionIds);
                }
            }
        });
    }
}
