<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class RbacAuthorizationTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        Route::middleware(['web', 'auth', 'company.context', 'permission:employees.manage'])
            ->get('/_test/employees-manage', fn () => response('ok'));

        Route::middleware(['web', 'auth', 'company.context', 'permission:tasks.view'])
            ->get('/_test/tasks-view', fn () => response('ok'));

        Route::middleware(['web', 'auth', 'company.context'])
            ->get('/_test/permission-cache-probe', function () {
                $user = auth()->user();

                DB::flushQueryLog();
                DB::enableQueryLog();

                $results = [
                    'employees_manage' => $user->can('employees.manage'),
                    'attendance_record' => $user->can('attendance.record'),
                    'assessments_approve' => $user->can('assessments.approve'),
                    'roles_manage' => $user->can('roles.manage'),
                    'blade_can' => trim(Blade::render("@can('employees.manage')\nYES\n@endcan")),
                ];

                $queries = DB::getQueryLog();
                DB::disableQueryLog();

                $rbacQueries = array_values(array_filter(
                    $queries,
                    static fn (array $q): bool => str_contains($q['query'], 'company_user_roles'),
                ));

                return response()->json([
                    'results' => $results,
                    'rbac_query_count' => count($rbacQueries),
                ]);
            });
    }

    public function test_user_hrd_in_company_a_and_employee_in_company_b_uses_active_company_permissions_only(): void
    {
        $multiUser = User::factory()->create([
            'email' => 'lintas@workrate.test',
        ]);

        $this->assignCompanyRole($multiUser, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($multiUser, $this->companyB, RbacCatalog::ROLE_EMPLOYEE);

        $this->actingInCompany($multiUser, $this->companyA)
            ->get('/_test/employees-manage')
            ->assertOk();

        $this->actingInCompany($multiUser, $this->companyA)
            ->get(route('company.members.index'))
            ->assertOk();

        $this->actingInCompany($multiUser, $this->companyA)
            ->get(route('company.roles.index'))
            ->assertForbidden();

        $this->actingInCompany($multiUser, $this->companyB)
            ->get('/_test/employees-manage')
            ->assertForbidden();

        $this->actingInCompany($multiUser, $this->companyB)
            ->get('/_test/tasks-view')
            ->assertOk();

        $this->actingInCompany($multiUser, $this->companyB)
            ->get(route('company.members.index'))
            ->assertForbidden();
    }

    public function test_permissions_are_cached_during_a_single_request(): void
    {
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_HRD);

        $response = $this->actingInCompany($this->userA, $this->companyA)
            ->getJson('/_test/permission-cache-probe');

        $response->assertOk()
            ->assertJsonPath('results.employees_manage', true)
            ->assertJsonPath('results.attendance_record', true)
            ->assertJsonPath('results.assessments_approve', true)
            ->assertJsonPath('results.roles_manage', false)
            ->assertJsonPath('results.blade_can', 'YES')
            ->assertJsonPath('rbac_query_count', 1);
    }

    public function test_default_company_roles_are_copied_when_new_company_is_created_and_isolated_per_company(): void
    {
        $newCompany = Company::factory()->create([
            'name' => 'PT Baru Maju',
            'code' => 'BRM',
        ]);

        $copiedCodes = Role::query()
            ->where('company_id', $newCompany->id)
            ->orderBy('code')
            ->pluck('code')
            ->all();

        $this->assertSame(['company_admin', 'employee', 'hrd', 'supervisor'], $copiedCodes);

        $hrdNewCompany = Role::query()
            ->where('company_id', $newCompany->id)
            ->where('code', RbacCatalog::ROLE_HRD)
            ->firstOrFail();

        $hrdTemplate = Role::platformTemplates()
            ->where('code', RbacCatalog::ROLE_HRD)
            ->firstOrFail();

        $hrdNewCompany->permissions()->detach();

        $this->assertSame(0, $hrdNewCompany->permissions()->count());
        $this->assertGreaterThan(0, $hrdTemplate->permissions()->count());
    }

    public function test_blade_can_directive_controls_admin_navigation_visibility(): void
    {
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('Anggota & Akses')
            ->assertSeeText('Role & Permission');

        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_EMPLOYEE);

        $this->actingInCompany($this->userB, $this->companyB)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeText('Anggota & Akses')
            ->assertDontSeeText('Role & Permission');
    }

    public function test_seeded_permissions_include_expected_blueprint_codes(): void
    {
        $expectedCodes = [
            'employees.view',
            'employees.manage',
            'tasks.create',
            'attendance.record',
            'assessments.approve',
            'reports.export',
            'roles.manage',
            'users.manage',
            'platform.access_all_companies',
        ];

        foreach ($expectedCodes as $code) {
            $this->assertTrue(
                Permission::query()->where('code', $code)->exists(),
                "Permission {$code} harus tersedia."
            );
        }
    }
}
