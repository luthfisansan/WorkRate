@extends('layouts.guest')

@section('title', 'Atur Ulang Kata Sandi')

@section('content')
    <h1 class="h5 mb-1">Atur Ulang Kata Sandi</h1>
    <p class="text-muted small mb-4">
        Buat kata sandi baru minimal 8 karakter untuk akun Anda.
    </p>

    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <x-form-field
            name="email"
            type="email"
            label="Alamat Email"
            :value="$email"
            :required="true"
            autocomplete="email"
            autofocus
        />

        <x-form-field
            name="password"
            type="password"
            label="Kata Sandi Baru"
            :required="true"
            autocomplete="new-password"
            help="Minimal 8 karakter."
        />

        <x-form-field
            name="password_confirmation"
            type="password"
            label="Konfirmasi Kata Sandi Baru"
            :required="true"
            autocomplete="new-password"
        />

        <button type="submit" class="btn btn-primary w-100 mb-3">
            Simpan Kata Sandi Baru
        </button>

        <div class="text-center">
            <a href="{{ route('login') }}" class="small text-decoration-none">
                Kembali ke halaman masuk
            </a>
        </div>
    </form>
@endsection
