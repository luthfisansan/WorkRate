<?php

namespace Tests\Feature\Performance;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\CriterionType;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentCategory;
use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentEvaluation;
use App\Domain\Assessment\Models\AssessmentIndicator;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Work\Enums\TaskStatus;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class QueryAndLazyLoadingTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    public function test_main_listing_pages_have_constant_query_count_without_n_plus_one(): void
    {
        $this->setUpTwoCompanies(withRbac: true);

        $hrd = User::factory()->create(['email' => 'hrd-perf@nusantara.test']);
        $this->assignCompanyRole($hrd, $this->companyA, RbacCatalog::ROLE_HRD);

        $evaluator = User::factory()->create(['email' => 'spv-perf@nusantara.test']);
        $this->assignCompanyRole($evaluator, $this->companyA, RbacCatalog::ROLE_SUPERVISOR);

        [$dept, $pos, $project, $period, $ind, $creator] = $this->inCompany($this->companyA, function () use ($evaluator): array {
            $dept = Department::factory()->create(['name' => 'Engineering']);
            $pos = Position::factory()->create(['name' => 'Engineer']);
            $project = Project::factory()->create(['department_id' => $dept->id]);

            $tpl = AssessmentTemplate::factory()->create([
                'position_id' => $pos->id,
                'status' => TemplateStatus::Active,
            ]);
            $cat = AssessmentCategory::factory()->create(['template_id' => $tpl->id, 'weight' => '100.00']);
            $ind = AssessmentIndicator::factory()->create([
                'category_id' => $cat->id,
                'source_type' => IndicatorSourceType::Manual,
                'criterion_type' => CriterionType::Benefit,
                'weight' => '100.00',
            ]);

            $period = AssessmentPeriod::factory()->create([
                'template_id' => $tpl->id,
                'status' => AssessmentPeriodStatus::Open,
            ]);

            $creator = Employee::factory()->forUser($evaluator)->create([
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);

            return [$dept, $pos, $project, $period, $ind, $creator];
        });

        $seedBatch = function (int $start, int $count) use ($dept, $pos, $project, $period, $ind, $creator, $hrd): void {
            $this->inCompany($this->companyA, function () use ($start, $count, $dept, $pos, $project, $period, $ind, $creator, $hrd): void {
                for ($i = $start; $i < $start + $count; $i++) {
                    $emp = Employee::factory()->create([
                        'department_id' => $dept->id,
                        'position_id' => $pos->id,
                    ]);

                    $task = Task::factory()->create([
                        'project_id' => $project->id,
                        'created_by' => $creator->id,
                        'status' => TaskStatus::InProgress,
                        'effort_points' => '10.00',
                    ]);
                    TaskAssignment::query()->create([
                        'task_id' => $task->id,
                        'employee_id' => $emp->id,
                        'contribution_points' => '10.00',
                        'assigned_at' => now(),
                    ]);

                    $assessment = EmployeeAssessment::factory()->create([
                        'employee_id' => $emp->id,
                        'period_id' => $period->id,
                        'final_score' => (string) (70 + ($i % 25)),
                        'status' => AssessmentStatus::InApproval,
                    ]);

                    $detail = AssessmentDetail::query()->create([
                        'assessment_id' => $assessment->id,
                        'indicator_id' => $ind->id,
                        'weight_snapshot' => '100.00',
                        'raw_value' => (string) (70 + ($i % 25)),
                        'normalized_score' => '0.8000',
                        'final_contribution' => '80.0000',
                    ]);

                    AssessmentEvaluation::query()->create([
                        'assessment_id' => $assessment->id,
                        'detail_id' => $detail->id,
                        'evaluator_id' => $hrd->id,
                        'score_value' => (string) (70 + ($i % 25)),
                        'evaluated_at' => now(),
                    ]);
                }
            });
        };

        // Fase 1: 3 data
        $seedBatch(1, 3);
        $empSmall = $this->countQueries(fn () => $this->actingInCompany($hrd, $this->companyA)->get(route('employees.index'))->assertOk());
        $taskSmall = $this->countQueries(fn () => $this->actingInCompany($evaluator, $this->companyA)->get(route('tasks.index'))->assertOk());
        $assessSmall = $this->countQueries(fn () => $this->actingInCompany($hrd, $this->companyA)->get(route('assessments.index'))->assertOk());
        $rankSmall = $this->countQueries(fn () => $this->actingInCompany($hrd, $this->companyA)->get(route('dss.rankings.index', ['period_id' => $period->id]))->assertOk());

        // Fase 2: tambah 10 data lagi -> jumlah query tidak boleh bertambah (O(1))
        $seedBatch(10, 10);
        $empLarge = $this->countQueries(fn () => $this->actingInCompany($hrd, $this->companyA)->get(route('employees.index'))->assertOk());
        $taskLarge = $this->countQueries(fn () => $this->actingInCompany($evaluator, $this->companyA)->get(route('tasks.index'))->assertOk());
        $assessLarge = $this->countQueries(fn () => $this->actingInCompany($hrd, $this->companyA)->get(route('assessments.index'))->assertOk());
        $rankLarge = $this->countQueries(fn () => $this->actingInCompany($hrd, $this->companyA)->get(route('dss.rankings.index', ['period_id' => $period->id]))->assertOk());

        $this->assertSame($empSmall, $empLarge, 'Jumlah query /employees bertambah saat data bertambah (indikasi N+1).');
        $this->assertSame($taskSmall, $taskLarge, 'Jumlah query /tasks bertambah saat data bertambah (indikasi N+1).');
        $this->assertSame($assessSmall, $assessLarge, 'Jumlah query /assessments bertambah saat data bertambah (indikasi N+1).');
        $this->assertSame($rankSmall, $rankLarge, 'Jumlah query /dss/rankings bertambah saat data bertambah (indikasi N+1).');
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $callback();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }
}
