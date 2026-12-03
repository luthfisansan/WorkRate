<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\RbacCatalog;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permissionIdsByCode = [];

        foreach (RbacCatalog::permissions() as $code => $meta) {
            $permission = Permission::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $meta['name']],
            );

            $permissionIdsByCode[$code] = $permission->id;
        }

        // Rapikan kode role platform lama jika ada dari tahap sebelumnya
        Role::platformTemplates()
            ->where('code', 'platform_super_admin')
            ->update(['code' => RbacCatalog::ROLE_SUPER_ADMIN]);

        foreach (RbacCatalog::defaultRoles() as $code => $definition) {
            $role = Role::platformTemplates()
                ->where('code', $code)
                ->first();

            if ($role === null) {
                $role = Role::query()->create([
                    'company_id' => null,
                    'code' => $code,
                    'name' => $definition['name'],
                ]);
            } else {
                $role->update(['name' => $definition['name']]);
            }

            $permissionIds = array_values(array_map(
                static fn (string $permissionCode): int => $permissionIdsByCode[$permissionCode],
                $definition['permissions'],
            ));

            $role->permissions()->sync($permissionIds);
        }

        // Rapikan permission penilaian, SAW & audit yang diperbarui pada Tahap 7A/8/9 bila pernah ditanam sebelumnya
        Permission::query()
            ->whereIn('code', [
                'assessments.manage_templates',
                'assessments.manage_periods',
                'dss.view',
                'dss.calculate',
                'audit_logs.view',
            ])
            ->delete();

        // Pastikan perusahaan yang sudah terlanjur dibuat sebelum Stage 5/6/7A/7B/8/9 juga menerima permission baru bawaan
        $syncNewPermissions = [
            'tasks.assign' => [RbacCatalog::ROLE_COMPANY_ADMIN, RbacCatalog::ROLE_SUPERVISOR],
            'attendance.override_locked' => [RbacCatalog::ROLE_COMPANY_ADMIN],
            'assessments.templates.manage' => [RbacCatalog::ROLE_COMPANY_ADMIN, RbacCatalog::ROLE_HRD],
            'assessments.periods.manage' => [RbacCatalog::ROLE_COMPANY_ADMIN, RbacCatalog::ROLE_HRD],
            'assessments.override_locked' => [RbacCatalog::ROLE_COMPANY_ADMIN],
            'assessments.calculate' => [RbacCatalog::ROLE_COMPANY_ADMIN, RbacCatalog::ROLE_HRD],
            'assessments.view_ranking' => [RbacCatalog::ROLE_COMPANY_ADMIN, RbacCatalog::ROLE_HRD, RbacCatalog::ROLE_SUPERVISOR],
            'reports.view' => [RbacCatalog::ROLE_COMPANY_ADMIN, RbacCatalog::ROLE_HRD, RbacCatalog::ROLE_SUPERVISOR, RbacCatalog::ROLE_EMPLOYEE],
            'reports.export' => [RbacCatalog::ROLE_COMPANY_ADMIN, RbacCatalog::ROLE_HRD],
            'audit.view' => [RbacCatalog::ROLE_COMPANY_ADMIN, RbacCatalog::ROLE_HRD],
        ];

        foreach ($syncNewPermissions as $permissionCode => $roleCodes) {
            if (! isset($permissionIdsByCode[$permissionCode])) {
                continue;
            }

            $companyRoles = Role::query()
                ->whereNotNull('company_id')
                ->whereIn('code', $roleCodes)
                ->get();

            foreach ($companyRoles as $companyRole) {
                $companyRole->permissions()->syncWithoutDetaching([$permissionIdsByCode[$permissionCode]]);
            }
        }
    }
}
