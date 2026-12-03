<?php

namespace App\Domain\Organization\Http\Requests;

use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('department')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => Str::upper(trim((string) $this->input('code'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        /** @var Department $department */
        $department = $this->route('department');

        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('departments', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($department->id),
            ],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')
                    ->where('company_id', $companyId)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $parentId = $this->input('parent_id');

                if ($parentId === null || $parentId === '' || $validator->errors()->has('parent_id')) {
                    return;
                }

                /** @var Department $department */
                $department = $this->route('department');
                $parentInt = (int) $parentId;

                if ($parentInt === (int) $department->id) {
                    $validator->errors()->add('parent_id', 'Departemen tidak dapat menjadi induk bagi dirinya sendiri.');

                    return;
                }

                if (in_array($parentInt, $department->descendantIds(), true)) {
                    $validator->errors()->add('parent_id', 'Departemen induk tidak boleh berasal dari sub-departemen di bawahnya.');
                }
            },
        ];
    }
}
