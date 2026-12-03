<?php

namespace App\Domain\Attendance\Http\Requests;

use App\Domain\Attendance\Enums\AttendanceStatus;
use App\Domain\Attendance\Models\Attendance;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('record', Attendance::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'attendance_date' => ['required', 'date'],
            'default_reason' => ['nullable', 'string', 'max:500'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.employee_id' => [
                'required',
                'integer',
                Rule::exists('employees', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
            ],
            'rows.*.status' => ['required', Rule::in(array_merge(['auto'], array_column(AttendanceStatus::cases(), 'value')))],
            'rows.*.check_in' => ['nullable', 'string', 'max:30'],
            'rows.*.check_out' => ['nullable', 'string', 'max:30'],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
            'rows.*.reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
