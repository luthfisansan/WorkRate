<?php

namespace App\Domain\Work\Http\Controllers;

use App\Domain\Work\Http\Requests\StoreTaskCommentRequest;
use App\Domain\Work\Models\Task;
use App\Domain\Work\Models\TaskComment;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class TaskCommentController extends Controller
{
    public function store(StoreTaskCommentRequest $request, Task $task): RedirectResponse
    {
        $employee = $request->user()->employeeInActiveCompany();

        if ($employee === null) {
            return back()->with('error', 'Akun Anda belum tertaut dengan profil karyawan di perusahaan aktif.');
        }

        TaskComment::query()->create([
            'task_id' => $task->id,
            'employee_id' => $employee->id,
            'comment' => $request->validated('comment'),
        ]);

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Komentar berhasil ditambahkan.');
    }
}
