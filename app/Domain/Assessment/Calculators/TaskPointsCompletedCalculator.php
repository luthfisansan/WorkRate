<?php

namespace App\Domain\Assessment\Calculators;

use App\Domain\Assessment\Contracts\IndicatorCalculator;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Employee\Models\Employee;
use App\Domain\Work\Services\WorkSummaryService;

class TaskPointsCompletedCalculator implements IndicatorCalculator
{
    public function __construct(
        private readonly WorkSummaryService $workSummaryService,
    ) {}

    public function key(): string
    {
        return 'task_points_completed';
    }

    public function label(): string
    {
        return 'Total Poin Kontribusi Task Selesai';
    }

    public function defaultCriterionType(): CriterionType
    {
        return CriterionType::Benefit;
    }

    public function unitLabel(): string
    {
        return 'poin';
    }

    public function calculate(Employee $employee, AssessmentPeriod $period): string
    {
        $summary = $this->workSummaryService->forEmployeeInRange(
            $employee->id,
            $period->start_date,
            $period->end_date,
        );

        return $summary['completed_contribution_points'];
    }
}
