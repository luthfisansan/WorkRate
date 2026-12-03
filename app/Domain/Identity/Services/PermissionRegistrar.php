<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\User;

class PermissionRegistrar
{
    /**
     * Cache permission per-request berdasarkan "user_id:company_id".
     *
     * @var array<string, array<string, true>>
     */
    private array $companyPermissionsCache = [];

    /**
     * Cache permission platform per-request berdasarkan user_id.
     *
     * @var array<int, array<string, true>>
     */
    private array $platformPermissionsCache = [];

    public function hasCompanyPermission(User $user, int $companyId, string $permissionCode): bool
    {
        $permissions = $this->getCompanyPermissions($user, $companyId);

        return isset($permissions[$permissionCode]);
    }

    /**
     * @return array<string, true>
     */
    public function getCompanyPermissions(User $user, int $companyId): array
    {
        $cacheKey = $user->id.':'.$companyId;

        if (isset($this->companyPermissionsCache[$cacheKey])) {
            return $this->companyPermissionsCache[$cacheKey];
        }

        $codes = Permission::query()
            ->select('permissions.code')
            ->distinct()
            ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
            ->join('company_user_roles', 'company_user_roles.role_id', '=', 'roles.id')
            ->join('company_users', 'company_users.id', '=', 'company_user_roles.company_user_id')
            ->where('company_users.user_id', $user->id)
            ->where('company_users.company_id', $companyId)
            ->where('company_users.status', CompanyUser::STATUS_ACTIVE)
            ->where('roles.company_id', $companyId)
            ->pluck('permissions.code')
            ->all();

        $this->companyPermissionsCache[$cacheKey] = array_fill_keys($codes, true);

        return $this->companyPermissionsCache[$cacheKey];
    }

    public function hasPlatformPermission(User $user, string $permissionCode): bool
    {
        $permissions = $this->getPlatformPermissions($user);

        return isset($permissions[$permissionCode]);
    }

    /**
     * @return array<string, true>
     */
    public function getPlatformPermissions(User $user): array
    {
        if (isset($this->platformPermissionsCache[$user->id])) {
            return $this->platformPermissionsCache[$user->id];
        }

        $codes = Permission::query()
            ->select('permissions.code')
            ->distinct()
            ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
            ->join('user_roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $user->id)
            ->whereNull('roles.company_id')
            ->pluck('permissions.code')
            ->all();

        $this->platformPermissionsCache[$user->id] = array_fill_keys($codes, true);

        return $this->platformPermissionsCache[$user->id];
    }

    public function flush(): void
    {
        $this->companyPermissionsCache = [];
        $this->platformPermissionsCache = [];
    }
}
