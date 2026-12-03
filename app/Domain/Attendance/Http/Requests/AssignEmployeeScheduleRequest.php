<?php

namespace App\Domain\Attendance\Http\Requests;

use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Attendance\Services\EmployeeScheduleValidator;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AssignEmployeeScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assign', WorkSchedule::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'employee_id' => [
                'required',
                'integer',
                Rule::exists('employees', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
            ],
            'work_schedule_id' => [
                'required',
                'integer',
                Rule::exists('work_schedules', 'id')->where('company_id', $companyId),
            ],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $violation = app(EmployeeScheduleValidator::class)->findViolation(
                    employeeId: (int) $this->input('employee_id'),
                    effectiveFrom: (string) $this->input('effective_from'),
                    effectiveUntil: $this->filled('effective_until') ? (string) $this->input('effective_until') : null,
                );

                if ($violation !== null) {
                    $validator->errors()->add($violation['field'], $violation['message']);
                }
            },
        ];
    }
}
