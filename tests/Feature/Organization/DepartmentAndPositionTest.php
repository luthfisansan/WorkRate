<?php

namespace Tests\Feature\Organization;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class DepartmentAndPositionTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_COMPANY_ADMIN);
    }

    public function test_admin_can_crud_hierarchical_departments_and_positions_with_audit_logs(): void
    {
        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('departments.store'), [
                'name' => 'Teknologi Informasi',
                'code' => 'TECH',
                'parent_id' => null,
            ])
            ->assertRedirect(route('departments.index'));

        $parent = $this->inCompany($this->companyA, fn () => Department::query()->where('code', 'TECH')->firstOrFail());

        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('departments.store'), [
                'name' => 'Pengembangan Produk',
                'code' => 'ENG',
                'parent_id' => $parent->id,
            ])
            ->assertRedirect(route('departments.index'));

        $child = $this->inCompany($this->companyA, fn () => Department::query()->where('code', 'ENG')->firstOrFail());
        $this->assertSame($parent->id, $child->parent_id);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('departments.index'))
            ->assertOk()
            ->assertSeeTextInOrder(['Teknologi Informasi', 'Pengembangan Produk']);

        $this->actingInCompany($this->userA, $this->companyA)
            ->put(route('departments.update', $child), [
                'name' => 'Rekayasa Perangkat Lunak',
                'code' => 'ENG',
                'parent_id' => $parent->id,
            ])
            ->assertRedirect(route('departments.index'));

        $this->actingInCompany($this->userA, $this->companyA)
            ->delete(route('departments.destroy', $child))
            ->assertRedirect(route('departments.index'));

        $this->assertDatabaseHas('audit_logs', ['action' => 'department.created', 'company_id' => $this->companyA->id, 'auditable_id' => $child->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'department.updated', 'company_id' => $this->companyA->id, 'auditable_id' => $child->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'department.deleted', 'company_id' => $this->companyA->id, 'auditable_id' => $child->id]);

        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('positions.store'), [
                'name' => 'Analis Sistem',
                'code' => 'SYS-AN',
                'description' => 'Menganalisis kebutuhan sistem.',
            ])
            ->assertRedirect(route('positions.index'));

        $position = $this->inCompany($this->companyA, fn () => Position::query()->where('code', 'SYS-AN')->firstOrFail());

        $this->actingInCompany($this->userA, $this->companyA)
            ->put(route('positions.update', $position), [
                'name' => 'Analis Sistem Senior',
                'code' => 'SYS-AN',
                'description' => 'Memimpin analisis arsitektur.',
            ])
            ->assertRedirect(route('positions.index'));

        $this->actingInCompany($this->userA, $this->companyA)
            ->delete(route('positions.destroy', $position))
            ->assertRedirect(route('positions.index'));

        $this->assertDatabaseHas('audit_logs', ['action' => 'position.created', 'company_id' => $this->companyA->id, 'auditable_id' => $position->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'position.updated', 'company_id' => $this->companyA->id, 'auditable_id' => $position->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'position.deleted', 'company_id' => $this->companyA->id, 'auditable_id' => $position->id]);
    }

    public function test_cross_company_department_parent_is_rejected_by_validation_and_database_fk(): void
    {
        $deptB = $this->inCompany($this->companyB, fn () => Department::factory()->create(['code' => 'DEPTB']));

        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('departments.create'))
            ->post(route('departments.store'), [
                'name' => 'Departemen Ilegal',
                'code' => 'ILLEGAL',
                'parent_id' => $deptB->id,
            ])
            ->assertRedirect(route('departments.create'))
            ->assertSessionHasErrors(['parent_id']);

        $this->expectException(QueryException::class);

        DB::table('departments')->insert([
            'company_id' => $this->companyA->id,
            'parent_id' => $deptB->id,
            'name' => 'Bypass DB',
            'code' => 'BYPASS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_department_cannot_have_self_or_descendant_as_parent(): void
    {
        [$parent, $child] = $this->inCompany($this->companyA, function (): array {
            $parent = Department::factory()->create(['code' => 'ROOT']);
            $child = Department::factory()->childOf($parent)->create(['code' => 'CHILD']);

            return [$parent, $child];
        });

        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('departments.edit', $parent))
            ->put(route('departments.update', $parent), [
                'name' => $parent->name,
                'code' => $parent->code,
                'parent_id' => $child->id,
            ])
            ->assertRedirect(route('departments.edit', $parent))
            ->assertSessionHasErrors(['parent_id']);

        $this->expectException(DomainException::class);

        $this->inCompany($this->companyA, function () use ($parent, $child): void {
            $parent->parent_id = $child->id;
            $parent->save();
        });
    }

    public function test_unique_code_is_enforced_per_company_and_cross_company_routes_return_404(): void
    {
        $deptB = $this->inCompany($this->companyB, fn () => Department::factory()->create(['code' => 'SHARED']));
        $posB = $this->inCompany($this->companyB, fn () => Position::factory()->create(['code' => 'SHARED']));

        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('departments.store'), ['name' => 'Unit A', 'code' => 'SHARED'])
            ->assertRedirect(route('departments.index'));

        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('departments.create'))
            ->post(route('departments.store'), ['name' => 'Unit A Duplikat', 'code' => 'SHARED'])
            ->assertSessionHasErrors(['code']);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('departments.edit', $deptB))
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('positions.edit', $posB))
            ->assertNotFound();
    }

    public function test_user_without_organization_permissions_receives_403(): void
    {
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('departments.index'))
            ->assertOk();

        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('departments.store'), ['name' => 'Ditolak', 'code' => 'DENY'])
            ->assertForbidden();

        $noAccessRole = Role::query()->create([
            'company_id' => $this->companyA->id,
            'name' => 'Tanpa Izin Org',
            'code' => 'no_org_access',
        ]);
        $membership = $this->userA->companyUsers()->where('company_id', $this->companyA->id)->firstOrFail();
        $membership->roles()->sync([$noAccessRole->id]);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('departments.index'))
            ->assertForbidden();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('positions.index'))
            ->assertForbidden();
    }
}
