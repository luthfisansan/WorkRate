<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Reporting\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class CompanyRoleManagementTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_COMPANY_ADMIN);
    }

    public function test_company_admin_can_create_update_and_delete_company_role_with_audit_logs(): void
    {
        $employeesView = Permission::query()->where('code', 'employees.view')->firstOrFail();
        $tasksView = Permission::query()->where('code', 'tasks.view')->firstOrFail();

        $createResponse = $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('company.roles.store'), [
                'name' => 'Kepala Divisi',
                'code' => 'division_head',
                'permission_ids' => [$employeesView->id],
            ]);

        $createResponse->assertRedirect(route('company.roles.index'));

        $createdRole = Role::query()
            ->where('company_id', $this->companyA->id)
            ->where('code', 'division_head')
            ->firstOrFail();

        $this->assertSame([$employeesView->id], $createdRole->permissions()->pluck('permissions.id')->all());

        $createAudit = AuditLog::query()
            ->where('action', 'role.created')
            ->where('company_id', $this->companyA->id)
            ->where('auditable_id', $createdRole->id)
            ->first();

        $this->assertNotNull($createAudit);
        $this->assertSame(['employees.view'], $createAudit->new_values['permissions'] ?? null);

        $updateResponse = $this->actingInCompany($this->userA, $this->companyA)
            ->put(route('company.roles.update', $createdRole), [
                'name' => 'Kepala Divisi Senior',
                'code' => 'division_head',
                'permission_ids' => [$employeesView->id, $tasksView->id],
            ]);

        $updateResponse->assertRedirect(route('company.roles.index'));
        $this->assertSame('Kepala Divisi Senior', $createdRole->fresh()->name);

        $updateAudit = AuditLog::query()
            ->where('action', 'role.updated')
            ->where('company_id', $this->companyA->id)
            ->where('auditable_id', $createdRole->id)
            ->first();

        $this->assertNotNull($updateAudit);
        $this->assertSame(['employees.view'], $updateAudit->old_values['permissions'] ?? null);
        $this->assertSame(['employees.view', 'tasks.view'], $updateAudit->new_values['permissions'] ?? null);

        $deleteResponse = $this->actingInCompany($this->userA, $this->companyA)
            ->delete(route('company.roles.destroy', $createdRole));

        $deleteResponse->assertRedirect(route('company.roles.index'));
        $this->assertNull(Role::query()->find($createdRole->id));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.deleted',
            'company_id' => $this->companyA->id,
            'auditable_id' => $createdRole->id,
        ]);
    }

    public function test_company_admin_cannot_delete_role_still_assigned_to_member(): void
    {
        $adminRoleA = Role::query()
            ->where('company_id', $this->companyA->id)
            ->where('code', RbacCatalog::ROLE_COMPANY_ADMIN)
            ->firstOrFail();

        $response = $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('company.roles.index'))
            ->delete(route('company.roles.destroy', $adminRoleA));

        $response->assertRedirect(route('company.roles.index'));
        $response->assertSessionHas('error');
        $this->assertNotNull(Role::query()->find($adminRoleA->id));
    }

    public function test_admin_company_a_cannot_view_edit_update_or_delete_company_b_roles(): void
    {
        $roleB = Role::query()->create([
            'company_id' => $this->companyB->id,
            'name' => 'Role Rahasia PT B',
            'code' => 'secret_role_b',
        ]);

        $platformRole = Role::platformTemplates()
            ->where('code', RbacCatalog::ROLE_HRD)
            ->firstOrFail();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.roles.index'))
            ->assertOk()
            ->assertDontSeeText('Role Rahasia PT B');

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.roles.edit', $roleB))
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->put(route('company.roles.update', $roleB), [
                'name' => 'Diubah PT A',
                'code' => 'secret_role_b',
                'permission_ids' => [],
            ])
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->delete(route('company.roles.destroy', $roleB))
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.roles.edit', $platformRole))
            ->assertNotFound();

        $this->assertSame('Role Rahasia PT B', $roleB->fresh()->name);
    }

    public function test_company_role_cannot_be_assigned_platform_access_all_companies_permission(): void
    {
        $platformPermission = Permission::query()
            ->where('code', Permission::PLATFORM_ACCESS_ALL_COMPANIES)
            ->firstOrFail();

        $response = $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('company.roles.create'))
            ->post(route('company.roles.store'), [
                'name' => 'Role Ilegal',
                'code' => 'illegal_role',
                'permission_ids' => [$platformPermission->id],
            ]);

        $response->assertRedirect(route('company.roles.create'));
        $response->assertSessionHasErrors(['permission_ids.0']);
    }

    public function test_user_without_roles_manage_permission_receives_403(): void
    {
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('company.roles.index'))
            ->assertForbidden();

        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('company.roles.store'), [
                'name' => 'Test',
                'code' => 'test_role',
            ])
            ->assertForbidden();
    }
}
