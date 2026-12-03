<?php

namespace App\Domain\Reporting\Http\Controllers;

use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Enums\ReportStatus;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\Exports\MonthlyAttendanceRecapExport;
use App\Domain\Reporting\Exports\PeriodRankingsExport;
use App\Domain\Reporting\Exports\TaskProductivityExport;
use App\Domain\Reporting\Jobs\GenerateReportJob;
use App\Domain\Reporting\Models\GeneratedReport;
use App\Domain\Reporting\Services\ReportPdfService;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function index(Request $request, CompanyContext $companyContext): View
    {
        $user = $request->user();
        $company = $companyContext->company();
        $canExport = $user->can('reports.export');
        $canViewAllAssessments = $canExport || $user->can('assessments.view_all');
        $actorEmployee = $user->employeeInActiveCompany();

        $printableAssessments = EmployeeAssessment::query()
            ->whereIn('status', [AssessmentStatus::Approved->value, AssessmentStatus::Locked->value])
            ->when(
                ! $canViewAllAssessments,
                fn ($query) => $query->where('employee_id', $actorEmployee?->id ?? 0),
            )
            ->with([
                'employee:id,name,employee_number',
                'period:id,period_name,start_date',
            ])
            ->latest('id')
            ->limit(100)
            ->get();

        $periods = $canExport
            ? AssessmentPeriod::query()
                ->with('template:id,name,version')
                ->orderByDesc('start_date')
                ->get()
            : collect();

        $departments = $canExport
            ? Department::query()->orderBy('name')->get(['id', 'name'])
            : collect();

        $positions = $canExport
            ? Position::query()->orderBy('name')->get(['id', 'name'])
            : collect();

        $generatedReports = GeneratedReport::query()
            ->when(
                ! $canExport,
                fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->where('report_type', ReportType::EmployeeAssessmentPdf->value),
            )
            ->with('user:id,name')
            ->latest('id')
            ->limit(25)
            ->get();

        return view('reporting.reports.index', [
            'company' => $company,
            'canExport' => $canExport,
            'printableAssessments' => $printableAssessments,
            'periods' => $periods,
            'departments' => $departments,
            'positions' => $positions,
            'generatedReports' => $generatedReports,
            'defaultYear' => now($company?->timezone ?? 'Asia/Jakarta')->year,
            'defaultMonth' => now($company?->timezone ?? 'Asia/Jakarta')->month,
            'defaultStartDate' => now($company?->timezone ?? 'Asia/Jakarta')->startOfMonth()->toDateString(),
            'defaultEndDate' => now($company?->timezone ?? 'Asia/Jakarta')->endOfMonth()->toDateString(),
        ]);
    }

    public function queue(Request $request, CompanyContext $companyContext): RedirectResponse
    {
        $user = $request->user();
        $company = $companyContext->company();

        $validated = $request->validate([
            'report_type' => ['required', Rule::enum(ReportType::class)],
            'assessment_id' => ['nullable', 'integer'],
            'period_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'position_id' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ], [
            'report_type.required' => 'Jenis laporan wajib dipilih.',
        ]);

        $reportType = ReportType::from($validated['report_type']);

        if ($reportType !== ReportType::EmployeeAssessmentPdf) {
            abort_unless($user->can('reports.export'), 403, 'Anda tidak memiliki izin untuk mengekspor laporan ini.');
        }

        $parameters = $this->validateReportParameters($request, $reportType);

        $report = GeneratedReport::query()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'report_type' => $reportType,
            'parameters' => $parameters,
            'status' => ReportStatus::Pending,
            'expires_at' => now()->addHours(24),
        ]);

        GenerateReportJob::dispatch($report->id);

        return redirect()
            ->route('reports.index')
            ->with('status', "Permintaan {$reportType->label()} berhasil dikirim ke antrean pemrosesan.");
    }

    public function employeeAssessmentPdf(
        Request $request,
        EmployeeAssessment $assessment,
        CompanyContext $companyContext,
        ReportPdfService $pdfService,
    ): HttpResponse|RedirectResponse {
        try {
            $binary = $pdfService->generateEmployeeReportPdf(
                $assessment,
                $companyContext->company(),
                $request->user(),
            );
        } catch (DomainException $e) {
            return redirect()
                ->route('reports.index')
                ->withErrors(['report' => $e->getMessage()]);
        }

        $slug = Str::slug($assessment->employee?->name ?? 'karyawan');
        $periodSlug = Str::slug($assessment->period?->period_name ?? 'periode');

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"rapor-kinerja-{$slug}-{$periodSlug}.pdf\"",
        ]);
    }

    public function periodRankingsPdf(
        Request $request,
        AssessmentPeriod $period,
        CompanyContext $companyContext,
        ReportPdfService $pdfService,
    ): HttpResponse|RedirectResponse {
        $departmentId = $request->integer('department_id') ?: null;
        $positionId = $request->integer('position_id') ?: null;

        try {
            $binary = $pdfService->generatePeriodRankingsPdf(
                $period,
                $companyContext->company(),
                $departmentId,
                $positionId,
            );
        } catch (DomainException $e) {
            return redirect()
                ->route('reports.index')
                ->withErrors(['report' => $e->getMessage()]);
        }

        $periodSlug = Str::slug($period->period_name);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"peringkat-kinerja-{$periodSlug}.pdf\"",
        ]);
    }

    public function periodRankingsExcel(
        Request $request,
        AssessmentPeriod $period,
    ): BinaryFileResponse {
        $departmentId = $request->integer('department_id') ?: null;
        $positionId = $request->integer('position_id') ?: null;
        $periodSlug = Str::slug($period->period_name);

        return Excel::download(
            new PeriodRankingsExport($period, $departmentId, $positionId),
            "peringkat-kinerja-{$periodSlug}.xlsx",
            ExcelFormat::XLSX,
        );
    }

    public function monthlyAttendanceExcel(Request $request, CompanyContext $companyContext): BinaryFileResponse
    {
        $timezone = $companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $year = (int) ($validated['year'] ?? now($timezone)->year);
        $month = (int) ($validated['month'] ?? now($timezone)->month);
        $departmentId = isset($validated['department_id']) && (int) $validated['department_id'] > 0
            ? (int) $validated['department_id']
            : null;

        return Excel::download(
            new MonthlyAttendanceRecapExport($year, $month, $departmentId),
            sprintf('rekap-absensi-%04d-%02d.xlsx', $year, $month),
            ExcelFormat::XLSX,
        );
    }

    public function taskProductivityExcel(Request $request, CompanyContext $companyContext): BinaryFileResponse
    {
        $timezone = $companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $startDate = (string) ($validated['start_date'] ?? now($timezone)->startOfMonth()->toDateString());
        $endDate = (string) ($validated['end_date'] ?? now($timezone)->endOfMonth()->toDateString());
        $departmentId = isset($validated['department_id']) && (int) $validated['department_id'] > 0
            ? (int) $validated['department_id']
            : null;

        return Excel::download(
            new TaskProductivityExport($startDate, $endDate, $departmentId),
            "produktivitas-task-{$startDate}-sd-{$endDate}.xlsx",
            ExcelFormat::XLSX,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReportParameters(Request $request, ReportType $reportType): array
    {
        $user = $request->user();

        if ($reportType === ReportType::EmployeeAssessmentPdf) {
            $data = $request->validate([
                'assessment_id' => ['required', 'integer'],
            ], [
                'assessment_id.required' => 'Penilaian karyawan wajib dipilih.',
            ]);

            $assessment = EmployeeAssessment::query()->findOrFail((int) $data['assessment_id']);
            $actorEmployee = $user->employeeInActiveCompany();

            if (! $user->can('reports.export') && ! $user->can('assessments.view_all')) {
                abort_unless(
                    $actorEmployee !== null && (int) $actorEmployee->id === (int) $assessment->employee_id,
                    403,
                    'Anda hanya diperbolehkan mencetak rapor kinerja milik Anda sendiri.',
                );
            }

            if (! in_array($assessment->status, [AssessmentStatus::Approved, AssessmentStatus::Locked], true)) {
                throw ValidationException::withMessages([
                    'report' => 'Rapor kinerja hanya boleh dicetak untuk penilaian berstatus Approved atau Locked.',
                ]);
            }

            return ['assessment_id' => $assessment->id];
        }

        if (in_array($reportType, [ReportType::PeriodRankingsPdf, ReportType::PeriodRankingsExcel], true)) {
            $data = $request->validate([
                'period_id' => ['required', 'integer'],
                'department_id' => ['nullable', 'integer'],
                'position_id' => ['nullable', 'integer'],
            ], [
                'period_id.required' => 'Periode penilaian wajib dipilih.',
            ]);

            $period = AssessmentPeriod::query()->findOrFail((int) $data['period_id']);

            if ($reportType === ReportType::PeriodRankingsPdf) {
                $hasPrintable = EmployeeAssessment::query()
                    ->where('period_id', $period->id)
                    ->whereIn('status', [AssessmentStatus::Approved->value, AssessmentStatus::Locked->value])
                    ->whereNotNull('final_score')
                    ->exists();

                if (! $hasPrintable) {
                    throw ValidationException::withMessages([
                        'report' => 'Peringkat periode belum memiliki penilaian berstatus Approved atau Locked untuk dicetak.',
                    ]);
                }
            }

            return [
                'period_id' => $period->id,
                'department_id' => isset($data['department_id']) && (int) $data['department_id'] > 0 ? (int) $data['department_id'] : null,
                'position_id' => isset($data['position_id']) && (int) $data['position_id'] > 0 ? (int) $data['position_id'] : null,
            ];
        }

        if ($reportType === ReportType::MonthlyAttendanceExcel) {
            $data = $request->validate([
                'year' => ['required', 'integer', 'min:2020', 'max:2100'],
                'month' => ['required', 'integer', 'min:1', 'max:12'],
                'department_id' => ['nullable', 'integer'],
            ]);

            return [
                'year' => (int) $data['year'],
                'month' => (int) $data['month'],
                'department_id' => isset($data['department_id']) && (int) $data['department_id'] > 0 ? (int) $data['department_id'] : null,
            ];
        }

        $data = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'department_id' => ['nullable', 'integer'],
        ], [
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.required' => 'Tanggal selesai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        return [
            'start_date' => (string) $data['start_date'],
            'end_date' => (string) $data['end_date'],
            'department_id' => isset($data['department_id']) && (int) $data['department_id'] > 0 ? (int) $data['department_id'] : null,
        ];
    }
}
