@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
    <h1 class="h5 mb-1">Masuk ke Akun</h1>
    <p class="text-muted small mb-4">
        Gunakan akun yang telah didaftarkan oleh administrator perusahaan Anda.
    </p>

    <form method="POST" action="{{ route('login.store') }}" novalidate>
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

        <x-form-field
            name="password"
            type="password"
            label="Kata Sandi"
            :required="true"
            autocomplete="current-password"
        />

        <div class="d-flex align-items-center justify-content-between mb-4">
            <div class="form-check">
                <input
                    class="form-check-input"
                    type="checkbox"
                    name="remember"
                    id="remember"
                    value="1"
                    @checked(old('remember'))
                >
                <label class="form-check-label small" for="remember">
                    Ingat sesi saya
                </label>
            </div>

            <a href="{{ route('password.request') }}" class="small text-decoration-none">
                Lupa kata sandi?
            </a>
        </div>

        <button type="submit" class="btn btn-primary w-100">
            Masuk
        </button>
    </form>
@endsection
