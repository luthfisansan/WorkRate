<?php

namespace App\Domain\Assessment\Providers;

use App\Domain\Assessment\Calculators\AttendanceRateCalculator;
use App\Domain\Assessment\Calculators\IndicatorCalculatorRegistry;
use App\Domain\Assessment\Calculators\LateCountCalculator;
use App\Domain\Assessment\Calculators\ReviewApprovalRateCalculator;
use App\Domain\Assessment\Calculators\ReworkRateCalculator;
use App\Domain\Assessment\Calculators\TaskOnTimeRateCalculator;
use App\Domain\Assessment\Calculators\TaskPointsCompletedCalculator;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Policies\AssessmentPeriodPolicy;
use App\Domain\Assessment\Policies\AssessmentTemplatePolicy;
use App\Domain\Assessment\Policies\EmployeeAssessmentPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AssessmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(IndicatorCalculatorRegistry::class, function ($app): IndicatorCalculatorRegistry {
            return new IndicatorCalculatorRegistry([
                $app->make(TaskOnTimeRateCalculator::class),
                $app->make(TaskPointsCompletedCalculator::class),
                $app->make(ReviewApprovalRateCalculator::class),
                $app->make(ReworkRateCalculator::class),
                $app->make(AttendanceRateCalculator::class),
                $app->make(LateCountCalculator::class),
            ]);
        });
    }

    public function boot(): void
    {
        Gate::policy(AssessmentTemplate::class, AssessmentTemplatePolicy::class);
        Gate::policy(AssessmentPeriod::class, AssessmentPeriodPolicy::class);
        Gate::policy(EmployeeAssessment::class, EmployeeAssessmentPolicy::class);
    }
}
