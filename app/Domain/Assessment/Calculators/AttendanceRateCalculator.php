<?php

namespace App\Domain\Assessment\Calculators;

use App\Domain\Assessment\Contracts\IndicatorCalculator;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Attendance\Services\AttendanceSummaryService;
use App\Domain\Employee\Models\Employee;

class AttendanceRateCalculator implements IndicatorCalculator
{
    public function __construct(
        private readonly AttendanceSummaryService $attendanceSummaryService,
    ) {}

    public function key(): string
    {
        return 'attendance_rate';
    }

    public function label(): string
    {
        return 'Persentase Kehadiran Kerja (%)';
    }

    public function defaultCriterionType(): CriterionType
    {
        return CriterionType::Benefit;
    }

    public function unitLabel(): string
    {
        return '%';
    }

    public function calculate(Employee $employee, AssessmentPeriod $period): string
    {
        $summary = $this->attendanceSummaryService->forEmployeeInRange(
            $employee->id,
            $period->start_date,
            $period->end_date,
        );

        $attended = (int) $summary['attended_days'];
        $absent = (int) $summary['absent_days'];
        $workDays = $attended + $absent;

        if ($workDays <= 0) {
            return '0.0000';
        }

        return bcmul(bcdiv((string) $attended, (string) $workDays, 8), '100', 4);
    }
}
