<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Contracts\LockedPeriodChecker;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\AttendanceAudit;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly LockedPeriodChecker $lockedPeriodChecker,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Catat atau koreksi absensi satu karyawan pada tanggal tertentu.
     *
     * @throws AuthorizationException|DomainException
     */
    public function record(
        Employee $employee,
        CarbonInterface|string $attendanceDate,
        AttendanceStatus|string|null $requestedStatus,
        CarbonInterface|string|null $checkIn,
        CarbonInterface|string|null $checkOut,
        ?string $notes,
        ?string $reason,
        User $actor,
    ): Attendance {
        $companyId = $this->companyContext->id();

        if ($companyId === null || (int) $employee->company_id !== $companyId) {
            throw new DomainException('Karyawan harus berasal dari perusahaan aktif.');
        }

        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $dateString = $attendanceDate instanceof CarbonInterface
            ? $attendanceDate->setTimezone($timezone)->toDateString()
            : CarbonImmutable::parse($attendanceDate, $timezone)->toDateString();

        $isLocked = $this->lockedPeriodChecker->isDateLocked($companyId, $dateString);

        if ($isLocked && ! $actor->can('attendance.override_locked')) {
            $periodName = $this->lockedPeriodChecker->lockedPeriodName($companyId, $dateString);
            $suffix = $periodName !== null ? " ({$periodName})" : '';

            throw new AuthorizationException("Absensi pada tanggal ini masuk periode penilaian terkunci{$suffix} dan membutuhkan izin khusus.");
        }

        $checkInLocal = $this->parseDateTime($checkIn, $timezone);
        $checkOutLocal = $this->parseDateTime($checkOut, $timezone);

        $schedule = $employee->scheduleAt($dateString);
        $this->assertValidTimeWindow($dateString, $checkInLocal, $checkOutLocal, $schedule);

        $resolvedStatus = $this->resolveStatus(
            requestedStatus: $requestedStatus,
            dateString: $dateString,
            checkInLocal: $checkInLocal,
            schedule: $schedule,
            timezone: $timezone,
        );

        // Status non-hadir tidak menyimpan jam check-in/check-out
        if (! $resolvedStatus->usesCheckTimes()) {
            $checkInLocal = null;
            $checkOutLocal = null;
        }

        $checkInUtc = $checkInLocal?->setTimezone('UTC');
        $checkOutUtc = $checkOutLocal?->setTimezone('UTC');
        $trimmedReason = $reason !== null ? trim($reason) : '';
        $trimmedNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        return DB::transaction(function () use (
            $employee,
            $dateString,
            $resolvedStatus,
            $checkInUtc,
            $checkOutUtc,
            $trimmedNotes,
            $trimmedReason,
            $actor,
            $isLocked,
        ): Attendance {
            $existing = Attendance::query()
                ->where('employee_id', $employee->id)
                ->whereDate('attendance_date', $dateString)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($trimmedReason === '') {
                    throw new DomainException('Alasan perubahan wajib diisi saat mengoreksi absensi yang sudah ada.');
                }

                $oldValues = $this->snapshot($existing);

                $existing->forceFill([
                    'check_in' => $checkInUtc,
                    'check_out' => $checkOutUtc,
                    'status' => $resolvedStatus,
                    'recorded_by' => $actor->id,
                    'notes' => $trimmedNotes,
                ])->save();

                $newValues = $this->snapshot($existing->fresh());

                AttendanceAudit::query()->create([
                    'attendance_id' => $existing->id,
                    'changed_by' => $actor->id,
                    'old_values' => $oldValues,
                    'new_values' => $newValues,
                    'reason' => $trimmedReason,
                    'changed_at' => now('UTC'),
                ]);

                $this->auditLogger->record(
                    action: $isLocked ? 'attendance.locked_period_override' : 'attendance.updated',
                    auditable: $existing,
                    oldValues: $oldValues,
                    newValues: array_merge($newValues, ['reason' => $trimmedReason]),
                    userId: $actor->id,
                );

                return $existing->fresh();
            }

            if ($isLocked && $trimmedReason === '') {
                throw new DomainException('Alasan perubahan wajib diisi saat mencatat absensi pada periode terkunci.');
            }

            $attendance = Attendance::query()->create([
                'employee_id' => $employee->id,
                'attendance_date' => $dateString,
                'check_in' => $checkInUtc,
                'check_out' => $checkOutUtc,
                'status' => $resolvedStatus,
                'recorded_by' => $actor->id,
                'notes' => $trimmedNotes,
            ]);

            $newValues = $this->snapshot($attendance);

            if ($isLocked) {
                AttendanceAudit::query()->create([
                    'attendance_id' => $attendance->id,
                    'changed_by' => $actor->id,
                    'old_values' => [],
                    'new_values' => $newValues,
                    'reason' => $trimmedReason,
                    'changed_at' => now('UTC'),
                ]);
            }

            $this->auditLogger->record(
                action: $isLocked ? 'attendance.locked_period_override' : 'attendance.recorded',
                auditable: $attendance,
                oldValues: null,
                newValues: $trimmedReason !== '' ? array_merge($newValues, ['reason' => $trimmedReason]) : $newValues,
                userId: $actor->id,
            );

            return $attendance;
        });
    }

    /**
     * Input atau koreksi absensi massal untuk satu tanggal kerja.
     *
     * @param  list<array{employee_id: int, status?: string|null, check_in?: string|null, check_out?: string|null, notes?: string|null, reason?: string|null}>  $rows
     * @return list<Attendance>
     */
    public function recordBulk(
        CarbonInterface|string $attendanceDate,
        array $rows,
        ?string $defaultReason,
        User $actor,
    ): array {
        $companyId = $this->companyContext->id();

        if ($companyId === null) {
            throw new DomainException('Perusahaan aktif belum dipilih.');
        }

        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $dateString = $attendanceDate instanceof CarbonInterface
            ? $attendanceDate->setTimezone($timezone)->toDateString()
            : CarbonImmutable::parse($attendanceDate, $timezone)->toDateString();

        return DB::transaction(function () use ($rows, $dateString, $defaultReason, $actor, $timezone): array {
            $saved = [];

            foreach ($rows as $row) {
                /** @var Employee|null $employee */
                $employee = Employee::query()->find($row['employee_id']);

                if ($employee === null) {
                    throw new DomainException('Karyawan tidak ditemukan pada perusahaan aktif.');
                }

                $checkIn = $this->combineDateAndInput($dateString, $row['check_in'] ?? null, $timezone);
                $checkOut = $this->combineDateAndInput($dateString, $row['check_out'] ?? null, $timezone);

                if ($checkIn !== null && $checkOut !== null && $checkOut->lessThan($checkIn)) {
                    // Jika input hanya HH:MM untuk shift lintas hari dan check-out tampak lebih kecil dari check-in
                    if (! str_contains((string) $row['check_out'], 'T') && ! str_contains((string) $row['check_out'], '-')) {
                        $schedule = $employee->scheduleAt($dateString);
                        if ($schedule !== null && $schedule->isCrossDay()) {
                            $checkOut = $checkOut->addDay();
                        }
                    }
                }

                $rowReason = isset($row['reason']) && trim((string) $row['reason']) !== ''
                    ? trim((string) $row['reason'])
                    : $defaultReason;

                $saved[] = $this->record(
                    employee: $employee,
                    attendanceDate: $dateString,
                    requestedStatus: $row['status'] ?? 'auto',
                    checkIn: $checkIn,
                    checkOut: $checkOut,
                    notes: $row['notes'] ?? null,
                    reason: $rowReason,
                    actor: $actor,
                );
            }

            return $saved;
        });
    }

    public function resolveStatus(
        AttendanceStatus|string|null $requestedStatus,
        string $dateString,
        ?CarbonImmutable $checkInLocal,
        ?WorkSchedule $schedule,
        string $timezone,
    ): AttendanceStatus {
        if ($requestedStatus === 'auto' || $requestedStatus === null || $requestedStatus === '') {
            if ($checkInLocal === null) {
                return AttendanceStatus::Absent;
            }

            return $this->computeClockStatus($dateString, $checkInLocal, $schedule, $timezone);
        }

        $status = $requestedStatus instanceof AttendanceStatus
            ? $requestedStatus
            : AttendanceStatus::from($requestedStatus);

        if ($status === AttendanceStatus::Present && $checkInLocal !== null && $schedule !== null) {
            return $this->computeClockStatus($dateString, $checkInLocal, $schedule, $timezone);
        }

        return $status;
    }

    public function computeClockStatus(
        string $dateString,
        CarbonImmutable $checkInLocal,
        ?WorkSchedule $schedule,
        string $timezone,
    ): AttendanceStatus {
        if ($schedule === null) {
            return AttendanceStatus::Present;
        }

        $expectedStart = CarbonImmutable::parse($dateString.' '.$schedule->start_time, $timezone);
        $toleranceCutoff = $expectedStart->addMinutes($schedule->late_tolerance_minutes);

        return $checkInLocal->greaterThan($toleranceCutoff)
            ? AttendanceStatus::Late
            : AttendanceStatus::Present;
    }

    public function assertValidTimeWindow(
        string $dateString,
        ?CarbonImmutable $checkInLocal,
        ?CarbonImmutable $checkOutLocal,
        ?WorkSchedule $schedule,
    ): void {
        if ($checkInLocal !== null && $checkOutLocal !== null && $checkOutLocal->lessThanOrEqualTo($checkInLocal)) {
            throw new DomainException('Waktu check-out harus lebih lambat dari waktu check-in.');
        }

        $isCrossDay = $schedule !== null && $schedule->isCrossDay();
        $nextDateString = CarbonImmutable::parse($dateString)->addDay()->toDateString();

        if ($checkInLocal !== null && $checkInLocal->toDateString() !== $dateString) {
            throw new DomainException('Waktu check-in tidak boleh melewati atau berbeda dari tanggal kerja.');
        }

        if ($checkOutLocal !== null) {
            $checkOutDate = $checkOutLocal->toDateString();

            if ($isCrossDay) {
                if (! in_array($checkOutDate, [$dateString, $nextDateString], true)) {
                    throw new DomainException('Waktu check-out shift lintas hari hanya boleh berada pada tanggal kerja atau H+1.');
                }
            } elseif ($checkOutDate !== $dateString) {
                throw new DomainException('Waktu check-out tidak boleh melewati tanggal kerja karena karyawan tidak berada pada shift lintas hari.');
            }
        }
    }

    /**
     * @return array{attendance_date: string|null, check_in: string|null, check_out: string|null, status: string|null, notes: string|null}
     */
    public function snapshot(Attendance $attendance): array
    {
        return [
            'attendance_date' => $attendance->attendance_date?->toDateString(),
            'check_in' => $attendance->check_in?->toIso8601String(),
            'check_out' => $attendance->check_out?->toIso8601String(),
            'status' => $attendance->status?->value,
            'notes' => $attendance->notes,
        ];
    }

    private function parseDateTime(CarbonInterface|string|null $value, string $timezone): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->setTimezone($timezone);
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return CarbonImmutable::parse($trimmed, $timezone)->setTimezone($timezone);
    }

    private function combineDateAndInput(string $dateString, ?string $rawInput, string $timezone): ?CarbonImmutable
    {
        if ($rawInput === null || trim($rawInput) === '') {
            return null;
        }

        $trimmed = trim($rawInput);

        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $trimmed) === 1) {
            return CarbonImmutable::parse($dateString.' '.$trimmed, $timezone);
        }

        return CarbonImmutable::parse($trimmed, $timezone)->setTimezone($timezone);
    }
}
