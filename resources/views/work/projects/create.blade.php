@extends('layouts.app')

@section('title', 'Tambah Proyek')

@section('content')
    <x-page-header
        title="Tambah Proyek"
        subtitle="Daftarkan proyek baru dan departemen pengelolanya."
    >
        <x-slot:actions>
            <a href="{{ route('projects.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 820px;">
        <form method="POST" action="{{ route('projects.store') }}" novalidate>
            @csrf
            @include('work.projects._form', ['submitLabel' => 'Simpan Proyek'])
        </form>
    </div>
@endsection
