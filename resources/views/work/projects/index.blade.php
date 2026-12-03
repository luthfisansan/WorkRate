@extends('layouts.app')

@section('title', 'Proyek')

@section('content')
    <x-page-header
        title="Daftar Proyek"
        subtitle="Kelola proyek per departemen, anggota tim proyek, dan ringkasan task."
    >
        <x-slot:actions>
            @can('tasks.view')
                <a href="{{ route('tasks.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-kanban me-1" aria-hidden="true"></i>
                    Papan Task
                </a>
            @endcan
            @can('projects.manage')
                <a href="{{ route('projects.create') }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    Tambah Proyek
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('projects.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="q" class="form-label small fw-medium mb-1">Cari Nama atau Kode Proyek</label>
                <input
                    type="search"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Ketik nama atau kode proyek..."
                >
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label small fw-medium mb-1">Status Proyek</label>
                <select id="status" name="status" class="form-select form-select-sm">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $itemStatus)
                        <option value="{{ $itemStatus->value }}" @selected($status === $itemStatus->value)>
                            {{ $itemStatus->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Terapkan Filter</button>
                @if ($search !== '' || $status !== '')
                    <a href="{{ route('projects.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </div>
    </form>

    @if ($projects->isEmpty())
        <x-empty-state
            icon="bi-folder2-open"
            title="Belum ada proyek ditemukan"
            description="Buat proyek baru atau pastikan Anda tergabung sebagai anggota proyek."
        >
            @can('projects.manage')
                <x-slot:action>
                    <a href="{{ route('projects.create') }}" class="btn btn-sm btn-primary">
                        Tambah Proyek Pertama
                    </a>
                </x-slot:action>
            @endcan
        </x-empty-state>
    @else
        <div class="border rounded bg-white overflow-hidden">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-nowrap">Kode</th>
                            <th>Nama Proyek</th>
                            <th>Departemen</th>
                            <th>Status</th>
                            <th class="text-end">Anggota</th>
                            <th class="text-end">Task</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($projects as $project)
                            <tr>
                                <td class="tabular-nums fw-medium text-nowrap">{{ $project->code }}</td>
                                <td>
                                    <a href="{{ route('projects.show', $project) }}" class="fw-medium text-decoration-none">
                                        {{ $project->name }}
                                    </a>
                                    @if ($project->start_date || $project->end_date)
                                        <div class="text-muted small tabular-nums">
                                            {{ $project->start_date?->translatedFormat('d M Y') ?? '—' }}
                                            s/d
                                            {{ $project->end_date?->translatedFormat('d M Y') ?? '—' }}
                                        </div>
                                    @endif
                                </td>
                                <td class="small">{{ $project->department?->name ?? '—' }}</td>
                                <td>
                                    <span class="badge {{ $project->status->badgeClass() }}">
                                        {{ $project->status->label() }}
                                    </span>
                                </td>
                                <td class="text-end tabular-nums">{{ $project->members_count }}</td>
                                <td class="text-end tabular-nums">{{ $project->tasks_count }}</td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('projects.show', $project) }}" class="btn btn-sm btn-outline-primary text-nowrap">
                                            Detail
                                        </a>
                                        @can('update', $project)
                                            <a href="{{ route('projects.edit', $project) }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                                                Ubah
                                            </a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 px-3 py-2 border-top bg-light small">
                <span class="text-muted tabular-nums">
                    Menampilkan {{ $projects->firstItem() ?? 0 }}–{{ $projects->lastItem() ?? 0 }} dari {{ $projects->total() }} proyek
                </span>
                <div>
                    {{ $projects->links() }}
                </div>
            </div>
        </div>
    @endif
@endsection
