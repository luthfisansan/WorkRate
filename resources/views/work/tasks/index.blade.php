@extends('layouts.app')

@section('title', 'Papan Task')

@section('content')
    <x-page-header
        title="Papan Task (Kanban)"
        subtitle="Pantau progres pekerjaan per status, filter berdasarkan proyek, assignee, dan prioritas."
    >
        <x-slot:actions>
            @can('projects.view')
                <a href="{{ route('projects.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-folder2-open me-1" aria-hidden="true"></i>
                    Daftar Proyek
                </a>
            @endcan
            @can('create', \App\Domain\Work\Models\Task::class)
                <a href="{{ route('tasks.create', array_filter(['project_id' => $projectId])) }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    Tambah Task
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('tasks.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-6 col-lg-3">
                <label for="q" class="form-label small fw-medium mb-1">Cari Kode atau Judul</label>
                <input
                    type="search"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Ketik kode atau judul task..."
                >
            </div>
            <div class="col-md-6 col-lg-3">
                <label for="project_id" class="form-label small fw-medium mb-1">Proyek</label>
                <select id="project_id" name="project_id" class="form-select form-select-sm">
                    <option value="">Semua proyek</option>
                    @foreach ($projects as $proj)
                        <option value="{{ $proj->id }}" @selected((string) $projectId === (string) $proj->id)>
                            {{ $proj->name }} ({{ $proj->code }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-lg-2">
                <label for="assignee_id" class="form-label small fw-medium mb-1">Assignee</label>
                <select id="assignee_id" name="assignee_id" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach ($employees as $emp)
                        <option value="{{ $emp->id }}" @selected((string) $assigneeId === (string) $emp->id)>
                            {{ $emp->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-lg-2">
                <label for="priority" class="form-label small fw-medium mb-1">Prioritas</label>
                <select id="priority" name="priority" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach ($priorities as $itemPriority)
                        <option value="{{ $itemPriority->value }}" @selected($priority === $itemPriority->value)>
                            {{ $itemPriority->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-lg-2">
                <label for="status" class="form-label small fw-medium mb-1">Status</label>
                <select id="status" name="status" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach ($statuses as $itemStatus)
                        <option value="{{ $itemStatus->value }}" @selected($statusFilter === $itemStatus->value)>
                            {{ $itemStatus->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top small">
            <span class="text-muted tabular-nums">Menampilkan {{ $totalTasks }} task</span>
            <div class="d-flex align-items-center gap-2">
                @if ($search !== '' || $projectId || $assigneeId || $priority !== '' || $statusFilter !== '')
                    <a href="{{ route('tasks.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Terapkan Filter</button>
            </div>
        </div>
    </form>

    @if ($totalTasks === 0)
        <x-empty-state
            icon="bi-kanban"
            title="Belum ada task yang sesuai"
            description="Buat task baru atau ubah kriteria filter papan task Anda."
        >
            @can('create', \App\Domain\Work\Models\Task::class)
                <x-slot:action>
                    <a href="{{ route('tasks.create') }}" class="btn btn-sm btn-primary">Tambah Task Pertama</a>
                </x-slot:action>
            @endcan
        </x-empty-state>
    @else
        <div class="wr-kanban-board">
            @foreach ($boardColumns as $column)
                @php
                    /** @var \App\Domain\Work\Enums\TaskStatus $colStatus */
                    $colStatus = $column['status'];
                    $colTasks = $column['tasks'];
                @endphp
                <section class="wr-kanban-column" aria-label="Kolom {{ $colStatus->label() }}">
                    <div class="d-flex align-items-center justify-content-between mb-2 px-1">
                        <span class="badge {{ $colStatus->badgeClass() }}">{{ $colStatus->label() }}</span>
                        <span class="text-muted small tabular-nums fw-semibold">{{ $colTasks->count() }}</span>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        @forelse ($colTasks as $task)
                            <a href="{{ route('tasks.show', $task) }}" class="wr-kanban-card text-decoration-none text-dark">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                    <span class="text-muted small tabular-nums fw-medium">{{ $task->task_code }}</span>
                                    <span class="badge {{ $task->priority->badgeClass() }}">{{ $task->priority->label() }}</span>
                                </div>

                                <div class="fw-semibold small mb-2">{{ $task->title }}</div>

                                @if ($task->labels->isNotEmpty())
                                    <div class="d-flex flex-wrap gap-1 mb-2">
                                        @foreach ($task->labels as $label)
                                            <span class="badge text-bg-light border text-dark">{{ $label->name }}</span>
                                        @endforeach
                                    </div>
                                @endif

                                <div class="d-flex align-items-center justify-content-between small text-muted pt-2 border-top">
                                    <span class="text-truncate" style="max-width: 150px;">
                                        {{ $task->assignments->map(fn ($a) => $a->employee->name)->implode(', ') ?: 'Belum di-assign' }}
                                    </span>
                                    <span class="tabular-nums text-nowrap">
                                        {{ $task->due_at?->translatedFormat('d M Y') ?? 'Tanpa tenggat' }}
                                    </span>
                                </div>
                            </a>
                        @empty
                            <div class="text-muted small text-center py-3">Kosong</div>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>
    @endif
@endsection
