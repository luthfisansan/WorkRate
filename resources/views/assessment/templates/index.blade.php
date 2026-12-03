@extends('layouts.app')

@section('title', 'Template Penilaian')

@section('content')
    <x-page-header
        title="Template & Indikator Penilaian"
        subtitle="Susun template per jabatan, bobot kategori dan indikator (total 100%), serta versi template."
    >
        <x-slot:actions>
            @if (auth()->user()->can('assessments.periods.manage') || auth()->user()->can('assessments.view_all'))
                <a href="{{ route('assessment-periods.index') }}" class="btn btn-sm btn-outline-secondary">
                    Periode Triwulan
                </a>
            @endif
            @can('create', \App\Domain\Assessment\Models\AssessmentTemplate::class)
                <a href="{{ route('assessment-templates.create') }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    Buat Template
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($errors->has('template'))
        <div class="alert alert-danger small">{{ $errors->first('template') }}</div>
    @endif

    <form method="GET" action="{{ route('assessment-templates.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-sm-6 col-md-4">
                <label for="search" class="form-label small mb-1">Cari Template</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Nama template..." class="form-control form-control-sm">
            </div>
            <div class="col-sm-6 col-md-3">
                <label for="position_id" class="form-label small mb-1">Jabatan</label>
                <select id="position_id" name="position_id" class="form-select form-select-sm">
                    <option value="">Semua Jabatan</option>
                    @foreach ($positions as $position)
                        <option value="{{ $position->id }}" @selected($positionFilter === $position->id)>
                            {{ $position->name }}
                        </option>
                    @endforeach
                </select>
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
            <div class="col-sm-6 col-md-2">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
            </div>
        </div>
    </form>

    <div class="border rounded bg-white">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Template</th>
                        <th>Jabatan</th>
                        <th class="text-center">Versi</th>
                        <th class="text-end">Total Bobot</th>
                        <th>Status</th>
                        <th>Penggunaan Periode</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($templates as $template)
                        <tr>
                            <td>
                                <div class="fw-medium">{{ $template->name }}</div>
                                <div class="small text-muted tabular-nums">{{ $template->categories_count }} kategori</div>
                            </td>
                            <td class="small">{{ $template->position?->name ?? '—' }}</td>
                            <td class="text-center tabular-nums">
                                <span class="badge text-bg-light border text-dark">v{{ $template->version }}</span>
                            </td>
                            <td class="text-end tabular-nums fw-medium">
                                {{ number_format((float) $template->total_weight, 2, ',', '.') }}%
                            </td>
                            <td>
                                <span class="badge {{ $template->status->badgeClass() }}">{{ $template->status->label() }}</span>
                            </td>
                            <td class="small">
                                @if ($template->periods_count > 0)
                                    <span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle tabular-nums">
                                        Dipakai {{ $template->periods_count }} periode
                                    </span>
                                @else
                                    <span class="text-muted">Belum dipakai</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <a href="{{ route('assessment-templates.edit', $template) }}" class="btn btn-sm btn-outline-primary">
                                        Editor
                                    </a>
                                    @can('create', \App\Domain\Assessment\Models\AssessmentTemplate::class)
                                        <form method="POST" action="{{ route('assessment-templates.version', $template) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                Versi Baru
                                            </button>
                                        </form>
                                    @endcan
                                    @if ($template->periods_count === 0)
                                        @can('delete', $template)
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#delete-template-{{ $template->id }}"
                                            >
                                                Hapus
                                            </button>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                Belum ada template penilaian yang dibuat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($templates->hasPages())
            <div class="p-3 border-top">
                {{ $templates->links() }}
            </div>
        @endif
    </div>

    @foreach ($templates as $template)
        @if ($template->periods_count === 0)
            @can('delete', $template)
                @php
                    $confirmMsg = sprintf('Yakin ingin menghapus template "%s" (v%d)?', $template->name, $template->version);
                @endphp
                <x-confirm-modal
                    :id="'delete-template-'.$template->id"
                    title="Hapus Template Penilaian"
                    :message="$confirmMsg"
                    :action="route('assessment-templates.destroy', $template)"
                    confirm-label="Hapus Template"
                />
            @endcan
        @endif
    @endforeach
@endsection
