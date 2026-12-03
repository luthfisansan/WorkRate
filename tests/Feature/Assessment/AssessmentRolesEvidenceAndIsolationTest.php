<?php

namespace Tests\Feature\Assessment;

use App\Domain\Assessment\Enums\AssessmentApprovalDecision;
use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentEvidence;
use App\Domain\Assessment\Models\AssessmentFormulaConfig;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentIndicatorValue;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Services\AssessmentWorkflowService;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class AssessmentRolesEvidenceAndIsolationTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $hrdUser;

    protected User $supervisorUser;

    protected User $employeeUser;

    protected User $colleagueUser;

    protected Employee $empSupervisor;

    protected Employee $empAssessed;

    protected Employee $empColleague;

    protected EmployeeAssessment $assessment;

    protected EmployeeAssessment $assessmentB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdUser = User::factory()->create(['email' => 'hrd-iso7b@nusantara.test']);
        $this->supervisorUser = User::factory()->create(['email' => 'spv-iso7b@nusantara.test']);
        $this->employeeUser = User::factory()->create(['email' => 'emp-iso7b@nusantara.test']);
        $this->colleagueUser = User::factory()->create(['email' => 'colleague-iso7b@nusantara.test']);

        $this->assignCompanyRole($this->hrdUser, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->supervisorUser, $this->companyA, RbacCatalog::ROLE_SUPERVISOR);
        $this->assignCompanyRole($this->employeeUser, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->colleagueUser, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_COMPANY_ADMIN);

        $this->inCompany($this->companyA, function (): void {
            $dept = Department::factory()->create();
            $pos = Position::factory()->create(['name' => 'Developer']);

            $this->empSupervisor = Employee::factory()->forUser($this->supervisorUser)->create([
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);
            $this->empAssessed = Employee::factory()->forUser($this->employeeUser)->create([
                'name' => 'Karyawan Dinilai',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);
            $this->empColleague = Employee::factory()->forUser($this->colleagueUser)->create([
                'name' => 'Rekan Lain',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);

            EmployeeSupervisor::factory()->create([
                'employee_id' => $this->empAssessed->id,
                'supervisor_id' => $this->empSupervisor->id,
                'effective_from' => '2026-01-01',
                'effective_until' => null,
            ]);

            $tpl = AssessmentTemplate::factory()->create(['position_id' => $pos->id, 'status' => TemplateStatus::Active]);
            $cat = AssessmentCategory::factory()->create(['template_id' => $tpl->id, 'weight' => '100.00']);

            $indHybrid = AssessmentIndicator::factory()->create([
                'category_id' => $cat->id,
                'name' => 'Poin Task (Hybrid)',
                'source_type' => IndicatorSourceType::Hybrid,
                'calculation_type' => 'task_points_completed',
                'criterion_type' => CriterionType::Benefit,
                'weight' => '50.00',
                'minimum_value' => '0.0000',
                'maximum_value' => '100.0000',
            ]);
            AssessmentFormulaConfig::factory()->create([
                'indicator_id' => $indHybrid->id,
                'calculator_key' => 'task_points_completed',
            ]);

            $indManual = AssessmentIndicator::factory()->create([
                'category_id' => $cat->id,
                'name' => 'Sikap Kerja',
                'source_type' => IndicatorSourceType::Manual,
                'calculation_type' => null,
                'criterion_type' => CriterionType::Benefit,
                'weight' => '50.00',
            ]);
            AssessmentIndicatorValue::factory()->create([
                'indicator_id' => $indManual->id,
                'score_value' => '4.0000',
                'label' => 'Baik',
            ]);

            $period = AssessmentPeriod::factory()->create([
                'template_id' => $tpl->id,
                'period_name' => 'Q2 2026',
                'start_date' => '2026-04-01',
                'end_date' => '2026-06-30',
                'status' => AssessmentPeriodStatus::Draft,
            ]);

            app(AssessmentWorkflowService::class)->openPeriod($period, $this->hrdUser);

            $this->assessment = EmployeeAssessment::query()
                ->where('period_id', $period->id)
                ->where('employee_id', $this->empAssessed->id)
                ->with('details.indicator.scaleValues')
                ->firstOrFail();
        });

        $this->inCompany($this->companyB, function (): void {
            $deptB = Department::factory()->create();
            $posB = Position::factory()->create();
            $empB = Employee::factory()->forUser($this->userB)->create([
                'department_id' => $deptB->id,
                'position_id' => $posB->id,
            ]);
            $tplB = AssessmentTemplate::factory()->create(['position_id' => $posB->id, 'status' => TemplateStatus::Active]);
            $periodB = AssessmentPeriod::factory()->create([
                'template_id' => $tplB->id,
                'start_date' => '2026-04-01',
                'end_date' => '2026-06-30',
            ]);
            $this->assessmentB = EmployeeAssessment::factory()->create([
                'employee_id' => $empB->id,
                'period_id' => $periodB->id,
                'status' => AssessmentStatus::Approved,
            ]);
        });
    }

    public function test_evaluator_cannot_evaluate_self_and_hybrid_override_enforces_range_and_reason(): void
    {
        $selfAssessment = $this->inCompany($this->companyA, fn () => EmployeeAssessment::query()
            ->where('employee_id', $this->empSupervisor->id)
            ->firstOrFail());

        // Supervisor tidak boleh menilai dirinya sendiri
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessments.evaluate.edit', $selfAssessment))
            ->assertForbidden();

        // Hitung otomatis terlebih dahulu pada assessment bawahan -> hybrid mendapat system_value 0.0000
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.calculate', $this->assessment))
            ->assertRedirect();

        [$hybridDetail, $manualDetail, $scaleId] = $this->inCompany($this->companyA, function (): array {
            $this->assessment->load('details.indicator.scaleValues');
            $hybrid = $this->assessment->details->first(fn ($d) => $d->indicator->source_type === IndicatorSourceType::Hybrid);
            $manual = $this->assessment->details->first(fn ($d) => $d->indicator->source_type === IndicatorSourceType::Manual);

            return [$hybrid, $manual, $manual->indicator->scaleValues->first()->id];
        });

        // Menimpa nilai hybrid tanpa override_reason ditolak
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.store', $this->assessment), [
                'entries' => [
                    $hybridDetail->id => ['score_value' => 75, 'override_reason' => ''],
                    $manualDetail->id => ['indicator_value_id' => $scaleId],
                ],
            ])
            ->assertSessionHasErrors('assessment');

        // Menimpa nilai hybrid di luar batas min-max (150 > 100) ditolak
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.store', $this->assessment), [
                'entries' => [
                    $hybridDetail->id => ['score_value' => 150, 'override_reason' => 'Penambahan kontribusi luar jam'],
                    $manualDetail->id => ['indicator_value_id' => $scaleId],
                ],
            ])
            ->assertSessionHasErrors('assessment');

        // Menimpa dalam rentang min-max dengan alasan wajib berhasil dan menyimpan system_value maupun raw_value
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.store', $this->assessment), [
                'entries' => [
                    $hybridDetail->id => ['score_value' => 80, 'override_reason' => 'Kontribusi migrasi arsitektur dihitung manual'],
                    $manualDetail->id => ['indicator_value_id' => $scaleId],
                ],
            ])
            ->assertRedirect();

        $this->inCompany($this->companyA, fn () => $hybridDetail->refresh());
        $this->assertSame('0.0000', (string) $hybridDetail->system_value);
        $this->assertSame('80.0000', (string) $hybridDetail->raw_value);
    }

    public function test_approver_cannot_be_evaluator_and_rejection_returns_to_in_evaluation(): void
    {
        // Admin perusahaan (userA) memiliki assessments.evaluate sekaligus assessments.approve
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);

        [$hybridDetail, $manualDetail, $scaleId] = $this->inCompany($this->companyA, function (): array {
            $this->assessment->load('details.indicator.scaleValues');
            $hybrid = $this->assessment->details->first(fn ($d) => $d->indicator->source_type === IndicatorSourceType::Hybrid);
            $manual = $this->assessment->details->first(fn ($d) => $d->indicator->source_type === IndicatorSourceType::Manual);

            return [$hybrid, $manual, $manual->indicator->scaleValues->first()->id];
        });

        $this->actingAs($this->userA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.store', $this->assessment), [
                'entries' => [
                    $hybridDetail->id => ['score_value' => 50, 'override_reason' => 'Penyesuaian awal'],
                    $manualDetail->id => ['indicator_value_id' => $scaleId],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->userA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('assessments.status.transition', $this->assessment), ['status' => AssessmentStatus::Calculated->value])
            ->assertRedirect();

        $this->actingAs($this->userA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('assessments.status.transition', $this->assessment), ['status' => AssessmentStatus::InApproval->value])
            ->assertRedirect();

        // UserA yang menjadi evaluator TIDAK BOLEH menjadi approver penilaian yang sama -> 403
        $this->actingAs($this->userA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.approve.decide', $this->assessment), [
                'decision' => AssessmentApprovalDecision::Approved->value,
                'notes' => 'Setuju sendiri',
            ])
            ->assertForbidden();

        // Approver berbeda (HRD / hrdUser) menolak dengan catatan -> kembali ke in_evaluation
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.approve.decide', $this->assessment), [
                'decision' => AssessmentApprovalDecision::Rejected->value,
                'notes' => 'Mohon lengkapi bukti pendukung proyek',
            ])
            ->assertRedirect();

        $this->assertSame(AssessmentStatus::InEvaluation, $this->assessment->fresh()->status);
    }

    public function test_employee_feedback_timing_and_visibility_isolation(): void
    {
        // Sebelum calculated (masih draft): karyawan tidak boleh lihat hasil & tidak boleh tulis feedback
        $this->actingAs($this->employeeUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessments.show', $this->assessment))
            ->assertForbidden();

        $this->actingAs($this->employeeUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.feedback.store', $this->assessment), ['feedback' => 'Terlalu cepat'])
            ->assertForbidden();

        // Set status menjadi Calculated
        $this->inCompany($this->companyA, fn () => $this->assessment->forceFill(['status' => AssessmentStatus::Calculated])->save());

        // Saat Calculated: karyawan BOLEH mengirim umpan balik, tetapi belum boleh melihat halaman hasil akhir sebelum Approved
        $this->actingAs($this->employeeUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.feedback.store', $this->assessment), ['feedback' => 'Penilaian objektif dan adil'])
            ->assertRedirect();

        $this->actingAs($this->employeeUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessments.show', $this->assessment))
            ->assertForbidden();

        // Setelah Approved: karyawan bersangkutan boleh melihat hasil miliknya
        $this->inCompany($this->companyA, fn () => $this->assessment->forceFill(['status' => AssessmentStatus::Approved])->save());

        $this->actingAs($this->employeeUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessments.show', $this->assessment))
            ->assertOk()
            ->assertSee('Penilaian objektif dan adil');

        // Rekan kerja lain (colleagueUser) TIDAK BOLEH melihat penilaian karyawan ini -> 403
        $this->actingAs($this->colleagueUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessments.show', $this->assessment))
            ->assertForbidden();
    }

    public function test_private_evidence_and_cross_company_isolation(): void
    {
        Storage::fake('local');

        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evidences.store', $this->assessment), [
                'file' => UploadedFile::fake()->create('laporan-kuartal.pdf', 120, 'application/pdf'),
                'description' => 'Bukti pencapaian target',
            ])
            ->assertRedirect();

        /** @var AssessmentEvidence $evidence */
        $evidence = $this->inCompany($this->companyA, fn () => AssessmentEvidence::query()->firstOrFail());
        Storage::disk('local')->assertExists($evidence->file_path);

        // Perusahaan B tidak dapat melihat assessment A maupun mengunduh bukti A (404 terisolasi)
        $this->actingAs($this->userB)
            ->withSession(['active_company_id' => $this->companyB->id])
            ->get(route('assessments.show', $this->assessment))
            ->assertNotFound();

        $this->actingAs($this->userB)
            ->withSession(['active_company_id' => $this->companyB->id])
            ->get(route('assessments.evidences.download', [$this->assessment, $evidence]))
            ->assertNotFound();

        // HRD Perusahaan A tidak dapat melihat atau mengunduh assessment B
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessments.show', $this->assessmentB))
            ->assertNotFound();

        // Database FK komposit menolak employee_assessments lintas perusahaan
        $this->expectException(QueryException::class);
        DB::table('employee_assessments')->insert([
            'company_id' => $this->companyA->id,
            'employee_id' => $this->empAssessed->id,
            'period_id' => $this->assessmentB->period_id,
            'status' => AssessmentStatus::Draft->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
