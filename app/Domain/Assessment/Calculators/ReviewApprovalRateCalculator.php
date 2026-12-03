<?php

namespace App\Domain\Assessment\Calculators;

use App\Domain\Assessment\Contracts\IndicatorCalculator;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Employee\Models\Employee;
use App\Domain\Work\Services\WorkSummaryService;

class ReviewApprovalRateCalculator implements IndicatorCalculator
{
    public function __construct(
        private readonly WorkSummaryService $workSummaryService,
    ) {}

    public function key(): string
    {
        return 'review_approval_rate';
    }

    public function label(): string
    {
        return 'Tingkat Persetujuan Review Task (%)';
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

        return $summary['review_approval_rate'];
    }
}
