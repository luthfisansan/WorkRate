@extends('layouts.app')

@section('title', 'Departemen')

@section('content')
    <x-page-header
        title="Struktur Departemen"
        subtitle="Hierarki unit kerja di perusahaan aktif beserta jumlah karyawan per departemen."
    >
        <x-slot:actions>
            @can('organization.manage')
                <a href="{{ route('departments.create') }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    Tambah Departemen
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('departments.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="q" class="form-label small fw-medium mb-1">Cari Nama atau Kode Departemen</label>
                <input
                    type="search"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Ketik nama atau kode departemen..."
                >
            </div>
            <div class="col-md-6 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Cari</button>
                @if ($search !== '')
                    <a href="{{ route('departments.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </div>
    </form>

    @if ($tree->isEmpty())
        <x-empty-state
            icon="bi-diagram-3"
            title="Belum ada departemen"
            description="Tambahkan departemen pertama untuk menyusun struktur organisasi perusahaan."
        >
            @can('organization.manage')
                <x-slot:action>
                    <a href="{{ route('departments.create') }}" class="btn btn-sm btn-primary">
                        Tambah Departemen Pertama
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
                            <th>Kode</th>
                            <th>Nama Departemen (Hierarki)</th>
                            <th>Departemen Induk</th>
                            <th class="text-end">Karyawan</th>
                            @can('organization.manage')
                                <th class="text-end">Aksi</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tree as $row)
                            @php
                                /** @var \App\Domain\Organization\Models\Department $department */
                                $department = $row['department'];
                                $depth = $row['depth'];
                            @endphp
                            <tr>
                                <td class="tabular-nums fw-medium text-nowrap">{{ $department->code }}</td>
                                <td>
                                    <div class="d-flex align-items-center" style="padding-left: {{ $depth * 1.5 }}rem;">
                                        @if ($depth > 0)
                                            <span class="text-muted me-2" aria-hidden="true">└─</span>
                                        @endif
                                        <span class="fw-medium">{{ $department->name }}</span>
                                    </div>
                                </td>
                                <td class="text-muted small">
                                    {{ $department->parent?->name ?? '— (Unit Utama)' }}
                                </td>
                                <td class="text-end tabular-nums">{{ $department->employees_count }}</td>
                                @can('organization.manage')
                                    <td class="text-end">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a href="{{ route('departments.edit', $department) }}" class="btn btn-sm btn-outline-primary text-nowrap">
                                                Ubah
                                            </a>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger text-nowrap"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteDepartmentModal{{ $department->id }}"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-3 py-2 border-top bg-light small text-muted tabular-nums">
                Total {{ $tree->count() }} departemen ditampilkan
            </div>
        </div>

        @can('organization.manage')
            @foreach ($tree as $row)
                @php
                    $department = $row['department'];
                    $deleteDeptMessage = sprintf(
                        'Hapus departemen "%s" (%s)? Departemen yang masih memiliki sub-departemen atau karyawan tidak dapat dihapus.',
                        $department->name,
                        $department->code,
                    );
                @endphp
                <x-confirm-modal
                    :id="'deleteDepartmentModal'.$department->id"
                    title="Hapus Departemen"
                    :message="$deleteDeptMessage"
                    :action="route('departments.destroy', $department)"
                />
            @endforeach
        @endcan
    @endif
@endsection
