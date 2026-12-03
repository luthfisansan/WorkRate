@extends('layouts.app')

@section('title', 'Cuti & Izin')

@section('content')
    <x-page-header
        title="Pengajuan Cuti & Izin"
        subtitle="Pengajuan oleh karyawan dan persetujuan atasan atau HRD yang otomatis tersinkron ke absensi."
    >
        <x-slot:actions>
            <a href="{{ route('attendances.index') }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Absensi
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('leave'))
        <div class="alert alert-danger small">{{ $errors->first('leave') }}</div>
    @endif

    <div class="row g-3">
        @can('create', \App\Domain\Attendance\Models\LeaveRequest::class)
            <div class="col-lg-4">
                <div class="border rounded bg-white p-3">
                    <h2 class="h6 mb-3">Ajukan Cuti / Izin</h2>
                    <form method="POST" action="{{ route('leave-requests.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label for="leave_type" class="form-label small mb-1">Jenis Pengajuan</label>
                            <select id="leave_type" name="leave_type" class="form-select form-select-sm @error('leave_type') is-invalid @enderror" required>
                                @foreach ($leaveTypes as $value => $label)
                                    <option value="{{ $value }}" @selected(old('leave_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('leave_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-2">
                            <label for="start_date" class="form-label small mb-1">Tanggal Mulai</label>
                            <input type="date" id="start_date" name="start_date" value="{{ old('start_date') }}" class="form-control form-control-sm @error('start_date') is-invalid @enderror" required>
                            @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="end_date" class="form-label small mb-1">Tanggal Selesai</label>
                            <input type="date" id="end_date" name="end_date" value="{{ old('end_date') }}" class="form-control form-control-sm @error('end_date') is-invalid @enderror" required>
                            @error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary w-100">Kirim Pengajuan</button>
                    </form>
                </div>
            </div>
        @endcan

        <div class="col-lg-{{ auth()->user()->can('create', \App\Domain\Attendance\Models\LeaveRequest::class) ? '8' : '12' }}">
            <form method="GET" action="{{ route('leave-requests.index') }}" class="border rounded bg-white p-3 mb-3">
                <div class="row g-2 align-items-end">
                    <div class="col-sm-4">
                        <label for="approval_status" class="form-label small mb-1">Status Persetujuan</label>
                        <select id="approval_status" name="approval_status" class="form-select form-select-sm">
                            <option value="">Semua Status</option>
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-5">
                        <label for="leave_search" class="form-label small mb-1">Cari Karyawan</label>
                        <input type="text" id="leave_search" name="search" value="{{ $search }}" placeholder="Nama / NIP..." class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-3">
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
                                <th>Jenis</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                                <th class="text-end">Persetujuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($leaveRequests as $leave)
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $leave->employee->name }}</div>
                                        <div class="small text-muted">{{ $leave->employee->employee_number }}</div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $leave->leave_type->badgeClass() }}">{{ $leave->leave_type->label() }}</span>
                                    </td>
                                    <td class="small tabular-nums">
                                        {{ $leave->start_date->translatedFormat('d M Y') }} – {{ $leave->end_date->translatedFormat('d M Y') }}
                                        <div class="text-muted">{{ $leave->durationDays() }} hari</div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $leave->approval_status->badgeClass() }}">
                                            {{ $leave->approval_status->label() }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        @if ($leave->approval_status === \App\Domain\Attendance\Enums\ApprovalStatus::Pending && auth()->user()->can('approve', $leave))
                                            <div class="d-inline-flex gap-1">
                                                <form method="POST" action="{{ route('leave-requests.decide', $leave) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="decision" value="approved">
                                                    <button type="submit" class="btn btn-sm btn-success">Setujui</button>
                                                </form>
                                                <form method="POST" action="{{ route('leave-requests.decide', $leave) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="decision" value="rejected">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Tolak</button>
                                                </form>
                                            </div>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Belum ada pengajuan cuti/izin.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($leaveRequests->hasPages())
                    <div class="p-3 border-top">
                        {{ $leaveRequests->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
