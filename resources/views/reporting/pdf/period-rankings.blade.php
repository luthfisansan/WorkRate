<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Peringkat Periode — {{ $period->period_name }}</title>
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
        .meta {
            margin-bottom: 10px;
            font-size: 10px;
        }
        .warning-box {
            border: 1px solid #d97706;
            background-color: #fffbeb;
            color: #92400e;
            padding: 6px 8px;
            margin-bottom: 10px;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
        }
        table.data-table th,
        table.data-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            text-align: left;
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
        <div class="doc-title">Laporan Peringkat Kinerja Karyawan (Metode SAW)</div>
    </div>

    <div class="meta">
        <strong>Periode:</strong> {{ $period->period_name }} ({{ $period->start_date->format('d M Y') }} - {{ $period->end_date->format('d M Y') }})<br>
        <strong>Template:</strong> {{ $period->template?->name ?? '-' }} (v{{ $period->template?->version ?? 1 }})<br>
        @if ($latestRun !== null)
            <strong>Perhitungan SAW Terakhir:</strong> {{ $latestRun->run_at?->format('d M Y H:i') ?? '-' }} oleh {{ $latestRun->actor?->name ?? 'Sistem' }}
        @endif
    </div>

    @if ($warnings !== [])
        <div class="warning-box">
            @foreach ($warnings as $warning)
                <div>{{ $warning }}</div>
            @endforeach
        </div>
    @endif

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center">Peringkat</th>
                <th>NIP</th>
                <th>Nama Karyawan</th>
                <th>Departemen</th>
                <th>Jabatan</th>
                <th>Status</th>
                <th class="text-right">Skor Akhir</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                @php
                    $assessment = $row['assessment'];
                    $employee = $assessment->employee;
                @endphp
                <tr>
                    <td class="text-center">#{{ $row['rank'] }}</td>
                    <td>{{ $employee?->employee_number ?? '-' }}</td>
                    <td>{{ $employee?->name ?? '-' }}</td>
                    <td>{{ $employee?->department?->name ?? '-' }}</td>
                    <td>{{ $employee?->position?->name ?? '-' }}</td>
                    <td>{{ $assessment->status->label() }}</td>
                    <td class="text-right">{{ number_format((float) $assessment->final_score, 2, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        Hanya menampilkan penilaian berstatus Approved atau Locked. Dicetak pada {{ $generatedAt->format('d M Y H:i') }} ({{ $company->timezone ?? 'Asia/Jakarta' }}).
    </div>
</body>
</html>
