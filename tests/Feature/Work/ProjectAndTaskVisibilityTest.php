<?php

namespace Tests\Feature\Work;

use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Work\Enums\ProjectStatus;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\ProjectMember;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAssignment;
use App\Domain\Work\Models\TaskAttachment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class ProjectAndTaskVisibilityTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected Department $deptA;

    protected Position $posA;

    protected Employee $empAdminA;

    protected Employee $empB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_COMPANY_ADMIN);

        $this->inCompany($this->companyA, function (): void {
            $this->deptA = Department::factory()->create();
            $this->posA = Position::factory()->create();
            $this->empAdminA = Employee::factory()->forUser($this->userA)->create([
                'name' => 'Admin A',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);
        });

        $this->inCompany($this->companyB, function (): void {
            $deptB = Department::factory()->create();
            $posB = Position::factory()->create();
            $this->empB = Employee::factory()->forUser($this->userB)->create([
                'name' => 'Admin B',
                'department_id' => $deptB->id,
                'position_id' => $posB->id,
            ]);
        });
    }

    public function test_regular_employee_only_sees_tasks_from_joined_projects_or_assigned_tasks(): void
    {
        $staffUser = User::factory()->create();
        $this->assignCompanyRole($staffUser, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        [$staffEmp, $taskMemberProj, $taskOtherProj, $taskAssignedOtherProj] = $this->inCompany($this->companyA, function () use ($staffUser): array {
            $staffEmp = Employee::factory()->forUser($staffUser)->create([
                'name' => 'Staf Biasa',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
            ]);

            $projMember = Project::factory()->create(['department_id' => $this->deptA->id, 'status' => ProjectStatus::Active]);
            $projOther = Project::factory()->create(['department_id' => $this->deptA->id, 'status' => ProjectStatus::Active]);

            ProjectMember::factory()->create([
                'project_id' => $projMember->id,
                'employee_id' => $staffEmp->id,
            ]);

            $taskMemberProj = Task::factory()->create([
                'project_id' => $projMember->id,
                'created_by' => $this->empAdminA->id,
                'task_code' => 'T-MEM-1',
                'title' => 'Task Proyek Anggota',
                'status' => TaskStatus::Todo,
            ]);

            $taskOtherProj = Task::factory()->create([
                'project_id' => $projOther->id,
                'created_by' => $this->empAdminA->id,
                'task_code' => 'T-OTH-1',
                'title' => 'Task Proyek Rahasia Lain',
                'status' => TaskStatus::Todo,
            ]);

            $taskAssignedOtherProj = Task::factory()->create([
                'project_id' => $projOther->id,
                'created_by' => $this->empAdminA->id,
                'task_code' => 'T-ASG-1',
                'title' => 'Task Khusus Di-assign',
                'status' => TaskStatus::InProgress,
            ]);

            TaskAssignment::query()->create([
                'task_id' => $taskAssignedOtherProj->id,
                'employee_id' => $staffEmp->id,
                'contribution_points' => '5.00',
                'assigned_at' => now(),
            ]);

            return [$staffEmp, $taskMemberProj, $taskOtherProj, $taskAssignedOtherProj];
        });

        $this->actingInCompany($staffUser, $this->companyA)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertSeeText('Task Proyek Anggota')
            ->assertSeeText('Task Khusus Di-assign')
            ->assertDontSeeText('Task Proyek Rahasia Lain');

        $this->actingInCompany($staffUser, $this->companyA)
            ->get(route('tasks.show', $taskMemberProj))
            ->assertOk();

        $this->actingInCompany($staffUser, $this->companyA)
            ->get(route('tasks.show', $taskAssignedOtherProj))
            ->assertOk();

        $this->actingInCompany($staffUser, $this->companyA)
            ->get(route('tasks.show', $taskOtherProj))
            ->assertForbidden();

        $this->assertNotNull($staffEmp->id);
    }

    public function test_company_b_task_and_private_attachment_cannot_be_accessed_by_company_a_user(): void
    {
        Storage::fake('local');

        $taskB = $this->inCompany($this->companyB, function (): Task {
            $deptB = Department::factory()->create();
            $projB = Project::factory()->create(['department_id' => $deptB->id]);

            return Task::factory()->create([
                'project_id' => $projB->id,
                'created_by' => $this->empB->id,
                'task_code' => 'B-001',
                'title' => 'Task Rahasia B',
            ]);
        });

        $this->actingInCompany($this->userB, $this->companyB)
            ->post(route('tasks.attachments.store', $taskB), [
                'attachment' => UploadedFile::fake()->create('dokumen-rahasia.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect(route('tasks.show', $taskB));

        $attachmentB = $this->inCompany($this->companyB, fn () => TaskAttachment::query()->firstOrFail());

        Storage::disk('local')->assertExists($attachmentB->file_path);

        // User B bisa mengunduh
        $this->actingInCompany($this->userB, $this->companyB)
            ->get(route('tasks.attachments.download', [$taskB, $attachmentB]))
            ->assertOk();

        // User A (bahkan Company Admin A) mendapat 404 untuk task & URL unduhan lampiran B
        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('tasks.show', $taskB))
            ->assertNotFound();

        $this->actingInCompany($this->userA, $this->companyA)
            ->get(route('tasks.attachments.download', [$taskB, $attachmentB]))
            ->assertNotFound();
    }

    public function test_assigning_company_b_employee_to_company_a_task_is_rejected_by_validation_and_database(): void
    {
        $taskA = $this->inCompany($this->companyA, function (): Task {
            $projA = Project::factory()->create(['department_id' => $this->deptA->id]);

            return Task::factory()->create([
                'project_id' => $projA->id,
                'created_by' => $this->empAdminA->id,
                'task_code' => 'A-001',
                'effort_points' => '10.00',
            ]);
        });

        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('tasks.show', $taskA))
            ->post(route('tasks.assignments.sync', $taskA), [
                'assignments' => [
                    [
                        'employee_id' => $this->empB->id,
                        'contribution_points' => '5.00',
                    ],
                ],
            ])
            ->assertSessionHasErrors(['assignments.0.employee_id']);

        $this->expectException(QueryException::class);

        DB::table('task_assignments')->insert([
            'company_id' => $this->companyA->id,
            'task_id' => $taskA->id,
            'employee_id' => $this->empB->id,
            'contribution_points' => 5.00,
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
