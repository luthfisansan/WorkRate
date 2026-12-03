<?php

namespace App\Domain\Attendance\Http\Controllers;

use App\Domain\Attendance\Contracts\LockedPeriodChecker;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Http\Requests\BulkAttendanceRequest;
use App\Domain\Attendance\Http\Requests\RecordAttendanceRequest;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Services\AttendanceService;
use App\Domain\Attendance\Services\AttendanceSummaryService;
use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Services\CompanyContext;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly AttendanceService $attendanceService,
        private readonly AttendanceSummaryService $summaryService,
        private readonly LockedPeriodChecker $lockedPeriodChecker,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Attendance::class);

        $user = $request->user();
        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $companyId = (int) $this->companyContext->id();

        $tab = $request->string('tab')->value() ?: 'harian';
        $selectedDate = $request->string('date')->value() ?: CarbonImmutable::now($timezone)->toDateString();
        $selectedMonth = $request->string('month')->value() ?: CarbonImmutable::now($timezone)->format('Y-m');
        $statusFilter = $request->string('status')->value();
        $departmentFilter = $request->integer('department_id');
        $search = trim($request->string('search')->value());

        $canSeeAll = $user->can('attendance.record') || $user->can('reports.view');
        $actorEmployee = $user->employeeInActiveCompany();
        $visibleEmployeeIds = null;

        if (! $canSeeAll) {
            if ($actorEmployee === null) {
                $visibleEmployeeIds = [];
            } else {
                $subordinateIds = $actorEmployee->directSubordinatesAt()->pluck('id')->all();
                $visibleEmployeeIds = array_values(array_unique(array_merge([$actorEmployee->id], $subordinateIds)));
            }
        }

        $attendances = Attendance::query()
            ->with(['employee.department:id,name', 'employee.position:id,name', 'recorder:id,name'])
            ->when($visibleEmployeeIds !== null, fn ($q) => $q->whereIn('employee_id', $visibleEmployeeIds === [] ? [-1] : $visibleEmployeeIds))
            ->when($selectedDate !== '', fn ($q) => $q->whereDate('attendance_date', $selectedDate))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($departmentFilter > 0, fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('department_id', $departmentFilter)))
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('employee', function ($eq) use ($search): void {
                    $eq->where('name', 'ilike', "%{$search}%")
                        ->orWhere('employee_number', 'ilike', "%{$search}%");
                });
            })
            ->orderByDesc('attendance_date')
            ->orderBy('employee_id')
            ->paginate(20)
            ->withQueryString();

        // Data untuk tab rekap bulanan
        [$year, $month] = array_map('intval', explode('-', $selectedMonth));
        $recapEmployees = Employee::query()
            ->with(['department:id,name', 'position:id,name'])
            ->when($visibleEmployeeIds !== null, fn ($q) => $q->whereIn('id', $visibleEmployeeIds === [] ? [-1] : $visibleEmployeeIds))
            ->when($departmentFilter > 0, fn ($q) => $q->where('department_id', $departmentFilter))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(fn ($sq) => $sq->where('name', 'ilike', "%{$search}%")->orWhere('employee_number', 'ilike', "%{$search}%"));
            })
            ->orderBy('name')
            ->paginate(20, ['*'], 'recap_page')
            ->withQueryString();

        $monthlySummaries = $this->summaryService->forEmployeesInMonth(
            $recapEmployees->pluck('id')->all(),
            $year,
            $month,
        );

        $departments = Department::query()->orderBy('name')->get(['id', 'name']);
        $employeesForForm = $user->can('attendance.record')
            ? Employee::query()->orderBy('name')->get(['id', 'name', 'employee_number'])
            : collect();

        $isSelectedDateLocked = $this->lockedPeriodChecker->isDateLocked($companyId, $selectedDate);

        return view('attendance.attendances.index', [
            'tab' => $tab,
            'attendances' => $attendances,
            'recapEmployees' => $recapEmployees,
            'monthlySummaries' => $monthlySummaries,
            'departments' => $departments,
            'employeesForForm' => $employeesForForm,
            'selectedDate' => $selectedDate,
            'selectedMonth' => $selectedMonth,
            'statusFilter' => $statusFilter,
            'departmentFilter' => $departmentFilter,
            'search' => $search,
            'timezone' => $timezone,
            'statusOptions' => AttendanceStatus::options(),
            'isSelectedDateLocked' => $isSelectedDateLocked,
        ]);
    }

    public function show(Attendance $attendance): View
    {
        Gate::authorize('view', $attendance);

        $attendance->load([
            'employee.department:id,name',
            'employee.position:id,name',
            'recorder:id,name',
            'audits.changer:id,name',
        ]);

        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $companyId = (int) $this->companyContext->id();
        $schedule = $attendance->employee->scheduleAt($attendance->attendance_date);
        $isLocked = $this->lockedPeriodChecker->isDateLocked($companyId, $attendance->attendance_date);
        $lockedPeriodName = $this->lockedPeriodChecker->lockedPeriodName($companyId, $attendance->attendance_date);

        return view('attendance.attendances.show', [
            'attendance' => $attendance,
            'schedule' => $schedule,
            'timezone' => $timezone,
            'statusOptions' => AttendanceStatus::options(),
            'isLocked' => $isLocked,
            'lockedPeriodName' => $lockedPeriodName,
        ]);
    }

    public function record(RecordAttendanceRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        /** @var Employee $employee */
        $employee = Employee::query()->findOrFail($validated['employee_id']);

        try {
            $attendance = $this->attendanceService->record(
                employee: $employee,
                attendanceDate: $validated['attendance_date'],
                requestedStatus: $validated['status'],
                checkIn: $validated['check_in'] ?? null,
                checkOut: $validated['check_out'] ?? null,
                notes: $validated['notes'] ?? null,
                reason: $validated['reason'] ?? null,
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['attendance' => $exception->getMessage()]);
        }

        return redirect()
            ->route('attendances.show', $attendance)
            ->with('status', 'Data absensi berhasil disimpan.');
    }

    public function bulkCreate(Request $request): View
    {
        Gate::authorize('record', Attendance::class);

        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $companyId = (int) $this->companyContext->id();
        $date = $request->string('date')->value() ?: CarbonImmutable::now($timezone)->toDateString();

        $employees = Employee::query()
            ->with(['department:id,name'])
            ->whereIn('employment_status', [Employee::STATUS_ACTIVE, Employee::STATUS_PROBATION, Employee::STATUS_CONTRACT])
            ->orderBy('name')
            ->get();

        $existingByEmployee = Attendance::query()
            ->whereDate('attendance_date', $date)
            ->get()
            ->keyBy('employee_id');

        $isLocked = $this->lockedPeriodChecker->isDateLocked($companyId, $date);

        return view('attendance.attendances.bulk', [
            'date' => $date,
            'employees' => $employees,
            'existingByEmployee' => $existingByEmployee,
            'statusOptions' => AttendanceStatus::options(),
            'timezone' => $timezone,
            'isLocked' => $isLocked,
        ]);
    }

    public function bulkStore(BulkAttendanceRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $saved = $this->attendanceService->recordBulk(
                attendanceDate: $validated['attendance_date'],
                rows: $validated['rows'],
                defaultReason: $validated['default_reason'] ?? null,
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['attendance' => $exception->getMessage()]);
        }

        return redirect()
            ->route('attendances.index', ['date' => $validated['attendance_date']])
            ->with('status', count($saved).' data absensi tanggal '.CarbonImmutable::parse($validated['attendance_date'])->translatedFormat('d M Y').' berhasil disimpan.');
    }
}
