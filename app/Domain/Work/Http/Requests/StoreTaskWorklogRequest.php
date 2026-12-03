<?php

namespace App\Domain\Work\Http\Requests;

use App\Domain\Organization\Services\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreTaskWorklogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('logWorklog', $this->route('task')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $timezone = app(CompanyContext::class)->company()?->timezone ?? 'Asia/Jakarta';
        $today = CarbonImmutable::now($timezone)->toDateString();

        return [
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'work_date' => ['required', 'date', "before_or_equal:{$today}"],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
