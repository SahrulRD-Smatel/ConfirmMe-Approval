@php
    if (!function_exists('smartMoney')) {
        function smartMoney($value) {
            return format_compact_idr($value);
        }
    }
@endphp
<x-app-layout>
    <x-slot name="title">{{ __('Laporan Keuangan') }}</x-slot>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC" crossorigin="anonymous"></script>

    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 animate-fade-in-down">
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Laporan Keuangan') }}</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Ringkasan anggaran, pembayaran, dan pinjaman — Tahun') }} {{ $currentYear }}
                </p>
            </div>

            <div class="flex items-center gap-2">
                {{-- Year Selector --}}
                <form method="GET" class="flex items-center gap-2">
                    <select name="year" onchange="this.form.submit()"
                        class="text-sm border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl shadow-soft focus:ring-primary-500/20 focus:border-primary-500">
                        @for($y = now()->year; $y >= now()->year - 3; $y--)
                            <option value="{{ $y }}" {{ $currentYear == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </form>
                @php
                    $financeReportBackUrl = auth()->user()->can('view-reports')
                        ? route('reports.index')
                        : (feature_active('module_finance') && auth()->user()->canAny(['manage-budget', 'create-po', 'create-invoice', 'manage-purchasing', 'print-po', 'print-invoice', 'view-finance-documents'])
                            ? route('finance.dashboard')
                            : (auth()->user()->can('menu-executive-dashboard') ? route('executive.dashboard') : route('dashboard')));
                @endphp
                <x-ui.button href="{{ $financeReportBackUrl }}" variant="secondary" icon="arrow-left" size="sm">
                    {{ __('Kembali') }}
                </x-ui.button>
            </div>
        </div>
    </x-slot>

    {{-- SECTION 1: Budget Summary Cards --}}
    <section class="mb-8 animate-fade-in-down">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-4">
            {{ __('Ringkasan Anggaran') }} {{ $currentYear }}
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            {{-- Total Budget --}}
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Total Anggaran') }}</p>
                        <p class="text-2xl font-bold mt-1 text-gray-900 dark:text-white">
                            {{ smartMoney($budgetSummary['total']) }}
                        </p>
                    </div>
                    <div class="p-2.5 bg-primary-50 dark:bg-primary-950/50 rounded-xl text-primary-600 dark:text-primary-400">
                        <x-icon name="banknotes" class="w-6 h-6" />
                    </div>
                </div>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Rp {{ number_format($budgetSummary['total'], 0, ',', '.') }}</p>
            </div>

            {{-- Budget Terpakai --}}
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Terpakai (Aktual)') }}</p>
                        <p class="text-2xl font-bold mt-1 text-gray-900 dark:text-white">
                            {{ smartMoney($budgetSummary['used']) }}
                        </p>
                    </div>
                    <div class="p-2.5 bg-amber-50 dark:bg-amber-950/50 rounded-xl text-amber-600 dark:text-amber-400">
                        <x-icon name="arrow-trending-up" class="w-6 h-6" />
                    </div>
                </div>
                @php
                    $usagePct = $budgetSummary['total'] > 0 ? round(($budgetSummary['used'] / $budgetSummary['total']) * 100, 1) : 0;
                @endphp
                <div class="mt-3">
                    <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400 mb-1">
                        <span>{{ $usagePct }}% {{ __('terpakai') }}</span>
                    </div>
                    <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-1.5">
                        <div class="bg-amber-500 h-1.5 rounded-full transition-all duration-1000" style="width: {{ min($usagePct, 100) }}%"></div>
                    </div>
                </div>
            </div>

            {{-- Budget Terikat (Committed) --}}
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Komitmen (PO / Non-PO)') }}</p>
                        <p class="text-2xl font-bold mt-1 text-gray-900 dark:text-white">
                            {{ smartMoney($budgetSummary['committed']) }}
                        </p>
                    </div>
                    <div class="p-2.5 bg-blue-50 dark:bg-blue-950/50 rounded-xl text-blue-600 dark:text-blue-400">
                        <x-icon name="lock-closed" class="w-6 h-6" />
                    </div>
                </div>
                @php
                    $commitPct = $budgetSummary['total'] > 0 ? round(($budgetSummary['committed'] / $budgetSummary['total']) * 100, 1) : 0;
                @endphp
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">{{ $commitPct }}% {{ __('dari total anggaran') }}</p>
            </div>

            {{-- Sisa Budget --}}
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Sisa Anggaran') }}</p>
                        <p class="text-2xl font-bold mt-1 text-gray-900 dark:text-white">
                            {{ smartMoney($budgetSummary['remaining']) }}
                        </p>
                    </div>
                    <div class="p-2.5 bg-green-50 dark:bg-green-950/50 rounded-xl text-green-600 dark:text-green-400">
                        <x-icon name="currency-dollar" class="w-6 h-6" />
                    </div>
                </div>
                <p class="mt-3 text-xs text-green-600 dark:text-green-400 font-medium">{{ __('Tersedia untuk digunakan') }}</p>
            </div>
        </div>

        @if(isset($outflowBreakdown))
            <div class="mt-4 rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm dark:border-gray-700 dark:bg-gray-800 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-gray-600 dark:text-gray-300">
                    <span class="font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Sumber Pengeluaran Aktual') }}:</span>
                    <span>{{ __('Invoice Dibayar') }}: <strong class="text-gray-900 dark:text-white">Rp {{ number_format($outflowBreakdown['invoice'] ?? 0, 0, ',', '.') }}</strong></span>
                    <span>{{ __('Non-PO Terealisasi') }}: <strong class="text-gray-900 dark:text-white">Rp {{ number_format($outflowBreakdown['non_po'] ?? 0, 0, ',', '.') }}</strong></span>
                    <span>{{ __('Top-Up BPD Tertaut') }}: <strong class="text-gray-900 dark:text-white">Rp {{ number_format($outflowBreakdown['bpd_topup'] ?? 0, 0, ',', '.') }}</strong></span>
                    <span>{{ __('Total Tercatat') }}: <strong class="text-primary-700 dark:text-primary-400">Rp {{ number_format($trackedOutflowTotal ?? 0, 0, ',', '.') }}</strong></span>
                </div>
                @if(isset($reconciliationGap) && abs($reconciliationGap) >= 1)
                    <div class="flex flex-wrap items-center gap-2 text-xs text-primary-700 dark:text-primary-300">
                        <span>{{ __('Selisih saldo budget vs transaksi terlacak') }}: <strong>Rp {{ number_format($reconciliationGap, 0, ',', '.') }}</strong></span>
                        @can('manage-budget')
                            <a href="{{ route('finance.budgets.index') }}" class="font-semibold underline hover:text-primary-800 dark:hover:text-primary-200">{{ __('Rekonsiliasi') }}</a>
                        @endcan
                    </div>
                @endif
            </div>
        @endif
    </section>

    {{-- SECTION 2: Charts & Invoice Stats --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-8">
        {{-- Monthly Spending Chart (2/3) --}}
        <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-xl p-5 border border-gray-200/80 dark:border-gray-700/80 shadow-soft">
            <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Tren Pengeluaran Bulanan') }} {{ $currentYear }}</h2>
            <div class="h-64">
                <canvas id="monthlyChart"></canvas>
            </div>
        </div>

        {{-- Invoice Summary (1/3) --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl p-5 border border-gray-200/80 dark:border-gray-700/80 shadow-soft">
            <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Ringkasan Invoice') }}</h2>

            <div class="space-y-4">
                {{-- Paid --}}
                <div class="p-4 bg-green-50 dark:bg-green-900/20 rounded-xl border border-green-100 dark:border-green-800">
                    <div class="flex items-center gap-3">
                        <div class="p-2 bg-green-100 dark:bg-green-900/40 rounded-xl">
                            <x-icon name="check-circle" class="w-5 h-5 text-green-600 dark:text-green-400" />
                        </div>
                        <div>
                            <p class="text-xs text-green-600 dark:text-green-400 font-medium">{{ __('Total Terbayar') }}</p>
                            <p class="text-lg font-bold text-green-700 dark:text-green-300">
                                Rp {{ number_format($invoiceStats['paid_total'], 0, ',', '.') }}
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Outstanding --}}
                <div class="p-4 bg-yellow-50 dark:bg-yellow-900/20 rounded-xl border border-yellow-100 dark:border-yellow-800">
                    <div class="flex items-center gap-3">
                        <div class="p-2 bg-yellow-100 dark:bg-yellow-900/40 rounded-xl">
                            <x-icon name="clock" class="w-5 h-5 text-yellow-600 dark:text-yellow-400" />
                        </div>
                        <div>
                            <p class="text-xs text-yellow-600 dark:text-yellow-400 font-medium">{{ __('Outstanding') }}</p>
                            <p class="text-lg font-bold text-yellow-700 dark:text-yellow-300">
                                Rp {{ number_format($invoiceStats['outstanding_total'], 0, ',', '.') }}
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Overdue --}}
                <div class="p-4 {{ $invoiceStats['overdue_count'] > 0 ? 'bg-red-50 dark:bg-red-900/20 border-red-100 dark:border-red-800' : 'bg-gray-50 dark:bg-gray-700/30 border-gray-100 dark:border-gray-600' }} rounded-xl border">
                    <div class="flex items-center gap-3">
                        <div class="p-2 {{ $invoiceStats['overdue_count'] > 0 ? 'bg-red-100 dark:bg-red-900/40' : 'bg-gray-100 dark:bg-gray-600' }} rounded-xl">
                            <x-icon name="exclamation-triangle" class="w-5 h-5 {{ $invoiceStats['overdue_count'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-400' }}" />
                        </div>
                        <div>
                            <p class="text-xs {{ $invoiceStats['overdue_count'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-500' }} font-medium">{{ __('Jatuh Tempo') }}</p>
                            <p class="text-lg font-bold {{ $invoiceStats['overdue_count'] > 0 ? 'text-red-700 dark:text-red-300' : 'text-gray-400' }}">
                                {{ $invoiceStats['overdue_count'] }} {{ __('Invoice') }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- SECTION 3: Budget Composition Donut + Loan --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-8">
        {{-- Budget Composition --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl p-5 border border-gray-200/80 dark:border-gray-700/80 shadow-soft">
            <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Komposisi Anggaran') }}</h2>
            <div class="h-56 flex items-center justify-center">
                <canvas id="budgetDonut"></canvas>
            </div>
            <div class="mt-4 flex items-center justify-center gap-5 text-xs">
                <div class="flex items-center gap-1.5">
                    <span class="w-3 h-3 rounded-full bg-orange-500"></span>
                    <span class="text-gray-600 dark:text-gray-400">{{ __('Terpakai') }}</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="w-3 h-3 rounded-full bg-blue-500"></span>
                    <span class="text-gray-600 dark:text-gray-400">{{ __('Committed') }}</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="w-3 h-3 rounded-full bg-green-500"></span>
                    <span class="text-gray-600 dark:text-gray-400">{{ __('Sisa') }}</span>
                </div>
            </div>
        </div>

        {{-- Loan Summary --}}
        @if(feature_active('module_loan'))
        <div class="bg-white dark:bg-gray-800 rounded-xl p-5 border border-gray-200/80 dark:border-gray-700/80 shadow-soft">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Pinjaman Karyawan') }}</h2>
                @if(feature_active('module_loan') && (auth()->user()->canAny(['manage-budget', 'create-invoice', 'manage-purchasing']) || auth()->user()->hasAnyRole(['finance', 'Manager Finance'])))
                    <x-ui.button href="{{ route('finance.loans.index') }}" variant="secondary" size="xs" icon="arrow-right">
                        {{ __('Kelola') }}
                    </x-ui.button>
                @endif
            </div>

            <div class="grid grid-cols-2 gap-4 mb-6">
                {{-- Active Loans --}}
                <div class="bg-blue-50 dark:bg-blue-900/20 rounded-xl p-4 border border-blue-100 dark:border-blue-800 text-center">
                    <div class="p-2 bg-blue-100 dark:bg-blue-900/40 rounded-xl w-fit mx-auto mb-2">
                        <x-icon name="user-group" class="w-6 h-6 text-blue-600 dark:text-blue-400" />
                    </div>
                    <p class="text-3xl font-bold text-blue-700 dark:text-blue-300">{{ $loanStats['active'] }}</p>
                    <p class="text-xs text-blue-600 dark:text-blue-400 mt-1">{{ __('Pinjaman Aktif') }}</p>
                </div>

                {{-- Total Outstanding --}}
                <div class="bg-amber-50 dark:bg-amber-900/20 rounded-xl p-4 border border-amber-100 dark:border-amber-800 text-center">
                    <div class="p-2 bg-amber-100 dark:bg-amber-900/40 rounded-xl w-fit mx-auto mb-2">
                        <x-icon name="banknotes" class="w-6 h-6 text-amber-600 dark:text-amber-400" />
                    </div>
                    <p class="text-xl font-bold text-amber-700 dark:text-amber-300">
                        {{ smartMoney($loanStats['total_outstanding']) }}
                    </p>
                    <p class="text-xs text-amber-600 dark:text-amber-400 mt-1">{{ __('Total Outstanding') }}</p>
                </div>
            </div>

            @if($loanStats['active'] == 0)
                <div class="text-center py-4">
                    <x-icon name="check-badge" class="w-10 h-10 text-green-400 mx-auto mb-2" />
                    <p class="text-sm text-gray-500">{{ __('Tidak ada pinjaman aktif saat ini.') }}</p>
                </div>
            @endif
        </div>
        @endif

        @if(!empty($bpdOverview))
        <div class="bg-white dark:bg-gray-800 rounded-xl p-5 border border-gray-200/80 dark:border-gray-700/80 shadow-soft {{ feature_active('module_loan') ? 'lg:col-span-2' : '' }}">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Ringkasan Operasional BPD (HRD)') }}</h2>
                    @if(!empty($bpdOverview['unlinked_topups_count']) && $bpdOverview['unlinked_topups_count'] > 0)
                        <p class="text-xs text-primary-700 dark:text-primary-400 mt-0.5">
                            {{ $bpdOverview['unlinked_topups_count'] }} {{ __('top-up BPD belum tertaut budget Finance') }}
                            @can('manage-budget')
                                &mdash; <a href="{{ route('finance.dashboard') }}" class="underline font-medium">{{ __('Tautkan di Dashboard Finance') }}</a>
                            @endcan
                        </p>
                    @endif
                </div>
                @can('view-bpd-report')
                    <x-ui.button href="{{ route('reports.bpd.index') }}" variant="secondary" size="xs" icon="arrow-right">
                        {{ __('Detail BPD') }}
                    </x-ui.button>
                @endcan
            </div>

            <div class="grid grid-cols-2 {{ feature_active('module_loan') ? 'lg:grid-cols-4' : '' }} gap-4">
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/40">
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Total Top-Up BPD') }}</p>
                    <p class="mt-1 text-lg font-bold text-gray-900 dark:text-white">{{ smartMoney($bpdOverview['total_topup']) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/40">
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Realisasi Pengeluaran') }}</p>
                    <p class="mt-1 text-lg font-bold text-primary-700 dark:text-primary-400">{{ smartMoney($bpdOverview['total_expense']) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/40">
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sisa Saldo BPD') }}</p>
                    <p class="mt-1 text-lg font-bold {{ $bpdOverview['closing_balance'] < 0 ? 'text-red-600' : 'text-gray-900 dark:text-white' }}">{{ smartMoney($bpdOverview['closing_balance']) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/40">
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Tertaut Budget Finance') }}</p>
                    <p class="mt-1 text-lg font-bold text-green-600 dark:text-green-400">{{ smartMoney($bpdOverview['synced_topups_total']) }}</p>
                </div>
            </div>
        </div>
        @endif
    </div>

    {{-- SECTION 4: Monthly Spending Table --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl p-5 border border-gray-200/80 dark:border-gray-700/80 shadow-soft mb-8">
        <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Detail Pengeluaran Per Bulan') }}</h2>

        <div class="overflow-x-auto">
            <table class="min-w-full w-full divide-y divide-gray-200/80 dark:divide-gray-700/80">
                <thead class="bg-gray-50/80 dark:bg-gray-800">
                    <tr>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider rounded-l-lg">{{ __('Bulan') }}</th>
                        <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Jumlah Transaksi') }}</th>
                        <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider rounded-r-lg">{{ __('Total Pengeluaran Aktual') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @php
                        $monthNames = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                        $grandTotal = 0;
                        $grandCount = 0;
                    @endphp

                    @forelse($monthlyData as $row)
                        @php
                            $grandTotal += $row->total;
                            $grandCount += $row->count;
                            $invoiceCnt = (int) ($row->invoice_count ?? 0);
                            $nonPoCnt = (int) ($row->non_po_count ?? 0);
                            $bpdCnt = (int) ($row->bpd_count ?? 0);
                        @endphp
                        <tr class="hover:bg-primary-50/60 dark:hover:bg-gray-700/50 transition">
                            <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">
                                {{ $monthNames[$row->month] ?? 'Bulan ' . $row->month }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <div class="inline-flex flex-wrap items-center justify-center gap-1.5">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-900/20 dark:text-primary-300 dark:border-primary-800">
                                        {{ $row->count }} {{ __('transaksi') }}
                                    </span>
                                    @if($invoiceCnt > 0)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                                            {{ $invoiceCnt }} {{ __('Invoice') }}
                                        </span>
                                    @endif
                                    @if($nonPoCnt > 0)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                                            {{ $nonPoCnt }} {{ __('Non-PO') }}
                                        </span>
                                    @endif
                                    @if($bpdCnt > 0)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                                            {{ $bpdCnt }} {{ __('BPD') }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-gray-900 dark:text-white">
                                Rp {{ number_format($row->total, 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-4 py-8 text-center text-gray-500 italic">
                                {{ __('Belum ada data pengeluaran aktual di tahun') }} {{ $currentYear }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($monthlyData->count() > 0)
                    <tfoot class="bg-gray-50 dark:bg-gray-700/50 font-semibold">
                        <tr>
                            <td class="px-4 py-3 text-gray-900 dark:text-white rounded-l-lg">{{ __('Total') }}</td>
                            <td class="px-4 py-3 text-center text-gray-700 dark:text-gray-300">{{ $grandCount }} {{ __('transaksi') }}</td>
                            <td class="px-4 py-3 text-right text-gray-900 dark:text-white rounded-r-lg">
                                Rp {{ number_format($grandTotal, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- Charts JS --}}
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Monthly spending chart data
            const months = @json($monthlyData->pluck('month'));
            const totals = @json($monthlyData->pluck('total'));

            const monthNames = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            const labels = months.map(m => monthNames[m] || 'Bln ' + m);

            // Monthly Spending Bar Chart
            const monthlyCtx = document.getElementById('monthlyChart');
            if (monthlyCtx) {
                new Chart(monthlyCtx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Pengeluaran',
                            data: totals,
                            backgroundColor: 'rgba(99, 102, 241, 0.7)',
                            borderColor: 'rgb(99, 102, 241)',
                            borderWidth: 1,
                            borderRadius: 6,
                            barThickness: 30
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 2000, easing: 'easeOutQuart' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        return 'Rp ' + new Intl.NumberFormat('id-ID').format(ctx.raw);
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                grid: { color: 'rgba(0,0,0,0.05)' },
                                ticks: {
                                    callback: function(val) {
                                        if (val >= 1000000000) return (val / 1000000000).toFixed(1) + 'M';
                                        if (val >= 1000000) return (val / 1000000).toFixed(0) + 'Jt';
                                        return val;
                                    }
                                }
                            },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            // Budget Composition Donut
            const donutCtx = document.getElementById('budgetDonut');
            if (donutCtx) {
                const budgetData = @json($budgetSummary);
                new Chart(donutCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['Terpakai', 'Committed', 'Sisa'],
                        datasets: [{
                            data: [budgetData.used, budgetData.committed, budgetData.remaining],
                            backgroundColor: ['#f97316', '#3b82f6', '#10b981'],
                            borderWidth: 0,
                            hoverOffset: 10
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '70%',
                        animation: { animateScale: true, animateRotate: true },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                        const pct = total > 0 ? ((ctx.raw / total) * 100).toFixed(1) : 0;
                                        return ctx.label + ': Rp ' + new Intl.NumberFormat('id-ID').format(ctx.raw) + ' (' + pct + '%)';
                                    }
                                }
                            }
                        }
                    }
                });
            }
        });
    </script>

    <style>
        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in-down {
            animation: fadeInDown 0.5s ease-out;
        }
    </style>
</x-app-layout>
