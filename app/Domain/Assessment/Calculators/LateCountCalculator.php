<?php

namespace App\Domain\Assessment\Calculators;

use App\Domain\Assessment\Contracts\IndicatorCalculator;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Attendance\Services\AttendanceSummaryService;
use App\Domain\Employee\Models\Employee;

class LateCountCalculator implements IndicatorCalculator
{
    public function __construct(
        private readonly AttendanceSummaryService $attendanceSummaryService,
    ) {}

    public function key(): string
    {
        return 'late_count';
    }

    public function label(): string
    {
        return 'Jumlah Hari Terlambat';
    }

    public function defaultCriterionType(): CriterionType
    {
        return CriterionType::Cost;
    }

    public function unitLabel(): string
    {
        return 'hari';
    }

    public function calculate(Employee $employee, AssessmentPeriod $period): string
    {
        $summary = $this->attendanceSummaryService->forEmployeeInRange(
            $employee->id,
            $period->start_date,
            $period->end_date,
        );

        return number_format((float) $summary['late_days'], 4, '.', '');
    }
}
