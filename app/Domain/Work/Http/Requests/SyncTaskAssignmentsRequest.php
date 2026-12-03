<?php

namespace App\Domain\Work\Http\Requests;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SyncTaskAssignmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assign', $this->route('task')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();

        return [
            'assignments' => ['nullable', 'array'],
            'assignments.*.employee_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('employees', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
            ],
            'assignments.*.contribution_points' => ['required', 'numeric', 'min:0', 'max:999999.99'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Task $task */
                $task = $this->route('task');
                $effortPoints = number_format((float) $task->effort_points, 2, '.', '');
                $total = '0.00';

                foreach ($this->input('assignments', []) as $row) {
                    $point = number_format((float) ($row['contribution_points'] ?? 0), 2, '.', '');
                    $total = bcadd($total, $point, 2);
                }

                if (bccomp($total, $effortPoints, 2) > 0) {
                    $validator->errors()->add(
                        'assignments',
                        "Total poin kontribusi ({$total}) melebihi effort points task ({$effortPoints})."
                    );
                }
            },
        ];
    }
}
