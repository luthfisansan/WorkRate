@extends('layouts.app')

@section('title', $employee->name)

@section('content')
    <x-page-header
        :title="$employee->name"
        :subtitle="'Nomor Induk: '.$employee->employee_number.' · '.$employee->position?->name"
    >
        <x-slot:actions>
            <a href="{{ route('employees.index') }}" class="btn btn-sm btn-outline-secondary">Kembali ke Daftar</a>
            @can('employees.manage')
                <a href="{{ route('employees.edit', $employee) }}" class="btn btn-sm btn-primary">Ubah Data</a>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-danger"
                    data-bs-toggle="modal"
                    data-bs-target="#deleteEmployeeModal"
                >
                    Hapus
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="border rounded bg-white p-3 mb-3">
                <h2 class="h6 mb-3">Profil Kepegawaian</h2>
                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted fw-normal">Nomor Induk</dt>
                    <dd class="col-7 tabular-nums fw-medium">{{ $employee->employee_number }}</dd>

                    <dt class="col-5 text-muted fw-normal">Nama</dt>
                    <dd class="col-7 fw-medium">{{ $employee->name }}</dd>

                    <dt class="col-5 text-muted fw-normal">Departemen</dt>
                    <dd class="col-7">{{ $employee->department?->name ?? '—' }}</dd>

                    <dt class="col-5 text-muted fw-normal">Jabatan</dt>
                    <dd class="col-7">{{ $employee->position?->name ?? '—' }}</dd>

                    <dt class="col-5 text-muted fw-normal">Tanggal Masuk</dt>
                    <dd class="col-7 tabular-nums">{{ $employee->join_date?->translatedFormat('d M Y') }}</dd>

                    <dt class="col-5 text-muted fw-normal">Status</dt>
                    <dd class="col-7">
                        <x-status-badge :status="$employee->employment_status" />
                    </dd>

                    <dt class="col-5 text-muted fw-normal mb-0">Akun Pengguna</dt>
                    <dd class="col-7 mb-0">
                        @if ($employee->user)
                            <div>{{ $employee->user->email }}</div>
                            <div class="text-muted">Akun: {{ $employee->user->name }}</div>
                        @else
                            <span class="badge text-bg-light border text-muted">Belum tertaut akun</span>
                        @endif
                    </dd>
                </dl>
            </div>

            <div class="border rounded bg-white p-3 mb-3">
                <h2 class="h6 mb-2">Atasan Langsung Saat Ini</h2>
                @if ($currentSupervisor)
                    <div class="small">
                        <a href="{{ route('employees.show', $currentSupervisor) }}" class="fw-medium text-decoration-none">
                            {{ $currentSupervisor->name }}
                        </a>
                        <div class="text-muted">
                            {{ $currentSupervisor->employee_number }} · {{ $currentSupervisor->position?->name }}
                        </div>
                    </div>
                @else
                    <p class="text-muted small mb-0">Belum memiliki atasan aktif per hari ini.</p>
                @endif
            </div>

            <div class="border rounded bg-white p-3">
                <h2 class="h6 mb-2">Bawahan Langsung ({{ $directSubordinates->count() }})</h2>
                @if ($directSubordinates->isEmpty())
                    <p class="text-muted small mb-0">Tidak ada bawahan langsung yang aktif per hari ini.</p>
                @else
                    <ul class="list-unstyled mb-0 small d-flex flex-column gap-2">
                        @foreach ($directSubordinates as $subordinate)
                            <li class="d-flex align-items-center justify-content-between border-bottom pb-2">
                                <div>
                                    <a href="{{ route('employees.show', $subordinate) }}" class="fw-medium text-decoration-none">
                                        {{ $subordinate->name }}
                                    </a>
                                    <div class="text-muted">{{ $subordinate->employee_number }} · {{ $subordinate->position?->name }}</div>
                                </div>
                                <x-status-badge :status="$subordinate->employment_status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="col-lg-7">
            @can('employees.manage')
                <div class="border rounded bg-white p-3 mb-3">
                    <h2 class="h6 mb-3">Tetapkan Atasan</h2>
                    <form method="POST" action="{{ route('employees.supervisors.store', $employee) }}" novalidate>
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-12 mb-2">
                                <label for="supervisor_id" class="form-label small fw-medium mb-1">
                                    Atasan <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <select
                                    name="supervisor_id"
                                    id="supervisor_id"
                                    class="form-select @error('supervisor_id') is-invalid @enderror"
                                    required
                                >
                                    <option value="">Pilih karyawan atasan...</option>
                                    @foreach ($supervisorOptions as $option)
                                        <option
                                            value="{{ $option->id }}"
                                            @selected((string) old('supervisor_id') === (string) $option->id)
                                        >
                                            {{ $option->name }} ({{ $option->employee_number }} — {{ $option->position?->name }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('supervisor_id')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <x-form-field
                                    name="effective_from"
                                    type="date"
                                    label="Berlaku Mulai"
                                    :value="now()->toDateString()"
                                    :required="true"
                                />
                            </div>
                            <div class="col-md-6">
                                <x-form-field
                                    name="effective_until"
                                    type="date"
                                    label="Berlaku Sampai"
                                    help="Kosongkan jika masih berlaku."
                                />
                            </div>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-sm btn-primary">Simpan Penugasan Atasan</button>
                        </div>
                    </form>
                </div>
            @endcan

            <div class="border rounded bg-white overflow-hidden">
                <div class="px-3 py-2 border-bottom bg-light">
                    <h2 class="h6 mb-0">Riwayat Penugasan Atasan</h2>
                </div>

                @if ($employee->supervisorAssignments->isEmpty())
                    <div class="p-3 text-muted small">
                        Belum ada riwayat penugasan atasan untuk karyawan ini.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Atasan</th>
                                    <th>Berlaku Mulai</th>
                                    <th>Berlaku Sampai</th>
                                    @can('employees.manage')
                                        <th class="text-end">Aksi</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($employee->supervisorAssignments as $assignment)
                                    <tr>
                                        <td>
                                            <a href="{{ route('employees.show', $assignment->supervisor) }}" class="fw-medium text-decoration-none">
                                                {{ $assignment->supervisor->name }}
                                            </a>
                                            <div class="text-muted small">
                                                {{ $assignment->supervisor->employee_number }} · {{ $assignment->supervisor->position?->name }}
                                            </div>
                                        </td>
                                        <td class="small tabular-nums text-nowrap">{{ $assignment->effective_from->translatedFormat('d M Y') }}</td>
                                        <td class="small tabular-nums text-nowrap">
                                            {{ $assignment->effective_until?->translatedFormat('d M Y') ?? 'Sekarang' }}
                                        </td>
                                        @can('employees.manage')
                                            <td class="text-end">
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-danger text-nowrap"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#deleteSupervisorModal{{ $assignment->id }}"
                                                >
                                                    Hapus
                                                </button>
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @can('employees.manage')
                        @foreach ($employee->supervisorAssignments as $assignment)
                            @php
                                $deleteSupervisorMsg = sprintf(
                                    'Hapus riwayat atasan "%s" untuk karyawan "%s"?',
                                    $assignment->supervisor->name,
                                    $employee->name,
                                );
                            @endphp
                            <x-confirm-modal
                                :id="'deleteSupervisorModal'.$assignment->id"
                                title="Hapus Penugasan Atasan"
                                :message="$deleteSupervisorMsg"
                                :action="route('employees.supervisors.destroy', [$employee, $assignment])"
                            />
                        @endforeach
                    @endcan
                @endif
            </div>
        </div>
    </div>

    @can('employees.manage')
        @php
            $deleteEmployeeMsg = sprintf('Hapus data karyawan "%s" (%s)?', $employee->name, $employee->employee_number);
        @endphp
        <x-confirm-modal
            id="deleteEmployeeModal"
            title="Hapus Karyawan"
            :message="$deleteEmployeeMsg"
            :action="route('employees.destroy', $employee)"
        />
    @endcan
@endsection
