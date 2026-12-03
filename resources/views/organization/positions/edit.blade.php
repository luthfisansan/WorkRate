@extends('layouts.app')

@section('title', 'Ubah Jabatan')

@section('content')
    <x-page-header
        title="Ubah Jabatan: {{ $position->name }}"
        subtitle="Perbarui detail jabatan."
    >
        <x-slot:actions>
            <a href="{{ route('positions.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 720px;">
        <form method="POST" action="{{ route('positions.update', $position) }}" novalidate>
            @csrf
            @method('PUT')
            @include('organization.positions._form', ['submitLabel' => 'Simpan Perubahan'])
        </form>
    </div>
@endsection
