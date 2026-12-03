@extends('layouts.app')

@section('title', 'Ubah Role Perusahaan')

@section('content')
    <x-page-header
        title="Ubah Role: {{ $role->name }}"
        subtitle="Perubahan matriks permission langsung berlaku pada anggota yang memakai role ini."
    >
        <x-slot:actions>
            <a href="{{ route('company.roles.index') }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Daftar
            </a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4">
        <form method="POST" action="{{ route('company.roles.update', $role) }}" novalidate>
            @csrf
            @method('PUT')
            @include('identity.roles._form', ['submitLabel' => 'Simpan Perubahan'])
        </form>
    </div>
@endsection
