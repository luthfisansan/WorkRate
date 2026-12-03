<?php

namespace Tests\Feature\Employee;

use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class EmployeeSupervisorTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    protected Department $deptA;

    protected Position $posA;

    protected Employee $empA;

    protected Employee $empB;

    protected Employee $empC;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTwoCompanies(withRbac: true);
        $this->assignCompanyRole($this->userA, $this->companyA, RbacCatalog::ROLE_HRD);

        $this->inCompany($this->companyA, function (): void {
            $this->deptA = Department::factory()->create();
            $this->posA = Position::factory()->create();

            $this->empA = Employee::factory()->create([
                'name' => 'Andi Bawahan',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'employee_number' => 'EMP-A',
            ]);
            $this->empB = Employee::factory()->create([
                'name' => 'Budi Supervisor',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'employee_number' => 'EMP-B',
            ]);
            $this->empC = Employee::factory()->create([
                'name' => 'Citra Direktur',
                'department_id' => $this->deptA->id,
                'position_id' => $this->posA->id,
                'employee_number' => 'EMP-C',
            ]);
        });
    }

    public function test_employee_cannot_be_assigned_as_own_supervisor(): void
    {
        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('employees.show', $this->empA))
            ->post(route('employees.supervisors.store', $this->empA), [
                'supervisor_id' => $this->empA->id,
                'effective_from' => '2026-01-01',
                'effective_until' => null,
            ])
            ->assertRedirect(route('employees.show', $this->empA))
            ->assertSessionHasErrors(['supervisor_id']);

        $this->expectException(DomainException::class);

        $this->inCompany($this->companyA, fn () => EmployeeSupervisor::query()->create([
            'employee_id' => $this->empA->id,
            'supervisor_id' => $this->empA->id,
            'effective_from' => '2026-01-01',
        ]));
    }

    public function test_supervisor_cycle_is_rejected_for_direct_and_indirect_chains(): void
    {
        // empA -> supervisor empB
        $this->inCompany($this->companyA, function (): void {
            EmployeeSupervisor::query()->create([
                'employee_id' => $this->empA->id,
                'supervisor_id' => $this->empB->id,
                'effective_from' => '2026-01-01',
                'effective_until' => null,
            ]);
        });

        // Siklus 2 level: empB -> empA ditolak
        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('employees.show', $this->empB))
            ->post(route('employees.supervisors.store', $this->empB), [
                'supervisor_id' => $this->empA->id,
                'effective_from' => '2026-02-01',
                'effective_until' => null,
            ])
            ->assertSessionHasErrors(['supervisor_id']);

        // Tambahkan empB -> empC, lalu siklus 3 level: empC -> empA ditolak
        $this->inCompany($this->companyA, function (): void {
            EmployeeSupervisor::query()->create([
                'employee_id' => $this->empB->id,
                'supervisor_id' => $this->empC->id,
                'effective_from' => '2026-01-01',
                'effective_until' => null,
            ]);
        });

        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('employees.show', $this->empC))
            ->post(route('employees.supervisors.store', $this->empC), [
                'supervisor_id' => $this->empA->id,
                'effective_from' => '2026-02-01',
                'effective_until' => null,
            ])
            ->assertSessionHasErrors(['supervisor_id']);

        $this->expectException(DomainException::class);

        $this->inCompany($this->companyA, fn () => EmployeeSupervisor::query()->create([
            'employee_id' => $this->empC->id,
            'supervisor_id' => $this->empA->id,
            'effective_from' => '2026-02-01',
        ]));
    }

    public function test_overlapping_periods_are_rejected_and_consecutive_periods_succeed(): void
    {
        $this->inCompany($this->companyA, function (): void {
            EmployeeSupervisor::query()->create([
                'employee_id' => $this->empA->id,
                'supervisor_id' => $this->empB->id,
                'effective_from' => '2026-01-01',
                'effective_until' => '2026-06-30',
            ]);
        });

        // Tumpang tindih di bulan Juni ditolak
        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('employees.show', $this->empA))
            ->post(route('employees.supervisors.store', $this->empA), [
                'supervisor_id' => $this->empC->id,
                'effective_from' => '2026-06-15',
                'effective_until' => null,
            ])
            ->assertSessionHasErrors(['effective_from']);

        // Periode berurutan mulai 2026-07-01 diterima
        $this->actingInCompany($this->userA, $this->companyA)
            ->post(route('employees.supervisors.store', $this->empA), [
                'supervisor_id' => $this->empC->id,
                'effective_from' => '2026-07-01',
                'effective_until' => null,
            ])
            ->assertRedirect(route('employees.show', $this->empA));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'employee_supervisor.assigned',
            'company_id' => $this->companyA->id,
        ]);
    }

    public function test_supervisor_at_and_direct_subordinates_at_return_expected_employees(): void
    {
        $this->inCompany($this->companyA, function (): void {
            EmployeeSupervisor::query()->create([
                'employee_id' => $this->empA->id,
                'supervisor_id' => $this->empB->id,
                'effective_from' => '2026-01-01',
                'effective_until' => '2026-06-30',
            ]);
            EmployeeSupervisor::query()->create([
                'employee_id' => $this->empA->id,
                'supervisor_id' => $this->empC->id,
                'effective_from' => '2026-07-01',
                'effective_until' => null,
            ]);
            EmployeeSupervisor::query()->create([
                'employee_id' => $this->empB->id,
                'supervisor_id' => $this->empC->id,
                'effective_from' => '2026-01-01',
                'effective_until' => null,
            ]);

            $this->assertSame($this->empB->id, $this->empA->supervisorAt('2026-03-15')?->id);
            $this->assertSame($this->empC->id, $this->empA->supervisorAt('2026-08-01')?->id);
            $this->assertNull($this->empA->supervisorAt('2025-12-31'));

            $subordinatesInMarch = $this->empB->directSubordinatesAt('2026-03-15')->pluck('id')->all();
            $this->assertSame([$this->empA->id], $subordinatesInMarch);

            $subordinatesInAugust = $this->empC->directSubordinatesAt('2026-08-01')->pluck('id')->all();
            $this->assertEqualsCanonicalizing([$this->empA->id, $this->empB->id], $subordinatesInAugust);
        });
    }

    public function test_cross_company_supervisor_is_rejected_by_validation_and_database_fk(): void
    {
        $empOtherCompany = $this->inCompany($this->companyB, function (): Employee {
            $deptB = Department::factory()->create();
            $posB = Position::factory()->create();

            return Employee::factory()->create([
                'department_id' => $deptB->id,
                'position_id' => $posB->id,
            ]);
        });

        $this->actingInCompany($this->userA, $this->companyA)
            ->from(route('employees.show', $this->empA))
            ->post(route('employees.supervisors.store', $this->empA), [
                'supervisor_id' => $empOtherCompany->id,
                'effective_from' => '2026-01-01',
            ])
            ->assertSessionHasErrors(['supervisor_id']);

        $this->expectException(QueryException::class);

        DB::table('employee_supervisors')->insert([
            'company_id' => $this->companyA->id,
            'employee_id' => $this->empA->id,
            'supervisor_id' => $empOtherCompany->id,
            'effective_from' => '2026-01-01',
            'effective_until' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
