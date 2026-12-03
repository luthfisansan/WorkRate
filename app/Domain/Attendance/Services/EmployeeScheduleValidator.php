<?php

namespace App\Domain\Attendance\Services;

use App\Domain\Attendance\Models\EmployeeSchedule;
use DomainException;

class EmployeeScheduleValidator
{
    public function assertValid(
        int $employeeId,
        string $effectiveFrom,
        ?string $effectiveUntil,
        ?int $ignoreId = null,
    ): void {
        $violation = $this->findViolation($employeeId, $effectiveFrom, $effectiveUntil, $ignoreId);

        if ($violation !== null) {
            throw new DomainException($violation['message']);
        }
    }

    /**
     * @return array{field: string, message: string}|null
     */
    public function findViolation(
        int $employeeId,
        string $effectiveFrom,
        ?string $effectiveUntil,
        ?int $ignoreId = null,
    ): ?array {
        if ($effectiveUntil !== null && $effectiveUntil < $effectiveFrom) {
            return [
                'field' => 'effective_until',
                'message' => 'Tanggal selesai berlaku tidak boleh lebih awal dari tanggal mulai berlaku.',
            ];
        }

        if ($this->hasOverlappingPeriod($employeeId, $effectiveFrom, $effectiveUntil, $ignoreId)) {
            return [
                'field' => 'effective_from',
                'message' => 'Periode jadwal kerja bertumpuk dengan jadwal yang sudah ditetapkan untuk karyawan ini.',
            ];
        }

        return null;
    }

    public function hasOverlappingPeriod(
        int $employeeId,
        string $effectiveFrom,
        ?string $effectiveUntil,
        ?int $ignoreId = null,
    ): bool {
        $newEnd = $effectiveUntil ?? '9999-12-31';

        return EmployeeSchedule::query()
            ->where('employee_id', $employeeId)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->whereDate('effective_from', '<=', $newEnd)
            ->where(function ($query) use ($effectiveFrom): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $effectiveFrom);
            })
            ->exists();
    }
}
