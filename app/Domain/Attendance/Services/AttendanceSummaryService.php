<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Organization\Services\CompanyContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

class AttendanceSummaryService
{
    public function __construct(
        private readonly CompanyContext $companyContext,
    ) {}

    /**
     * Rekap bulanan absensi dan lembur approved untuk satu karyawan.
     *
     * @return array{
     *     employee_id: int,
     *     start_date: string,
     *     end_date: string,
     *     present_days: int,
     *     late_days: int,
     *     attended_days: int,
     *     absent_days: int,
     *     leave_days: int,
     *     holiday_days: int,
     *     approved_overtime_minutes: int
     * }
     */
    public function forEmployeeInMonth(int $employeeId, int $year, int $month): array
    {
        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
        $end = $start->endOfMonth();

        return $this->forEmployeeInRange($employeeId, $start, $end);
    }

    /**
     * Rekap absensi dan lembur approved dalam rentang tanggal untuk satu karyawan (siap dipakai Assessment Engine).
     *
     * @return array{
     *     employee_id: int,
     *     start_date: string,
     *     end_date: string,
     *     present_days: int,
     *     late_days: int,
     *     attended_days: int,
     *     absent_days: int,
     *     leave_days: int,
     *     holiday_days: int,
     *     approved_overtime_minutes: int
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

        $startString = $startDate instanceof CarbonInterface ? $startDate->toDateString() : substr($startDate, 0, 10);
        $endString = $endDate instanceof CarbonInterface ? $endDate->toDateString() : substr($endDate, 0, 10);

        return $this->emptySummary($employeeId, $startString, $endString);
    }

    /**
     * Rekap bulanan untuk banyak karyawan sekaligus dalam satu batch query perusahaan aktif.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array{
     *     employee_id: int,
     *     start_date: string,
     *     end_date: string,
     *     present_days: int,
     *     late_days: int,
     *     attended_days: int,
     *     absent_days: int,
     *     leave_days: int,
     *     holiday_days: int,
     *     approved_overtime_minutes: int
     * }>
     */
    public function forEmployeesInMonth(array $employeeIds, int $year, int $month): array
    {
        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
        $end = $start->endOfMonth();

        return $this->forEmployeesInRange($employeeIds, $start, $end);
    }

    /**
     * @param  list<int>  $employeeIds
     * @return array<int, array{
     *     employee_id: int,
     *     start_date: string,
     *     end_date: string,
     *     present_days: int,
     *     late_days: int,
     *     attended_days: int,
     *     absent_days: int,
     *     leave_days: int,
     *     holiday_days: int,
     *     approved_overtime_minutes: int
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

        $startString = $startLocal->toDateString();
        $endString = $endLocal->toDateString();

        $result = [];
        foreach ($employeeIds as $employeeId) {
            $result[$employeeId] = $this->emptySummary($employeeId, $startString, $endString);
        }

        if ($employeeIds === []) {
            return $result;
        }

        $approvedLeaveDatesByEmployee = $this->resolveApprovedLeaveDatesByEmployee($employeeIds, $startString, $endString);

        $attendances = Attendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('attendance_date', '>=', $startString)
            ->whereDate('attendance_date', '<=', $endString)
            ->get(['employee_id', 'attendance_date', 'status']);

        $recordedDatesByEmployee = [];

        foreach ($attendances as $attendance) {
            $empId = (int) $attendance->employee_id;
            $dateString = $attendance->attendance_date->toDateString();
            $recordedDatesByEmployee[$empId][$dateString] = true;

            $isCoveredByApprovedLeave = isset($approvedLeaveDatesByEmployee[$empId][$dateString]);

            match ($attendance->status) {
                AttendanceStatus::Present => $result[$empId]['present_days']++,
                AttendanceStatus::Late => $result[$empId]['late_days']++,
                AttendanceStatus::Absent => $isCoveredByApprovedLeave
                    ? $result[$empId]['leave_days']++
                    : $result[$empId]['absent_days']++,
                AttendanceStatus::Leave, AttendanceStatus::Permit => $result[$empId]['leave_days']++,
                AttendanceStatus::Holiday => $result[$empId]['holiday_days']++,
            };
        }

        // Jika ada cuti approved yang belum memiliki baris absensi eksplisit pada tanggal tersebut,
        // tetap hitung di leave_days (dan bukan absent).
        foreach ($approvedLeaveDatesByEmployee as $empId => $dates) {
            foreach ($dates as $dateString => $_) {
                if (! isset($recordedDatesByEmployee[$empId][$dateString])) {
                    $result[$empId]['leave_days']++;
                }
            }
        }

        foreach ($result as $empId => &$summary) {
            $summary['attended_days'] = $summary['present_days'] + $summary['late_days'];
        }
        unset($summary);

        $overtimeSums = OvertimeRequest::query()
            ->selectRaw('employee_id, COALESCE(SUM(approved_minutes), 0) AS total_minutes')
            ->whereIn('employee_id', $employeeIds)
            ->where('status', ApprovalStatus::Approved->value)
            ->where('start_at', '>=', $startLocal->setTimezone('UTC'))
            ->where('start_at', '<=', $endLocal->setTimezone('UTC'))
            ->groupBy('employee_id')
            ->pluck('total_minutes', 'employee_id');

        foreach ($overtimeSums as $empId => $totalMinutes) {
            $empIdInt = (int) $empId;
            if (isset($result[$empIdInt])) {
                $result[$empIdInt]['approved_overtime_minutes'] = (int) $totalMinutes;
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $employeeIds
     * @return array<int, array<string, bool>>
     */
    private function resolveApprovedLeaveDatesByEmployee(array $employeeIds, string $startString, string $endString): array
    {
        $leaves = LeaveRequest::query()
            ->whereIn('employee_id', $employeeIds)
            ->where('approval_status', ApprovalStatus::Approved->value)
            ->whereDate('start_date', '<=', $endString)
            ->whereDate('end_date', '>=', $startString)
            ->get(['employee_id', 'start_date', 'end_date']);

        $byEmployee = [];

        foreach ($leaves as $leave) {
            $effectiveStart = $leave->start_date->toDateString() > $startString
                ? $leave->start_date
                : CarbonImmutable::parse($startString);
            $effectiveEnd = $leave->end_date->toDateString() < $endString
                ? $leave->end_date
                : CarbonImmutable::parse($endString);

            foreach (CarbonPeriod::create($effectiveStart, $effectiveEnd) as $date) {
                $byEmployee[(int) $leave->employee_id][$date->toDateString()] = true;
            }
        }

        return $byEmployee;
    }

    /**
     * @return array{
     *     employee_id: int,
     *     start_date: string,
     *     end_date: string,
     *     present_days: int,
     *     late_days: int,
     *     attended_days: int,
     *     absent_days: int,
     *     leave_days: int,
     *     holiday_days: int,
     *     approved_overtime_minutes: int
     * }
     */
    private function emptySummary(int $employeeId, string $startDate, string $endDate): array
    {
        return [
            'employee_id' => $employeeId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'present_days' => 0,
            'late_days' => 0,
            'attended_days' => 0,
            'absent_days' => 0,
            'leave_days' => 0,
            'holiday_days' => 0,
            'approved_overtime_minutes' => 0,
        ];
    }
}
