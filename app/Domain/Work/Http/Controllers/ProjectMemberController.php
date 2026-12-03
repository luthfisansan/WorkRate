<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Http\Requests\StoreProjectMemberRequest;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\ProjectMember;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProjectMemberController extends Controller
{
    public function store(StoreProjectMemberRequest $request, Project $project): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($project, $validated, $request): void {
            $member = ProjectMember::query()->create([
                'project_id' => $project->id,
                'employee_id' => (int) $validated['employee_id'],
                'project_role' => $validated['project_role'],
            ]);

            AuditLogger::record(
                action: 'project_member.added',
                auditable: $member,
                newValues: [
                    'project_id' => $project->id,
                    'employee_id' => $member->employee_id,
                    'project_role' => $member->project_role,
                ],
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('projects.show', $project)
            ->with('success', 'Anggota proyek berhasil ditambahkan.');
    }

    public function destroy(Request $request, Project $project, ProjectMember $member): RedirectResponse
    {
        if ((int) $member->project_id !== (int) $project->id) {
            abort(404);
        }

        Gate::authorize('manageMembers', $project);

        $oldValues = [
            'project_id' => $member->project_id,
            'employee_id' => $member->employee_id,
            'project_role' => $member->project_role,
        ];

        DB::transaction(function () use ($member, $oldValues, $request): void {
            AuditLogger::record(
                action: 'project_member.removed',
                auditable: $member,
                oldValues: $oldValues,
                ipAddress: $request->ip(),
            );

            $member->delete();
        });

        return redirect()
            ->route('projects.show', $project)
            ->with('success', 'Anggota proyek berhasil dihapus.');
    }
}
