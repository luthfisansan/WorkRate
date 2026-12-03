@extends('layouts.app')

@section('title', 'Pengajuan Lembur')

@section('content')
    <x-page-header
        title="Pengajuan & Persetujuan Lembur"
        subtitle="Durasi lembur aktual karyawan dicatat terpisah dari menit lembur yang disetujui."
    >
        <x-slot:actions>
            <a href="{{ route('attendances.index') }}" class="btn btn-sm btn-outline-secondary">
                Kembali ke Absensi
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('overtime') || $errors->has('approved_minutes'))
        <div class="alert alert-danger small">
            {{ $errors->first('overtime') ?: $errors->first('approved_minutes') }}
        </div>
    @endif

    <div class="row g-3">
        @can('create', \App\Domain\Attendance\Models\OvertimeRequest::class)
            <div class="col-lg-4">
                <div class="border rounded bg-white p-3">
                    <h2 class="h6 mb-3">Ajukan Lembur</h2>
                    <form method="POST" action="{{ route('overtime-requests.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label for="start_at" class="form-label small mb-1">Waktu Mulai</label>
                            <input type="datetime-local" id="start_at" name="start_at" value="{{ old('start_at') }}" class="form-control form-control-sm @error('start_at') is-invalid @enderror" required>
                            @error('start_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label for="end_at" class="form-label small mb-1">Waktu Selesai</label>
                            <input type="datetime-local" id="end_at" name="end_at" value="{{ old('end_at') }}" class="form-control form-control-sm @error('end_at') is-invalid @enderror" required>
                            @error('end_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary w-100">Kirim Pengajuan</button>
                    </form>
                </div>
            </div>
        @endcan

        <div class="col-lg-{{ auth()->user()->can('create', \App\Domain\Attendance\Models\OvertimeRequest::class) ? '8' : '12' }}">
            <form method="GET" action="{{ route('overtime-requests.index') }}" class="border rounded bg-white p-3 mb-3">
                <div class="row g-2 align-items-end">
                    <div class="col-sm-4">
                        <label for="overtime_status" class="form-label small mb-1">Status</label>
                        <select id="overtime_status" name="status" class="form-select form-select-sm">
                            <option value="">Semua Status</option>
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-5">
                        <label for="overtime_search" class="form-label small mb-1">Cari Karyawan</label>
                        <input type="text" id="overtime_search" name="search" value="{{ $search }}" placeholder="Nama / NIP..." class="form-control form-control-sm">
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
                                <th>Rentang Lembur</th>
                                <th class="text-end">Aktual / Disetujui</th>
                                <th>Status</th>
                                <th>Persetujuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($overtimeRequests as $overtime)
                                @php
                                    $requestedMinutes = $overtime->requestedMinutes();
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $overtime->employee->name }}</div>
                                        <div class="small text-muted">{{ $overtime->employee->employee_number }}</div>
                                    </td>
                                    <td class="small tabular-nums">
                                        <div>{{ $overtime->start_at->setTimezone($timezone)->translatedFormat('d M Y H:i') }}</div>
                                        <div class="text-muted">s.d. {{ $overtime->end_at->setTimezone($timezone)->translatedFormat('d M Y H:i') }}</div>
                                    </td>
                                    <td class="text-end small tabular-nums">
                                        <div>Aktual: <strong>{{ $requestedMinutes }}</strong> mnt</div>
                                        <div class="text-muted">
                                            Disetujui: <strong>{{ $overtime->approved_minutes !== null ? $overtime->approved_minutes.' mnt' : '—' }}</strong>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge {{ $overtime->status->badgeClass() }}">{{ $overtime->status->label() }}</span>
                                        @if ($overtime->approvals->isNotEmpty())
                                            <div class="small text-muted mt-1">
                                                Oleh {{ $overtime->approvals->first()->approver?->name }}
                                            </div>
                                        @endif
                                    </td>
                                    <td style="min-width: 240px;">
                                        @if ($overtime->status === \App\Domain\Attendance\Enums\ApprovalStatus::Pending && auth()->user()->can('approve', $overtime))
                                            <form method="POST" action="{{ route('overtime-requests.decide', $overtime) }}" class="d-flex flex-column gap-1">
                                                @csrf
                                                @method('PATCH')
                                                <div class="input-group input-group-sm">
                                                    <input
                                                        type="number"
                                                        name="approved_minutes"
                                                        min="0"
                                                        max="{{ $requestedMinutes }}"
                                                        value="{{ $requestedMinutes }}"
                                                        class="form-control tabular-nums"
                                                        aria-label="Menit disetujui"
                                                    >
                                                    <span class="input-group-text">mnt</span>
                                                </div>
                                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Catatan approval (opsional)">
                                                <div class="d-flex gap-1">
                                                    <button type="submit" name="decision" value="approved" class="btn btn-sm btn-success flex-fill">Setujui</button>
                                                    <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-outline-danger flex-fill">Tolak</button>
                                                </div>
                                            </form>
                                        @elseif ($overtime->approvals->isNotEmpty() && $overtime->approvals->first()->notes)
                                            <span class="small text-muted">{{ $overtime->approvals->first()->notes }}</span>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Belum ada pengajuan lembur.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($overtimeRequests->hasPages())
                    <div class="p-3 border-top">
                        {{ $overtimeRequests->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
