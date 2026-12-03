@extends('layouts.app')

@section('title', $project->name)

@section('content')
    <x-page-header
        :title="$project->name"
        :subtitle="'Kode: '.$project->code.' · '.$project->department?->name"
    >
        <x-slot:actions>
            <a href="{{ route('projects.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
            @can('tasks.view')
                <a href="{{ route('tasks.index', ['project_id' => $project->id]) }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-kanban me-1" aria-hidden="true"></i>
                    Lihat di Kanban
                </a>
            @endcan
            @can('create', \App\Domain\Work\Models\Task::class)
                <a href="{{ route('tasks.create', ['project_id' => $project->id]) }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    Tambah Task
                </a>
            @endcan
            @can('update', $project)
                <a href="{{ route('projects.edit', $project) }}" class="btn btn-sm btn-outline-secondary">Ubah</a>
            @endcan
            @can('delete', $project)
                <button
                    type="button"
                    class="btn btn-sm btn-outline-danger"
                    data-bs-toggle="modal"
                    data-bs-target="#deleteProjectModal"
                >
                    Hapus
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="border rounded bg-white p-3 mb-3">
                <h2 class="h6 mb-3">Informasi Proyek</h2>
                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted fw-normal">Kode</dt>
                    <dd class="col-7 tabular-nums fw-medium">{{ $project->code }}</dd>

                    <dt class="col-5 text-muted fw-normal">Departemen</dt>
                    <dd class="col-7">{{ $project->department?->name ?? '—' }}</dd>

                    <dt class="col-5 text-muted fw-normal">Status</dt>
                    <dd class="col-7">
                        <span class="badge {{ $project->status->badgeClass() }}">{{ $project->status->label() }}</span>
                    </dd>

                    <dt class="col-5 text-muted fw-normal">Periode</dt>
                    <dd class="col-7 tabular-nums">
                        {{ $project->start_date?->translatedFormat('d M Y') ?? '—' }}
                        s/d
                        {{ $project->end_date?->translatedFormat('d M Y') ?? '—' }}
                    </dd>

                    <dt class="col-5 text-muted fw-normal mb-0">Deskripsi</dt>
                    <dd class="col-7 mb-0 wr-prose">{{ $project->description ?? '—' }}</dd>
                </dl>
            </div>

            <div class="border rounded bg-white p-3">
                <h2 class="h6 mb-3">Anggota Proyek ({{ $project->members->count() }})</h2>

                @can('manageMembers', $project)
                    <form method="POST" action="{{ route('projects.members.store', $project) }}" class="pb-3 mb-3 border-bottom" novalidate>
                        @csrf
                        <div class="mb-2">
                            <label for="employee_id" class="form-label small fw-medium mb-1">Tambah Karyawan ke Proyek</label>
                            <select name="employee_id" id="employee_id" class="form-select form-select-sm @error('employee_id') is-invalid @enderror" required>
                                <option value="">Pilih karyawan...</option>
                                @foreach ($availableEmployees as $emp)
                                    <option value="{{ $emp->id }}" @selected((string) old('employee_id') === (string) $emp->id)>
                                        {{ $emp->name }} ({{ $emp->employee_number }} — {{ $emp->position?->name }})
                                    </option>
                                @endforeach
                            </select>
                            @error('employee_id')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="d-flex gap-2">
                            <select name="project_role" class="form-select form-select-sm" required>
                                @foreach ($projectRoleLabels as $roleKey => $roleLabel)
                                    <option value="{{ $roleKey }}">{{ $roleLabel }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm btn-primary text-nowrap">Tambah</button>
                        </div>
                    </form>
                @endcan

                @if ($project->members->isEmpty())
                    <p class="text-muted small mb-0">Belum ada anggota terdaftar pada proyek ini.</p>
                @else
                    <ul class="list-unstyled mb-0 small d-flex flex-column gap-2">
                        @foreach ($project->members as $member)
                            <li class="d-flex align-items-center justify-content-between border-bottom pb-2">
                                <div>
                                    <div class="fw-medium">{{ $member->employee->name }}</div>
                                    <div class="text-muted">
                                        {{ $member->employee->employee_number }} · {{ $projectRoleLabels[$member->project_role] ?? $member->project_role }}
                                    </div>
                                </div>
                                @can('manageMembers', $project)
                                    <form method="POST" action="{{ route('projects.members.destroy', [$project, $member]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap">Keluarkan</button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="col-lg-7">
            <div class="border rounded bg-white overflow-hidden">
                <div class="px-3 py-2 border-bottom bg-light d-flex align-items-center justify-content-between">
                    <h2 class="h6 mb-0">Daftar Task Proyek ({{ $project->tasks->count() }})</h2>
                </div>

                @if ($project->tasks->isEmpty())
                    <div class="p-3 text-muted small">
                        Belum ada task di proyek ini.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-nowrap">Kode</th>
                                    <th>Judul Task</th>
                                    <th>Status</th>
                                    <th class="text-end">Poin</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($project->tasks as $task)
                                    <tr>
                                        <td class="tabular-nums fw-medium text-nowrap">{{ $task->task_code }}</td>
                                        <td>
                                            <a href="{{ route('tasks.show', $task) }}" class="fw-medium text-decoration-none">
                                                {{ $task->title }}
                                            </a>
                                            <div class="text-muted small">
                                                {{ $task->assignments->map(fn ($a) => $a->employee->name)->implode(', ') ?: 'Belum di-assign' }}
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge {{ $task->status->badgeClass() }}">{{ $task->status->label() }}</span>
                                        </td>
                                        <td class="text-end tabular-nums">{{ number_format((float) $task->effort_points, 2, ',', '.') }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('tasks.show', $task) }}" class="btn btn-sm btn-outline-primary text-nowrap">Detail</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @can('delete', $project)
        @php
            $deleteProjectMsg = sprintf('Hapus proyek "%s" (%s)? Proyek yang masih memiliki task tidak dapat dihapus.', $project->name, $project->code);
        @endphp
        <x-confirm-modal
            id="deleteProjectModal"
            title="Hapus Proyek"
            :message="$deleteProjectMsg"
            :action="route('projects.destroy', $project)"
        />
    @endcan
@endsection
