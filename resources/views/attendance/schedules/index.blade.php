@extends('layouts.app')

@section('title', 'Jadwal Kerja')

@section('content')
    <x-page-header
        title="Jadwal Kerja & Shift Karyawan"
        subtitle="Kelola jam kerja standar, shift lintas hari, toleransi keterlambatan, dan penugasan jadwal karyawan."
    >
        <x-slot:actions>
            <a href="{{ route('attendances.index') }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Absensi
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('schedule'))
        <div class="alert alert-danger small">{{ $errors->first('schedule') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="border rounded bg-white p-3 mb-3">
                <h2 class="h6 mb-3">Daftar Jadwal Kerja</h2>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Jadwal</th>
                                <th>Jam Kerja</th>
                                <th class="text-end">Toleransi</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($schedules as $schedule)
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $schedule->name }}</div>
                                        @if ($schedule->isCrossDay())
                                            <span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle">Shift Lintas Hari</span>
                                        @endif
                                    </td>
                                    <td class="small tabular-nums">{{ $schedule->formattedRange() }}</td>
                                    <td class="text-end small tabular-nums">{{ $schedule->late_tolerance_minutes }} mnt</td>
                                    <td class="text-end">
                                        @can('delete', $schedule)
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#delete-schedule-{{ $schedule->id }}"
                                            >
                                                Hapus
                                            </button>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-3">Belum ada jadwal kerja.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @can('attendance.manage_schedules')
                <div class="border rounded bg-white p-3">
                    <h2 class="h6 mb-3">Tambah Jadwal Kerja</h2>
                    <form method="POST" action="{{ route('work-schedules.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label for="schedule_name" class="form-label small mb-1">Nama Jadwal</label>
                            <input type="text" id="schedule_name" name="name" value="{{ old('name') }}" class="form-control form-control-sm @error('name') is-invalid @enderror" placeholder="Mis. Reguler Kantor atau Shift Malam" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label for="start_time" class="form-label small mb-1">Jam Masuk</label>
                                <input type="time" id="start_time" name="start_time" value="{{ old('start_time', '08:00') }}" class="form-control form-control-sm @error('start_time') is-invalid @enderror" required>
                                @error('start_time')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-6">
                                <label for="end_time" class="form-label small mb-1">Jam Pulang</label>
                                <input type="time" id="end_time" name="end_time" value="{{ old('end_time', '17:00') }}" class="form-control form-control-sm @error('end_time') is-invalid @enderror" required>
                                @error('end_time')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="late_tolerance_minutes" class="form-label small mb-1">Toleransi Terlambat (menit)</label>
                            <input type="number" min="0" max="240" id="late_tolerance_minutes" name="late_tolerance_minutes" value="{{ old('late_tolerance_minutes', 15) }}" class="form-control form-control-sm @error('late_tolerance_minutes') is-invalid @enderror" required>
                            <div class="form-text small">Jika jam pulang lebih awal dari jam masuk (mis. 22:00–06:00), jadwal otomatis dikenali sebagai shift lintas hari.</div>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary w-100">Simpan Jadwal</button>
                    </form>
                </div>
            @endcan
        </div>

        <div class="col-lg-7">
            @can('attendance.manage_schedules')
                <div class="border rounded bg-white p-3 mb-3">
                    <h2 class="h6 mb-3">Tetapkan Jadwal ke Karyawan</h2>
                    <form method="POST" action="{{ route('work-schedules.assign') }}">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label for="assign_employee_id" class="form-label small mb-1">Karyawan</label>
                                <select id="assign_employee_id" name="employee_id" class="form-select form-select-sm @error('employee_id') is-invalid @enderror" required>
                                    <option value="">Pilih karyawan...</option>
                                    @foreach ($employees as $employee)
                                        <option value="{{ $employee->id }}" @selected((int) old('employee_id') === $employee->id)>
                                            {{ $employee->name }} ({{ $employee->employee_number }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('employee_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label for="assign_schedule_id" class="form-label small mb-1">Jadwal Kerja</label>
                                <select id="assign_schedule_id" name="work_schedule_id" class="form-select form-select-sm @error('work_schedule_id') is-invalid @enderror" required>
                                    <option value="">Pilih jadwal...</option>
                                    @foreach ($schedules as $schedule)
                                        <option value="{{ $schedule->id }}" @selected((int) old('work_schedule_id') === $schedule->id)>
                                            {{ $schedule->name }} ({{ $schedule->formattedRange() }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('work_schedule_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-sm-6">
                                <label for="effective_from" class="form-label small mb-1">Berlaku Dari</label>
                                <input type="date" id="effective_from" name="effective_from" value="{{ old('effective_from', now('Asia/Jakarta')->toDateString()) }}" class="form-control form-control-sm @error('effective_from') is-invalid @enderror" required>
                                @error('effective_from')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-sm-6">
                                <label for="effective_until" class="form-label small mb-1">Berlaku Sampai (opsional)</label>
                                <input type="date" id="effective_until" name="effective_until" value="{{ old('effective_until') }}" class="form-control form-control-sm @error('effective_until') is-invalid @enderror">
                                @error('effective_until')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 mt-2">
                                <button type="submit" class="btn btn-sm btn-primary">Tetapkan Jadwal</button>
                            </div>
                        </div>
                    </form>
                </div>
            @endcan

            <div class="border rounded bg-white p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 mb-0">Jadwal Karyawan Aktif &amp; Riwayat</h2>
                    <form method="GET" action="{{ route('work-schedules.index') }}" class="d-flex gap-2">
                        <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama / NIP..." class="form-control form-control-sm">
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Cari</button>
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Karyawan</th>
                                <th>Jadwal</th>
                                <th>Periode</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($employeeSchedules as $item)
                                <tr>
                                    <td>
                                        <div class="fw-medium small">{{ $item->employee->name }}</div>
                                        <div class="text-muted small">{{ $item->employee->employee_number }}</div>
                                    </td>
                                    <td class="small">
                                        <div>{{ $item->workSchedule->name }}</div>
                                        <div class="text-muted tabular-nums">{{ $item->workSchedule->formattedRange() }}</div>
                                    </td>
                                    <td class="small tabular-nums">
                                        {{ $item->effective_from->translatedFormat('d M Y') }}
                                        –
                                        {{ $item->effective_until?->translatedFormat('d M Y') ?? 'Sekarang' }}
                                    </td>
                                    <td class="text-end">
                                        @can('attendance.manage_schedules')
                                            <form method="POST" action="{{ route('employee-schedules.destroy', $item) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-3">Belum ada penugasan jadwal karyawan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($employeeSchedules->hasPages())
                    <div class="pt-3 border-top mt-2">
                        {{ $employeeSchedules->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    @foreach ($schedules as $schedule)
        @can('delete', $schedule)
            @php
                $confirmMessage = sprintf('Yakin ingin menghapus jadwal kerja "%s"?', $schedule->name);
            @endphp
            <x-confirm-modal
                :id="'delete-schedule-'.$schedule->id"
                title="Hapus Jadwal Kerja"
                :message="$confirmMessage"
                :action="route('work-schedules.destroy', $schedule)"
                confirm-label="Hapus Jadwal"
            />
        @endcan
    @endforeach
@endsection
