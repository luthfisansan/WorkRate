@extends('layouts.app')

@section('title', 'Beranda')

@section('content')
    <x-page-header
        title="Beranda WorkRate"
        subtitle="Ringkasan kinerja, progres penilaian, tugas, dan kehadiran pada perusahaan aktif."
    >
        <x-slot:actions>
            @if (auth()->user()->can('reports.view') || auth()->user()->can('reports.export'))
                <a href="{{ route('reports.index') }}" class="btn btn-sm btn-primary text-nowrap">
                    <i class="bi bi-file-earmark-bar-graph me-1" aria-hidden="true"></i>
                    Laporan
                </a>
            @endif
            @can('audit.view')
                <a href="{{ route('audit-logs.index') }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                    <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
                    Jejak Audit
                </a>
            @endcan
            <a href="{{ route('company.select') }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                <i class="bi bi-building me-1" aria-hidden="true"></i>
                Ganti Perusahaan
            </a>
        </x-slot:actions>
    </x-page-header>

    <div class="border rounded bg-white px-3 py-2 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2 small">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div>
                <span class="text-muted">Perusahaan Aktif:</span>
                <strong>{{ $activeCompany ? "{$activeCompany->name} ({$activeCompany->code})" : 'Belum Dipilih' }}</strong>
            </div>
            <div>
                <span class="text-muted">Akun:</span>
                <strong>{{ auth()->user()->name }}</strong>
            </div>
            @if ($dashboard)
                <div>
                    <span class="text-muted">Bulan:</span>
                    <strong>{{ $dashboard['period_label'] }}</strong>
                </div>
            @endif
        </div>
        <div>
            @if ($isImpersonating)
                <span class="badge text-bg-warning">Super Admin (Impersonate)</span>
            @else
                <span class="badge text-bg-success">Sesi Aktif</span>
            @endif
        </div>
    </div>

    @if (! $dashboard || ! $dashboard['has_any_access'])
        <div class="border rounded bg-white p-4">
            <h2 class="h6 mb-2">Selamat Datang, {{ auth()->user()->name }}</h2>
            <p class="text-muted small mb-0">
                Akun Anda belum memiliki role atau profil karyawan aktif yang menampilkan ringkasan operasional pada perusahaan ini. Hubungi Admin Perusahaan untuk menetapkan peran akses.
            </p>
        </div>
    @else
        {{-- HRD / Admin Perusahaan Section --}}
        @if ($dashboard['scopes']['company'] && $dashboard['company'] !== null)
            @php $companyData = $dashboard['company']; @endphp
            <div class="mb-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h2 class="h6 mb-0">Ringkasan Perusahaan (HRD &amp; Admin)</h2>
                    <span class="text-muted small">{{ $dashboard['period_label'] }}</span>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-6 col-xl-3">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="text-muted small">Karyawan Aktif</div>
                            <div class="fs-4 fw-semibold tabular-nums mt-1">{{ number_format($companyData['active_employees_count'], 0, ',', '.') }}</div>
                            <div class="text-muted small">Terdaftar aktif</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="text-muted small">Periode Belum Dikunci</div>
                            <div class="fs-4 fw-semibold tabular-nums mt-1">{{ number_format($companyData['open_periods_count'], 0, ',', '.') }}</div>
                            <div class="text-muted small">Berjalan / evaluasi</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="text-muted small">Kehadiran Bulan Ini</div>
                            <div class="fs-4 fw-semibold tabular-nums mt-1">
                                {{ number_format($companyData['attendance_totals']['present_days'] + $companyData['attendance_totals']['late_days'], 0, ',', '.') }}
                            </div>
                            <div class="text-muted small tabular-nums">
                                Terlambat: {{ $companyData['attendance_totals']['late_days'] }} · Absen: {{ $companyData['attendance_totals']['absent_days'] }}
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="text-muted small">Lembur Disetujui</div>
                            <div class="fs-4 fw-semibold tabular-nums mt-1">
                                {{ number_format($companyData['attendance_totals']['approved_overtime_minutes'], 0, ',', '.') }} <span class="fs-6 fw-normal text-muted">mnt</span>
                            </div>
                            <div class="text-muted small">Total perusahaan bulan ini</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-lg-6">
                        <div class="border rounded bg-white p-3 h-100">
                            <h3 class="h6 mb-3">Distribusi Status Penilaian (Periode Terbaru)</h3>
                            <div style="height: 240px;">
                                <canvas id="chartCompanyStatus" aria-label="Grafik distribusi status penilaian"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h3 class="h6 mb-0">Skor SAW Tertinggi</h3>
                                @if ($companyData['latest_scored_period_name'])
                                    <span class="badge text-bg-light border">{{ $companyData['latest_scored_period_name'] }}</span>
                                @endif
                            </div>
                            <div style="height: 240px;">
                                <canvas id="chartCompanyTopScores" aria-label="Grafik skor SAW tertinggi"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="border rounded bg-white p-3 h-100">
                            <h3 class="h6 mb-3">Progres Periode Penilaian</h3>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0 small">
                                    <thead>
                                        <tr>
                                            <th>Periode</th>
                                            <th>Status</th>
                                            <th class="text-end">Total</th>
                                            <th class="text-end">Evaluasi</th>
                                            <th class="text-end" title="Approved &amp; Locked">Disetujui</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($companyData['period_progress'] as $period)
                                            <tr>
                                                <td class="fw-medium">{{ $period['period_name'] }}</td>
                                                <td>
                                                    <span class="badge {{ $period['status_badge_class'] }}">{{ $period['status_label'] }}</span>
                                                </td>
                                                <td class="text-end tabular-nums">{{ $period['counts']['total'] }}</td>
                                                <td class="text-end tabular-nums">{{ $period['counts']['in_evaluation'] + $period['counts']['calculated'] }}</td>
                                                <td class="text-end tabular-nums">{{ $period['counts']['approved'] + $period['counts']['locked'] }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="text-muted text-center py-3">Belum ada periode penilaian.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="border rounded bg-white p-3 h-100">
                            <h3 class="h6 mb-3">Peringkat Teratas &amp; Terbawah ({{ $companyData['latest_scored_period_name'] ?? 'Belum ada skor' }})</h3>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="small fw-semibold text-success mb-2">5 Teratas</div>
                                    <ul class="list-group list-group-flush small">
                                        @forelse ($companyData['top_rankings'] as $row)
                                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                                <span><strong class="tabular-nums">#{{ $row['rank'] }}</strong> {{ $row['employee_name'] }}</span>
                                                <span class="fw-semibold tabular-nums">{{ number_format($row['final_score'], 2, ',', '.') }}</span>
                                            </li>
                                        @empty
                                            <li class="list-group-item px-0 text-muted">Belum ada data peringkat.</li>
                                        @endforelse
                                    </ul>
                                </div>
                                <div class="col-md-6">
                                    <div class="small fw-semibold text-secondary mb-2">5 Terbawah</div>
                                    <ul class="list-group list-group-flush small">
                                        @forelse ($companyData['bottom_rankings'] as $row)
                                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                                <span><strong class="tabular-nums">#{{ $row['rank'] }}</strong> {{ $row['employee_name'] }}</span>
                                                <span class="fw-semibold tabular-nums">{{ number_format($row['final_score'], 2, ',', '.') }}</span>
                                            </li>
                                        @empty
                                            <li class="list-group-item px-0 text-muted">Memerlukan minimal 2 peserta.</li>
                                        @endforelse
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- Supervisor Section --}}
        @if ($dashboard['scopes']['supervisor'] && $dashboard['supervisor'] !== null)
            @php $team = $dashboard['supervisor']; @endphp
            <div class="mb-4">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h2 class="h6 mb-0">Ringkasan Tim (Bawahan Langsung)</h2>
                    <span class="text-muted small">{{ $team['team_size'] }} anggota aktif</span>
                </div>

                <div class="row g-3">
                    <div class="col-lg-5">
                        <div class="border rounded bg-white p-3 h-100">
                            <h3 class="h6 mb-3">Rekap Kehadiran Tim ({{ $dashboard['period_label'] }})</h3>
                            <div class="row g-2 mb-3 small">
                                <div class="col-6">
                                    <div class="border rounded p-2">
                                        <div class="text-muted">Task Aktif Tim</div>
                                        <div class="fw-semibold fs-5 tabular-nums">{{ $team['open_tasks_count'] }}</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="border rounded p-2">
                                        <div class="text-muted">Task Selesai</div>
                                        <div class="fw-semibold fs-5 tabular-nums">{{ $team['done_tasks_count'] }}</div>
                                    </div>
                                </div>
                            </div>
                            <div style="height: 200px;">
                                <canvas id="chartTeamAttendance" aria-label="Grafik kehadiran tim"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="border rounded bg-white p-3 h-100">
                            <h3 class="h6 mb-3">Kinerja &amp; Kehadiran Anggota Tim</h3>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0 small">
                                    <thead>
                                        <tr>
                                            <th>Nama Karyawan</th>
                                            <th>Jabatan</th>
                                            <th class="text-end">Hadir</th>
                                            <th class="text-end">Terlambat</th>
                                            <th class="text-end">Task Selesai</th>
                                            <th class="text-end">Skor Terakhir</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($team['subordinates'] as $member)
                                            <tr>
                                                <td class="fw-medium">{{ $member['name'] }}</td>
                                                <td class="text-muted">{{ $member['position_name'] }}</td>
                                                <td class="text-end tabular-nums">{{ $member['attended_days'] }}</td>
                                                <td class="text-end tabular-nums">{{ $member['late_days'] }}</td>
                                                <td class="text-end tabular-nums">{{ $member['completed_tasks_count'] }}</td>
                                                <td class="text-end tabular-nums">
                                                    {{ $member['latest_score'] !== null ? number_format($member['latest_score'], 2, ',', '.') : '-' }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- Employee Section --}}
        @if ($dashboard['scopes']['employee'] && $dashboard['employee'] !== null)
            @php $emp = $dashboard['employee']; @endphp
            <div class="mb-2">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h2 class="h6 mb-0">Ringkasan Kinerja Pribadi ({{ $emp['employee_name'] }})</h2>
                    <span class="text-muted small">{{ $emp['department_name'] }} · {{ $emp['position_name'] }}</span>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-6 col-xl-3">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="text-muted small">Task Selesai Bulan Ini</div>
                            <div class="fs-4 fw-semibold tabular-nums mt-1">{{ $emp['work_summary']['completed_tasks_count'] }}</div>
                            <div class="text-muted small tabular-nums">Aktif saat ini: {{ $emp['open_tasks_count'] }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="text-muted small">Ketepatan Waktu Task</div>
                            <div class="fs-4 fw-semibold tabular-nums mt-1">
                                {{ number_format((float) $emp['work_summary']['on_time_rate'], 1, ',', '.') }}%
                            </div>
                            <div class="text-muted small tabular-nums">Tepat waktu: {{ $emp['work_summary']['on_time_tasks_count'] }} task</div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="text-muted small">Kehadiran Bulan Ini</div>
                            <div class="fs-4 fw-semibold tabular-nums mt-1">{{ $emp['attendance_summary']['attended_days'] }} <span class="fs-6 fw-normal text-muted">hari</span></div>
                            <div class="text-muted small tabular-nums">
                                Terlambat: {{ $emp['attendance_summary']['late_days'] }} · Cuti/Izin: {{ $emp['attendance_summary']['leave_days'] }}
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-xl-3">
                        <div class="border rounded bg-white p-3 h-100">
                            <div class="text-muted small">Penilaian Disetujui</div>
                            <div class="fs-4 fw-semibold tabular-nums mt-1">{{ count($emp['quarterly_scores']) }}</div>
                            <div class="text-muted small">Periode siap cetak PDF</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-lg-7">
                        <div class="border rounded bg-white p-3 h-100">
                            <h3 class="h6 mb-3">Tren Skor Penilaian Triwulanan</h3>
                            <div style="height: 230px;">
                                <canvas id="chartMyScores" aria-label="Grafik tren skor penilaian pribadi"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="border rounded bg-white p-3 h-100">
                            <h3 class="h6 mb-3">Komposisi Kehadiran ({{ $dashboard['period_label'] }})</h3>
                            <div style="height: 230px;">
                                <canvas id="chartMyAttendance" aria-label="Grafik komposisi kehadiran pribadi"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endif
@endsection

@if ($dashboard && $dashboard['has_any_access'])
    @push('scripts')
        <script>
            (function () {
                let chartsInitialized = false;

                const initDashboardCharts = async () => {
                    if (chartsInitialized || typeof window.Chart === 'undefined') {
                        return;
                    }
                    chartsInitialized = true;

                try {
                    const response = await fetch(@json(route('dashboard.chart-data')), {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });

                    if (!response.ok) {
                        return;
                    }

                    const payload = await response.json();
                    const charts = payload.charts || {};

                    const renderEmptyMessage = (canvas, text) => {
                        const parent = canvas.parentElement;
                        if (!parent) return;
                        parent.innerHTML = `<div class="h-100 d-flex align-items-center justify-content-center text-muted small">${text}</div>`;
                    };

                    const statusCanvas = document.getElementById('chartCompanyStatus');
                    if (statusCanvas && charts.company_status_distribution) {
                        const total = charts.company_status_distribution.values.reduce((a, b) => a + b, 0);
                        if (total === 0) {
                            renderEmptyMessage(statusCanvas, 'Belum ada data evaluasi pada periode terbaru.');
                        } else {
                            new window.Chart(statusCanvas, {
                                type: 'bar',
                                data: {
                                    labels: charts.company_status_distribution.labels,
                                    datasets: [{
                                        label: 'Jumlah Penilaian',
                                        data: charts.company_status_distribution.values,
                                        backgroundColor: ['#94a3b8', '#f59e0b', '#0ea5e9', '#6366f1', '#16a34a', '#1e293b'],
                                        borderRadius: 4,
                                    }],
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: { legend: { display: false } },
                                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                                },
                            });
                        }
                    }

                    const topScoresCanvas = document.getElementById('chartCompanyTopScores');
                    if (topScoresCanvas && charts.company_top_scores) {
                        if (charts.company_top_scores.values.length === 0) {
                            renderEmptyMessage(topScoresCanvas, 'Belum ada skor SAW yang dihitung.');
                        } else {
                            new window.Chart(topScoresCanvas, {
                                type: 'bar',
                                data: {
                                    labels: charts.company_top_scores.labels,
                                    datasets: [{
                                        label: 'Skor SAW',
                                        data: charts.company_top_scores.values,
                                        backgroundColor: '#2563eb',
                                        borderRadius: 4,
                                    }],
                                },
                                options: {
                                    indexAxis: 'y',
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: { legend: { display: false } },
                                    scales: { x: { beginAtZero: true, max: 100 } },
                                },
                            });
                        }
                    }

                    const teamAttCanvas = document.getElementById('chartTeamAttendance');
                    if (teamAttCanvas && charts.team_attendance) {
                        const total = charts.team_attendance.values.reduce((a, b) => a + b, 0);
                        if (total === 0) {
                            renderEmptyMessage(teamAttCanvas, 'Belum ada catatan absensi tim bulan ini.');
                        } else {
                            new window.Chart(teamAttCanvas, {
                                type: 'doughnut',
                                data: {
                                    labels: charts.team_attendance.labels,
                                    datasets: [{
                                        data: charts.team_attendance.values,
                                        backgroundColor: ['#16a34a', '#f59e0b', '#dc2626', '#0ea5e9'],
                                    }],
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: { legend: { position: 'bottom' } },
                                },
                            });
                        }
                    }

                    const myScoresCanvas = document.getElementById('chartMyScores');
                    if (myScoresCanvas && charts.my_quarterly_scores) {
                        if (charts.my_quarterly_scores.values.length === 0) {
                            renderEmptyMessage(myScoresCanvas, 'Belum ada penilaian triwulanan yang disetujui.');
                        } else {
                            new window.Chart(myScoresCanvas, {
                                type: 'line',
                                data: {
                                    labels: charts.my_quarterly_scores.labels,
                                    datasets: [{
                                        label: 'Skor Akhir SAW',
                                        data: charts.my_quarterly_scores.values,
                                        borderColor: '#1d4ed8',
                                        backgroundColor: 'rgba(29, 78, 216, 0.12)',
                                        fill: true,
                                        tension: 0.25,
                                    }],
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    scales: { y: { beginAtZero: true, max: 100 } },
                                },
                            });
                        }
                    }

                    const myAttCanvas = document.getElementById('chartMyAttendance');
                    if (myAttCanvas && charts.my_monthly_attendance) {
                        const total = charts.my_monthly_attendance.values.reduce((a, b) => a + b, 0);
                        if (total === 0) {
                            renderEmptyMessage(myAttCanvas, 'Belum ada catatan absensi bulan ini.');
                        } else {
                            new window.Chart(myAttCanvas, {
                                type: 'doughnut',
                                data: {
                                    labels: charts.my_monthly_attendance.labels,
                                    datasets: [{
                                        data: charts.my_monthly_attendance.values,
                                        backgroundColor: ['#16a34a', '#f59e0b', '#dc2626', '#0ea5e9'],
                                    }],
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: { legend: { position: 'bottom' } },
                                },
                            });
                        }
                    }
                } catch (e) {
                    console.error('Gagal memuat grafik dashboard', e);
                }
                };

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', initDashboardCharts);
                } else {
                    initDashboardCharts();
                }

                window.addEventListener('workrate:ready', () => {
                    if (document.readyState !== 'loading') {
                        initDashboardCharts();
                    }
                });
            })();
        </script>
    @endpush
@endif
