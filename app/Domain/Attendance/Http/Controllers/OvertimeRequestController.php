<?php

namespace App\Domain\Attendance\Http\Controllers;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Http\Requests\DecideOvertimeRequest;
use App\Domain\Attendance\Http\Requests\StoreOvertimeRequest;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Attendance\Services\OvertimeService;
use App\Domain\Organization\Services\CompanyContext;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OvertimeRequestController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly OvertimeService $overtimeService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', OvertimeRequest::class);

        $user = $request->user();
        $timezone = $this->companyContext->company()?->timezone ?? 'Asia/Jakarta';
        $statusFilter = $request->string('status')->value();
        $search = trim($request->string('search')->value());
        $canSeeAll = $user->can('overtime.approve') || $user->can('attendance.record');
        $actorEmployee = $user->employeeInActiveCompany();

        $overtimeRequests = OvertimeRequest::query()
            ->with(['employee.department:id,name', 'employee.position:id,name', 'approvals.approver:id,name'])
            ->when(! $canSeeAll, function ($query) use ($actorEmployee): void {
                if ($actorEmployee === null) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $subordinateIds = $actorEmployee->directSubordinatesAt()->pluck('id')->all();
                $query->whereIn('employee_id', array_merge([$actorEmployee->id], $subordinateIds));
            })
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('employee', fn ($eq) => $eq->where('name', 'ilike', "%{$search}%")->orWhere('employee_number', 'ilike', "%{$search}%"));
            })
            ->orderByDesc('start_at')
            ->paginate(20)
            ->withQueryString();

        return view('attendance.overtimes.index', [
            'overtimeRequests' => $overtimeRequests,
            'statusOptions' => ApprovalStatus::options(),
            'statusFilter' => $statusFilter,
            'search' => $search,
            'timezone' => $timezone,
            'actorEmployee' => $actorEmployee,
        ]);
    }

    public function store(StoreOvertimeRequest $request): RedirectResponse
    {
        $employee = $request->user()->employeeInActiveCompany();

        if ($employee === null) {
            return back()->withErrors(['overtime' => 'Akun Anda belum tertaut ke data karyawan di perusahaan aktif.']);
        }

        $validated = $request->validated();

        try {
            $this->overtimeService->submit(
                employee: $employee,
                startAt: $validated['start_at'],
                endAt: $validated['end_at'],
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['start_at' => $exception->getMessage()]);
        }

        return redirect()
            ->route('overtime-requests.index')
            ->with('status', 'Pengajuan lembur berhasil dikirim.');
    }

    public function decide(DecideOvertimeRequest $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $validated = $request->validated();
        $decision = ApprovalStatus::from($validated['decision']);

        try {
            $this->overtimeService->decide(
                overtimeRequest: $overtimeRequest,
                decision: $decision,
                approvedMinutes: isset($validated['approved_minutes']) ? (int) $validated['approved_minutes'] : null,
                notes: $validated['notes'] ?? null,
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['approved_minutes' => $exception->getMessage()]);
        }

        $label = $decision === ApprovalStatus::Approved ? 'disetujui' : 'ditolak';

        return redirect()
            ->route('overtime-requests.index')
            ->with('status', "Pengajuan lembur berhasil {$label}.");
    }
}
