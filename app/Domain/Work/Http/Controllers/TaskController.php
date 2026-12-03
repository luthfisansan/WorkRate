<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Employee\Models\Employee;
use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Enums\TaskComplexity;
use App\Domain\Work\Enums\TaskPriority;
use App\Domain\Work\Enums\TaskReviewResult;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Http\Requests\StoreTaskRequest;
use App\Domain\Work\Http\Requests\UpdateTaskRequest;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskLabel;
use App\Domain\Work\Models\TaskStatusHistory;
use App\Domain\Work\Policies\TaskPolicy;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Task::class);

        $search = trim((string) $request->query('q', ''));
        $projectId = $request->query('project_id');
        $assigneeId = $request->query('assignee_id');
        $priority = trim((string) $request->query('priority', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $user = $request->user();
        $query = Task::query()
            ->with([
                'project:id,name,code',
                'assignments.employee:id,name,employee_number',
                'labels:id,name,color',
            ])
            ->withCount(['comments', 'worklogs', 'attachments']);

        if (! app(TaskPolicy::class)->hasBroadVisibility($user)) {
            $employee = $user->employeeInActiveCompany();

            if ($employee === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($subQuery) use ($employee): void {
                    $subQuery->whereHas('assignments', fn ($q) => $q->where('employee_id', $employee->id))
                        ->orWhereHas('project.members', fn ($q) => $q->where('employee_id', $employee->id));
                });
            }
        }

        $tasks = $query
            ->when($search !== '', function ($q) use ($search): void {
                $needle = '%'.Str::lower($search).'%';
                $q->where(function ($sub) use ($needle): void {
                    $sub->whereRaw('LOWER(title) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(task_code) LIKE ?', [$needle]);
                });
            })
            ->when(
                $projectId !== null && $projectId !== '',
                fn ($q) => $q->where('project_id', (int) $projectId),
            )
            ->when(
                $assigneeId !== null && $assigneeId !== '',
                fn ($q) => $q->whereHas('assignments', fn ($sub) => $sub->where('employee_id', (int) $assigneeId)),
            )
            ->when(
                TaskPriority::tryFrom($priority) !== null,
                fn ($q) => $q->where('priority', $priority),
            )
            ->when(
                TaskStatus::tryFrom($statusFilter) !== null,
                fn ($q) => $q->where('status', $statusFilter),
            )
            ->orderByDesc('id')
            ->get();

        $boardColumns = collect(TaskStatus::cases())
            ->map(static fn (TaskStatus $columnStatus): array => [
                'status' => $columnStatus,
                'tasks' => $tasks->filter(static fn (Task $task): bool => $task->status === $columnStatus)->values(),
            ]);

        return view('work.tasks.index', [
            'boardColumns' => $boardColumns,
            'totalTasks' => $tasks->count(),
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'code']),
            'employees' => Employee::query()->orderBy('name')->get(['id', 'name', 'employee_number']),
            'priorities' => TaskPriority::cases(),
            'statuses' => TaskStatus::cases(),
            'search' => $search,
            'projectId' => $projectId,
            'assigneeId' => $assigneeId,
            'priority' => $priority,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Task::class);

        return view('work.tasks.create', [
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'code']),
            'labels' => TaskLabel::query()->orderBy('name')->get(['id', 'name', 'color']),
            'priorities' => TaskPriority::cases(),
            'complexities' => TaskComplexity::cases(),
            'defaultProjectId' => $request->query('project_id'),
        ]);
    }

    public function store(StoreTaskRequest $request): RedirectResponse
    {
        $actorEmployee = $request->user()->employeeInActiveCompany();

        if ($actorEmployee === null) {
            return back()
                ->withInput()
                ->with('error', 'Akun Anda belum tertaut dengan profil karyawan di perusahaan aktif.');
        }

        $validated = $request->validated();

        /** @var Task $task */
        $task = DB::transaction(function () use ($validated, $actorEmployee, $request): Task {
            $task = Task::query()->create([
                'project_id' => (int) $validated['project_id'],
                'created_by' => $actorEmployee->id,
                'task_code' => $validated['task_code'],
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'priority' => $validated['priority'],
                'status' => TaskStatus::Todo,
                'complexity' => $validated['complexity'],
                'effort_points' => $validated['effort_points'],
                'due_at' => $validated['due_at'] ?? null,
            ]);

            if (! empty($validated['label_ids'])) {
                $task->labels()->sync(array_map('intval', $validated['label_ids']));
            }

            TaskStatusHistory::query()->create([
                'task_id' => $task->id,
                'old_status' => null,
                'new_status' => TaskStatus::Todo->value,
                'changed_by' => $actorEmployee->id,
                'changed_at' => now(),
            ]);

            AuditLogger::record(
                action: 'task.created',
                auditable: $task,
                newValues: [
                    'project_id' => $task->project_id,
                    'task_code' => $task->task_code,
                    'title' => $task->title,
                    'effort_points' => (string) $task->effort_points,
                    'status' => $task->status->value,
                ],
                ipAddress: $request->ip(),
            );

            return $task;
        });

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', "Task \"{$task->task_code}\" berhasil dibuat.");
    }

    public function show(Request $request, Task $task): View
    {
        Gate::authorize('view', $task);

        $task->load([
            'project:id,name,code',
            'creator:id,name,employee_number',
            'labels:id,name,color',
            'assignments' => fn ($q) => $q->with([
                'employee:id,name,employee_number,position_id',
                'employee.position:id,name',
            ])->orderBy('id'),
            'comments' => fn ($q) => $q->with('employee:id,name,employee_number')->latest('id'),
            'worklogs' => fn ($q) => $q->with('employee:id,name,employee_number')->latest('work_date')->latest('id'),
            'statusHistories' => fn ($q) => $q->with('changer:id,name,employee_number')->latest('changed_at')->latest('id'),
            'reviews' => fn ($q) => $q->with('reviewer:id,name,employee_number')->latest('id'),
            'attachments' => fn ($q) => $q->with('uploader:id,name,employee_number')->latest('id'),
        ]);

        $user = $request->user();
        $asReviewer = $user->can('review', $task);
        $allowedNextStatuses = $task->status->allowedTransitions($asReviewer);

        $employees = Employee::query()
            ->with('position:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'employee_number', 'position_id']);

        $totalMinutes = (int) $task->worklogs->sum('duration_minutes');

        return view('work.tasks.show', [
            'task' => $task,
            'employees' => $employees,
            'allowedNextStatuses' => $allowedNextStatuses,
            'reviewResults' => TaskReviewResult::cases(),
            'totalAssignedPoints' => $task->totalAssignedPoints(),
            'totalWorklogMinutes' => $totalMinutes,
        ]);
    }

    public function edit(Task $task): View
    {
        Gate::authorize('update', $task);

        $task->load('labels:id');

        return view('work.tasks.edit', [
            'task' => $task,
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'code']),
            'labels' => TaskLabel::query()->orderBy('name')->get(['id', 'name', 'color']),
            'priorities' => TaskPriority::cases(),
            'complexities' => TaskComplexity::cases(),
        ]);
    }

    public function update(UpdateTaskRequest $request, Task $task): RedirectResponse
    {
        $validated = $request->validated();
        $oldValues = [
            'project_id' => $task->project_id,
            'task_code' => $task->task_code,
            'title' => $task->title,
            'priority' => $task->priority->value,
            'complexity' => $task->complexity->value,
            'effort_points' => (string) $task->effort_points,
        ];

        DB::transaction(function () use ($task, $validated, $oldValues, $request): void {
            $task->update([
                'project_id' => (int) $validated['project_id'],
                'task_code' => $validated['task_code'],
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'priority' => $validated['priority'],
                'complexity' => $validated['complexity'],
                'effort_points' => $validated['effort_points'],
                'due_at' => $validated['due_at'] ?? null,
            ]);

            $task->labels()->sync(array_map('intval', $validated['label_ids'] ?? []));

            AuditLogger::record(
                action: 'task.updated',
                auditable: $task,
                oldValues: $oldValues,
                newValues: [
                    'project_id' => $task->project_id,
                    'task_code' => $task->task_code,
                    'title' => $task->title,
                    'priority' => $task->priority->value,
                    'complexity' => $task->complexity->value,
                    'effort_points' => (string) $task->effort_points,
                ],
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', "Task \"{$task->task_code}\" berhasil diperbarui.");
    }
}
