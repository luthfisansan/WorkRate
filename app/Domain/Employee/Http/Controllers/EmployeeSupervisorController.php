<?php

namespace App\Domain\Employee\Http\Controllers;

use App\Domain\Employee\Http\Requests\StoreEmployeeSupervisorRequest;
use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EmployeeSupervisorController extends Controller
{
    public function store(StoreEmployeeSupervisorRequest $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($employee, $validated, $request): void {
            $assignment = EmployeeSupervisor::query()->create([
                'employee_id' => $employee->id,
                'supervisor_id' => (int) $validated['supervisor_id'],
                'effective_from' => $validated['effective_from'],
                'effective_until' => $validated['effective_until'] ?? null,
            ]);

            AuditLogger::record(
                action: 'employee_supervisor.assigned',
                auditable: $assignment,
                newValues: [
                    'employee_id' => $assignment->employee_id,
                    'supervisor_id' => $assignment->supervisor_id,
                    'effective_from' => $assignment->effective_from->toDateString(),
                    'effective_until' => $assignment->effective_until?->toDateString(),
                ],
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('employees.show', $employee)
            ->with('success', "Penugasan atasan untuk \"{$employee->name}\" berhasil disimpan.");
    }

    public function destroy(
        Request $request,
        Employee $employee,
        EmployeeSupervisor $assignment,
    ): RedirectResponse {
        if ((int) $assignment->employee_id !== (int) $employee->id) {
            abort(404);
        }

        Gate::authorize('delete', $assignment);

        $oldValues = [
            'employee_id' => $assignment->employee_id,
            'supervisor_id' => $assignment->supervisor_id,
            'effective_from' => $assignment->effective_from->toDateString(),
            'effective_until' => $assignment->effective_until?->toDateString(),
        ];

        DB::transaction(function () use ($assignment, $oldValues, $request): void {
            AuditLogger::record(
                action: 'employee_supervisor.removed',
                auditable: $assignment,
                oldValues: $oldValues,
                ipAddress: $request->ip(),
            );

            $assignment->delete();
        });

        return redirect()
            ->route('employees.show', $employee)
            ->with('success', 'Riwayat penugasan atasan berhasil dihapus.');
    }
}
