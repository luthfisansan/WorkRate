@extends('layouts.app')

@section('title', 'Daftar Penilaian Karyawan')

@section('content')
    <x-page-header
        title="Evaluasi & Siklus Penilaian"
        subtitle="Pantau progres pengisian indikator, lakukan kalkulasi otomatis, approval, hingga penguncian penilaian."
    >
        <x-slot:actions>
            @can('assessments.periods.manage')
                <a href="{{ route('assessment-periods.index') }}" class="btn btn-sm btn-outline-secondary">
                    Kelola Periode
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('assessment'))
        <div class="alert alert-danger small">{{ $errors->first('assessment') }}</div>
    @endif

    <form method="GET" action="{{ route('assessments.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-sm-6 col-md-4">
                <label for="period_id" class="form-label small mb-1">Periode Penilaian</label>
                <select id="period_id" name="period_id" class="form-select form-select-sm">
                    <option value="">Semua Periode</option>
                    @foreach ($periods as $period)
                        <option value="{{ $period->id }}" @selected($periodFilter === $period->id)>
                            {{ $period->period_name }} · {{ $period->template?->name }} ({{ $period->status->label() }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-md-3">
                <label for="status" class="form-label small mb-1">Status Penilaian</label>
                <select id="status" name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @if ($canSeeAll)
                <div class="col-sm-8 col-md-3">
                    <label for="search" class="form-label small mb-1">Cari Karyawan</label>
                    <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Nama / NIP..." class="form-control form-control-sm">
                </div>
            @endif
            <div class="col-sm-4 col-md-2">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
            </div>
        </div>
    </form>

    <div class="border rounded bg-white">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Karyawan</th>
                        <th>Periode &amp; Template</th>
                        <th>Progres Indikator</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($assessments as $assessment)
                        @php
                            $progress = $assessment->progressCounts();
                            $isOwn = $actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id;
                            $percent = $progress['total'] > 0 ? round(($progress['filled'] / $progress['total']) * 100) : 0;
                        @endphp
                        <tr>
                            <td>
                                <div class="fw-medium">{{ $assessment->employee->name }}</div>
                                <div class="small text-muted">
                                    {{ $assessment->employee->employee_number }} · {{ $assessment->employee->position?->name }}
                                </div>
                            </td>
                            <td class="small">
                                <div class="fw-medium">{{ $assessment->period->period_name }}</div>
                                <div class="text-muted">
                                    {{ $assessment->period->template?->name }} (v{{ $assessment->period->template?->version }})
                                </div>
                            </td>
                            <td style="min-width: 170px;">
                                <div class="d-flex justify-content-between small tabular-nums mb-1">
                                    <span>{{ $progress['filled'] }} / {{ $progress['total'] }} indikator</span>
                                    <span>{{ $percent }}%</span>
                                </div>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar" role="progressbar" style="width: {{ $percent }}%"></div>
                                </div>
                            </td>
                            <td>
                                <span class="badge {{ $assessment->status->badgeClass() }}">
                                    {{ $assessment->status->label() }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    @can('evaluate', $assessment)
                                        @if (! $assessment->isLocked() || auth()->user()->can('assessments.override_locked'))
                                            <a href="{{ route('assessments.evaluate.edit', $assessment) }}" class="btn btn-sm btn-outline-primary">
                                                Isi Nilai
                                            </a>
                                        @endif
                                    @endcan

                                    @if ($assessment->status === \App\Domain\Assessment\Enums\AssessmentStatus::InApproval && auth()->user()->can('approve', $assessment))
                                        <a href="{{ route('assessments.approve.show', $assessment) }}" class="btn btn-sm btn-success">
                                            Approval
                                        </a>
                                    @endif

                                    @if ($assessment->status === \App\Domain\Assessment\Enums\AssessmentStatus::Approved && auth()->user()->can('lock', $assessment))
                                        <form method="POST" action="{{ route('assessments.status.transition', $assessment) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="locked">
                                            <button type="submit" class="btn btn-sm btn-outline-dark">Kunci</button>
                                        </form>
                                    @endif

                                    @can('view', $assessment)
                                        <a href="{{ route('assessments.show', $assessment) }}" class="btn btn-sm btn-outline-secondary">
                                            {{ $isOwn ? 'Lihat Hasil' : 'Detail' }}
                                        </a>
                                    @else
                                        @if ($isOwn && $assessment->status->allowsFeedback())
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-info"
                                                data-bs-toggle="modal"
                                                data-bs-target="#feedback-modal-{{ $assessment->id }}"
                                            >
                                                Tulis Umpan Balik
                                            </button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                Belum ada penilaian pada filter yang dipilih. Buka periode triwulan di halaman Periode untuk membuat penilaian karyawan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($assessments->hasPages())
            <div class="p-3 border-top">
                {{ $assessments->links() }}
            </div>
        @endif
    </div>

    @foreach ($assessments as $assessment)
        @if ($actorEmployee !== null && (int) $assessment->employee_id === (int) $actorEmployee->id && $assessment->status->allowsFeedback())
            <div class="modal fade" id="feedback-modal-{{ $assessment->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ route('assessments.feedback.store', $assessment) }}" class="modal-content">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title h6">Umpan Balik — {{ $assessment->period->period_name }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted">Status saat ini: {{ $assessment->status->label() }}. Hasil akhir penilaian akan terlihat setelah disetujui.</p>
                            <textarea name="feedback" rows="4" class="form-control form-control-sm" placeholder="Tuliskan catatan atau refleksi kinerja Anda..." required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-sm btn-primary">Kirim Umpan Balik</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach
@endsection
