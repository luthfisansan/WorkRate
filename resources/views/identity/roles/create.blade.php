@extends('layouts.app')

@section('title', 'Tambah Role Perusahaan')

@section('content')
    <x-page-header
        title="Tambah Role Perusahaan"
        subtitle="Buat role khusus perusahaan aktif dan atur matriks permission-nya."
    >
        <x-slot:actions>
            <a href="{{ route('company.roles.index') }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Daftar
            </a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4">
        <form method="POST" action="{{ route('company.roles.store') }}" novalidate>
            @csrf
            @include('identity.roles._form', ['submitLabel' => 'Simpan Role'])
        </form>
    </div>
@endsection
