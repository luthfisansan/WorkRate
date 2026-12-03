<?php

namespace App\Domain\Attendance\Http\Controllers;

use App\Domain\Attendance\Http\Requests\AssignEmployeeScheduleRequest;
use App\Domain\Attendance\Http\Requests\StoreWorkScheduleRequest;
use App\Domain\Attendance\Http\Requests\UpdateWorkScheduleRequest;
use App\Domain\Attendance\Models\EmployeeSchedule;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Employee\Models\Employee;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WorkScheduleController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', WorkSchedule::class);

        $schedules = WorkSchedule::query()
            ->withCount('employeeSchedules')
            ->orderBy('name')
            ->get();

        $search = trim((string) $request->string('search'));

        $employeeSchedules = EmployeeSchedule::query()
            ->with([
                'employee:id,name,employee_number,department_id',
                'employee.department:id,name',
                'workSchedule:id,name,start_time,end_time,late_tolerance_minutes',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('employee', function ($empQuery) use ($search): void {
                    $empQuery->where('name', 'ilike', "%{$search}%")
                        ->orWhere('employee_number', 'ilike', "%{$search}%");
                });
            })
            ->orderByDesc('effective_from')
            ->paginate(20)
            ->withQueryString();

        $employees = Employee::query()
            ->whereIn('employment_status', [Employee::STATUS_ACTIVE, Employee::STATUS_PROBATION, Employee::STATUS_CONTRACT])
            ->orderBy('name')
            ->get(['id', 'name', 'employee_number']);

        return view('attendance.schedules.index', [
            'schedules' => $schedules,
            'employeeSchedules' => $employeeSchedules,
            'employees' => $employees,
            'search' => $search,
        ]);
    }

    public function store(StoreWorkScheduleRequest $request): RedirectResponse
    {
        $schedule = WorkSchedule::query()->create($request->validated());

        $this->auditLogger->record(
            action: 'work_schedule.created',
            auditable: $schedule,
            oldValues: null,
            newValues: $schedule->only(['name', 'start_time', 'end_time', 'late_tolerance_minutes']),
            userId: $request->user()->id,
        );

        return redirect()
            ->route('work-schedules.index')
            ->with('status', "Jadwal kerja \"{$schedule->name}\" berhasil ditambahkan.");
    }

    public function update(UpdateWorkScheduleRequest $request, WorkSchedule $workSchedule): RedirectResponse
    {
        $oldValues = $workSchedule->only(['name', 'start_time', 'end_time', 'late_tolerance_minutes']);
        $workSchedule->update($request->validated());

        $this->auditLogger->record(
            action: 'work_schedule.updated',
            auditable: $workSchedule,
            oldValues: $oldValues,
            newValues: $workSchedule->fresh()->only(['name', 'start_time', 'end_time', 'late_tolerance_minutes']),
            userId: $request->user()->id,
        );

        return redirect()
            ->route('work-schedules.index')
            ->with('status', "Jadwal kerja \"{$workSchedule->name}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, WorkSchedule $workSchedule): RedirectResponse
    {
        Gate::authorize('delete', $workSchedule);

        if ($workSchedule->employeeSchedules()->exists()) {
            return redirect()
                ->route('work-schedules.index')
                ->withErrors(['schedule' => 'Jadwal kerja masih digunakan oleh karyawan dan tidak dapat dihapus.']);
        }

        $oldValues = $workSchedule->only(['name', 'start_time', 'end_time', 'late_tolerance_minutes']);
        $name = $workSchedule->name;
        $workSchedule->delete();

        $this->auditLogger->record(
            action: 'work_schedule.deleted',
            auditable: $workSchedule,
            oldValues: $oldValues,
            newValues: null,
            userId: $request->user()->id,
        );

        return redirect()
            ->route('work-schedules.index')
            ->with('status', "Jadwal kerja \"{$name}\" berhasil dihapus.");
    }

    public function assign(AssignEmployeeScheduleRequest $request): RedirectResponse
    {
        try {
            $assignment = EmployeeSchedule::query()->create($request->validated());
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['effective_from' => $exception->getMessage()]);
        }

        $this->auditLogger->record(
            action: 'employee_schedule.assigned',
            auditable: $assignment,
            oldValues: null,
            newValues: [
                'employee_id' => $assignment->employee_id,
                'work_schedule_id' => $assignment->work_schedule_id,
                'effective_from' => $assignment->effective_from->toDateString(),
                'effective_until' => $assignment->effective_until?->toDateString(),
            ],
            userId: $request->user()->id,
        );

        return redirect()
            ->route('work-schedules.index')
            ->with('status', 'Jadwal kerja karyawan berhasil ditetapkan.');
    }

    public function destroyAssignment(Request $request, EmployeeSchedule $employeeSchedule): RedirectResponse
    {
        Gate::authorize('assign', WorkSchedule::class);

        $oldValues = [
            'employee_id' => $employeeSchedule->employee_id,
            'work_schedule_id' => $employeeSchedule->work_schedule_id,
            'effective_from' => $employeeSchedule->effective_from->toDateString(),
            'effective_until' => $employeeSchedule->effective_until?->toDateString(),
        ];

        $employeeSchedule->delete();

        $this->auditLogger->record(
            action: 'employee_schedule.deleted',
            auditable: $employeeSchedule,
            oldValues: $oldValues,
            newValues: null,
            userId: $request->user()->id,
        );

        return redirect()
            ->route('work-schedules.index')
            ->with('status', 'Penetapan jadwal karyawan berhasil dihapus.');
    }
}
