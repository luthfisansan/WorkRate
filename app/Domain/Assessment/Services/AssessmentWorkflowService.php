<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Enums\TemplateStatus;
use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentScoreSnapshot;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Reporting\Services\AuditLogger;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AssessmentWorkflowService
{
    public function __construct(
        private readonly AssessmentStatusService $statusService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Aksi "Buka Periode": membuat employee_assessments untuk semua karyawan aktif
     * berjabatan sesuai template dan menyalin indikator ke assessment_details dengan weight_snapshot.
     */
    public function openPeriod(AssessmentPeriod $period, User $actor): int
    {
        if ($period->status === AssessmentPeriodStatus::Locked && ! $actor->can('assessments.override_locked')) {
            throw new AuthorizationException('Periode penilaian sudah dikunci dan tidak dapat dibuka kembali.');
        }

        $period->loadMissing('template.categories.indicators');
        $template = $period->template;

        if ($template->status !== TemplateStatus::Active) {
            throw new DomainException('Hanya periode dengan template aktif yang dapat dibuka untuk evaluasi.');
        }

        return DB::transaction(function () use ($period, $template, $actor): int {
            $oldStatus = $period->status->value;

            if ($period->status === AssessmentPeriodStatus::Draft) {
                $period->update(['status' => AssessmentPeriodStatus::Open]);
            }

            $employees = Employee::query()
                ->where('position_id', $template->position_id)
                ->where('employment_status', Employee::STATUS_ACTIVE)
                ->orderBy('id')
                ->get();

            $createdCount = 0;

            foreach ($employees as $employee) {
                $existing = EmployeeAssessment::query()
                    ->where('employee_id', $employee->id)
                    ->where('period_id', $period->id)
                    ->exists();

                if ($existing) {
                    continue;
                }

                $assessment = EmployeeAssessment::query()->create([
                    'employee_id' => $employee->id,
                    'period_id' => $period->id,
                    'final_score' => null,
                    'status' => AssessmentStatus::Draft,
                ]);

                foreach ($template->categories as $category) {
                    foreach ($category->indicators as $indicator) {
                        AssessmentDetail::query()->create([
                            'assessment_id' => $assessment->id,
                            'indicator_id' => $indicator->id,
                            'raw_value' => null,
                            'system_value' => null,
                            'normalized_score' => null,
                            'weight_snapshot' => $indicator->finalWeight($category->weight),
                            'final_contribution' => null,
                        ]);
                    }
                }

                $createdCount++;
            }

            $this->auditLogger->record(
                action: 'assessment_period.opened',
                auditable: $period,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => $period->fresh()->status->value,
                    'assessments_created' => $createdCount,
                ],
                userId: $actor->id,
            );

            return $createdCount;
        });
    }

    /**
     * Kunci penilaian berstatus approved -> locked dan simpan snapshot lengkap ke assessment_score_snapshots.
     */
    public function lockAssessment(EmployeeAssessment $assessment, User $actor): EmployeeAssessment
    {
        if (! $actor->can('assessments.lock')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengunci penilaian.');
        }

        if ($assessment->status !== AssessmentStatus::Approved) {
            throw new DomainException('Hanya penilaian berstatus Disetujui yang dapat dikunci.');
        }

        $assessment->load([
            'employee.department:id,name,code',
            'employee.position:id,name,code',
            'period.template:id,name,version,position_id',
            'details.indicator.category:id,name,weight',
            'evaluations.evaluator:id,name',
            'feedbacks.submitter:id,name',
            'approvals.approver:id,name',
        ]);

        return DB::transaction(function () use ($assessment, $actor): EmployeeAssessment {
            $lockedAt = now('UTC');

            $snapshotData = [
                'assessment_id' => $assessment->id,
                'employee' => [
                    'id' => $assessment->employee->id,
                    'name' => $assessment->employee->name,
                    'employee_number' => $assessment->employee->employee_number,
                    'department' => $assessment->employee->department?->name,
                    'position' => $assessment->employee->position?->name,
                ],
                'period' => [
                    'id' => $assessment->period->id,
                    'period_name' => $assessment->period->period_name,
                    'start_date' => $assessment->period->start_date->toDateString(),
                    'end_date' => $assessment->period->end_date->toDateString(),
                    'template_id' => $assessment->period->template->id,
                    'template_name' => $assessment->period->template->name,
                    'template_version' => $assessment->period->template->version,
                ],
                'status' => AssessmentStatus::Locked->value,
                'final_score' => $assessment->final_score !== null ? (string) $assessment->final_score : null,
                'details' => $assessment->details->map(static fn (AssessmentDetail $detail): array => [
                    'detail_id' => $detail->id,
                    'indicator_id' => $detail->indicator_id,
                    'indicator_name' => $detail->indicator->name,
                    'category_name' => $detail->indicator->category?->name,
                    'source_type' => $detail->indicator->source_type->value,
                    'criterion_type' => $detail->indicator->criterion_type->value,
                    'weight_snapshot' => (string) $detail->weight_snapshot,
                    'system_value' => $detail->system_value !== null ? (string) $detail->system_value : null,
                    'raw_value' => $detail->raw_value !== null ? (string) $detail->raw_value : null,
                    'normalized_score' => $detail->normalized_score !== null ? (string) $detail->normalized_score : null,
                    'final_contribution' => $detail->final_contribution !== null ? (string) $detail->final_contribution : null,
                ])->values()->all(),
                'evaluations' => $assessment->evaluations->map(static fn ($eval): array => [
                    'detail_id' => $eval->detail_id,
                    'evaluator_id' => $eval->evaluator_id,
                    'evaluator_name' => $eval->evaluator?->name,
                    'score_value' => (string) $eval->score_value,
                    'system_suggested_value' => $eval->system_suggested_value !== null ? (string) $eval->system_suggested_value : null,
                    'override_reason' => $eval->override_reason,
                    'comment' => $eval->comment,
                    'evaluated_at' => $eval->evaluated_at?->toIso8601String(),
                ])->values()->all(),
                'approvals' => $assessment->approvals->map(static fn ($app): array => [
                    'approver_id' => $app->approver_id,
                    'approver_name' => $app->approver?->name,
                    'decision' => $app->decision->value,
                    'notes' => $app->notes,
                    'created_at' => $app->created_at?->toIso8601String(),
                ])->values()->all(),
                'feedbacks' => $assessment->feedbacks->map(static fn ($fb): array => [
                    'employee_id' => $fb->employee_id,
                    'feedback' => $fb->feedback,
                    'created_at' => $fb->created_at?->toIso8601String(),
                ])->values()->all(),
            ];

            AssessmentScoreSnapshot::query()->create([
                'assessment_id' => $assessment->id,
                'snapshot_data' => $snapshotData,
                'locked_by' => $actor->id,
                'locked_at' => $lockedAt,
            ]);

            $locked = $this->statusService->transition(
                assessment: $assessment,
                nextStatus: AssessmentStatus::Locked,
                actor: $actor,
                reason: 'Penguncian hasil penilaian & pembuatan snapshot',
            );

            $this->auditLogger->record(
                action: 'assessment.locked',
                auditable: $locked,
                oldValues: ['status' => AssessmentStatus::Approved->value],
                newValues: [
                    'status' => AssessmentStatus::Locked->value,
                    'locked_at' => $lockedAt->toIso8601String(),
                ],
                userId: $actor->id,
            );

            return $locked;
        });
    }
}
