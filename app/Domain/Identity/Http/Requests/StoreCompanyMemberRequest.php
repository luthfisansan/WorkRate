<?php

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Models\CompanyUser;
use App\Domain\Identity\Models\User;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreCompanyMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('email')) {
            $updates['email'] = Str::lower(trim((string) $this->input('email')));
        }

        if ($this->has('existing_email')) {
            $updates['existing_email'] = Str::lower(trim((string) $this->input('existing_email')));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'mode' => ['required', Rule::in(['new_account', 'existing_user'])],
            'name' => ['required_if:mode,new_account', 'nullable', 'string', 'max:150'],
            'email' => [
                'required_if:mode,new_account',
                'nullable',
                'string',
                'email',
                'max:150',
                Rule::when(
                    $this->input('mode') === 'new_account',
                    [Rule::unique('users', 'email')],
                ),
            ],
            'password' => [
                'required_if:mode,new_account',
                'nullable',
                'string',
                'confirmed',
                Password::defaults(),
            ],
            'existing_email' => [
                'required_if:mode,existing_user',
                'nullable',
                'string',
                'email',
                'max:150',
                Rule::when(
                    $this->input('mode') === 'existing_user',
                    [Rule::exists('users', 'email')],
                ),
            ],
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

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('mode') !== 'existing_user' || $validator->errors()->has('existing_email')) {
                    return;
                }

                $user = User::query()->where('email', $this->input('existing_email'))->first();
                if ($user === null) {
                    return;
                }

                $alreadyMember = CompanyUser::forActiveCompany()
                    ->where('user_id', $user->id)
                    ->exists();

                if ($alreadyMember) {
                    $validator->errors()->add(
                        'existing_email',
                        'Pengguna dengan email tersebut sudah menjadi anggota perusahaan ini.'
                    );
                }
            },
        ];
    }
}
