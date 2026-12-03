<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Department;
use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Enums\ProjectStatus;
use App\Domain\Work\Http\Requests\StoreProjectRequest;
use App\Domain\Work\Http\Requests\UpdateProjectRequest;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\ProjectMember;
use App\Domain\Work\Policies\ProjectPolicy;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Project::class);

        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $user = $request->user();

        $query = Project::query()
            ->with('department:id,name,code')
            ->withCount(['members', 'tasks']);

        if (! app(ProjectPolicy::class)->hasBroadVisibility($user)) {
            $employee = $user->employeeInActiveCompany();

            if ($employee === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($subQuery) use ($employee): void {
                    $subQuery->whereHas('members', fn ($q) => $q->where('employee_id', $employee->id))
                        ->orWhereHas('tasks.assignments', fn ($q) => $q->where('employee_id', $employee->id));
                });
            }
        }

        $projects = $query
            ->when($search !== '', function ($q) use ($search): void {
                $needle = '%'.Str::lower($search).'%';
                $q->where(function ($sub) use ($needle): void {
                    $sub->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(code) LIKE ?', [$needle]);
                });
            })
            ->when(
                ProjectStatus::tryFrom($status) !== null,
                fn ($q) => $q->where('status', $status),
            )
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('work.projects.index', [
            'projects' => $projects,
            'statuses' => ProjectStatus::cases(),
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Project::class);

        return view('work.projects.create', [
            'departments' => Department::treeForActiveCompany(),
            'statuses' => ProjectStatus::cases(),
        ]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        /** @var Project $project */
        $project = DB::transaction(function () use ($validated, $request): Project {
            $project = Project::query()->create([
                'department_id' => (int) $validated['department_id'],
                'name' => $validated['name'],
                'code' => $validated['code'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
            ]);

            AuditLogger::record(
                action: 'project.created',
                auditable: $project,
                newValues: $this->auditSnapshot($project),
                ipAddress: $request->ip(),
            );

            return $project;
        });

        return redirect()
            ->route('projects.show', $project)
            ->with('success', "Proyek \"{$project->name}\" berhasil dibuat.");
    }

    public function show(Project $project): View
    {
        Gate::authorize('view', $project);

        $project->load([
            'department:id,name,code',
            'members' => fn ($q) => $q->with([
                'employee:id,name,employee_number,position_id',
                'employee.position:id,name',
            ])->orderBy('id'),
            'tasks' => fn ($q) => $q->with([
                'assignments.employee:id,name,employee_number',
            ])->orderByDesc('id'),
        ]);

        $memberEmployeeIds = $project->members->pluck('employee_id')->all();
        $availableEmployees = Employee::query()
            ->when($memberEmployeeIds !== [], fn ($q) => $q->whereNotIn('id', $memberEmployeeIds))
            ->with('position:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'employee_number', 'position_id']);

        return view('work.projects.show', [
            'project' => $project,
            'availableEmployees' => $availableEmployees,
            'projectRoleLabels' => ProjectMember::roleLabels(),
        ]);
    }

    public function edit(Project $project): View
    {
        Gate::authorize('update', $project);

        return view('work.projects.edit', [
            'project' => $project,
            'departments' => Department::treeForActiveCompany(),
            'statuses' => ProjectStatus::cases(),
        ]);
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $validated = $request->validated();
        $oldValues = $this->auditSnapshot($project);

        DB::transaction(function () use ($project, $validated, $oldValues, $request): void {
            $project->update([
                'department_id' => (int) $validated['department_id'],
                'name' => $validated['name'],
                'code' => $validated['code'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
            ]);

            AuditLogger::record(
                action: 'project.updated',
                auditable: $project,
                oldValues: $oldValues,
                newValues: $this->auditSnapshot($project),
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('projects.show', $project)
            ->with('success', "Proyek \"{$project->name}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('delete', $project);

        if ($project->tasks()->exists()) {
            return back()->with(
                'error',
                "Proyek \"{$project->name}\" tidak dapat dihapus karena masih memiliki task."
            );
        }

        $oldValues = $this->auditSnapshot($project);

        DB::transaction(function () use ($project, $oldValues, $request): void {
            AuditLogger::record(
                action: 'project.deleted',
                auditable: $project,
                oldValues: $oldValues,
                ipAddress: $request->ip(),
            );

            $project->delete();
        });

        return redirect()
            ->route('projects.index')
            ->with('success', "Proyek \"{$project->name}\" berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(Project $project): array
    {
        return [
            'department_id' => $project->department_id,
            'name' => $project->name,
            'code' => $project->code,
            'status' => $project->status?->value,
            'start_date' => $project->start_date?->toDateString(),
            'end_date' => $project->end_date?->toDateString(),
        ];
    }
}
