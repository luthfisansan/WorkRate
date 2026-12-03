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
        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $startLocal = $startDate instanceof CarbonInterface
            ? CarbonImmutable::instance($startDate)->setTimezone($timezone)->startOfDay()
            : CarbonImmutable::parse($startDate, $timezone)->startOfDay();
        $endLocal = $endDate instanceof CarbonInterface
            ? CarbonImmutable::instance($endDate)->setTimezone($timezone)->endOfDay()
            : CarbonImmutable::parse($endDate, $timezone)->endOfDay();

        $startUtc = $startLocal->setTimezone('UTC');
        $endUtc = $endLocal->setTimezone('UTC');

        $completedAssignments = TaskAssignment::query()
            ->where('employee_id', $employeeId)
            ->whereHas('task', function ($query) use ($startUtc, $endUtc): void {
                $query->where('status', TaskStatus::Done->value)
                    ->whereBetween('completed_at', [$startUtc, $endUtc]);
            })
            ->with('task:id,due_at,completed_at,status')
            ->get(['id', 'task_id', 'employee_id', 'contribution_points']);

        $completedCount = $completedAssignments->count();
        $onTimeCount = 0;
        $totalPoints = '0.0000';

        foreach ($completedAssignments as $assignment) {
            $points = number_format((float) $assignment->contribution_points, 4, '.', '');
            $totalPoints = bcadd($totalPoints, $points, 4);

            $task = $assignment->task;
            if ($task !== null && ($task->due_at === null || $task->completed_at->lessThanOrEqualTo($task->due_at))) {
                $onTimeCount++;
            }
        }

        $onTimeRate = $completedCount > 0
            ? bcmul(bcdiv((string) $onTimeCount, (string) $completedCount, 8), '100', 4)
            : '0.0000';

        $reviews = TaskReview::query()
            ->whereHas('task.assignments', fn ($query) => $query->where('employee_id', $employeeId))
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->get(['id', 'result']);

        $totalReviews = $reviews->count();
        $approvedReviews = $reviews->filter(fn (TaskReview $r): bool => $r->result === TaskReviewResult::Approved)->count();
        $reworkReviews = $reviews->filter(
            fn (TaskReview $r): bool => in_array($r->result, [TaskReviewResult::NeedsRevision, TaskReviewResult::Rejected], true),
        )->count();

        $reviewApprovalRate = $totalReviews > 0
            ? bcmul(bcdiv((string) $approvedReviews, (string) $totalReviews, 8), '100', 4)
            : '0.0000';

        $reworkRate = $totalReviews > 0
            ? bcmul(bcdiv((string) $reworkReviews, (string) $totalReviews, 8), '100', 4)
            : '0.0000';

        return [
            'employee_id' => $employeeId,
            'start_date' => $startLocal->toDateString(),
            'end_date' => $endLocal->toDateString(),
            'completed_tasks_count' => $completedCount,
            'on_time_tasks_count' => $onTimeCount,
            'on_time_rate' => $onTimeRate,
            'completed_contribution_points' => $totalPoints,
            'total_reviews_count' => $totalReviews,
            'approved_reviews_count' => $approvedReviews,
            'rework_reviews_count' => $reworkReviews,
            'review_approval_rate' => $reviewApprovalRate,
            'rework_rate' => $reworkRate,
        ];
    }
}
