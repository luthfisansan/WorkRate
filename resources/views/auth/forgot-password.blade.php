@extends('layouts.guest')

@section('title', 'Lupa Kata Sandi')

@section('content')
    <h1 class="h5 mb-1">Lupa Kata Sandi</h1>
    <p class="text-muted small mb-4">
        Masukkan alamat email akun Anda untuk menerima tautan atur ulang kata sandi.
    </p>

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf

        <x-form-field
            name="email"
            type="email"
            label="Alamat Email"
            :required="true"
            autocomplete="email"
            placeholder="nama@perusahaan.co.id"
            autofocus
        />

        <button type="submit" class="btn btn-primary w-100 mb-3">
            Kirim Tautan Atur Ulang
        </button>

        <div class="text-center">
            <a href="{{ route('login') }}" class="small text-decoration-none">
                Kembali ke halaman masuk
            </a>
        </div>
    </form>
@endsection
