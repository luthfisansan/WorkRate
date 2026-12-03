<?php

namespace Database\Factories;

use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Models\EmployeeSupervisor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeSupervisor>
 */
class EmployeeSupervisorFactory extends Factory
{
    protected $model = EmployeeSupervisor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'supervisor_id' => Employee::factory(),
            'effective_from' => now()->subMonths(3)->toDateString(),
            'effective_until' => null,
        ];
    }
}
