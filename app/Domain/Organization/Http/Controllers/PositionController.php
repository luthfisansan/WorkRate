<?php

namespace App\Domain\Organization\Http\Controllers;

use App\Domain\Organization\Http\Requests\StorePositionRequest;
use App\Domain\Organization\Http\Requests\UpdatePositionRequest;
use App\Domain\Organization\Models\Position;
use App\Domain\Reporting\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PositionController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Position::class);

        $search = trim((string) $request->query('q', ''));

        $positions = Position::query()
            ->withCount('employees')
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.Str::lower($search).'%';
                $query->where(function ($subQuery) use ($needle): void {
                    $subQuery->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(code) LIKE ?', [$needle]);
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('organization.positions.index', [
            'positions' => $positions,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Position::class);

        return view('organization.positions.create');
    }

    public function store(StorePositionRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        /** @var Position $position */
        $position = DB::transaction(function () use ($validated, $request): Position {
            $position = Position::query()->create([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'description' => $validated['description'] ?? null,
            ]);

            AuditLogger::record(
                action: 'position.created',
                auditable: $position,
                newValues: $position->only(['name', 'code', 'description']),
                ipAddress: $request->ip(),
            );

            return $position;
        });

        return redirect()
            ->route('positions.index')
            ->with('success', "Jabatan \"{$position->name}\" berhasil dibuat.");
    }

    public function edit(Position $position): View
    {
        Gate::authorize('update', $position);

        return view('organization.positions.edit', [
            'position' => $position,
        ]);
    }

    public function update(UpdatePositionRequest $request, Position $position): RedirectResponse
    {
        $validated = $request->validated();
        $oldValues = $position->only(['name', 'code', 'description']);

        DB::transaction(function () use ($position, $validated, $oldValues, $request): void {
            $position->update([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'description' => $validated['description'] ?? null,
            ]);

            AuditLogger::record(
                action: 'position.updated',
                auditable: $position,
                oldValues: $oldValues,
                newValues: $position->only(['name', 'code', 'description']),
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('positions.index')
            ->with('success', "Jabatan \"{$position->name}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, Position $position): RedirectResponse
    {
        Gate::authorize('delete', $position);

        if ($position->employees()->exists()) {
            return back()->with(
                'error',
                "Jabatan \"{$position->name}\" tidak dapat dihapus karena masih dipakai oleh karyawan."
            );
        }

        $oldValues = $position->only(['name', 'code', 'description']);

        DB::transaction(function () use ($position, $oldValues, $request): void {
            AuditLogger::record(
                action: 'position.deleted',
                auditable: $position,
                oldValues: $oldValues,
                ipAddress: $request->ip(),
            );

            $position->delete();
        });

        return redirect()
            ->route('positions.index')
            ->with('success', "Jabatan \"{$position->name}\" berhasil dihapus.");
    }
}
