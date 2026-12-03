<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\AssessmentApprovalDecision;
use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentApproval;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use App\Domain\Reporting\Services\AuditLogger;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AssessmentApprovalService
{
    public function __construct(
        private readonly AssessmentStatusService $statusService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function decide(
        EmployeeAssessment $assessment,
        AssessmentApprovalDecision $decision,
        ?string $notes,
        User $actor,
    ): EmployeeAssessment {
        $assessment->loadMissing('period');

        if ($assessment->status === AssessmentStatus::Locked || $assessment->period->status === AssessmentPeriodStatus::Locked) {
            throw new AuthorizationException('Penilaian sudah dikunci dan tidak dapat diproses approval.');
        }

        if (! $actor->can('assessments.approve')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk menyetujui atau menolak penilaian.');
        }

        $actorEmployee = $actor->employeeInActiveCompany();
        if ($actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id) {
            throw new AuthorizationException('Anda tidak boleh melakukan approval atas penilaian diri sendiri.');
        }

        if ($assessment->evaluations()->where('evaluator_id', $actor->id)->exists()) {
            throw new AuthorizationException('Approver tidak boleh sama dengan evaluator yang menilai karyawan ini.');
        }

        if ($assessment->status !== AssessmentStatus::InApproval) {
            throw new DomainException('Hanya penilaian berstatus Menunggu Approval yang dapat diputuskan.');
        }

        $trimmedNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        if ($decision === AssessmentApprovalDecision::Rejected && $trimmedNotes === null) {
            throw new DomainException('Catatan penolakan wajib diisi saat mengembalikan penilaian ke tahap evaluasi.');
        }

        return DB::transaction(function () use ($assessment, $decision, $trimmedNotes, $actor): EmployeeAssessment {
            $approval = AssessmentApproval::query()->create([
                'assessment_id' => $assessment->id,
                'approver_id' => $actor->id,
                'decision' => $decision,
                'notes' => $trimmedNotes,
            ]);

            $nextStatus = $decision === AssessmentApprovalDecision::Approved
                ? AssessmentStatus::Approved
                : AssessmentStatus::InEvaluation;

            $updated = $this->statusService->transition(
                assessment: $assessment,
                nextStatus: $nextStatus,
                actor: $actor,
                reason: $trimmedNotes,
            );

            $this->auditLogger->record(
                action: 'assessment.'.$decision->value,
                auditable: $updated,
                oldValues: ['status' => AssessmentStatus::InApproval->value],
                newValues: [
                    'approval_id' => $approval->id,
                    'decision' => $decision->value,
                    'status' => $nextStatus->value,
                    'notes' => $trimmedNotes,
                ],
                userId: $actor->id,
            );

            return $updated->fresh(['approvals.approver']);
        });
    }
}
