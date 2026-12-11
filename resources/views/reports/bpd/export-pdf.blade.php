<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>
        @if($mode === 'yearly')
            {{ __('Laporan Anggaran BPD Tahun :year', ['year' => $year]) }}
        @else
            {{ __('Laporan Anggaran BPD :period', ['period' => $monthly['period_label']]) }}
        @endif
    </title>
    <style>
        @page {
            margin: 18mm 14mm 16mm 14mm;
        }
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 9px;
            line-height: 1.38;
            color: #111827;
            background: #ffffff;
        }
        .header-bar {
            width: 100%;
            border-bottom: 2px solid #860300;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }
        .company-name {
            font-size: 13px;
            font-weight: bold;
            color: #111827;
        }
        .doc-title {
            font-size: 12px;
            font-weight: bold;
            color: #860300;
            text-transform: uppercase;
            margin-top: 2px;
        }
        .doc-sub {
            font-size: 8.5px;
            color: #4b5563;
            margin-top: 2px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .summary-table td {
            border: 1px solid #d1d5db;
            background: #f9fafb;
            padding: 7px 8px;
            vertical-align: top;
        }
        .sum-label {
            font-size: 7.5px;
            text-transform: uppercase;
            color: #4b5563;
            font-weight: bold;
        }
        .sum-val {
            font-size: 11px;
            font-weight: bold;
            color: #111827;
            margin-top: 2px;
        }
        .sum-val.danger {
            color: #b91c1c;
        }
        .section-title {
            font-size: 10px;
            font-weight: bold;
            color: #860300;
            border-left: 3px solid #860300;
            padding-left: 6px;
            margin: 10px 0 6px 0;
            text-transform: uppercase;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.data-table thead {
            display: table-header-group;
        }
        table.data-table tr {
            page-break-inside: avoid;
        }
        table.data-table th {
            background: #860300;
            color: #ffffff;
            font-weight: bold;
            font-size: 8px;
            text-transform: uppercase;
            padding: 5px 5px;
            border: 1px solid #860300;
            text-align: left;
        }
        table.data-table td {
            padding: 4.5px 5px;
            border: 1px solid #d1d5db;
            font-size: 8.3px;
            vertical-align: top;
        }
        table.data-table tbody tr:nth-child(even) td {
            background: #f9fafb;
        }
        table.data-table tfoot td {
            background: #f3f4f6;
            font-weight: bold;
            border: 1px solid #9ca3af;
            padding: 5px;
        }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .footer-meta {
            margin-top: 14px;
            padding-top: 6px;
            border-top: 1px solid #d1d5db;
            font-size: 7.8px;
            color: #4b5563;
        }
        .two-col {
            width: 100%;
            border-collapse: collapse;
        }
        .two-col td.col-half {
            width: 50%;
            vertical-align: top;
            border: none;
            padding: 0;
        }
        .two-col td.col-left {
            padding-right: 8px;
        }
        .two-col td.col-right {
            padding-left: 8px;
        }
    </style>
</head>
<body>
    @php
        $fmtRp = fn($val) => ($val < 0 ? '-Rp ' : 'Rp ') . number_format(abs((float) $val), 0, ',', '.');
        $logoPath = public_path('images/logo.png');
    @endphp

    <div class="header-bar">
        <table class="header-table">
            <tr>
                @if(file_exists($logoPath))
                    <td style="width: 44px; padding-right: 10px;">
                        <img src="{{ $logoPath }}" alt="Logo" style="width: 38px; height: 38px; object-fit: contain;">
                    </td>
                @endif
                <td>
                    <div class="company-name">PT. INFO SOLUSINDO DATA UTAMA</div>
                    <div class="doc-title">
                        @if($mode === 'yearly')
                            {{ __('Laporan Anggaran BPD Tahunan') }} — {{ $year }}
                        @else
                            {{ __('Report Anggaran BPD Bulan') }} {{ $monthly['period_label'] }}
                        @endif
                    </div>
                    <div class="doc-sub">
                        @if($mode === 'monthly' && (!empty($projectFilter) || !empty($categoryFilter)))
                            {{ __('Filter aktif') }}:
                            {{ $projectFilter ? __('Project') . ': ' . $projectFilter : '' }}
                            {{ $categoryFilter ? ' | ' . __('Kategori') . ': ' . __($categoryFilter) : '' }}
                        @else
                            {{ __('Sistem Pelaporan Biaya Perjalanan Dinas (BPD)') }}
                        @endif
                    </div>
                </td>
                <td class="text-right" style="font-size: 8px; color: #4b5563;">
                    <div>{{ __('Dicetak') }}: {{ now()->translatedFormat('d M Y H:i') }} WIB</div>
                    <div>{{ __('Oleh') }}: {{ $generatedBy }}</div>
                </td>
            </tr>
        </table>
    </div>

    @if($mode === 'monthly')
        @php $s = $monthly['summary']; @endphp
        <table class="summary-table">
            <tr>
                <td style="width: 20%;">
                    <div class="sum-label">{{ __('Anggaran Masuk') }}</div>
                    <div class="sum-val">{{ $fmtRp($s['opening_balance']) }}</div>
                </td>
                <td style="width: 20%;">
                    <div class="sum-label">{{ __('Penambahan Anggaran') }}</div>
                    <div class="sum-val">{{ $fmtRp($s['total_topup']) }}</div>
                </td>
                <td style="width: 20%;">
                    <div class="sum-label">{{ __('Total Pemasukan') }}</div>
                    <div class="sum-val">{{ $fmtRp($s['total_income']) }}</div>
                </td>
                <td style="width: 20%;">
                    <div class="sum-label">{{ __('Anggaran Keluar') }}</div>
                    <div class="sum-val">{{ $fmtRp($s['total_expense']) }}</div>
                </td>
                <td style="width: 20%;">
                    <div class="sum-label">{{ __('Sisa Anggaran') }}</div>
                    <div class="sum-val {{ $s['closing_balance'] < 0 ? 'danger' : '' }}">{{ $fmtRp($s['closing_balance']) }}</div>
                </td>
            </tr>
        </table>

        @if($monthly['topups']->isNotEmpty())
            <div class="section-title">{{ __('Tambahan Anggaran') }}</div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 6%;" class="text-center">No</th>
                        <th style="width: 14%;">{{ __('Tanggal') }}</th>
                        <th style="width: 30%;">{{ __('Keterangan') }}</th>
                        <th style="width: 20%;" class="text-right">{{ __('Nominal') }}</th>
                        <th style="width: 30%;">{{ __('Catatan') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($monthly['topups'] as $i => $topup)
                        <tr>
                            <td class="text-center">{{ $i + 1 }}</td>
                            <td>{{ $topup->topup_date?->format('d/m/Y') }}</td>
                            <td>{{ $topup->description }}</td>
                            <td class="text-right">{{ $fmtRp($topup->amount) }}</td>
                            <td>{{ $topup->notes ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="section-title">{{ __('Rincian Pengeluaran BPD') }}</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 4%;" class="text-center">No</th>
                    <th style="width: 14%;">{{ __('Akomodasi') }}</th>
                    <th style="width: 15%;">{{ __('Deskripsi') }}</th>
                    <th style="width: 11%;" class="text-right">{{ __('Biaya') }}</th>
                    <th style="width: 5%;" class="text-center">{{ __('Jml') }}</th>
                    <th style="width: 12%;" class="text-right">{{ __('Jumlah') }}</th>
                    <th style="width: 14%;">{{ __('Keterangan') }}</th>
                    <th style="width: 9%;">{{ __('Tanggal') }}</th>
                    <th style="width: 16%;">{{ __('Ket Project') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($monthly['expenses'] as $i => $exp)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>{{ $exp->title }}</td>
                        <td>{{ $exp->description ?: '-' }}</td>
                        <td class="text-right">{{ number_format((float) $exp->unit_cost, 0, ',', '.') }}</td>
                        <td class="text-center">{{ $exp->quantity }}</td>
                        <td class="text-right">{{ number_format((float) $exp->total_amount, 0, ',', '.') }}</td>
                        <td>{{ $exp->person_name }}</td>
                        <td>{{ $exp->expense_date?->format('d/m/Y') }}</td>
                        <td>{{ $exp->project_name }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center">{{ __('Belum ada data pengeluaran.') }}</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-right">{{ __('Total') }}</td>
                    <td class="text-right">{{ $fmtRp($monthly['filtered_expense_total']) }}</td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>

        <table class="two-col">
            <tr>
                <td class="col-half col-left">
                    <div class="section-title">{{ __('Rekapitulasi per Project') }}</div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>{{ __('Ket Project') }}</th>
                                <th style="width: 18%;" class="text-center">{{ __('Item') }}</th>
                                <th style="width: 34%;" class="text-right">{{ __('Total Biaya') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($monthly['project_summary'] as $proj)
                                <tr>
                                    <td>{{ $proj['project_name'] }}</td>
                                    <td class="text-center">{{ $proj['count'] }}</td>
                                    <td class="text-right">{{ $fmtRp($proj['total_amount']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center">-</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
                <td class="col-half col-right">
                    <div class="section-title">{{ __('Rekapitulasi per Kategori') }}</div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>{{ __('Kategori') }}</th>
                                <th style="width: 18%;" class="text-center">{{ __('Item') }}</th>
                                <th style="width: 34%;" class="text-right">{{ __('Total Biaya') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($monthly['category_summary'] as $cat)
                                <tr>
                                    <td>{{ __($cat['category']) }}</td>
                                    <td class="text-center">{{ $cat['count'] }}</td>
                                    <td class="text-right">{{ $fmtRp($cat['total_amount']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center">-</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>
    @else
        @php $as = $annual['summary']; @endphp
        <table class="summary-table">
            <tr>
                <td style="width: 25%;">
                    <div class="sum-label">{{ __('Saldo Awal Tahun') }}</div>
                    <div class="sum-val">{{ $fmtRp($as['opening_balance']) }}</div>
                    @if(($as['manual_adjustment'] ?? 0) != 0)
                        <div style="font-size: 7px; color: #4b5563; margin-top: 2px;">{{ __('Penyesuaian manual: :amt', ['amt' => $fmtRp($as['manual_adjustment'])]) }}</div>
                    @endif
                </td>
                <td style="width: 25%;">
                    <div class="sum-label">{{ __('Total Penambahan Anggaran') }}</div>
                    <div class="sum-val">{{ $fmtRp($as['total_topup']) }}</div>
                </td>
                <td style="width: 25%;">
                    <div class="sum-label">{{ __('Total Pengeluaran BPD') }}</div>
                    <div class="sum-val">{{ $fmtRp($as['total_expense']) }}</div>
                </td>
                <td style="width: 25%;">
                    <div class="sum-label">{{ __('Saldo Akhir Tahun') }}</div>
                    <div class="sum-val {{ $as['closing_balance'] < 0 ? 'danger' : '' }}">{{ $fmtRp($as['closing_balance']) }}</div>
                </td>
            </tr>
        </table>

        <div class="section-title">{{ __('Rekapitulasi Bulanan Tahun :year', ['year' => $year]) }}</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 14%;">{{ __('Bulan') }}</th>
                    <th style="width: 11%;">{{ __('Status') }}</th>
                    <th style="width: 15%;" class="text-right">{{ __('Saldo Awal') }}</th>
                    <th style="width: 15%;" class="text-right">{{ __('Penambahan') }}</th>
                    <th style="width: 15%;" class="text-right">{{ __('Pemasukan') }}</th>
                    <th style="width: 15%;" class="text-right">{{ __('Pengeluaran') }}</th>
                    <th style="width: 15%;" class="text-right">{{ __('Sisa Akhir') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($annual['months'] as $row)
                    <tr>
                        <td>{{ __($row['month_name']) }}</td>
                        <td>{{ !$row['exists'] ? __('Belum Ada') : ($row['status'] === 'closed' ? __('Terkunci') : __('Terbuka')) }}</td>
                        <td class="text-right">{{ $fmtRp($row['opening_balance']) }}</td>
                        <td class="text-right">{{ $fmtRp($row['total_topup']) }}</td>
                        <td class="text-right">{{ $fmtRp($row['total_income']) }}</td>
                        <td class="text-right">{{ $fmtRp($row['total_expense']) }}</td>
                        <td class="text-right">{{ $fmtRp($row['closing_balance']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">{{ __('Total Tahun :year', ['year' => $year]) }}</td>
                    <td class="text-right">{{ $fmtRp($as['opening_balance']) }}</td>
                    <td class="text-right">{{ $fmtRp($as['total_topup']) }}</td>
                    <td></td>
                    <td class="text-right">{{ $fmtRp($as['total_expense']) }}</td>
                    <td class="text-right">{{ $fmtRp($as['closing_balance']) }}</td>
                </tr>
            </tfoot>
        </table>

        <table class="two-col">
            <tr>
                <td class="col-half col-left">
                    <div class="section-title">{{ __('Rekap Tahunan per Project') }}</div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>{{ __('Ket Project') }}</th>
                                <th style="width: 18%;" class="text-center">{{ __('Item') }}</th>
                                <th style="width: 34%;" class="text-right">{{ __('Total Biaya') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($annual['project_summary'] as $proj)
                                <tr>
                                    <td>{{ $proj['project_name'] }}</td>
                                    <td class="text-center">{{ $proj['count'] }}</td>
                                    <td class="text-right">{{ $fmtRp($proj['total_amount']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center">-</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
                <td class="col-half col-right">
                    <div class="section-title">{{ __('Rekap Tahunan per Kategori') }}</div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>{{ __('Kategori') }}</th>
                                <th style="width: 18%;" class="text-center">{{ __('Item') }}</th>
                                <th style="width: 34%;" class="text-right">{{ __('Total Biaya') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($annual['category_summary'] as $cat)
                                <tr>
                                    <td>{{ __($cat['category']) }}</td>
                                    <td class="text-center">{{ $cat['count'] }}</td>
                                    <td class="text-right">{{ $fmtRp($cat['total_amount']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center">-</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>
    @endif

    <div class="footer-meta">
        {{ __('Dokumen laporan BPD ini dihasilkan secara otomatis oleh sistem ConfirmMe.') }}
    </div>
</body>
</html>
