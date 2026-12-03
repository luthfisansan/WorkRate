<?php

namespace Database\Factories;

use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    protected $model = Attendance::class;

    public function definition(): array
    {
        $date = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        return [
            'employee_id' => Employee::factory(),
            'attendance_date' => $date,
            'check_in' => CarbonImmutable::parse($date.' 08:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
            'check_out' => CarbonImmutable::parse($date.' 17:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
            'status' => AttendanceStatus::Present,
            'recorded_by' => User::factory(),
            'notes' => null,
        ];
    }
}
