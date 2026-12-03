<?php

namespace App\Domain\Work\Http\Requests;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Enums\TaskComplexity;
use App\Domain\Work\Enums\TaskPriority;
use App\Domain\Work\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('task')) ?? false;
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
        /** @var Task $task */
        $task = $this->route('task');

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
                Rule::unique('tasks', 'task_code')->where('company_id', $companyId)->ignore($task->id),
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

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('effort_points')) {
                    return;
                }

                /** @var Task $task */
                $task = $this->route('task');
                $newEffort = number_format((float) $this->input('effort_points'), 2, '.', '');
                $assignedTotal = $task->totalAssignedPoints();

                if (bccomp($newEffort, $assignedTotal, 2) < 0) {
                    $validator->errors()->add(
                        'effort_points',
                        "Effort points ({$newEffort}) tidak boleh lebih kecil dari total poin kontribusi yang sudah dibagikan ({$assignedTotal})."
                    );
                }
            },
        ];
    }
}
