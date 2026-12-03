@extends('layouts.app')

@section('title', 'Peringkat Kinerja (SAW)')

@section('content')
    <x-page-header
        title="Peringkat & Skor Akhir SAW"
        subtitle="Normalisasi Simple Additive Weighting (skala 0–100), peringkat kompetisi, dan rincian kontribusi tiap indikator."
    >
        <x-slot:actions>
            <a href="{{ route('assessments.index', $selectedPeriod ? ['period_id' => $selectedPeriod->id] : []) }}" class="btn btn-sm btn-outline-secondary">
                Evaluasi Karyawan
            </a>
            @if ($selectedPeriod && $selectedPeriod->status !== \App\Domain\Assessment\Enums\AssessmentPeriodStatus::Locked)
                @can('assessments.calculate')
                    <form method="POST" action="{{ route('dss.periods.calculate', $selectedPeriod) }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-primary">
                            <i class="bi bi-calculator me-1" aria-hidden="true"></i>
                            {{ $latestRun ? 'Hitung Ulang SAW' : 'Hitung Skor SAW' }}
                        </button>
                    </form>
                @endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('saw'))
        <div class="alert alert-danger small">{{ $errors->first('saw') }}</div>
    @endif

    @foreach ($warnings as $warning)
        <div class="alert alert-warning small d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <div>{{ $warning }}</div>
        </div>
    @endforeach

    <form method="GET" action="{{ route('dss.rankings.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="period_id" class="form-label small mb-1">Periode Penilaian</label>
                <select id="period_id" name="period_id" class="form-select form-select-sm">
                    @forelse ($periods as $period)
                        <option value="{{ $period->id }}" @selected($selectedPeriod?->id === $period->id)>
                            {{ $period->period_name }} · {{ $period->template?->name }} (v{{ $period->template?->version }}) [{{ $period->status->label() }}]
                        </option>
                    @empty
                        <option value="">Belum ada periode penilaian</option>
                    @endforelse
                </select>
            </div>
            <div class="col-sm-6 col-md-3">
                <label for="department_id" class="form-label small mb-1">Departemen</label>
                <select id="department_id" name="department_id" class="form-select form-select-sm">
                    <option value="">Semua Departemen</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected($departmentFilter === $department->id)>
                            {{ $department->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-md-2">
                <label for="position_id" class="form-label small mb-1">Jabatan</label>
                <select id="position_id" name="position_id" class="form-select form-select-sm">
                    <option value="">Semua Jabatan</option>
                    @foreach ($positions as $position)
                        <option value="{{ $position->id }}" @selected($positionFilter === $position->id)>
                            {{ $position->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-sm btn-primary w-100">Tampilkan</button>
            </div>
        </div>
    </form>

    <div class="row g-3">
        <div class="col-12">
            <div class="border rounded bg-white">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 85px;">Peringkat</th>
                                <th>Karyawan</th>
                                <th>Departemen / Jabatan</th>
                                <th>Status</th>
                                <th class="text-end">Skor Akhir</th>
                                <th class="text-end">Rincian</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                @php
                                    $assessment = $row['assessment'];
                                    $rank = $row['rank'];
                                @endphp
                                <tr>
                                    <td class="tabular-nums">
                                        <span class="badge {{ $rank === 1 ? 'text-bg-primary' : 'text-bg-light border text-dark' }}">
                                            #{{ $rank }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-medium">{{ $assessment->employee->name }}</div>
                                        <div class="small text-muted tabular-nums">{{ $assessment->employee->employee_number }}</div>
                                    </td>
                                    <td class="small">
                                        <div>{{ $assessment->employee->department?->name ?? '—' }}</div>
                                        <div class="text-muted">{{ $assessment->employee->position?->name ?? '—' }}</div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $assessment->status->badgeClass() }}">
                                            {{ $assessment->status->label() }}
                                        </span>
                                    </td>
                                    <td class="text-end tabular-nums fw-semibold fs-6">
                                        {{ number_format((float) $assessment->final_score, 2, ',', '.') }}
                                    </td>
                                    <td class="text-end">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#breakdown-{{ $assessment->id }}"
                                            aria-expanded="false"
                                        >
                                            Kontribusi
                                        </button>
                                    </td>
                                </tr>
                                <tr class="collapse bg-light-subtle" id="breakdown-{{ $assessment->id }}">
                                    <td colspan="6" class="p-3">
                                        <div class="small fw-semibold mb-2">Rincian Kontribusi Indikator — {{ $assessment->employee->name }}</div>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered bg-white mb-0 small">
                                                <thead>
                                                    <tr>
                                                        <th>Indikator</th>
                                                        <th>Kriteria</th>
                                                        <th class="text-end">Nilai Mentah (x)</th>
                                                        <th class="text-end">Normalisasi (r)</th>
                                                        <th class="text-end">Bobot Akhir</th>
                                                        <th class="text-end">Kontribusi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($assessment->details as $detail)
                                                        <tr>
                                                            <td>{{ $detail->indicator->name }}</td>
                                                            <td>
                                                                <span class="badge {{ $detail->indicator->criterion_type->badgeClass() }}">
                                                                    {{ $detail->indicator->criterion_type->shortLabel() }}
                                                                </span>
                                                            </td>
                                                            <td class="text-end tabular-nums">{{ number_format((float) $detail->raw_value, 2, ',', '.') }}</td>
                                                            <td class="text-end tabular-nums">{{ number_format((float) $detail->normalized_score, 2, ',', '.') }}</td>
                                                            <td class="text-end tabular-nums">{{ number_format((float) $detail->weight_snapshot, 2, ',', '.') }}%</td>
                                                            <td class="text-end tabular-nums fw-medium">{{ number_format((float) $detail->final_contribution, 2, ',', '.') }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        Belum ada hasil perhitungan SAW untuk periode ini. Pastikan evaluasi berstatus <strong>Dalam Evaluasi</strong> / <strong>Terkalkulasi</strong> lalu klik <strong>Hitung Skor SAW</strong>.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="border rounded bg-white p-3 h-100">
                <h2 class="h6 mb-2">Cara Skor SAW Dihitung</h2>
                <p class="small text-muted mb-2">
                    Metode <strong>Simple Additive Weighting (SAW)</strong> menormalisasi nilai mentah tiap indikator ke rentang <code>0–1</code> lalu mengalikan dengan bobot akhir indikator (total bobot 100%).
                </p>
                <ul class="small mb-0 ps-3 d-flex flex-column gap-1">
                    <li><strong>Benefit:</strong> <code>r = x / max</code> (nilai lebih tinggi lebih baik; <code>max</code> berasal dari batas atas indikator atau nilai maksimum kelompok).</li>
                    <li><strong>Cost:</strong> <code>r = min / x</code> (nilai lebih rendah lebih baik; jika <code>x = 0</code> maka <code>r = 1</code>).</li>
                    <li><strong>Skor Akhir:</strong> <code>&Sigma;(bobot akhir &times; r) &times; 100</code> pada skala <code>0–100</code>.</li>
                    <li><strong>Peringkat:</strong> Menggunakan peringkat kompetisi (<code>1, 2, 2, 4</code>) apabila terdapat skor yang sama.</li>
                </ul>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="border rounded bg-white p-3 h-100">
                <h2 class="h6 mb-2">Parameter Normalisasi Terakhir</h2>
                @if ($latestRun)
                    <div class="small text-muted mb-2">
                        Dihitung oleh <strong>{{ $latestRun->actor?->name ?? 'Sistem' }}</strong> pada
                        <span class="tabular-nums">{{ $latestRun->run_at->setTimezone($timezone)->translatedFormat('d M Y H:i') }}</span>
                        (<code>{{ $latestRun->formula_version }}</code>).
                    </div>
                    <div class="row g-2 small">
                        @foreach (($latestRun->summary_inputs['normalization_parameters'] ?? []) as $param)
                            <div class="col-md-6">
                                <div class="border rounded p-2 bg-light-subtle h-100">
                                    <div class="fw-medium">{{ $param['name'] }}</div>
                                    <div class="text-muted tabular-nums">
                                        {{ strtoupper($param['criterion_type']) }} · Bobot {{ number_format((float) $param['weight'], 2, ',', '.') }}% ·
                                        Acuan ({{ $param['bound_type'] }}): <strong>{{ number_format((float) $param['reference_value'], 2, ',', '.') }}</strong>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="small text-muted mb-0">Belum ada eksekusi SAW untuk periode yang dipilih.</p>
                @endif
            </div>
        </div>
    </div>
@endsection
