<?php

namespace App\Domain\Employee\Http\Controllers;

use App\Domain\Employee\Http\Requests\StoreEmployeeRequest;
use App\Domain\Employee\Http\Requests\UpdateEmployeeRequest;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Employee::class);

        $search = trim((string) $request->query('q', ''));
        $departmentId = $request->query('department_id');
        $positionId = $request->query('position_id');
        $employmentStatus = trim((string) $request->query('employment_status', ''));

        $employees = Employee::query()
            ->with([
                'department:id,name,code',
                'position:id,name,code',
                'user:id,email',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.Str::lower($search).'%';
                $query->where(function ($subQuery) use ($needle): void {
                    $subQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(employee_number) LIKE ?', [$needle]);
                });
            })
            ->when(
                $departmentId !== null && $departmentId !== '',
                fn ($query) => $query->where('department_id', (int) $departmentId),
            )
            ->when(
                $positionId !== null && $positionId !== '',
                fn ($query) => $query->where('position_id', (int) $positionId),
            )
            ->when(
                array_key_exists($employmentStatus, Employee::statusLabels()),
                fn ($query) => $query->where('employment_status', $employmentStatus),
            )
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('employee.employees.index', [
            'employees' => $employees,
            'departments' => Department::treeForActiveCompany(),
            'positions' => Position::query()->orderBy('name')->get(['id', 'name', 'code']),
            'statusLabels' => Employee::statusLabels(),
            'search' => $search,
            'departmentId' => $departmentId,
            'positionId' => $positionId,
            'employmentStatus' => $employmentStatus,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Employee::class);

        return view('employee.employees.create', [
            'departments' => Department::treeForActiveCompany(),
            'positions' => Position::query()->orderBy('name')->get(['id', 'name', 'code']),
            'userOptions' => $this->availableUsersForActiveCompany(),
            'statusLabels' => Employee::statusLabels(),
        ]);
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        /** @var Employee $employee */
        $employee = DB::transaction(function () use ($validated, $request): Employee {
            $employee = Employee::query()->create([
                'user_id' => $validated['user_id'] ?? null,
                'name' => $validated['name'],
                'department_id' => (int) $validated['department_id'],
                'position_id' => (int) $validated['position_id'],
                'employee_number' => $validated['employee_number'],
                'join_date' => $validated['join_date'],
                'employment_status' => $validated['employment_status'],
            ]);

            AuditLogger::record(
                action: 'employee.created',
                auditable: $employee,
                newValues: $this->auditSnapshot($employee),
                ipAddress: $request->ip(),
            );

            return $employee;
        });

        return redirect()
            ->route('employees.show', $employee)
            ->with('success', "Karyawan \"{$employee->name}\" berhasil ditambahkan.");
    }

    public function show(Employee $employee): View
    {
        Gate::authorize('view', $employee);

        $employee->load([
            'department:id,name,code',
            'position:id,name,code',
            'user:id,name,email',
            'supervisorAssignments' => fn ($query) => $query
                ->with([
                    'supervisor:id,name,employee_number,department_id,position_id',
                    'supervisor.department:id,name',
                    'supervisor.position:id,name',
                ])
                ->orderByDesc('effective_from'),
        ]);

        $supervisorOptions = Employee::query()
            ->where('id', '!=', $employee->id)
            ->with('position:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'employee_number', 'position_id']);

        return view('employee.employees.show', [
            'employee' => $employee,
            'currentSupervisor' => $employee->supervisorAt(),
            'directSubordinates' => $employee->directSubordinatesAt(),
            'supervisorOptions' => $supervisorOptions,
            'statusLabels' => Employee::statusLabels(),
        ]);
    }

    public function edit(Employee $employee): View
    {
        Gate::authorize('update', $employee);

        return view('employee.employees.edit', [
            'employee' => $employee,
            'departments' => Department::treeForActiveCompany(),
            'positions' => Position::query()->orderBy('name')->get(['id', 'name', 'code']),
            'userOptions' => $this->availableUsersForActiveCompany($employee),
            'statusLabels' => Employee::statusLabels(),
        ]);
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validated();
        $oldValues = $this->auditSnapshot($employee);

        DB::transaction(function () use ($employee, $validated, $oldValues, $request): void {
            $employee->update([
                'user_id' => $validated['user_id'] ?? null,
                'name' => $validated['name'],
                'department_id' => (int) $validated['department_id'],
                'position_id' => (int) $validated['position_id'],
                'employee_number' => $validated['employee_number'],
                'join_date' => $validated['join_date'],
                'employment_status' => $validated['employment_status'],
            ]);

            AuditLogger::record(
                action: 'employee.updated',
                auditable: $employee,
                oldValues: $oldValues,
                newValues: $this->auditSnapshot($employee),
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('employees.show', $employee)
            ->with('success', "Data karyawan \"{$employee->name}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('delete', $employee);

        if ($employee->subordinateAssignments()->exists()) {
            return back()->with(
                'error',
                "Karyawan \"{$employee->name}\" tidak dapat dihapus karena masih tercatat sebagai atasan karyawan lain."
            );
        }

        $oldValues = $this->auditSnapshot($employee);

        DB::transaction(function () use ($employee, $oldValues, $request): void {
            AuditLogger::record(
                action: 'employee.deleted',
                auditable: $employee,
                oldValues: $oldValues,
                ipAddress: $request->ip(),
            );

            $employee->delete();
        });

        return redirect()
            ->route('employees.index')
            ->with('success', "Karyawan \"{$employee->name}\" berhasil dihapus.");
    }

    /**
     * @return Collection<int, CompanyUser>
     */
    private function availableUsersForActiveCompany(?Employee $currentEmployee = null): Collection
    {
        $takenUserIds = Employee::withTrashed()
            ->whereNotNull('user_id')
            ->when(
                $currentEmployee?->user_id !== null,
                fn ($query) => $query->where('user_id', '!=', $currentEmployee->user_id),
            )
            ->pluck('user_id')
            ->all();

        return CompanyUser::forActiveCompany()
            ->with('user:id,name,email')
            ->when(
                $takenUserIds !== [],
                fn ($query) => $query->whereNotIn('user_id', $takenUserIds),
            )
            ->get()
            ->sortBy(static fn (CompanyUser $member): string => $member->user?->name ?? '')
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(Employee $employee): array
    {
        return [
            'user_id' => $employee->user_id,
            'name' => $employee->name,
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'employee_number' => $employee->employee_number,
            'join_date' => $employee->join_date?->toDateString(),
            'employment_status' => $employee->employment_status,
        ];
    }
}
