<?php

namespace App\Domain\Assessment\Calculators;

use App\Domain\Assessment\Contracts\IndicatorCalculator;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Employee\Models\Employee;
use App\Domain\Work\Services\WorkSummaryService;

class TaskOnTimeRateCalculator implements IndicatorCalculator
{
    public function __construct(
        private readonly WorkSummaryService $workSummaryService,
    ) {}

    public function key(): string
    {
        return 'task_on_time_rate';
    }

    public function label(): string
    {
        return 'Persentase Task Selesai Tepat Waktu (%)';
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
        $summary = $this->workSummaryService->forEmployeeInRange(
            $employee->id,
            $period->start_date,
            $period->end_date,
        );

        return $summary['on_time_rate'];
    }
}
