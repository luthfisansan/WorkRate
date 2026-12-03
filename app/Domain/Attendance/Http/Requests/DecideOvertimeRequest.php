<?php

namespace App\Domain\Attendance\Http\Requests;

use App\Domain\Attendance\Enums\ApprovalStatus;
use App\Domain\Attendance\Models\OvertimeRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DecideOvertimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var OvertimeRequest|null $overtimeRequest */
        $overtimeRequest = $this->route('overtime_request');

        return $overtimeRequest !== null && ($this->user()?->can('approve', $overtimeRequest) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([ApprovalStatus::Approved->value, ApprovalStatus::Rejected->value])],
            'approved_minutes' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->input('decision') !== ApprovalStatus::Approved->value) {
                    return;
                }

                $approved = $this->input('approved_minutes');

                if ($approved === null || $approved === '') {
                    $validator->errors()->add('approved_minutes', 'Menit lembur yang disetujui wajib diisi saat menyetujui pengajuan.');

                    return;
                }

                /** @var OvertimeRequest $overtimeRequest */
                $overtimeRequest = $this->route('overtime_request');
                $requestedMinutes = $overtimeRequest->requestedMinutes();

                if ((int) $approved > $requestedMinutes) {
                    $validator->errors()->add(
                        'approved_minutes',
                        "Menit lembur yang disetujui ({$approved} menit) tidak boleh melebihi durasi pengajuan ({$requestedMinutes} menit).",
                    );
                }
            },
        ];
    }
}
