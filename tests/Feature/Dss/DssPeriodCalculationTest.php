<?php

namespace Tests\Feature\Dss;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentCalculationRun;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Services\AssessmentWorkflowService;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class DssPeriodCalculationTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $hrdA;

    protected User $employeeUserA;

    protected Department $deptIt;

    protected Department $deptOps;

    protected Position $posEngineer;

    protected Employee $e1;

    protected Employee $e2;

    protected Employee $e3;

    protected AssessmentPeriod $periodA;

    protected AssessmentIndicator $indA;

    protected AssessmentIndicator $indB;

    protected AssessmentPeriod $periodB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdA = User::factory()->create(['email' => 'hrd-dss@nusantara.test']);
        $this->employeeUserA = User::factory()->create(['email' => 'emp-dss@nusantara.test']);

        $this->assignCompanyRole($this->hrdA, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->employeeUserA, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_HRD);

        $this->inCompany($this->companyA, function (): void {
            $this->deptIt = Department::factory()->create(['name' => 'Teknologi Informasi']);
            $this->deptOps = Department::factory()->create(['name' => 'Operasional']);
            $this->posEngineer = Position::factory()->create(['name' => 'Software Engineer']);

            $this->e1 = Employee::factory()->forUser($this->employeeUserA)->create([
                'name' => 'E1 Satu',
                'department_id' => $this->deptIt->id,
                'position_id' => $this->posEngineer->id,
                'employment_status' => Employee::STATUS_ACTIVE,
            ]);
            $this->e2 = Employee::factory()->create([
                'user_id' => null,
                'name' => 'E2 Dua',
                'department_id' => $this->deptIt->id,
                'position_id' => $this->posEngineer->id,
                'employment_status' => Employee::STATUS_ACTIVE,
            ]);
            $this->e3 = Employee::factory()->create([
                'user_id' => null,
                'name' => 'E3 Tiga',
                'department_id' => $this->deptOps->id,
                'position_id' => $this->posEngineer->id,
                'employment_status' => Employee::STATUS_ACTIVE,
            ]);

            $template = AssessmentTemplate::factory()->create([
                'position_id' => $this->posEngineer->id,
                'name' => 'Template SAW Uji',
                'version' => 1,
                'total_weight' => '100.00',
                'status' => TemplateStatus::Active,
            ]);

            $cat = AssessmentCategory::factory()->create([
                'template_id' => $template->id,
                'name' => 'Kategori Utama',
                'weight' => '100.00',
            ]);

            $this->indA = AssessmentIndicator::factory()->create([
                'category_id' => $cat->id,
                'name' => 'Indikator A Benefit',
                'source_type' => IndicatorSourceType::Manual,
                'calculation_type' => null,
                'criterion_type' => CriterionType::Benefit,
                'weight' => '60.00',
            ]);

            $this->indB = AssessmentIndicator::factory()->create([
                'category_id' => $cat->id,
                'name' => 'Indikator B Cost',
                'source_type' => IndicatorSourceType::Manual,
                'calculation_type' => null,
                'criterion_type' => CriterionType::Cost,
                'weight' => '40.00',
            ]);

            $this->periodA = AssessmentPeriod::factory()->create([
                'template_id' => $template->id,
                'period_name' => 'Q2 2026',
                'start_date' => '2026-04-01',
                'end_date' => '2026-06-30',
                'status' => AssessmentPeriodStatus::Draft,
            ]);

            app(AssessmentWorkflowService::class)->openPeriod($this->periodA, $this->hrdA);

            $rawByEmployee = [
                $this->e1->id => [$this->indA->id => '80.0000', $this->indB->id => '2.0000'],
                $this->e2->id => [$this->indA->id => '100.0000', $this->indB->id => '4.0000'],
                $this->e3->id => [$this->indA->id => '45.0000', $this->indB->id => '1.0000'],
            ];

            foreach ([$this->e1, $this->e2, $this->e3] as $emp) {
                $assessment = EmployeeAssessment::query()
                    ->where('period_id', $this->periodA->id)
                    ->where('employee_id', $emp->id)
                    ->firstOrFail();

                $assessment->forceFill(['status' => AssessmentStatus::InEvaluation])->save();

                foreach ($rawByEmployee[$emp->id] as $indId => $val) {
                    AssessmentDetail::query()
                        ->where('assessment_id', $assessment->id)
                        ->where('indicator_id', $indId)
                        ->update(['raw_value' => $val]);
                }
            }
        });

        // Perusahaan B juga memiliki karyawan & penilaian di Q2 2026 (nilai ekstrem 999) — tidak boleh memengaruhi kelompok Perusahaan A
        $this->inCompany($this->companyB, function (): void {
            $deptB = Department::factory()->create();
            $posB = Position::factory()->create();
            $empB = Employee::factory()->forUser($this->userB)->create([
                'name' => 'Karyawan Ekstrem B',
                'department_id' => $deptB->id,
                'position_id' => $posB->id,
                'employment_status' => Employee::STATUS_ACTIVE,
            ]);
            $tplB = AssessmentTemplate::factory()->create(['position_id' => $posB->id, 'status' => TemplateStatus::Active]);
            $catB = AssessmentCategory::factory()->create(['template_id' => $tplB->id, 'weight' => '100.00']);
            $indBOnly = AssessmentIndicator::factory()->create(['category_id' => $catB->id, 'weight' => '100.00']);
            $this->periodB = AssessmentPeriod::factory()->create(['template_id' => $tplB->id, 'period_name' => 'Q2 2026 B']);
            $assB = EmployeeAssessment::factory()->create([
                'employee_id' => $empB->id,
                'period_id' => $this->periodB->id,
                'status' => AssessmentStatus::InEvaluation,
                'final_score' => '99.0000',
            ]);
            AssessmentDetail::factory()->create([
                'assessment_id' => $assB->id,
                'indicator_id' => $indBOnly->id,
                'raw_value' => '999.0000',
                'weight_snapshot' => '100.0000',
            ]);
        });
    }

    public function test_saw_period_calculation_writes_scores_runs_status_and_identical_recalculation(): void
    {
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('dss.periods.calculate', $this->periodA))
            ->assertRedirect(route('dss.rankings.index', ['period_id' => $this->periodA->id]));

        $this->inCompany($this->companyA, function (): void {
            $a1 = EmployeeAssessment::query()->where('period_id', $this->periodA->id)->where('employee_id', $this->e1->id)->with('details')->firstOrFail();
            $a2 = EmployeeAssessment::query()->where('period_id', $this->periodA->id)->where('employee_id', $this->e2->id)->firstOrFail();
            $a3 = EmployeeAssessment::query()->where('period_id', $this->periodA->id)->where('employee_id', $this->e3->id)->firstOrFail();

            $this->assertSame('68.0000', (string) $a1->final_score);
            $this->assertSame('70.0000', (string) $a2->final_score);
            $this->assertSame('67.0000', (string) $a3->final_score);

            $this->assertSame(AssessmentStatus::Calculated, $a1->status);
            $this->assertSame(AssessmentStatus::Calculated, $a2->status);
            $this->assertSame(AssessmentStatus::Calculated, $a3->status);

            $detailA = $a1->details->firstWhere('indicator_id', $this->indA->id);
            $this->assertSame('0.8000', (string) $detailA->normalized_score);
            $this->assertSame('48.0000', (string) $detailA->final_contribution);

            $run = AssessmentCalculationRun::query()
                ->where('period_id', $this->periodA->id)
                ->whereNull('assessment_id')
                ->latest('id')
                ->firstOrFail();
            $this->assertSame($this->hrdA->id, $run->triggered_by);
            $this->assertSame('saw-v1/template-v1', $run->formula_version);
            $this->assertCount(2, $run->summary_inputs['normalization_parameters']);
        });

        // Hitung ulang dengan data yang sama menghasilkan nilai & peringkat identik
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('dss.periods.calculate', $this->periodA))
            ->assertRedirect();

        $this->inCompany($this->companyA, function (): void {
            $this->assertSame('68.0000', (string) EmployeeAssessment::query()->where('employee_id', $this->e1->id)->value('final_score'));
            $this->assertSame('70.0000', (string) EmployeeAssessment::query()->where('employee_id', $this->e2->id)->value('final_score'));
            $this->assertSame('67.0000', (string) EmployeeAssessment::query()->where('employee_id', $this->e3->id)->value('final_score'));
            $this->assertSame(2, AssessmentCalculationRun::query()->where('period_id', $this->periodA->id)->whereNull('assessment_id')->count());
        });

        // Tampilan halaman peringkat & filter departemen
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('dss.rankings.index', ['period_id' => $this->periodA->id]))
            ->assertOk()
            ->assertSee('70,00')
            ->assertSee('68,00')
            ->assertSee('67,00')
            ->assertDontSee('Karyawan Ekstrem B');

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('dss.rankings.index', ['period_id' => $this->periodA->id, 'department_id' => $this->deptOps->id]))
            ->assertOk()
            ->assertSee('E3 Tiga')
            ->assertDontSee('E1 Satu');
    }

    public function test_locked_data_cannot_be_recalculated_and_unauthorized_or_cross_company_is_blocked(): void
    {
        // Hitung sekali
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('dss.periods.calculate', $this->periodA))
            ->assertRedirect();

        // Kunci salah satu assessment -> hitung ulang wajib ditolak
        $this->inCompany($this->companyA, function (): void {
            EmployeeAssessment::query()
                ->where('period_id', $this->periodA->id)
                ->where('employee_id', $this->e1->id)
                ->update(['status' => AssessmentStatus::Locked->value]);
        });

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('dss.periods.calculate', $this->periodA))
            ->assertSessionHasErrors('saw');

        // Kunci seluruh periode -> hitung ulang tetap ditolak
        $this->inCompany($this->companyA, function (): void {
            $this->periodA->update(['status' => AssessmentPeriodStatus::Locked]);
        });

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('dss.periods.calculate', $this->periodA))
            ->assertSessionHasErrors('saw');

        // Karyawan biasa tanpa permission assessments.view_ranking / assessments.calculate ditolak 403
        $this->actingAs($this->employeeUserA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('dss.rankings.index'))
            ->assertForbidden();

        $this->actingAs($this->employeeUserA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('dss.periods.calculate', $this->periodA))
            ->assertForbidden();

        // Perusahaan A tidak bisa menghitung periode milik Perusahaan B (404 terisolasi)
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('dss.periods.calculate', $this->periodB))
            ->assertNotFound();
    }
}
