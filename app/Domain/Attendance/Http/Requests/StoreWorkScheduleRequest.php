<?php

namespace App\Domain\Attendance\Http\Requests;

use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', WorkSchedule::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('work_schedules', 'name')->where('company_id', $companyId),
            ],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Nama jadwal kerja sudah digunakan pada perusahaan ini.',
            'end_time.different' => 'Jam selesai harus berbeda dengan jam mulai.',
        ];
    }
}
