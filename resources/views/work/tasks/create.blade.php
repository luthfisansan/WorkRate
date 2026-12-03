@extends('layouts.app')

@section('title', 'Tambah Task')

@section('content')
    <x-page-header
        title="Tambah Task Baru"
        subtitle="Buat task pada proyek perusahaan aktif dengan estimasi effort points."
    >
        <x-slot:actions>
            <a href="{{ route('tasks.index') }}" class="btn btn-sm btn-outline-secondary">Kembali ke Papan Task</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 860px;">
        <form method="POST" action="{{ route('tasks.store') }}" novalidate>
            @csrf
            @include('work.tasks._form', ['submitLabel' => 'Simpan Task'])
        </form>
    </div>
@endsection
