<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'status' => ['required', Rule::in([
                CompanyUser::STATUS_ACTIVE,
                CompanyUser::STATUS_INACTIVE,
                CompanyUser::STATUS_SUSPENDED,
            ])],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => [
                'integer',
                Rule::exists('roles', 'id')->where('company_id', $companyId),
            ],
        ];
    }
}
