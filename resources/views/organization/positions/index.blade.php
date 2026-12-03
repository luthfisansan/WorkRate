@extends('layouts.app')

@section('title', 'Jabatan')

@section('content')
    <x-page-header
        title="Daftar Jabatan"
        subtitle="Kelola master jabatan perusahaan untuk penempatan karyawan dan template penilaian."
    >
        <x-slot:actions>
            @can('organization.manage')
                <a href="{{ route('positions.create') }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    Tambah Jabatan
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('positions.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="q" class="form-label small fw-medium mb-1">Cari Nama atau Kode Jabatan</label>
                <input
                    type="search"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Ketik nama atau kode jabatan..."
                >
            </div>
            <div class="col-md-6 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Cari</button>
                @if ($search !== '')
                    <a href="{{ route('positions.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </div>
    </form>

    @if ($positions->isEmpty())
        <x-empty-state
            icon="bi-briefcase"
            title="Belum ada jabatan ditemukan"
            description="Tambahkan jabatan pertama atau ubah kata kunci pencarian Anda."
        >
            @can('organization.manage')
                <x-slot:action>
                    <a href="{{ route('positions.create') }}" class="btn btn-sm btn-primary">
                        Tambah Jabatan Pertama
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
                            <th>Nama Jabatan</th>
                            <th>Deskripsi</th>
                            <th class="text-end">Karyawan</th>
                            @can('organization.manage')
                                <th class="text-end">Aksi</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($positions as $position)
                            <tr>
                                <td class="tabular-nums fw-medium text-nowrap">{{ $position->code }}</td>
                                <td class="fw-medium">{{ $position->name }}</td>
                                <td class="text-muted small">{{ \Illuminate\Support\Str::limit($position->description ?? '—', 80) }}</td>
                                <td class="text-end tabular-nums">{{ $position->employees_count }}</td>
                                @can('organization.manage')
                                    <td class="text-end">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a href="{{ route('positions.edit', $position) }}" class="btn btn-sm btn-outline-primary text-nowrap">
                                                Ubah
                                            </a>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger text-nowrap"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deletePositionModal{{ $position->id }}"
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

            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 px-3 py-2 border-top bg-light small">
                <span class="text-muted tabular-nums">
                    Menampilkan {{ $positions->firstItem() ?? 0 }}–{{ $positions->lastItem() ?? 0 }} dari {{ $positions->total() }} jabatan
                </span>
                <div>
                    {{ $positions->links() }}
                </div>
            </div>
        </div>

        @can('organization.manage')
            @foreach ($positions as $position)
                @php
                    $deletePositionMessage = sprintf(
                        'Hapus jabatan "%s" (%s)? Jabatan yang masih dipakai oleh karyawan tidak dapat dihapus.',
                        $position->name,
                        $position->code,
                    );
                @endphp
                <x-confirm-modal
                    :id="'deletePositionModal'.$position->id"
                    title="Hapus Jabatan"
                    :message="$deletePositionMessage"
                    :action="route('positions.destroy', $position)"
                />
            @endforeach
        @endcan
    @endif
@endsection
