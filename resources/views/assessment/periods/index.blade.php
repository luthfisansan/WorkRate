@extends('layouts.app')

@section('title', 'Periode Penilaian Triwulan')

@section('content')
    <x-page-header
        title="Periode Penilaian Triwulan"
        subtitle="Jadwalkan periode evaluasi Q1–Q4 untuk template aktif tanpa rentang tanggal tumpang tindih."
    >
        <x-slot:actions>
            <a href="{{ route('assessment-templates.index') }}" class="btn btn-sm btn-outline-secondary">
                Template Penilaian
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('period'))
        <div class="alert alert-danger small">{{ $errors->first('period') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <form method="GET" action="{{ route('assessment-periods.index') }}" class="border rounded bg-white p-3 mb-3">
                <div class="row g-2 align-items-end">
                    <div class="col-sm-4">
                        <label for="filter_template" class="form-label small mb-1">Template</label>
                        <select id="filter_template" name="template_id" class="form-select form-select-sm">
                            <option value="">Semua Template</option>
                            @foreach ($allTemplates as $tpl)
                                <option value="{{ $tpl->id }}" @selected($templateFilter === $tpl->id)>
                                    {{ $tpl->name }} (v{{ $tpl->version }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-3">
                        <label for="filter_status" class="form-label small mb-1">Status</label>
                        <select id="filter_status" name="status" class="form-select form-select-sm">
                            <option value="">Semua Status</option>
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-3">
                        <label for="filter_search" class="form-label small mb-1">Cari Periode</label>
                        <input type="text" id="filter_search" name="search" value="{{ $search }}" placeholder="Q1 2026..." class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-2">
                        <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                    </div>
                </div>
            </form>

            <div class="border rounded bg-white">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Periode</th>
                                <th>Template &amp; Jabatan</th>
                                <th>Rentang Tanggal</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($periods as $period)
                                <tr>
                                    <td class="fw-medium">{{ $period->period_name }}</td>
                                    <td class="small">
                                        <div>
                                            {{ $period->template->name }}
                                            <span class="badge text-bg-light border text-dark">v{{ $period->template->version }}</span>
                                        </div>
                                        <div class="text-muted">{{ $period->template->position?->name }}</div>
                                    </td>
                                    <td class="small tabular-nums">
                                        {{ $period->start_date->translatedFormat('d M Y') }} – {{ $period->end_date->translatedFormat('d M Y') }}
                                    </td>
                                    <td>
                                        <span class="badge {{ $period->status->badgeClass() }}">{{ $period->status->label() }}</span>
                                    </td>
                                    <td class="text-end">
                                        @can('update', $period)
                                            @if ($period->status === \App\Domain\Assessment\Enums\AssessmentPeriodStatus::Draft)
                                                <form method="POST" action="{{ route('assessment-periods.open', $period) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-success">Buka Periode</button>
                                                </form>
                                            @elseif ($period->status === \App\Domain\Assessment\Enums\AssessmentPeriodStatus::Open)
                                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                                    <form method="POST" action="{{ route('assessment-periods.open', $period) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-primary">Buat Penilaian</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('assessment-periods.status.update', $period) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="locked">
                                                        <button type="submit" class="btn btn-sm btn-outline-dark">Kunci</button>
                                                    </form>
                                                </div>
                                            @else
                                                <a href="{{ route('assessments.index', ['period_id' => $period->id]) }}" class="btn btn-sm btn-outline-secondary">Lihat</a>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">
                                        Belum ada periode penilaian terdaftar.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($periods->hasPages())
                    <div class="p-3 border-top">
                        {{ $periods->links() }}
                    </div>
                @endif
            </div>
        </div>

        @can('create', \App\Domain\Assessment\Models\AssessmentPeriod::class)
            <div class="col-lg-4">
                <div class="border rounded bg-white p-3 mb-3">
                    <h2 class="h6 mb-2">Buat Periode Q1–Q4 untuk Tahun X</h2>
                    <p class="text-muted small mb-3">
                        Otomatis membuat 4 periode triwulan (Q1–Q4) untuk satu tahun kalender dari template berstatus aktif.
                    </p>
                    <form method="POST" action="{{ route('assessment-periods.generate-quarters') }}">
                        @csrf
                        <div class="mb-2">
                            <label for="q_template_id" class="form-label small mb-1">Template Aktif</label>
                            <select id="q_template_id" name="template_id" class="form-select form-select-sm" required>
                                <option value="">Pilih template aktif...</option>
                                @foreach ($activeTemplates as $tpl)
                                    <option value="{{ $tpl->id }}">
                                        {{ $tpl->name }} (v{{ $tpl->version }} · {{ $tpl->position?->name }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="q_year" class="form-label small mb-1">Tahun</label>
                            <input type="number" id="q_year" name="year" min="2020" max="2100" value="{{ old('year', now()->year) }}" class="form-control form-control-sm tabular-nums" required>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary w-100">
                            Buat Periode Q1–Q4
                        </button>
                    </form>
                </div>

                <div class="border rounded bg-white p-3">
                    <h2 class="h6 mb-3">Buat Periode Satuan</h2>
                    <form method="POST" action="{{ route('assessment-periods.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label for="p_template_id" class="form-label small mb-1">Template Aktif</label>
                            <select id="p_template_id" name="template_id" class="form-select form-select-sm" required>
                                <option value="">Pilih template aktif...</option>
                                @foreach ($activeTemplates as $tpl)
                                    <option value="{{ $tpl->id }}" @selected((int) old('template_id') === $tpl->id)>
                                        {{ $tpl->name }} (v{{ $tpl->version }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label for="period_name" class="form-label small mb-1">Nama Periode</label>
                            <input type="text" id="period_name" name="period_name" value="{{ old('period_name') }}" placeholder="Mis. Q2 2026" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label for="start_date" class="form-label small mb-1">Tanggal Mulai</label>
                            <input type="date" id="start_date" name="start_date" value="{{ old('start_date') }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-3">
                            <label for="end_date" class="form-label small mb-1">Tanggal Selesai</label>
                            <input type="date" id="end_date" name="end_date" value="{{ old('end_date') }}" class="form-control form-control-sm" required>
                        </div>
                        <button type="submit" class="btn btn-sm btn-outline-primary w-100">
                            Simpan Periode
                        </button>
                    </form>
                </div>
            </div>
        @endcan
    </div>
@endsection
