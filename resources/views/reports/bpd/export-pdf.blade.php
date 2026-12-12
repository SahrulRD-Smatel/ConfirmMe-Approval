<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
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
            margin: 140px 45px 35px 45px !important;
        }

        header {
            position: fixed;
            top: -115px;
            left: 0;
            right: 0;
            height: 105px;
        }

        header .company-header {
            margin-bottom: 0 !important;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9.5px;
            line-height: 1.35;
            color: #333;
            background: #fff;
        }

        .container {
            width: 100%;
        }

        .doc-title-banner {
            text-align: center;
            margin-top: 4px;
            margin-bottom: 14px;
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #1a1a1a;
        }

        .section-title {
            font-size: 10px;
            font-weight: bold;
            color: #7F1D1D;
            margin-top: 10px;
            margin-bottom: 5px;
            padding-bottom: 2px;
            border-bottom: 1.5px solid #7F1D1D;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .info-grid > tbody > tr > td {
            width: 50%;
            vertical-align: top;
            border: none;
            padding: 0;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table th {
            text-align: left;
            width: 132px;
            padding: 2px 0;
            color: #4b5563;
            font-weight: normal;
            font-size: 9.5px;
            vertical-align: top;
            border: none;
        }

        .info-table td {
            padding: 2px 0;
            font-size: 9.5px;
            color: #111827;
            vertical-align: top;
            border: none;
        }

        .status-badge {
            display: inline-block;
            padding: 1px 6px;
            border-radius: 3px;
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .status-open {
            background-color: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .status-closed {
            background-color: #fef2f2;
            color: #7F1D1D;
            border: 1px solid #fecaca;
        }

        .data-table {
            width: 100%;
            margin-top: 4px;
            margin-bottom: 10px;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .data-table thead {
            display: table-header-group;
        }

        .data-table tr {
            page-break-inside: avoid;
        }

        .data-table th {
            text-align: left;
            background-color: #f3f4f6;
            color: #1f2937;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 7.5px;
            letter-spacing: 0.3px;
            padding: 5px 5px;
            border: 1px solid #d1d5db;
            vertical-align: middle;
        }

        .data-table td {
            padding: 4px 5px;
            border: 1px solid #e5e7eb;
            font-size: 8px;
            color: #222;
            vertical-align: top;
            word-wrap: break-word;
        }

        .data-table tbody tr:nth-child(even) td {
            background-color: #f9fafb;
        }

        .data-table tfoot td {
            background-color: #f3f4f6;
            color: #111827;
            font-weight: bold;
            font-size: 8.5px;
            padding: 5px 4px;
            border: 1px solid #d1d5db;
        }

        .two-col-recap {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        .two-col-recap > tbody > tr > td {
            width: 50%;
            vertical-align: top;
            border: none;
            padding: 0;
        }

        .text-right {
            text-align: right !important;
        }

        .text-center {
            text-align: center !important;
        }

        .text-danger {
            color: #991b1b !important;
        }

        .text-success {
            color: #065f46 !important;
        }

        .verification-footer {
            margin-top: 12px;
            padding: 7px 10px;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            font-size: 8px;
            color: #475569;
            page-break-inside: avoid;
        }

        .verification-footer table {
            width: 100%;
            border-collapse: collapse;
        }

        .verification-footer td {
            vertical-align: middle;
            padding: 0;
            border: none;
        }
    </style>
</head>

<body>
    @php
        $fmtRp = fn($val) => ($val < 0 ? '-Rp ' : 'Rp ') . number_format(abs((float) $val), 0, ',', '.');
        $reportNumber = $mode === 'yearly'
            ? ('BPD-' . $year)
            : ('BPD-' . $year . '-' . str_pad((string) $month, 2, '0', STR_PAD_LEFT));
        $printedAt = now()->translatedFormat('d F Y, H:i') . ' WIB';
    @endphp

    <!-- Standardized Company Letterhead (Fixed - Repeated on every page) -->
    <header>
        @include('pdf.partials.company-header', [
            'accentColor' => '#7F1D1D',
            'docNumber' => $reportNumber,
            'docDate' => now()->translatedFormat('d F Y'),
            'docRevision' => '01',
        ])
    </header>

    <div class="container">
        <div class="doc-title-banner">
            @if($mode === 'yearly')
                {{ __('Laporan Anggaran BPD Tahun :year', ['year' => $year]) }}
            @else
                {{ __('Laporan Anggaran BPD Bulan :period', ['period' => $monthly['period_label']]) }}
            @endif
        </div>

        @if($mode === 'monthly')
            @php
                $s = $monthly['summary'];
                $periodStatus = $monthly['period']->status ?? 'open';
                $activeFilters = array_filter([
                    !empty($projectFilter) ? __('Project') . ': ' . $projectFilter : null,
                    !empty($categoryFilter) ? __('Kategori') . ': ' . __($categoryFilter) : null,
                    !empty($searchFilter ?? null) ? __('Pencarian') . ': ' . $searchFilter : null,
                ]);
            @endphp

            <table class="info-grid">
                <tr>
                    <td style="padding-right: 16px;">
                        <div class="section-title" style="margin-top: 0;">{{ __('Informasi Laporan') }}</div>
                        <table class="info-table">
                            <tr>
                                <th>{{ __('Periode') }}</th>
                                <td style="width: 10px;">:</td>
                                <td><strong>{{ $monthly['period_label'] }}</strong></td>
                            </tr>
                            <tr>
                                <th>{{ __('Status Buku') }}</th>
                                <td>:</td>
                                <td>
                                    <span class="status-badge {{ $periodStatus === 'closed' ? 'status-closed' : 'status-open' }}">
                                        {{ $periodStatus === 'closed' ? __('Terkunci') : __('Terbuka') }}
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <th>{{ __('Filter Aktif') }}</th>
                                <td>:</td>
                                <td>{{ !empty($activeFilters) ? implode(' | ', $activeFilters) : __('Semua Transaksi') }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Dicetak Oleh') }}</th>
                                <td>:</td>
                                <td>{{ $generatedBy }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Tanggal Cetak') }}</th>
                                <td>:</td>
                                <td>{{ $printedAt }}</td>
                            </tr>
                        </table>
                    </td>
                    <td>
                        <div class="section-title" style="margin-top: 0;">{{ __('Ringkasan Anggaran BPD') }}</div>
                        <table class="info-table">
                            <tr>
                                <th>{{ __('Anggaran Masuk') }}</th>
                                <td style="width: 10px;">:</td>
                                <td class="text-right">{{ $fmtRp($s['opening_balance']) }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Penambahan Anggaran') }}</th>
                                <td>:</td>
                                <td class="text-right">{{ $fmtRp($s['total_topup']) }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Total Pemasukan') }}</th>
                                <td>:</td>
                                <td class="text-right"><strong>{{ $fmtRp($s['total_income']) }}</strong></td>
                            </tr>
                            <tr>
                                <th>{{ __('Anggaran Keluar') }}</th>
                                <td>:</td>
                                <td class="text-right">{{ $fmtRp($s['total_expense']) }}</td>
                            </tr>
                            <tr>
                                <th style="font-weight: bold; color: #111827;">{{ __('Sisa Anggaran') }}</th>
                                <td>:</td>
                                <td class="text-right {{ $s['closing_balance'] < 0 ? 'text-danger' : 'text-success' }}">
                                    <strong>{{ $fmtRp($s['closing_balance']) }}</strong>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            @if($monthly['topups']->isNotEmpty())
                <div class="section-title">{{ __('Tambahan Anggaran') }}</div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 5%;" class="text-center">No</th>
                            <th style="width: 14%;">{{ __('Tanggal') }}</th>
                            <th style="width: 31%;">{{ __('Keterangan') }}</th>
                            <th style="width: 18%;" class="text-right">{{ __('Nominal') }}</th>
                            <th style="width: 32%;">{{ __('Catatan') }}</th>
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
                        <th style="width: 15%;">{{ __('Akomodasi') }}</th>
                        <th style="width: 14%;">{{ __('Deskripsi') }}</th>
                        <th style="width: 11%;" class="text-right">{{ __('Biaya') }}</th>
                        <th style="width: 5%;" class="text-center">{{ __('Jml') }}</th>
                        <th style="width: 12%; padding-right: 7px;" class="text-right">{{ __('Jumlah') }}</th>
                        <th style="width: 14%; padding-left: 7px;">{{ __('Keterangan') }}</th>
                        <th style="width: 10%;">{{ __('Tanggal') }}</th>
                        <th style="width: 15%;">{{ __('Ket Project') }}</th>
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
                            <td class="text-right" style="padding-right: 7px;">{{ number_format((float) $exp->total_amount, 0, ',', '.') }}</td>
                            <td style="padding-left: 7px;">{{ $exp->person_name }}</td>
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

            <table class="two-col-recap">
                <tr>
                    <td style="padding-right: 10px;">
                        <div class="section-title">{{ __('Rekapitulasi per Project') }}</div>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width: 48%;">{{ __('Ket Project') }}</th>
                                    <th style="width: 18%;" class="text-center">{{ __('Transaksi') }}</th>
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
                    <td style="padding-left: 10px;">
                        <div class="section-title">{{ __('Rekapitulasi per Kategori') }}</div>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width: 48%;">{{ __('Kategori') }}</th>
                                    <th style="width: 18%;" class="text-center">{{ __('Transaksi') }}</th>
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
            <table class="info-grid">
                <tr>
                    <td style="padding-right: 16px;">
                        <div class="section-title" style="margin-top: 0;">{{ __('Informasi Laporan') }}</div>
                        <table class="info-table">
                            <tr>
                                <th>{{ __('Periode') }}</th>
                                <td style="width: 10px;">:</td>
                                <td><strong>{{ __('Tahun :year', ['year' => $year]) }}</strong></td>
                            </tr>
                            <tr>
                                <th>{{ __('Cakupan') }}</th>
                                <td>:</td>
                                <td>{{ __('Rekapitulasi 12 Bulan (Januari - Desember)') }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Dicetak Oleh') }}</th>
                                <td>:</td>
                                <td>{{ $generatedBy }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Tanggal Cetak') }}</th>
                                <td>:</td>
                                <td>{{ $printedAt }}</td>
                            </tr>
                        </table>
                    </td>
                    <td>
                        <div class="section-title" style="margin-top: 0;">{{ __('Ringkasan Anggaran Tahunan') }}</div>
                        <table class="info-table">
                            <tr>
                                <th>{{ __('Saldo Awal Tahun') }}</th>
                                <td style="width: 10px;">:</td>
                                <td class="text-right">{{ $fmtRp($as['opening_balance']) }}</td>
                            </tr>
                            @if(($as['manual_adjustment'] ?? 0) != 0)
                                <tr>
                                    <th>{{ __('Penyesuaian Manual') }}</th>
                                    <td>:</td>
                                    <td class="text-right">{{ $fmtRp($as['manual_adjustment']) }}</td>
                                </tr>
                            @endif
                            <tr>
                                <th>{{ __('Total Penambahan Anggaran') }}</th>
                                <td>:</td>
                                <td class="text-right">{{ $fmtRp($as['total_topup']) }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Total Pengeluaran BPD') }}</th>
                                <td>:</td>
                                <td class="text-right">{{ $fmtRp($as['total_expense']) }}</td>
                            </tr>
                            <tr>
                                <th style="font-weight: bold; color: #111827;">{{ __('Saldo Akhir Tahun') }}</th>
                                <td>:</td>
                                <td class="text-right {{ $as['closing_balance'] < 0 ? 'text-danger' : 'text-success' }}">
                                    <strong>{{ $fmtRp($as['closing_balance']) }}</strong>
                                </td>
                            </tr>
                        </table>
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
                            <td class="text-right {{ $row['closing_balance'] < 0 ? 'text-danger' : '' }}">{{ $fmtRp($row['closing_balance']) }}</td>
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
                        <td class="text-right {{ $as['closing_balance'] < 0 ? 'text-danger' : '' }}">{{ $fmtRp($as['closing_balance']) }}</td>
                    </tr>
                </tfoot>
            </table>

            <table class="two-col-recap">
                <tr>
                    <td style="padding-right: 10px;">
                        <div class="section-title">{{ __('Rekap Tahunan per Project') }}</div>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width: 48%;">{{ __('Ket Project') }}</th>
                                    <th style="width: 18%;" class="text-center">{{ __('Transaksi') }}</th>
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
                    <td style="padding-left: 10px;">
                        <div class="section-title">{{ __('Rekap Tahunan per Kategori') }}</div>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width: 48%;">{{ __('Kategori') }}</th>
                                    <th style="width: 18%;" class="text-center">{{ __('Transaksi') }}</th>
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

        <!-- Standardized Footer -->
        <div class="verification-footer">
            <table>
                <tr>
                    <td style="line-height: 1.45;">
                        <strong style="color: #0f172a; font-size: 8.5px;">{{ __('Catatan Sistem') }}:</strong><br>
                        {{ __('Dokumen laporan BPD ini diterbitkan secara elektronik oleh sistem ConfirmMe - PT Info Solusindo Data Utama.') }}<br>
                        <span style="color: #1e293b;"><strong>{{ __('No. Laporan') }}:</strong> {{ $reportNumber }} | <strong>{{ __('Dicetak Oleh') }}:</strong> {{ $generatedBy }} | <strong>{{ __('Waktu') }}:</strong> {{ $printedAt }}</span>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</body>

</html>
