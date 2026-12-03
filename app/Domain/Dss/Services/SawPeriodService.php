<?php

namespace App\Domain\Dss\Services;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentCalculationRun;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Assessment\Services\AssessmentStatusService;
use App\Domain\Dss\SawCalculator;
use App\Domain\Identity\Models\User;
use App\Domain\Reporting\Services\AuditLogger;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SawPeriodService
{
    public function __construct(
        private readonly SawCalculator $sawCalculator,
        private readonly AssessmentStatusService $statusService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Ambil employee_assessments dalam satu periode (status in_evaluation, serta calculated untuk hitung ulang),
     * jalankan SawCalculator, simpan normalized_score, final_contribution, final_score,
     * catat assessment_calculation_runs, dan ubah status menjadi calculated.
     *
     * @return array{
     *     run: AssessmentCalculationRun,
     *     saw_result: array<string, mixed>,
     *     updated_count: int
     * }
     */
    public function calculatePeriod(AssessmentPeriod $period, User $actor): array
    {
        if (! $actor->can('assessments.calculate')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk menjalankan perhitungan SAW.');
        }

        $period->loadMissing('template');

        if ($period->status === AssessmentPeriodStatus::Locked) {
            throw new DomainException('Periode penilaian sudah dikunci dan tidak dapat dihitung ulang.');
        }

        /** @var Collection<int, EmployeeAssessment> $assessments */
        $assessments = EmployeeAssessment::query()
            ->where('period_id', $period->id)
            ->with([
                'employee:id,name,employee_number,department_id,position_id',
                'details.indicator',
            ])
            ->orderBy('employee_id')
            ->get();

        $hasLocked = $assessments->contains(
            static fn (EmployeeAssessment $assessment): bool => $assessment->status === AssessmentStatus::Locked,
        );

        if ($hasLocked) {
            throw new DomainException('Data penilaian pada periode ini sudah ada yang dikunci dan tidak dapat dihitung ulang.');
        }

        $eligible = $assessments->filter(
            static fn (EmployeeAssessment $assessment): bool => in_array(
                $assessment->status,
                [AssessmentStatus::InEvaluation, AssessmentStatus::Calculated],
                true,
            ),
        )->values();

        if ($eligible->isEmpty()) {
            throw new DomainException('Tidak ada penilaian berstatus Dalam Evaluasi atau Terkalkulasi pada periode ini untuk dihitung.');
        }

        $employees = [];
        $indicatorsMap = [];
        $rawMatrix = [];

        foreach ($eligible as $assessment) {
            $empId = $assessment->employee_id;
            $employees[] = [
                'id' => $empId,
                'name' => $assessment->employee->name,
            ];

            foreach ($assessment->details as $detail) {
                $indicator = $detail->indicator;
                $indId = $detail->indicator_id;

                if (! isset($indicatorsMap[$indId])) {
                    $indicatorsMap[$indId] = [
                        'id' => $indId,
                        'name' => $indicator->name,
                        'criterion_type' => $indicator->criterion_type,
                        'weight' => (string) $detail->weight_snapshot,
                        'minimum_value' => $indicator->minimum_value !== null ? (string) $indicator->minimum_value : null,
                        'maximum_value' => $indicator->maximum_value !== null ? (string) $indicator->maximum_value : null,
                    ];
                }

                $rawMatrix[$empId][$indId] = $detail->raw_value !== null ? (string) $detail->raw_value : null;
            }
        }

        $sawResult = $this->sawCalculator->calculate(
            employees: $employees,
            indicators: array_values($indicatorsMap),
            rawMatrix: $rawMatrix,
        );

        return DB::transaction(function () use ($period, $eligible, $sawResult, $actor): array {
            foreach ($eligible as $assessment) {
                $empId = $assessment->employee_id;
                $empResult = $sawResult['results'][$empId];

                foreach ($assessment->details as $detail) {
                    $detailResult = $empResult['details'][$detail->indicator_id];

                    $detail->forceFill([
                        'normalized_score' => $detailResult['normalized_score'],
                        'final_contribution' => $detailResult['final_contribution'],
                    ])->save();
                }

                $assessment->forceFill([
                    'final_score' => $empResult['final_score'],
                ])->save();

                if ($assessment->status === AssessmentStatus::InEvaluation) {
                    $this->statusService->transition(
                        assessment: $assessment,
                        nextStatus: AssessmentStatus::Calculated,
                        actor: $actor,
                        reason: 'Perhitungan skor akhir metode SAW periode '.$period->period_name,
                    );
                }
            }

            $run = AssessmentCalculationRun::query()->create([
                'period_id' => $period->id,
                'assessment_id' => null,
                'triggered_by' => $actor->id,
                'formula_version' => 'saw-v1/template-v'.$period->template->version,
                'summary_inputs' => [
                    'template_id' => $period->template_id,
                    'template_name' => $period->template->name,
                    'template_version' => $period->template->version,
                    'employee_count' => $eligible->count(),
                    'normalization_parameters' => array_values($sawResult['normalization_parameters']),
                    'warnings' => $sawResult['warnings'],
                    'rankings' => array_map(
                        static fn (array $row): array => [
                            'employee_id' => $row['employee_id'],
                            'final_score' => $row['final_score'],
                            'rank' => $row['rank'],
                        ],
                        $sawResult['ranked'],
                    ),
                ],
                'run_at' => now('UTC'),
            ]);

            $this->auditLogger->record(
                action: 'dss.saw_calculated',
                auditable: $period,
                oldValues: null,
                newValues: [
                    'calculation_run_id' => $run->id,
                    'template_version' => $period->template->version,
                    'employees_calculated' => $eligible->count(),
                    'warnings' => $sawResult['warnings'],
                ],
                userId: $actor->id,
            );

            return [
                'run' => $run,
                'saw_result' => $sawResult,
                'updated_count' => $eligible->count(),
            ];
        });
    }

    /**
     * Ambil peringkat karyawan untuk satu periode dengan filter tampilan departemen dan jabatan.
     * Peringkat tetap dihitung terhadap seluruh peserta periode yang memiliki final_score.
     *
     * @return array{
     *     rows: list<array{assessment: EmployeeAssessment, rank: int}>,
     *     latest_run: AssessmentCalculationRun|null,
     *     warnings: list<string>
     * }
     */
    public function rankingsForPeriod(
        AssessmentPeriod $period,
        ?int $departmentId = null,
        ?int $positionId = null,
    ): array {
        $scored = EmployeeAssessment::query()
            ->where('period_id', $period->id)
            ->whereNotNull('final_score')
            ->with([
                'employee.department:id,name',
                'employee.position:id,name',
                'details.indicator.category:id,name',
            ])
            ->get()
            ->sort(function (EmployeeAssessment $a, EmployeeAssessment $b): int {
                $cmp = bccomp((string) $b->final_score, (string) $a->final_score, 4);

                return $cmp !== 0 ? $cmp : ($a->employee_id <=> $b->employee_id);
            })
            ->values();

        $rankedRows = [];
        $prevScore = null;
        $currentRank = 0;

        foreach ($scored as $index => $assessment) {
            $score = number_format((float) $assessment->final_score, 4, '.', '');
            if ($index === 0 || bccomp($score, (string) $prevScore, 4) !== 0) {
                $currentRank = $index + 1;
            }
            $prevScore = $score;

            if ($departmentId !== null && $departmentId > 0 && (int) $assessment->employee->department_id !== $departmentId) {
                continue;
            }

            if ($positionId !== null && $positionId > 0 && (int) $assessment->employee->position_id !== $positionId) {
                continue;
            }

            $rankedRows[] = [
                'assessment' => $assessment,
                'rank' => $currentRank,
            ];
        }

        $latestRun = AssessmentCalculationRun::query()
            ->where('period_id', $period->id)
            ->whereNull('assessment_id')
            ->with('actor:id,name')
            ->latest('run_at')
            ->latest('id')
            ->first();

        $warnings = is_array($latestRun?->summary_inputs['warnings'] ?? null)
            ? $latestRun->summary_inputs['warnings']
            : [];

        if ($warnings === [] && $scored->count() === 1) {
            $warnings[] = 'Kelompok penilaian hanya berisi 1 karyawan sehingga pembanding antar karyawan tidak bermakna.';
        }

        return [
            'rows' => $rankedRows,
            'latest_run' => $latestRun,
            'warnings' => $warnings,
        ];
    }
}
