<?php

namespace Tests\Feature\Reporting;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Exceptions\MissingCompanyContextException;
use App\Domain\Organization\Jobs\Middleware\SetCompanyContext;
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
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class ReportsAndExportsTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $hrdA;

    protected User $employeeUser1;

    protected User $employeeUser2;

    protected Employee $emp1;

    protected Employee $emp2;

    protected AssessmentPeriod $periodA;

    protected EmployeeAssessment $assessmentApproved1;

    protected EmployeeAssessment $assessmentApproved2;

    protected EmployeeAssessment $assessmentCalculated;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdA = User::factory()->create(['email' => 'hrd-rep@nusantara.test']);
        $this->employeeUser1 = User::factory()->create(['email' => 'emp1-rep@nusantara.test']);
        $this->employeeUser2 = User::factory()->create(['email' => 'emp2-rep@nusantara.test']);

        $this->assignCompanyRole($this->hrdA, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->employeeUser1, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->employeeUser2, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_HRD);

        $this->inCompany($this->companyA, function (): void {
            $dept = Department::factory()->create(['name' => 'Teknologi Informasi']);
            $pos = Position::factory()->create(['name' => 'Backend Engineer']);

            $this->emp1 = Employee::factory()->forUser($this->employeeUser1)->create([
                'name' => 'Budi Satu',
                'employee_number' => 'EMP-101',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);

            $this->emp2 = Employee::factory()->forUser($this->employeeUser2)->create([
                'name' => 'Citra Dua',
                'employee_number' => 'EMP-102',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);

            $emp3 = Employee::factory()->create([
                'name' => 'Dedi Tiga',
                'employee_number' => 'EMP-103',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);

            $template = AssessmentTemplate::factory()->create([
                'name' => 'Template IT',
                'position_id' => $pos->id,
                'version' => 1,
                'status' => TemplateStatus::Active,
            ]);

            $category = AssessmentCategory::factory()->create([
                'template_id' => $template->id,
                'name' => 'Kinerja Utama',
                'weight' => '100.00',
            ]);

            $indicator = AssessmentIndicator::factory()->create([
                'category_id' => $category->id,
                'name' => 'Ketepatan Task',
                'source_type' => IndicatorSourceType::Manual,
                'criterion_type' => CriterionType::Benefit,
                'weight' => '100.00',
                'minimum_value' => '0.00',
                'maximum_value' => '100.00',
            ]);

            $this->periodA = AssessmentPeriod::factory()->create([
                'template_id' => $template->id,
                'period_name' => 'Q4 2026',
                'start_date' => '2026-10-01',
                'end_date' => '2026-12-31',
                'status' => AssessmentPeriodStatus::Open,
            ]);

            $this->assessmentApproved1 = EmployeeAssessment::factory()->create([
                'employee_id' => $this->emp1->id,
                'period_id' => $this->periodA->id,
                'final_score' => '91.5000',
                'status' => AssessmentStatus::Approved,
            ]);

            AssessmentDetail::query()->create([
                'assessment_id' => $this->assessmentApproved1->id,
                'indicator_id' => $indicator->id,
                'weight_snapshot' => '100.00',
                'raw_value' => '91.5000',
                'normalized_score' => '0.9150',
                'final_contribution' => '0.9150',
            ]);

            $this->assessmentApproved2 = EmployeeAssessment::factory()->create([
                'employee_id' => $this->emp2->id,
                'period_id' => $this->periodA->id,
                'final_score' => '84.0000',
                'status' => AssessmentStatus::Locked,
            ]);

            AssessmentDetail::query()->create([
                'assessment_id' => $this->assessmentApproved2->id,
                'indicator_id' => $indicator->id,
                'weight_snapshot' => '100.00',
                'raw_value' => '84.0000',
                'normalized_score' => '0.8400',
                'final_contribution' => '0.8400',
            ]);

            $this->assessmentCalculated = EmployeeAssessment::factory()->create([
                'employee_id' => $emp3->id,
                'period_id' => $this->periodA->id,
                'final_score' => '77.0000',
                'status' => AssessmentStatus::Calculated,
            ]);
        });
    }

    public function test_generated_report_download_and_status_from_company_b_are_blocked_for_company_a_user(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('reports/company_b/secret.pdf', '%PDF-1.4 secret');

        $reportB = $this->inCompany($this->companyB, fn (): GeneratedReport => GeneratedReport::query()->create([
            'company_id' => $this->companyB->id,
            'user_id' => $this->userB->id,
            'report_type' => ReportType::PeriodRankingsPdf,
            'parameters' => ['period_id' => 999],
            'file_path' => 'reports/company_b/secret.pdf',
            'original_name' => 'secret.pdf',
            'mime_type' => 'application/pdf',
            'status' => ReportStatus::Completed,
            'expires_at' => now()->addHours(24),
        ]));

        // HRD membuka halaman /reports berhasil (HTTP 200) tanpa error kolom
        $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeText('Pusat Laporan & Ekspor');

        // Test langsung lewat HTTP route (harus ditolak 404 oleh isolasi company)
        $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('reports.generated.download', ['generated_report' => $reportB->id]))
            ->assertNotFound();

        $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('reports.generated.status', ['generated_report' => $reportB->id]))
            ->assertNotFound();

        // Test langsung melalui Gate / Policy dalam konteks perusahaan A
        $this->inCompany($this->companyA, function () use ($reportB): void {
            $this->assertFalse($this->hrdA->can('view', $reportB));
        });
    }

    public function test_employee_cannot_print_other_employees_assessment_report_card(): void
    {
        // Karyawan 1 mencetak miliknya sendiri (Approved) -> boleh
        $ownResponse = $this->actingAs($this->employeeUser1)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('reports.pdf.assessment', $this->assessmentApproved1));

        $ownResponse->assertOk();
        $ownResponse->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $ownResponse->getContent());

        // Karyawan 1 mencoba mencetak rapor karyawan 2 -> 403
        $this->actingAs($this->employeeUser1)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('reports.pdf.assessment', $this->assessmentApproved2))
            ->assertForbidden();

        // Karyawan 1 mencoba mengantrekan PDF milik karyawan 2 -> 403
        $this->actingAs($this->employeeUser1)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->post(route('reports.queue'), [
                'report_type' => ReportType::EmployeeAssessmentPdf->value,
                'assessment_id' => $this->assessmentApproved2->id,
            ])
            ->assertForbidden();
    }

    public function test_non_approved_assessment_cannot_be_printed_to_pdf(): void
    {
        // Cetak langsung via HTTP ditolak dengan validation/session error & tidak menghasilkan PDF
        $response = $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->get(route('reports.pdf.assessment', $this->assessmentCalculated));

        $response->assertRedirect(route('reports.index'));
        $response->assertSessionHasErrors('report');

        // Antrean PDF untuk penilaian berstatus calculated juga ditolak
        $queueResponse = $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->post(route('reports.queue'), [
                'report_type' => ReportType::EmployeeAssessmentPdf->value,
                'assessment_id' => $this->assessmentCalculated->id,
            ]);

        $queueResponse->assertSessionHasErrors('report');

        // Service PDF juga melempar DomainException secara langsung
        $this->inCompany($this->companyA, function (): void {
            $this->expectException(DomainException::class);
            app(ReportPdfService::class)->generateEmployeeReportPdf($this->assessmentCalculated, $this->companyA);
        });
    }

    public function test_excel_export_sanitizes_formula_injection_cells(): void
    {
        $this->inCompany($this->companyA, function (): void {
            $evilDept = Department::factory()->create(['name' => '+EVIL()']);
            $evilEmp = Employee::factory()->create([
                'name' => "=CMD|' /C calc'!A0",
                'employee_number' => '@EMP-999',
                'department_id' => $evilDept->id,
                'position_id' => $this->emp1->position_id,
            ]);

            EmployeeAssessment::factory()->create([
                'employee_id' => $evilEmp->id,
                'period_id' => $this->periodA->id,
                'final_score' => '80.0000',
                'status' => AssessmentStatus::Approved,
            ]);

            foreach ([
                new PeriodRankingsExport($this->periodA),
                new MonthlyAttendanceRecapExport(2026, 12),
                new TaskProductivityExport('2026-12-01', '2026-12-31'),
            ] as $export) {
                $binary = Excel::raw($export, ExcelFormat::XLSX);
                $tmpPath = tempnam(sys_get_temp_dir(), 'wr_xlsx_').'.xlsx';
                file_put_contents($tmpPath, $binary);

                try {
                    $spreadsheet = IOFactory::load($tmpPath);
                    $sheet = $spreadsheet->getActiveSheet();
                    $cellValues = [];

                    foreach ($sheet->getRowIterator() as $row) {
                        foreach ($row->getCellIterator() as $cell) {
                            $val = $cell->getValue();
                            if (is_string($val) && str_contains($val, 'CMD')) {
                                $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
                                $this->assertStringStartsWith("'", $val);
                                $cellValues[] = $val;
                            }
                            if (is_string($val) && str_contains($val, 'EVIL')) {
                                $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
                                $this->assertStringStartsWith("'", $val);
                            }
                            if (is_string($val) && str_contains($val, 'EMP-999')) {
                                $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
                                $this->assertSame("'@EMP-999", $val);
                            }
                        }
                    }

                    $this->assertNotEmpty($cellValues);
                } finally {
                    @unlink($tmpPath);
                }
            }
        });
    }

    public function test_report_job_fails_without_company_context_and_rechecks_permission_on_execution(): void
    {
        Storage::fake('local');

        // 1. Dispatch tanpa company context harus melempar MissingCompanyContextException
        app(CompanyContext::class)->clear();
        $caught = false;

        try {
            new GenerateReportJob(1);
        } catch (MissingCompanyContextException) {
            $caught = true;
        }

        $this->assertTrue($caught, 'GenerateReportJob harus menolak inisialisasi tanpa company context.');

        // 2. Middleware SetCompanyContext menolak job yang tidak membawa companyId
        $middlewareCaught = false;
        $jobWithoutCompany = new class
        {
            public ?int $companyId = null;
        };

        try {
            (new SetCompanyContext)->handle($jobWithoutCompany, static fn (object $j): mixed => $j);
        } catch (MissingCompanyContextException) {
            $middlewareCaught = true;
        }

        $this->assertTrue($middlewareCaught);

        // 3. Antrekan laporan saat permission masih ada, lalu cabut permission sebelum job dijalankan
        Queue::fake();

        $this->actingAs($this->hrdA)
            ->withSession([CompanyContext::SESSION_COMPANY_ID => $this->companyA->id])
            ->post(route('reports.queue'), [
                'report_type' => ReportType::MonthlyAttendanceExcel->value,
                'year' => 2026,
                'month' => 12,
            ])
            ->assertRedirect(route('reports.index'));

        $report = GeneratedReport::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(ReportStatus::Pending, $report->status);

        // Cabut role HRD dari hrdA sebelum job dieksekusi
        $companyUser = $this->hrdA->companyUsers()->where('company_id', $this->companyA->id)->firstOrFail();
        $companyUser->roles()->detach();

        $job = $this->inCompany($this->companyA, fn (): GenerateReportJob => new GenerateReportJob($report->id));

        (new SetCompanyContext)->handle($job, function (GenerateReportJob $j): void {
            app()->call([$j, 'handle']);
        });

        $report->refresh();
        $this->assertSame(ReportStatus::Failed, $report->status);
        $this->assertNull($report->file_path);
        $this->assertStringContainsString('reports.export', (string) $report->error_message);
    }

    public function test_cleanup_expired_reports_command_deletes_expired_files_and_records(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('reports/expired.xlsx', 'expired-bytes');
        Storage::disk('local')->put('reports/active.xlsx', 'active-bytes');

        [$expired, $active] = $this->inCompany($this->companyA, function (): array {
            $expired = GeneratedReport::query()->create([
                'company_id' => $this->companyA->id,
                'user_id' => $this->hrdA->id,
                'report_type' => ReportType::MonthlyAttendanceExcel,
                'parameters' => ['year' => 2026, 'month' => 11],
                'file_path' => 'reports/expired.xlsx',
                'original_name' => 'expired.xlsx',
                'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'status' => ReportStatus::Completed,
                'expires_at' => now()->subMinute(),
            ]);

            $active = GeneratedReport::query()->create([
                'company_id' => $this->companyA->id,
                'user_id' => $this->hrdA->id,
                'report_type' => ReportType::MonthlyAttendanceExcel,
                'parameters' => ['year' => 2026, 'month' => 12],
                'file_path' => 'reports/active.xlsx',
                'original_name' => 'active.xlsx',
                'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'status' => ReportStatus::Completed,
                'expires_at' => now()->addHours(12),
            ]);

            return [$expired, $active];
        });

        $this->artisan('reports:cleanup-expired')->assertExitCode(0);

        $this->assertDatabaseMissing('generated_reports', ['id' => $expired->id]);
        $this->assertDatabaseHas('generated_reports', ['id' => $active->id]);
        Storage::disk('local')->assertMissing('reports/expired.xlsx');
        Storage::disk('local')->assertExists('reports/active.xlsx');
    }
}
