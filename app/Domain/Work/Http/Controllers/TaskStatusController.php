<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Http\Requests\UpdateTaskStatusRequest;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Services\TaskStatusService;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;

class TaskStatusController extends Controller
{
    public function update(
        UpdateTaskStatusRequest $request,
        Task $task,
        TaskStatusService $statusService,
    ): RedirectResponse {
        $actorEmployee = $request->user()->employeeInActiveCompany();

        if ($actorEmployee === null) {
            return back()->with('error', 'Akun Anda belum tertaut dengan profil karyawan di perusahaan aktif.');
        }

        $targetStatus = TaskStatus::from((string) $request->validated('status'));
        $asReviewer = $request->user()->can('review', $task);

        try {
            $statusService->transition(
                task: $task,
                toStatus: $targetStatus,
                actor: $actorEmployee,
                asReviewer: $asReviewer,
                ipAddress: $request->ip(),
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', "Status task diubah menjadi \"{$targetStatus->label()}\".");
    }
}
