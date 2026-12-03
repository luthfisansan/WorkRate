@extends('layouts.app')

@section('title', 'Approval Penilaian — '.$assessment->employee->name)

@section('content')
    <x-page-header
        :title="'Approval Penilaian: '.$assessment->employee->name"
        :subtitle="$assessment->period->period_name.' · '.$assessment->period->template->name.' (v'.$assessment->period->template->version.')'"
    >
        <x-slot:actions>
            <a href="{{ route('assessments.index', ['period_id' => $assessment->period_id]) }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Daftar
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('approval'))
        <div class="alert alert-danger small">{{ $errors->first('approval') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="border rounded bg-white p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 mb-0">Rincian Nilai Indikator</h2>
                    <span class="badge {{ $assessment->status->badgeClass() }}">{{ $assessment->status->label() }}</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Indikator</th>
                                <th>Sumber</th>
                                <th class="text-end">Bobot Snapshot</th>
                                <th class="text-end">Nilai Sistem</th>
                                <th class="text-end">Nilai Akhir</th>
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
                                        {{ $detail->system_value !== null ? number_format((float) $detail->system_value, 2, ',', '.') : '—' }}
                                    </td>
                                    <td class="text-end tabular-nums fw-semibold">
                                        {{ $detail->raw_value !== null ? number_format((float) $detail->raw_value, 2, ',', '.') : '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="border rounded bg-white p-3">
                <h2 class="h6 mb-3">Catatan Evaluator &amp; Umpan Balik Karyawan</h2>
                @forelse ($assessment->evaluations as $evaluation)
                    <div class="small py-2 border-bottom">
                        <div class="d-flex justify-content-between">
                            <strong>{{ $evaluation->detail?->indicator?->name }}</strong>
                            <span class="text-muted">{{ $evaluation->evaluator?->name }}</span>
                        </div>
                        @if ($evaluation->override_reason)
                            <div class="text-warning-emphasis">Alasan override: {{ $evaluation->override_reason }}</div>
                        @endif
                        @if ($evaluation->comment)
                            <div class="text-muted">{{ $evaluation->comment }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-muted small">Belum ada evaluasi manual.</p>
                @endforelse

                @if ($assessment->feedbacks->isNotEmpty())
                    <h3 class="h6 mt-3 mb-2">Umpan Balik Karyawan</h3>
                    @foreach ($assessment->feedbacks as $fb)
                        <div class="border rounded p-2 small bg-light-subtle mb-2">
                            <div>{{ $fb->feedback }}</div>
                            <div class="text-muted mt-1">{{ $fb->created_at->setTimezone($timezone)->translatedFormat('d M Y H:i') }}</div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            <div class="border rounded bg-white p-3 mb-3">
                <h2 class="h6 mb-3">Keputusan Approval</h2>
                <form method="POST" action="{{ route('assessments.approve.decide', $assessment) }}">
                    @csrf
                    <div class="mb-3">
                        <label for="notes" class="form-label small mb-1">Catatan (wajib jika menolak)</label>
                        <textarea id="notes" name="notes" rows="3" class="form-control form-control-sm" placeholder="Catatan persetujuan atau alasan pengembalian...">{{ old('notes') }}</textarea>
                    </div>
                    <div class="d-grid gap-2">
                        <button type="submit" name="decision" value="approved" class="btn btn-sm btn-success">
                            Setujui Penilaian
                        </button>
                        <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-outline-danger">
                            Tolak &amp; Kembalikan ke Evaluasi
                        </button>
                    </div>
                </form>
            </div>

            <div class="border rounded bg-white p-3">
                <h2 class="h6 mb-3">Bukti Pendukung</h2>
                @forelse ($assessment->evidences as $evidence)
                    <div class="small py-1">
                        <a href="{{ route('assessments.evidences.download', [$assessment, $evidence]) }}">
                            {{ $evidence->original_name }}
                        </a>
                    </div>
                @empty
                    <p class="text-muted small mb-0">Tidak ada lampiran bukti.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
