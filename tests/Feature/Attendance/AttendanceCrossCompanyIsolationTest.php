<?php

namespace Tests\Feature\Attendance;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\EmployeeSchedule;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class AttendanceCrossCompanyIsolationTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected User $hrdA;

    protected User $employeeUserA;

    protected Employee $empA;

    protected Employee $empB;

    protected Attendance $attendanceB;

    protected LeaveRequest $leaveB;

    protected OvertimeRequest $overtimeB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);

        $this->hrdA = User::factory()->create(['email' => 'hrd-iso-a@nusantara.test']);
        $this->employeeUserA = User::factory()->create(['email' => 'emp-iso-a@nusantara.test']);

        $this->assignCompanyRole($this->hrdA, $this->companyA, RbacCatalog::ROLE_HRD);
        $this->assignCompanyRole($this->employeeUserA, $this->companyA, RbacCatalog::ROLE_EMPLOYEE);
        $this->assignCompanyRole($this->userB, $this->companyB, RbacCatalog::ROLE_HRD);

        $this->inCompany($this->companyA, function (): void {
            $deptA = Department::factory()->create();
            $posA = Position::factory()->create();
            $this->empA = Employee::factory()->forUser($this->employeeUserA)->create([
                'department_id' => $deptA->id,
                'position_id' => $posA->id,
            ]);
        });

        $this->inCompany($this->companyB, function (): void {
            $deptB = Department::factory()->create();
            $posB = Position::factory()->create();
            $this->empB = Employee::factory()->forUser($this->userB)->create([
                'name' => 'Karyawan Perusahaan B',
                'department_id' => $deptB->id,
                'position_id' => $posB->id,
            ]);

            $this->attendanceB = Attendance::factory()->create([
                'employee_id' => $this->empB->id,
                'attendance_date' => '2026-04-21',
                'recorded_by' => $this->userB->id,
            ]);

            $this->leaveB = LeaveRequest::factory()->create([
                'employee_id' => $this->empB->id,
            ]);

            $this->overtimeB = OvertimeRequest::factory()->create([
                'employee_id' => $this->empB->id,
            ]);
        });
    }

    public function test_hrd_company_a_cannot_record_view_or_decide_company_b_attendance_leave_or_overtime(): void
    {
        // HRD Perusahaan A tidak bisa mencatat absensi untuk karyawan Perusahaan B
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empB->id,
                'attendance_date' => '2026-04-22',
                'status' => AttendanceStatus::Present->value,
                'check_in' => '2026-04-22T08:00',
                'check_out' => '2026-04-22T17:00',
            ])
            ->assertSessionHasErrors('employee_id');

        // HRD Perusahaan A tidak bisa melihat detail absensi Perusahaan B (404 terisolasi)
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('attendances.show', $this->attendanceB))
            ->assertNotFound();

        // Data Perusahaan B tidak muncul di daftar absensi Perusahaan A
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('attendances.index', ['date' => '2026-04-21']))
            ->assertOk()
            ->assertDontSee('Karyawan Perusahaan B');

        // HRD Perusahaan A tidak bisa menyetujui cuti atau lembur Perusahaan B
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('leave-requests.decide', $this->leaveB), [
                'decision' => ApprovalStatus::Approved->value,
            ])
            ->assertNotFound();

        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->patch(route('overtime-requests.decide', $this->overtimeB), [
                'decision' => ApprovalStatus::Approved->value,
                'approved_minutes' => 60,
            ])
            ->assertNotFound();

        // Karyawan tanpa permission attendance.record ditolak 403
        $this->actingAs($this->employeeUserA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empA->id,
                'attendance_date' => '2026-04-22',
                'status' => AttendanceStatus::Present->value,
                'check_in' => '2026-04-22T08:00',
                'check_out' => '2026-04-22T17:00',
            ])
            ->assertForbidden();
    }

    public function test_overlapping_employee_schedules_are_rejected_and_consecutive_periods_succeed(): void
    {
        [$schedule1, $schedule2] = $this->inCompany($this->companyA, function (): array {
            $s1 = WorkSchedule::factory()->create(['name' => 'Shift A']);
            $s2 = WorkSchedule::factory()->create(['name' => 'Shift B']);

            EmployeeSchedule::factory()->create([
                'employee_id' => $this->empA->id,
                'work_schedule_id' => $s1->id,
                'effective_from' => '2026-01-01',
                'effective_until' => '2026-06-30',
            ]);

            return [$s1, $s2];
        });

        // Periode tumpang tindih lewat form request ditolak
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('work-schedules.assign'), [
                'employee_id' => $this->empA->id,
                'work_schedule_id' => $schedule2->id,
                'effective_from' => '2026-06-15',
                'effective_until' => '2026-12-31',
            ])
            ->assertSessionHasErrors('effective_from');

        // Periode berurutan tanpa tumpang tindih berhasil
        $this->actingAs($this->hrdA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('work-schedules.assign'), [
                'employee_id' => $this->empA->id,
                'work_schedule_id' => $schedule2->id,
                'effective_from' => '2026-07-01',
                'effective_until' => null,
            ])
            ->assertRedirect(route('work-schedules.index'));

        $this->inCompany($this->companyA, function () use ($schedule1, $schedule2): void {
            $this->assertSame($schedule1->id, $this->empA->scheduleAt('2026-06-30')->id);
            $this->assertSame($schedule2->id, $this->empA->scheduleAt('2026-07-01')->id);

            // Di level model juga menolak overlap langsung
            $this->expectException(DomainException::class);
            EmployeeSchedule::factory()->create([
                'employee_id' => $this->empA->id,
                'work_schedule_id' => $schedule1->id,
                'effective_from' => '2026-08-01',
                'effective_until' => '2026-08-31',
            ]);
        });
    }

    public function test_database_composite_fk_rejects_cross_company_attendance(): void
    {
        $this->expectException(QueryException::class);

        DB::table('attendances')->insert([
            'company_id' => $this->companyA->id,
            'employee_id' => $this->empB->id,
            'attendance_date' => '2026-04-28',
            'status' => AttendanceStatus::Present->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
