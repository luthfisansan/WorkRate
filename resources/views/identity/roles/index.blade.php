@extends('layouts.app')

@section('title', 'Role & Permission Perusahaan')

@section('content')
    <x-page-header
        title="Role & Permission Perusahaan"
        subtitle="Kelola daftar role milik perusahaan aktif beserta izin per modul."
    >
        <x-slot:actions>
            @can('users.manage')
                <a href="{{ route('company.members.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-person-badge me-1" aria-hidden="true"></i>
                    Anggota Perusahaan
                </a>
            @endcan
            <a href="{{ route('company.roles.create') }}" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                Tambah Role
            </a>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('company.roles.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="q" class="form-label small fw-medium mb-1">Cari Nama atau Kode Role</label>
                <input
                    type="search"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Ketik nama atau kode role..."
                >
            </div>
            <div class="col-md-6 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Cari</button>
                @if ($search !== '')
                    <a href="{{ route('company.roles.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </div>
    </form>

    @if ($roles->isEmpty())
        <x-empty-state
            icon="bi-shield-lock"
            title="Belum ada role ditemukan"
            description="Tambahkan role pertama untuk mengatur izin anggota di perusahaan ini."
        >
            <x-slot:action>
                <a href="{{ route('company.roles.create') }}" class="btn btn-sm btn-primary">
                    Tambah Role Pertama
                </a>
            </x-slot:action>
        </x-empty-state>
    @else
        <div class="border rounded bg-white overflow-hidden">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Nama Role</th>
                            <th>Kode</th>
                            <th class="text-end">Jumlah Permission</th>
                            <th class="text-end">Anggota</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($roles as $role)
                            <tr>
                                <td class="fw-medium">{{ $role->name }}</td>
                                <td class="text-muted small">{{ $role->code }}</td>
                                <td class="text-end tabular-nums">{{ $role->permissions_count }}</td>
                                <td class="text-end tabular-nums">{{ $role->company_users_count }}</td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('company.roles.edit', $role) }}" class="btn btn-sm btn-outline-primary">
                                            Ubah
                                        </a>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal"
                                            data-bs-target="#deleteRoleModal{{ $role->id }}"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 px-3 py-2 border-top bg-light small">
                <span class="text-muted tabular-nums">
                    Menampilkan {{ $roles->firstItem() ?? 0 }}–{{ $roles->lastItem() ?? 0 }} dari {{ $roles->total() }} role
                </span>
                <div>
                    {{ $roles->links() }}
                </div>
            </div>
        </div>

        @foreach ($roles as $role)
            @php
                $deleteRoleMessage = sprintf('Hapus role "%s" dari perusahaan ini? Aksi ini tidak dapat dibatalkan.', $role->name);
            @endphp
            <x-confirm-modal
                :id="'deleteRoleModal'.$role->id"
                title="Hapus Role"
                :message="$deleteRoleMessage"
                :action="route('company.roles.destroy', $role)"
            />
        @endforeach
    @endif
@endsection
