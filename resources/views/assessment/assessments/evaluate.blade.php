@extends('layouts.app')

@section('title', 'Isi Nilai Penilaian — '.$assessment->employee->name)

@php
    $isLocked = $assessment->isLocked() || $assessment->period->status === \App\Domain\Assessment\Enums\AssessmentPeriodStatus::Locked;
    $canOverrideLocked = auth()->user()->can('assessments.override_locked');
    $progress = $assessment->progressCounts();
@endphp

@section('content')
    <x-page-header
        :title="'Evaluasi: '.$assessment->employee->name"
        :subtitle="$assessment->period->period_name.' · '.$assessment->period->template->name.' (v'.$assessment->period->template->version.')'"
    >
        <x-slot:actions>
            <a href="{{ route('assessments.index', ['period_id' => $assessment->period_id]) }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Daftar
            </a>
            <form method="POST" action="{{ route('assessments.evaluate.calculate', $assessment) }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-primary" @disabled($isLocked && ! $canOverrideLocked)>
                    <i class="bi bi-cpu me-1" aria-hidden="true"></i>
                    Hitung Otomatis
                </button>
            </form>
        </x-slot:actions>
    </x-page-header>

    @if ($isLocked)
        <div class="alert alert-warning small">
            Penilaian atau periode ini sudah <strong>dikunci</strong>.
            @if ($canOverrideLocked)
                Perubahan hanya diizinkan melalui permission <code>assessments.override_locked</code> dengan menyertakan alasan override.
            @else
                Perubahan nilai dan bukti dinonaktifkan.
            @endif
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger small">
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($assessment->approvals->isNotEmpty() && $assessment->approvals->first()->decision === \App\Domain\Assessment\Enums\AssessmentApprovalDecision::Rejected)
        <div class="alert alert-warning small">
            <strong>Dikembalikan oleh Approver ({{ $assessment->approvals->first()->approver?->name }}):</strong>
            {{ $assessment->approvals->first()->notes }}
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <form method="POST" action="{{ route('assessments.evaluate.store', $assessment) }}" class="border rounded bg-white p-3 mb-3">
                @csrf

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 border-bottom mb-3">
                    <div>
                        <span class="badge {{ $assessment->status->badgeClass() }} me-2">{{ $assessment->status->label() }}</span>
                        <span class="small text-muted tabular-nums">Progres: {{ $progress['filled'] }} / {{ $progress['total'] }} indikator terisi</span>
                    </div>
                    @if ($isLocked && $canOverrideLocked)
                        <div class="w-100 mt-2">
                            <label for="locked_override_reason" class="form-label small mb-1 text-danger fw-medium">Alasan Override Periode Terkunci *</label>
                            <input type="text" id="locked_override_reason" name="locked_override_reason" value="{{ old('locked_override_reason') }}" class="form-control form-control-sm" required>
                        </div>
                    @endif
                </div>

                @foreach ($assessment->details->groupBy(fn ($d) => $d->indicator->category?->name ?? 'Kategori') as $categoryName => $details)
                    <div class="mb-4">
                        <h2 class="h6 pb-2 border-bottom mb-3">{{ $categoryName }}</h2>

                        <div class="d-flex flex-column gap-3">
                            @foreach ($details as $detail)
                                @php
                                    $indicator = $detail->indicator;
                                    $latestEval = $detail->latestEvaluation;
                                @endphp
                                <div class="border rounded p-3 bg-light-subtle">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <div class="fw-semibold">{{ $indicator->name }}</div>
                                            <div class="small text-muted tabular-nums">
                                                Bobot Snapshot: <strong>{{ number_format((float) $detail->weight_snapshot, 2, ',', '.') }}%</strong>
                                                · Kriteria: {{ $indicator->criterion_type->shortLabel() }}
                                            </div>
                                        </div>
                                        <span class="badge {{ $indicator->source_type->badgeClass() }}">{{ $indicator->source_type->label() }}</span>
                                    </div>

                                    @if ($indicator->source_type === \App\Domain\Assessment\Enums\IndicatorSourceType::Automatic)
                                        <div class="row g-2 small">
                                            <div class="col-sm-6">
                                                <div class="text-muted">Nilai Sistem (<code>{{ $indicator->formulaConfig?->calculator_key }}</code>)</div>
                                                <div class="fw-semibold tabular-nums fs-6">
                                                    {{ $detail->system_value !== null ? number_format((float) $detail->system_value, 2, ',', '.') : 'Belum dihitung' }}
                                                </div>
                                            </div>
                                            <div class="col-sm-6">
                                                <div class="text-muted">Nilai Mentah Aktif</div>
                                                <div class="fw-semibold tabular-nums fs-6">
                                                    {{ $detail->raw_value !== null ? number_format((float) $detail->raw_value, 2, ',', '.') : '—' }}
                                                </div>
                                            </div>
                                        </div>
                                    @elseif ($indicator->source_type === \App\Domain\Assessment\Enums\IndicatorSourceType::Manual)
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <label class="form-label small mb-1">Pilih Skala Nilai *</label>
                                                <select name="entries[{{ $detail->id }}][indicator_value_id]" class="form-select form-select-sm" @disabled($isLocked && ! $canOverrideLocked)>
                                                    <option value="">Pilih skala...</option>
                                                    @foreach ($indicator->scaleValues as $scale)
                                                        <option
                                                            value="{{ $scale->id }}"
                                                            @selected((int) old("entries.{$detail->id}.indicator_value_id", $latestEval?->indicator_value_id) === $scale->id)
                                                        >
                                                            {{ number_format((float) $scale->score_value, 2, ',', '.') }} — {{ $scale->label }}
                                                            @if ($scale->description) ({{ $scale->description }}) @endif
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small mb-1">Komentar Evaluator</label>
                                                <input
                                                    type="text"
                                                    name="entries[{{ $detail->id }}][comment]"
                                                    value="{{ old("entries.{$detail->id}.comment", $latestEval?->comment) }}"
                                                    class="form-control form-control-sm"
                                                    placeholder="Catatan singkat evaluator..."
                                                    @disabled($isLocked && ! $canOverrideLocked)
                                                >
                                            </div>
                                        </div>
                                    @else
                                        <div class="row g-2 align-items-end">
                                            <div class="col-md-4">
                                                <div class="small text-muted mb-1">Nilai Saran Sistem</div>
                                                <div class="border rounded bg-white px-2 py-1 small tabular-nums">
                                                    {{ $detail->system_value !== null ? number_format((float) $detail->system_value, 2, ',', '.') : 'Belum dihitung' }}
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small mb-1">
                                                    Nilai Akhir ({{ number_format((float) $indicator->minimum_value, 0) }}–{{ number_format((float) $indicator->maximum_value, 0) }})
                                                </label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="{{ $indicator->minimum_value }}"
                                                    max="{{ $indicator->maximum_value }}"
                                                    name="entries[{{ $detail->id }}][score_value]"
                                                    value="{{ old("entries.{$detail->id}.score_value", $detail->raw_value !== null ? (float) $detail->raw_value : '') }}"
                                                    class="form-control form-control-sm tabular-nums"
                                                    @disabled($isLocked && ! $canOverrideLocked)
                                                >
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small mb-1">Alasan Override (wajib jika ubah saran)</label>
                                                <input
                                                    type="text"
                                                    name="entries[{{ $detail->id }}][override_reason]"
                                                    value="{{ old("entries.{$detail->id}.override_reason", $latestEval?->override_reason) }}"
                                                    class="form-control form-control-sm"
                                                    placeholder="Wajib jika berbeda dari nilai sistem"
                                                    @disabled($isLocked && ! $canOverrideLocked)
                                                >
                                            </div>
                                            <div class="col-12">
                                                <input
                                                    type="text"
                                                    name="entries[{{ $detail->id }}][comment]"
                                                    value="{{ old("entries.{$detail->id}.comment", $latestEval?->comment) }}"
                                                    class="form-control form-control-sm"
                                                    placeholder="Komentar evaluator (opsional)"
                                                    @disabled($isLocked && ! $canOverrideLocked)
                                                >
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="d-flex flex-wrap justify-content-end gap-2 pt-2 border-top">
                    <button type="submit" class="btn btn-sm btn-primary" @disabled($isLocked && ! $canOverrideLocked)>
                        Simpan Nilai Evaluasi
                    </button>
                </div>
            </form>

            @if (! $isLocked)
                <div class="border rounded bg-white p-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="small text-muted">
                        Alur status berikutnya untuk penilaian ini:
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if ($assessment->status === \App\Domain\Assessment\Enums\AssessmentStatus::InEvaluation)
                            <form method="POST" action="{{ route('assessments.status.transition', $assessment) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="calculated">
                                <button type="submit" class="btn btn-sm btn-outline-info">Finalisasi Terkalkulasi</button>
                            </form>
                        @elseif ($assessment->status === \App\Domain\Assessment\Enums\AssessmentStatus::Calculated)
                            <form method="POST" action="{{ route('assessments.status.transition', $assessment) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="in_approval">
                                <button type="submit" class="btn btn-sm btn-success">Ajukan Approval</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="border rounded bg-white p-3 mb-3">
                <h2 class="h6 mb-3">Bukti Penilaian (Privat)</h2>

                @if (! $isLocked || $canOverrideLocked)
                    <form method="POST" action="{{ route('assessments.evidences.store', $assessment) }}" enctype="multipart/form-data" class="mb-3 pb-3 border-bottom">
                        @csrf
                        <div class="mb-2">
                            <input type="file" name="file" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <input type="text" name="description" class="form-control form-control-sm" placeholder="Deskripsi bukti...">
                        </div>
                        <button type="submit" class="btn btn-sm btn-outline-primary w-100">Unggah Bukti</button>
                    </form>
                @endif

                @forelse ($assessment->evidences as $evidence)
                    <div class="d-flex justify-content-between align-items-start gap-2 small py-2 border-bottom">
                        <div class="min-w-0">
                            <a href="{{ route('assessments.evidences.download', [$assessment, $evidence]) }}" class="fw-medium text-truncate d-block">
                                {{ $evidence->original_name }}
                            </a>
                            <div class="text-muted">{{ $evidence->description ?: $evidence->uploader?->name }}</div>
                        </div>
                        @if (! $isLocked || $canOverrideLocked)
                            <form method="POST" action="{{ route('assessments.evidences.destroy', [$assessment, $evidence]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">&times;</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-muted small mb-0">Belum ada bukti pendukung.</p>
                @endforelse
            </div>

            <div class="border rounded bg-white p-3">
                <h2 class="h6 mb-3">Riwayat Kalkulasi Otomatis</h2>
                @forelse ($assessment->calculationRuns as $run)
                    <div class="small py-2 border-bottom">
                        <div class="fw-medium">{{ $run->actor?->name }}</div>
                        <div class="text-muted tabular-nums">{{ $run->run_at->setTimezone($timezone)->translatedFormat('d M Y H:i') }}</div>
                        <div class="text-muted"><code>{{ $run->formula_version }}</code></div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">Belum pernah menjalankan "Hitung Otomatis".</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
