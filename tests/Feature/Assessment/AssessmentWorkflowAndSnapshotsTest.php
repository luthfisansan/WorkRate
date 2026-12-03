<?php

namespace Tests\Feature\Assessment;

use App\Domain\Assessment\Enums\AssessmentApprovalDecision;
use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentCalculationRun;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentFormulaConfig;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentIndicatorValue;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentScoreSnapshot;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Services\AssessmentTemplateService;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class AssessmentWorkflowAndSnapshotsTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $hrdUser;

    protected User $supervisorUser;

    protected Department $deptA;

    protected Position $posEngineer;

    protected Employee $empEngineer;

    protected Employee $empInactive;

    protected AssessmentTemplate $template;

    protected AssessmentPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdUser = User::factory()->create(['email' => 'hrd-7b@nusantara.test']);
        $this->supervisorUser = User::factory()->create(['email' => 'spv-7b@nusantara.test']);

        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);
        $this->assignCompanyRole($this->hrdUser, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->supervisorUser, $this->companyA, RbacCatalog::ROLE_SUPERVISOR);

        $this->inCompany($this->companyA, function (): void {
            $this->deptA = Department::factory()->create();
            $this->posEngineer = Position::factory()->create(['name' => 'Software Engineer']);

            $this->empEngineer = Employee::factory()->create([
                'user_id' => null,
                'name' => 'Bima Engineer',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posEngineer->id,
                'employment_status' => Employee::STATUS_ACTIVE,
            ]);

            $this->empInactive = Employee::factory()->create([
                'user_id' => null,
                'name' => 'Mantan Karyawan',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posEngineer->id,
                'employment_status' => Employee::STATUS_RESIGNED,
            ]);

            $this->template = AssessmentTemplate::factory()->create([
                'position_id' => $this->posEngineer->id,
                'name' => 'Template Engineer',
                'version' => 1,
                'total_weight' => '100.00',
                'status' => TemplateStatus::Active,
            ]);

            $cat = AssessmentCategory::factory()->create([
                'template_id' => $this->template->id,
                'name' => 'Teknis',
                'weight' => '100.00',
            ]);

            $indAuto = AssessmentIndicator::factory()->create([
                'category_id' => $cat->id,
                'name' => 'Ketepatan Waktu',
                'source_type' => IndicatorSourceType::Automatic,
                'calculation_type' => 'task_on_time_rate',
                'criterion_type' => CriterionType::Benefit,
                'weight' => '60.00',
            ]);
            AssessmentFormulaConfig::factory()->create([
                'indicator_id' => $indAuto->id,
                'calculator_key' => 'task_on_time_rate',
            ]);

            $indManual = AssessmentIndicator::factory()->create([
                'category_id' => $cat->id,
                'name' => 'Komunikasi',
                'source_type' => IndicatorSourceType::Manual,
                'calculation_type' => null,
                'criterion_type' => CriterionType::Benefit,
                'weight' => '40.00',
            ]);
            AssessmentIndicatorValue::factory()->create([
                'indicator_id' => $indManual->id,
                'score_value' => '5.0000',
                'label' => 'Sangat Baik',
            ]);

            $this->period = AssessmentPeriod::factory()->create([
                'template_id' => $this->template->id,
                'period_name' => 'Q2 2026',
                'start_date' => '2026-04-01',
                'end_date' => '2026-06-30',
                'status' => AssessmentPeriodStatus::Draft,
            ]);
        });
    }

    public function test_open_period_creates_assessments_for_active_matching_employees_and_preserves_weight_snapshot_across_template_updates(): void
    {
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-periods.open', $this->period))
            ->assertRedirect(route('assessments.index', ['period_id' => $this->period->id]));

        $this->period->refresh();
        $this->assertSame(AssessmentPeriodStatus::Open, $this->period->status);

        /** @var EmployeeAssessment $assessment */
        $assessment = $this->inCompany($this->companyA, fn () => EmployeeAssessment::query()
            ->where('period_id', $this->period->id)
            ->where('employee_id', $this->empEngineer->id)
            ->with('details')
            ->firstOrFail());

        // Karyawan resigned tidak dibuatkan assessment
        $this->assertDatabaseMissing('employee_assessments', [
            'period_id' => $this->period->id,
            'employee_id' => $this->empInactive->id,
        ]);

        $this->assertCount(2, $assessment->details);
        $this->assertSame('60.0000', (string) $assessment->details[0]->weight_snapshot);
        $this->assertSame('40.0000', (string) $assessment->details[1]->weight_snapshot);

        // Template dimodifikasi menjadi versi baru dengan bobot berbeda (50/50)
        $this->inCompany($this->companyA, function (): void {
            app(AssessmentTemplateService::class)->update($this->template, [
                'position_id' => $this->posEngineer->id,
                'name' => 'Template Engineer v2',
                'status' => TemplateStatus::Active->value,
                'categories' => [
                    [
                        'name' => 'Teknis',
                        'weight' => '100.00',
                        'indicators' => [
                            [
                                'name' => 'Ketepatan Waktu',
                                'weight' => '50.00',
                                'source_type' => IndicatorSourceType::Automatic->value,
                                'criterion_type' => CriterionType::Benefit->value,
                                'calculator_key' => 'task_on_time_rate',
                            ],
                            [
                                'name' => 'Komunikasi',
                                'weight' => '50.00',
                                'source_type' => IndicatorSourceType::Manual->value,
                                'criterion_type' => CriterionType::Benefit->value,
                                'scale_values' => [['score_value' => '5', 'label' => 'Baik']],
                            ],
                        ],
                    ],
                ],
            ], $this->hrdUser);
        });

        // weight_snapshot penilaian berjalan tetap 60 / 40, dan tidak bisa diubah langsung
        $this->inCompany($this->companyA, fn () => $assessment->load('details'));
        $this->assertSame('60.0000', (string) $assessment->details[0]->weight_snapshot);
        $this->assertSame('40.0000', (string) $assessment->details[1]->weight_snapshot);

        $this->expectException(DomainException::class);
        $this->inCompany($this->companyA, fn () => $assessment->details[0]->update(['weight_snapshot' => '10.0000']));
    }

    public function test_status_transitions_calculation_run_and_locking_snapshot_protect_data(): void
    {
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-periods.open', $this->period))
            ->assertRedirect();

        /** @var EmployeeAssessment $assessment */
        $assessment = $this->inCompany($this->companyA, fn () => EmployeeAssessment::query()
            ->where('period_id', $this->period->id)
            ->with('details.indicator.scaleValues')
            ->firstOrFail());

        // Transisi tidak valid: draft -> approved langsung ditolak
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('assessments.status.transition', $assessment), ['status' => AssessmentStatus::Approved->value])
            ->assertForbidden();

        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('assessments.status.transition', $assessment), ['status' => AssessmentStatus::InApproval->value])
            ->assertSessionHasErrors('assessment');

        // Klik Hitung Otomatis oleh supervisor (moves draft -> in_evaluation, mengisi raw_value otomatis, mencatat calculation run)
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.calculate', $assessment))
            ->assertRedirect(route('assessments.evaluate.edit', $assessment));

        $this->inCompany($this->companyA, fn () => $assessment->refresh()->load('details.indicator.scaleValues'));
        $this->assertSame(AssessmentStatus::InEvaluation, $assessment->status);

        $run = $this->inCompany($this->companyA, fn () => AssessmentCalculationRun::query()
            ->where('assessment_id', $assessment->id)
            ->firstOrFail());
        $this->assertSame($this->supervisorUser->id, $run->triggered_by);
        $this->assertSame($this->period->id, $run->period_id);

        // Belum boleh finalisasi menjadi calculated karena indikator manual masih kosong
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('assessments.status.transition', $assessment), ['status' => AssessmentStatus::Calculated->value])
            ->assertSessionHasErrors('assessment');

        // Isi indikator manual oleh supervisor
        $manualDetail = $assessment->details->first(fn ($d) => $d->indicator->source_type === IndicatorSourceType::Manual);
        $scaleId = $manualDetail->indicator->scaleValues->first()->id;

        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.store', $assessment), [
                'entries' => [
                    $manualDetail->id => [
                        'indicator_value_id' => $scaleId,
                        'comment' => 'Komunikasi lancar',
                    ],
                ],
            ])
            ->assertRedirect(route('assessments.evaluate.edit', $assessment));

        // Finalisasi in_evaluation -> calculated -> in_approval -> approved (oleh HRD) -> locked
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('assessments.status.transition', $assessment), ['status' => AssessmentStatus::Calculated->value])
            ->assertRedirect();

        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('assessments.status.transition', $assessment), ['status' => AssessmentStatus::InApproval->value])
            ->assertRedirect();

        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.approve.decide', $assessment), [
                'decision' => AssessmentApprovalDecision::Approved->value,
                'notes' => 'Memenuhi standar evaluasi',
            ])
            ->assertRedirect();

        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('assessments.status.transition', $assessment), ['status' => AssessmentStatus::Locked->value])
            ->assertRedirect();

        $this->inCompany($this->companyA, fn () => $assessment->refresh());
        $this->assertSame(AssessmentStatus::Locked, $assessment->status);

        // Snapshot tersimpan lengkap di assessment_score_snapshots
        /** @var AssessmentScoreSnapshot $snapshot */
        $snapshot = $this->inCompany($this->companyA, fn () => AssessmentScoreSnapshot::query()
            ->where('assessment_id', $assessment->id)
            ->firstOrFail());
        $this->assertSame($this->hrdUser->id, $snapshot->locked_by);
        $this->assertCount(2, $snapshot->snapshot_data['details']);

        // Supervisor tanpa assessments.override_locked ditolak 403 saat mencoba ubah data terkunci
        $this->actingAs($this->supervisorUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.store', $assessment), [
                'entries' => [
                    $manualDetail->id => ['indicator_value_id' => $scaleId, 'comment' => 'Ubah diam-diam'],
                ],
            ])
            ->assertForbidden();

        // Pemegang assessments.override_locked (company admin userA) boleh override dengan alasan dan tercatat di audit_logs
        $this->actingAs($this->userA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessments.evaluate.store', $assessment), [
                'locked_override_reason' => 'Koreksi resmi SK direksi',
                'entries' => [
                    $manualDetail->id => ['indicator_value_id' => $scaleId, 'comment' => 'Koreksi pasca kunci'],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $this->companyA->id,
            'user_id' => $this->userA->id,
            'action' => 'assessment.locked_override_evaluation',
        ]);
    }
}
