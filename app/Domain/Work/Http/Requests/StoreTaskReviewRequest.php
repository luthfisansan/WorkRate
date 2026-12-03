<?php

namespace App\Domain\Work\Http\Requests;

use App\Domain\Work\Enums\TaskReviewResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review', $this->route('task')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'result' => ['required', Rule::enum(TaskReviewResult::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
