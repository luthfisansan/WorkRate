<?php

namespace Tests\Feature\Employee;

use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Reporting\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected Department $deptA;

    protected Position $posA;

    protected Department $deptB;

    protected Position $posB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_HRD);

        [$this->deptA, $this->posA] = $this->inCompany($this->companyA, fn (): array => [
            Department::factory()->create(['name' => 'Teknologi', 'code' => 'TECH']),
            Position::factory()->create(['name' => 'Engineer', 'code' => 'ENG']),
        ]);

        [$this->deptB, $this->posB] = $this->inCompany($this->companyB, fn (): array => [
            Department::factory()->create(['name' => 'Operasional', 'code' => 'OPS']),
            Position::factory()->create(['name' => 'Staf Ops', 'code' => 'STF']),
        ]);
    }

    public function test_assigning_department_or_position_from_company_b_is_rejected_by_validation_and_database(): void
    {
        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('employees.create'))
            ->post(route('employees.store'), [
                'name' => 'Karyawan Lintas Tenant',
                'employee_number' => 'NST-901',
                'department_id' => $this->deptB->id,
                'position_id' => $this->posB->id,
                'join_date' => '2025-01-10',
                'employment_status' => Employee::STATUS_ACTIVE,
            ])
            ->assertRedirect(route('employees.create'))
            ->assertSessionHasErrors(['department_id', 'position_id']);

        try {
            DB::table('employees')->insert([
                'company_id' => $this->companyA->id,
                'user_id' => null,
                'name' => 'Bypass Dept FK',
                'department_id' => $this->deptB->id,
                'position_id' => $this->posA->id,
                'employee_number' => 'BYPASS-DEPT',
                'join_date' => '2025-01-10',
                'employment_status' => Employee::STATUS_ACTIVE,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('PostgreSQL seharusnya menolak department_id perusahaan B lewat composite FK.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->expectException(QueryException::class);

        DB::table('employees')->insert([
            'company_id' => $this->companyA->id,
            'user_id' => null,
            'name' => 'Bypass Pos FK',
            'department_id' => $this->deptA->id,
            'position_id' => $this->posB->id,
            'employee_number' => 'BYPASS-POS',
            'join_date' => '2025-01-10',
            'employment_status' => Employee::STATUS_ACTIVE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_company_b_employees_are_isolated_from_company_a(): void
    {
        $empA = $this->inCompany($this->companyA, fn () => Employee::factory()->create([
            'name' => 'Karyawan Nusantara',
            'employee_number' => 'NST-100',
            'department_id' => $this->deptA->id,
            'position_id' => $this->posA->id,
        ]));

        $empB = $this->inCompany($this->companyB, fn () => Employee::factory()->create([
            'name' => 'Karyawan Samudera Rahasia',
            'employee_number' => 'SMK-100',
            'department_id' => $this->deptB->id,
            'position_id' => $this->posB->id,
        ]));

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.index'))
            ->assertOk()
            ->assertSeeText('Karyawan Nusantara')
            ->assertDontSeeText('Karyawan Samudera Rahasia');

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.show', $empB))
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.edit', $empB))
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->delete(route('employees.destroy', $empB))
            ->assertNotFound();

        $this->assertNotNull(
            $this->inCompany($this->companyB, fn () => Employee::query()->find($empB->id))
        );
        $this->assertSame('Karyawan Nusantara', $empA->name);
    }

    public function test_unlinked_employee_shows_badge_and_linking_user_does_not_overwrite_employee_name(): void
    {
        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('employees.store'), [
                'name' => 'Rafi Ahmad',
                'employee_number' => 'NST-050',
                'user_id' => null,
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'join_date' => '2025-02-01',
                'employment_status' => Employee::STATUS_PROBATION,
            ])
            ->assertRedirect();

        $employee = $this->inCompany($this->companyA, fn () => Employee::query()->where('employee_number', 'NST-050')->firstOrFail());

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.index', ['q' => 'Rafi']))
            ->assertOk()
            ->assertSeeText('Rafi Ahmad')
            ->assertSeeText('Belum tertaut akun');

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertSeeText('Belum tertaut akun');

        $this->actingInCompany($this->userA, $this->companyA)
            ->put(route('employees.update', $employee), [
                'name' => 'Rafi Ahmad S.Kom',
                'employee_number' => 'NST-050',
                'user_id' => $this->userA->id,
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'join_date' => '2025-02-01',
                'employment_status' => Employee::STATUS_ACTIVE,
            ])
            ->assertRedirect(route('employees.show', $employee));

        $fresh = $employee->fresh();
        $this->assertSame($this->userA->id, $fresh->user_id);
        $this->assertSame('Rafi Ahmad S.Kom', $fresh->name);
        $this->assertNotSame($this->userA->name, $fresh->name);
    }

    public function test_user_can_only_have_one_employee_per_company_while_null_user_id_is_allowed_multiple_times(): void
    {
        $this->inCompany($this->companyA, function (): void {
            Employee::factory()->create([
                'user_id' => null,
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'employee_number' => 'NST-N1',
            ]);
            Employee::factory()->create([
                'user_id' => null,
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'employee_number' => 'NST-N2',
            ]);
            Employee::factory()->create([
                'user_id' => $this->userA->id,
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'employee_number' => 'NST-U1',
            ]);
        });

        // userA sudah punya employee di PT A -> ditolak bila ditautkan ke employee kedua di PT A
        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('employees.create'))
            ->post(route('employees.store'), [
                'name' => 'Duplikat User PT A',
                'employee_number' => 'NST-U2',
                'user_id' => $this->userA->id,
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'join_date' => '2025-02-15',
                'employment_status' => Employee::STATUS_ACTIVE,
            ])
            ->assertSessionHasErrors(['user_id']);

        // user yang sama BOLEH punya 1 employee di PT B jika ia anggota PT B
        CompanyUser::factory()->create([
            'company_id' => $this->companyB->id,
            'user_id' => $this->userA->id,
            'status' => CompanyUser::STATUS_ACTIVE,
        ]);

        $this->inCompany($this->companyB, function (): void {
            $empInB = Employee::factory()->create([
                'user_id' => $this->userA->id,
                'name' => 'Andi di PT B',
                'department_id' => $this->deptB->id,
                'position_id' => $this->posB->id,
                'employee_number' => 'SMK-U1',
            ]);

            $this->assertSame($this->companyB->id, $empInB->company_id);
        });
    }

    public function test_employee_crud_is_recorded_in_audit_logs(): void
    {
        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('employees.store'), [
                'name' => 'Fajar Nugroho',
                'employee_number' => 'NST-777',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'join_date' => '2025-03-01',
                'employment_status' => Employee::STATUS_ACTIVE,
            ]);

        $employee = $this->inCompany($this->companyA, fn () => Employee::query()->where('employee_number', 'NST-777')->firstOrFail());

        $this->actingInCompany($this->userA, $this->companyA)
            ->put(route('employees.update', $employee), [
                'name' => 'Fajar Nugroho Senior',
                'employee_number' => 'NST-777',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'join_date' => '2025-03-01',
                'employment_status' => Employee::STATUS_CONTRACT,
            ]);

        $this->actingInCompany($this->userA, $this->companyA)
            ->delete(route('employees.destroy', $employee));

        $this->assertDatabaseHas('audit_logs', ['action' => 'employee.created', 'company_id' => $this->companyA->id, 'auditable_id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'employee.updated', 'company_id' => $this->companyA->id, 'auditable_id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'employee.deleted', 'company_id' => $this->companyA->id, 'auditable_id' => $employee->id]);

        $updateLog = AuditLog::query()->where('action', 'employee.updated')->where('auditable_id', $employee->id)->firstOrFail();
        $this->assertSame('Fajar Nugroho', $updateLog->old_values['name'] ?? null);
        $this->assertSame('Fajar Nugroho Senior', $updateLog->new_values['name'] ?? null);
    }

    public function test_user_without_employee_permissions_receives_403(): void
    {
        $empA = $this->inCompany($this->companyA, fn () => Employee::factory()->create([
            'department_id' => $this->deptA->id,
            'position_id' => $this->posA->id,
        ]));

        // Role employee hanya punya employees.view (tidak punya employees.manage)
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.index'))
            ->assertOk();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.create'))
            ->assertForbidden();

        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('employees.store'), ['name' => 'Ditolak'])
            ->assertForbidden();

        $this->actingInCompany($this->userA, $this->companyA)
            ->delete(route('employees.destroy', $empA))
            ->assertForbidden();

        // Role tanpa employees.view sama sekali
        $noViewRole = Role::query()->create([
            'company_id' => $this->companyA->id,
            'name' => 'Tanpa Akses Karyawan',
            'code' => 'no_emp_view',
        ]);
        $membership = $this->userA->companyUsers()->where('company_id', $this->companyA->id)->firstOrFail();
        $membership->roles()->sync([$noViewRole->id]);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.index'))
            ->assertForbidden();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('employees.show', $empA))
            ->assertForbidden();
    }
}
