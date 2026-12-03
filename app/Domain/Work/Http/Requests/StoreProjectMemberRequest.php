<?php

namespace App\Domain\Work\Http\Requests;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\ProjectMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageMembers', $this->route('project')) ?? false;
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
            'employee_id' => [
                'required',
                'integer',
                Rule::exists('employees', 'id')->where('company_id', $companyId)->whereNull('deleted_at'),
                Rule::unique('project_members', 'employee_id')
                    ->where('company_id', $companyId)
                    ->where('project_id', $project->id),
            ],
            'project_role' => ['required', Rule::in(array_keys(ProjectMember::roleLabels()))],
        ];
    }
}
