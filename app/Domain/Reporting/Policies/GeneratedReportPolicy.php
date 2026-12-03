<?php

namespace App\Domain\Reporting\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\Models\GeneratedReport;

class GeneratedReportPolicy
{
    public function __construct(
        private readonly CompanyContext $companyContext,
    ) {}

    public function view(User $user, GeneratedReport $report): bool
    {
        $companyId = $this->companyContext->id();

        if ($companyId === null || (int) $report->company_id !== $companyId) {
            return false;
        }

        if ($user->can('reports.export')) {
            return true;
        }

        if (! $user->can('reports.view')) {
            return false;
        }

        if ($report->report_type === ReportType::EmployeeAssessmentPdf && (int) $report->user_id === $user->id) {
            return true;
        }

        return false;
    }
}
