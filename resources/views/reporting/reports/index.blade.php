@extends('layouts.app')

@section('title', 'Laporan & Ekspor')

@section('content')
    <x-page-header
        title="Pusat Laporan & Ekspor"
        subtitle="Unduh rapor kinerja PDF, peringkat periode SAW, rekap absensi, dan produktivitas task dalam antrean atau langsung."
    />

    @if (session('status'))
        <div class="alert alert-success small">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger small">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="row g-3 mb-4">
        {{-- Card 1: Rapor Kinerja Individu PDF --}}
        <div class="col-lg-6">
            <div class="border rounded bg-white p-3 h-100">
                <h2 class="h6 mb-1">Rapor Kinerja Karyawan (PDF)</h2>
                <p class="text-muted small mb-3">
                    Hanya penilaian berstatus <strong>Approved</strong> atau <strong>Locked</strong> yang dapat dicetak.
                </p>

                <form method="POST" action="{{ route('reports.queue') }}" class="row g-2 align-items-end">
                    @csrf
                    <input type="hidden" name="report_type" value="employee_assessment_pdf">
                    <div class="col-12">
                        <label for="assessment_id" class="form-label small mb-1">Pilih Penilaian</label>
                        <select id="assessment_id" name="assessment_id" class="form-select form-select-sm" required>
                            @forelse ($printableAssessments as $assessment)
                                <option value="{{ $assessment->id }}">
                                    {{ $assessment->employee?->name }} — {{ $assessment->period?->period_name }}
                                    (Skor: {{ $assessment->final_score !== null ? number_format((float) $assessment->final_score, 2, ',', '.') : '-' }}, {{ $assessment->status->label() }})
                                </option>
                            @empty
                                <option value="">Belum ada penilaian Approved/Locked</option>
                            @endforelse
                        </select>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                        <button type="submit" class="btn btn-sm btn-primary" @disabled($printableAssessments->isEmpty())>
                            <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>
                            Proses via Antrean
                        </button>
                        @if ($printableAssessments->isNotEmpty())
                            <button
                                type="button"
                                id="btnDirectAssessmentPdf"
                                data-base-url="{{ url('/reports/pdf/assessment') }}"
                                class="btn btn-sm btn-outline-secondary"
                            >
                                <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>
                                Cetak Langsung PDF
                            </button>
                        @endif
                    </div>
                </form>
            </div>
        </div>

        @if ($canExport)
            {{-- Card 2: Peringkat Periode PDF & Excel --}}
            <div class="col-lg-6">
                <div class="border rounded bg-white p-3 h-100">
                    <h2 class="h6 mb-1">Laporan Peringkat Periode SAW</h2>
                    <p class="text-muted small mb-3">
                        Cetak PDF (hanya Approved/Locked) atau ekspor daftar peringkat lengkap ke Excel (.xlsx).
                    </p>

                    <form method="POST" action="{{ route('reports.queue') }}" id="periodReportForm" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-12">
                            <label for="period_id" class="form-label small mb-1">Periode Penilaian</label>
                            <select id="period_id" name="period_id" class="form-select form-select-sm" required>
                                @forelse ($periods as $period)
                                    <option value="{{ $period->id }}">
                                        {{ $period->period_name }} ({{ $period->template?->name }})
                                    </option>
                                @empty
                                    <option value="">Belum ada periode</option>
                                @endforelse
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label for="period_department_id" class="form-label small mb-1">Departemen</label>
                            <select id="period_department_id" name="department_id" class="form-select form-select-sm">
                                <option value="">Semua Departemen</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label for="period_position_id" class="form-label small mb-1">Jabatan</label>
                            <select id="period_position_id" name="position_id" class="form-select form-select-sm">
                                <option value="">Semua Jabatan</option>
                                @foreach ($positions as $position)
                                    <option value="{{ $position->id }}">{{ $position->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                            <button type="submit" name="report_type" value="period_rankings_pdf" class="btn btn-sm btn-primary" @disabled($periods->isEmpty())>
                                <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>
                                Antrekan PDF
                            </button>
                            <button type="submit" name="report_type" value="period_rankings_excel" class="btn btn-sm btn-success" @disabled($periods->isEmpty())>
                                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>
                                Antrekan Excel
                            </button>
                            @if ($periods->isNotEmpty())
                                <button
                                    type="button"
                                    id="btnDirectPeriodExcel"
                                    data-base-url="{{ url('/reports/excel/period') }}"
                                    class="btn btn-sm btn-outline-success"
                                >
                                    Unduh Excel Langsung
                                </button>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            {{-- Card 3: Rekap Absensi Bulanan Excel --}}
            <div class="col-lg-6">
                <div class="border rounded bg-white p-3 h-100">
                    <h2 class="h6 mb-1">Rekap Absensi &amp; Lembur Bulanan (Excel)</h2>
                    <p class="text-muted small mb-3">
                        Ringkasan hadir, terlambat, absen, cuti/izin, dan menit lembur disetujui per karyawan.
                    </p>

                    <form method="POST" action="{{ route('reports.queue') }}" class="row g-2 align-items-end">
                        @csrf
                        <input type="hidden" name="report_type" value="monthly_attendance_excel">
                        <div class="col-4">
                            <label for="att_year" class="form-label small mb-1">Tahun</label>
                            <input id="att_year" type="number" name="year" class="form-control form-control-sm" value="{{ $defaultYear }}" min="2020" max="2100" required>
                        </div>
                        <div class="col-4">
                            <label for="att_month" class="form-label small mb-1">Bulan</label>
                            <input id="att_month" type="number" name="month" class="form-control form-control-sm" value="{{ $defaultMonth }}" min="1" max="12" required>
                        </div>
                        <div class="col-4">
                            <label for="att_dept" class="form-label small mb-1">Departemen</label>
                            <select id="att_dept" name="department_id" class="form-select form-select-sm">
                                <option value="">Semua</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>
                                Antrekan Excel
                            </button>
                            <button
                                type="button"
                                id="btnDirectAttendanceExcel"
                                data-url="{{ route('reports.excel.attendance') }}"
                                class="btn btn-sm btn-outline-success"
                            >
                                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>
                                Unduh Langsung
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Card 4: Produktivitas Task Excel --}}
            <div class="col-lg-6">
                <div class="border rounded bg-white p-3 h-100">
                    <h2 class="h6 mb-1">Produktivitas Task Karyawan (Excel)</h2>
                    <p class="text-muted small mb-3">
                        Jumlah task selesai, ketepatan waktu, poin kontribusi, serta rasio persetujuan dan rework.
                    </p>

                    <form method="POST" action="{{ route('reports.queue') }}" class="row g-2 align-items-end">
                        @csrf
                        <input type="hidden" name="report_type" value="task_productivity_excel">
                        <div class="col-4">
                            <label for="prod_start" class="form-label small mb-1">Dari Tanggal</label>
                            <input id="prod_start" type="date" name="start_date" class="form-control form-control-sm" value="{{ $defaultStartDate }}" required>
                        </div>
                        <div class="col-4">
                            <label for="prod_end" class="form-label small mb-1">Sampai Tanggal</label>
                            <input id="prod_end" type="date" name="end_date" class="form-control form-control-sm" value="{{ $defaultEndDate }}" required>
                        </div>
                        <div class="col-4">
                            <label for="prod_dept" class="form-label small mb-1">Departemen</label>
                            <select id="prod_dept" name="department_id" class="form-select form-select-sm">
                                <option value="">Semua</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>
                                Antrekan Excel
                            </button>
                            <button
                                type="button"
                                id="btnDirectProductivityExcel"
                                data-url="{{ route('reports.excel.productivity') }}"
                                class="btn btn-sm btn-outline-success"
                            >
                                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>
                                Unduh Langsung
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>

    {{-- Riwayat & Antrean Laporan Privat --}}
    <div class="border rounded bg-white p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h2 class="h6 mb-0">Riwayat &amp; Antrean Laporan Tersimpan</h2>
                <div class="text-muted small">Berkas disimpan di penyimpanan privat dan kedaluwarsa otomatis setelah 24 jam.</div>
            </div>
            <a href="{{ route('reports.index') }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
                Muat Ulang Status
            </a>
        </div>

        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Jenis Laporan</th>
                        <th>Peminta</th>
                        <th>Status</th>
                        <th>Kedaluwarsa</th>
                        <th class="text-end">Berkas</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($generatedReports as $report)
                        <tr
                            data-report-id="{{ $report->id }}"
                            data-report-status="{{ $report->status->value }}"
                            data-status-url="{{ route('reports.generated.status', $report) }}"
                        >
                            <td class="tabular-nums">#{{ $report->id }}</td>
                            <td>
                                <div class="fw-medium">{{ $report->report_type->label() }}</div>
                                @if ($report->original_name)
                                    <div class="text-muted">{{ $report->original_name }}</div>
                                @endif
                            </td>
                            <td>{{ $report->user?->name ?? '-' }}</td>
                            <td>
                                <span class="badge text-bg-{{ $report->status->badgeColor() }}" data-role="status-badge">
                                    {{ $report->status->label() }}
                                </span>
                                @if ($report->error_message)
                                    <div class="text-danger mt-1">{{ $report->error_message }}</div>
                                @endif
                            </td>
                            <td class="tabular-nums">{{ $report->expires_at?->format('d M Y H:i') ?? '-' }}</td>
                            <td class="text-end" data-role="action-cell">
                                @if ($report->isDownloadable())
                                    <a href="{{ route('reports.generated.download', $report) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-download me-1" aria-hidden="true"></i>
                                        Unduh
                                    </a>
                                @elseif ($report->status === \App\Domain\Reporting\Enums\ReportStatus::Failed)
                                    <span class="text-danger">Gagal</span>
                                @else
                                    <span class="text-muted">Diproses...</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-3">Belum ada permintaan laporan terjadwal.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const btnAssess = document.getElementById('btnDirectAssessmentPdf');
            if (btnAssess) {
                btnAssess.addEventListener('click', () => {
                    const sel = document.getElementById('assessment_id');
                    if (sel && sel.value) {
                        window.location.href = `${btnAssess.dataset.baseUrl}/${sel.value}`;
                    }
                });
            }

            const btnPeriod = document.getElementById('btnDirectPeriodExcel');
            if (btnPeriod) {
                btnPeriod.addEventListener('click', () => {
                    const pid = document.getElementById('period_id')?.value;
                    const dept = document.getElementById('period_department_id')?.value;
                    const pos = document.getElementById('period_position_id')?.value;
                    if (!pid) return;
                    const qs = new URLSearchParams();
                    if (dept) qs.set('department_id', dept);
                    if (pos) qs.set('position_id', pos);
                    const query = qs.toString();
                    window.location.href = `${btnPeriod.dataset.baseUrl}/${pid}${query ? '?' + query : ''}`;
                });
            }

            const btnAtt = document.getElementById('btnDirectAttendanceExcel');
            if (btnAtt) {
                btnAtt.addEventListener('click', () => {
                    const qs = new URLSearchParams({
                        year: document.getElementById('att_year')?.value || '',
                        month: document.getElementById('att_month')?.value || '',
                    });
                    const dept = document.getElementById('att_dept')?.value;
                    if (dept) qs.set('department_id', dept);
                    window.location.href = `${btnAtt.dataset.url}?${qs.toString()}`;
                });
            }

            const btnProd = document.getElementById('btnDirectProductivityExcel');
            if (btnProd) {
                btnProd.addEventListener('click', () => {
                    const qs = new URLSearchParams({
                        start_date: document.getElementById('prod_start')?.value || '',
                        end_date: document.getElementById('prod_end')?.value || '',
                    });
                    const dept = document.getElementById('prod_dept')?.value;
                    if (dept) qs.set('department_id', dept);
                    window.location.href = `${btnProd.dataset.url}?${qs.toString()}`;
                });
            }

            const pendingRows = () => Array.from(document.querySelectorAll('tr[data-report-status="pending"], tr[data-report-status="processing"]'));

            if (pendingRows().length === 0) {
                return;
            }

            const timer = setInterval(async () => {
                const rows = pendingRows();
                if (rows.length === 0) {
                    clearInterval(timer);
                    return;
                }

                for (const row of rows) {
                    try {
                        const res = await fetch(row.dataset.statusUrl, {
                            headers: { 'Accept': 'application/json' },
                            credentials: 'same-origin',
                        });
                        if (!res.ok) continue;
                        const data = await res.json();

                        row.dataset.reportStatus = data.status;
                        const badge = row.querySelector('[data-role="status-badge"]');
                        if (badge) {
                            badge.className = `badge text-bg-${data.status_color}`;
                            badge.textContent = data.status_label;
                        }
                        const actionCell = row.querySelector('[data-role="action-cell"]');
                        if (actionCell && data.is_downloadable && data.download_url) {
                            actionCell.innerHTML = `<a href="${data.download_url}" class="btn btn-sm btn-outline-primary"><i class="bi bi-download me-1" aria-hidden="true"></i>Unduh</a>`;
                        }
                    } catch (e) {
                        // Abaikan sementara kesalahan polling jaringan
                    }
                }
            }, 3000);
        });
    </script>
@endpush
