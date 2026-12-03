@extends('layouts.app')

@section('title', 'Tambah Departemen')

@section('content')
    <x-page-header
        title="Tambah Departemen"
        subtitle="Tambahkan unit departemen baru pada perusahaan aktif."
    >
        <x-slot:actions>
            <a href="{{ route('departments.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 720px;">
        <form method="POST" action="{{ route('departments.store') }}" novalidate>
            @csrf
            @include('organization.departments._form', ['submitLabel' => 'Simpan Departemen'])
        </form>
    </div>
@endsection
