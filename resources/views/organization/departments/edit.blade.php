@extends('layouts.app')

@section('title', 'Ubah Departemen')

@section('content')
    <x-page-header
        title="Ubah Departemen: {{ $department->name }}"
        subtitle="Perbarui nama, kode, atau departemen induk."
    >
        <x-slot:actions>
            <a href="{{ route('departments.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 720px;">
        <form method="POST" action="{{ route('departments.update', $department) }}" novalidate>
            @csrf
            @method('PUT')
            @include('organization.departments._form', ['submitLabel' => 'Simpan Perubahan'])
        </form>
    </div>
@endsection
