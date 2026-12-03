<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Http\Requests\StoreCompanyMemberRequest;
use App\Domain\Identity\Http\Requests\UpdateCompanyMemberRequest;
use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\PermissionRegistrar;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompanyMemberController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $members = CompanyUser::forActiveCompany()
            ->with([
                'user:id,name,email,is_active',
                'roles:id,name,code',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.Str::lower($search).'%';
                $query->whereHas('user', function ($userQuery) use ($needle): void {
                    $userQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
                });
            })
            ->when(
                in_array($status, [
                    CompanyUser::STATUS_ACTIVE,
                    CompanyUser::STATUS_INACTIVE,
                    CompanyUser::STATUS_SUSPENDED,
                ], true),
                fn ($query) => $query->where('status', $status),
            )
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('identity.members.index', [
            'members' => $members,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        $roles = Role::forActiveCompany()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view('identity.members.create', [
            'roles' => $roles,
        ]);
    }

    public function store(
        StoreCompanyMemberRequest $request,
        CompanyContext $companyContext,
        PermissionRegistrar $registrar,
    ): RedirectResponse {
        $validated = $request->validated();
        $companyId = $companyContext->id();

        /** @var CompanyUser $member */
        $member = DB::transaction(function () use ($validated, $companyId, $request): CompanyUser {
            if ($validated['mode'] === 'new_account') {
                $user = User::query()->create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => $validated['password'],
                ]);
                $user->forceFill([
                    'is_active' => true,
                    'email_verified_at' => now(),
                ])->save();
            } else {
                $user = User::query()
                    ->where('email', $validated['existing_email'])
                    ->firstOrFail();
            }

            $member = CompanyUser::query()->create([
                'company_id' => $companyId,
                'user_id' => $user->id,
                'status' => $validated['status'],
            ]);

            $roleIds = array_map('intval', $validated['role_ids'] ?? []);
            $member->roles()->sync($roleIds);
            $member->load('roles:id,code');

            AuditLogger::record(
                action: 'company_member.added',
                auditable: $member,
                newValues: [
                    'mode' => $validated['mode'],
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'status' => $member->status,
                    'role_codes' => $member->roles->pluck('code')->values()->all(),
                ],
                companyId: $companyId,
                ipAddress: $request->ip(),
            );

            return $member;
        });

        $registrar->flush();

        return redirect()
            ->route('company.members.index')
            ->with('success', "Anggota {$member->user->name} berhasil ditambahkan ke perusahaan.");
    }

    public function edit(CompanyUser $member): View
    {
        $member->load(['user:id,name,email,is_active', 'roles:id,name,code']);

        $roles = Role::forActiveCompany()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view('identity.members.edit', [
            'member' => $member,
            'roles' => $roles,
        ]);
    }

    public function update(
        UpdateCompanyMemberRequest $request,
        CompanyUser $member,
        CompanyContext $companyContext,
        PermissionRegistrar $registrar,
    ): RedirectResponse {
        $validated = $request->validated();
        $member->loadMissing(['user:id,name,email', 'roles:id,code']);

        $oldValues = [
            'status' => $member->status,
            'role_codes' => $member->roles->pluck('code')->values()->all(),
        ];

        DB::transaction(function () use ($member, $validated, $oldValues, $companyContext, $request): void {
            $member->update([
                'status' => $validated['status'],
            ]);

            $roleIds = array_map('intval', $validated['role_ids'] ?? []);
            $member->roles()->sync($roleIds);
            $member->load('roles:id,code');

            $newValues = [
                'status' => $member->status,
                'role_codes' => $member->roles->pluck('code')->values()->all(),
            ];

            AuditLogger::record(
                action: 'company_member.updated',
                auditable: $member,
                oldValues: $oldValues,
                newValues: $newValues,
                companyId: $companyContext->id(),
                ipAddress: $request->ip(),
            );
        });

        $registrar->flush();

        return redirect()
            ->route('company.members.index')
            ->with('success', "Data keanggotaan {$member->user->name} berhasil diperbarui.");
    }
}
