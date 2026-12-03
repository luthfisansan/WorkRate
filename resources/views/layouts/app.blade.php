@php
    $companyContext = app(\App\Domain\Organization\Services\CompanyContext::class);
    $activeCompany = $companyContext->company();
    $isImpersonating = $companyContext->isImpersonating();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Beranda') — {{ config('app.name', 'WorkRate') }}</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body>
    <a href="#main-content" class="wr-skip-link">Langsung ke konten utama</a>

    <div
        class="wr-shell"
        x-data="{ sidebarOpen: false }"
        @keydown.escape.window="sidebarOpen = false"
    >
        <div
            class="wr-sidebar-backdrop"
            :class="{ 'is-open': sidebarOpen }"
            @click="sidebarOpen = false"
            aria-hidden="true"
        ></div>

        <aside
            class="wr-sidebar"
            :class="{ 'is-open': sidebarOpen }"
            aria-label="Menu navigasi utama"
        >
            <div class="wr-sidebar-brand">
                <a href="{{ route('dashboard') }}" class="text-decoration-none text-dark d-flex align-items-center gap-2 fw-semibold">
                    <i class="bi bi-bar-chart-steps text-primary" aria-hidden="true"></i>
                    <span>WorkRate</span>
                </a>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary d-lg-none"
                    @click="sidebarOpen = false"
                    aria-label="Tutup menu navigasi"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <nav class="wr-sidebar-nav">
                <div class="wr-nav-group-label">Ringkasan</div>
                <a
                    href="{{ route('dashboard') }}"
                    class="wr-nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"
                    @if (request()->routeIs('dashboard')) aria-current="page" @endif
                >
                    <i class="bi bi-grid" aria-hidden="true"></i>
                    <span>Beranda</span>
                </a>

                <div class="wr-nav-group-label">Organisasi &amp; SDM</div>
                <a
                    href="{{ route('company.select') }}"
                    class="wr-nav-link {{ request()->routeIs('company.select') ? 'active' : '' }}"
                    @if (request()->routeIs('company.select')) aria-current="page" @endif
                >
                    <i class="bi bi-building" aria-hidden="true"></i>
                    <span>Pilih Perusahaan</span>
                </a>
                @if ($activeCompany)
                    @can('organization.view')
                        <a
                            href="{{ route('departments.index') }}"
                            class="wr-nav-link {{ request()->routeIs('departments.*') ? 'active' : '' }}"
                            @if (request()->routeIs('departments.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-diagram-3" aria-hidden="true"></i>
                            <span>Departemen</span>
                        </a>
                        <a
                            href="{{ route('positions.index') }}"
                            class="wr-nav-link {{ request()->routeIs('positions.*') ? 'active' : '' }}"
                            @if (request()->routeIs('positions.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-briefcase" aria-hidden="true"></i>
                            <span>Jabatan</span>
                        </a>
                    @endcan
                    @can('employees.view')
                        <a
                            href="{{ route('employees.index') }}"
                            class="wr-nav-link {{ request()->routeIs('employees.*') ? 'active' : '' }}"
                            @if (request()->routeIs('employees.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-people" aria-hidden="true"></i>
                            <span>Karyawan</span>
                        </a>
                    @endcan
                    @can('users.manage')
                        <a
                            href="{{ route('company.members.index') }}"
                            class="wr-nav-link {{ request()->routeIs('company.members.*') ? 'active' : '' }}"
                            @if (request()->routeIs('company.members.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-person-badge" aria-hidden="true"></i>
                            <span>Anggota &amp; Akses</span>
                        </a>
                    @endcan
                    @can('roles.manage')
                        <a
                            href="{{ route('company.roles.index') }}"
                            class="wr-nav-link {{ request()->routeIs('company.roles.*') ? 'active' : '' }}"
                            @if (request()->routeIs('company.roles.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-shield-lock" aria-hidden="true"></i>
                            <span>Role &amp; Permission</span>
                        </a>
                    @endcan
                @endif

                <div class="wr-nav-group-label">Operasional</div>
                @if ($activeCompany)
                    @can('projects.view')
                        <a
                            href="{{ route('projects.index') }}"
                            class="wr-nav-link {{ request()->routeIs('projects.*') ? 'active' : '' }}"
                            @if (request()->routeIs('projects.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-folder2-open" aria-hidden="true"></i>
                            <span>Proyek</span>
                        </a>
                    @endcan
                    @can('tasks.view')
                        <a
                            href="{{ route('tasks.index') }}"
                            class="wr-nav-link {{ request()->routeIs('tasks.*') ? 'active' : '' }}"
                            @if (request()->routeIs('tasks.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-kanban" aria-hidden="true"></i>
                            <span>Papan Task</span>
                        </a>
                    @endcan
                    @can('attendance.view')
                        <a
                            href="{{ route('attendances.index') }}"
                            class="wr-nav-link {{ request()->routeIs('attendances.*') ? 'active' : '' }}"
                            @if (request()->routeIs('attendances.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-calendar-check" aria-hidden="true"></i>
                            <span>Absensi</span>
                        </a>
                        <a
                            href="{{ route('work-schedules.index') }}"
                            class="wr-nav-link {{ request()->routeIs('work-schedules.*') ? 'active' : '' }}"
                            @if (request()->routeIs('work-schedules.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-clock-history" aria-hidden="true"></i>
                            <span>Jadwal Kerja</span>
                        </a>
                        <a
                            href="{{ route('leave-requests.index') }}"
                            class="wr-nav-link {{ request()->routeIs('leave-requests.*') ? 'active' : '' }}"
                            @if (request()->routeIs('leave-requests.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-calendar2-x" aria-hidden="true"></i>
                            <span>Cuti &amp; Izin</span>
                        </a>
                        <a
                            href="{{ route('overtime-requests.index') }}"
                            class="wr-nav-link {{ request()->routeIs('overtime-requests.*') ? 'active' : '' }}"
                            @if (request()->routeIs('overtime-requests.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-alarm" aria-hidden="true"></i>
                            <span>Lembur</span>
                        </a>
                    @endcan
                @endif

                <div class="wr-nav-group-label">Penilaian &amp; Laporan</div>
                @if ($activeCompany)
                    @if (auth()->user()->can('assessments.templates.manage') || auth()->user()->can('assessments.view_all'))
                        <a
                            href="{{ route('assessment-templates.index') }}"
                            class="wr-nav-link {{ request()->routeIs('assessment-templates.*') ? 'active' : '' }}"
                            @if (request()->routeIs('assessment-templates.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-ui-checks-grid" aria-hidden="true"></i>
                            <span>Template Penilaian</span>
                        </a>
                    @endif
                    @if (auth()->user()->can('assessments.periods.manage') || auth()->user()->can('assessments.view_all'))
                        <a
                            href="{{ route('assessment-periods.index') }}"
                            class="wr-nav-link {{ request()->routeIs('assessment-periods.*') ? 'active' : '' }}"
                            @if (request()->routeIs('assessment-periods.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-calendar-range" aria-hidden="true"></i>
                            <span>Periode Triwulan</span>
                        </a>
                    @endif
                    @if (auth()->user()->can('assessments.view_all') || auth()->user()->can('assessments.view_own') || auth()->user()->can('assessments.evaluate') || auth()->user()->can('assessments.approve') || auth()->user()->can('assessments.lock'))
                        <a
                            href="{{ route('assessments.index') }}"
                            class="wr-nav-link {{ request()->routeIs('assessments.*') ? 'active' : '' }}"
                            @if (request()->routeIs('assessments.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-clipboard-check" aria-hidden="true"></i>
                            <span>Evaluasi Karyawan</span>
                        </a>
                    @endif
                    @can('assessments.view_ranking')
                        <a
                            href="{{ route('dss.rankings.index') }}"
                            class="wr-nav-link {{ request()->routeIs('dss.*') ? 'active' : '' }}"
                            @if (request()->routeIs('dss.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-trophy" aria-hidden="true"></i>
                            <span>Peringkat SAW</span>
                        </a>
                    @endcan
                    @if (auth()->user()->can('reports.view') || auth()->user()->can('reports.export'))
                        <a
                            href="{{ route('reports.index') }}"
                            class="wr-nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}"
                            @if (request()->routeIs('reports.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i>
                            <span>Laporan &amp; Ekspor</span>
                        </a>
                    @endif
                    @can('audit.view')
                        <a
                            href="{{ route('audit-logs.index') }}"
                            class="wr-nav-link {{ request()->routeIs('audit-logs.*') ? 'active' : '' }}"
                            @if (request()->routeIs('audit-logs.*')) aria-current="page" @endif
                        >
                            <i class="bi bi-shield-check" aria-hidden="true"></i>
                            <span>Jejak Audit</span>
                        </a>
                    @endcan
                @endif
            </nav>
        </aside>

        <div class="wr-main">
            <header class="wr-topbar">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary d-lg-none"
                        @click="sidebarOpen = true"
                        aria-label="Buka menu navigasi"
                    >
                        <i class="bi bi-list" aria-hidden="true"></i>
                    </button>

                    <div class="d-flex align-items-center gap-2 flex-wrap min-w-0">
                        <span class="text-muted small d-none d-md-inline">Perusahaan aktif:</span>

                        @if ($activeCompany)
                            <span class="badge text-bg-light border text-dark fw-medium text-truncate" style="max-width: 240px;">
                                <i class="bi bi-building me-1" aria-hidden="true"></i>
                                {{ $activeCompany->name }} ({{ $activeCompany->code }})
                            </span>
                        @else
                            <span class="badge text-bg-light border text-muted fw-medium">
                                <i class="bi bi-building me-1" aria-hidden="true"></i>
                                Belum dipilih
                            </span>
                        @endif

                        @if ($isImpersonating)
                            <span class="badge text-bg-warning">Mode Super Admin</span>
                            <form method="POST" action="{{ route('platform.impersonate.destroy') }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-dark py-0 px-2" style="min-height: 26px;">
                                    Keluar Mode
                                </button>
                            </form>
                        @endif

                        <a href="{{ route('company.select') }}" class="btn btn-sm btn-outline-secondary py-0 px-2 d-none d-sm-inline-flex align-items-center" style="min-height: 28px;">
                            Ganti
                        </a>
                    </div>
                </div>

                <div class="dropdown">
                    <button
                        class="btn btn-sm btn-outline-secondary dropdown-toggle d-flex align-items-center gap-2"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <i class="bi bi-person-circle" aria-hidden="true"></i>
                        <span class="d-none d-sm-inline">{{ auth()->user()->name }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 220px;">
                        <div class="px-2 py-1 border-bottom mb-2">
                            <div class="fw-semibold small text-truncate">{{ auth()->user()->name }}</div>
                            <div class="text-muted small text-truncate">{{ auth()->user()->email }}</div>
                        </div>
                        <a href="{{ route('company.select') }}" class="dropdown-item rounded d-flex align-items-center gap-2">
                            <i class="bi bi-building" aria-hidden="true"></i>
                            <span>Pilih / Ganti Perusahaan</span>
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger rounded d-flex align-items-center gap-2">
                                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                                <span>Keluar</span>
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            <main id="main-content" class="wr-content" tabindex="-1">
                <x-flash-messages />
                @yield('content')
            </main>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
