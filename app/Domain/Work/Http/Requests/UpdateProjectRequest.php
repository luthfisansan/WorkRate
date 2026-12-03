<?php

namespace App\Domain\Work\Http\Requests;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Enums\ProjectStatus;
use App\Domain\Work\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('project')) ?? false;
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
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
            ],
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('projects', 'code')->where('company_id', $companyId)->ignore($project->id),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }
}
