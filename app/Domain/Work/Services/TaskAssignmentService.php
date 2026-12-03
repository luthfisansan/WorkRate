<?php

namespace App\Domain\Work\Services;

use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAssignment;
use DomainException;
use Illuminate\Support\Facades\DB;

class TaskAssignmentService
{
    /**
     * Tetapkan daftar assignee dan poin kontribusi untuk satu task.
     *
     * @param  array<int, float|int|string>  $pointsByEmployeeId
     */
    public function syncAssignments(Task $task, array $pointsByEmployeeId, ?string $ipAddress = null): void
    {
        $effortPoints = number_format((float) $task->effort_points, 2, '.', '');
        $normalized = [];
        $totalPoints = '0.00';

        foreach ($pointsByEmployeeId as $employeeId => $rawPoint) {
            $point = number_format((float) $rawPoint, 2, '.', '');

            if (bccomp($point, '0.00', 2) < 0) {
                throw new DomainException('Poin kontribusi tidak boleh bernilai negatif.');
            }

            $normalized[(int) $employeeId] = $point;
            $totalPoints = bcadd($totalPoints, $point, 2);
        }

        if (bccomp($totalPoints, $effortPoints, 2) > 0) {
            throw new DomainException(
                "Total poin kontribusi ({$totalPoints}) melebihi poin task ({$effortPoints})."
            );
        }

        $oldSnapshot = $task->assignments()
            ->orderBy('employee_id')
            ->get(['employee_id', 'contribution_points'])
            ->mapWithKeys(static fn (TaskAssignment $item): array => [
                $item->employee_id => (string) $item->contribution_points,
            ])
            ->all();

        DB::transaction(function () use ($task, $normalized, $oldSnapshot, $ipAddress): void {
            $keepIds = array_keys($normalized);

            if ($keepIds === []) {
                $task->assignments()->delete();
            } else {
                $task->assignments()->whereNotIn('employee_id', $keepIds)->delete();
                $task->assignments()->whereIn('employee_id', $keepIds)->update(['contribution_points' => '0.00']);
            }

            foreach ($normalized as $employeeId => $point) {
                $existing = TaskAssignment::query()
                    ->where('task_id', $task->id)
                    ->where('employee_id', $employeeId)
                    ->first();

                if ($existing !== null) {
                    $existing->update(['contribution_points' => $point]);
                } else {
                    TaskAssignment::query()->create([
                        'task_id' => $task->id,
                        'employee_id' => $employeeId,
                        'contribution_points' => $point,
                        'assigned_at' => now(),
                    ]);
                }
            }

            AuditLogger::record(
                action: 'task.assigned',
                auditable: $task,
                oldValues: ['assignments' => $oldSnapshot],
                newValues: ['assignments' => $normalized],
                ipAddress: $ipAddress,
            );
        });
    }

    /**
     * Bagi rata effort_points task ke semua assignee yang saat ini terdaftar.
     */
    public function splitEvenly(Task $task, ?string $ipAddress = null): void
    {
        $assignments = $task->assignments()->orderBy('id')->get();
        $count = $assignments->count();

        if ($count === 0) {
            throw new DomainException('Task belum memiliki assignee untuk dibagi rata.');
        }

        $effortPoints = number_format((float) $task->effort_points, 2, '.', '');
        $totalCents = (int) bcmul($effortPoints, '100', 0);
        $baseCents = intdiv($totalCents, $count);
        $remainder = $totalCents % $count;

        $pointsByEmployeeId = [];
        foreach ($assignments->values() as $index => $assignment) {
            $cents = $baseCents + ($index < $remainder ? 1 : 0);
            $pointsByEmployeeId[(int) $assignment->employee_id] = bcdiv((string) $cents, '100', 2);
        }

        $oldSnapshot = $assignments->mapWithKeys(static fn (TaskAssignment $item): array => [
            $item->employee_id => (string) $item->contribution_points,
        ])->all();

        DB::transaction(function () use ($task, $assignments, $pointsByEmployeeId, $oldSnapshot, $ipAddress): void {
            // Reset sementara ke 0 agar urutan pembaruan tidak pernah memicu total sementara > effort_points
            $task->assignments()->update(['contribution_points' => '0.00']);

            foreach ($assignments as $assignment) {
                $assignment->update([
                    'contribution_points' => $pointsByEmployeeId[(int) $assignment->employee_id],
                ]);
            }

            AuditLogger::record(
                action: 'task.points_split_evenly',
                auditable: $task,
                oldValues: ['assignments' => $oldSnapshot],
                newValues: ['assignments' => $pointsByEmployeeId],
                ipAddress: $ipAddress,
            );
        });
    }
}
