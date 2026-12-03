<?php

namespace App\Domain\Attendance\Http\Requests;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Models\LeaveRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var LeaveRequest|null $leaveRequest */
        $leaveRequest = $this->route('leave_request');

        return $leaveRequest !== null && ($this->user()?->can('approve', $leaveRequest) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([ApprovalStatus::Approved->value, ApprovalStatus::Rejected->value])],
        ];
    }
}
