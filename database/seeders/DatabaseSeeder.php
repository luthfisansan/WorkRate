<?php

namespace Database\Seeders;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentFormulaConfig;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentIndicatorValue;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Enums\LeaveType;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\EmployeeSchedule;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Attendance\Models\OvertimeApproval;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\CompanyRoleProvisioner;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Enums\ProjectStatus;
use App\Domain\Work\Enums\TaskComplexity;
use App\Domain\Work\Enums\TaskPriority;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\ProjectMember;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAssignment;
use App\Domain\Work\Models\TaskComment;
use App\Domain\Work\Models\TaskLabel;
use App\Domain\Work\Models\TaskStatusHistory;
use App\Domain\Work\Models\TaskWorklog;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RbacSeeder::class);

        $superAdminRole = Role::platformTemplates()
            ->where('code', RbacCatalog::ROLE_SUPER_ADMIN)
            ->firstOrFail();

        $companyA = Company::query()->updateOrCreate(
            ['code' => 'NST'],
            [
                'name' => 'PT Nusantara Teknologi',
                'email' => 'hrd@nusantara.test',
                'timezone' => 'Asia/Jakarta',
                'status' => Company::STATUS_ACTIVE,
            ],
        );

        $companyB = Company::query()->updateOrCreate(
            ['code' => 'SMK'],
            [
                'name' => 'PT Samudera Karya',
                'email' => 'hrd@samudera.test',
                'timezone' => 'Asia/Jakarta',
                'status' => Company::STATUS_ACTIVE,
            ],
        );

        $provisioner = app(CompanyRoleProvisioner::class);
        $provisioner->provisionForCompany($companyA);
        $provisioner->provisionForCompany($companyB);

        $adminUser = User::query()->updateOrCreate(
            ['email' => 'admin@workrate.test'],
            [
                'name' => 'Budi Santoso',
                'password' => 'password123',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $adminMembership = CompanyUser::query()->updateOrCreate(
            ['company_id' => $companyA->id, 'user_id' => $adminUser->id],
            ['status' => CompanyUser::STATUS_ACTIVE],
        );

        $companyAdminRoleA = Role::query()
            ->where('company_id', $companyA->id)
            ->where('code', RbacCatalog::ROLE_COMPANY_ADMIN)
            ->firstOrFail();
        $adminMembership->roles()->syncWithoutDetaching([$companyAdminRoleA->id]);

        $superAdminUser = User::query()->updateOrCreate(
            ['email' => 'superadmin@workrate.test'],
            [
                'name' => 'Rina Wijaya',
                'password' => 'password123',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $superAdminUser->platformRoles()->syncWithoutDetaching([$superAdminRole->id]);

        $superAdminMembership = CompanyUser::query()->updateOrCreate(
            ['company_id' => $companyB->id, 'user_id' => $superAdminUser->id],
            ['status' => CompanyUser::STATUS_ACTIVE],
        );

        $employeeRoleB = Role::query()
            ->where('company_id', $companyB->id)
            ->where('code', RbacCatalog::ROLE_EMPLOYEE)
            ->firstOrFail();
        $superAdminMembership->roles()->syncWithoutDetaching([$employeeRoleB->id]);

        $this->seedCompanyOrganizationAndEmployees($companyA, $adminUser);
        $this->seedCompanyB($companyB, $superAdminUser);
    }

    private function seedCompanyOrganizationAndEmployees(Company $companyA, User $adminUser): void
    {
        app(CompanyContext::class)->runAs($companyA, function () use ($adminUser): void {
            $deptIt = Department::query()->updateOrCreate(
                ['code' => 'TECH'],
                ['name' => 'Teknologi Informasi', 'parent_id' => null],
            );

            $deptEng = Department::query()->updateOrCreate(
                ['code' => 'ENG'],
                ['name' => 'Pengembangan Produk', 'parent_id' => $deptIt->id],
            );

            $deptHr = Department::query()->updateOrCreate(
                ['code' => 'HRGA'],
                ['name' => 'Sumber Daya Manusia', 'parent_id' => null],
            );

            $posManager = Position::query()->updateOrCreate(
                ['code' => 'ENG-MGR'],
                ['name' => 'Manajer Rekayasa Perangkat Lunak', 'description' => 'Memimpin tim pengembangan produk.'],
            );

            $posEngineer = Position::query()->updateOrCreate(
                ['code' => 'SWE'],
                ['name' => 'Software Engineer', 'description' => 'Merancang dan membangun sistem aplikasi.'],
            );

            $posHr = Position::query()->updateOrCreate(
                ['code' => 'HR-SPEC'],
                ['name' => 'Spesialis SDM', 'description' => 'Mengelola kepegawaian, absensi, dan penilaian.'],
            );

            $empManager = Employee::query()->updateOrCreate(
                ['employee_number' => 'NST-001'],
                [
                    'user_id' => $adminUser->id,
                    'name' => 'Budi Santoso',
                    'department_id' => $deptIt->id,
                    'position_id' => $posManager->id,
                    'join_date' => '2023-01-15',
                    'employment_status' => Employee::STATUS_ACTIVE,
                ],
            );

            $empDev = Employee::query()->updateOrCreate(
                ['employee_number' => 'NST-002'],
                [
                    'user_id' => null,
                    'name' => 'Andi Kurniawan',
                    'department_id' => $deptEng->id,
                    'position_id' => $posEngineer->id,
                    'join_date' => '2024-03-01',
                    'employment_status' => Employee::STATUS_ACTIVE,
                ],
            );

            Employee::query()->updateOrCreate(
                ['employee_number' => 'NST-003'],
                [
                    'user_id' => null,
                    'name' => 'Dewi Kartika',
                    'department_id' => $deptHr->id,
                    'position_id' => $posHr->id,
                    'join_date' => '2024-06-10',
                    'employment_status' => Employee::STATUS_PROBATION,
                ],
            );

            if (! EmployeeSupervisor::query()->where('employee_id', $empDev->id)->exists()) {
                EmployeeSupervisor::query()->create([
                    'employee_id' => $empDev->id,
                    'supervisor_id' => $empManager->id,
                    'effective_from' => '2024-03-01',
                    'effective_until' => null,
                ]);
            }

            $project = Project::query()->updateOrCreate(
                ['code' => 'WR-CORE'],
                [
                    'department_id' => $deptEng->id,
                    'name' => 'Pengembangan Portal Kerja',
                    'description' => 'Modernisasi alur operasional internal dan pencatatan kinerja tim.',
                    'status' => ProjectStatus::Active,
                    'start_date' => '2026-01-05',
                    'end_date' => '2026-06-30',
                ],
            );

            ProjectMember::query()->updateOrCreate(
                ['project_id' => $project->id, 'employee_id' => $empManager->id],
                ['project_role' => ProjectMember::ROLE_LEAD],
            );
            ProjectMember::query()->updateOrCreate(
                ['project_id' => $project->id, 'employee_id' => $empDev->id],
                ['project_role' => ProjectMember::ROLE_MEMBER],
            );

            $labelBackend = TaskLabel::query()->updateOrCreate(
                ['name' => 'Backend'],
                ['color' => '#1e3a5f'],
            );
            $labelUi = TaskLabel::query()->updateOrCreate(
                ['name' => 'Antarmuka'],
                ['color' => '#0369a1'],
            );

            if (! Task::query()->where('task_code', 'WR-101')->exists()) {
                $task1 = Task::query()->create([
                    'project_id' => $project->id,
                    'created_by' => $empManager->id,
                    'task_code' => 'WR-101',
                    'title' => 'Integrasi autentikasi & isolasi perusahaan',
                    'description' => 'Memastikan setiap endpoint operasional memvalidasi sesi perusahaan aktif.',
                    'priority' => TaskPriority::High,
                    'status' => TaskStatus::InProgress,
                    'complexity' => TaskComplexity::Complex,
                    'effort_points' => '12.00',
                    'due_at' => now()->addDays(7),
                ]);
                $task1->labels()->sync([$labelBackend->id]);
                TaskAssignment::query()->create([
                    'task_id' => $task1->id,
                    'employee_id' => $empDev->id,
                    'contribution_points' => '12.00',
                    'assigned_at' => now()->subDays(2),
                ]);
                TaskStatusHistory::query()->create([
                    'task_id' => $task1->id,
                    'old_status' => null,
                    'new_status' => TaskStatus::Todo->value,
                    'changed_by' => $empManager->id,
                    'changed_at' => now()->subDays(2),
                ]);
                TaskStatusHistory::query()->create([
                    'task_id' => $task1->id,
                    'old_status' => TaskStatus::Todo->value,
                    'new_status' => TaskStatus::InProgress->value,
                    'changed_by' => $empDev->id,
                    'changed_at' => now()->subDay(),
                ]);
                TaskWorklog::query()->create([
                    'task_id' => $task1->id,
                    'employee_id' => $empDev->id,
                    'duration_minutes' => 120,
                    'work_date' => now()->toDateString(),
                    'description' => 'Menyusun middleware isolasi tenant dan test integrasi.',
                ]);
                TaskComment::query()->create([
                    'task_id' => $task1->id,
                    'employee_id' => $empManager->id,
                    'comment' => 'Pastikan cakupan test lintas perusahaan juga mencakup route unduhan.',
                ]);
            }

            if (! Task::query()->where('task_code', 'WR-102')->exists()) {
                $task2 = Task::query()->create([
                    'project_id' => $project->id,
                    'created_by' => $empManager->id,
                    'task_code' => 'WR-102',
                    'title' => 'Penyusunan papan task kanban triwulan',
                    'description' => 'Menampilkan kolom status dan filter assignee pada halaman papan task.',
                    'priority' => TaskPriority::Medium,
                    'status' => TaskStatus::Todo,
                    'complexity' => TaskComplexity::Moderate,
                    'effort_points' => '8.00',
                    'due_at' => now()->addDays(14),
                ]);
                $task2->labels()->sync([$labelUi->id]);
                TaskStatusHistory::query()->create([
                    'task_id' => $task2->id,
                    'old_status' => null,
                    'new_status' => TaskStatus::Todo->value,
                    'changed_by' => $empManager->id,
                    'changed_at' => now()->subDay(),
                ]);
            }

            $scheduleReguler = WorkSchedule::query()->updateOrCreate(
                ['name' => 'Reguler Kantor'],
                [
                    'start_time' => '08:00:00',
                    'end_time' => '17:00:00',
                    'late_tolerance_minutes' => 15,
                ],
            );

            WorkSchedule::query()->updateOrCreate(
                ['name' => 'Shift Malam Operasional'],
                [
                    'start_time' => '22:00:00',
                    'end_time' => '06:00:00',
                    'late_tolerance_minutes' => 10,
                ],
            );

            foreach ([$empManager, $empDev] as $scheduledEmployee) {
                if (! EmployeeSchedule::query()->where('employee_id', $scheduledEmployee->id)->exists()) {
                    EmployeeSchedule::query()->create([
                        'employee_id' => $scheduledEmployee->id,
                        'work_schedule_id' => $scheduleReguler->id,
                        'effective_from' => '2026-01-01',
                        'effective_until' => null,
                    ]);
                }
            }

            $today = now('Asia/Jakarta')->toDateString();

            Attendance::query()->updateOrCreate(
                [
                    'employee_id' => $empManager->id,
                    'attendance_date' => $today,
                ],
                [
                    'check_in' => now('Asia/Jakarta')->setTime(8, 5)->setTimezone('UTC'),
                    'check_out' => now('Asia/Jakarta')->setTime(17, 10)->setTimezone('UTC'),
                    'status' => AttendanceStatus::Present,
                    'recorded_by' => $adminUser->id,
                    'notes' => 'Hadir tepat waktu sesuai jadwal reguler.',
                ],
            );

            Attendance::query()->updateOrCreate(
                [
                    'employee_id' => $empDev->id,
                    'attendance_date' => $today,
                ],
                [
                    'check_in' => now('Asia/Jakarta')->setTime(8, 25)->setTimezone('UTC'),
                    'check_out' => now('Asia/Jakarta')->setTime(17, 15)->setTimezone('UTC'),
                    'status' => AttendanceStatus::Late,
                    'recorded_by' => $adminUser->id,
                    'notes' => 'Terlambat 10 menit melewati batas toleransi.',
                ],
            );

            if (! LeaveRequest::query()->where('employee_id', $empDev->id)->exists()) {
                LeaveRequest::query()->create([
                    'employee_id' => $empDev->id,
                    'start_date' => now('Asia/Jakarta')->addDays(5)->toDateString(),
                    'end_date' => now('Asia/Jakarta')->addDays(6)->toDateString(),
                    'leave_type' => LeaveType::Annual,
                    'approval_status' => ApprovalStatus::Pending,
                ]);
            }

            if (! OvertimeRequest::query()->where('employee_id', $empDev->id)->exists()) {
                $overtime = OvertimeRequest::query()->create([
                    'employee_id' => $empDev->id,
                    'start_at' => now('Asia/Jakarta')->subDay()->setTime(18, 0)->setTimezone('UTC'),
                    'end_at' => now('Asia/Jakarta')->subDay()->setTime(20, 0)->setTimezone('UTC'),
                    'approved_minutes' => 90,
                    'status' => ApprovalStatus::Approved,
                ]);

                OvertimeApproval::query()->create([
                    'overtime_request_id' => $overtime->id,
                    'approver_id' => $adminUser->id,
                    'decision' => ApprovalStatus::Approved,
                    'notes' => 'Disetujui 90 menit untuk penyelesaian rilis modul.',
                ]);
            }

            if (! AssessmentTemplate::query()->where('name', 'Evaluasi Kinerja Software Engineer')->exists()) {
                $template = AssessmentTemplate::query()->create([
                    'position_id' => $posEngineer->id,
                    'name' => 'Evaluasi Kinerja Software Engineer',
                    'version' => 1,
                    'total_weight' => '100.00',
                    'status' => TemplateStatus::Active,
                ]);

                $catProduktivitas = AssessmentCategory::query()->create([
                    'template_id' => $template->id,
                    'name' => 'Produktivitas & Kualitas Kode',
                    'weight' => '60.00',
                ]);

                $indOnTime = AssessmentIndicator::query()->create([
                    'category_id' => $catProduktivitas->id,
                    'name' => 'Ketepatan Waktu Task',
                    'source_type' => IndicatorSourceType::Automatic,
                    'calculation_type' => 'task_on_time_rate',
                    'criterion_type' => CriterionType::Benefit,
                    'weight' => '50.00',
                ]);
                AssessmentFormulaConfig::query()->create([
                    'indicator_id' => $indOnTime->id,
                    'calculator_key' => 'task_on_time_rate',
                ]);

                $indPoints = AssessmentIndicator::query()->create([
                    'category_id' => $catProduktivitas->id,
                    'name' => 'Total Poin Task Selesai',
                    'source_type' => IndicatorSourceType::Hybrid,
                    'calculation_type' => 'task_points_completed',
                    'criterion_type' => CriterionType::Benefit,
                    'weight' => '50.00',
                    'minimum_value' => '0.0000',
                    'maximum_value' => '200.0000',
                ]);
                AssessmentFormulaConfig::query()->create([
                    'indicator_id' => $indPoints->id,
                    'calculator_key' => 'task_points_completed',
                ]);

                $catDisiplin = AssessmentCategory::query()->create([
                    'template_id' => $template->id,
                    'name' => 'Kedisiplinan & Kolaborasi',
                    'weight' => '40.00',
                ]);

                $indAttendance = AssessmentIndicator::query()->create([
                    'category_id' => $catDisiplin->id,
                    'name' => 'Tingkat Kehadiran Kerja',
                    'source_type' => IndicatorSourceType::Automatic,
                    'calculation_type' => 'attendance_rate',
                    'criterion_type' => CriterionType::Benefit,
                    'weight' => '50.00',
                ]);
                AssessmentFormulaConfig::query()->create([
                    'indicator_id' => $indAttendance->id,
                    'calculator_key' => 'attendance_rate',
                ]);

                $indCollab = AssessmentIndicator::query()->create([
                    'category_id' => $catDisiplin->id,
                    'name' => 'Kolaborasi & Komunikasi Teknis',
                    'source_type' => IndicatorSourceType::Manual,
                    'calculation_type' => null,
                    'criterion_type' => CriterionType::Benefit,
                    'weight' => '50.00',
                    'minimum_value' => '1.0000',
                    'maximum_value' => '5.0000',
                ]);
                AssessmentIndicatorValue::query()->create([
                    'indicator_id' => $indCollab->id,
                    'score_value' => '1.0000',
                    'label' => 'Perlu Pembinaan',
                    'description' => 'Komunikasi progres lambat dan jarang berkoordinasi.',
                ]);
                AssessmentIndicatorValue::query()->create([
                    'indicator_id' => $indCollab->id,
                    'score_value' => '3.0000',
                    'label' => 'Baik',
                    'description' => 'Aktif berkoordinasi dalam tim dan menanggapi review.',
                ]);
                AssessmentIndicatorValue::query()->create([
                    'indicator_id' => $indCollab->id,
                    'score_value' => '5.0000',
                    'label' => 'Teladan',
                    'description' => 'Proaktif membimbing rekan dan menjaga kejelasan dokumentasi.',
                ]);

                AssessmentPeriod::query()->create([
                    'template_id' => $template->id,
                    'period_name' => 'Q1 2026',
                    'start_date' => '2026-01-01',
                    'end_date' => '2026-03-31',
                    'status' => AssessmentPeriodStatus::Locked,
                ]);
                AssessmentPeriod::query()->create([
                    'template_id' => $template->id,
                    'period_name' => 'Q2 2026',
                    'start_date' => '2026-04-01',
                    'end_date' => '2026-06-30',
                    'status' => AssessmentPeriodStatus::Open,
                ]);
            }

            $periodQ2 = AssessmentPeriod::query()
                ->where('period_name', 'Q2 2026')
                ->with('template.categories.indicators')
                ->first();

            if ($periodQ2 !== null && ! EmployeeAssessment::query()->where('employee_id', $empDev->id)->where('period_id', $periodQ2->id)->exists()) {
                $assessmentDev = EmployeeAssessment::query()->create([
                    'employee_id' => $empDev->id,
                    'period_id' => $periodQ2->id,
                    'final_score' => null,
                    'status' => AssessmentStatus::Draft,
                ]);

                foreach ($periodQ2->template->categories as $categoryModel) {
                    foreach ($categoryModel->indicators as $indicatorModel) {
                        AssessmentDetail::query()->create([
                            'assessment_id' => $assessmentDev->id,
                            'indicator_id' => $indicatorModel->id,
                            'weight_snapshot' => $indicatorModel->finalWeight($categoryModel->weight),
                        ]);
                    }
                }
            }
        });
    }

    private function seedCompanyB(Company $companyB, User $superAdminUser): void
    {
        app(CompanyContext::class)->runAs($companyB, function () use ($superAdminUser): void {
            $deptOps = Department::query()->updateOrCreate(
                ['code' => 'OPS'],
                ['name' => 'Operasional', 'parent_id' => null],
            );

            $posStaff = Position::query()->updateOrCreate(
                ['code' => 'OPS-STF'],
                ['name' => 'Staf Operasional', 'description' => 'Menangani operasional harian perusahaan.'],
            );

            $empB = Employee::query()->updateOrCreate(
                ['employee_number' => 'SMK-001'],
                [
                    'user_id' => $superAdminUser->id,
                    'name' => 'Rina Wijaya',
                    'department_id' => $deptOps->id,
                    'position_id' => $posStaff->id,
                    'join_date' => '2023-07-01',
                    'employment_status' => Employee::STATUS_ACTIVE,
                ],
            );

            $scheduleB = WorkSchedule::query()->updateOrCreate(
                ['name' => 'Reguler Cabang'],
                [
                    'start_time' => '09:00:00',
                    'end_time' => '18:00:00',
                    'late_tolerance_minutes' => 10,
                ],
            );

            if (! EmployeeSchedule::query()->where('employee_id', $empB->id)->exists()) {
                EmployeeSchedule::query()->create([
                    'employee_id' => $empB->id,
                    'work_schedule_id' => $scheduleB->id,
                    'effective_from' => '2026-01-01',
                    'effective_until' => null,
                ]);
            }
        });
    }
}
