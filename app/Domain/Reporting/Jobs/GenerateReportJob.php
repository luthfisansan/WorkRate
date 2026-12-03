<?php

namespace App\Domain\Reporting\Jobs;

use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\PermissionRegistrar;
use App\Domain\Organization\Jobs\Concerns\InteractsWithCompany;
use App\Domain\Organization\Models\Company;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Enums\ReportStatus;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\Exports\MonthlyAttendanceRecapExport;
use App\Domain\Reporting\Exports\PeriodRankingsExport;
use App\Domain\Reporting\Exports\TaskProductivityExport;
use App\Domain\Reporting\Models\GeneratedReport;
use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Reporting\Services\ReportPdfService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Throwable;

class GenerateReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithCompany, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly int $generatedReportId,
    ) {
        $this->captureCompanyContext();
    }

    public function handle(
        ReportPdfService $pdfService,
        PermissionRegistrar $permissionRegistrar,
        CompanyContext $companyContext,
    ): void {
        $permissionRegistrar->flush();

        $company = Company::query()->active()->find((int) $this->companyId);
        $report = GeneratedReport::query()
            ->where('company_id', $this->companyId)
            ->find($this->generatedReportId);

        if ($report === null || $company === null) {
            return;
        }

        $report->update([
            'status' => ReportStatus::Processing,
            'error_message' => null,
        ]);

        try {
            $user = $report->user;

            if ($user === null || ! $user->isActive()) {
                throw new AuthorizationException('Pengguna peminta laporan tidak aktif.');
            }

            $isImpersonatingSuperAdmin = $companyContext->isImpersonating()
                && $permissionRegistrar->hasPlatformPermission($user, Permission::PLATFORM_ACCESS_ALL_COMPANIES);

            if (! $isImpersonatingSuperAdmin && ! $user->hasActiveCompanyMembership((int) $this->companyId)) {
                throw new AuthorizationException('Keahlian anggota pada perusahaan ini sudah tidak aktif.');
            }

            $params = is_array($report->parameters) ? $report->parameters : [];
            $type = $report->report_type;
            $gate = Gate::forUser($user);

            if ($type !== ReportType::EmployeeAssessmentPdf && ! $gate->allows('reports.export')) {
                throw new AuthorizationException('Izin ekspor laporan (reports.export) sudah dicabut atau tidak tersedia.');
            }

            [$binary, $originalName] = match ($type) {
                ReportType::EmployeeAssessmentPdf => $this->buildEmployeePdf($pdfService, $company, $user, $params),
                ReportType::PeriodRankingsPdf => $this->buildPeriodRankingsPdf($pdfService, $company, $params),
                ReportType::PeriodRankingsExcel => $this->buildPeriodRankingsExcel($company, $params),
                ReportType::MonthlyAttendanceExcel => $this->buildMonthlyAttendanceExcel($company, $params),
                ReportType::TaskProductivityExcel => $this->buildTaskProductivityExcel($company, $params),
            };

            $storagePath = sprintf(
                'reports/company_%d/report_%d_%s.%s',
                $company->id,
                $report->id,
                Str::random(12),
                $type->fileExtension(),
            );

            $stored = Storage::disk('local')->put($storagePath, $binary);
            if (! $stored) {
                throw new RuntimeException('Gagal menyimpan berkas laporan ke penyimpanan privat.');
            }

            $report->update([
                'file_path' => $storagePath,
                'original_name' => $originalName,
                'mime_type' => $type->mimeType(),
                'status' => ReportStatus::Completed,
                'error_message' => null,
            ]);

            AuditLogger::record(
                action: 'reports.generated',
                auditable: $report,
                oldValues: null,
                newValues: [
                    'report_type' => $type->value,
                    'original_name' => $originalName,
                ],
                companyId: $company->id,
                userId: $user->id,
            );
        } catch (Throwable $e) {
            $report->update([
                'status' => ReportStatus::Failed,
                'error_message' => Str::limit($e->getMessage(), 500),
            ]);

            AuditLogger::record(
                action: 'reports.generation_failed',
                auditable: $report,
                oldValues: null,
                newValues: [
                    'report_type' => $report->report_type->value,
                    'error' => Str::limit($e->getMessage(), 300),
                ],
                companyId: $company->id,
                userId: $report->user_id,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: string}
     */
    private function buildEmployeePdf(
        ReportPdfService $pdfService,
        Company $company,
        User $user,
        array $params,
    ): array {
        $assessment = EmployeeAssessment::query()
            ->where('company_id', $company->id)
            ->findOrFail((int) ($params['assessment_id'] ?? 0));

        $binary = $pdfService->generateEmployeeReportPdf($assessment, $company, $user);
        $slug = Str::slug($assessment->employee?->name ?? 'karyawan');
        $periodSlug = Str::slug($assessment->period?->period_name ?? 'periode');

        return [$binary, "rapor-kinerja-{$slug}-{$periodSlug}.pdf"];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: string}
     */
    private function buildPeriodRankingsPdf(ReportPdfService $pdfService, Company $company, array $params): array
    {
        $period = AssessmentPeriod::query()
            ->where('company_id', $company->id)
            ->findOrFail((int) ($params['period_id'] ?? 0));

        $departmentId = isset($params['department_id']) && (int) $params['department_id'] > 0
            ? (int) $params['department_id']
            : null;
        $positionId = isset($params['position_id']) && (int) $params['position_id'] > 0
            ? (int) $params['position_id']
            : null;

        $binary = $pdfService->generatePeriodRankingsPdf($period, $company, $departmentId, $positionId);
        $periodSlug = Str::slug($period->period_name);

        return [$binary, "peringkat-kinerja-{$periodSlug}.pdf"];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: string}
     */
    private function buildPeriodRankingsExcel(Company $company, array $params): array
    {
        $period = AssessmentPeriod::query()
            ->where('company_id', $company->id)
            ->findOrFail((int) ($params['period_id'] ?? 0));

        $departmentId = isset($params['department_id']) && (int) $params['department_id'] > 0
            ? (int) $params['department_id']
            : null;
        $positionId = isset($params['position_id']) && (int) $params['position_id'] > 0
            ? (int) $params['position_id']
            : null;

        $binary = Excel::raw(
            new PeriodRankingsExport($period, $departmentId, $positionId),
            ExcelFormat::XLSX,
        );
        $periodSlug = Str::slug($period->period_name);

        return [$binary, "peringkat-kinerja-{$periodSlug}.xlsx"];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: string}
     */
    private function buildMonthlyAttendanceExcel(Company $company, array $params): array
    {
        $year = (int) ($params['year'] ?? now()->year);
        $month = (int) ($params['month'] ?? now()->month);
        $departmentId = isset($params['department_id']) && (int) $params['department_id'] > 0
            ? (int) $params['department_id']
            : null;

        $binary = Excel::raw(
            new MonthlyAttendanceRecapExport($year, $month, $departmentId),
            ExcelFormat::XLSX,
        );

        return [$binary, sprintf('rekap-absensi-%04d-%02d.xlsx', $year, $month)];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: string}
     */
    private function buildTaskProductivityExcel(Company $company, array $params): array
    {
        $startDate = (string) ($params['start_date'] ?? now()->startOfMonth()->toDateString());
        $endDate = (string) ($params['end_date'] ?? now()->endOfMonth()->toDateString());
        $departmentId = isset($params['department_id']) && (int) $params['department_id'] > 0
            ? (int) $params['department_id']
            : null;

        $binary = Excel::raw(
            new TaskProductivityExport($startDate, $endDate, $departmentId),
            ExcelFormat::XLSX,
        );

        return [$binary, "produktivitas-task-{$startDate}-sd-{$endDate}.xlsx"];
    }
}
