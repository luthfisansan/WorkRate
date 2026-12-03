<?php

namespace Database\Factories;

use App\Domain\Attendance\Models\EmployeeSchedule;
use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeSchedule>
 */
class EmployeeScheduleFactory extends Factory
{
    protected $model = EmployeeSchedule::class;

    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'work_schedule_id' => WorkSchedule::factory(),
            'effective_from' => now('Asia/Jakarta')->startOfYear()->toDateString(),
            'effective_until' => null,
        ];
    }
}
