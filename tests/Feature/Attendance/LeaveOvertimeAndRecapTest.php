<?php

namespace Tests\Feature\Attendance;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Enums\LeaveType;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Attendance\Services\AttendanceSummaryService;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class LeaveOvertimeAndRecapTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $employeeUser;

    protected User $hrdUser;

    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdUser = User::factory()->create(['email' => 'hrd-a@nusantara.test']);
        $this->employeeUser = User::factory()->create(['email' => 'staff-a@nusantara.test']);

        $this->assignCompanyRole($this->hrdUser, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->employeeUser, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);

        $this->inCompany($this->companyA, function (): void {
            $dept = Department::factory()->create();
            $pos = Position::factory()->create();

            $this->employee = Employee::factory()->forUser($this->employeeUser)->create([
                'name' => 'Rudi Karyawan',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
                'employee_number' => 'EMP-STAFF',
            ]);
        });
    }

    public function test_approved_leave_syncs_to_attendance_and_is_not_counted_as_absent_in_recap(): void
    {
        $this->inCompany($this->companyA, function (): void {
            // Simulasi hari tersebut sempat tercatat absent sebelum cuti disetujui
            Attendance::factory()->create([
                'employee_id' => $this->employee->id,
                'attendance_date' => '2026-05-06',
                'check_in' => null,
                'check_out' => null,
                'status' => AttendanceStatus::Absent,
                'recorded_by' => $this->hrdUser->id,
            ]);
        });

        $this->actingAs($this->employeeUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('leave-requests.store'), [
                'start_date' => '2026-05-06',
                'end_date' => '2026-05-07',
                'leave_type' => LeaveType::Annual->value,
            ])
            ->assertRedirect(route('leave-requests.index'));

        /** @var LeaveRequest $leaveRequest */
        $leaveRequest = $this->inCompany($this->companyA, fn () => LeaveRequest::query()
            ->where('employee_id', $this->employee->id)
            ->firstOrFail());
        $this->assertSame(ApprovalStatus::Pending, $leaveRequest->approval_status);

        // HRD menyetujui cuti
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('leave-requests.decide', $leaveRequest), [
                'decision' => ApprovalStatus::Approved->value,
            ])
            ->assertRedirect(route('leave-requests.index'));

        $leaveRequest->refresh();
        $this->assertSame(ApprovalStatus::Approved, $leaveRequest->approval_status);

        $this->assertDatabaseHas('attendances', [
            'company_id' => $this->companyA->id,
            'employee_id' => $this->employee->id,
            'attendance_date' => '2026-05-06',
            'status' => AttendanceStatus::Leave->value,
        ]);
        $this->assertDatabaseHas('attendances', [
            'company_id' => $this->companyA->id,
            'employee_id' => $this->employee->id,
            'attendance_date' => '2026-05-07',
            'status' => AttendanceStatus::Leave->value,
        ]);

        // Rekap bulanan tidak menghitung tanggal cuti approved sebagai absent
        $summary = $this->inCompany($this->companyA, fn () => app(AttendanceSummaryService::class)->forEmployeeInMonth($this->employee->id, 2026, 5));
        $this->assertSame(0, $summary['absent_days']);
        $this->assertSame(2, $summary['leave_days']);
    }

    public function test_overtime_approved_minutes_cannot_exceed_requested_duration_and_only_approved_counts(): void
    {
        // Ajukan lembur 2 jam (120 menit)
        $this->actingAs($this->employeeUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('overtime-requests.store'), [
                'start_at' => '2026-05-10T18:00',
                'end_at' => '2026-05-10T20:00',
            ])
            ->assertRedirect(route('overtime-requests.index'));

        /** @var OvertimeRequest $overtime */
        $overtime = $this->inCompany($this->companyA, fn () => OvertimeRequest::query()
            ->where('employee_id', $this->employee->id)
            ->firstOrFail());
        $this->assertSame(120, $overtime->requestedMinutes());
        $this->assertNull($overtime->approved_minutes);

        // Menyetujui > 120 menit (mis. 150 menit) harus ditolak
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('overtime-requests.decide', $overtime), [
                'decision' => ApprovalStatus::Approved->value,
                'approved_minutes' => 150,
            ])
            ->assertSessionHasErrors('approved_minutes');

        $overtime->refresh();
        $this->assertSame(ApprovalStatus::Pending, $overtime->status);

        // Menyetujui <= 120 menit (mis. 90 menit) berhasil
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('overtime-requests.decide', $overtime), [
                'decision' => ApprovalStatus::Approved->value,
                'approved_minutes' => 90,
                'notes' => 'Sesuai log pekerjaan malam',
            ])
            ->assertRedirect(route('overtime-requests.index'));

        $overtime->refresh();
        $this->assertSame(ApprovalStatus::Approved, $overtime->status);
        $this->assertSame(90, $overtime->approved_minutes);
        $this->assertDatabaseHas('overtime_approvals', [
            'company_id' => $this->companyA->id,
            'overtime_request_id' => $overtime->id,
            'approver_id' => $this->hrdUser->id,
            'decision' => ApprovalStatus::Approved->value,
        ]);

        // Tambah pengajuan kedua yang masih pending (tidak boleh ikut terhitung) dan yang ditolak
        $summary = $this->inCompany($this->companyA, function () {
            OvertimeRequest::factory()->create([
                'employee_id' => $this->employee->id,
                'start_at' => '2026-05-11 11:00:00',
                'end_at' => '2026-05-11 13:00:00',
                'approved_minutes' => null,
                'status' => ApprovalStatus::Pending,
            ]);
            OvertimeRequest::factory()->create([
                'employee_id' => $this->employee->id,
                'start_at' => '2026-05-12 11:00:00',
                'end_at' => '2026-05-12 13:00:00',
                'approved_minutes' => null,
                'status' => ApprovalStatus::Rejected,
            ]);

            return app(AttendanceSummaryService::class)->forEmployeeInMonth($this->employee->id, 2026, 5);
        });

        $this->assertSame(90, $summary['approved_overtime_minutes']);
    }

    public function test_monthly_summary_service_aggregates_all_attendance_metrics(): void
    {
        $this->inCompany($this->companyA, function (): void {
            Attendance::factory()->create([
                'employee_id' => $this->employee->id,
                'attendance_date' => '2026-06-01',
                'status' => AttendanceStatus::Present,
                'recorded_by' => $this->hrdUser->id,
            ]);
            Attendance::factory()->create([
                'employee_id' => $this->employee->id,
                'attendance_date' => '2026-06-02',
                'status' => AttendanceStatus::Late,
                'recorded_by' => $this->hrdUser->id,
            ]);
            Attendance::factory()->create([
                'employee_id' => $this->employee->id,
                'attendance_date' => '2026-06-03',
                'status' => AttendanceStatus::Absent,
                'check_in' => null,
                'check_out' => null,
                'recorded_by' => $this->hrdUser->id,
            ]);
            Attendance::factory()->create([
                'employee_id' => $this->employee->id,
                'attendance_date' => '2026-06-04',
                'status' => AttendanceStatus::Permit,
                'check_in' => null,
                'check_out' => null,
                'recorded_by' => $this->hrdUser->id,
            ]);
            Attendance::factory()->create([
                'employee_id' => $this->employee->id,
                'attendance_date' => '2026-06-05',
                'status' => AttendanceStatus::Holiday,
                'check_in' => null,
                'check_out' => null,
                'recorded_by' => $this->hrdUser->id,
            ]);

            $summary = app(AttendanceSummaryService::class)->forEmployeeInMonth($this->employee->id, 2026, 6);

            $this->assertSame(1, $summary['present_days']);
            $this->assertSame(1, $summary['late_days']);
            $this->assertSame(2, $summary['attended_days']);
            $this->assertSame(1, $summary['absent_days']);
            $this->assertSame(1, $summary['leave_days']);
            $this->assertSame(1, $summary['holiday_days']);
            $this->assertSame(0, $summary['approved_overtime_minutes']);
        });
    }
}
