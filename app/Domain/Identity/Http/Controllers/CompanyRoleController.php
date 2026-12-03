<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Http\Requests\StoreCompanyRoleRequest;
use App\Domain\Identity\Http\Requests\UpdateCompanyRoleRequest;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Services\PermissionRegistrar;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompanyRoleController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $roles = Role::forActiveCompany()
            ->withCount(['permissions', 'companyUsers'])
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.Str::lower($search).'%';
                $query->where(function ($roleQuery) use ($needle): void {
                    $roleQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(code) LIKE ?', [$needle]);
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('identity.roles.index', [
            'roles' => $roles,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('identity.roles.create', [
            'permissionGroups' => $this->permissionGroups(),
        ]);
    }

    public function store(
        StoreCompanyRoleRequest $request,
        CompanyContext $companyContext,
        PermissionRegistrar $registrar,
    ): RedirectResponse {
        $validated = $request->validated();
        $companyId = $companyContext->id();

        /** @var Role $role */
        $role = DB::transaction(function () use ($validated, $companyId, $request): Role {
            $role = Role::query()->create([
                'company_id' => $companyId,
                'name' => $validated['name'],
                'code' => $validated['code'],
            ]);

            $permissionIds = array_map('intval', $validated['permission_ids'] ?? []);
            $role->permissions()->sync($permissionIds);
            $role->load('permissions:id,code');

            AuditLogger::record(
                action: 'role.created',
                auditable: $role,
                newValues: [
                    'name' => $role->name,
                    'code' => $role->code,
                    'permissions' => $role->permissions->pluck('code')->values()->all(),
                ],
                companyId: $companyId,
                ipAddress: $request->ip(),
            );

            return $role;
        });

        $registrar->flush();

        return redirect()
            ->route('company.roles.index')
            ->with('success', "Role \"{$role->name}\" berhasil dibuat.");
    }

    public function edit(Role $role): View
    {
        $role->load('permissions:id,code');

        return view('identity.roles.edit', [
            'role' => $role,
            'permissionGroups' => $this->permissionGroups(),
            'selectedPermissionIds' => $role->permissions->pluck('id')->all(),
        ]);
    }

    public function update(
        UpdateCompanyRoleRequest $request,
        Role $role,
        CompanyContext $companyContext,
        PermissionRegistrar $registrar,
    ): RedirectResponse {
        $validated = $request->validated();
        $role->loadMissing('permissions:id,code');

        $oldValues = [
            'name' => $role->name,
            'code' => $role->code,
            'permissions' => $role->permissions->pluck('code')->values()->all(),
        ];

        DB::transaction(function () use ($role, $validated, $oldValues, $companyContext, $request): void {
            $role->update([
                'name' => $validated['name'],
                'code' => $validated['code'],
            ]);

            $permissionIds = array_map('intval', $validated['permission_ids'] ?? []);
            $role->permissions()->sync($permissionIds);
            $role->load('permissions:id,code');

            AuditLogger::record(
                action: 'role.updated',
                auditable: $role,
                oldValues: $oldValues,
                newValues: [
                    'name' => $role->name,
                    'code' => $role->code,
                    'permissions' => $role->permissions->pluck('code')->values()->all(),
                ],
                companyId: $companyContext->id(),
                ipAddress: $request->ip(),
            );
        });

        $registrar->flush();

        return redirect()
            ->route('company.roles.index')
            ->with('success', "Role \"{$role->name}\" berhasil diperbarui.");
    }

    public function destroy(
        Request $request,
        Role $role,
        CompanyContext $companyContext,
        PermissionRegistrar $registrar,
    ): RedirectResponse {
        if ($role->companyUsers()->exists()) {
            return back()->with(
                'error',
                "Role \"{$role->name}\" tidak dapat dihapus karena masih digunakan oleh anggota perusahaan."
            );
        }

        $role->loadMissing('permissions:id,code');
        $oldValues = [
            'name' => $role->name,
            'code' => $role->code,
            'permissions' => $role->permissions->pluck('code')->values()->all(),
        ];

        DB::transaction(function () use ($role, $oldValues, $companyContext, $request): void {
            AuditLogger::record(
                action: 'role.deleted',
                auditable: $role,
                oldValues: $oldValues,
                companyId: $companyContext->id(),
                ipAddress: $request->ip(),
            );

            $role->permissions()->detach();
            $role->delete();
        });

        $registrar->flush();

        return redirect()
            ->route('company.roles.index')
            ->with('success', "Role \"{$role->name}\" berhasil dihapus.");
    }

    /**
     * @return Collection<string, array{label: string, permissions: Collection<int, Permission>}>
     */
    private function permissionGroups(): Collection
    {
        $labels = RbacCatalog::moduleLabels();

        $permissions = Permission::query()
            ->where('code', '!=', Permission::PLATFORM_ACCESS_ALL_COMPANIES)
            ->orderBy('code')
            ->get(['id', 'name', 'code']);

        return $permissions
            ->groupBy(static fn (Permission $permission): string => $permission->moduleKey())
            ->map(static fn (Collection $items, string $module): array => [
                'label' => $labels[$module] ?? ucfirst($module),
                'permissions' => $items,
            ]);
    }
}
