<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\AssessmentPeriodStatus;
use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentEvidence;
use App\Domain\Assessment\Models\AssessmentFeedback;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AssessmentCollaborationService
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function storeEvidence(
        EmployeeAssessment $assessment,
        UploadedFile $file,
        ?string $description,
        User $actor,
    ): AssessmentEvidence {
        $assessment->loadMissing('period');

        if (($assessment->status === AssessmentStatus::Locked || $assessment->period->status === AssessmentPeriodStatus::Locked)
            && ! $actor->can('assessments.override_locked')) {
            throw new AuthorizationException('Penilaian sudah dikunci sehingga bukti baru tidak dapat diunggah.');
        }

        $companyId = (int) $this->companyContext->id();
        $path = $file->store("assessment-evidences/{$companyId}/{$assessment->id}", 'local');

        return DB::transaction(function () use ($assessment, $file, $path, $description, $actor): AssessmentEvidence {
            $evidence = AssessmentEvidence::query()->create([
                'assessment_id' => $assessment->id,
                'uploaded_by' => $actor->id,
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
            ]);

            $this->auditLogger->record(
                action: 'assessment_evidence.uploaded',
                auditable: $evidence,
                oldValues: null,
                newValues: [
                    'assessment_id' => $assessment->id,
                    'original_name' => $evidence->original_name,
                ],
                userId: $actor->id,
            );

            return $evidence;
        });
    }

    public function deleteEvidence(AssessmentEvidence $evidence, User $actor): void
    {
        $evidence->loadMissing('assessment.period');
        $assessment = $evidence->assessment;

        if (($assessment->status === AssessmentStatus::Locked || $assessment->period->status === AssessmentPeriodStatus::Locked)
            && ! $actor->can('assessments.override_locked')) {
            throw new AuthorizationException('Bukti penilaian yang sudah dikunci tidak dapat dihapus.');
        }

        $path = $evidence->file_path;
        $snapshot = [
            'assessment_id' => $evidence->assessment_id,
            'original_name' => $evidence->original_name,
        ];

        $evidence->delete();

        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        $this->auditLogger->record(
            action: 'assessment_evidence.deleted',
            auditable: $evidence,
            oldValues: $snapshot,
            newValues: null,
            userId: $actor->id,
        );
    }

    public function submitFeedback(
        EmployeeAssessment $assessment,
        string $feedbackText,
        User $actor,
    ): AssessmentFeedback {
        $actorEmployee = $actor->employeeInActiveCompany();

        if ($actorEmployee === null || (int) $assessment->employee_id !== (int) $actorEmployee->id) {
            throw new AuthorizationException('Umpan balik hanya dapat ditulis oleh karyawan yang dinilai.');
        }

        $assessment->loadMissing('period');

        if ($assessment->status === AssessmentStatus::Locked || $assessment->period->status === AssessmentPeriodStatus::Locked) {
            throw new AuthorizationException('Penilaian sudah dikunci dan tidak lagi menerima umpan balik.');
        }

        if (! $assessment->status->allowsFeedback()) {
            throw new DomainException('Umpan balik hanya boleh ditulis setelah status penilaian mencapai Terkalkulasi.');
        }

        $trimmed = trim($feedbackText);
        if ($trimmed === '') {
            throw new DomainException('Isi umpan balik tidak boleh kosong.');
        }

        return DB::transaction(function () use ($assessment, $actorEmployee, $trimmed, $actor): AssessmentFeedback {
            $feedback = AssessmentFeedback::query()->create([
                'assessment_id' => $assessment->id,
                'employee_id' => $actorEmployee->id,
                'submitted_by' => $actor->id,
                'feedback' => $trimmed,
            ]);

            $this->auditLogger->record(
                action: 'assessment_feedback.submitted',
                auditable: $feedback,
                oldValues: null,
                newValues: [
                    'assessment_id' => $assessment->id,
                    'employee_id' => $actorEmployee->id,
                ],
                userId: $actor->id,
            );

            return $feedback;
        });
    }
}
