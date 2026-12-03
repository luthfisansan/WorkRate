<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Organization\Services\CompanyContext;
use App\Domain\Reporting\Services\AuditLogger;
use App\Domain\Work\Http\Requests\StoreTaskAttachmentRequest;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskAttachment;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskAttachmentController extends Controller
{
    public function store(
        StoreTaskAttachmentRequest $request,
        Task $task,
        CompanyContext $companyContext,
    ): RedirectResponse {
        $employee = $request->user()->employeeInActiveCompany();

        if ($employee === null) {
            return back()->with('error', 'Akun Anda belum tertaut dengan profil karyawan di perusahaan aktif.');
        }

        $file = $request->file('attachment');
        $companyId = $companyContext->id();
        $path = $file->store("company_{$companyId}/tasks/{$task->id}", 'local');

        DB::transaction(function () use ($task, $employee, $file, $path, $request): void {
            $attachment = TaskAttachment::query()->create([
                'task_id' => $task->id,
                'uploaded_by' => $employee->id,
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
            ]);

            AuditLogger::record(
                action: 'task_attachment.uploaded',
                auditable: $attachment,
                newValues: [
                    'task_id' => $task->id,
                    'original_name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                ],
                ipAddress: $request->ip(),
            );
        });

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Lampiran berhasil diunggah.');
    }

    public function download(Task $task, TaskAttachment $attachment): StreamedResponse
    {
        if ((int) $attachment->task_id !== (int) $task->id) {
            abort(404);
        }

        Gate::authorize('view', $task);

        if (! Storage::disk('local')->exists($attachment->file_path)) {
            abort(404, 'Berkas lampiran tidak ditemukan.');
        }

        return Storage::disk('local')->download($attachment->file_path, $attachment->original_name);
    }
}
