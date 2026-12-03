@extends('layouts.app')

@section('title', 'Tambah Karyawan')

@section('content')
    <x-page-header
        title="Tambah Karyawan"
        subtitle="Daftarkan data karyawan baru pada perusahaan aktif."
    >
        <x-slot:actions>
            <a href="{{ route('employees.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 840px;">
        <form method="POST" action="{{ route('employees.store') }}" novalidate>
            @csrf
            @include('employee.employees._form', ['submitLabel' => 'Simpan Karyawan'])
        </form>
    </div>
@endsection
