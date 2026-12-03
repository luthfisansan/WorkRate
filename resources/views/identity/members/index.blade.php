@extends('layouts.app')

@section('title', 'Anggota & Akses Perusahaan')

@section('content')
    <x-page-header
        title="Anggota & Akses Perusahaan"
        subtitle="Kelola akun anggota perusahaan, status keanggotaan, dan penetapan role."
    >
        <x-slot:actions>
            @can('roles.manage')
                <a href="{{ route('company.roles.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>
                    Kelola Role
                </a>
            @endcan
            <a href="{{ route('company.members.create') }}" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                Tambah Anggota
            </a>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('company.members.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="q" class="form-label small fw-medium mb-1">Cari Nama atau Email</label>
                <input
                    type="search"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Ketik nama atau alamat email..."
                >
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label small fw-medium mb-1">Status Keanggotaan</label>
                <select id="status" name="status" class="form-select form-select-sm">
                    <option value="">Semua status</option>
                    <option value="active" @selected($status === 'active')>Aktif</option>
                    <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
                    <option value="suspended" @selected($status === 'suspended')>Ditangguhkan</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Terapkan Filter</button>
                @if ($search !== '' || $status !== '')
                    <a href="{{ route('company.members.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </div>

        @if ($search !== '' || $status !== '')
            <div class="d-flex flex-wrap gap-2 mt-2 pt-2 border-top small">
                <span class="text-muted">Filter aktif:</span>
                @if ($search !== '')
                    <span class="badge text-bg-light border text-dark">Pencarian: "{{ $search }}"</span>
                @endif
                @if ($status !== '')
                    <span class="badge text-bg-light border text-dark">Status: {{ $status }}</span>
                @endif
            </div>
        @endif
    </form>

    @if ($members->isEmpty())
        <x-empty-state
            icon="bi-people"
            title="Belum ada anggota ditemukan"
            description="Tambahkan anggota perusahaan baru atau ubah kata kunci pencarian dan filter Anda."
        >
            <x-slot:action>
                <a href="{{ route('company.members.create') }}" class="btn btn-sm btn-primary">
                    Tambah Anggota Pertama
                </a>
            </x-slot:action>
        </x-empty-state>
    @else
        <div class="border rounded bg-white overflow-hidden">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Anggota</th>
                            <th>Status</th>
                            <th>Role di Perusahaan</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($members as $member)
                            <tr>
                                <td>
                                    <div class="fw-medium">{{ $member->user->name }}</div>
                                    <div class="text-muted small">{{ $member->user->email }}</div>
                                </td>
                                <td>
                                    <x-status-badge :status="$member->status" />
                                </td>
                                <td>
                                    @forelse ($member->roles as $role)
                                        <span class="badge text-bg-light border text-dark me-1">{{ $role->name }}</span>
                                    @empty
                                        <span class="text-muted small">Belum ada role</span>
                                    @endforelse
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('company.members.edit', $member) }}" class="btn btn-sm btn-outline-primary text-nowrap">
                                        Ubah Akses
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 px-3 py-2 border-top bg-light small">
                <span class="text-muted tabular-nums">
                    Menampilkan {{ $members->firstItem() ?? 0 }}–{{ $members->lastItem() ?? 0 }} dari {{ $members->total() }} anggota
                </span>
                <div>
                    {{ $members->links() }}
                </div>
            </div>
        </div>
    @endif
@endsection
