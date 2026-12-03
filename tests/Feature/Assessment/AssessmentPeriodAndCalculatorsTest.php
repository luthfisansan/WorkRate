<?php

namespace Tests\Feature\Assessment;

use App\Domain\Assessment\Calculators\IndicatorCalculatorRegistry;
use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Enums\LeaveType;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Work\Enums\TaskReviewResult;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAssignment;
use App\Domain\Work\Models\TaskReview;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class AssessmentPeriodAndCalculatorsTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $hrdA;

    protected Position $posA;

    protected Department $deptA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdA = User::factory()->create(['email' => 'hrd-period@nusantara.test']);
        $this->assignCompanyRole($this->hrdA, $this->companyA, RbacCatalog::ROLE_HRD);

        $this->inCompany($this->companyA, function (): void {
            $this->deptA = Department::factory()->create();
            $this->posA = Position::factory()->create();
        });
    }

    public function test_generate_quarters_creates_exact_q1_to_q4_dates_and_rejects_overlap_or_draft_template(): void
    {
        /** @var AssessmentTemplate $draftTpl */
        $draftTpl = $this->inCompany($this->companyA, fn () => AssessmentTemplate::factory()->create([
            'position_id' => $this->posA->id,
            'status' => TemplateStatus::Draft,
        ]));

        // Template berstatus draft tidak boleh dibuatkan periode
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-periods.generate-quarters'), [
                'template_id' => $draftTpl->id,
                'year' => 2026,
            ])
            ->assertSessionHasErrors('period');

        /** @var AssessmentTemplate $activeTpl */
        $activeTpl = $this->inCompany($this->companyA, fn () => AssessmentTemplate::factory()->create([
            'position_id' => $this->posA->id,
            'status' => TemplateStatus::Active,
        ]));

        // Buat Q1-Q4 Tahun 2026
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-periods.generate-quarters'), [
                'template_id' => $activeTpl->id,
                'year' => 2026,
            ])
            ->assertRedirect(route('assessment-periods.index', ['template_id' => $activeTpl->id]));

        $periods = $this->inCompany($this->companyA, fn () => AssessmentPeriod::query()
            ->where('template_id', $activeTpl->id)
            ->orderBy('start_date')
            ->get());

        $this->assertCount(4, $periods);
        $this->assertSame('Q1 2026', $periods[0]->period_name);
        $this->assertSame('2026-01-01', $periods[0]->start_date->toDateString());
        $this->assertSame('2026-03-31', $periods[0]->end_date->toDateString());

        $this->assertSame('Q2 2026', $periods[1]->period_name);
        $this->assertSame('2026-04-01', $periods[1]->start_date->toDateString());
        $this->assertSame('2026-06-30', $periods[1]->end_date->toDateString());

        $this->assertSame('Q3 2026', $periods[2]->period_name);
        $this->assertSame('2026-07-01', $periods[2]->start_date->toDateString());
        $this->assertSame('2026-09-30', $periods[2]->end_date->toDateString());

        $this->assertSame('Q4 2026', $periods[3]->period_name);
        $this->assertSame('2026-10-01', $periods[3]->start_date->toDateString());
        $this->assertSame('2026-12-31', $periods[3]->end_date->toDateString());

        // Periode tumpang tindih pada template yang sama ditolak
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-periods.store'), [
                'template_id' => $activeTpl->id,
                'period_name' => 'Sisipan Q2',
                'start_date' => '2026-05-01',
                'end_date' => '2026-05-31',
            ])
            ->assertSessionHasErrors('period');

        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $this->companyA->id,
            'action' => 'assessment_period.quarters_generated',
        ]);
    }

    public function test_all_six_automatic_calculators_return_accurate_values_from_stage_5_and_6_services(): void
    {
        $this->inCompany($this->companyA, function (): void {
            $employee = Employee::factory()->create([
                'user_id' => null,
                'name' => 'Nadia Developer',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);
            $reviewer = Employee::factory()->create([
                'user_id' => $this->hrdA->id,
                'name' => 'Lead Reviewer',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);

            $template = AssessmentTemplate::factory()->create([
                'position_id' => $this->posA->id,
                'status' => TemplateStatus::Active,
            ]);
            $q2 = AssessmentPeriod::factory()->create([
                'template_id' => $template->id,
                'period_name' => 'Q2 2026',
                'start_date' => '2026-04-01',
                'end_date' => '2026-06-30',
                'status' => AssessmentPeriodStatus::Open,
            ]);

            $project = Project::factory()->create(['department_id' => $this->deptA->id]);

            // Task 1: Done tepat waktu di Q2 (6.50 poin)
            $t1 = Task::factory()->create([
                'project_id' => $project->id,
                'created_by' => $reviewer->id,
                'status' => TaskStatus::Done,
                'effort_points' => '10.00',
                'due_at' => CarbonImmutable::parse('2026-05-10 17:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
                'completed_at' => CarbonImmutable::parse('2026-05-09 15:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
            ]);
            TaskAssignment::factory()->create([
                'task_id' => $t1->id,
                'employee_id' => $employee->id,
                'contribution_points' => '6.50',
            ]);

            // Task 2: Done terlambat di Q2 (3.50 poin)
            $t2 = Task::factory()->create([
                'project_id' => $project->id,
                'created_by' => $reviewer->id,
                'status' => TaskStatus::Done,
                'effort_points' => '10.00',
                'due_at' => CarbonImmutable::parse('2026-05-15 17:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
                'completed_at' => CarbonImmutable::parse('2026-05-18 10:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
            ]);
            TaskAssignment::factory()->create([
                'task_id' => $t2->id,
                'employee_id' => $employee->id,
                'contribution_points' => '3.50',
            ]);

            // Task 3: Masih in_progress (tidak dihitung ke task_points_completed atau task_on_time_rate)
            $t3 = Task::factory()->create([
                'project_id' => $project->id,
                'created_by' => $reviewer->id,
                'status' => TaskStatus::InProgress,
                'effort_points' => '8.00',
                'completed_at' => null,
            ]);
            TaskAssignment::factory()->create([
                'task_id' => $t3->id,
                'employee_id' => $employee->id,
                'contribution_points' => '8.00',
            ]);

            // Task 4: Done di Q1 (di luar Q2, tidak ikut terhitung)
            $t4 = Task::factory()->create([
                'project_id' => $project->id,
                'created_by' => $reviewer->id,
                'status' => TaskStatus::Done,
                'effort_points' => '5.00',
                'completed_at' => CarbonImmutable::parse('2026-03-25 12:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
            ]);
            TaskAssignment::factory()->create([
                'task_id' => $t4->id,
                'employee_id' => $employee->id,
                'contribution_points' => '5.00',
            ]);

            // Reviews dalam Q2: 2 approved, 1 needs_revision => 66.6666% approval, 33.3333% rework
            $r1 = TaskReview::factory()->create(['task_id' => $t1->id, 'reviewer_id' => $reviewer->id, 'result' => TaskReviewResult::Approved]);
            $r2 = TaskReview::factory()->create(['task_id' => $t2->id, 'reviewer_id' => $reviewer->id, 'result' => TaskReviewResult::NeedsRevision]);
            $r3 = TaskReview::factory()->create(['task_id' => $t2->id, 'reviewer_id' => $reviewer->id, 'result' => TaskReviewResult::Approved]);
            foreach ([$r1, $r2, $r3] as $review) {
                $review->forceFill(['created_at' => CarbonImmutable::parse('2026-05-16 12:00:00', 'Asia/Jakarta')->setTimezone('UTC')])->save();
            }

            // Data Absensi Q2: 2 present, 1 late, 1 absent, 1 cuti approved (tidak masuk absent/denominator hadir)
            Attendance::factory()->create(['employee_id' => $employee->id, 'attendance_date' => '2026-05-01', 'status' => AttendanceStatus::Present, 'recorded_by' => $this->hrdA->id]);
            Attendance::factory()->create(['employee_id' => $employee->id, 'attendance_date' => '2026-05-02', 'status' => AttendanceStatus::Present, 'recorded_by' => $this->hrdA->id]);
            Attendance::factory()->create(['employee_id' => $employee->id, 'attendance_date' => '2026-05-03', 'status' => AttendanceStatus::Late, 'recorded_by' => $this->hrdA->id]);
            Attendance::factory()->create(['employee_id' => $employee->id, 'attendance_date' => '2026-05-04', 'status' => AttendanceStatus::Absent, 'check_in' => null, 'check_out' => null, 'recorded_by' => $this->hrdA->id]);
            LeaveRequest::factory()->create([
                'employee_id' => $employee->id,
                'start_date' => '2026-05-05',
                'end_date' => '2026-05-05',
                'leave_type' => LeaveType::Annual,
                'approval_status' => ApprovalStatus::Approved,
            ]);

            $registry = app(IndicatorCalculatorRegistry::class);

            $this->assertSame('50.0000', $registry->calculate('task_on_time_rate', $employee, $q2));
            $this->assertSame('10.0000', $registry->calculate('task_points_completed', $employee, $q2));
            $this->assertSame('66.6666', $registry->calculate('review_approval_rate', $employee, $q2));
            $this->assertSame('33.3333', $registry->calculate('rework_rate', $employee, $q2));
            $this->assertSame('75.0000', $registry->calculate('attendance_rate', $employee, $q2));
            $this->assertSame('1.0000', $registry->calculate('late_count', $employee, $q2));
        });
    }
}
