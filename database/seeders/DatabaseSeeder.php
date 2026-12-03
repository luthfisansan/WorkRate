<?php

namespace Database\Seeders;

use App\Domain\Assessment\Enums\AssessmentApprovalDecision;
use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentApproval;
use App\Domain\Assessment\Models\AssessmentCalculationRun;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentFormulaConfig;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentIndicatorValue;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentScoreSnapshot;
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

        $adminUser = $this->upsertCompanyAccount(
            company: $companyA,
            email: 'admin@workrate.test',
            name: 'Budi Santoso',
            roleCode: RbacCatalog::ROLE_COMPANY_ADMIN,
        );

        $hrdUserA = $this->upsertCompanyAccount(
            company: $companyA,
            email: 'hrd@nusantara.test',
            name: 'Dewi Kartika',
            roleCode: RbacCatalog::ROLE_HRD,
        );

        $empUserA = $this->upsertCompanyAccount(
            company: $companyA,
            email: 'andi@nusantara.test',
            name: 'Andi Kurniawan',
            roleCode: RbacCatalog::ROLE_EMPLOYEE,
        );

        $superAdminUser = $this->upsertCompanyAccount(
            company: $companyB,
            email: 'superadmin@workrate.test',
            name: 'Rina Wijaya',
            roleCode: RbacCatalog::ROLE_EMPLOYEE,
        );
        $superAdminUser->platformRoles()->syncWithoutDetaching([$superAdminRole->id]);

        $hrdUserB = $this->upsertCompanyAccount(
            company: $companyB,
            email: 'hrd@samudera.test',
            name: 'Nadia Putri',
            roleCode: RbacCatalog::ROLE_COMPANY_ADMIN,
        );

        $empUserB = $this->upsertCompanyAccount(
            company: $companyB,
            email: 'fajar@samudera.test',
            name: 'Fajar Nugroho',
            roleCode: RbacCatalog::ROLE_EMPLOYEE,
        );

        $this->seedCompanyA($companyA, $adminUser, $hrdUserA, $empUserA);
        $this->seedCompanyB($companyB, $superAdminUser, $hrdUserB, $empUserB);
    }

    private function upsertCompanyAccount(Company $company, string $email, string $name, string $roleCode): User
    {
        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => 'password123',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $membership = CompanyUser::query()->updateOrCreate(
            ['company_id' => $company->id, 'user_id' => $user->id],
            ['status' => CompanyUser::STATUS_ACTIVE],
        );

        $role = Role::query()
            ->where('company_id', $company->id)
            ->where('code', $roleCode)
            ->firstOrFail();

        $membership->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    private function seedCompanyA(Company $companyA, User $adminUser, User $hrdUserA, User $empUserA): void
    {
        app(CompanyContext::class)->runAs($companyA, function () use ($adminUser, $hrdUserA, $empUserA): void {
            $deptIt = Department::query()->updateOrCreate(
                ['code' => 'TECH'],
                ['name' => 'IT', 'parent_id' => null],
            );

            $deptEng = Department::query()->updateOrCreate(
                ['code' => 'ENG'],
                ['name' => 'Pengembangan Produk', 'parent_id' => $deptIt->id],
            );

            $deptFinance = Department::query()->updateOrCreate(
                ['code' => 'FIN'],
                ['name' => 'Finance', 'parent_id' => null],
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

            $posFinance = Position::query()->updateOrCreate(
                ['code' => 'FIN-ANL'],
                ['name' => 'Finance Analyst', 'description' => 'Menyusun laporan keuangan, anggaran, dan rekonsiliasi.'],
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
                    'user_id' => $empUserA->id,
                    'name' => 'Andi Kurniawan',
                    'department_id' => $deptEng->id,
                    'position_id' => $posEngineer->id,
                    'join_date' => '2024-03-01',
                    'employment_status' => Employee::STATUS_ACTIVE,
                ],
            );

            $empHr = Employee::query()->updateOrCreate(
                ['employee_number' => 'NST-003'],
                [
                    'user_id' => $hrdUserA->id,
                    'name' => 'Dewi Kartika',
                    'department_id' => $deptHr->id,
                    'position_id' => $posHr->id,
                    'join_date' => '2024-06-10',
                    'employment_status' => Employee::STATUS_ACTIVE,
                ],
            );

            $empFinance = Employee::query()->updateOrCreate(
                ['employee_number' => 'NST-004'],
                [
                    'user_id' => null,
                    'name' => 'Sari Puspita',
                    'department_id' => $deptFinance->id,
                    'position_id' => $posFinance->id,
                    'join_date' => '2024-09-01',
                    'employment_status' => Employee::STATUS_ACTIVE,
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
                    'department_id' => $deptIt->id,
                    'name' => 'Pengembangan Portal Kerja',
                    'description' => 'Modernisasi alur operasional internal dan pencatatan kinerja tim.',
                    'status' => ProjectStatus::Active,
                    'start_date' => '2026-01-05',
                    'end_date' => '2026-06-30',
                ],
            );

            $projectFin = Project::query()->updateOrCreate(
                ['code' => 'FIN-AUDIT'],
                [
                    'department_id' => $deptFinance->id,
                    'name' => 'Rekonsiliasi Keuangan Triwulanan',
                    'description' => 'Penutupan pembukuan dan verifikasi anggaran departemen.',
                    'status' => ProjectStatus::Active,
                    'start_date' => '2026-01-10',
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
            ProjectMember::query()->updateOrCreate(
                ['project_id' => $projectFin->id, 'employee_id' => $empFinance->id],
                ['project_role' => ProjectMember::ROLE_MEMBER],
            );

            $labelBackend = TaskLabel::query()->updateOrCreate(['name' => 'Backend'], ['color' => '#1e3a5f']);
            $labelUi = TaskLabel::query()->updateOrCreate(['name' => 'Antarmuka'], ['color' => '#0369a1']);

            if (! Task::query()->where('task_code', 'WR-100')->exists()) {
                $taskDone = Task::query()->create([
                    'project_id' => $project->id,
                    'created_by' => $empManager->id,
                    'task_code' => 'WR-100',
                    'title' => 'Setup skema database & RBAC perusahaan',
                    'description' => 'Menyiapkan struktur multi-company PostgreSQL dan seeder role.',
                    'priority' => TaskPriority::High,
                    'status' => TaskStatus::Done,
                    'complexity' => TaskComplexity::Complex,
                    'effort_points' => '20.00',
                    'due_at' => '2026-03-15 17:00:00',
                    'completed_at' => '2026-03-12 16:00:00',
                ]);
                $taskDone->labels()->sync([$labelBackend->id]);
                TaskAssignment::query()->create([
                    'task_id' => $taskDone->id,
                    'employee_id' => $empDev->id,
                    'contribution_points' => '20.00',
                    'assigned_at' => '2026-01-10 09:00:00',
                ]);
                TaskWorklog::query()->create([
                    'task_id' => $taskDone->id,
                    'employee_id' => $empDev->id,
                    'duration_minutes' => 360,
                    'work_date' => '2026-03-12',
                    'description' => 'Finalisasi migration dan verifikasi test.',
                ]);
            }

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

            foreach ([$empManager, $empDev, $empHr, $empFinance] as $scheduledEmployee) {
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
                ['employee_id' => $empManager->id, 'attendance_date' => $today],
                [
                    'check_in' => now('Asia/Jakarta')->setTime(8, 5)->setTimezone('UTC'),
                    'check_out' => now('Asia/Jakarta')->setTime(17, 10)->setTimezone('UTC'),
                    'status' => AttendanceStatus::Present,
                    'recorded_by' => $adminUser->id,
                    'notes' => 'Hadir tepat waktu sesuai jadwal reguler.',
                ],
            );

            Attendance::query()->updateOrCreate(
                ['employee_id' => $empDev->id, 'attendance_date' => $today],
                [
                    'check_in' => now('Asia/Jakarta')->setTime(8, 25)->setTimezone('UTC'),
                    'check_out' => now('Asia/Jakarta')->setTime(17, 15)->setTimezone('UTC'),
                    'status' => AttendanceStatus::Late,
                    'recorded_by' => $adminUser->id,
                    'notes' => 'Terlambat 10 menit melewati batas toleransi.',
                ],
            );

            Attendance::query()->updateOrCreate(
                ['employee_id' => $empFinance->id, 'attendance_date' => $today],
                [
                    'check_in' => now('Asia/Jakarta')->setTime(7, 55)->setTimezone('UTC'),
                    'check_out' => now('Asia/Jakarta')->setTime(17, 0)->setTimezone('UTC'),
                    'status' => AttendanceStatus::Present,
                    'recorded_by' => $hrdUserA->id,
                    'notes' => 'Hadir tepat waktu.',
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

            $template = AssessmentTemplate::query()
                ->where('name', 'Evaluasi Kinerja Software Engineer')
                ->first();

            if ($template === null) {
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
            }

            $periodQ1 = AssessmentPeriod::query()->firstOrCreate(
                ['template_id' => $template->id, 'period_name' => 'Q1 2026'],
                [
                    'start_date' => '2026-01-01',
                    'end_date' => '2026-03-31',
                    'status' => AssessmentPeriodStatus::Locked,
                ],
            );

            $periodQ2 = AssessmentPeriod::query()->firstOrCreate(
                ['template_id' => $template->id, 'period_name' => 'Q2 2026'],
                [
                    'start_date' => '2026-04-01',
                    'end_date' => '2026-06-30',
                    'status' => AssessmentPeriodStatus::Open,
                ],
            );

            $template->loadMissing('categories.indicators');

            // Isi penilaian terkunci + snapshot SAW untuk periode Q1 2026
            if (! EmployeeAssessment::query()->where('employee_id', $empDev->id)->where('period_id', $periodQ1->id)->exists()) {
                $lockedQ1 = EmployeeAssessment::query()->create([
                    'employee_id' => $empDev->id,
                    'period_id' => $periodQ1->id,
                    'final_score' => '88.5000',
                    'status' => AssessmentStatus::Locked,
                ]);

                $snapshotDetails = [];
                foreach ($template->categories as $categoryModel) {
                    foreach ($categoryModel->indicators as $indicatorModel) {
                        $finalWeight = $indicatorModel->finalWeight($categoryModel->weight);
                        $detail = AssessmentDetail::query()->create([
                            'assessment_id' => $lockedQ1->id,
                            'indicator_id' => $indicatorModel->id,
                            'weight_snapshot' => $finalWeight,
                            'raw_value' => '90.0000',
                            'normalized_score' => '0.8850',
                            'final_contribution' => bcmul(bcdiv((string) $finalWeight, '100', 8), '88.5000', 4),
                        ]);

                        $snapshotDetails[] = [
                            'indicator_id' => $indicatorModel->id,
                            'indicator_name' => $indicatorModel->name,
                            'weight_snapshot' => (string) $finalWeight,
                            'raw_value' => $detail->raw_value,
                            'normalized_score' => $detail->normalized_score,
                            'final_contribution' => $detail->final_contribution,
                        ];
                    }
                }

                AssessmentApproval::query()->create([
                    'assessment_id' => $lockedQ1->id,
                    'approver_id' => $hrdUserA->id,
                    'decision' => AssessmentApprovalDecision::Approved,
                    'notes' => 'Disetujui dan dikunci sebagai arsip triwulan Q1 2026.',
                ]);

                AssessmentCalculationRun::query()->create([
                    'period_id' => $periodQ1->id,
                    'assessment_id' => $lockedQ1->id,
                    'triggered_by' => $adminUser->id,
                    'formula_version' => 'saw-v1',
                    'summary_inputs' => ['source' => 'demo_seeder', 'template_version' => $template->version],
                    'run_at' => '2026-04-01 09:00:00',
                ]);

                AssessmentScoreSnapshot::query()->create([
                    'assessment_id' => $lockedQ1->id,
                    'snapshot_data' => [
                        'final_score' => '88.5000',
                        'status' => AssessmentStatus::Locked->value,
                        'details' => $snapshotDetails,
                    ],
                    'locked_by' => $hrdUserA->id,
                    'locked_at' => '2026-04-02 10:05:00',
                ]);
            }

            if (! EmployeeAssessment::query()->where('employee_id', $empDev->id)->where('period_id', $periodQ2->id)->exists()) {
                $assessmentDev = EmployeeAssessment::query()->create([
                    'employee_id' => $empDev->id,
                    'period_id' => $periodQ2->id,
                    'final_score' => null,
                    'status' => AssessmentStatus::Draft,
                ]);

                foreach ($template->categories as $categoryModel) {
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

    private function seedCompanyB(Company $companyB, User $superAdminUser, User $hrdUserB, User $empUserB): void
    {
        app(CompanyContext::class)->runAs($companyB, function () use ($superAdminUser, $hrdUserB, $empUserB): void {
            $deptHrd = Department::query()->updateOrCreate(
                ['code' => 'HRD'],
                ['name' => 'HRD', 'parent_id' => null],
            );

            $deptMarketing = Department::query()->updateOrCreate(
                ['code' => 'MKT'],
                ['name' => 'Marketing', 'parent_id' => null],
            );

            $posHrMgr = Position::query()->updateOrCreate(
                ['code' => 'HR-MGR'],
                ['name' => 'Manajer HRD', 'description' => 'Mengelola SDM dan penilaian kinerja PT Samudera Karya.'],
            );

            $posMarketing = Position::query()->updateOrCreate(
                ['code' => 'MKT-SPEC'],
                ['name' => 'Spesialis Marketing', 'description' => 'Menjalankan kampanye akuisisi pelanggan dan brand.'],
            );

            $empRina = Employee::query()->updateOrCreate(
                ['employee_number' => 'SMK-001'],
                [
                    'user_id' => $superAdminUser->id,
                    'name' => 'Rina Wijaya',
                    'department_id' => $deptHrd->id,
                    'position_id' => $posHrMgr->id,
                    'join_date' => '2023-07-01',
                    'employment_status' => Employee::STATUS_ACTIVE,
                ],
            );

            $empNadia = Employee::query()->updateOrCreate(
                ['employee_number' => 'SMK-002'],
                [
                    'user_id' => $hrdUserB->id,
                    'name' => 'Nadia Putri',
                    'department_id' => $deptHrd->id,
                    'position_id' => $posHrMgr->id,
                    'join_date' => '2024-01-10',
                    'employment_status' => Employee::STATUS_ACTIVE,
                ],
            );

            $empFajar = Employee::query()->updateOrCreate(
                ['employee_number' => 'SMK-003'],
                [
                    'user_id' => $empUserB->id,
                    'name' => 'Fajar Nugroho',
                    'department_id' => $deptMarketing->id,
                    'position_id' => $posMarketing->id,
                    'join_date' => '2024-04-15',
                    'employment_status' => Employee::STATUS_ACTIVE,
                ],
            );

            if (! EmployeeSupervisor::query()->where('employee_id', $empFajar->id)->exists()) {
                EmployeeSupervisor::query()->create([
                    'employee_id' => $empFajar->id,
                    'supervisor_id' => $empNadia->id,
                    'effective_from' => '2024-04-15',
                    'effective_until' => null,
                ]);
            }

            $projectB = Project::query()->updateOrCreate(
                ['code' => 'SMK-CAMP'],
                [
                    'department_id' => $deptMarketing->id,
                    'name' => 'Kampanye Produk Nasional Q1–Q2',
                    'description' => 'Eksekusi materi promosi digital dan pelaporan prospek.',
                    'status' => ProjectStatus::Active,
                    'start_date' => '2026-01-05',
                    'end_date' => '2026-06-30',
                ],
            );

            ProjectMember::query()->updateOrCreate(
                ['project_id' => $projectB->id, 'employee_id' => $empNadia->id],
                ['project_role' => ProjectMember::ROLE_LEAD],
            );
            ProjectMember::query()->updateOrCreate(
                ['project_id' => $projectB->id, 'employee_id' => $empFajar->id],
                ['project_role' => ProjectMember::ROLE_MEMBER],
            );

            if (! Task::query()->where('task_code', 'SMK-101')->exists()) {
                $taskB1 = Task::query()->create([
                    'project_id' => $projectB->id,
                    'created_by' => $empNadia->id,
                    'task_code' => 'SMK-101',
                    'title' => 'Rilis materi kampanye digital Q1',
                    'description' => 'Publikasi kampanye lintas kanal dan rekap konversi Q1.',
                    'priority' => TaskPriority::High,
                    'status' => TaskStatus::Done,
                    'complexity' => TaskComplexity::Moderate,
                    'effort_points' => '15.00',
                    'due_at' => '2026-03-20 17:00:00',
                    'completed_at' => '2026-03-18 15:30:00',
                ]);
                TaskAssignment::query()->create([
                    'task_id' => $taskB1->id,
                    'employee_id' => $empFajar->id,
                    'contribution_points' => '15.00',
                    'assigned_at' => '2026-01-12 09:00:00',
                ]);
                TaskWorklog::query()->create([
                    'task_id' => $taskB1->id,
                    'employee_id' => $empFajar->id,
                    'duration_minutes' => 240,
                    'work_date' => '2026-03-18',
                    'description' => 'Penyelesaian laporan performa kampanye Q1.',
                ]);
            }

            if (! Task::query()->where('task_code', 'SMK-102')->exists()) {
                $taskB2 = Task::query()->create([
                    'project_id' => $projectB->id,
                    'created_by' => $empNadia->id,
                    'task_code' => 'SMK-102',
                    'title' => 'Evaluasi vendor media Q2',
                    'description' => 'Membandingkan biaya dan jangkauan vendor media.',
                    'priority' => TaskPriority::Medium,
                    'status' => TaskStatus::InProgress,
                    'complexity' => TaskComplexity::Simple,
                    'effort_points' => '10.00',
                    'due_at' => now()->addDays(10),
                ]);
                TaskAssignment::query()->create([
                    'task_id' => $taskB2->id,
                    'employee_id' => $empFajar->id,
                    'contribution_points' => '10.00',
                    'assigned_at' => now()->subDays(1),
                ]);
            }

            $scheduleB = WorkSchedule::query()->updateOrCreate(
                ['name' => 'Reguler Cabang'],
                [
                    'start_time' => '09:00:00',
                    'end_time' => '18:00:00',
                    'late_tolerance_minutes' => 10,
                ],
            );

            foreach ([$empRina, $empNadia, $empFajar] as $empB) {
                if (! EmployeeSchedule::query()->where('employee_id', $empB->id)->exists()) {
                    EmployeeSchedule::query()->create([
                        'employee_id' => $empB->id,
                        'work_schedule_id' => $scheduleB->id,
                        'effective_from' => '2026-01-01',
                        'effective_until' => null,
                    ]);
                }
            }

            $today = now('Asia/Jakarta')->toDateString();

            Attendance::query()->updateOrCreate(
                ['employee_id' => $empNadia->id, 'attendance_date' => $today],
                [
                    'check_in' => now('Asia/Jakarta')->setTime(8, 55)->setTimezone('UTC'),
                    'check_out' => now('Asia/Jakarta')->setTime(18, 5)->setTimezone('UTC'),
                    'status' => AttendanceStatus::Present,
                    'recorded_by' => $hrdUserB->id,
                    'notes' => 'Hadir tepat waktu.',
                ],
            );

            Attendance::query()->updateOrCreate(
                ['employee_id' => $empFajar->id, 'attendance_date' => $today],
                [
                    'check_in' => now('Asia/Jakarta')->setTime(9, 20)->setTimezone('UTC'),
                    'check_out' => now('Asia/Jakarta')->setTime(18, 10)->setTimezone('UTC'),
                    'status' => AttendanceStatus::Late,
                    'recorded_by' => $hrdUserB->id,
                    'notes' => 'Terlambat 10 menit.',
                ],
            );

            $templateB = AssessmentTemplate::query()
                ->where('name', 'Evaluasi Kinerja Marketing')
                ->first();

            if ($templateB === null) {
                $templateB = AssessmentTemplate::query()->create([
                    'position_id' => $posMarketing->id,
                    'name' => 'Evaluasi Kinerja Marketing',
                    'version' => 1,
                    'total_weight' => '100.00',
                    'status' => TemplateStatus::Active,
                ]);

                $catCampaign = AssessmentCategory::query()->create([
                    'template_id' => $templateB->id,
                    'name' => 'Eksekusi Kampanye & Disiplin',
                    'weight' => '100.00',
                ]);

                $indOnTimeB = AssessmentIndicator::query()->create([
                    'category_id' => $catCampaign->id,
                    'name' => 'Ketepatan Waktu Task Marketing',
                    'source_type' => IndicatorSourceType::Automatic,
                    'calculation_type' => 'task_on_time_rate',
                    'criterion_type' => CriterionType::Benefit,
                    'weight' => '60.00',
                ]);
                AssessmentFormulaConfig::query()->create([
                    'indicator_id' => $indOnTimeB->id,
                    'calculator_key' => 'task_on_time_rate',
                ]);

                $indAttendanceB = AssessmentIndicator::query()->create([
                    'category_id' => $catCampaign->id,
                    'name' => 'Tingkat Kehadiran Marketing',
                    'source_type' => IndicatorSourceType::Automatic,
                    'calculation_type' => 'attendance_rate',
                    'criterion_type' => CriterionType::Benefit,
                    'weight' => '40.00',
                ]);
                AssessmentFormulaConfig::query()->create([
                    'indicator_id' => $indAttendanceB->id,
                    'calculator_key' => 'attendance_rate',
                ]);
            }

            $periodBQ1 = AssessmentPeriod::query()->firstOrCreate(
                ['template_id' => $templateB->id, 'period_name' => 'Q1 2026'],
                [
                    'start_date' => '2026-01-01',
                    'end_date' => '2026-03-31',
                    'status' => AssessmentPeriodStatus::Locked,
                ],
            );

            $templateB->loadMissing('categories.indicators');

            if (! EmployeeAssessment::query()->where('employee_id', $empFajar->id)->where('period_id', $periodBQ1->id)->exists()) {
                $lockedB = EmployeeAssessment::query()->create([
                    'employee_id' => $empFajar->id,
                    'period_id' => $periodBQ1->id,
                    'final_score' => '92.0000',
                    'status' => AssessmentStatus::Locked,
                ]);

                $snapshotB = [];
                foreach ($templateB->categories as $categoryModel) {
                    foreach ($categoryModel->indicators as $indicatorModel) {
                        $finalWeight = $indicatorModel->finalWeight($categoryModel->weight);
                        $detail = AssessmentDetail::query()->create([
                            'assessment_id' => $lockedB->id,
                            'indicator_id' => $indicatorModel->id,
                            'weight_snapshot' => $finalWeight,
                            'raw_value' => '92.0000',
                            'normalized_score' => '0.9200',
                            'final_contribution' => bcmul(bcdiv((string) $finalWeight, '100', 8), '92.0000', 4),
                        ]);

                        $snapshotB[] = [
                            'indicator_id' => $indicatorModel->id,
                            'indicator_name' => $indicatorModel->name,
                            'weight_snapshot' => (string) $finalWeight,
                            'raw_value' => $detail->raw_value,
                            'normalized_score' => $detail->normalized_score,
                            'final_contribution' => $detail->final_contribution,
                        ];
                    }
                }

                AssessmentApproval::query()->create([
                    'assessment_id' => $lockedB->id,
                    'approver_id' => $hrdUserB->id,
                    'decision' => AssessmentApprovalDecision::Approved,
                    'notes' => 'Penilaian Q1 2026 Marketing disetujui & dikunci.',
                ]);

                AssessmentCalculationRun::query()->create([
                    'period_id' => $periodBQ1->id,
                    'assessment_id' => $lockedB->id,
                    'triggered_by' => $hrdUserB->id,
                    'formula_version' => 'saw-v1',
                    'summary_inputs' => ['source' => 'demo_seeder', 'template_version' => $templateB->version],
                    'run_at' => '2026-04-01 10:00:00',
                ]);

                AssessmentScoreSnapshot::query()->create([
                    'assessment_id' => $lockedB->id,
                    'snapshot_data' => [
                        'final_score' => '92.0000',
                        'status' => AssessmentStatus::Locked->value,
                        'details' => $snapshotB,
                    ],
                    'locked_by' => $hrdUserB->id,
                    'locked_at' => '2026-04-02 11:05:00',
                ]);
            }
        });
    }
}
