<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Attendance\Services\AttendanceSummaryService;
use App\Domain\Dss\Services\SawPeriodService;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Company;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\TaskAssignment;
use App\Domain\Work\Services\WorkSummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

class DashboardMetricsService
{
    public function __construct(
        private readonly AttendanceSummaryService $attendanceSummaryService,
        private readonly WorkSummaryService $workSummaryService,
        private readonly SawPeriodService $sawPeriodService,
    ) {}

    /**
     * Susun ringkasan metrik dan data chart sesuai role & permission user pada perusahaan aktif.
     *
     * @return array{
     *     has_any_access: bool,
     *     scopes: array{company: bool, supervisor: bool, employee: bool},
     *     period_label: string,
     *     company: array<string, mixed>|null,
     *     supervisor: array<string, mixed>|null,
     *     employee: array<string, mixed>|null,
     *     charts: array<string, mixed>
     * }
     */
    public function forUser(User $user, Company $company): array
    {
        $companyId = (int) $company->id;
        $timezone = $company->timezone ?? 'Asia/Jakarta';
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();

        $actorEmployee = Employee::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->with(['department:id,name', 'position:id,name'])
            ->first();

        $gate = Gate::forUser($user);

        $canCompany = $gate->allows('reports.export')
            || $gate->allows('assessments.periods.manage')
            || $gate->allows('assessments.calculate')
            || $gate->allows('users.manage');

        $subordinateIds = [];
        if ($actorEmployee !== null) {
            $subordinateIds = EmployeeSupervisor::query()
                ->where('company_id', $companyId)
                ->where('supervisor_id', $actorEmployee->id)
                ->whereDate('effective_from', '<=', $today)
                ->where(function ($query) use ($today): void {
                    $query->whereNull('effective_until')
                        ->orWhereDate('effective_until', '>=', $today);
                })
                ->pluck('employee_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        $canSupervisor = $subordinateIds !== []
            && ($gate->allows('tasks.review')
                || $gate->allows('assessments.evaluate')
                || $gate->allows('assessments.view_all')
                || $gate->allows('reports.view'));

        $canEmployee = $actorEmployee !== null
            && ($gate->allows('reports.view')
                || $gate->allows('assessments.view_own')
                || $gate->allows('tasks.view')
                || $gate->allows('attendance.view'));

        $charts = [];
        $companyMetrics = null;
        $supervisorMetrics = null;
        $employeeMetrics = null;

        if ($canCompany) {
            $companyMetrics = $this->buildCompanyMetrics($companyId, $now);
            $charts['company_status_distribution'] = $companyMetrics['status_chart'];
            $charts['company_top_scores'] = $companyMetrics['top_scores_chart'];
        }

        if ($canSupervisor) {
            $supervisorMetrics = $this->buildSupervisorMetrics($companyId, $subordinateIds, $now);
            $charts['team_attendance'] = $supervisorMetrics['attendance_chart'];
        }

        if ($canEmployee) {
            $employeeMetrics = $this->buildEmployeeMetrics($companyId, $actorEmployee, $now);
            $charts['my_quarterly_scores'] = $employeeMetrics['scores_chart'];
            $charts['my_monthly_attendance'] = $employeeMetrics['attendance_chart'];
        }

        return [
            'has_any_access' => $canCompany || $canSupervisor || $canEmployee,
            'scopes' => [
                'company' => $canCompany,
                'supervisor' => $canSupervisor,
                'employee' => $canEmployee,
            ],
            'period_label' => $now->translatedFormat('F Y'),
            'company' => $companyMetrics,
            'supervisor' => $supervisorMetrics,
            'employee' => $employeeMetrics,
            'charts' => $charts,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCompanyMetrics(int $companyId, CarbonImmutable $now): array
    {
        $activeEmployees = Employee::query()
            ->where('company_id', $companyId)
            ->where('employment_status', Employee::STATUS_ACTIVE)
            ->get(['id']);

        $activeEmployeeIds = $activeEmployees->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        $attendanceSummaries = $this->attendanceSummaryService->forEmployeesInMonth(
            $activeEmployeeIds,
            $now->year,
            $now->month,
        );

        $attendanceTotals = [
            'present_days' => 0,
            'late_days' => 0,
            'absent_days' => 0,
            'leave_days' => 0,
            'approved_overtime_minutes' => 0,
        ];

        foreach ($attendanceSummaries as $summary) {
            $attendanceTotals['present_days'] += $summary['present_days'];
            $attendanceTotals['late_days'] += $summary['late_days'];
            $attendanceTotals['absent_days'] += $summary['absent_days'];
            $attendanceTotals['leave_days'] += $summary['leave_days'];
            $attendanceTotals['approved_overtime_minutes'] += $summary['approved_overtime_minutes'];
        }

        $periods = AssessmentPeriod::query()
            ->where('company_id', $companyId)
            ->with(['employeeAssessments:id,period_id,status,final_score'])
            ->orderByDesc('start_date')
            ->limit(6)
            ->get();

        $openPeriodsCount = AssessmentPeriod::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', AssessmentPeriodStatus::Locked->value)
            ->count();

        $periodProgress = [];
        $statusDistribution = [
            AssessmentStatus::Draft->value => 0,
            AssessmentStatus::InEvaluation->value => 0,
            AssessmentStatus::Calculated->value => 0,
            AssessmentStatus::InApproval->value => 0,
            AssessmentStatus::Approved->value => 0,
            AssessmentStatus::Locked->value => 0,
        ];

        foreach ($periods as $index => $period) {
            $counts = [
                'total' => $period->employeeAssessments->count(),
                'draft' => 0,
                'in_evaluation' => 0,
                'calculated' => 0,
                'in_approval' => 0,
                'approved' => 0,
                'locked' => 0,
            ];

            foreach ($period->employeeAssessments as $assessment) {
                $statusVal = $assessment->status->value;
                if (isset($counts[$statusVal])) {
                    $counts[$statusVal]++;
                }
                if ($index === 0 && isset($statusDistribution[$statusVal])) {
                    $statusDistribution[$statusVal]++;
                }
            }

            $periodProgress[] = [
                'id' => $period->id,
                'period_name' => $period->period_name,
                'status_label' => $period->status->label(),
                'status_badge_class' => $period->status->badgeClass(),
                'counts' => $counts,
            ];
        }

        $scoredPeriod = $periods->first(
            static fn (AssessmentPeriod $period): bool => $period->employeeAssessments->contains(
                static fn (EmployeeAssessment $item): bool => $item->final_score !== null,
            ),
        );

        $topRankings = [];
        $bottomRankings = [];
        $topChartLabels = [];
        $topChartValues = [];

        if ($scoredPeriod !== null) {
            $rows = $this->sawPeriodService->rankingsForPeriod($scoredPeriod)['rows'];

            foreach (array_slice($rows, 0, 5) as $row) {
                $item = [
                    'rank' => $row['rank'],
                    'employee_name' => $row['assessment']->employee?->name ?? '-',
                    'department_name' => $row['assessment']->employee?->department?->name ?? '-',
                    'final_score' => round((float) $row['assessment']->final_score, 2),
                    'status_label' => $row['assessment']->status->label(),
                ];
                $topRankings[] = $item;
                $topChartLabels[] = $item['employee_name'];
                $topChartValues[] = $item['final_score'];
            }

            if (count($rows) > 1) {
                foreach (array_reverse(array_slice($rows, -5)) as $row) {
                    $bottomRankings[] = [
                        'rank' => $row['rank'],
                        'employee_name' => $row['assessment']->employee?->name ?? '-',
                        'department_name' => $row['assessment']->employee?->department?->name ?? '-',
                        'final_score' => round((float) $row['assessment']->final_score, 2),
                        'status_label' => $row['assessment']->status->label(),
                    ];
                }
            }
        }

        return [
            'active_employees_count' => count($activeEmployeeIds),
            'open_periods_count' => $openPeriodsCount,
            'attendance_totals' => $attendanceTotals,
            'period_progress' => $periodProgress,
            'latest_scored_period_name' => $scoredPeriod?->period_name,
            'top_rankings' => $topRankings,
            'bottom_rankings' => $bottomRankings,
            'status_chart' => [
                'labels' => ['Draft', 'Evaluasi', 'Terkalkulasi', 'Approval', 'Disetujui', 'Terkunci'],
                'values' => array_values($statusDistribution),
            ],
            'top_scores_chart' => [
                'labels' => $topChartLabels,
                'values' => $topChartValues,
            ],
        ];
    }

    /**
     * @param  list<int>  $subordinateIds
     * @return array<string, mixed>
     */
    private function buildSupervisorMetrics(int $companyId, array $subordinateIds, CarbonImmutable $now): array
    {
        $subordinates = Employee::query()
            ->where('company_id', $companyId)
            ->whereIn('id', $subordinateIds)
            ->with(['department:id,name', 'position:id,name'])
            ->orderBy('name')
            ->get();

        $attendanceSummaries = $this->attendanceSummaryService->forEmployeesInMonth(
            $subordinateIds,
            $now->year,
            $now->month,
        );

        $teamAttendanceTotals = [
            'present_days' => 0,
            'late_days' => 0,
            'absent_days' => 0,
            'leave_days' => 0,
            'approved_overtime_minutes' => 0,
        ];

        $latestScoresByEmployee = EmployeeAssessment::query()
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $subordinateIds)
            ->whereNotNull('final_score')
            ->with('period:id,period_name,start_date')
            ->latest('id')
            ->get()
            ->groupBy('employee_id');

        $openTasksCount = TaskAssignment::query()
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $subordinateIds)
            ->whereHas('task', static fn ($q) => $q->whereIn('status', [
                TaskStatus::Todo->value,
                TaskStatus::InProgress->value,
                TaskStatus::InReview->value,
            ]))
            ->count();

        $doneTasksCount = TaskAssignment::query()
            ->where('company_id', $companyId)
            ->whereIn('employee_id', $subordinateIds)
            ->whereHas('task', static fn ($q) => $q->where('status', TaskStatus::Done->value))
            ->count();

        $subordinateRows = [];
        $monthStart = $now->startOfMonth()->toDateString();
        $monthEnd = $now->endOfMonth()->toDateString();
        $workSummaries = $this->workSummaryService->forEmployeesInRange($subordinateIds, $monthStart, $monthEnd);

        foreach ($subordinates as $subordinate) {
            $att = $attendanceSummaries[$subordinate->id] ?? null;
            $teamAttendanceTotals['present_days'] += (int) ($att['present_days'] ?? 0);
            $teamAttendanceTotals['late_days'] += (int) ($att['late_days'] ?? 0);
            $teamAttendanceTotals['absent_days'] += (int) ($att['absent_days'] ?? 0);
            $teamAttendanceTotals['leave_days'] += (int) ($att['leave_days'] ?? 0);
            $teamAttendanceTotals['approved_overtime_minutes'] += (int) ($att['approved_overtime_minutes'] ?? 0);

            $work = $workSummaries[$subordinate->id] ?? [
                'completed_tasks_count' => 0,
                'on_time_rate' => '0.0000',
            ];
            $latestScore = $latestScoresByEmployee->get($subordinate->id)?->first();

            $subordinateRows[] = [
                'name' => $subordinate->name,
                'position_name' => $subordinate->position?->name ?? '-',
                'attended_days' => (int) ($att['attended_days'] ?? 0),
                'late_days' => (int) ($att['late_days'] ?? 0),
                'absent_days' => (int) ($att['absent_days'] ?? 0),
                'completed_tasks_count' => (int) $work['completed_tasks_count'],
                'on_time_rate' => round((float) $work['on_time_rate'], 1),
                'latest_score' => $latestScore?->final_score !== null ? round((float) $latestScore->final_score, 2) : null,
                'latest_period' => $latestScore?->period?->period_name,
            ];
        }

        return [
            'team_size' => count($subordinateIds),
            'open_tasks_count' => $openTasksCount,
            'done_tasks_count' => $doneTasksCount,
            'attendance_totals' => $teamAttendanceTotals,
            'subordinates' => $subordinateRows,
            'attendance_chart' => [
                'labels' => ['Hadir Tepat Waktu', 'Terlambat', 'Absen', 'Cuti / Izin'],
                'values' => [
                    $teamAttendanceTotals['present_days'],
                    $teamAttendanceTotals['late_days'],
                    $teamAttendanceTotals['absent_days'],
                    $teamAttendanceTotals['leave_days'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEmployeeMetrics(int $companyId, Employee $employee, CarbonImmutable $now): array
    {
        $approvedAssessments = EmployeeAssessment::query()
            ->where('company_id', $companyId)
            ->where('employee_id', $employee->id)
            ->whereIn('status', [AssessmentStatus::Approved->value, AssessmentStatus::Locked->value])
            ->with('period:id,period_name,start_date,end_date')
            ->get()
            ->sortBy(static fn (EmployeeAssessment $item): string => $item->period?->start_date?->toDateString() ?? '')
            ->values();

        $quarterlyScores = [];
        $scoreLabels = [];
        $scoreValues = [];

        foreach ($approvedAssessments as $assessment) {
            $score = $assessment->final_score !== null ? round((float) $assessment->final_score, 2) : null;
            $quarterlyScores[] = [
                'assessment_id' => $assessment->id,
                'period_name' => $assessment->period?->period_name ?? '-',
                'final_score' => $score,
                'status_label' => $assessment->status->label(),
            ];
            if ($score !== null) {
                $scoreLabels[] = $assessment->period?->period_name ?? '-';
                $scoreValues[] = $score;
            }
        }

        $monthStart = $now->startOfMonth()->toDateString();
        $monthEnd = $now->endOfMonth()->toDateString();
        $workSummary = $this->workSummaryService->forEmployeeInRange($employee->id, $monthStart, $monthEnd);
        $attendanceSummary = $this->attendanceSummaryService->forEmployeeInMonth($employee->id, $now->year, $now->month);

        $openTasksCount = TaskAssignment::query()
            ->where('company_id', $companyId)
            ->where('employee_id', $employee->id)
            ->whereHas('task', static fn ($q) => $q->whereIn('status', [
                TaskStatus::Todo->value,
                TaskStatus::InProgress->value,
                TaskStatus::InReview->value,
            ]))
            ->count();

        return [
            'employee_id' => $employee->id,
            'employee_name' => $employee->name,
            'department_name' => $employee->department?->name ?? '-',
            'position_name' => $employee->position?->name ?? '-',
            'quarterly_scores' => $quarterlyScores,
            'open_tasks_count' => $openTasksCount,
            'work_summary' => $workSummary,
            'attendance_summary' => $attendanceSummary,
            'scores_chart' => [
                'labels' => $scoreLabels,
                'values' => $scoreValues,
            ],
            'attendance_chart' => [
                'labels' => ['Hadir Tepat Waktu', 'Terlambat', 'Absen', 'Cuti / Izin'],
                'values' => [
                    (int) $attendanceSummary['present_days'],
                    (int) $attendanceSummary['late_days'],
                    (int) $attendanceSummary['absent_days'],
                    (int) $attendanceSummary['leave_days'],
                ],
            ],
        ];
    }
}
