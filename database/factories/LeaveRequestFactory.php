<?php

namespace Database\Factories;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Enums\LeaveType;
use App\Domain\Attendance\Models\LeaveRequest;
use App\Domain\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    protected $model = LeaveRequest::class;

    public function definition(): array
    {
        $start = now('Asia/Jakarta')->addDays(2)->toDateString();

        return [
            'employee_id' => Employee::factory(),
            'start_date' => $start,
            'end_date' => $start,
            'leave_type' => LeaveType::Annual,
            'approval_status' => ApprovalStatus::Pending,
        ];
    }
}
