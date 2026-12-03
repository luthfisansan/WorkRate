<?php

namespace Tests\Feature\Work;

use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Work\Enums\TaskReviewResult;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\ProjectMember;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class TaskWorklogAndReviewTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected Department $deptA;

    protected Position $posA;

    protected Project $projectA;

    protected User $userAssignee;

    protected User $userOtherStaff;

    protected User $userDirectSupervisor;

    protected Employee $empAssignee;

    protected Employee $empOtherStaff;

    protected Employee $empDirectSupervisor;

    protected Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->userAssignee = $this->userA;
        $this->userOtherStaff = User::factory()->create();
        $this->userDirectSupervisor = User::factory()->create();

        $this->assignCompanyRole($this->userAssignee, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->userOtherStaff, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        // Supervisor langsung TANPA permission tasks.review untuk menguji aturan supervisor karyawan bersangkutan
        $supervisorWithoutReviewPerm = Role::query()->create([
            'company_id' => $this->companyA->id,
            'name' => 'Atasan Tanpa Review Global',
            'code' => 'direct_sup_only',
        ]);
        $viewPerm = Permission::query()->where('code', 'tasks.view')->firstOrFail();
        $supervisorWithoutReviewPerm->permissions()->sync([$viewPerm->id]);
        $membershipSup = CompanyUser::factory()->create([
            'company_id' => $this->companyA->id,
            'user_id' => $this->userDirectSupervisor->id,
        ]);
        $membershipSup->roles()->sync([$supervisorWithoutReviewPerm->id]);

        $this->inCompany($this->companyA, function (): void {
            $this->deptA = Department::factory()->create();
            $this->posA = Position::factory()->create();
            $this->projectA = Project::factory()->create(['department_id' => $this->deptA->id]);

            $this->empAssignee = Employee::factory()->forUser($this->userAssignee)->create([
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);
            $this->empOtherStaff = Employee::factory()->forUser($this->userOtherStaff)->create([
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);
            $this->empDirectSupervisor = Employee::factory()->forUser($this->userDirectSupervisor)->create([
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);

            ProjectMember::factory()->create(['project_id' => $this->projectA->id, 'employee_id' => $this->empAssignee->id]);
            ProjectMember::factory()->create(['project_id' => $this->projectA->id, 'employee_id' => $this->empOtherStaff->id]);

            EmployeeSupervisor::query()->create([
                'employee_id' => $this->empAssignee->id,
                'supervisor_id' => $this->empDirectSupervisor->id,
                'effective_from' => now()->subMonth()->toDateString(),
                'effective_until' => null,
            ]);

            $this->task = Task::factory()->create([
                'project_id' => $this->projectA->id,
                'created_by' => $this->empDirectSupervisor->id,
                'status' => TaskStatus::InReview,
                'effort_points' => '10.00',
            ]);

            TaskAssignment::query()->create([
                'task_id' => $this->task->id,
                'employee_id' => $this->empAssignee->id,
                'contribution_points' => '10.00',
                'assigned_at' => now(),
            ]);
        });
    }

    public function test_employee_cannot_record_worklog_on_task_not_assigned_to_them(): void
    {
        // userOtherStaff adalah anggota proyek tetapi TIDAK di-assign ke task
        $this->actingInCompany($this->userOtherStaff, $this->companyA)
            ->post(route('tasks.worklogs.store', $this->task), [
                'duration_minutes' => 45,
                'work_date' => now()->toDateString(),
                'description' => 'Mencoba isi worklog orang lain',
            ])
            ->assertForbidden();

        // userAssignee di-assign ke task -> berhasil
        $this->actingInCompany($this->userAssignee, $this->companyA)
            ->post(route('tasks.worklogs.store', $this->task), [
                'duration_minutes' => 45,
                'work_date' => now()->toDateString(),
                'description' => 'Menyelesaikan modul validasi.',
            ])
            ->assertRedirect(route('tasks.show', $this->task));

        $this->assertDatabaseHas('task_worklogs', [
            'task_id' => $this->task->id,
            'employee_id' => $this->empAssignee->id,
            'duration_minutes' => 45,
        ]);
    }

    public function test_worklog_rejects_non_positive_duration_and_future_date(): void
    {
        $this->actingInCompany($this->userAssignee, $this->companyA)
            ->from(route('tasks.show', $this->task))
            ->post(route('tasks.worklogs.store', $this->task), [
                'duration_minutes' => 0,
                'work_date' => now()->addDay()->toDateString(),
            ])
            ->assertSessionHasErrors(['duration_minutes', 'work_date']);
    }

    public function test_only_assignee_supervisor_or_tasks_review_holder_can_review_task(): void
    {
        // userOtherStaff bukan supervisor assignee dan tidak punya tasks.review -> 403
        $this->actingInCompany($this->userOtherStaff, $this->companyA)
            ->post(route('tasks.reviews.store', $this->task), [
                'result' => TaskReviewResult::Approved->value,
                'notes' => 'Review ilegal',
            ])
            ->assertForbidden();

        // Supervisor langsung dari assignee boleh memberi review needs_revision -> status kembali in_progress
        $this->actingInCompany($this->userDirectSupervisor, $this->companyA)
            ->post(route('tasks.reviews.store', $this->task), [
                'result' => TaskReviewResult::NeedsRevision->value,
                'notes' => 'Lengkapi unit test.',
            ])
            ->assertRedirect(route('tasks.show', $this->task));

        $this->assertSame(TaskStatus::InProgress, $this->task->fresh()->status);

        // Kembalikan ke in_review lalu approve oleh supervisor langsung -> status done & completed_at terisi
        $this->actingInCompany($this->userAssignee, $this->companyA)
            ->patch(route('tasks.status.update', $this->task), ['status' => TaskStatus::InReview->value]);

        $this->actingInCompany($this->userDirectSupervisor, $this->companyA)
            ->post(route('tasks.reviews.store', $this->task), [
                'result' => TaskReviewResult::Approved->value,
                'notes' => 'Sudah lengkap.',
            ])
            ->assertRedirect(route('tasks.show', $this->task));

        $fresh = $this->task->fresh();
        $this->assertSame(TaskStatus::Done, $fresh->status);
        $this->assertNotNull($fresh->completed_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'task.reviewed',
            'company_id' => $this->companyA->id,
        ]);
    }
}
