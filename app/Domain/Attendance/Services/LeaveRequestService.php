<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Contracts\LockedPeriodChecker;
use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Enums\LeaveType;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class LeaveRequestService
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly AttendanceService $attendanceService,
        private readonly LockedPeriodChecker $lockedPeriodChecker,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function submit(
        Employee $employee,
        string $startDate,
        string $endDate,
        LeaveType $leaveType,
        User $actor,
    ): LeaveRequest {
        $companyId = $this->companyContext->id();

        if ($companyId === null || (int) $employee->company_id !== $companyId) {
            throw new DomainException('Karyawan harus berasal dari perusahaan aktif.');
        }

        if ($endDate < $startDate) {
            throw new DomainException('Tanggal selesai tidak boleh lebih awal dari tanggal mulai.');
        }

        $hasOverlap = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('approval_status', [ApprovalStatus::Pending->value, ApprovalStatus::Approved->value])
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->exists();

        if ($hasOverlap) {
            throw new DomainException('Tanggal pengajuan bertumpuk dengan pengajuan cuti/izin yang masih menunggu atau sudah disetujui.');
        }

        return DB::transaction(function () use ($employee, $startDate, $endDate, $leaveType, $actor): LeaveRequest {
            $leaveRequest = LeaveRequest::query()->create([
                'employee_id' => $employee->id,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'leave_type' => $leaveType,
                'approval_status' => ApprovalStatus::Pending,
            ]);

            $this->auditLogger->record(
                action: 'leave_request.submitted',
                auditable: $leaveRequest,
                oldValues: null,
                newValues: [
                    'employee_id' => $employee->id,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'leave_type' => $leaveType->value,
                    'approval_status' => ApprovalStatus::Pending->value,
                ],
                userId: $actor->id,
            );

            return $leaveRequest;
        });
    }

    /**
     * @throws AuthorizationException|DomainException
     */
    public function decide(
        LeaveRequest $leaveRequest,
        ApprovalStatus $decision,
        User $actor,
    ): LeaveRequest {
        if ($leaveRequest->approval_status !== ApprovalStatus::Pending) {
            throw new DomainException('Pengajuan cuti/izin ini sudah diproses sebelumnya.');
        }

        if (! in_array($decision, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
            throw new DomainException('Keputusan persetujuan hanya boleh disetujui atau ditolak.');
        }

        $companyId = $this->companyContext->id();
        if ($companyId === null || (int) $leaveRequest->company_id !== $companyId) {
            throw new DomainException('Pengajuan cuti tidak berada pada perusahaan aktif.');
        }

        $period = CarbonPeriod::create($leaveRequest->start_date, $leaveRequest->end_date);

        if ($decision === ApprovalStatus::Approved) {
            foreach ($period as $date) {
                $dateString = $date->toDateString();
                if ($this->lockedPeriodChecker->isDateLocked($companyId, $dateString) && ! $actor->can('attendance.override_locked')) {
                    throw new AuthorizationException('Rentang tanggal cuti mencakup periode penilaian yang sudah dikunci.');
                }
            }
        }

        return DB::transaction(function () use ($leaveRequest, $decision, $actor, $period): LeaveRequest {
            $oldStatus = $leaveRequest->approval_status->value;

            $leaveRequest->forceFill([
                'approval_status' => $decision,
            ])->save();

            if ($decision === ApprovalStatus::Approved) {
                $leaveRequest->loadMissing('employee');
                $targetStatus = $leaveRequest->leave_type->attendanceStatus();

                foreach ($period as $date) {
                    $this->attendanceService->record(
                        employee: $leaveRequest->employee,
                        attendanceDate: CarbonImmutable::instance($date),
                        requestedStatus: $targetStatus,
                        checkIn: null,
                        checkOut: null,
                        notes: 'Sinkronisasi '.$leaveRequest->leave_type->label().' (#'.$leaveRequest->id.')',
                        reason: 'Persetujuan '.$leaveRequest->leave_type->label().' #'.$leaveRequest->id,
                        actor: $actor,
                    );
                }
            }

            $this->auditLogger->record(
                action: 'leave_request.'.$decision->value,
                auditable: $leaveRequest,
                oldValues: ['approval_status' => $oldStatus],
                newValues: ['approval_status' => $decision->value],
                userId: $actor->id,
            );

            return $leaveRequest->fresh('employee');
        });
    }
}
