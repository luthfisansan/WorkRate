<?php

namespace App\Domain\Work\Http\Requests;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Enums\TaskComplexity;
use App\Domain\Work\Enums\TaskPriority;
use App\Domain\Work\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Task::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('task_code')) {
            $this->merge([
                'task_code' => Str::upper(trim((string) $this->input('task_code'))),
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
            'project_id' => [
                'required',
                'integer',
                Rule::exists('projects', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
            ],
            'task_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('tasks', 'task_code')->where('company_id', $companyId),
            ],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'complexity' => ['required', Rule::enum(TaskComplexity::class)],
            'effort_points' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'due_at' => ['nullable', 'date'],
            'label_ids' => ['nullable', 'array'],
            'label_ids.*' => [
                'integer',
                Rule::exists('task_labels', 'id')->where('company_id', $companyId),
            ],
        ];
    }
}
