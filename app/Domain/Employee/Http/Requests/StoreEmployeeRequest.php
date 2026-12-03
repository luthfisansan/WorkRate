<?php

namespace App\Domain\Employee\Http\Requests;

use App\Domain\Employee\Models\Employee;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Employee::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('employee_number')) {
            $this->merge([
                'employee_number' => Str::upper(trim((string) $this->input('employee_number'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'name' => ['required', 'string', 'max:150'],
            'employee_number' => [
                'required',
                'string',
                'max:50',
                Rule::unique('employees', 'employee_number')->where('company_id', $companyId),
            ],
            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('company_users', 'user_id')->where('company_id', $companyId),
                Rule::unique('employees', 'user_id')->where('company_id', $companyId),
            ],
            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')
                    ->where('company_id', $companyId)
                    ->whereNull('deleted_at'),
            ],
            'position_id' => [
                'required',
                'integer',
                Rule::exists('positions', 'id')
                    ->where('company_id', $companyId)
                    ->whereNull('deleted_at'),
            ],
            'join_date' => ['required', 'date'],
            'employment_status' => ['required', Rule::in(array_keys(Employee::statusLabels()))],
        ];
    }
}
