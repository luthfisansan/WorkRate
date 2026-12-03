<?php

namespace App\Domain\Attendance\Http\Requests;

use App\Domain\Attendance\Models\WorkSchedule;
use App\Domain\Organization\Services\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var WorkSchedule|null $schedule */
        $schedule = $this->route('work_schedule');

        return $schedule !== null && ($this->user()?->can('update', $schedule) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        /** @var WorkSchedule $schedule */
        $schedule = $this->route('work_schedule');

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('work_schedules', 'name')
                    ->where('company_id', $companyId)
                    ->ignore($schedule->id),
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
