<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Enums\TaskReviewResult;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Http\Requests\StoreTaskReviewRequest;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskReview;
use App\Domain\Work\Services\TaskStatusService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class TaskReviewController extends Controller
{
    public function store(
        StoreTaskReviewRequest $request,
        Task $task,
        TaskStatusService $statusService,
    ): RedirectResponse {
        $reviewer = $request->user()->employeeInActiveCompany();

        if ($reviewer === null) {
            return back()->with('error', 'Akun Anda belum tertaut dengan profil karyawan di perusahaan aktif.');
        }

        $validated = $request->validated();
        $result = TaskReviewResult::from((string) $validated['result']);

        DB::transaction(function () use ($task, $reviewer, $result, $validated, $statusService, $request): void {
            $review = TaskReview::query()->create([
                'task_id' => $task->id,
                'reviewer_id' => $reviewer->id,
                'result' => $result,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($task->status === TaskStatus::InReview) {
                $nextStatus = $result === TaskReviewResult::Approved
                    ? TaskStatus::Done
                    : TaskStatus::InProgress;

                $statusService->transition(
                    task: $task,
                    toStatus: $nextStatus,
                    actor: $reviewer,
                    asReviewer: true,
                    ipAddress: $request->ip(),
                );
            }

            AuditLogger::record(
                action: 'task.reviewed',
                auditable: $review,
                newValues: [
                    'task_id' => $task->id,
                    'reviewer_id' => $reviewer->id,
                    'result' => $result->value,
                    'notes' => $review->notes,
                ],
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', "Review task berhasil disimpan ({$result->label()}).");
    }
}
