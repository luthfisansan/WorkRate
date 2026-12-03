@extends('layouts.app')

@section('title', 'Tambah Anggota Perusahaan')

@section('content')
    <x-page-header
        title="Tambah Anggota Perusahaan"
        subtitle="Buat akun baru untuk pengguna atau tautkan akun yang sudah terdaftar ke perusahaan aktif."
    >
        <x-slot:actions>
            <a href="{{ route('company.members.index') }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Daftar
            </a>
        </x-slot:actions>
    </x-page-header>

    <div
        class="border rounded bg-white p-3 p-md-4"
        style="max-width: 720px;"
        x-data="{ mode: @js(old('mode', 'new_account')) }"
    >
        @if ($errors->any())
            <div class="alert alert-danger small mb-3" role="alert">
                Periksa kembali isian formulir di bawah ini.
            </div>
        @endif

        <form method="POST" action="{{ route('company.members.store') }}" novalidate>
            @csrf

            <div class="mb-4">
                <label class="form-label fw-medium d-block">
                    Cara Penambahan Anggota <span class="text-danger" aria-hidden="true">*</span>
                </label>
                <div class="btn-group w-100" role="group" aria-label="Mode penambahan anggota">
                    <input
                        type="radio"
                        class="btn-check"
                        name="mode"
                        id="mode_new"
                        value="new_account"
                        x-model="mode"
                        @checked(old('mode', 'new_account') === 'new_account')
                    >
                    <label class="btn btn-outline-primary" for="mode_new">Buat Akun Baru</label>

                    <input
                        type="radio"
                        class="btn-check"
                        name="mode"
                        id="mode_existing"
                        value="existing_user"
                        x-model="mode"
                        @checked(old('mode') === 'existing_user')
                    >
                    <label class="btn btn-outline-primary" for="mode_existing">Pilih Akun yang Sudah Ada</label>
                </div>
            </div>

            <div x-show="mode === 'new_account'" x-cloak>
                <x-form-field
                    name="name"
                    label="Nama Lengkap"
                    :required="true"
                    placeholder="Contoh: Siti Rahmawati"
                    x-bind:disabled="mode !== 'new_account'"
                />

                <x-form-field
                    name="email"
                    type="email"
                    label="Alamat Email"
                    :required="true"
                    placeholder="siti@perusahaan.co.id"
                    x-bind:disabled="mode !== 'new_account'"
                />

                <div class="row g-3">
                    <div class="col-md-6">
                        <x-form-field
                            name="password"
                            type="password"
                            label="Kata Sandi Awal"
                            :required="true"
                            help="Minimal 8 karakter."
                            x-bind:disabled="mode !== 'new_account'"
                        />
                    </div>
                    <div class="col-md-6">
                        <x-form-field
                            name="password_confirmation"
                            type="password"
                            label="Konfirmasi Kata Sandi"
                            :required="true"
                            x-bind:disabled="mode !== 'new_account'"
                        />
                    </div>
                </div>
            </div>

            <div x-show="mode === 'existing_user'" x-cloak>
                <x-form-field
                    name="existing_email"
                    type="email"
                    label="Alamat Email Akun Terdaftar"
                    :required="true"
                    placeholder="Masukkan email akun yang sudah terdaftar"
                    help="Masukkan alamat email persis dari akun yang sudah ada untuk menautkannya ke perusahaan ini."
                    x-bind:disabled="mode !== 'existing_user'"
                />
            </div>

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
                    <option value="active" @selected(old('status', 'active') === 'active')>Aktif</option>
                    <option value="inactive" @selected(old('status') === 'inactive')>Nonaktif</option>
                    <option value="suspended" @selected(old('status') === 'suspended')>Ditangguhkan</option>
                </select>
                @error('status')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-4">
                <label class="form-label fw-medium d-block">Tetapkan Role Perusahaan</label>
                @php
                    $oldRoles = array_map('intval', old('role_ids', []));
                @endphp
                <div class="row g-2">
                    @forelse ($roles as $role)
                        <div class="col-md-6">
                            <div class="form-check border rounded px-3 py-2 ps-4">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="role_ids[]"
                                    value="{{ $role->id }}"
                                    id="role_{{ $role->id }}"
                                    @checked(in_array($role->id, $oldRoles, true))
                                >
                                <label class="form-check-label d-block" for="role_{{ $role->id }}">
                                    <span class="fw-medium">{{ $role->name }}</span>
                                    <span class="text-muted small d-block">{{ $role->code }}</span>
                                </label>
                            </div>
                        </div>
                    @empty
                        <div class="col-12">
                            <p class="text-muted small mb-0">Belum ada role tersedia di perusahaan ini.</p>
                        </div>
                    @endforelse
                </div>
                @error('role_ids')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                @error('role_ids.*')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="d-flex justify-content-end gap-2 pt-3 border-top">
                <a href="{{ route('company.members.index') }}" class="btn btn-outline-secondary">Batal</a>
                <button type="submit" class="btn btn-primary">Simpan Anggota</button>
            </div>
        </form>
    </div>
@endsection
