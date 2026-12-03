@extends('layouts.app')

@section('title', 'Ubah Proyek')

@section('content')
    <x-page-header
        title="Ubah Proyek: {{ $project->name }}"
        subtitle="Perbarui detail dan jadwal proyek."
    >
        <x-slot:actions>
            <a href="{{ route('projects.show', $project) }}" class="btn btn-sm btn-outline-secondary">Kembali ke Detail</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 820px;">
        <form method="POST" action="{{ route('projects.update', $project) }}" novalidate>
            @csrf
            @method('PUT')
            @include('work.projects._form', ['submitLabel' => 'Simpan Perubahan'])
        </form>
    </div>
@endsection
