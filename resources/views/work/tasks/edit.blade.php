@extends('layouts.app')

@section('title', 'Ubah Task')

@section('content')
    <x-page-header
        title="Ubah Task: {{ $task->task_code }}"
        subtitle="Perbarui detail, prioritas, tenggat, atau effort points task."
    >
        <x-slot:actions>
            <a href="{{ route('tasks.show', $task) }}" class="btn btn-sm btn-outline-secondary">Kembali ke Detail</a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white p-3 p-md-4" style="max-width: 860px;">
        <form method="POST" action="{{ route('tasks.update', $task) }}" novalidate>
            @csrf
            @method('PUT')
            @include('work.tasks._form', ['submitLabel' => 'Simpan Perubahan'])
        </form>
    </div>
@endsection
