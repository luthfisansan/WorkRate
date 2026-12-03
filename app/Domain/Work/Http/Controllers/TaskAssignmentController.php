<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Work\Http\Requests\SyncTaskAssignmentsRequest;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Services\TaskAssignmentService;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TaskAssignmentController extends Controller
{
    public function sync(
        SyncTaskAssignmentsRequest $request,
        Task $task,
        TaskAssignmentService $assignmentService,
    ): RedirectResponse {
        $pointsByEmployeeId = [];

        foreach ($request->validated('assignments', []) as $row) {
            $pointsByEmployeeId[(int) $row['employee_id']] = $row['contribution_points'];
        }

        try {
            $assignmentService->syncAssignments($task, $pointsByEmployeeId, $request->ip());
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['assignments' => $exception->getMessage()]);
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Penugasan dan poin kontribusi task berhasil disimpan.');
    }

    public function splitEvenly(
        Request $request,
        Task $task,
        TaskAssignmentService $assignmentService,
    ): RedirectResponse {
        Gate::authorize('assign', $task);

        try {
            $assignmentService->splitEvenly($task, $request->ip());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Poin kontribusi berhasil dibagi rata ke seluruh assignee.');
    }
}
