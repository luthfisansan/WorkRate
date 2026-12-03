@extends('layouts.app')

@section('title', $task->task_code.' — '.$task->title)

@section('content')
    <x-page-header
        :title="$task->task_code.' · '.$task->title"
        :subtitle="'Proyek: '.$task->project->name.' · Dibuat oleh '.$task->creator->name"
    >
        <x-slot:actions>
            <a href="{{ route('tasks.index', ['project_id' => $task->project_id]) }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Kanban
            </a>
            @can('update', $task)
                <a href="{{ route('tasks.edit', $task) }}" class="btn btn-sm btn-outline-primary">Ubah Detail</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="border rounded bg-white p-3 mb-3">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h2 class="h6 mb-0">Ringkasan Task</h2>
                    <span class="badge {{ $task->status->badgeClass() }}">{{ $task->status->label() }}</span>
                </div>

                <dl class="row mb-3 small">
                    <dt class="col-5 text-muted fw-normal">Prioritas</dt>
                    <dd class="col-7">
                        <span class="badge {{ $task->priority->badgeClass() }}">{{ $task->priority->label() }}</span>
                    </dd>

                    <dt class="col-5 text-muted fw-normal">Kompleksitas</dt>
                    <dd class="col-7">{{ $task->complexity->label() }}</dd>

                    <dt class="col-5 text-muted fw-normal">Effort Points</dt>
                    <dd class="col-7 tabular-nums fw-semibold">
                        {{ number_format((float) $task->effort_points, 2, ',', '.') }}
                        <span class="text-muted fw-normal">
                            (terbagi: {{ number_format((float) $totalAssignedPoints, 2, ',', '.') }})
                        </span>
                    </dd>

                    <dt class="col-5 text-muted fw-normal">Tenggat</dt>
                    <dd class="col-7 tabular-nums">{{ $task->due_at?->translatedFormat('d M Y H:i') ?? '—' }}</dd>

                    <dt class="col-5 text-muted fw-normal">Selesai Pada</dt>
                    <dd class="col-7 tabular-nums">{{ $task->completed_at?->translatedFormat('d M Y H:i') ?? '—' }}</dd>

                    <dt class="col-5 text-muted fw-normal mb-0">Total Worklog</dt>
                    <dd class="col-7 mb-0 tabular-nums">{{ $totalWorklogMinutes }} menit</dd>
                </dl>

                @if ($task->labels->isNotEmpty())
                    <div class="d-flex flex-wrap gap-1 mb-3">
                        @foreach ($task->labels as $label)
                            <span class="badge text-bg-light border text-dark">{{ $label->name }}</span>
                        @endforeach
                    </div>
                @endif

                <div class="pt-3 border-top small wr-prose">
                    <div class="text-muted mb-1">Deskripsi</div>
                    <div>{{ $task->description ?: 'Tidak ada deskripsi tambahan.' }}</div>
                </div>

                @can('changeStatus', $task)
                    @if ($allowedNextStatuses !== [])
                        <div class="pt-3 mt-3 border-top">
                            <div class="small fw-medium mb-2">
                                @if ($task->status === \App\Domain\Work\Enums\TaskStatus::Done)
                                    Buka Kembali Task (Reopen Reviewer)
                                @else
                                    Ubah Status Task
                                @endif
                            </div>

                            @error('status')
                                <div class="alert alert-danger small py-2 mb-2">{{ $message }}</div>
                            @enderror

                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($allowedNextStatuses as $nextStatus)
                                    <form method="POST" action="{{ route('tasks.status.update', $task) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $nextStatus->value }}">
                                        <button type="submit" class="btn btn-sm btn-outline-primary">
                                            {{ $nextStatus->label() }}
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endcan
            </div>

            <div class="border rounded bg-white p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 mb-0">Assignee &amp; Poin Kontribusi</h2>
                    @can('assign', $task)
                        @if ($task->assignments->isNotEmpty())
                            <form method="POST" action="{{ route('tasks.assignments.split', $task) }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap">
                                    Bagi Rata
                                </button>
                            </form>
                        @endif
                    @endcan
                </div>

                @if ($task->assignments->isEmpty())
                    <p class="text-muted small mb-3">Belum ada karyawan yang ditugaskan ke task ini.</p>
                @else
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Karyawan</th>
                                    <th class="text-end">Poin</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($task->assignments as $assignment)
                                    <tr>
                                        <td>
                                            <div class="fw-medium small">{{ $assignment->employee->name }}</div>
                                            <div class="text-muted small">
                                                {{ $assignment->employee->employee_number }} · {{ $assignment->employee->position?->name }}
                                            </div>
                                        </td>
                                        <td class="text-end tabular-nums fw-medium">
                                            {{ number_format((float) $assignment->contribution_points, 2, ',', '.') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @can('assign', $task)
                    @php
                        $initialAssignments = old('assignments') ?? $task->assignments->map(fn ($a) => [
                            'employee_id' => $a->employee_id,
                            'contribution_points' => (string) $a->contribution_points,
                        ])->values()->all();
                    @endphp
                    <div
                        class="pt-3 border-top"
                        x-data="{
                            rows: @js($initialAssignments),
                            maxPoints: {{ (float) $task->effort_points }},
                            addRow() {
                                this.rows.push({ employee_id: '', contribution_points: '0.00' });
                            },
                            removeRow(index) {
                                this.rows.splice(index, 1);
                            },
                            totalPoints() {
                                return this.rows.reduce((sum, r) => sum + (parseFloat(r.contribution_points) || 0), 0);
                            }
                        }"
                    >
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <span class="small fw-medium">Atur Penugasan &amp; Poin</span>
                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" @click="addRow()">
                                + Tambah Baris
                            </button>
                        </div>

                        @error('assignments')
                            <div class="alert alert-danger small py-2">{{ $message }}</div>
                        @enderror
                        @error('assignments.*')
                            <div class="alert alert-danger small py-2">{{ $message }}</div>
                        @enderror

                        <form method="POST" action="{{ route('tasks.assignments.sync', $task) }}">
                            @csrf
                            <template x-for="(row, index) in rows" :key="index">
                                <div class="row g-2 align-items-center mb-2">
                                    <div class="col-12 col-sm-6 col-lg-12 col-xl-6">
                                        <select
                                            :name="'assignments[' + index + '][employee_id]'"
                                            x-model="row.employee_id"
                                            class="form-select form-select-sm"
                                            required
                                        >
                                            <option value="">Pilih karyawan...</option>
                                            @foreach ($employees as $emp)
                                                <option value="{{ $emp->id }}">
                                                    {{ $emp->name }} ({{ $emp->employee_number }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-8 col-sm-4 col-lg-8 col-xl-4">
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            :name="'assignments[' + index + '][contribution_points]'"
                                            x-model="row.contribution_points"
                                            class="form-control form-control-sm text-end tabular-nums"
                                            required
                                        >
                                    </div>
                                    <div class="col-4 col-sm-2 col-lg-4 col-xl-2 text-end">
                                        <button type="button" class="btn btn-sm btn-outline-danger" @click="removeRow(index)" aria-label="Hapus baris">
                                            <i class="bi bi-x" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </template>

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 small mt-2 pt-2 border-top">
                                <span
                                    class="tabular-nums"
                                    :class="totalPoints() > maxPoints ? 'text-danger fw-semibold' : 'text-muted'"
                                >
                                    Total: <span x-text="totalPoints().toFixed(2)"></span> / {{ number_format((float) $task->effort_points, 2, '.', '') }}
                                </span>
                                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Simpan Penugasan</button>
                            </div>
                        </form>
                    </div>
                @endcan
            </div>
        </div>

        <div class="col-lg-7" x-data="{ tab: 'komentar' }">
            <div class="border rounded bg-white">
                <div class="px-3 pt-2 border-bottom bg-light">
                    <ul class="nav nav-tabs border-bottom-0 small" role="tablist">
                        <li class="nav-item">
                            <button type="button" class="nav-link" :class="{ active: tab === 'komentar' }" @click="tab = 'komentar'">
                                Komentar ({{ $task->comments->count() }})
                            </button>
                        </li>
                        <li class="nav-item">
                            <button type="button" class="nav-link" :class="{ active: tab === 'worklog' }" @click="tab = 'worklog'">
                                Worklog ({{ $task->worklogs->count() }})
                            </button>
                        </li>
                        <li class="nav-item">
                            <button type="button" class="nav-link" :class="{ active: tab === 'lampiran' }" @click="tab = 'lampiran'">
                                Lampiran ({{ $task->attachments->count() }})
                            </button>
                        </li>
                        <li class="nav-item">
                            <button type="button" class="nav-link" :class="{ active: tab === 'review' }" @click="tab = 'review'">
                                Review ({{ $task->reviews->count() }})
                            </button>
                        </li>
                        <li class="nav-item">
                            <button type="button" class="nav-link" :class="{ active: tab === 'riwayat' }" @click="tab = 'riwayat'">
                                Riwayat ({{ $task->statusHistories->count() }})
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="p-3">
                    <div x-show="tab === 'komentar'">
                        @can('comment', $task)
                            <form method="POST" action="{{ route('tasks.comments.store', $task) }}" class="mb-3 pb-3 border-bottom">
                                @csrf
                                <label for="comment" class="form-label small fw-medium">Tulis Komentar</label>
                                <textarea name="comment" id="comment" rows="2" class="form-control mb-2 @error('comment') is-invalid @enderror" required>{{ old('comment') }}</textarea>
                                @error('comment')
                                    <div class="invalid-feedback d-block mb-2">{{ $message }}</div>
                                @enderror
                                <div class="d-flex justify-content-end">
                                    <button type="submit" class="btn btn-sm btn-primary">Kirim Komentar</button>
                                </div>
                            </form>
                        @endcan

                        @forelse ($task->comments as $comment)
                            <div class="border-bottom pb-2 mb-2 small">
                                <div class="d-flex justify-content-between text-muted mb-1">
                                    <span class="fw-medium text-dark">{{ $comment->employee->name }}</span>
                                    <span class="tabular-nums">{{ $comment->created_at?->translatedFormat('d M Y H:i') }}</span>
                                </div>
                                <div class="wr-prose">{{ $comment->comment }}</div>
                            </div>
                        @empty
                            <p class="text-muted small mb-0">Belum ada komentar pada task ini.</p>
                        @endforelse
                    </div>

                    <div x-show="tab === 'worklog'" x-cloak>
                        @can('logWorklog', $task)
                            <form method="POST" action="{{ route('tasks.worklogs.store', $task) }}" class="mb-3 pb-3 border-bottom">
                                @csrf
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <x-form-field name="work_date" type="date" label="Tanggal Kerja" :value="now()->toDateString()" :required="true" />
                                    </div>
                                    <div class="col-md-4">
                                        <x-form-field name="duration_minutes" type="number" min="1" label="Durasi (menit)" :required="true" placeholder="60" />
                                    </div>
                                    <div class="col-md-4">
                                        <x-form-field name="description" label="Catatan Kerja" placeholder="Ringkasan aktivitas..." />
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end">
                                    <button type="submit" class="btn btn-sm btn-primary">Catat Worklog</button>
                                </div>
                            </form>
                        @else
                            <p class="text-muted small mb-3 pb-2 border-bottom">
                                Hanya karyawan yang di-assign ke task ini (dengan izin worklog) yang dapat mencatat worklog.
                            </p>
                        @endcan

                        @if ($task->worklogs->isEmpty())
                            <p class="text-muted small mb-0">Belum ada worklog tercatat.</p>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Karyawan</th>
                                            <th class="text-nowrap">Tanggal</th>
                                            <th>Catatan</th>
                                            <th class="text-end">Durasi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($task->worklogs as $worklog)
                                            <tr>
                                                <td class="small fw-medium">{{ $worklog->employee->name }}</td>
                                                <td class="small tabular-nums text-nowrap">{{ $worklog->work_date->translatedFormat('d M Y') }}</td>
                                                <td class="small text-muted">{{ $worklog->description ?? '—' }}</td>
                                                <td class="small text-end tabular-nums text-nowrap">{{ $worklog->duration_minutes }} mnt</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <div x-show="tab === 'lampiran'" x-cloak>
                        @can('attach', $task)
                            <form method="POST" action="{{ route('tasks.attachments.store', $task) }}" enctype="multipart/form-data" class="mb-3 pb-3 border-bottom">
                                @csrf
                                <label for="attachment" class="form-label small fw-medium">Unggah Lampiran Privat (maks. 10 MB)</label>
                                <div class="d-flex gap-2">
                                    <input type="file" name="attachment" id="attachment" class="form-control form-control-sm @error('attachment') is-invalid @enderror" required>
                                    <button type="submit" class="btn btn-sm btn-primary text-nowrap">Unggah</button>
                                </div>
                                @error('attachment')
                                    <div class="invalid-feedback d-block mt-1">{{ $message }}</div>
                                @enderror
                            </form>
                        @endcan

                        @if ($task->attachments->isEmpty())
                            <p class="text-muted small mb-0">Belum ada lampiran pada task ini.</p>
                        @else
                            <ul class="list-unstyled mb-0 small d-flex flex-column gap-2">
                                @foreach ($task->attachments as $attachment)
                                    <li class="d-flex align-items-center justify-content-between border-bottom pb-2">
                                        <div>
                                            <div class="fw-medium">{{ $attachment->original_name }}</div>
                                            <div class="text-muted">
                                                Diunggah oleh {{ $attachment->uploader->name }} · {{ $attachment->mime_type }}
                                            </div>
                                        </div>
                                        <a href="{{ route('tasks.attachments.download', [$task, $attachment]) }}" class="btn btn-sm btn-outline-primary text-nowrap">
                                            Unduh
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div x-show="tab === 'review'" x-cloak>
                        @can('review', $task)
                            <form method="POST" action="{{ route('tasks.reviews.store', $task) }}" class="mb-3 pb-3 border-bottom">
                                @csrf
                                <div class="mb-2">
                                    <label for="result" class="form-label small fw-medium">Hasil Review</label>
                                    <select name="result" id="result" class="form-select form-select-sm @error('result') is-invalid @enderror" required>
                                        @foreach ($reviewResults as $reviewResult)
                                            <option value="{{ $reviewResult->value }}">{{ $reviewResult->label() }}</option>
                                        @endforeach
                                    </select>
                                    @error('result')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="mb-2">
                                    <label for="notes" class="form-label small fw-medium">Catatan Review</label>
                                    <textarea name="notes" id="notes" rows="2" class="form-control">{{ old('notes') }}</textarea>
                                </div>
                                <div class="d-flex justify-content-end">
                                    <button type="submit" class="btn btn-sm btn-primary">Simpan Review</button>
                                </div>
                            </form>
                        @else
                            <p class="text-muted small mb-3 pb-2 border-bottom">
                                Review hanya dapat diberikan oleh supervisor karyawan yang ditugaskan atau pengguna dengan izin review task.
                            </p>
                        @endcan

                        @forelse ($task->reviews as $review)
                            <div class="border-bottom pb-2 mb-2 small">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="fw-medium">{{ $review->reviewer->name }}</span>
                                    <span class="badge {{ $review->result->badgeClass() }}">{{ $review->result->label() }}</span>
                                </div>
                                <div class="text-muted wr-prose">{{ $review->notes ?: 'Tanpa catatan.' }}</div>
                            </div>
                        @empty
                            <p class="text-muted small mb-0">Belum ada review untuk task ini.</p>
                        @endforelse
                    </div>

                    <div x-show="tab === 'riwayat'" x-cloak>
                        @if ($task->statusHistories->isEmpty())
                            <p class="text-muted small mb-0">Belum ada riwayat perubahan status.</p>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-nowrap">Waktu</th>
                                            <th>Status Lama</th>
                                            <th>Status Baru</th>
                                            <th>Pelaku</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($task->statusHistories as $history)
                                            <tr>
                                                <td class="small tabular-nums text-nowrap">{{ $history->changed_at?->translatedFormat('d M Y H:i') }}</td>
                                                <td class="small">{{ $history->old_status?->label() ?? '— (Baru)' }}</td>
                                                <td class="small fw-medium">{{ $history->new_status->label() }}</td>
                                                <td class="small">{{ $history->changer->name }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
