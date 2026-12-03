<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Models\OvertimeApproval;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

class OvertimeService
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function submit(
        Employee $employee,
        string $startAt,
        string $endAt,
        User $actor,
    ): OvertimeRequest {
        $companyId = $this->companyContext->id();

        if ($companyId === null || (int) $employee->company_id !== $companyId) {
            throw new DomainException('Karyawan harus berasal dari perusahaan aktif.');
        }

        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $startUtc = CarbonImmutable::parse($startAt, $timezone)->setTimezone('UTC');
        $endUtc = CarbonImmutable::parse($endAt, $timezone)->setTimezone('UTC');

        if ($endUtc->lessThanOrEqualTo($startUtc)) {
            throw new DomainException('Waktu selesai lembur harus lebih lambat dari waktu mulai lembur.');
        }

        return DB::transaction(function () use ($employee, $startUtc, $endUtc, $actor): OvertimeRequest {
            $overtime = OvertimeRequest::query()->create([
                'employee_id' => $employee->id,
                'start_at' => $startUtc,
                'end_at' => $endUtc,
                'approved_minutes' => null,
                'status' => ApprovalStatus::Pending,
            ]);

            $this->auditLogger->record(
                action: 'overtime_request.submitted',
                auditable: $overtime,
                oldValues: null,
                newValues: [
                    'employee_id' => $employee->id,
                    'start_at' => $startUtc->toIso8601String(),
                    'end_at' => $endUtc->toIso8601String(),
                    'requested_minutes' => $overtime->requestedMinutes(),
                    'status' => ApprovalStatus::Pending->value,
                ],
                userId: $actor->id,
            );

            return $overtime;
        });
    }

    public function decide(
        OvertimeRequest $overtimeRequest,
        ApprovalStatus $decision,
        ?int $approvedMinutes,
        ?string $notes,
        User $actor,
    ): OvertimeRequest {
        if ($overtimeRequest->status !== ApprovalStatus::Pending) {
            throw new DomainException('Pengajuan lembur ini sudah diproses sebelumnya.');
        }

        if (! in_array($decision, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
            throw new DomainException('Keputusan lembur hanya boleh disetujui atau ditolak.');
        }

        $requestedMinutes = $overtimeRequest->requestedMinutes();

        if ($decision === ApprovalStatus::Approved) {
            if ($approvedMinutes === null || $approvedMinutes < 0) {
                throw new DomainException('Menit lembur yang disetujui wajib diisi dan tidak boleh negatif.');
            }

            if ($approvedMinutes > $requestedMinutes) {
                throw new DomainException("Menit lembur yang disetujui ({$approvedMinutes} menit) tidak boleh melebihi durasi pengajuan aktual ({$requestedMinutes} menit).");
            }
        } else {
            $approvedMinutes = null;
        }

        return DB::transaction(function () use ($overtimeRequest, $decision, $approvedMinutes, $notes, $actor, $requestedMinutes): OvertimeRequest {
            $oldValues = [
                'status' => $overtimeRequest->status->value,
                'approved_minutes' => $overtimeRequest->approved_minutes,
            ];

            $overtimeRequest->forceFill([
                'status' => $decision,
                'approved_minutes' => $approvedMinutes,
            ])->save();

            OvertimeApproval::query()->create([
                'overtime_request_id' => $overtimeRequest->id,
                'approver_id' => $actor->id,
                'decision' => $decision,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            $this->auditLogger->record(
                action: 'overtime_request.'.$decision->value,
                auditable: $overtimeRequest,
                oldValues: $oldValues,
                newValues: [
                    'status' => $decision->value,
                    'requested_minutes' => $requestedMinutes,
                    'approved_minutes' => $approvedMinutes,
                    'notes' => $notes,
                ],
                userId: $actor->id,
            );

            return $overtimeRequest->fresh(['employee', 'approvals.approver']);
        });
    }
}
