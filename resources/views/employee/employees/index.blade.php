@extends('layouts.app')

@section('title', 'Karyawan')

@section('content')
    <x-page-header
        title="Daftar Karyawan"
        subtitle="Kelola data kepegawaian, penempatan departemen/jabatan, penautan akun, dan hierarki atasan."
    >
        <x-slot:actions>
            @can('employees.manage')
                <a href="{{ route('employees.create') }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    Tambah Karyawan
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('employees.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-6 col-lg-3">
                <label for="q" class="form-label small fw-medium mb-1">Cari Nama atau NIK</label>
                <input
                    type="search"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Ketik nama atau NIK..."
                >
            </div>
            <div class="col-md-6 col-lg-3">
                <label for="department_id" class="form-label small fw-medium mb-1">Departemen</label>
                <select id="department_id" name="department_id" class="form-select form-select-sm">
                    <option value="">Semua departemen</option>
                    @foreach ($departments as $row)
                        @php $dept = $row['department']; @endphp
                        <option value="{{ $dept->id }}" @selected((string) $departmentId === (string) $dept->id)>
                            {{ str_repeat('— ', $row['depth']) }}{{ $dept->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 col-lg-3">
                <label for="position_id" class="form-label small fw-medium mb-1">Jabatan</label>
                <select id="position_id" name="position_id" class="form-select form-select-sm">
                    <option value="">Semua jabatan</option>
                    @foreach ($positions as $position)
                        <option value="{{ $position->id }}" @selected((string) $positionId === (string) $position->id)>
                            {{ $position->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 col-lg-3">
                <label for="employment_status" class="form-label small fw-medium mb-1">Status Kepegawaian</label>
                <select id="employment_status" name="employment_status" class="form-select form-select-sm">
                    <option value="">Semua status</option>
                    @foreach ($statusLabels as $key => $label)
                        <option value="{{ $key }}" @selected($employmentStatus === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top small">
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if ($search !== '' || $departmentId || $positionId || $employmentStatus !== '')
                    <span class="text-muted">Filter aktif:</span>
                    @if ($search !== '')
                        <span class="badge text-bg-light border text-dark">Pencarian: "{{ $search }}"</span>
                    @endif
                    @if ($departmentId)
                        <span class="badge text-bg-light border text-dark">Departemen dipilih</span>
                    @endif
                    @if ($positionId)
                        <span class="badge text-bg-light border text-dark">Jabatan dipilih</span>
                    @endif
                    @if ($employmentStatus !== '')
                        <span class="badge text-bg-light border text-dark">Status: {{ $statusLabels[$employmentStatus] ?? $employmentStatus }}</span>
                    @endif
                @endif
            </div>

            <div class="d-flex align-items-center gap-2 ms-auto">
                @if ($search !== '' || $departmentId || $positionId || $employmentStatus !== '')
                    <a href="{{ route('employees.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
                <button type="submit" class="btn btn-sm btn-primary text-nowrap">Terapkan Filter</button>
            </div>
        </div>
    </form>

    @if ($employees->isEmpty())
        <x-empty-state
            icon="bi-people"
            title="Belum ada karyawan ditemukan"
            description="Tambahkan karyawan pertama atau ubah kriteria pencarian dan filter."
        >
            @can('employees.manage')
                <x-slot:action>
                    <a href="{{ route('employees.create') }}" class="btn btn-sm btn-primary">
                        Tambah Karyawan Pertama
                    </a>
                </x-slot:action>
            @endcan
        </x-empty-state>
    @else
        <div class="border rounded bg-white overflow-hidden">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-nowrap">Nomor Induk</th>
                            <th>Nama &amp; Akun</th>
                            <th>Departemen</th>
                            <th>Jabatan</th>
                            <th class="text-nowrap">Tgl Masuk</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($employees as $employee)
                            <tr>
                                <td class="tabular-nums fw-medium text-nowrap">{{ $employee->employee_number }}</td>
                                <td>
                                    <a href="{{ route('employees.show', $employee) }}" class="fw-medium text-decoration-none">
                                        {{ $employee->name }}
                                    </a>
                                    <div class="small mt-1">
                                        @if ($employee->user)
                                            <span class="text-muted">{{ $employee->user->email }}</span>
                                        @else
                                            <span class="badge text-bg-light border text-muted">Belum tertaut akun</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="small">{{ $employee->department?->name ?? '—' }}</td>
                                <td class="small">{{ $employee->position?->name ?? '—' }}</td>
                                <td class="small tabular-nums text-nowrap">{{ $employee->join_date?->translatedFormat('d M Y') }}</td>
                                <td>
                                    <x-status-badge :status="$employee->employment_status" />
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('employees.show', $employee) }}" class="btn btn-sm btn-outline-primary text-nowrap">
                                            Detail
                                        </a>
                                        @can('employees.manage')
                                            <a href="{{ route('employees.edit', $employee) }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                                                Ubah
                                            </a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 px-3 py-2 border-top bg-light small">
                <span class="text-muted tabular-nums">
                    Menampilkan {{ $employees->firstItem() ?? 0 }}–{{ $employees->lastItem() ?? 0 }} dari {{ $employees->total() }} karyawan
                </span>
                <div>
                    {{ $employees->links() }}
                </div>
            </div>
        </div>
    @endif
@endsection
