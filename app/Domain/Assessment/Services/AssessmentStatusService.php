<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentDetail;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use App\Domain\Reporting\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class AssessmentStatusService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function transition(
        EmployeeAssessment $assessment,
        AssessmentStatus $nextStatus,
        User $actor,
        ?string $reason = null,
    ): EmployeeAssessment {
        $currentStatus = $assessment->status;

        if (! $currentStatus->canTransitionTo($nextStatus)) {
            throw new DomainException("Transisi status penilaian dari \"{$currentStatus->label()}\" ke \"{$nextStatus->label()}\" tidak diizinkan.");
        }

        if ($nextStatus === AssessmentStatus::Calculated) {
            $missingCount = $assessment->details()->whereNull('raw_value')->count();
            if ($missingCount > 0) {
                throw new DomainException("Masih terdapat {$missingCount} indikator yang belum terisi nilainya sebelum difinalisasi menjadi Terkalkulasi.");
            }
        }

        return DB::transaction(function () use ($assessment, $currentStatus, $nextStatus, $actor, $reason): EmployeeAssessment {
            $assessment->forceFill([
                'status' => $nextStatus,
            ])->save();

            $this->auditLogger->record(
                action: 'assessment.status_changed',
                auditable: $assessment,
                oldValues: ['status' => $currentStatus->value],
                newValues: array_filter([
                    'status' => $nextStatus->value,
                    'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                ], static fn ($v): bool => $v !== null),
                userId: $actor->id,
            );

            return $assessment->fresh();
        });
    }

    public function ensureInEvaluationIfDraft(EmployeeAssessment $assessment, User $actor): EmployeeAssessment
    {
        if ($assessment->status === AssessmentStatus::Draft) {
            return $this->transition($assessment, AssessmentStatus::InEvaluation, $actor, 'Mulai pengisian evaluasi');
        }

        return $assessment;
    }

    public function hasAllDetailsFilled(EmployeeAssessment $assessment): bool
    {
        $details = $assessment->relationLoaded('details') ? $assessment->details : $assessment->details()->get(['id', 'raw_value']);

        return $details->isNotEmpty()
            && $details->every(static fn (AssessmentDetail $detail): bool => $detail->raw_value !== null);
    }
}
