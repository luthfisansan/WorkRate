<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Reporting\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class CompanyMemberManagementTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_COMPANY_ADMIN);
    }

    public function test_company_admin_can_create_new_user_member_with_role_and_audit_log(): void
    {
        $hrdRoleA = Role::query()
            ->where('company_id', $this->companyA->id)
            ->where('code', RbacCatalog::ROLE_HRD)
            ->firstOrFail();

        $response = $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('company.members.store'), [
                'mode' => 'new_account',
                'name' => 'Rizky Hidayat',
                'email' => 'rizky@nusantara.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'status' => CompanyUser::STATUS_ACTIVE,
                'role_ids' => [$hrdRoleA->id],
            ]);

        $response->assertRedirect(route('company.members.index'));

        $createdUser = User::query()->where('email', 'rizky@nusantara.test')->firstOrFail();
        $membership = CompanyUser::query()
            ->where('company_id', $this->companyA->id)
            ->where('user_id', $createdUser->id)
            ->firstOrFail();

        $this->assertSame(CompanyUser::STATUS_ACTIVE, $membership->status);
        $this->assertSame(['hrd'], $membership->roles()->pluck('code')->all());

        $audit = AuditLog::query()
            ->where('action', 'company_member.added')
            ->where('company_id', $this->companyA->id)
            ->where('auditable_id', $membership->id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame(['hrd'], $audit->new_values['role_codes'] ?? null);
    }

    public function test_company_admin_can_attach_existing_user_by_email_and_rejects_duplicate_membership(): void
    {
        $employeeRoleA = Role::query()
            ->where('company_id', $this->companyA->id)
            ->where('code', RbacCatalog::ROLE_EMPLOYEE)
            ->firstOrFail();

        // userB sudah ada di platform (anggota PT B), belum di PT A
        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.members.create'))
            ->assertOk()
            ->assertDontSeeText($this->userB->email);

        $response = $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('company.members.store'), [
                'mode' => 'existing_user',
                'existing_email' => $this->userB->email,
                'status' => CompanyUser::STATUS_ACTIVE,
                'role_ids' => [$employeeRoleA->id],
            ]);

        $response->assertRedirect(route('company.members.index'));
        $this->assertDatabaseHas('company_users', [
            'company_id' => $this->companyA->id,
            'user_id' => $this->userB->id,
            'status' => CompanyUser::STATUS_ACTIVE,
        ]);

        // Menambahkan email yang sama lagi ke PT A ditolak
        $duplicate = $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('company.members.create'))
            ->post(route('company.members.store'), [
                'mode' => 'existing_user',
                'existing_email' => $this->userB->email,
                'status' => CompanyUser::STATUS_ACTIVE,
                'role_ids' => [$employeeRoleA->id],
            ]);

        $duplicate->assertRedirect(route('company.members.create'));
        $duplicate->assertSessionHasErrors(['existing_email']);
    }

    public function test_company_admin_can_update_member_status_and_roles_with_audit_log(): void
    {
        $targetUser = User::factory()->create(['name' => 'Bagus Setiawan']);
        $membership = $this->assignCompanyRole($targetUser, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        $supervisorRoleA = Role::query()
            ->where('company_id', $this->companyA->id)
            ->where('code', RbacCatalog::ROLE_SUPERVISOR)
            ->firstOrFail();

        $response = $this->actingInCompany($this->userA, $this->companyA)
            ->put(route('company.members.update', $membership), [
                'status' => CompanyUser::STATUS_SUSPENDED,
                'role_ids' => [$supervisorRoleA->id],
            ]);

        $response->assertRedirect(route('company.members.index'));

        $membership->refresh();
        $this->assertSame(CompanyUser::STATUS_SUSPENDED, $membership->status);
        $this->assertSame(['supervisor'], $membership->roles()->pluck('code')->all());

        $audit = AuditLog::query()
            ->where('action', 'company_member.updated')
            ->where('company_id', $this->companyA->id)
            ->where('auditable_id', $membership->id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('active', $audit->old_values['status'] ?? null);
        $this->assertSame(['employee'], $audit->old_values['role_codes'] ?? null);
        $this->assertSame('suspended', $audit->new_values['status'] ?? null);
        $this->assertSame(['supervisor'], $audit->new_values['role_codes'] ?? null);
    }

    public function test_admin_company_a_cannot_view_edit_or_assign_company_b_member_or_roles(): void
    {
        $memberB = CompanyUser::query()
            ->where('company_id', $this->companyB->id)
            ->where('user_id', $this->userB->id)
            ->firstOrFail();

        $memberA = CompanyUser::query()
            ->where('company_id', $this->companyA->id)
            ->where('user_id', $this->userA->id)
            ->firstOrFail();

        $roleB = Role::query()
            ->where('company_id', $this->companyB->id)
            ->where('code', RbacCatalog::ROLE_HRD)
            ->firstOrFail();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.members.index'))
            ->assertOk()
            ->assertDontSeeText($this->userB->email);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.members.edit', $memberB))
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->put(route('company.members.update', $memberB), [
                'status' => CompanyUser::STATUS_INACTIVE,
                'role_ids' => [],
            ])
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('company.members.edit', $memberA))
            ->put(route('company.members.update', $memberA), [
                'status' => CompanyUser::STATUS_ACTIVE,
                'role_ids' => [$roleB->id],
            ])
            ->assertSessionHasErrors(['role_ids.0']);
    }

    public function test_user_without_users_manage_permission_receives_403(): void
    {
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.members.index'))
            ->assertForbidden();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.members.create'))
            ->assertForbidden();
    }
}
