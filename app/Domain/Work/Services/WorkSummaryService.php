<?php

namespace App\Domain\Work\Services;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Enums\TaskReviewResult;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\TaskAssignment;
use App\Domain\Work\Models\TaskReview;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class WorkSummaryService
{
    public function __construct(
        private readonly CompanyContext $companyContext,
    ) {}

    /**
     * Rangkuman kinerja task dan review karyawan pada rentang tanggal tertentu.
     *
     * @return array{
     *     employee_id: int,
     *     start_date: string,
     *     end_date: string,
     *     completed_tasks_count: int,
     *     on_time_tasks_count: int,
     *     on_time_rate: string,
     *     completed_contribution_points: string,
     *     total_reviews_count: int,
     *     approved_reviews_count: int,
     *     rework_reviews_count: int,
     *     review_approval_rate: string,
     *     rework_rate: string
     * }
     */
    public function forEmployeeInRange(
        int $employeeId,
        CarbonInterface|string $startDate,
        CarbonInterface|string $endDate,
    ): array {
        $summaries = $this->forEmployeesInRange([$employeeId], $startDate, $endDate);

        if (isset($summaries[$employeeId])) {
            return $summaries[$employeeId];
        }

        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $startLocal = $startDate instanceof CarbonInterface
            ? CarbonImmutable::instance($startDate)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse($startDate, $timezone)->startOfDay();
        $endLocal = $endDate instanceof CarbonInterface
            ? CarbonImmutable::instance($endDate)->setTimezone($timezone)->endOfDay()
            : CarbonImmutable::parse($endDate, $timezone)->endOfDay();

        return $this->emptySummary($employeeId, $startLocal->toDateString(), $endLocal->toDateString());
    }

    /**
     * Rangkuman kinerja task dan review untuk banyak karyawan sekaligus dalam batch query.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array{
     *     employee_id: int,
     *     start_date: string,
     *     end_date: string,
     *     completed_tasks_count: int,
     *     on_time_tasks_count: int,
     *     on_time_rate: string,
     *     completed_contribution_points: string,
     *     total_reviews_count: int,
     *     approved_reviews_count: int,
     *     rework_reviews_count: int,
     *     review_approval_rate: string,
     *     rework_rate: string
     * }>
     */
    public function forEmployeesInRange(
        array $employeeIds,
        CarbonInterface|string $startDate,
        CarbonInterface|string $endDate,
    ): array {
        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $startLocal = $startDate instanceof CarbonInterface
            ? CarbonImmutable::instance($startDate)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse($startDate, $timezone)->startOfDay();
        $endLocal = $endDate instanceof CarbonInterface
            ? CarbonImmutable::instance($endDate)->setTimezone($timezone)->endOfDay()
            : CarbonImmutable::parse($endDate, $timezone)->endOfDay();

        $startDateStr = $startLocal->toDateString();
        $endDateStr = $endLocal->toDateString();

        $result = [];
        foreach ($employeeIds as $employeeId) {
            $result[(int) $employeeId] = $this->emptySummary((int) $employeeId, $startDateStr, $endDateStr);
        }

        if ($employeeIds === []) {
            return $result;
        }

        $startUtc = $startLocal->setTimezone('UTC');
        $endUtc = $endLocal->setTimezone('UTC');

        $completedAssignments = TaskAssignment::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereHas('task', function ($query) use ($startUtc, $endUtc): void {
                $query->where('status', TaskStatus::Done->value)
                    ->whereBetween('completed_at', [$startUtc, $endUtc]);
            })
            ->with('task:id,due_at,completed_at,status')
            ->get(['id', 'task_id', 'employee_id', 'contribution_points']);

        $metrics = [];
        foreach ($employeeIds as $id) {
            $metrics[(int) $id] = [
                'completed_count' => 0,
                'on_time_count' => 0,
                'total_points' => '0.0000',
                'total_reviews' => 0,
                'approved_reviews' => 0,
                'rework_reviews' => 0,
            ];
        }

        foreach ($completedAssignments as $assignment) {
            $empId = (int) $assignment->employee_id;
            $metrics[$empId]['completed_count']++;

            $points = number_format((float) $assignment->contribution_points, 4, '.', '');
            $metrics[$empId]['total_points'] = bcadd($metrics[$empId]['total_points'], $points, 4);

            $task = $assignment->task;
            if ($task !== null && ($task->due_at === null || $task->completed_at->lessThanOrEqualTo($task->due_at))) {
                $metrics[$empId]['on_time_count']++;
            }
        }

        $reviews = TaskReview::query()
            ->whereHas('task.assignments', fn ($query) => $query->whereIn('employee_id', $employeeIds))
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->with(['task.assignments' => fn ($query) => $query->whereIn('employee_id', $employeeIds)->select('id', 'task_id', 'employee_id')])
            ->get(['id', 'task_id', 'result']);

        foreach ($reviews as $review) {
            $assigneeIds = $review->task?->assignments?->pluck('employee_id')->unique() ?? collect();

            foreach ($assigneeIds as $empId) {
                $empIdInt = (int) $empId;
                if (! isset($metrics[$empIdInt])) {
                    continue;
                }

                $metrics[$empIdInt]['total_reviews']++;

                if ($review->result === TaskReviewResult::Approved) {
                    $metrics[$empIdInt]['approved_reviews']++;
                } elseif (in_array($review->result, [TaskReviewResult::NeedsRevision, TaskReviewResult::Rejected], true)) {
                    $metrics[$empIdInt]['rework_reviews']++;
                }
            }
        }

        foreach ($metrics as $empId => $m) {
            $onTimeRate = $m['completed_count'] > 0
                ? bcmul(bcdiv((string) $m['on_time_count'], (string) $m['completed_count'], 8), '100', 4)
                : '0.0000';

            $reviewApprovalRate = $m['total_reviews'] > 0
                ? bcmul(bcdiv((string) $m['approved_reviews'], (string) $m['total_reviews'], 8), '100', 4)
                : '0.0000';

            $reworkRate = $m['total_reviews'] > 0
                ? bcmul(bcdiv((string) $m['rework_reviews'], (string) $m['total_reviews'], 8), '100', 4)
                : '0.0000';

            $result[$empId] = [
                'employee_id' => $empId,
                'start_date' => $startDateStr,
                'end_date' => $endDateStr,
                'completed_tasks_count' => $m['completed_count'],
                'on_time_tasks_count' => $m['on_time_count'],
                'on_time_rate' => $onTimeRate,
                'completed_contribution_points' => $m['total_points'],
                'total_reviews_count' => $m['total_reviews'],
                'approved_reviews_count' => $m['approved_reviews'],
                'rework_reviews_count' => $m['rework_reviews'],
                'review_approval_rate' => $reviewApprovalRate,
                'rework_rate' => $reworkRate,
            ];
        }

        return $result;
    }

    /**
     * @return array{
     *     employee_id: int,
     *     start_date: string,
     *     end_date: string,
     *     completed_tasks_count: int,
     *     on_time_tasks_count: int,
     *     on_time_rate: string,
     *     completed_contribution_points: string,
     *     total_reviews_count: int,
     *     approved_reviews_count: int,
     *     rework_reviews_count: int,
     *     review_approval_rate: string,
     *     rework_rate: string
     * }
     */
    private function emptySummary(int $employeeId, string $startDate, string $endDate): array
    {
        return [
            'employee_id' => $employeeId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'completed_tasks_count' => 0,
            'on_time_tasks_count' => 0,
            'on_time_rate' => '0.0000',
            'completed_contribution_points' => '0.0000',
            'total_reviews_count' => 0,
            'approved_reviews_count' => 0,
            'rework_reviews_count' => 0,
            'review_approval_rate' => '0.0000',
            'rework_rate' => '0.0000',
        ];
    }
}
