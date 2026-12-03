@extends('layouts.app')

@section('title', 'Jejak Audit')

@section('content')
    <x-page-header
        title="Jejak Audit Perusahaan"
        subtitle="Catatan aktivitas sistem bersifat read-only pada perusahaan aktif, termasuk penanda khusus aksi Super Admin lintas perusahaan."
    />

    <form method="GET" action="{{ route('audit-logs.index') }}" class="border rounded bg-white p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="user_id" class="form-label small mb-1">Pelaku</label>
                <select id="user_id" name="user_id" class="form-select form-select-sm">
                    <option value="">Semua Pelaku</option>
                    @foreach ($actors as $actor)
                        <option value="{{ $actor->id }}" @selected($filters['user_id'] === $actor->id)>
                            {{ $actor->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="action" class="form-label small mb-1">Aksi</label>
                <select id="action" name="action" class="form-select form-select-sm">
                    <option value="">Semua Aksi</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected($filters['action'] === $action)>{{ $action }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="auditable_type" class="form-label small mb-1">Jenis Data</label>
                <select id="auditable_type" name="auditable_type" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    @foreach ($auditableTypes as $type)
                        <option value="{{ $type }}" @selected($filters['auditable_type'] === $type)>
                            {{ class_basename($type) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label for="date_from" class="form-label small mb-1">Dari Tanggal</label>
                <input id="date_from" type="date" name="date_from" class="form-control form-control-sm" value="{{ $filters['date_from'] }}">
            </div>
            <div class="col-6 col-md-3">
                <label for="date_to" class="form-label small mb-1">Sampai Tanggal</label>
                <input id="date_to" type="date" name="date_to" class="form-control form-control-sm" value="{{ $filters['date_to'] }}">
            </div>
            <div class="col-md-6 d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2">
                <div class="form-check mb-0">
                    <input
                        id="super_admin_only"
                        type="checkbox"
                        name="super_admin_only"
                        value="1"
                        class="form-check-input"
                        @checked($filters['super_admin_only'])
                    >
                    <label for="super_admin_only" class="form-check-label small">
                        Hanya aksi Super Admin lintas perusahaan
                    </label>
                </div>
                <div class="d-flex gap-2 ms-auto">
                    <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                    <a href="{{ route('audit-logs.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                </div>
            </div>
        </div>
    </form>

    <div class="border rounded bg-white p-3">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pelaku</th>
                        <th>Aksi</th>
                        <th>Objek</th>
                        <th>Rincian Perubahan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        @php
                            $isSuperAdminAction = str_starts_with($log->action, 'platform.')
                                || (bool) ($log->new_values['impersonated_by_super_admin'] ?? false)
                                || ($log->user?->platformRoles?->contains('code', $superAdminRoleCode) ?? false);
                        @endphp
                        <tr @class(['table-warning' => $isSuperAdminAction])>
                            <td class="tabular-nums text-nowrap">
                                <div>{{ $log->created_at?->setTimezone($companyTimezone)->format('d M Y H:i') ?? '-' }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">{{ $log->ip_address ?? '-' }}</div>
                            </td>
                            <td>
                                <div class="fw-medium">{{ $log->user?->name ?? 'Sistem' }}</div>
                                @if ($isSuperAdminAction)
                                    <span class="badge text-bg-warning text-dark mt-1">
                                        <i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i>
                                        Super Admin Lintas Perusahaan
                                    </span>
                                @endif
                            </td>
                            <td>
                                <code class="text-break">{{ $log->action }}</code>
                            </td>
                            <td class="text-nowrap">
                                @if ($log->auditable_type)
                                    <span>{{ class_basename($log->auditable_type) }}</span>
                                    <span class="text-muted tabular-nums">#{{ $log->auditable_id ?? '-' }}</span>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                @if ($log->old_values || $log->new_values)
                                    <details>
                                        <summary class="text-primary text-nowrap" style="cursor: pointer;">Lihat rincian</summary>
                                        <div class="mt-1 p-2 rounded bg-light border text-break" style="max-width: 360px;">
                                            @if ($log->old_values)
                                                <div class="mb-1">
                                                    <strong>Sebelum:</strong>
                                                    <code>{{ json_encode($log->old_values, JSON_UNESCAPED_UNICODE) }}</code>
                                                </div>
                                            @endif
                                            @if ($log->new_values)
                                                <div>
                                                    <strong>Sesudah:</strong>
                                                    <code>{{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) }}</code>
                                                </div>
                                            @endif
                                        </div>
                                    </details>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-3">Tidak ada catatan audit yang cocok dengan filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="mt-3">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
@endsection
