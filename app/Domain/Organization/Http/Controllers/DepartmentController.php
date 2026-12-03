<?php

namespace App\Domain\Organization\Http\Controllers;

use App\Domain\Organization\Http\Requests\StoreDepartmentRequest;
use App\Domain\Organization\Http\Requests\UpdateDepartmentRequest;
use App\Domain\Organization\Models\Department;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Department::class);

        $search = trim((string) $request->query('q', ''));
        $tree = Department::treeForActiveCompany($search);

        return view('organization.departments.index', [
            'tree' => $tree,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Department::class);

        return view('organization.departments.create', [
            'parentOptions' => Department::treeForActiveCompany(),
        ]);
    }

    public function store(StoreDepartmentRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        /** @var Department $department */
        $department = DB::transaction(function () use ($validated, $request): Department {
            $department = Department::query()->create([
                'parent_id' => $validated['parent_id'] ?? null,
                'name' => $validated['name'],
                'code' => $validated['code'],
            ]);

            AuditLogger::record(
                action: 'department.created',
                auditable: $department,
                newValues: $department->only(['parent_id', 'name', 'code']),
                ipAddress: $request->ip(),
            );

            return $department;
        });

        return redirect()
            ->route('departments.index')
            ->with('success', "Departemen \"{$department->name}\" berhasil dibuat.");
    }

    public function edit(Department $department): View
    {
        Gate::authorize('update', $department);

        $excludedIds = array_merge([$department->id], $department->descendantIds());
        $parentOptions = Department::treeForActiveCompany()
            ->reject(static fn (array $row): bool => in_array((int) $row['department']->id, $excludedIds, true))
            ->values();

        return view('organization.departments.edit', [
            'department' => $department,
            'parentOptions' => $parentOptions,
        ]);
    }

    public function update(UpdateDepartmentRequest $request, Department $department): RedirectResponse
    {
        $validated = $request->validated();
        $oldValues = $department->only(['parent_id', 'name', 'code']);

        DB::transaction(function () use ($department, $validated, $oldValues, $request): void {
            $department->update([
                'parent_id' => $validated['parent_id'] ?? null,
                'name' => $validated['name'],
                'code' => $validated['code'],
            ]);

            AuditLogger::record(
                action: 'department.updated',
                auditable: $department,
                oldValues: $oldValues,
                newValues: $department->only(['parent_id', 'name', 'code']),
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('departments.index')
            ->with('success', "Departemen \"{$department->name}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, Department $department): RedirectResponse
    {
        Gate::authorize('delete', $department);

        if ($department->children()->exists()) {
            return back()->with(
                'error',
                "Departemen \"{$department->name}\" tidak dapat dihapus karena masih memiliki sub-departemen."
            );
        }

        if ($department->employees()->exists()) {
            return back()->with(
                'error',
                "Departemen \"{$department->name}\" tidak dapat dihapus karena masih memiliki karyawan."
            );
        }

        $oldValues = $department->only(['parent_id', 'name', 'code']);

        DB::transaction(function () use ($department, $oldValues, $request): void {
            AuditLogger::record(
                action: 'department.deleted',
                auditable: $department,
                oldValues: $oldValues,
                ipAddress: $request->ip(),
            );

            $department->delete();
        });

        return redirect()
            ->route('departments.index')
            ->with('success', "Departemen \"{$department->name}\" berhasil dihapus.");
    }
}
