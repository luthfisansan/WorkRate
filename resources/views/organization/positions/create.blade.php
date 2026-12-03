@extends('layouts.app')

@section('title', 'Tambah Jabatan')

@section('content')
    <x-page-header
        title="Tambah Jabatan"
        subtitle="Tambahkan jabatan baru pada perusahaan aktif."
    >
        <x-slot:actions>
            <a href="{{ route('positions.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 720px;">
        <form method="POST" action="{{ route('positions.store') }}" novalidate>
            @csrf
            @include('organization.positions._form', ['submitLabel' => 'Simpan Jabatan'])
        </form>
    </div>
@endsection
