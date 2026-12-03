<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Masuk') — {{ config('app.name', 'WorkRate') }}</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body>
    <main class="wr-auth-shell">
        <div class="wr-auth-card">
            <div class="mb-4 pb-3 border-bottom d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2 fw-semibold fs-5 text-dark">
                    <i class="bi bi-bar-chart-steps text-primary" aria-hidden="true"></i>
                    <span>WorkRate</span>
                </div>
                <span class="text-muted small">Sistem Kinerja Karyawan</span>
            </div>

            <x-flash-messages />

            @yield('content')
        </div>
    </main>
</body>
</html>
