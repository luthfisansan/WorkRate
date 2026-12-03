@extends('layouts.app')

@section('title', 'Input Massal Absensi')

@section('content')
    <x-page-header
        title="Input Massal Absensi"
        subtitle="Catat atau perbarui absensi seluruh karyawan aktif untuk satu tanggal kerja."
    >
        <x-slot:actions>
            <a href="{{ route('attendances.index', ['date' => $date]) }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Absensi
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('attendance'))
        <div class="alert alert-danger small">{{ $errors->first('attendance') }}</div>
    @endif

    @if ($isLocked)
        <div class="alert alert-warning small">
            Tanggal <strong>{{ \Carbon\CarbonImmutable::parse($date)->translatedFormat('d M Y') }}</strong>
            berada pada periode penilaian terkunci. Penyimpanan membutuhkan permission <code>attendance.override_locked</code>.
        </div>
    @endif

    <form method="GET" action="{{ route('attendances.bulk.create') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-sm-4 col-md-3">
                <label for="bulk_date" class="form-label small mb-1">Pilih Tanggal Kerja</label>
                <input type="date" id="bulk_date" name="date" value="{{ $date }}" class="form-control form-control-sm">
            </div>
            <div class="col-sm-4 col-md-2">
                <button type="submit" class="btn btn-sm btn-outline-primary">Muat Tanggal</button>
            </div>
        </div>
    </form>

    <form method="POST" action="{{ route('attendances.bulk.store') }}" class="border rounded bg-white p-3">
        @csrf
        <input type="hidden" name="attendance_date" value="{{ $date }}">

        <div class="row g-2 align-items-end mb-3 pb-3 border-bottom">
            <div class="col-md-6">
                <label for="default_reason" class="form-label small mb-1">
                    Alasan Koreksi Massal (wajib jika memperbarui data yang sudah ada)
                </label>
                <input type="text" id="default_reason" name="default_reason" value="{{ old('default_reason') }}" class="form-control form-control-sm" placeholder="Contoh: Sinkronisasi rekap harian tanggal {{ $date }}">
            </div>
            <div class="col-md-6 text-md-end">
                <button type="submit" class="btn btn-sm btn-primary">
                    Simpan Semua Absensi ({{ $employees->count() }} Karyawan)
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Karyawan</th>
                        <th>Status</th>
                        <th>Check-In</th>
                        <th>Check-Out</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($employees as $index => $employee)
                        @php
                            $existing = $existingByEmployee->get($employee->id);
                            $defaultCheckIn = $existing?->check_in?->setTimezone($timezone)->format('H:i') ?? '08:00';
                            $defaultCheckOut = $existing?->check_out?->setTimezone($timezone)->format('H:i') ?? '17:00';
                            $defaultStatus = $existing?->status?->value ?? 'auto';
                        @endphp
                        <tr>
                            <td>
                                <input type="hidden" name="rows[{{ $index }}][employee_id]" value="{{ $employee->id }}">
                                <div class="fw-medium small">{{ $employee->name }}</div>
                                <div class="text-muted small">
                                    {{ $employee->employee_number }} · {{ $employee->department?->name }}
                                    @if ($existing)
                                        <span class="badge text-bg-light border ms-1">Sudah ada</span>
                                    @endif
                                </div>
                            </td>
                            <td style="min-width: 170px;">
                                <select name="rows[{{ $index }}][status]" class="form-select form-select-sm">
                                    <option value="auto" @selected($defaultStatus === 'auto')>Otomatis</option>
                                    @foreach ($statusOptions as $value => $label)
                                        <option value="{{ $value }}" @selected($defaultStatus === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td style="min-width: 115px;">
                                <input type="time" name="rows[{{ $index }}][check_in]" value="{{ old("rows.{$index}.check_in", $defaultCheckIn) }}" class="form-control form-control-sm tabular-nums">
                            </td>
                            <td style="min-width: 115px;">
                                <input type="time" name="rows[{{ $index }}][check_out]" value="{{ old("rows.{$index}.check_out", $defaultCheckOut) }}" class="form-control form-control-sm tabular-nums">
                            </td>
                            <td style="min-width: 180px;">
                                <input type="text" name="rows[{{ $index }}][notes]" value="{{ old("rows.{$index}.notes", $existing?->notes) }}" class="form-control form-control-sm" placeholder="Catatan opsional">
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Tidak ada karyawan aktif untuk dicatat.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
@endsection
