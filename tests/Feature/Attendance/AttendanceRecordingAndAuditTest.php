<?php

namespace Tests\Feature\Attendance;

use App\Domain\Attendance\Contracts\LockedPeriodChecker;
use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Attendance\Models\AttendanceAudit;
use App\Domain\Attendance\Models\EmployeeSchedule;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class AttendanceRecordingAndAuditTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected Employee $empHrd;

    protected Employee $empWorker;

    protected User $hrdUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);

        $this->hrdUser = User::factory()->create(['email' => 'hrd@nusantara.test']);
        $this->assignCompanyRole($this->hrdUser, $this->companyA, RbacCatalog::ROLE_HRD);

        $this->inCompany($this->companyA, function (): void {
            $dept = Department::factory()->create();
            $pos = Position::factory()->create();

            $this->empHrd = Employee::factory()->forUser($this->hrdUser)->create([
                'department_id' => $dept->id,
                'position_id' => $pos->id,
                'employee_number' => 'EMP-HRD',
            ]);

            $this->empWorker = Employee::factory()->create([
                'user_id' => null,
                'name' => 'Siti Pekerja',
                'department_id' => $dept->id,
                'position_id' => $pos->id,
                'employee_number' => 'EMP-001',
            ]);
        });
    }

    public function test_editing_attendance_creates_attendance_audit_with_old_and_new_values_and_requires_reason(): void
    {
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-04-10',
                'status' => AttendanceStatus::Present->value,
                'check_in' => '2026-04-10T07:55',
                'check_out' => '2026-04-10T17:00',
                'notes' => 'Hadir pagi',
            ])
            ->assertRedirect();

        /** @var Attendance $attendance */
        $attendance = $this->inCompany($this->companyA, fn () => Attendance::query()
            ->where('employee_id', $this->empWorker->id)
            ->firstOrFail());

        $this->assertSame(AttendanceStatus::Present, $attendance->status);
        $this->assertDatabaseCount('attendance_audits', 0);

        // Edit tanpa alasan harus ditolak
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-04-10',
                'status' => AttendanceStatus::Late->value,
                'check_in' => '2026-04-10T08:30',
                'check_out' => '2026-04-10T17:10',
                'reason' => '',
            ])
            ->assertSessionHasErrors('attendance');

        // Edit dengan alasan wajib membuat baris attendance_audits dengan nilai lama dan baru
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-04-10',
                'status' => AttendanceStatus::Late->value,
                'check_in' => '2026-04-10T08:30',
                'check_out' => '2026-04-10T17:10',
                'notes' => 'Koreksi jam datang sesuai log resepsionis',
                'reason' => 'Koreksi jam datang sesuai buku tamu',
            ])
            ->assertRedirect(route('attendances.show', $attendance));

        /** @var AttendanceAudit $audit */
        $audit = $this->inCompany($this->companyA, fn () => AttendanceAudit::query()
            ->where('attendance_id', $attendance->id)
            ->firstOrFail());

        $this->assertSame($this->hrdUser->id, $audit->changed_by);
        $this->assertSame('Koreksi jam datang sesuai buku tamu', $audit->reason);
        $this->assertSame('present', $audit->old_values['status']);
        $this->assertSame('late', $audit->new_values['status']);
        $this->assertNotSame($audit->old_values['check_in'], $audit->new_values['check_in']);

        // Absensi tidak boleh dihapus permanen
        $this->expectException(DomainException::class);
        $this->inCompany($this->companyA, fn () => $attendance->delete());
    }

    public function test_late_tolerance_boundary_calculates_present_at_cutoff_and_late_after_cutoff(): void
    {
        $this->inCompany($this->companyA, function (): void {
            $schedule = WorkSchedule::factory()->create([
                'name' => 'Shift Pagi',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'late_tolerance_minutes' => 15,
            ]);

            EmployeeSchedule::factory()->create([
                'employee_id' => $this->empWorker->id,
                'work_schedule_id' => $schedule->id,
                'effective_from' => '2026-01-01',
                'effective_until' => null,
            ]);
        });

        // Tepat pada batas toleransi 08:15 -> Present
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-04-13',
                'status' => 'auto',
                'check_in' => '2026-04-13T08:15',
                'check_out' => '2026-04-13T17:00',
            ])
            ->assertRedirect();

        /** @var Attendance $onCutoff */
        $onCutoff = $this->inCompany($this->companyA, fn () => Attendance::query()
            ->where('employee_id', $this->empWorker->id)
            ->whereDate('attendance_date', '2026-04-13')
            ->firstOrFail());
        $this->assertSame(AttendanceStatus::Present, $onCutoff->status);

        // Melewati toleransi 1 menit (08:16) -> Late
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-04-14',
                'status' => 'auto',
                'check_in' => '2026-04-14T08:16',
                'check_out' => '2026-04-14T17:00',
            ])
            ->assertRedirect();

        /** @var Attendance $pastCutoff */
        $pastCutoff = $this->inCompany($this->companyA, fn () => Attendance::query()
            ->where('employee_id', $this->empWorker->id)
            ->whereDate('attendance_date', '2026-04-14')
            ->firstOrFail());
        $this->assertSame(AttendanceStatus::Late, $pastCutoff->status);
    }

    public function test_checkout_validation_and_cross_day_shift_rules(): void
    {
        $this->inCompany($this->companyA, function (): void {
            $regular = WorkSchedule::factory()->create([
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'late_tolerance_minutes' => 10,
            ]);
            $night = WorkSchedule::factory()->nightShift()->create([
                'start_time' => '22:00:00',
                'end_time' => '06:00:00',
                'late_tolerance_minutes' => 10,
            ]);

            EmployeeSchedule::factory()->create([
                'employee_id' => $this->empWorker->id,
                'work_schedule_id' => $regular->id,
                'effective_from' => '2026-04-01',
                'effective_until' => '2026-04-15',
            ]);

            EmployeeSchedule::factory()->create([
                'employee_id' => $this->empWorker->id,
                'work_schedule_id' => $night->id,
                'effective_from' => '2026-04-16',
                'effective_until' => null,
            ]);
        });

        // Check-out <= check-in ditolak
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-04-10',
                'status' => AttendanceStatus::Present->value,
                'check_in' => '2026-04-10T08:00',
                'check_out' => '2026-04-10T07:50',
            ])
            ->assertSessionHasErrors('attendance');

        // Jadwal reguler tidak boleh check-out melewati tanggal kerja
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-04-10',
                'status' => AttendanceStatus::Present->value,
                'check_in' => '2026-04-10T08:00',
                'check_out' => '2026-04-11T01:00',
            ])
            ->assertSessionHasErrors('attendance');

        // Jadwal shift lintas hari (22:00-06:00) mengizinkan check-out H+1
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-04-16',
                'status' => 'auto',
                'check_in' => '2026-04-16T22:05',
                'check_out' => '2026-04-17T06:00',
            ])
            ->assertRedirect();

        /** @var Attendance $nightAttendance */
        $nightAttendance = $this->inCompany($this->companyA, fn () => Attendance::query()
            ->where('employee_id', $this->empWorker->id)
            ->whereDate('attendance_date', '2026-04-16')
            ->firstOrFail());
        $this->assertSame(AttendanceStatus::Present, $nightAttendance->status);
    }

    public function test_bulk_attendance_records_multiple_employees_for_single_date(): void
    {
        $this->inCompany($this->companyA, function (): void {
            $this->actingAs($this->hrdUser)
                ->withSession(['active_company_id' => $this->companyA->id])
                ->post(route('attendances.bulk.store'), [
                    'attendance_date' => '2026-04-20',
                    'rows' => [
                        [
                            'employee_id' => $this->empHrd->id,
                            'status' => AttendanceStatus::Present->value,
                            'check_in' => '08:00',
                            'check_out' => '17:00',
                        ],
                        [
                            'employee_id' => $this->empWorker->id,
                            'status' => AttendanceStatus::Absent->value,
                            'notes' => 'Tanpa keterangan',
                        ],
                    ],
                ])
                ->assertRedirect(route('attendances.index', ['date' => '2026-04-20']));

            $this->assertDatabaseHas('attendances', [
                'company_id' => $this->companyA->id,
                'employee_id' => $this->empHrd->id,
                'status' => AttendanceStatus::Present->value,
            ]);
            $this->assertDatabaseHas('attendances', [
                'company_id' => $this->companyA->id,
                'employee_id' => $this->empWorker->id,
                'status' => AttendanceStatus::Absent->value,
            ]);
        });
    }

    public function test_locked_assessment_period_blocks_changes_unless_actor_has_override_permission(): void
    {
        $this->app->instance(LockedPeriodChecker::class, new class implements LockedPeriodChecker
        {
            public function isDateLocked(int $companyId, CarbonInterface|string $date): bool
            {
                return str_starts_with((string) $date, '2026-03-');
            }

            public function lockedPeriodName(int $companyId, CarbonInterface|string $date): ?string
            {
                return 'Q1 2026';
            }
        });

        // HRD standar tidak memiliki attendance.override_locked -> ditolak 403
        $this->actingAs($this->hrdUser)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-03-15',
                'status' => AttendanceStatus::Present->value,
                'check_in' => '2026-03-15T08:00',
                'check_out' => '2026-03-15T17:00',
                'reason' => 'Coba ubah periode terkunci',
            ])
            ->assertForbidden();

        // Company admin (memegang attendance.override_locked) dapat mengubah dan tercatat audit
        $this->actingAs($this->userA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('attendances.record'), [
                'employee_id' => $this->empWorker->id,
                'attendance_date' => '2026-03-15',
                'status' => AttendanceStatus::Present->value,
                'check_in' => '2026-03-15T08:00',
                'check_out' => '2026-03-15T17:00',
                'reason' => 'Override resmi koreksi Q1 2026',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendance_audits', [
            'company_id' => $this->companyA->id,
            'changed_by' => $this->userA->id,
            'reason' => 'Override resmi koreksi Q1 2026',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $this->companyA->id,
            'user_id' => $this->userA->id,
            'action' => 'attendance.locked_period_override',
        ]);
    }
}
