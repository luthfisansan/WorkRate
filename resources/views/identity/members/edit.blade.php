@extends('layouts.app')

@section('title', 'Ubah Akses Anggota')

@section('content')
    <x-page-header
        title="Ubah Akses Anggota"
        subtitle="Perbarui status keanggotaan dan role untuk {{ $member->user->name }}."
    >
        <x-slot:actions>
            <a href="{{ route('company.members.index') }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Daftar
            </a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 720px;">
        <div class="pb-3 mb-3 border-bottom small">
            <div class="fw-semibold">{{ $member->user->name }}</div>
            <div class="text-muted">{{ $member->user->email }}</div>
        </div>

        <form method="POST" action="{{ route('company.members.update', $member) }}" novalidate>
            @csrf
            @method('PUT')

            <div class="mb-3">
                <label for="status" class="form-label fw-medium">
                    Status Keanggotaan <span class="text-danger" aria-hidden="true">*</span>
                </label>
                <select
                    name="status"
                    id="status"
                    class="form-select @error('status') is-invalid @enderror"
                    required
                >
                    <option value="active" @selected(old('status', $member->status) === 'active')>Aktif</option>
                    <option value="inactive" @selected(old('status', $member->status) === 'inactive')>Nonaktif</option>
                    <option value="suspended" @selected(old('status', $member->status) === 'suspended')>Ditangguhkan</option>
                </select>
                @error('status')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-4">
                <label class="form-label fw-medium d-block">Role Perusahaan</label>
                @php
                    $selectedRoleIds = array_map('intval', old('role_ids', $member->roles->pluck('id')->all()));
                @endphp
                <div class="row g-2">
                    @foreach ($roles as $role)
                        <div class="col-md-6">
                            <div class="form-check border rounded px-3 py-2 ps-4">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="role_ids[]"
                                    value="{{ $role->id }}"
                                    id="role_{{ $role->id }}"
                                    @checked(in_array($role->id, $selectedRoleIds, true))
                                >
                                <label class="form-check-label d-block" for="role_{{ $role->id }}">
                                    <span class="fw-medium">{{ $role->name }}</span>
                                    <span class="text-muted small d-block">{{ $role->code }}</span>
                                </label>
                            </div>
                        </div>
                    @endforeach
                </div>
                @error('role_ids.*')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="d-flex justify-content-end gap-2 pt-3 border-top">
                <a href="{{ route('company.members.index') }}" class="btn btn-outline-secondary">Batal</a>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
@endsection
