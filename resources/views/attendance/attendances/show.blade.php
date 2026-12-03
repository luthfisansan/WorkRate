@extends('layouts.app')

@section('title', 'Detail Absensi — '.$attendance->employee->name)

@section('content')
    <x-page-header
        :title="$attendance->employee->name.' · '.$attendance->attendance_date->translatedFormat('d M Y')"
        :subtitle="$attendance->employee->employee_number.' · '.$attendance->employee->department?->name.' · '.$attendance->employee->position?->name"
    >
        <x-slot:actions>
            <a href="{{ route('attendances.index', ['date' => $attendance->attendance_date->toDateString()]) }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Absensi
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($isLocked)
        <div class="alert alert-warning small">
            Tanggal absensi ini masuk dalam periode terkunci{{ $lockedPeriodName ? ' ('.$lockedPeriodName.')' : '' }}.
            Koreksi hanya diizinkan dengan permission <code>attendance.override_locked</code>.
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="border rounded bg-white p-3 mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 mb-0">Ringkasan Absensi</h2>
                    <span class="badge {{ $attendance->status->badgeClass() }}">{{ $attendance->status->label() }}</span>
                </div>

                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted fw-normal">Tanggal Kerja</dt>
                    <dd class="col-7 tabular-nums">{{ $attendance->attendance_date->translatedFormat('d M Y') }}</dd>

                    <dt class="col-5 text-muted fw-normal">Jadwal Aktif</dt>
                    <dd class="col-7">
                        @if ($schedule)
                            <div>{{ $schedule->name }}</div>
                            <div class="text-muted tabular-nums">
                                {{ $schedule->formattedRange() }} · Toleransi {{ $schedule->late_tolerance_minutes }} mnt
                                @if ($schedule->isCrossDay())
                                    <span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle ms-1">Shift Lintas Hari</span>
                                @endif
                            </div>
                        @else
                            <span class="text-muted">Tidak ada jadwal khusus</span>
                        @endif
                    </dd>

                    <dt class="col-5 text-muted fw-normal">Check-In</dt>
                    <dd class="col-7 tabular-nums">
                        {{ $attendance->check_in ? $attendance->check_in->setTimezone($timezone)->translatedFormat('d M Y H:i') : '—' }}
                    </dd>

                    <dt class="col-5 text-muted fw-normal">Check-Out</dt>
                    <dd class="col-7 tabular-nums">
                        {{ $attendance->check_out ? $attendance->check_out->setTimezone($timezone)->translatedFormat('d M Y H:i') : '—' }}
                    </dd>

                    <dt class="col-5 text-muted fw-normal">Dicatat Oleh</dt>
                    <dd class="col-7">{{ $attendance->recorder?->name ?? 'Sistem' }}</dd>

                    <dt class="col-5 text-muted fw-normal mb-0">Catatan</dt>
                    <dd class="col-7 mb-0">{{ $attendance->notes ?: '—' }}</dd>
                </dl>
            </div>

            @can('attendance.record')
                @if (! $isLocked || auth()->user()->can('attendance.override_locked'))
                    <div class="border rounded bg-white p-3">
                        <h2 class="h6 mb-3">Koreksi Absensi</h2>

                        @if ($errors->has('attendance'))
                            <div class="alert alert-danger small py-2">{{ $errors->first('attendance') }}</div>
                        @endif

                        <form method="POST" action="{{ route('attendances.record') }}">
                            @csrf
                            <input type="hidden" name="employee_id" value="{{ $attendance->employee_id }}">
                            <input type="hidden" name="attendance_date" value="{{ $attendance->attendance_date->toDateString() }}">

                            <div class="mb-2">
                                <label for="edit_status" class="form-label small mb-1">Status</label>
                                <select id="edit_status" name="status" class="form-select form-select-sm" required>
                                    <option value="auto">Otomatis dari Jadwal &amp; Check-In</option>
                                    @foreach ($statusOptions as $value => $label)
                                        <option value="{{ $value }}" @selected(old('status', $attendance->status->value) === $value)>
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-12">
                                    <label for="edit_check_in" class="form-label small mb-1">Check-In</label>
                                    <input
                                        type="datetime-local"
                                        id="edit_check_in"
                                        name="check_in"
                                        value="{{ old('check_in', $attendance->check_in?->setTimezone($timezone)->format('Y-m-d\TH:i')) }}"
                                        class="form-control form-control-sm"
                                    >
                                </div>
                                <div class="col-12">
                                    <label for="edit_check_out" class="form-label small mb-1">Check-Out</label>
                                    <input
                                        type="datetime-local"
                                        id="edit_check_out"
                                        name="check_out"
                                        value="{{ old('check_out', $attendance->check_out?->setTimezone($timezone)->format('Y-m-d\TH:i')) }}"
                                        class="form-control form-control-sm"
                                    >
                                </div>
                            </div>

                            <div class="mb-2">
                                <label for="edit_notes" class="form-label small mb-1">Catatan</label>
                                <textarea id="edit_notes" name="notes" rows="2" class="form-control form-control-sm">{{ old('notes', $attendance->notes) }}</textarea>
                            </div>

                            <div class="mb-3">
                                <label for="edit_reason" class="form-label small mb-1">Alasan Koreksi <span class="text-danger">*</span></label>
                                <input
                                    type="text"
                                    id="edit_reason"
                                    name="reason"
                                    value="{{ old('reason') }}"
                                    class="form-control form-control-sm"
                                    placeholder="Wajib menjelaskan alasan perubahan..."
                                    required
                                >
                            </div>

                            <button type="submit" class="btn btn-sm btn-primary w-100">
                                Simpan Koreksi &amp; Catat Audit
                            </button>
                        </form>
                    </div>
                @endif
            @endcan
        </div>

        <div class="col-lg-7">
            <div class="border rounded bg-white p-3">
                <h2 class="h6 mb-3">Riwayat Audit Absensi (<code>attendance_audits</code>)</h2>

                @if ($attendance->audits->isEmpty())
                    <p class="text-muted small mb-0">Belum ada koreksi pada data absensi ini.</p>
                @else
                    <div class="d-flex flex-column gap-3">
                        @foreach ($attendance->audits as $audit)
                            <div class="border rounded p-3 bg-light-subtle">
                                <div class="d-flex flex-wrap justify-content-between gap-2 small mb-2">
                                    <span class="fw-semibold">{{ $audit->changer?->name ?? 'Pengguna' }}</span>
                                    <span class="text-muted tabular-nums">
                                        {{ $audit->changed_at->setTimezone($timezone)->translatedFormat('d M Y H:i') }}
                                    </span>
                                </div>
                                <div class="small mb-2">
                                    <span class="text-muted">Alasan:</span>
                                    <span class="fw-medium">{{ $audit->reason }}</span>
                                </div>
                                <div class="row g-2 small">
                                    <div class="col-sm-6">
                                        <div class="text-muted mb-1">Nilai Sebelumnya</div>
                                        <div class="border rounded bg-white p-2">
                                            <div>Status: <strong>{{ $audit->old_values['status'] ?? '—' }}</strong></div>
                                            <div class="tabular-nums text-muted">
                                                In: {{ isset($audit->old_values['check_in']) ? \Carbon\CarbonImmutable::parse($audit->old_values['check_in'])->setTimezone($timezone)->format('d/m H:i') : '—' }}
                                                · Out: {{ isset($audit->old_values['check_out']) ? \Carbon\CarbonImmutable::parse($audit->old_values['check_out'])->setTimezone($timezone)->format('d/m H:i') : '—' }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="text-muted mb-1">Nilai Sesudah</div>
                                        <div class="border rounded bg-white p-2">
                                            <div>Status: <strong>{{ $audit->new_values['status'] ?? '—' }}</strong></div>
                                            <div class="tabular-nums text-muted">
                                                In: {{ isset($audit->new_values['check_in']) ? \Carbon\CarbonImmutable::parse($audit->new_values['check_in'])->setTimezone($timezone)->format('d/m H:i') : '—' }}
                                                · Out: {{ isset($audit->new_values['check_out']) ? \Carbon\CarbonImmutable::parse($audit->new_values['check_out'])->setTimezone($timezone)->format('d/m H:i') : '—' }}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
