<?php

namespace App\Domain\Attendance\Http\Controllers;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Enums\LeaveType;
use App\Domain\Attendance\Http\Requests\DecideLeaveRequest;
use App\Domain\Attendance\Http\Requests\StoreLeaveRequest;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Attendance\Services\LeaveRequestService;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LeaveRequestController extends Controller
{
    public function __construct(
        private readonly LeaveRequestService $leaveRequestService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', LeaveRequest::class);

        $user = $request->user();
        $statusFilter = $request->string('approval_status')->value();
        $search = trim($request->string('search')->value());
        $canSeeAll = $user->can('leave.approve') || $user->can('attendance.record');
        $actorEmployee = $user->employeeInActiveCompany();

        $leaveRequests = LeaveRequest::query()
            ->with(['employee.department:id,name', 'employee.position:id,name'])
            ->when(! $canSeeAll, function ($query) use ($actorEmployee): void {
                if ($actorEmployee === null) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $subordinateIds = $actorEmployee->directSubordinatesAt()->pluck('id')->all();
                $query->whereIn('employee_id', array_merge([$actorEmployee->id], $subordinateIds));
            })
            ->when($statusFilter !== '', fn ($q) => $q->where('approval_status', $statusFilter))
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('employee', fn ($eq) => $eq->where('name', 'ilike', "%{$search}%")->orWhere('employee_number', 'ilike', "%{$search}%"));
            })
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('attendance.leaves.index', [
            'leaveRequests' => $leaveRequests,
            'leaveTypes' => LeaveType::options(),
            'statusOptions' => ApprovalStatus::options(),
            'statusFilter' => $statusFilter,
            'search' => $search,
            'actorEmployee' => $actorEmployee,
        ]);
    }

    public function store(StoreLeaveRequest $request): RedirectResponse
    {
        $employee = $request->user()->employeeInActiveCompany();

        if ($employee === null) {
            return back()->withErrors(['leave' => 'Akun Anda belum tertaut ke data karyawan di perusahaan aktif.']);
        }

        $validated = $request->validated();

        try {
            $this->leaveRequestService->submit(
                employee: $employee,
                startDate: $validated['start_date'],
                endDate: $validated['end_date'],
                leaveType: LeaveType::from($validated['leave_type']),
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['start_date' => $exception->getMessage()]);
        }

        return redirect()
            ->route('leave-requests.index')
            ->with('status', 'Pengajuan cuti/izin berhasil dikirim dan menunggu persetujuan.');
    }

    public function decide(DecideLeaveRequest $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $decision = ApprovalStatus::from($request->validated('decision'));

        try {
            $this->leaveRequestService->decide(
                leaveRequest: $leaveRequest,
                decision: $decision,
                actor: $request->user(),
            );
        } catch (DomainException $exception) {
            return back()->withErrors(['leave' => $exception->getMessage()]);
        }

        $label = $decision === ApprovalStatus::Approved ? 'disetujui dan disinkronkan ke absensi' : 'ditolak';

        return redirect()
            ->route('leave-requests.index')
            ->with('status', "Pengajuan cuti/izin berhasil {$label}.");
    }
}
