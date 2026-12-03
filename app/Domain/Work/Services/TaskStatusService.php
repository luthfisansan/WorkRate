<?php

namespace App\Domain\Work\Services;

use App\Domain\Employee\Models\Employee;
use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskStatusHistory;
use DomainException;
use Illuminate\Support\Facades\DB;

class TaskStatusService
{
    public function transition(
        Task $task,
        TaskStatus $toStatus,
        Employee $actor,
        bool $asReviewer = false,
        ?string $ipAddress = null,
    ): Task {
        $fromStatus = $task->status;

        if (! $fromStatus->canTransitionTo($toStatus, $asReviewer)) {
            throw new DomainException(
                "Transisi status task dari \"{$fromStatus->label()}\" ke \"{$toStatus->label()}\" tidak diizinkan."
            );
        }

        return DB::transaction(function () use ($task, $fromStatus, $toStatus, $actor, $ipAddress): Task {
            $completedAt = match (true) {
                $toStatus === TaskStatus::Done => now(),
                $fromStatus === TaskStatus::Done => null,
                default => $task->completed_at,
            };

            $task->update([
                'status' => $toStatus,
                'completed_at' => $completedAt,
            ]);

            TaskStatusHistory::query()->create([
                'task_id' => $task->id,
                'old_status' => $fromStatus->value,
                'new_status' => $toStatus->value,
                'changed_by' => $actor->id,
                'changed_at' => now(),
            ]);

            AuditLogger::record(
                action: 'task.status_changed',
                auditable: $task,
                oldValues: ['status' => $fromStatus->value],
                newValues: ['status' => $toStatus->value, 'changed_by' => $actor->id],
                ipAddress: $ipAddress,
            );

            return $task->fresh();
        });
    }
}
