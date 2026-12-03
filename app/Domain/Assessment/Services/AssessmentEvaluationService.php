<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Calculators\IndicatorCalculatorRegistry;
use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\IndicatorSourceType;
use App\Domain\Assessment\Models\AssessmentCalculationRun;
use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentEvaluation;
use App\Domain\Assessment\Models\AssessmentIndicatorValue;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use App\Domain\Reporting\Services\AuditLogger;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AssessmentEvaluationService
{
    public function __construct(
        private readonly IndicatorCalculatorRegistry $calculatorRegistry,
        private readonly AssessmentStatusService $statusService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Hitung seluruh indikator automatic dan hybrid untuk satu penilaian menggunakan IndicatorCalculatorRegistry.
     */
    public function calculateAutomatic(
        EmployeeAssessment $assessment,
        User $actor,
        ?string $overrideReason = null,
    ): AssessmentCalculationRun {
        $assessment->loadMissing([
            'employee',
            'period.template',
            'details.indicator.formulaConfig',
        ]);

        $isOverride = $this->assertCanMutate($assessment, $actor, $overrideReason);
        $this->assertCanEvaluateActor($assessment, $actor);

        return DB::transaction(function () use ($assessment, $actor, $isOverride, $overrideReason): AssessmentCalculationRun {
            if ($assessment->status === AssessmentStatus::Draft) {
                $assessment = $this->statusService->ensureInEvaluationIfDraft($assessment, $actor);
                $assessment->load(['employee', 'period.template', 'details.indicator.formulaConfig']);
            }

            $summaryInputs = [];
            $template = $assessment->period->template;

            foreach ($assessment->details as $detail) {
                $indicator = $detail->indicator;
                $sourceType = $indicator->source_type;

                if (! in_array($sourceType, [IndicatorSourceType::Automatic, IndicatorSourceType::Hybrid], true)) {
                    continue;
                }

                $calculatorKey = $indicator->formulaConfig?->calculator_key ?? $indicator->calculation_type;

                if ($calculatorKey === null || ! $this->calculatorRegistry->has($calculatorKey)) {
                    throw new DomainException("Indikator \"{$indicator->name}\" tidak memiliki konfigurasi kalkulator otomatis yang valid.");
                }

                $calculatedValue = $this->calculatorRegistry->calculate(
                    key: $calculatorKey,
                    employee: $assessment->employee,
                    period: $assessment->period,
                );

                $updates = ['system_value' => $calculatedValue];

                if ($sourceType === IndicatorSourceType::Automatic) {
                    $updates['raw_value'] = $calculatedValue;
                } elseif ($detail->raw_value === null) {
                    // Untuk hybrid, sistem mengisi nilai saran awal jika evaluator belum mengisi override
                    $updates['raw_value'] = $calculatedValue;
                }

                $detail->forceFill($updates)->save();

                $summaryInputs[] = [
                    'detail_id' => $detail->id,
                    'indicator_id' => $indicator->id,
                    'indicator_name' => $indicator->name,
                    'source_type' => $sourceType->value,
                    'calculator_key' => $calculatorKey,
                    'system_value' => $calculatedValue,
                    'raw_value' => (string) $detail->fresh()->raw_value,
                ];
            }

            $run = AssessmentCalculationRun::query()->create([
                'period_id' => $assessment->period_id,
                'assessment_id' => $assessment->id,
                'triggered_by' => $actor->id,
                'formula_version' => 'calculator-registry-v1/template-v'.$template->version,
                'summary_inputs' => [
                    'employee_id' => $assessment->employee_id,
                    'period_start' => $assessment->period->start_date->toDateString(),
                    'period_end' => $assessment->period->end_date->toDateString(),
                    'indicators' => $summaryInputs,
                ],
                'run_at' => now('UTC'),
            ]);

            $this->auditLogger->record(
                action: $isOverride ? 'assessment.locked_override_calculation' : 'assessment.automatic_calculated',
                auditable: $assessment,
                oldValues: null,
                newValues: array_filter([
                    'calculation_run_id' => $run->id,
                    'indicators_count' => count($summaryInputs),
                    'override_reason' => $isOverride ? trim((string) $overrideReason) : null,
                ], static fn ($v): bool => $v !== null),
                userId: $actor->id,
            );

            return $run;
        });
    }

    /**
     * Simpan penilaian evaluator untuk indikator manual dan hybrid.
     *
     * @param  array<int|string, array{indicator_value_id?: int|string|null, score_value?: float|int|string|null, comment?: string|null, override_reason?: string|null}>  $entries
     */
    public function saveEvaluations(
        EmployeeAssessment $assessment,
        array $entries,
        User $actor,
        ?string $lockedOverrideReason = null,
    ): EmployeeAssessment {
        $assessment->loadMissing([
            'employee',
            'period',
            'details.indicator.scaleValues',
        ]);

        $isLockedOverride = $this->assertCanMutate($assessment, $actor, $lockedOverrideReason);
        $this->assertCanEvaluateActor($assessment, $actor);

        return DB::transaction(function () use ($assessment, $entries, $actor, $isLockedOverride, $lockedOverrideReason): EmployeeAssessment {
            if ($assessment->status === AssessmentStatus::Draft) {
                $assessment = $this->statusService->ensureInEvaluationIfDraft($assessment, $actor);
                $assessment->load(['details.indicator.scaleValues']);
            }

            /** @var array<int, AssessmentDetail> $detailsById */
            $detailsById = $assessment->details->keyBy('id')->all();
            $auditChanges = [];

            foreach ($entries as $rawDetailId => $entry) {
                $detailId = (int) $rawDetailId;

                if (! isset($detailsById[$detailId])) {
                    throw new DomainException('Detail indikator penilaian tidak ditemukan pada penilaian ini.');
                }

                $detail = $detailsById[$detailId];
                $indicator = $detail->indicator;

                if ($indicator->source_type === IndicatorSourceType::Automatic) {
                    continue;
                }

                $oldRaw = $detail->raw_value !== null ? (string) $detail->raw_value : null;
                $comment = isset($entry['comment']) && trim((string) $entry['comment']) !== ''
                    ? trim((string) $entry['comment'])
                    : null;
                $overrideReason = isset($entry['override_reason']) && trim((string) $entry['override_reason']) !== ''
                    ? trim((string) $entry['override_reason'])
                    : null;

                $indicatorValueId = null;

                if ($indicator->source_type === IndicatorSourceType::Manual) {
                    $rawValueId = $entry['indicator_value_id'] ?? null;

                    if ($rawValueId === null || $rawValueId === '') {
                        throw new DomainException("Pilihan skala wajib dipilih untuk indikator manual \"{$indicator->name}\".");
                    }

                    /** @var AssessmentIndicatorValue|null $scaleValue */
                    $scaleValue = $indicator->scaleValues->firstWhere('id', (int) $rawValueId);
                    if ($scaleValue === null) {
                        throw new DomainException("Pilihan skala nilai tidak valid untuk indikator \"{$indicator->name}\".");
                    }

                    $indicatorValueId = $scaleValue->id;
                    $scoreValue = number_format((float) $scaleValue->score_value, 4, '.', '');
                } else {
                    // Hybrid indicator: evaluator boleh menimpa dalam rentang min-max dengan alasan wajib
                    $rawScore = $entry['score_value'] ?? null;

                    if ($rawScore === null || $rawScore === '' || ! is_numeric($rawScore)) {
                        throw new DomainException("Nilai wajib diisi untuk indikator hibrida \"{$indicator->name}\".");
                    }

                    $scoreValue = number_format((float) $rawScore, 4, '.', '');

                    if ($indicator->minimum_value !== null && bccomp($scoreValue, (string) $indicator->minimum_value, 4) < 0) {
                        throw new DomainException("Nilai indikator \"{$indicator->name}\" tidak boleh kurang dari batas minimum ({$indicator->minimum_value}).");
                    }

                    if ($indicator->maximum_value !== null && bccomp($scoreValue, (string) $indicator->maximum_value, 4) > 0) {
                        throw new DomainException("Nilai indikator \"{$indicator->name}\" tidak boleh melebihi batas maksimum ({$indicator->maximum_value}).");
                    }

                    $systemSuggested = $detail->system_value !== null
                        ? number_format((float) $detail->system_value, 4, '.', '')
                        : null;

                    if ($systemSuggested !== null && bccomp($scoreValue, $systemSuggested, 4) !== 0 && $overrideReason === null) {
                        throw new DomainException("Menimpa nilai saran sistem pada indikator hibrida \"{$indicator->name}\" wajib menyertakan alasan.");
                    }
                }

                AssessmentEvaluation::query()->create([
                    'assessment_id' => $assessment->id,
                    'detail_id' => $detail->id,
                    'evaluator_id' => $actor->id,
                    'indicator_value_id' => $indicatorValueId,
                    'score_value' => $scoreValue,
                    'system_suggested_value' => $detail->system_value,
                    'comment' => $comment,
                    'override_reason' => $overrideReason,
                    'evaluated_at' => now('UTC'),
                ]);

                $detail->forceFill(['raw_value' => $scoreValue])->save();

                $auditChanges[] = [
                    'detail_id' => $detail->id,
                    'indicator' => $indicator->name,
                    'old_raw_value' => $oldRaw,
                    'new_raw_value' => $scoreValue,
                    'system_value' => $detail->system_value !== null ? (string) $detail->system_value : null,
                    'override_reason' => $overrideReason,
                ];
            }

            $this->auditLogger->record(
                action: $isLockedOverride ? 'assessment.locked_override_evaluation' : 'assessment.evaluated',
                auditable: $assessment,
                oldValues: null,
                newValues: array_filter([
                    'changes' => $auditChanges,
                    'override_reason' => $isLockedOverride ? trim((string) $lockedOverrideReason) : null,
                ], static fn ($v): bool => $v !== null),
                userId: $actor->id,
            );

            return $assessment->fresh(['details.indicator', 'evaluations.evaluator']);
        });
    }

    public function assertCanEvaluateActor(EmployeeAssessment $assessment, User $actor): void
    {
        $actorEmployee = $actor->employeeInActiveCompany();

        if ($actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id) {
            throw new AuthorizationException('Evaluator tidak diperbolehkan menilai dirinya sendiri.');
        }

        if ($actor->can('assessments.evaluate')) {
            return;
        }

        $isSupervisor = $actorEmployee !== null && $assessment->employee->wasSupervisedByDuring(
            supervisorId: $actorEmployee->id,
            startDate: $assessment->period->start_date,
            endDate: $assessment->period->end_date,
        );

        if (! $isSupervisor) {
            throw new AuthorizationException('Hanya atasan langsung pada periode terkait atau pemegang izin evaluasi yang dapat menilai.');
        }
    }

    /**
     * @throws AuthorizationException|DomainException
     */
    public function assertCanMutate(EmployeeAssessment $assessment, User $actor, ?string $lockedOverrideReason = null): bool
    {
        $assessment->loadMissing('period');
        $isLocked = $assessment->status === AssessmentStatus::Locked
            || $assessment->period->status === AssessmentPeriodStatus::Locked;

        if ($isLocked) {
            if (! $actor->can('assessments.override_locked')) {
                throw new AuthorizationException('Data penilaian sudah dikunci dan tidak dapat diubah tanpa permission khusus.');
            }

            if ($lockedOverrideReason === null || trim($lockedOverrideReason) === '') {
                throw new DomainException('Alasan override wajib diisi saat mengubah data penilaian yang sudah dikunci.');
            }

            return true;
        }

        if (! $assessment->status->isEditableEvaluation()) {
            throw new DomainException("Penilaian berstatus \"{$assessment->status->label()}\" tidak dapat diubah nilainya.");
        }

        return false;
    }
}
