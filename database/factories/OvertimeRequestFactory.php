<?php

namespace Database\Factories;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Models\OvertimeRequest;
use App\Domain\Employee\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OvertimeRequest>
 */
class OvertimeRequestFactory extends Factory
{
    protected $model = OvertimeRequest::class;

    public function definition(): array
    {
        $date = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        return [
            'employee_id' => Employee::factory(),
            'start_at' => CarbonImmutable::parse($date.' 18:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
            'end_at' => CarbonImmutable::parse($date.' 20:00:00', 'Asia/Jakarta')->setTimezone('UTC'),
            'approved_minutes' => null,
            'status' => ApprovalStatus::Pending,
        ];
    }
}
