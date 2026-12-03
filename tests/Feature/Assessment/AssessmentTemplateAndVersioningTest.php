<?php

namespace Tests\Feature\Assessment;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Position;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class AssessmentTemplateAndVersioningTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $hrdA;

    protected User $employeeA;

    protected Position $posA;

    protected Position $posB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdA = User::factory()->create(['email' => 'hrd-tpl@nusantara.test']);
        $this->employeeA = User::factory()->create(['email' => 'emp-tpl@nusantara.test']);

        $this->assignCompanyRole($this->hrdA, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->employeeA, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_HRD);

        $this->posA = $this->inCompany($this->companyA, fn () => Position::factory()->create(['name' => 'Backend Engineer']));
        $this->posB = $this->inCompany($this->companyB, fn () => Position::factory()->create(['name' => 'QA Engineer B']));
    }

    public function test_weights_not_totaling_100_are_rejected_and_final_weight_formula_is_accurate(): void
    {
        // Total kategori = 90 != 100 -> ditolak saat membuat template active
        $payload = $this->validTemplatePayload($this->posA->id);
        $payload['categories'][0]['weight'] = '50.00';

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-templates.store'), $payload)
            ->assertSessionHasErrors('categories_weight_sum');

        // Total indikator kategori pertama = 90 != 100 -> ditolak
        $payload = $this->validTemplatePayload($this->posA->id);
        $payload['categories'][0]['indicators'][1]['weight'] = '30.00';

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-templates.store'), $payload)
            ->assertSessionHasErrors('categories.0.weight_sum');

        // Draft berbobot tidak 100 tidak boleh diaktifkan
        $payload['status'] = TemplateStatus::Draft->value;
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-templates.store'), $payload)
            ->assertRedirect();

        /** @var AssessmentTemplate $draft */
        $draft = $this->inCompany($this->companyA, fn () => AssessmentTemplate::query()->firstOrFail());

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-templates.activate', $draft))
            ->assertSessionHasErrors('template');

        $this->assertSame(TemplateStatus::Draft, $draft->fresh()->status);

        // Template lengkap dengan total kategori 100 dan indikator per kategori 100 berhasil dibuat Active
        $validPayload = $this->validTemplatePayload($this->posA->id);
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-templates.store'), $validPayload)
            ->assertRedirect();

        /** @var AssessmentTemplate $active */
        $active = $this->inCompany($this->companyA, fn () => AssessmentTemplate::query()
            ->where('status', TemplateStatus::Active->value)
            ->with('categories.indicators.scaleValues', 'categories.indicators.formulaConfig')
            ->firstOrFail());

        $this->assertSame('100.00', (string) $active->total_weight);

        // Kategori 1 (60%) x Indikator 1 (60%) / 100 = 36.0000
        $firstIndicator = $active->categories[0]->indicators[0];
        $this->assertSame('36.0000', $firstIndicator->finalWeight($active->categories[0]->weight));
        $this->assertSame('task_on_time_rate', $firstIndicator->formulaConfig->calculator_key);

        // Indikator manual memiliki skala nilai di assessment_indicator_values
        $manualIndicator = $active->categories[1]->indicators[0];
        $this->assertCount(2, $manualIndicator->scaleValues);

        // Indikator hybrid memiliki calculator_key & rentang min-max
        $hybridIndicator = $active->categories[1]->indicators[1];
        $this->assertSame('late_count', $hybridIndicator->formulaConfig->calculator_key);
        $this->assertSame('0.0000', (string) $hybridIndicator->minimum_value);
        $this->assertSame('30.0000', (string) $hybridIndicator->maximum_value);
    }

    public function test_used_template_cannot_be_mutated_and_editing_creates_new_version_copy(): void
    {
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-templates.store'), $this->validTemplatePayload($this->posA->id))
            ->assertRedirect();

        /** @var AssessmentTemplate $v1 */
        $v1 = $this->inCompany($this->companyA, fn () => AssessmentTemplate::query()->firstOrFail());

        $this->inCompany($this->companyA, function () use ($v1): void {
            AssessmentPeriod::factory()->create([
                'template_id' => $v1->id,
                'period_name' => 'Q1 2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-03-31',
                'status' => AssessmentPeriodStatus::Open,
            ]);
        });

        // Mutasi langsung pada model v1 yang terpakai periode harus melempar DomainException
        $thrown = false;
        try {
            $this->inCompany($this->companyA, fn () => $v1->update(['name' => 'Diubah Paksa']));
        } catch (DomainException) {
            $thrown = true;
        }
        $this->assertTrue($thrown, 'Template yang sudah dipakai periode harus menolak mutasi langsung.');

        // Edit via controller/service membuat versi baru (v2) dari salinan dan membiarkan v1 utuh
        $editedPayload = $this->validTemplatePayload($this->posA->id);
        $editedPayload['name'] = 'Evaluasi Backend Senior';

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->put(route('assessment-templates.update', $v1), $editedPayload)
            ->assertRedirect();

        $this->inCompany($this->companyA, function () use ($v1): void {
            $v1Fresh = AssessmentTemplate::query()->findOrFail($v1->id);
            $this->assertSame('Evaluasi Backend', $v1Fresh->name);
            $this->assertSame(1, $v1Fresh->version);

            $v2 = AssessmentTemplate::query()->where('id', '!=', $v1->id)->firstOrFail();
            $this->assertSame('Evaluasi Backend Senior', $v2->name);
            $this->assertSame(2, $v2->version);
            $this->assertCount(2, $v2->categories);
        });

        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $this->companyA->id,
            'action' => 'assessment_template.version_created',
        ]);
    }

    public function test_company_b_template_is_isolated_from_company_a_and_unauthorized_user_gets_403(): void
    {
        /** @var AssessmentTemplate $templateB */
        $templateB = $this->inCompany($this->companyB, function (): AssessmentTemplate {
            $tpl = AssessmentTemplate::factory()->create([
                'position_id' => $this->posB->id,
                'name' => 'Template Rahasia B',
            ]);
            $cat = AssessmentCategory::factory()->create(['template_id' => $tpl->id, 'weight' => '100.00']);
            AssessmentIndicator::factory()->create(['category_id' => $cat->id, 'weight' => '100.00']);

            return $tpl;
        });

        // Template Perusahaan B tidak tampil & mengembalikan 404 pada route Perusahaan A
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessment-templates.index'))
            ->assertOk()
            ->assertDontSee('Template Rahasia B');

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessment-templates.edit', $templateB))
            ->assertNotFound();

        // Tidak bisa memilih template B saat membuat periode di Perusahaan A
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('assessment-periods.generate-quarters'), [
                'template_id' => $templateB->id,
                'year' => 2026,
            ])
            ->assertSessionHasErrors('template_id');

        // User biasa tanpa permission assessments.templates.manage mendapat 403
        $this->actingAs($this->employeeA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('assessment-templates.index'))
            ->assertForbidden();

        // DB composite FK menolak periode Perusahaan A mereferensikan template Perusahaan B
        $this->expectException(QueryException::class);
        DB::table('assessment_periods')->insert([
            'company_id' => $this->companyA->id,
            'template_id' => $templateB->id,
            'period_name' => 'Q1 Lintas',
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
            'status' => AssessmentPeriodStatus::Draft->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validTemplatePayload(int $positionId): array
    {
        return [
            'position_id' => $positionId,
            'name' => 'Evaluasi Backend',
            'status' => TemplateStatus::Active->value,
            'categories' => [
                [
                    'name' => 'Hasil Kerja',
                    'weight' => '60.00',
                    'indicators' => [
                        [
                            'name' => 'Ketepatan Waktu Task',
                            'weight' => '60.00',
                            'source_type' => IndicatorSourceType::Automatic->value,
                            'criterion_type' => CriterionType::Benefit->value,
                            'calculator_key' => 'task_on_time_rate',
                            'minimum_value' => '',
                            'maximum_value' => '',
                            'scale_values' => [],
                        ],
                        [
                            'name' => 'Total Poin Selesai',
                            'weight' => '40.00',
                            'source_type' => IndicatorSourceType::Automatic->value,
                            'criterion_type' => CriterionType::Benefit->value,
                            'calculator_key' => 'task_points_completed',
                            'minimum_value' => '',
                            'maximum_value' => '',
                            'scale_values' => [],
                        ],
                    ],
                ],
                [
                    'name' => 'Perilaku & Kedisiplinan',
                    'weight' => '40.00',
                    'indicators' => [
                        [
                            'name' => 'Komunikasi Tim',
                            'weight' => '60.00',
                            'source_type' => IndicatorSourceType::Manual->value,
                            'criterion_type' => CriterionType::Benefit->value,
                            'calculator_key' => '',
                            'minimum_value' => '1',
                            'maximum_value' => '5',
                            'scale_values' => [
                                ['score_value' => '1', 'label' => 'Kurang', 'description' => 'Pasif'],
                                ['score_value' => '5', 'label' => 'Sangat Baik', 'description' => 'Proaktif'],
                            ],
                        ],
                        [
                            'name' => 'Keterlambatan (Hybrid)',
                            'weight' => '40.00',
                            'source_type' => IndicatorSourceType::Hybrid->value,
                            'criterion_type' => CriterionType::Cost->value,
                            'calculator_key' => 'late_count',
                            'minimum_value' => '0',
                            'maximum_value' => '30',
                            'scale_values' => [],
                        ],
                    ],
                ],
            ],
        ];
    }
}
