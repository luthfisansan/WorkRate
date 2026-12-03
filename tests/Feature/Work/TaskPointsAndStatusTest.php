<?php

namespace Tests\Feature\Work;

use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAssignment;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class TaskPointsAndStatusTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected Department $deptA;

    protected Position $posA;

    protected Project $projectA;

    protected Employee $empSupervisor;

    protected Employee $empOne;

    protected Employee $empTwo;

    protected Employee $empThree;

    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_SUPERVISOR);

        $this->staffUser = User::factory()->create();
        $this->assignCompanyRole($this->staffUser, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        $this->inCompany($this->companyA, function (): void {
            $this->deptA = Department::factory()->create();
            $this->posA = Position::factory()->create();
            $this->projectA = Project::factory()->create(['department_id' => $this->deptA->id]);

            $this->empSupervisor = Employee::factory()->forUser($this->userA)->create([
                'name' => 'Supervisor A',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);
            $this->empOne = Employee::factory()->forUser($this->staffUser)->create([
                'name' => 'Karyawan Satu',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);
            $this->empTwo = Employee::factory()->create([
                'name' => 'Karyawan Dua',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);
            $this->empThree = Employee::factory()->create([
                'name' => 'Karyawan Tiga',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);
        });
    }

    public function test_total_contribution_points_exceeding_effort_points_is_rejected(): void
    {
        $task = $this->inCompany($this->companyA, fn () => Task::factory()->create([
            'project_id' => $this->projectA->id,
            'created_by' => $this->empSupervisor->id,
            'effort_points' => '10.00',
        ]));

        // Melebihi 10.00 ditolak validasi
        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('tasks.show', $task))
            ->post(route('tasks.assignments.sync', $task), [
                'assignments' => [
                    ['employee_id' => $this->empOne->id, 'contribution_points' => '6.00'],
                    ['employee_id' => $this->empTwo->id, 'contribution_points' => '5.00'],
                ],
            ])
            ->assertSessionHasErrors(['assignments']);

        // Jumlah 10.00 diterima & tercatat di audit_logs
        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('tasks.assignments.sync', $task), [
                'assignments' => [
                    ['employee_id' => $this->empOne->id, 'contribution_points' => '6.00'],
                    ['employee_id' => $this->empTwo->id, 'contribution_points' => '4.00'],
                ],
            ])
            ->assertRedirect(route('tasks.show', $task));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'task.assigned',
            'company_id' => $this->companyA->id,
            'auditable_id' => $task->id,
        ]);

        // Model guard menolak penambahan poin yang membuat total > effort_points
        $this->expectException(DomainException::class);

        $this->inCompany($this->companyA, fn () => TaskAssignment::query()->create([
            'task_id' => $task->id,
            'employee_id' => $this->empThree->id,
            'contribution_points' => '1.00',
            'assigned_at' => now(),
        ]));
    }

    public function test_split_evenly_distributes_effort_points_without_exceeding_total(): void
    {
        $task = $this->inCompany($this->companyA, function (): Task {
            $task = Task::factory()->create([
                'project_id' => $this->projectA->id,
                'created_by' => $this->empSupervisor->id,
                'effort_points' => '10.00',
            ]);

            foreach ([$this->empOne, $this->empTwo, $this->empThree] as $emp) {
                TaskAssignment::query()->create([
                    'task_id' => $task->id,
                    'employee_id' => $emp->id,
                    'contribution_points' => '0.00',
                    'assigned_at' => now(),
                ]);
            }

            return $task;
        });

        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('tasks.assignments.split', $task))
            ->assertRedirect(route('tasks.show', $task));

        $points = $this->inCompany($this->companyA, fn () => $task->assignments()->orderBy('id')->pluck('contribution_points')->all());

        $this->assertSame(['3.34', '3.33', '3.33'], $points);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'task.points_split_evenly',
            'company_id' => $this->companyA->id,
            'auditable_id' => $task->id,
        ]);
    }

    public function test_invalid_status_transition_is_rejected_and_valid_transitions_write_history(): void
    {
        $task = $this->inCompany($this->companyA, function (): Task {
            $task = Task::factory()->create([
                'project_id' => $this->projectA->id,
                'created_by' => $this->empSupervisor->id,
                'status' => TaskStatus::Todo,
            ]);

            TaskAssignment::query()->create([
                'task_id' => $task->id,
                'employee_id' => $this->empOne->id,
                'contribution_points' => '5.00',
                'assigned_at' => now(),
            ]);

            return $task;
        });

        // todo -> done langsung tidak valid
        $this->actingInCompany($this->staffUser, $this->companyA)
            ->from(route('tasks.show', $task))
            ->patch(route('tasks.status.update', $task), ['status' => TaskStatus::Done->value])
            ->assertSessionHasErrors(['status']);

        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);

        // todo -> in_progress -> in_review -> done
        $this->actingInCompany($this->staffUser, $this->companyA)
            ->patch(route('tasks.status.update', $task), ['status' => TaskStatus::InProgress->value])
            ->assertRedirect(route('tasks.show', $task));

        $this->actingInCompany($this->staffUser, $this->companyA)
            ->patch(route('tasks.status.update', $task), ['status' => TaskStatus::InReview->value])
            ->assertRedirect(route('tasks.show', $task));

        $this->actingInCompany($this->userA, $this->companyA)
            ->patch(route('tasks.status.update', $task), ['status' => TaskStatus::Done->value])
            ->assertRedirect(route('tasks.show', $task));

        $doneTask = $task->fresh();
        $this->assertSame(TaskStatus::Done, $doneTask->status);
        $this->assertNotNull($doneTask->completed_at);

        // Karyawan biasa tidak bisa mengembalikan done -> todo
        $this->actingInCompany($this->staffUser, $this->companyA)
            ->from(route('tasks.show', $task))
            ->patch(route('tasks.status.update', $task), ['status' => TaskStatus::Todo->value])
            ->assertSessionHasErrors(['status']);

        // Reviewer dapat melakukan reopen done -> todo
        $this->actingInCompany($this->userA, $this->companyA)
            ->patch(route('tasks.status.update', $task), ['status' => TaskStatus::Todo->value])
            ->assertRedirect(route('tasks.show', $task));

        $reopenedTask = $task->fresh();
        $this->assertSame(TaskStatus::Todo, $reopenedTask->status);
        $this->assertNull($reopenedTask->completed_at);

        $this->assertDatabaseHas('task_status_histories', [
            'task_id' => $task->id,
            'old_status' => TaskStatus::InReview->value,
            'new_status' => TaskStatus::Done->value,
        ]);
        $this->assertDatabaseHas('task_status_histories', [
            'task_id' => $task->id,
            'old_status' => TaskStatus::Done->value,
            'new_status' => TaskStatus::Todo->value,
        ]);
    }
}
