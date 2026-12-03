<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Dss\Services\SawPeriodService;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Models\Company;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class ReportPdfService
{
    public function __construct(
        private readonly SawPeriodService $sawPeriodService,
    ) {}

    /**
     * Hasilkan biner PDF rapor kinerja satu karyawan untuk periode tertentu.
     */
    public function generateEmployeeReportPdf(
        EmployeeAssessment $assessment,
        Company $company,
        ?User $actor = null,
    ): string {
        if (! in_array($assessment->status, [AssessmentStatus::Approved, AssessmentStatus::Locked], true)) {
            throw new DomainException('Rapor kinerja hanya boleh dicetak untuk penilaian berstatus Approved atau Locked.');
        }

        if ($actor !== null) {
            $this->authorizeEmployeeAssessmentPrint($actor, $assessment);
        }

        $assessment->load([
            'employee.department:id,name,code',
            'employee.position:id,name,code',
            'period.template:id,name,version',
            'details.indicator.category:id,name',
            'feedbacks.submitter:id,name',
            'approvals.approver:id,name',
        ]);

        $rankingRow = collect(
            $this->sawPeriodService->rankingsForPeriod($assessment->period)['rows'],
        )->first(
            static fn (array $row): bool => (int) $row['assessment']->id === (int) $assessment->id,
        );

        $details = $assessment->details->sortBy([
            fn ($a, $b): int => ($a->indicator?->category_id ?? 0) <=> ($b->indicator?->category_id ?? 0),
            fn ($a, $b): int => (int) $a->id <=> (int) $b->id,
        ])->values();

        return $this->renderPdf('reporting.pdf.employee-report', [
            'company' => $company,
            'assessment' => $assessment,
            'details' => $details,
            'rank' => $rankingRow['rank'] ?? null,
            'generatedAt' => now($company->timezone ?? 'Asia/Jakarta'),
        ]);
    }

    /**
     * Hasilkan biner PDF peringkat SAW per periode (hanya penilaian Approved/Locked).
     */
    public function generatePeriodRankingsPdf(
        AssessmentPeriod $period,
        Company $company,
        ?int $departmentId = null,
        ?int $positionId = null,
    ): string {
        $period->loadMissing('template:id,name,version');

        $ranking = $this->sawPeriodService->rankingsForPeriod($period, $departmentId, $positionId);

        $printableRows = array_values(array_filter(
            $ranking['rows'],
            static fn (array $row): bool => in_array(
                $row['assessment']->status,
                [AssessmentStatus::Approved, AssessmentStatus::Locked],
                true,
            ),
        ));

        if ($printableRows === []) {
            throw new DomainException('Peringkat periode belum memiliki penilaian berstatus Approved atau Locked untuk dicetak.');
        }

        return $this->renderPdf('reporting.pdf.period-rankings', [
            'company' => $company,
            'period' => $period,
            'rows' => $printableRows,
            'warnings' => $ranking['warnings'],
            'latestRun' => $ranking['latest_run'],
            'generatedAt' => now($company->timezone ?? 'Asia/Jakarta'),
        ]);
    }

    private function authorizeEmployeeAssessmentPrint(User $actor, EmployeeAssessment $assessment): void
    {
        $gate = Gate::forUser($actor);

        if ($gate->allows('reports.export') || $gate->allows('assessments.view_all')) {
            return;
        }

        $actorEmployee = Employee::query()
            ->withoutGlobalScopes()
            ->where('company_id', $assessment->company_id)
            ->where('user_id', $actor->id)
            ->first();

        if ($actorEmployee !== null
            && (int) $actorEmployee->id === (int) $assessment->employee_id
            && ($gate->allows('reports.view') || $gate->allows('assessments.view_own'))) {
            return;
        }

        throw new AuthorizationException('Anda tidak berhak mencetak rapor kinerja karyawan ini.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderPdf(string $view, array $data): string
    {
        $pdf = Pdf::loadView($view, $data)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isJavascriptEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'defaultFont' => 'DejaVu Sans',
            ]);

        return $pdf->output();
    }
}
