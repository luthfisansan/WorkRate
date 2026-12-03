@extends('layouts.app')

@section('title', 'Hasil Penilaian — '.$assessment->employee->name)

@php
    $actorEmployee = auth()->user()->employeeInActiveCompany();
    $isOwner = $actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id;
@endphp

@section('content')
    <x-page-header
        :title="$assessment->employee->name.' · '.$assessment->period->period_name"
        :subtitle="$assessment->employee->employee_number.' · '.$assessment->period->template->name.' (v'.$assessment->period->template->version.')'"
    >
        <x-slot:actions>
            <a href="{{ route('assessments.index', ['period_id' => $assessment->period_id]) }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Daftar
            </a>
            @if ($assessment->status === \App\Domain\Assessment\Enums\AssessmentStatus::Approved && auth()->user()->can('lock', $assessment))
                <form method="POST" action="{{ route('assessments.status.transition', $assessment) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="locked">
                    <button type="submit" class="btn btn-sm btn-dark">
                        <i class="bi bi-lock me-1" aria-hidden="true"></i>
                        Kunci Penilaian
                    </button>
                </form>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('assessment') || $errors->has('feedback'))
        <div class="alert alert-danger small">{{ $errors->first('assessment') ?: $errors->first('feedback') }}</div>
    @endif

    @if ($assessment->scoreSnapshot)
        <div class="alert alert-secondary small d-flex align-items-center gap-2">
            <i class="bi bi-shield-check" aria-hidden="true"></i>
            <div>
                Penilaian ini telah <strong>dikunci</strong> pada
                {{ $assessment->scoreSnapshot->locked_at->setTimezone($timezone)->translatedFormat('d M Y H:i') }}
                oleh {{ $assessment->scoreSnapshot->locker?->name ?? 'Sistem' }} (snapshot tersimpan immutable).
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="border rounded bg-white p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 mb-0">Rincian Indikator Penilaian</h2>
                    <div class="d-flex align-items-center gap-2">
                        @if ($assessment->final_score !== null)
                            <span class="badge text-bg-primary tabular-nums">
                                Skor Akhir SAW: {{ number_format((float) $assessment->final_score, 2, ',', '.') }}
                            </span>
                        @endif
                        <span class="badge {{ $assessment->status->badgeClass() }}">{{ $assessment->status->label() }}</span>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Indikator</th>
                                <th>Sumber</th>
                                <th class="text-end">Bobot Snapshot</th>
                                <th class="text-end">Nilai Mentah</th>
                                <th class="text-end">Normalisasi (r)</th>
                                <th class="text-end">Kontribusi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($assessment->details as $detail)
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $detail->indicator->name }}</div>
                                        <div class="small text-muted">{{ $detail->indicator->category?->name }}</div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $detail->indicator->source_type->badgeClass() }}">
                                            {{ $detail->indicator->source_type->label() }}
                                        </span>
                                    </td>
                                    <td class="text-end tabular-nums">{{ number_format((float) $detail->weight_snapshot, 2, ',', '.') }}%</td>
                                    <td class="text-end tabular-nums">
                                        {{ $detail->raw_value !== null ? number_format((float) $detail->raw_value, 2, ',', '.') : '—' }}
                                    </td>
                                    <td class="text-end tabular-nums">
                                        {{ $detail->normalized_score !== null ? number_format((float) $detail->normalized_score, 2, ',', '.') : '—' }}
                                    </td>
                                    <td class="text-end tabular-nums fw-semibold">
                                        {{ $detail->final_contribution !== null ? number_format((float) $detail->final_contribution, 2, ',', '.') : '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="border rounded bg-white p-3">
                <h2 class="h6 mb-3">Umpan Balik Karyawan</h2>

                @if ($isOwner && $assessment->status->allowsFeedback())
                    <form method="POST" action="{{ route('assessments.feedback.store', $assessment) }}" class="mb-3 pb-3 border-bottom">
                        @csrf
                        <div class="mb-2">
                            <textarea name="feedback" rows="3" class="form-control form-control-sm" placeholder="Tuliskan umpan balik Anda terhadap hasil evaluasi ini..." required></textarea>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">Kirim Umpan Balik</button>
                    </form>
                @endif

                @forelse ($assessment->feedbacks as $fb)
                    <div class="border rounded p-2 small bg-light-subtle mb-2">
                        <div>{{ $fb->feedback }}</div>
                        <div class="text-muted mt-1">
                            {{ $fb->submitter?->name }} · {{ $fb->created_at->setTimezone($timezone)->translatedFormat('d M Y H:i') }}
                        </div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">Belum ada umpan balik karyawan.</p>
                @endforelse
            </div>
        </div>

        <div class="col-lg-4">
            <div class="border rounded bg-white p-3 mb-3">
                <h2 class="h6 mb-3">Riwayat Approval</h2>
                @forelse ($assessment->approvals as $approval)
                    <div class="small py-2 border-bottom">
                        <span class="badge {{ $approval->decision->badgeClass() }} mb-1">{{ $approval->decision->label() }}</span>
                        <div class="fw-medium">{{ $approval->approver?->name }}</div>
                        @if ($approval->notes)
                            <div class="text-muted">{{ $approval->notes }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-muted small mb-0">Belum ada riwayat approval.</p>
                @endforelse
            </div>

            <div class="border rounded bg-white p-3">
                <h2 class="h6 mb-3">Bukti Penilaian</h2>
                @forelse ($assessment->evidences as $evidence)
                    <div class="small py-1">
                        <a href="{{ route('assessments.evidences.download', [$assessment, $evidence]) }}">
                            {{ $evidence->original_name }}
                        </a>
                        @if ($evidence->description)
                            <div class="text-muted">{{ $evidence->description }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-muted small mb-0">Tidak ada bukti pendukung.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
