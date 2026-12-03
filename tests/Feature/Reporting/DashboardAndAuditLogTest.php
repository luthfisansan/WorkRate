<?php

namespace Tests\Feature\Reporting;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class DashboardAndAuditLogTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $hrdA;

    protected User $supervisorUserA;

    protected User $employeeUserA;

    protected Employee $empSubordinate;

    protected Employee $empA;

    protected Employee $empB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdA = User::factory()->create(['email' => 'hrd-dash@nusantara.test']);
        $this->supervisorUserA = User::factory()->create(['email' => 'spv-dash@nusantara.test']);
        $this->employeeUserA = User::factory()->create(['email' => 'emp-dash@nusantara.test']);

        $this->assignCompanyRole($this->hrdA, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->supervisorUserA, $this->companyA, RbacCatalog::ROLE_SUPERVISOR);
        $this->assignCompanyRole($this->employeeUserA, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_HRD);

        $this->inCompany($this->companyA, function (): void {
            $dept = Department::factory()->create(['name' => 'Produk']);
            $pos = Position::factory()->create(['name' => 'Analis']);

            $supEmployee = Employee::factory()->forUser($this->supervisorUserA)->create([
                'name' => 'Pak Supervisor',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);

            $this->empSubordinate = Employee::factory()->forUser($this->employeeUserA)->create([
                'name' => 'Andi Bawahan A',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);

            $this->empA = $this->empSubordinate;

            EmployeeSupervisor::query()->create([
                'employee_id' => $this->empSubordinate->id,
                'supervisor_id' => $supEmployee->id,
                'effective_from' => now()->subMonth()->toDateString(),
            ]);

            $templateA = AssessmentTemplate::factory()->create([
                'name' => 'Template A',
                'position_id' => $pos->id,
            ]);

            $periodApproved = AssessmentPeriod::factory()->create([
                'template_id' => $templateA->id,
                'period_name' => 'Q1 2026 A',
                'start_date' => '2026-01-01',
                'end_date' => '2026-03-31',
                'status' => AssessmentPeriodStatus::Locked,
            ]);

            $periodPending = AssessmentPeriod::factory()->create([
                'template_id' => $templateA->id,
                'period_name' => 'Q2 2026 Belum Approve',
                'start_date' => '2026-04-01',
                'end_date' => '2026-06-30',
                'status' => AssessmentPeriodStatus::Open,
            ]);

            EmployeeAssessment::factory()->create([
                'employee_id' => $this->empSubordinate->id,
                'period_id' => $periodApproved->id,
                'final_score' => '88.5000',
                'status' => AssessmentStatus::Approved,
            ]);

            EmployeeAssessment::factory()->create([
                'employee_id' => $this->empSubordinate->id,
                'period_id' => $periodPending->id,
                'final_score' => '95.0000',
                'status' => AssessmentStatus::Calculated,
            ]);
        });

        $this->inCompany($this->companyB, function (): void {
            $deptB = Department::factory()->create(['name' => 'Keuangan B']);
            $posB = Position::factory()->create(['name' => 'Staf B']);

            $this->empB = Employee::factory()->create([
                'name' => 'Rahasia Perusahaan B',
                'department_id' => $deptB->id,
                'position_id' => $posB->id,
            ]);

            $templateB = AssessmentTemplate::factory()->create([
                'name' => 'Template B',
                'position_id' => $posB->id,
            ]);

            $periodB = AssessmentPeriod::factory()->create([
                'template_id' => $templateB->id,
                'period_name' => 'Periode Rahasia B',
                'start_date' => '2026-01-01',
                'end_date' => '2026-03-31',
                'status' => AssessmentPeriodStatus::Locked,
            ]);

            EmployeeAssessment::factory()->create([
                'employee_id' => $this->empB->id,
                'period_id' => $periodB->id,
                'final_score' => '99.0000',
                'status' => AssessmentStatus::Locked,
            ]);
        });
    }

    public function test_dashboard_json_endpoint_does_not_leak_other_company_or_unauthorized_role_data(): void
    {
        // 1. Karyawan hanya mendapat data pribadi (approved/locked), tanpa data perusahaan atau Perusahaan B
        $empRes = $this->actingAs($this->employeeUserA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->getJson(route('dashboard.chart-data'));

        $empRes->assertOk()
            ->assertJsonPath('company_id', $this->companyA->id)
            ->assertJsonPath('scopes.company', false)
            ->assertJsonPath('scopes.supervisor', false)
            ->assertJsonPath('scopes.employee', true)
            ->assertJsonPath('charts.my_quarterly_scores.labels', ['Q1 2026 A'])
            ->assertJsonMissing(['Q2 2026 Belum Approve'])
            ->assertJsonMissing(['Rahasia Perusahaan B'])
            ->assertJsonMissing(['Periode Rahasia B']);

        $this->assertArrayNotHasKey('company_top_scores', $empRes->json('charts'));
        $this->assertArrayNotHasKey('company_status_distribution', $empRes->json('charts'));

        // 2. Supervisor melihat ringkasan tim tanpa bocoran Perusahaan B
        $spvRes = $this->actingAs($this->supervisorUserA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->getJson(route('dashboard.chart-data'));

        $spvRes->assertOk()
            ->assertJsonPath('scopes.supervisor', true)
            ->assertJsonPath('scopes.company', false)
            ->assertJsonMissing(['Rahasia Perusahaan B']);

        $this->assertArrayHasKey('team_attendance', $spvRes->json('charts'));

        // 3. HRD melihat data perusahaan A tanpa bocoran Perusahaan B
        $hrdRes = $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->getJson(route('dashboard.chart-data'));

        $hrdRes->assertOk()
            ->assertJsonPath('scopes.company', true)
            ->assertJsonMissing(['Rahasia Perusahaan B'])
            ->assertJsonMissing(['Periode Rahasia B']);

        $this->assertArrayHasKey('company_top_scores', $hrdRes->json('charts'));
        $this->assertContains('Andi Bawahan A', $hrdRes->json('charts.company_top_scores.labels'));

        // 4. User tanpa role apapun di perusahaan ditolak 403 di endpoint JSON
        $plainUser = User::factory()->create(['is_active' => true]);
        CompanyUser::factory()->create([
            'company_id' => $this->companyA->id,
            'user_id' => $plainUser->id,
            'status' => CompanyUser::STATUS_ACTIVE,
        ]);

        $this->actingAs($plainUser)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->getJson(route('dashboard.chart-data'))
            ->assertForbidden();
    }

    public function test_audit_log_page_isolates_company_and_marks_super_admin_cross_company_actions(): void
    {
        $superAdmin = $this->createPlatformSuperAdmin([
            'name' => 'Super Admin Platform',
            'email' => 'sa-audit@workrate.test',
        ]);

        AuditLogger::record(
            action: 'employee.updated',
            auditable: $this->empA,
            newValues: ['name' => 'Andi Bawahan A'],
            companyId: $this->companyA->id,
            userId: $this->hrdA->id,
        );

        AuditLogger::record(
            action: 'platform.impersonate_started',
            auditable: $this->companyA,
            newValues: ['company_code' => $this->companyA->code, 'impersonated_by_super_admin' => true],
            companyId: $this->companyA->id,
            userId: $superAdmin->id,
        );

        AuditLogger::record(
            action: 'employee.secret_b',
            auditable: $this->empB,
            newValues: ['name' => 'Rahasia Log Perusahaan B'],
            companyId: $this->companyB->id,
            userId: $this->userB->id,
        );

        // Karyawan tanpa permission audit.view ditolak 403
        $this->actingAs($this->employeeUserA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('audit-logs.index'))
            ->assertForbidden();

        // HRD Perusahaan A melihat log A & penanda Super Admin, TIDAK melihat log Perusahaan B
        $response = $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('audit-logs.index'));

        $response->assertOk();
        $response->assertSeeText('employee.updated');
        $response->assertSeeText('platform.impersonate_started');
        $response->assertSeeText('Super Admin Lintas Perusahaan');
        $response->assertDontSeeText('employee.secret_b');
        $response->assertDontSeeText('Rahasia Log Perusahaan B');

        // Filter khusus aksi Super Admin
        $filtered = $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('audit-logs.index', ['super_admin_only' => '1']));

        $filtered->assertOk();
        preg_match('/<tbody>(.*?)<\/tbody>/s', $filtered->getContent(), $tbodyMatch);
        $tableBody = strip_tags($tbodyMatch[1] ?? '');

        $this->assertStringContainsString('platform.impersonate_started', $tableBody);
        $this->assertStringNotContainsString('employee.updated', $tableBody);
    }
}
