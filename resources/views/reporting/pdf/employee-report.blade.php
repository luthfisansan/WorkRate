<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rapor Kinerja — {{ $assessment->employee->name }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 16mm 14mm;
        }
        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            font-size: 10px;
            color: #1e293b;
            line-height: 1.4;
        }
        .header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .company-name {
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
        }
        .doc-title {
            font-size: 15px;
            font-weight: bold;
            margin-top: 2px;
            color: #1d4ed8;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .meta-table td {
            padding: 4px 6px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
        }
        .meta-label {
            font-weight: bold;
            background-color: #f8fafc;
            width: 22%;
        }
        .score-box {
            border: 1px solid #1d4ed8;
            background-color: #eff6ff;
            padding: 8px 12px;
            margin-bottom: 12px;
        }
        .score-value {
            font-size: 18px;
            font-weight: bold;
            color: #1e3a8a;
        }
        .section-title {
            font-size: 11px;
            font-weight: bold;
            margin: 12px 0 6px 0;
            color: #0f172a;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 3px;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.data-table th,
        table.data-table td {
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
            text-align: left;
            vertical-align: top;
        }
        table.data-table th {
            background-color: #f1f5f9;
            font-weight: bold;
        }
        .text-right {
            text-align: right !important;
        }
        .text-center {
            text-align: center !important;
        }
        .footer {
            margin-top: 16px;
            font-size: 9px;
            color: #64748b;
            border-top: 1px solid #e2e8f0;
            padding-top: 6px;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="company-name">{{ $company->name }} ({{ $company->code }})</div>
        <div class="doc-title">Rapor Kinerja Karyawan</div>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Nama Karyawan</td>
            <td>{{ $assessment->employee->name }}</td>
            <td class="meta-label">NIP</td>
            <td>{{ $assessment->employee->employee_number ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Departemen</td>
            <td>{{ $assessment->employee->department?->name ?? '-' }}</td>
            <td class="meta-label">Jabatan</td>
            <td>{{ $assessment->employee->position?->name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Periode Penilaian</td>
            <td>{{ $assessment->period->period_name }}</td>
            <td class="meta-label">Rentang Tanggal</td>
            <td>{{ $assessment->period->start_date->format('d M Y') }} - {{ $assessment->period->end_date->format('d M Y') }}</td>
        </tr>
        <tr>
            <td class="meta-label">Template Penilaian</td>
            <td>{{ $assessment->period->template?->name ?? '-' }} (v{{ $assessment->period->template?->version ?? 1 }})</td>
            <td class="meta-label">Status Penilaian</td>
            <td>{{ $assessment->status->label() }}</td>
        </tr>
    </table>

    <div class="score-box">
        <div>Skor Akhir SAW: <span class="score-value">{{ $assessment->final_score !== null ? number_format((float) $assessment->final_score, 2, ',', '.') : '-' }}</span> / 100,00
            @if ($rank !== null)
                &nbsp;|&nbsp; Peringkat Periode: <strong>#{{ $rank }}</strong>
            @endif
        </div>
    </div>

    <div class="section-title">Rincian Indikator Penilaian</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Kategori</th>
                <th>Indikator</th>
                <th class="text-right">Bobot (%)</th>
                <th class="text-right">Nilai Aktual</th>
                <th class="text-right">Normalisasi (r)</th>
                <th class="text-right">Kontribusi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($details as $detail)
                <tr>
                    <td>{{ $detail->indicator?->category?->name ?? '-' }}</td>
                    <td>{{ $detail->indicator?->name ?? '-' }}</td>
                    <td class="text-right">{{ number_format((float) $detail->weight_snapshot, 2, ',', '.') }}</td>
                    <td class="text-right">{{ $detail->raw_value !== null ? number_format((float) $detail->raw_value, 2, ',', '.') : '-' }}</td>
                    <td class="text-right">{{ $detail->normalized_score !== null ? number_format((float) $detail->normalized_score, 4, ',', '.') : '-' }}</td>
                    <td class="text-right">{{ $detail->final_contribution !== null ? number_format((float) $detail->final_contribution, 4, ',', '.') : '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center">Belum ada rincian indikator.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">Riwayat Persetujuan (Approval)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Approver</th>
                <th>Keputusan</th>
                <th>Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($assessment->approvals as $approval)
                <tr>
                    <td>{{ $approval->decided_at?->format('d M Y H:i') ?? $approval->created_at?->format('d M Y H:i') ?? '-' }}</td>
                    <td>{{ $approval->approver?->name ?? '-' }}</td>
                    <td>{{ $approval->decision?->label() ?? '-' }}</td>
                    <td>{{ $approval->notes ?? '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center">Tidak ada catatan persetujuan.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">Umpan Balik Karyawan</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Pengirim</th>
                <th>Isi Umpan Balik</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($assessment->feedbacks as $feedback)
                <tr>
                    <td>{{ $feedback->created_at?->format('d M Y H:i') ?? '-' }}</td>
                    <td>{{ $feedback->submitter?->name ?? $assessment->employee->name }}</td>
                    <td>{{ $feedback->feedback }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="text-center">Belum ada umpan balik dari karyawan.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Dicetak otomatis dari sistem WorkRate pada {{ $generatedAt->format('d M Y H:i') }} ({{ $company->timezone ?? 'Asia/Jakarta' }}).
    </div>
</body>
</html>
