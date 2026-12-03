<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Http\Requests\StoreTaskWorklogRequest;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskWorklog;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class TaskWorklogController extends Controller
{
    public function store(StoreTaskWorklogRequest $request, Task $task): RedirectResponse
    {
        $employee = $request->user()->employeeInActiveCompany();

        if ($employee === null) {
            return back()->with('error', 'Akun Anda belum tertaut dengan profil karyawan di perusahaan aktif.');
        }

        $validated = $request->validated();

        DB::transaction(function () use ($task, $employee, $validated, $request): void {
            $worklog = TaskWorklog::query()->create([
                'task_id' => $task->id,
                'employee_id' => $employee->id,
                'duration_minutes' => (int) $validated['duration_minutes'],
                'work_date' => $validated['work_date'],
                'description' => $validated['description'] ?? null,
            ]);

            AuditLogger::record(
                action: 'task_worklog.recorded',
                auditable: $worklog,
                newValues: [
                    'task_id' => $task->id,
                    'employee_id' => $employee->id,
                    'duration_minutes' => $worklog->duration_minutes,
                    'work_date' => $worklog->work_date->toDateString(),
                ],
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Worklog berhasil dicatat.');
    }
}
