<?php

namespace App\Domain\Employee\Services;

use App\Domain\Employee\Models\EmployeeSupervisor;
use DomainException;

class EmployeeSupervisorValidator
{
    /**
     * Validasi aturan penugasan atasan. Melempar DomainException jika melanggar aturan.
     */
    public function assertValid(
        int $employeeId,
        int $supervisorId,
        string $effectiveFrom,
        ?string $effectiveUntil,
        ?int $ignoreId = null,
    ): void {
        $violation = $this->findViolation($employeeId, $supervisorId, $effectiveFrom, $effectiveUntil, $ignoreId);

        if ($violation !== null) {
            throw new DomainException($violation['message']);
        }
    }

    /**
     * Kembalikan ['field' => string, 'message' => string] atau null jika valid.
     *
     * @return array{field: string, message: string}|null
     */
    public function findViolation(
        int $employeeId,
        int $supervisorId,
        string $effectiveFrom,
        ?string $effectiveUntil,
        ?int $ignoreId = null,
    ): ?array {
        if ($employeeId === $supervisorId) {
            return [
                'field' => 'supervisor_id',
                'message' => 'Karyawan tidak boleh menjadi atasan bagi dirinya sendiri.',
            ];
        }

        if ($effectiveUntil !== null && $effectiveUntil < $effectiveFrom) {
            return [
                'field' => 'effective_until',
                'message' => 'Tanggal selesai berlaku tidak boleh lebih awal dari tanggal mulai berlaku.',
            ];
        }

        if ($this->hasOverlappingPeriod($employeeId, $effectiveFrom, $effectiveUntil, $ignoreId)) {
            return [
                'field' => 'effective_from',
                'message' => 'Periode berlaku penugasan atasan bertumpuk dengan periode yang sudah ada untuk karyawan ini.',
            ];
        }

        if ($this->wouldCreateCycle($employeeId, $supervisorId, $effectiveFrom, $effectiveUntil, $ignoreId)) {
            return [
                'field' => 'supervisor_id',
                'message' => 'Penugasan ini menimbulkan siklus hierarki atasan.',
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

        return EmployeeSupervisor::query()
            ->where('employee_id', $employeeId)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->whereDate('effective_from', '<=', $newEnd)
            ->where(function ($query) use ($effectiveFrom): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $effectiveFrom);
            })
            ->exists();
    }

    public function wouldCreateCycle(
        int $employeeId,
        int $supervisorId,
        string $effectiveFrom,
        ?string $effectiveUntil,
        ?int $ignoreId = null,
    ): bool {
        $newEnd = $effectiveUntil ?? '9999-12-31';
        $visited = [];
        $queue = [$supervisorId];

        while ($queue !== []) {
            $currentId = array_shift($queue);

            if ($currentId === $employeeId) {
                return true;
            }

            if (in_array($currentId, $visited, true)) {
                continue;
            }

            $visited[] = $currentId;

            $nextSupervisors = EmployeeSupervisor::query()
                ->where('employee_id', $currentId)
                ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->whereDate('effective_from', '<=', $newEnd)
                ->where(function ($query) use ($effectiveFrom): void {
                    $query->whereNull('effective_until')
                        ->orWhereDate('effective_until', '>=', $effectiveFrom);
                })
                ->pluck('supervisor_id')
                ->all();

            foreach ($nextSupervisors as $nextSupervisorId) {
                $nextId = (int) $nextSupervisorId;
                if (! in_array($nextId, $visited, true)) {
                    $queue[] = $nextId;
                }
            }
        }

        return false;
    }
}
