<?php

namespace Tests\Feature\Security;

use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Jobs\Middleware\SetCompanyContext;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Services\PostgresRlsManager;
use App\Domain\Reporting\Enums\ReportStatus;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\Models\AuditLog;
use App\Domain\Reporting\Models\GeneratedReport;
use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class PostgresRowLevelSecurityTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    public function test_rls_blocks_unscoped_queries_and_cross_company_reads_for_every_company_table(): void
    {
        $this->setUpTwoCompanies(withRbac: true);

        $hrdA = User::factory()->create(['email' => 'hrd-rls-a@nusantara.test']);
        $hrdB = User::factory()->create(['email' => 'hrd-rls-b@samudera.test']);
        $this->assignCompanyRole($hrdA, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($hrdB, $this->companyB, RbacCatalog::ROLE_HRD);

        foreach ([[$this->companyA, $hrdA, 'A'], [$this->companyB, $hrdB, 'B']] as [$company, $actor, $tag]) {
            $this->inCompany($company, function () use ($actor, $tag): void {
                $dept = Department::factory()->create(['name' => "Dept {$tag}"]);
                $pos = Position::factory()->create(['name' => "Pos {$tag}"]);
                $emp = Employee::factory()->forUser($actor)->create([
                    'name' => "Emp {$tag}",
                    'department_id' => $dept->id,
                    'position_id' => $pos->id,
                ]);
                $project = Project::factory()->create([
                    'department_id' => $dept->id,
                    'name' => "Proj {$tag}",
                ]);
                Task::factory()->create([
                    'project_id' => $project->id,
                    'created_by' => $emp->id,
                    'title' => "Task {$tag}",
                ]);
                WorkSchedule::factory()->create(['name' => "Shift {$tag}"]);
                Attendance::factory()->create([
                    'employee_id' => $emp->id,
                    'attendance_date' => '2026-12-01',
                    'status' => AttendanceStatus::Present,
                    'recorded_by' => $actor->id,
                ]);
                $tpl = AssessmentTemplate::factory()->create(['position_id' => $pos->id, 'name' => "Tpl {$tag}"]);
                $period = AssessmentPeriod::factory()->create(['template_id' => $tpl->id, 'period_name' => "Q1 {$tag}"]);
                EmployeeAssessment::factory()->create([
                    'employee_id' => $emp->id,
                    'period_id' => $period->id,
                    'status' => AssessmentStatus::Approved,
                ]);
                GeneratedReport::query()->create([
                    'user_id' => $actor->id,
                    'report_type' => ReportType::MonthlyAttendanceExcel,
                    'status' => ReportStatus::Pending,
                    'expires_at' => now()->addDay(),
                ]);
                AuditLogger::record("rls.seeded_{$tag}", $emp, null, ['tag' => $tag], userId: $actor->id);
            });
        }

        $roleInfo = DB::selectOne('SELECT rolsuper, rolbypassrls FROM pg_roles WHERE rolname = ?', ['workrate_app']);
        $this->assertNotNull($roleInfo, 'Role non-superuser workrate_app wajib tersedia di PostgreSQL.');
        $this->assertFalse((bool) $roleInfo->rolsuper);
        $this->assertFalse((bool) $roleInfo->rolbypassrls);

        $tablesWithCompanyId = collect(DB::select("
            SELECT table_name
            FROM information_schema.columns
            WHERE table_schema = 'public' AND column_name = 'company_id'
            ORDER BY table_name
        "))->pluck('table_name')->all();

        $this->assertNotEmpty($tablesWithCompanyId);

        $populatedTables = [
            'departments',
            'positions',
            'employees',
            'projects',
            'tasks',
            'work_schedules',
            'attendances',
            'assessment_templates',
            'assessment_periods',
            'employee_assessments',
            'generated_reports',
            'audit_logs',
            'roles',
            'company_users',
        ];

        $rls = app(PostgresRlsManager::class);

        DB::statement('SET LOCAL ROLE workrate_app');

        try {
            // 1. Tanpa app.company_id (maupun setting app.* lain): query mentah harus mengembalikan 0 baris untuk seluruh tabel
            $rls->reset();

            foreach ($tablesWithCompanyId as $table) {
                $count = DB::table($table)->count();
                $this->assertSame(
                    0,
                    $count,
                    "Tanpa app.company_id, query mentah ke tabel {$table} harus mengembalikan 0 baris (dikembalikan {$count}).",
                );
            }

            // 2. Dengan app.company_id = companyA: tidak pernah mengembalikan baris perusahaan B pada setiap tabel
            $rls->apply($this->companyA->id, null, false);

            foreach ($tablesWithCompanyId as $table) {
                $companyBLeakCount = DB::table($table)
                    ->where('company_id', $this->companyB->id)
                    ->count();

                $this->assertSame(
                    0,
                    $companyBLeakCount,
                    "Dengan app.company_id perusahaan A, query mentah ke {$table} membocorkan baris perusahaan B.",
                );

                if (in_array($table, $populatedTables, true)) {
                    $companyACount = DB::table($table)
                        ->where('company_id', $this->companyA->id)
                        ->count();

                    $this->assertGreaterThan(
                        0,
                        $companyACount,
                        "Dengan app.company_id perusahaan A, query ke {$table} seharusnya dapat membaca baris perusahaan A.",
                    );
                }
            }
        } finally {
            $rls->reset();
            DB::statement('RESET ROLE');
        }
    }

    public function test_http_middleware_and_job_middleware_set_and_reset_postgres_rls_context(): void
    {
        $this->setUpTwoCompanies(withRbac: true);
        $hrdA = User::factory()->create(['email' => 'hrd-rls-mw@nusantara.test']);
        $this->assignCompanyRole($hrdA, $this->companyA, RbacCatalog::ROLE_HRD);

        $rls = app(PostgresRlsManager::class);
        $rls->reset();
        $this->assertSame('', (string) $rls->currentCompanySetting());

        $this->actingInCompany($hrdA, $this->companyA)
            ->get(route('dashboard'))
            ->assertOk();

        // Setelah request selesai, app.company_id harus direset kembali
        $this->assertSame('', (string) $rls->currentCompanySetting());

        // Job queue menetapkan app.company_id selama eksekusi dan mereset setelah selesai
        $job = $this->inCompany($this->companyA, function (): object {
            return new class($this->companyA->id)
            {
                public ?int $companyId;

                public ?int $contextUserId = null;

                public bool $impersonatingCompany = false;

                public function __construct(int $companyId)
                {
                    $this->companyId = $companyId;
                }
            };
        });

        DB::statement('SET LOCAL ROLE workrate_app');

        try {
            (new SetCompanyContext)->handle($job, function () use ($rls): void {
                $this->assertSame((string) $this->companyA->id, $rls->currentCompanySetting());
                $schedule = WorkSchedule::factory()->create(['name' => 'Shift Dari Queue Job']);
                $this->assertSame($this->companyA->id, $schedule->company_id);
            });
        } finally {
            $rls->reset();
            DB::statement('RESET ROLE');
        }

        $this->assertSame('', (string) $rls->currentCompanySetting());
    }

    public function test_super_admin_impersonation_logs_session_and_restricts_queries_to_target_company(): void
    {
        $this->setUpTwoCompanies(withRbac: true);
        $superAdmin = $this->createPlatformSuperAdmin(['email' => 'sa-rls@workrate.test']);

        $this->inCompany($this->companyB, function (): void {
            Department::factory()->create(['name' => 'Rahasia Departemen B']);
        });
        $this->inCompany($this->companyA, function (): void {
            Department::factory()->create(['name' => 'Departemen Publik A']);
        });

        $this->actingAs($superAdmin)
            ->post(route('platform.impersonate.store'), ['company_id' => $this->companyA->id])
            ->assertRedirect(route('dashboard'));

        $this->actingAs($superAdmin)
            ->get(route('departments.index'))
            ->assertOk()
            ->assertSeeText('Departemen Publik A')
            ->assertDontSeeText('Rahasia Departemen B');

        $this->actingAs($superAdmin)
            ->post(route('platform.impersonate.destroy'))
            ->assertRedirect(route('company.select'));

        $actions = AuditLog::query()
            ->where('company_id', $this->companyA->id)
            ->where('user_id', $superAdmin->id)
            ->pluck('action')
            ->all();

        $this->assertContains('platform.impersonate_started', $actions);
        $this->assertContains('platform.impersonated_request', $actions);
        $this->assertContains('platform.impersonate_ended', $actions);
    }
}
