@extends('layouts.app')

@section('title', 'Ubah Karyawan')

@section('content')
    <x-page-header
        title="Ubah Karyawan: {{ $employee->name }}"
        subtitle="Perbarui penempatan, status kepegawaian, atau penautan akun."
    >
        <x-slot:actions>
            <a href="{{ route('employees.show', $employee) }}" class="btn btn-sm btn-outline-secondary">Kembali ke Detail</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 840px;">
        <form method="POST" action="{{ route('employees.update', $employee) }}" novalidate>
            @csrf
            @method('PUT')
            @include('employee.employees._form', ['submitLabel' => 'Simpan Perubahan'])
        </form>
    </div>
@endsection
