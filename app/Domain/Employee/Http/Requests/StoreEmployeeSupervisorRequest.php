<?php

namespace App\Domain\Employee\Http\Requests;

use App\Domain\Employee\Models\Employee;
use App\Domain\Employee\Services\EmployeeSupervisorValidator;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreEmployeeSupervisorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('employee')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'supervisor_id' => [
                'required',
                'integer',
                Rule::exists('employees', 'id')
                    ->where('company_id', $companyId)
                    ->whereNull('deleted_at'),
            ],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['supervisor_id', 'effective_from', 'effective_until'])) {
                    return;
                }

                /** @var Employee $employee */
                $employee = $this->route('employee');
                $effectiveUntil = $this->input('effective_until');

                $violation = app(EmployeeSupervisorValidator::class)->findViolation(
                    employeeId: (int) $employee->id,
                    supervisorId: (int) $this->input('supervisor_id'),
                    effectiveFrom: (string) $this->input('effective_from'),
                    effectiveUntil: ($effectiveUntil !== null && $effectiveUntil !== '') ? (string) $effectiveUntil : null,
                );

                if ($violation !== null) {
                    $validator->errors()->add($violation['field'], $violation['message']);
                }
            },
        ];
    }
}
