@extends('layouts.app')

@section('title', 'Absensi Karyawan')

@section('content')
    <x-page-header
        title="Absensi & Rekap Bulanan"
        subtitle="Pencatatan kehadiran harian, koreksi beraudit, dan ringkasan bulanan per karyawan."
    >
        <x-slot:actions>
            <a href="{{ route('work-schedules.index') }}" class="btn btn-sm btn-outline-secondary">
                Jadwal Kerja
            </a>
            <a href="{{ route('leave-requests.index') }}" class="btn btn-sm btn-outline-secondary">
                Cuti &amp; Izin
            </a>
            <a href="{{ route('overtime-requests.index') }}" class="btn btn-sm btn-outline-secondary">
                Lembur
            </a>
            @can('attendance.record')
                <a href="{{ route('attendances.bulk.create', ['date' => $selectedDate]) }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-table me-1" aria-hidden="true"></i>
                    Input Massal
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($isSelectedDateLocked)
        <div class="alert alert-warning small d-flex align-items-center gap-2">
            <i class="bi bi-lock-fill" aria-hidden="true"></i>
            <div>
                Tanggal <strong>{{ \Carbon\CarbonImmutable::parse($selectedDate)->translatedFormat('d M Y') }}</strong>
                termasuk dalam periode penilaian yang sudah dikunci.
                @cannot('attendance.override_locked')
                    Perubahan absensi dinonaktifkan tanpa permission <code>attendance.override_locked</code>.
                @else
                    Perubahan diizinkan melalui permission override dan akan dicatat di audit.
                @endcannot
            </div>
        </div>
    @endif

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a
                href="{{ route('attendances.index', array_merge(request()->except('tab', 'page', 'recap_page'), ['tab' => 'harian'])) }}"
                class="nav-link {{ $tab === 'harian' ? 'active' : '' }}"
            >
                Absensi Harian
            </a>
        </li>
        <li class="nav-item">
            <a
                href="{{ route('attendances.index', array_merge(request()->except('tab', 'page', 'recap_page'), ['tab' => 'rekap'])) }}"
                class="nav-link {{ $tab === 'rekap' ? 'active' : '' }}"
            >
                Rekap Bulanan
            </a>
        </li>
    </ul>

    @if ($tab === 'rekap')
        <form method="GET" action="{{ route('attendances.index') }}" class="border rounded bg-white p-3 mb-3">
            <input type="hidden" name="tab" value="rekap">
            <div class="row g-2 align-items-end">
                <div class="col-sm-6 col-md-3">
                    <label for="month" class="form-label small mb-1">Bulan</label>
                    <input type="month" id="month" name="month" value="{{ $selectedMonth }}" class="form-control form-control-sm">
                </div>
                <div class="col-sm-6 col-md-3">
                    <label for="recap_department" class="form-label small mb-1">Departemen</label>
                    <select id="recap_department" name="department_id" class="form-select form-select-sm">
                        <option value="">Semua Departemen</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected($departmentFilter === $department->id)>
                                {{ $department->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-8 col-md-4">
                    <label for="recap_search" class="form-label small mb-1">Cari Karyawan</label>
                    <input type="text" id="recap_search" name="search" value="{{ $search }}" placeholder="Nama atau NIP..." class="form-control form-control-sm">
                </div>
                <div class="col-sm-4 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-fill">Tampilkan</button>
                </div>
            </div>
        </form>

        <div class="border rounded bg-white">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Karyawan</th>
                            <th>Departemen</th>
                            <th class="text-end">Hadir</th>
                            <th class="text-end">Terlambat</th>
                            <th class="text-end">Absen</th>
                            <th class="text-end">Cuti / Izin</th>
                            <th class="text-end">Libur</th>
                            <th class="text-end">Lembur Approved</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recapEmployees as $employee)
                            @php
                                $summary = $monthlySummaries[$employee->id] ?? null;
                            @endphp
                            <tr>
                                <td>
                                    <div class="fw-medium">{{ $employee->name }}</div>
                                    <div class="small text-muted tabular-nums">{{ $employee->employee_number }}</div>
                                </td>
                                <td class="small">{{ $employee->department?->name ?? '—' }}</td>
                                <td class="text-end tabular-nums">{{ $summary['present_days'] ?? 0 }}</td>
                                <td class="text-end tabular-nums">{{ $summary['late_days'] ?? 0 }}</td>
                                <td class="text-end tabular-nums text-danger fw-medium">{{ $summary['absent_days'] ?? 0 }}</td>
                                <td class="text-end tabular-nums">{{ $summary['leave_days'] ?? 0 }}</td>
                                <td class="text-end tabular-nums">{{ $summary['holiday_days'] ?? 0 }}</td>
                                <td class="text-end tabular-nums fw-medium">
                                    {{ number_format((int) ($summary['approved_overtime_minutes'] ?? 0), 0, ',', '.') }} menit
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">
                                    Tidak ada data karyawan pada filter yang dipilih.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($recapEmployees->hasPages())
                <div class="p-3 border-top">
                    {{ $recapEmployees->links() }}
                </div>
            @endif
        </div>
    @else
        <div class="row g-3">
            <div class="col-lg-{{ auth()->user()->can('attendance.record') ? '8' : '12' }}">
                <form method="GET" action="{{ route('attendances.index') }}" class="border rounded bg-white p-3 mb-3">
                    <input type="hidden" name="tab" value="harian">
                    <div class="row g-2 align-items-end">
                        <div class="col-sm-6 col-md-3">
                            <label for="date" class="form-label small mb-1">Tanggal</label>
                            <input type="date" id="date" name="date" value="{{ $selectedDate }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <label for="status" class="form-label small mb-1">Status</label>
                            <select id="status" name="status" class="form-select form-select-sm">
                                <option value="">Semua Status</option>
                                @foreach ($statusOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6 col-md-6">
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
                        <div class="col-12">
                            <label for="search" class="form-label small mb-1">Cari Karyawan</label>
                            <div class="input-group input-group-sm">
                                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Cari nama atau NIP karyawan..." class="form-control">
                                <button type="submit" class="btn btn-primary">Filter</button>
                            </div>
                        </div>
                    </div>
                </form>

                <div class="border rounded bg-white">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Karyawan</th>
                                    <th>Tanggal</th>
                                    <th>Check-In / Out</th>
                                    <th>Status</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($attendances as $attendance)
                                    <tr>
                                        <td>
                                            <div class="fw-medium">{{ $attendance->employee->name }}</div>
                                            <div class="small text-muted">
                                                {{ $attendance->employee->employee_number }} · {{ $attendance->employee->department?->name }}
                                            </div>
                                        </td>
                                        <td class="small tabular-nums">
                                            {{ $attendance->attendance_date->translatedFormat('d M Y') }}
                                        </td>
                                        <td class="small tabular-nums">
                                            @if ($attendance->check_in)
                                                {{ $attendance->check_in->setTimezone($timezone)->format('H:i') }}
                                                –
                                                {{ $attendance->check_out ? $attendance->check_out->setTimezone($timezone)->format('H:i') : '—' }}
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $attendance->status->badgeClass() }}">
                                                {{ $attendance->status->label() }}
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <a href="{{ route('attendances.show', $attendance) }}" class="btn btn-sm btn-outline-secondary">
                                                Detail
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">
                                            Belum ada catatan absensi untuk tanggal dan filter yang dipilih.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($attendances->hasPages())
                        <div class="p-3 border-top">
                            {{ $attendances->links() }}
                        </div>
                    @endif
                </div>
            </div>

            @can('attendance.record')
                <div class="col-lg-4">
                    <div class="border rounded bg-white p-3">
                        <h2 class="h6 mb-3">Catat Absensi Harian</h2>

                        @if ($errors->has('attendance'))
                            <div class="alert alert-danger small py-2">{{ $errors->first('attendance') }}</div>
                        @endif

                        <form method="POST" action="{{ route('attendances.record') }}">
                            @csrf
                            <div class="mb-2">
                                <label for="record_employee_id" class="form-label small mb-1">Karyawan</label>
                                <select id="record_employee_id" name="employee_id" class="form-select form-select-sm" required>
                                    <option value="">Pilih karyawan...</option>
                                    @foreach ($employeesForForm as $emp)
                                        <option value="{{ $emp->id }}" @selected((int) old('employee_id') === $emp->id)>
                                            {{ $emp->name }} ({{ $emp->employee_number }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-2">
                                <label for="record_date" class="form-label small mb-1">Tanggal Kerja</label>
                                <input type="date" id="record_date" name="attendance_date" value="{{ old('attendance_date', $selectedDate) }}" class="form-control form-control-sm" required>
                            </div>

                            <div class="mb-2">
                                <label for="record_status" class="form-label small mb-1">Status</label>
                                <select id="record_status" name="status" class="form-select form-select-sm" required>
                                    <option value="auto" @selected(old('status', 'auto') === 'auto')>Otomatis dari Jadwal &amp; Check-In</option>
                                    @foreach ($statusOptions as $value => $label)
                                        <option value="{{ $value }}" @selected(old('status') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-12">
                                    <label for="record_check_in" class="form-label small mb-1">Check-In</label>
                                    <input type="datetime-local" id="record_check_in" name="check_in" value="{{ old('check_in', $selectedDate.'T08:00') }}" class="form-control form-control-sm">
                                </div>
                                <div class="col-12">
                                    <label for="record_check_out" class="form-label small mb-1">Check-Out</label>
                                    <input type="datetime-local" id="record_check_out" name="check_out" value="{{ old('check_out', $selectedDate.'T17:00') }}" class="form-control form-control-sm">
                                </div>
                            </div>

                            <div class="mb-2">
                                <label for="record_notes" class="form-label small mb-1">Catatan</label>
                                <textarea id="record_notes" name="notes" rows="2" class="form-control form-control-sm">{{ old('notes') }}</textarea>
                            </div>

                            <div class="mb-3">
                                <label for="record_reason" class="form-label small mb-1">Alasan (wajib jika mengoreksi data yang ada)</label>
                                <input type="text" id="record_reason" name="reason" value="{{ old('reason') }}" class="form-control form-control-sm" placeholder="Contoh: Koreksi jam masuk dari memo HRD">
                            </div>

                            <button type="submit" class="btn btn-sm btn-primary w-100">Simpan Absensi</button>
                        </form>
                    </div>
                </div>
            @endcan
        </div>
    @endif
@endsection
