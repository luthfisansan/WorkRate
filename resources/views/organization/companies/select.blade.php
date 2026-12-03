@extends('layouts.app')

@section('title', 'Pilih Perusahaan')

@section('content')
    <x-page-header
        title="Pilih Perusahaan Aktif"
        subtitle="Seluruh data operasional yang Anda akses akan terisolasi pada perusahaan yang dipilih."
    />

    <div class="border rounded bg-white p-3 mb-4">
        <h2 class="h6 mb-3">Perusahaan Keanggotaan Anda</h2>

        @if ($memberCompanies->isEmpty())
            <p class="text-muted small mb-0">
                Anda tidak memiliki keanggotaan aktif pada perusahaan mana pun.
            </p>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Perusahaan</th>
                            <th>Zona Waktu</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($memberCompanies as $company)
                            <tr>
                                <td class="tabular-nums fw-medium">{{ $company->code }}</td>
                                <td>{{ $company->name }}</td>
                                <td class="text-muted small">{{ $company->timezone }}</td>
                                <td>
                                    @if ((int) $activeCompanyId === $company->id && ! $isImpersonating)
                                        <span class="badge text-bg-success">Aktif Digunakan</span>
                                    @else
                                        <span class="badge text-bg-light border text-dark">Tersedia</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('company.switch') }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="company_id" value="{{ $company->id }}">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            Pilih Perusahaan
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($canAccessAllCompanies)
        <div class="border rounded bg-white p-3">
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h6 mb-1">Akses Lintas Perusahaan (Super Admin Platform)</h2>
                    <p class="text-muted small mb-0 wr-prose">
                        Akses lintas perusahaan bersifat eksplisit. Setiap aktivitas selama mode ini aktif akan dicatat ke dalam audit log.
                    </p>
                </div>
            </div>

            @if ($allCompanies->isEmpty())
                <p class="text-muted small mb-0">Belum ada perusahaan aktif yang terdaftar di platform.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Nama Perusahaan</th>
                                <th>Zona Waktu</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($allCompanies as $company)
                                <tr>
                                    <td class="tabular-nums fw-medium">{{ $company->code }}</td>
                                    <td>{{ $company->name }}</td>
                                    <td class="text-muted small">{{ $company->timezone }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('platform.impersonate.store') }}" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="company_id" value="{{ $company->id }}">
                                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                                Masuk Mode Super Admin
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
@endsection
