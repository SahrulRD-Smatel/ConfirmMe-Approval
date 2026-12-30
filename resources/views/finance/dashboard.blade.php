<x-app-layout>
    <x-slot name="title">{{ __('Finance Dashboard') }}</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Finance Dashboard') }}</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Overview Keuangan & Approval') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('finance.dashboard') }}" class="flex items-center gap-2">
                    <label for="finance-year" class="sr-only">{{ __('Tahun Fiskal') }}</label>
                    <select id="finance-year" name="year" onchange="this.form.submit()"
                        class="h-9 rounded-xl border-gray-300 bg-white py-1 text-sm text-gray-700 focus:border-primary-500 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                        @foreach($availableYears as $yearOption)
                            <option value="{{ $yearOption }}" {{ (int) $currentYear === (int) $yearOption ? 'selected' : '' }}>{{ $yearOption }}</option>
                        @endforeach
                    </select>
                </form>
                @can('manage-budget')
                <x-ui.button href="{{ route('finance.budgets.index') }}" variant="secondary" icon="banknotes" size="sm">
                    {{ __('Budget') }}
                </x-ui.button>
                @endcan
                @if(auth()->user()->canAny(['manage-budget', 'create-invoice', 'view-finance-documents', 'menu-executive-dashboard']))
                <x-ui.button href="{{ route('reports.finance') }}" variant="secondary" icon="document-chart-bar"
                    size="sm">
                    {{ __('Laporan Keuangan') }}
                </x-ui.button>
                @endif
            </div>
        </div>
    </x-slot>

    {{-- Alerts Section --}}
    @if(count($alerts) > 0)
        <div class="mb-8 space-y-2">
            @foreach($alerts as $alert)
                <div
                    class="flex items-center gap-3 p-4 rounded-xl border {{ $alert['type'] === 'danger' ? 'bg-red-50 border-red-200 text-red-800 dark:bg-red-900/20 dark:border-red-800 dark:text-red-300' : ($alert['type'] === 'warning' ? 'bg-primary-50 border-primary-200 text-primary-800 dark:bg-primary-900/20 dark:border-primary-800 dark:text-primary-300' : 'bg-gray-50 border-gray-200 text-gray-700 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-300') }}">
                    <x-icon name="{{ $alert['icon'] }}" class="w-5 h-5 flex-shrink-0" />
                    <span class="text-sm font-medium">{{ $alert['message'] }}</span>
                </div>
            @endforeach
        </div>
    @endif

    {{-- SECTION 1: Financial Health (Budget KPIs) --}}
    <section class="mb-8 animate-fade-in-down">
        <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-4">{{ __('Financial Health (Tahun :year)', ['year' => $currentYear]) }}</h2>
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-4">
            {{-- Total Budget --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{{ __('Total Budget') }}</p>
                        <h3 class="text-3xl font-bold text-gray-900 dark:text-white mb-1 truncate" title="Rp {{ number_format($budgetKPIs['total'], 0, ',', '.') }}">
                            {{ format_compact_idr($budgetKPIs['total']) }}
                        </h3>
                    </div>
                    <div class="p-2.5 bg-primary-50 dark:bg-primary-950/50 rounded-xl text-primary-600 dark:text-primary-400 shrink-0">
                        <x-icon name="banknotes" class="w-5 h-5" />
                    </div>
                </div>
                <div>
                    <span class="text-xs text-gray-500 dark:text-gray-400">Rp {{ number_format($budgetKPIs['total'], 0, ',', '.') }}</span>
                </div>
            </div>

            {{-- Committed --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{{ __('Committed (PO)') }}</p>
                        <h3 class="text-3xl font-bold text-gray-900 dark:text-white mb-1 truncate" title="Rp {{ number_format($budgetKPIs['committed'], 0, ',', '.') }}">
                            {{ format_compact_idr($budgetKPIs['committed']) }}
                        </h3>
                    </div>
                    <div class="p-2.5 bg-gray-100 dark:bg-gray-700 rounded-xl text-gray-600 dark:text-gray-300 shrink-0">
                        <x-icon name="document-duplicate" class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-2">
                    <div class="flex justify-between items-center mb-1 text-gray-500 dark:text-gray-400">
                        <span class="text-[10px]">{{ __('Progress') }}</span>
                        <span class="font-bold text-[10px] text-gray-900 dark:text-white">{{ $budgetKPIs['committed_percentage'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden">
                        <div class="bg-gray-600 dark:bg-gray-300 h-1.5 rounded-full" style="width: {{ min($budgetKPIs['committed_percentage'], 100) }}%"></div>
                    </div>
                </div>
            </div>

            {{-- Used --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{{ __('Terpakai (Actual)') }}</p>
                        <h3 class="text-3xl font-bold text-gray-900 dark:text-white mb-1 truncate" title="Rp {{ number_format($budgetKPIs['used'], 0, ',', '.') }}">
                            {{ format_compact_idr($budgetKPIs['used']) }}
                        </h3>
                    </div>
                    <div class="p-2.5 bg-gray-100 dark:bg-gray-700 rounded-xl text-gray-600 dark:text-gray-300 shrink-0">
                        <x-icon name="arrow-trending-up" class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-2">
                    <div class="flex justify-between items-center mb-1 text-gray-500 dark:text-gray-400">
                        <span class="text-[10px]">{{ __('Usage') }}</span>
                        <span class="font-bold text-[10px] text-gray-900 dark:text-white">{{ $budgetKPIs['usage_percentage'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden">
                        <div class="bg-primary-600 h-1.5 rounded-full" style="width: {{ min($budgetKPIs['usage_percentage'], 100) }}%"></div>
                    </div>
                </div>
            </div>

            {{-- Remaining --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex justify-between items-start mb-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{{ __('Sisa Budget') }}</p>
                        <h3 class="text-3xl font-bold text-gray-900 dark:text-white mb-1 truncate" title="Rp {{ number_format($budgetKPIs['remaining'], 0, ',', '.') }}">
                            {{ format_compact_idr($budgetKPIs['remaining']) }}
                        </h3>
                    </div>
                    <div class="p-2.5 bg-gray-100 dark:bg-gray-700 rounded-xl text-gray-600 dark:text-gray-300 shrink-0">
                        <x-icon name="currency-dollar" class="w-5 h-5" />
                    </div>
                </div>
                <div>
                    <span class="text-xs text-gray-600 dark:text-gray-400 font-medium">{{ __('Tersedia untuk digunakan') }}</span>
                </div>
            </div>
        </div>
    </section>

    {{-- SECTION 2: Action Center (Layout Grid: 2/3 Content + 1/3 Side) --}}
    <div class="mb-8 grid grid-cols-1 gap-5 lg:grid-cols-3">
        {{-- Main Column: Approval Queue & Charts --}}
        <div class="lg:col-span-2 space-y-8">

            {{-- Approval Queue --}}
            <div>
                <div class="mb-4">
                    <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Menunggu Approval') }}</h2>
                </div>

                @if($approvalQueue->count() > 0)
                    <x-ui.card :padding="false">
                        <div class="overflow-x-auto">
                            <table class="min-w-[720px] w-full text-left text-sm">
                                <thead class="bg-gray-50 dark:bg-gray-700/50 text-gray-500 font-medium">
                                    <tr>
                                        <th class="px-4 py-3">{{ __('Dokumen') }}</th>
                                        <th class="px-4 py-3">{{ __('Type') }}</th>
                                        <th class="px-4 py-3 text-right">{{ __('Nominal') }}</th>
                                        <th class="px-4 py-3 text-right">{{ __('Aksi') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200/80 dark:divide-gray-700/80">
                                    @foreach($approvalQueue as $doc)
                                        <tr class="hover:bg-primary-50/60 dark:hover:bg-gray-700/50 transition">
                                            <td class="px-4 py-3">
                                                <div class="font-medium text-gray-900 dark:text-white">
                                                    {{ $doc->document_number }}</div>
                                                <div class="text-xs text-gray-500">{{ $doc->title }}</div>
                                            </td>
                                            <td class="px-4 py-3">
                                                @php
                                                    $isPoInt = $doc->approval_type === 'po' && $doc->po_category === 'internal';
                                                    $effType = $isPoInt ? 'po_internal' : $doc->approval_type;
                                                    $typeNameMap = ['po' => 'PO', 'po_internal' => 'PO Internal', 'invoice' => 'Invoice', 'loan' => __('Pinjaman'), 'only' => __('Umum')];
                                                @endphp
                                                <span
                                                    class="px-2 py-0.5 text-xs rounded-full {{ $doc->approval_type === 'po' ? 'bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-900/30 dark:text-primary-300 dark:border-primary-800' : 'bg-gray-100 text-gray-700 border border-gray-200 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600' }}">
                                                    {{ $typeNameMap[$effType] ?? strtoupper($effType) }}
                                                </span>
                                            </td>
                                            <td
                                                class="px-4 py-3 text-right font-medium {{ $doc->estimated_budget > 50000000 ? 'text-red-600' : 'text-gray-700 dark:text-gray-300' }}">
                                                Rp {{ number_format($doc->estimated_budget, 0, ',', '.') }}
                                            </td>
                                            <td class="px-4 py-3 text-right">
                                                <x-ui.button href="{{ route('approvals.show', $doc) }}" size="xs"
                                                    variant="primary">{{ __('Review') }}</x-ui.button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-ui.card>
                @else
                    <x-ui.card class="text-center py-12">
                        <div class="w-16 h-16 rounded-full bg-gray-50/80 dark:bg-gray-800 flex items-center justify-center mx-auto mb-4">
                            <x-icon name="document-check" class="w-8 h-8 text-gray-300 dark:text-gray-600" />
                        </div>
                        <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-1">{{ __('Semua Selesai!') }}</h3>
                        <p class="text-gray-500 dark:text-gray-400">{{ __('Tidak ada dokumen menunggu persetujuan Anda saat ini.') }}</p>
                    </x-ui.card>
                @endif
            </div>

            {{-- Analytics Charts --}}
            <div>
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-4">
                    {{ __('Analytics') }}</h2>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    {{-- Cash Flow --}}
                    <div class="bg-white dark:bg-gray-800 rounded-xl p-4 border border-gray-200/80 dark:border-gray-700/80">
                        <h3 class="text-sm font-semibold mb-4 text-gray-900 dark:text-white">{{ __('Cash Flow (YTD)') }}</h3>
                        <div class="h-48">
                            <canvas id="cashFlowChart"></canvas>
                        </div>
                    </div>
                    {{-- Budget vs Actual --}}
                    <div class="bg-white dark:bg-gray-800 rounded-xl p-4 border border-gray-200/80 dark:border-gray-700/80">
                        <h3 class="text-sm font-semibold mb-4 text-gray-900 dark:text-white">{{ __('Budget vs Actual') }}</h3>
                        <div class="h-48">
                            <canvas id="budgetChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        {{-- Side Column: Operational --}}
        <div class="space-y-6">
            {{-- Outstanding Invoices Table --}}
            @can('create-invoice')
            <x-ui.card>
                <div class="flex justify-between items-center mb-4">
                    <h3 class="font-semibold text-gray-900 dark:text-white">{{ __('Invoice Outstanding') }}</h3>
                    <span class="text-xs font-bold text-red-600 bg-red-50 dark:bg-red-900/30 px-2 py-1 rounded" title="Rp {{ number_format($outstandingTotal, 0, ',', '.') }}">
                        {{ format_compact_idr($outstandingTotal) }}
                    </span>
                </div>
                <div class="space-y-3">
                    @forelse($outstandingInvoices as $invoice)
                        <div class="flex justify-between items-center text-sm p-2 hover:bg-primary-50/60 dark:hover:bg-gray-700/50 rounded-xl cursor-pointer"
                            onclick="window.location='{{ route('finance.invoices.show', $invoice) }}'">
                            <div>
                                <div class="font-medium text-gray-800 dark:text-gray-200">{{ $invoice->invoice_number }}
                            </div>
                            <div class="text-xs text-gray-500">{{ $invoice->due_date->format('d M') }} •
                                {{ $invoice->vendor_name }}</div>
                            </div>
                            <div class="text-right">
                                <div class="font-medium {{ $invoice->isOverdue() ? 'text-red-600' : 'text-gray-700 dark:text-gray-300' }}" title="Rp {{ number_format($invoice->total_amount - $invoice->paid_amount, 0, ',', '.') }}">
                                    {{ format_compact_idr($invoice->total_amount - $invoice->paid_amount) }}
                                </div>
                                @if($invoice->isOverdue()) <span class="text-[10px] text-red-500">{{ __('OVERDUE') }}</span> @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500 text-center py-2">{{ __('Semua aman!') }}</p>
                    @endforelse
                </div>
            </x-ui.card>
            @endcan

            {{-- Pending PO --}}
            @can('create-po')
            <x-ui.card>
                <div class="flex justify-between items-center mb-4">
                    <h3 class="font-semibold text-gray-900 dark:text-white">{{ __('Pending Invoice (PO)') }}</h3>
                    <span class="text-xs font-bold text-primary-700 bg-primary-50 border border-primary-200 dark:bg-primary-900/30 dark:text-primary-300 dark:border-primary-800 px-2 py-1 rounded" title="Rp {{ number_format($pendingPOTotal, 0, ',', '.') }}">
                        {{ format_compact_idr($pendingPOTotal) }}
                    </span>
                </div>
                <div class="space-y-3">
                    @forelse($pendingPO as $po)
                        <div class="flex justify-between items-center text-sm p-2 hover:bg-primary-50/60 dark:hover:bg-gray-700/50 rounded-xl cursor-pointer"
                            onclick="window.location='{{ route('finance.po.show', $po) }}'">
                            <div>
                                <div class="font-medium text-gray-800 dark:text-gray-200">{{ $po->po_number }}</div>
                                <div class="text-xs text-gray-500">{{ $po->created_at->format('d M') }} •
                                    {{ $po->vendor_name }}</div>
                            </div>
                            <div class="text-right">
                                <div class="font-medium text-gray-700 dark:text-gray-300" title="Rp {{ number_format($po->total_amount, 0, ',', '.') }}">
                                    {{ format_compact_idr($po->total_amount) }}
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500 text-center py-2">{{ __('Tidak ada PO pending.') }}</p>
                    @endforelse
                </div>
            </x-ui.card>
            @endcan

            {{-- Pending Non-PO Budget Commitments --}}
            @if(isset($pendingBudgetDisbursements) && $pendingBudgetDisbursements->isNotEmpty())
            <x-ui.card>
                <div class="flex justify-between items-center mb-4">
                    <h3 class="font-semibold text-gray-900 dark:text-white">{{ __('Realisasi Dana Non-PO') }}</h3>
                    <span class="text-xs font-bold text-primary-700 bg-primary-50 dark:bg-primary-900/30 dark:text-primary-300 px-2 py-1 rounded">
                        {{ $pendingBudgetDisbursements->count() }} {{ __('Dokumen') }}
                    </span>
                </div>
                <div class="space-y-3">
                    @foreach($pendingBudgetDisbursements as $bDoc)
                        <div class="flex justify-between items-center text-sm p-2 hover:bg-primary-50/60 dark:hover:bg-gray-700/50 rounded-xl cursor-pointer"
                            onclick="window.location='{{ route('documents.show', $bDoc) }}'">
                            <div class="min-w-0 pr-2">
                                <div class="font-medium text-gray-800 dark:text-gray-200 truncate">{{ $bDoc->document_number }}</div>
                                <div class="text-xs text-gray-500 truncate">{{ $bDoc->title }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-medium text-gray-700 dark:text-gray-300">{{ format_compact_idr($bDoc->approved_budget) }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
            @endif

            {{-- Distribution Stats --}}
            <x-ui.card>
                <h3 class="font-semibold text-gray-900 dark:text-white mb-2">{{ __('Distribusi per Divisi') }}</h3>
                <div class="h-40 flex justify-center">
                    <canvas id="distributionChart"></canvas>
                </div>
            </x-ui.card>
        </div>
    </div>

    {{-- SECTION 3: Employee Loans --}}
    @if(feature_active('module_loan'))
    <section class="mb-8">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Pinjaman Karyawan') }}</h2>
        </div>

        <x-ui.card>
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4 divide-x divide-gray-100 dark:divide-gray-700">
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Total Outstanding') }}</p>
                    <p class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white" title="Rp {{ number_format($loanStats['total_outstanding'], 0, ',', '.') }}">{{ format_compact_idr($loanStats['total_outstanding']) }}</p>
                </div>
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Aktif') }}</p>
                    <p class="text-xl font-bold text-blue-600">{{ $loanStats['active'] }} <span
                            class="text-xs text-gray-400 font-normal">{{ __('Karyawan') }}</span></p>
                </div>
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Menunggu Cair') }}</p>
                    <p class="text-xl font-bold text-yellow-600">{{ $loanStats['pending_disbursement'] }} <span
                            class="text-xs text-gray-400 font-normal">{{ __('Request') }}</span></p>
                </div>
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Total Cair') }}</p>
                    <p class="text-xl font-bold text-green-600" title="Rp {{ number_format($loanStats['total_disbursed'], 0, ',', '.') }}">{{ format_compact_idr($loanStats['total_disbursed']) }}</p>
                </div>
                <div class="px-4 flex items-center justify-end">
                    <x-ui.button href="{{ route('finance.loans.index') }}" size="sm" variant="primary">{{ __('Detail Loans') }}</x-ui.button>
                </div>
            </div>
        </x-ui.card>
    </section>
    @endif

    {{-- SECTION 4: Ringkasan Kas BPD HRD (Read-Only Monitoring) --}}
    @if(!empty($bpdOverview))
    <section class="mb-8">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Ringkasan Operasional BPD (HRD) —') }} {{ $bpdOverview['year'] }}</h2>
            @can('view-bpd-report')
                <x-ui.button href="{{ route('reports.bpd.index') }}" size="xs" variant="secondary">{{ __('Buka Laporan BPD') }}</x-ui.button>
            @endcan
        </div>
        <x-ui.card>
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4 divide-x divide-gray-100 dark:divide-gray-700">
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Total Top-Up BPD') }}</p>
                    <p class="text-xl font-semibold tracking-tight text-gray-900 dark:text-white" title="Rp {{ number_format($bpdOverview['total_topup'], 0, ',', '.') }}">{{ format_compact_idr($bpdOverview['total_topup']) }}</p>
                </div>
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Realisasi Keluar') }}</p>
                    <p class="text-xl font-bold text-primary-600 dark:text-primary-400" title="Rp {{ number_format($bpdOverview['total_expense'], 0, ',', '.') }}">{{ format_compact_idr($bpdOverview['total_expense']) }}</p>
                </div>
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Sisa Saldo BPD') }}</p>
                    <p class="text-xl font-bold {{ $bpdOverview['closing_balance'] < 0 ? 'text-red-600' : 'text-gray-900 dark:text-white' }}" title="Rp {{ number_format($bpdOverview['closing_balance'], 0, ',', '.') }}">{{ format_compact_idr($bpdOverview['closing_balance']) }}</p>
                </div>
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Top-Up Tertaut Budget') }}</p>
                    <p class="text-xl font-bold text-green-600" title="Rp {{ number_format($bpdOverview['synced_topups_total'], 0, ',', '.') }}">{{ format_compact_idr($bpdOverview['synced_topups_total']) }}</p>
                </div>
                <div class="px-4">
                    <p class="text-xs text-gray-500">{{ __('Pengajuan BPD Siap Catat') }}</p>
                    <p class="text-xl font-bold text-gray-700 dark:text-gray-200">{{ $bpdOverview['pending_docs_count'] }} <span class="text-xs font-normal text-gray-400">{{ __('Dokumen') }}</span></p>
                </div>
            </div>

            @if(!empty($bpdOverview['unlinked_topups_count']) && $bpdOverview['unlinked_topups_count'] > 0)
                <div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-700 dark:text-gray-200">
                                {{ __('Top-Up BPD Belum Tertaut Budget') }} ({{ $bpdOverview['unlinked_topups_count'] }})
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ __('Total belum tertaut') }}: Rp {{ number_format($bpdOverview['unlinked_topups_total'] ?? 0, 0, ',', '.') }}
                            </p>
                        </div>
                    </div>

                    <div class="space-y-2">
                        @foreach($bpdOverview['unlinked_topups'] as $topup)
                            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-3 py-2.5">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ $topup->description }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ $topup->topup_date?->format('d M Y') ?? ($topup->period?->period_label ?? '-') }}
                                        &middot; Rp {{ number_format((float) $topup->amount, 0, ',', '.') }}
                                    </p>
                                </div>

                                @can('manage-budget')
                                    @if(($availableBudgets ?? collect())->isNotEmpty())
                                        <form method="POST" action="{{ route('finance.bpd-topups.link-budget', $topup) }}" class="flex flex-wrap items-center gap-2 shrink-0">
                                            @csrf
                                            @method('PATCH')
                                            <select name="budget_id" required
                                                    class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-2.5 py-1.5 text-xs text-gray-800 dark:text-gray-100 focus:border-primary-500 focus:ring-primary-500">
                                                <option value="">{{ __('Pilih Budget...') }}</option>
                                                @foreach($availableBudgets as $budgetOption)
                                                    <option value="{{ $budgetOption->id }}">
                                                        {{ $budgetOption->code }} - {{ $budgetOption->name }} ({{ $budgetOption->department ?? '-' }})
                                                    </option>
                                                @endforeach
                                            </select>
                                            <button type="submit"
                                                    class="inline-flex items-center px-3 py-1.5 rounded-lg bg-primary-600 hover:bg-primary-700 text-white text-xs font-medium transition">
                                                {{ __('Tautkan') }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('Belum ada budget aktif untuk tahun ini.') }}</span>
                                    @endif
                                @endcan
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!empty($bpdOverview['linked_topups']) && $bpdOverview['linked_topups']->isNotEmpty())
                <div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700">
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">
                        {{ __('Top-Up BPD Tertaut Budget') }}
                    </p>
                    <div class="space-y-1.5">
                        @foreach($bpdOverview['linked_topups'] as $linkedTopup)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-2 text-xs">
                                <div class="min-w-0">
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $linkedTopup->description }}</span>
                                    <span class="text-gray-500 dark:text-gray-400">
                                        &middot; {{ $linkedTopup->budget?->code ?? '-' }}
                                        &middot; Rp {{ number_format((float) $linkedTopup->synced_budget_amount, 0, ',', '.') }}
                                    </span>
                                </div>
                                @can('manage-budget')
                                    <form method="POST" action="{{ route('finance.bpd-topups.link-budget', $linkedTopup) }}" class="shrink-0">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="budget_id" value="">
                                        <button type="submit"
                                                class="text-xs font-medium text-gray-600 hover:text-primary-700 dark:text-gray-300 dark:hover:text-primary-400 underline">
                                            {{ __('Lepas Tautan') }}
                                        </button>
                                    </form>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </x-ui.card>
    </section>
    @endif

    {{-- Scripts --}}
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC" crossorigin="anonymous"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const formatRupiahCompact = (val) => {
                if (!val) return 'Rp 0';
                const abs = Math.abs(val);
                const compact = (num) => parseFloat(num.toFixed(1)).toString().replace('.', ',');
                if (abs >= 1000000000) return 'Rp ' + compact(val / 1000000000) + ' M';
                if (abs >= 1000000) return 'Rp ' + compact(val / 1000000) + ' Jt';
                if (abs >= 1000) return 'Rp ' + Math.round(val / 1000) + ' Rb';
                return 'Rp ' + new Intl.NumberFormat('id-ID').format(val);
            };
            const formatRupiahExact = (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(val || 0);

            // Chart Configs
            const chartOptions = {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const prefix = ctx.dataset.label ? ctx.dataset.label + ': ' : '';
                                return prefix + formatRupiahExact(ctx.raw);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { display: true, color: 'rgba(0,0,0,0.03)', drawBorder: false },
                        ticks: {
                            callback: function (val) { return formatRupiahCompact(val); },
                            color: '#9ca3af',
                            font: { size: 10 }
                        }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { color: '#9ca3af', font: { size: 10 } }
                    }
                },
                interaction: { intersect: false, mode: 'index' }
            };

            // Budget vs Actual (flat maroon & neutral palette)
            const budgetCtx = document.getElementById('budgetChart');
            if (budgetCtx) {
                new Chart(budgetCtx, {
                    type: 'bar',
                    data: {
                        labels: @json($budgetChartData['labels']),
                        datasets: [
                            { label: @json(__('Total Budget')), data: @json($budgetChartData['budget']), backgroundColor: 'rgba(156, 163, 175, 0.35)', hoverBackgroundColor: 'rgba(156, 163, 175, 0.5)', borderRadius: 4, barPercentage: 0.6 },
                            { label: @json(__('Terpakai')), data: @json($budgetChartData['used']), backgroundColor: '#991b1b', borderRadius: 4, barPercentage: 0.6 }
                        ]
                    },
                    options: chartOptions
                });
            }

            // Cash Flow (flat maroon, no gradient)
            const cashFlowCtx = document.getElementById('cashFlowChart');
            if (cashFlowCtx) {
                new Chart(cashFlowCtx, {
                    type: 'line',
                    data: {
                        labels: @json($cashFlowData['labels']),
                        datasets: [
                            {
                                label: @json(__('Total Pembayaran')),
                                data: @json($cashFlowData['used']),
                                borderColor: '#991b1b',
                                backgroundColor: 'rgba(153, 27, 27, 0.08)',
                                fill: true,
                                tension: 0.3,
                                pointRadius: 2,
                                borderWidth: 2
                            }
                        ]
                    },
                    options: chartOptions
                });
            }

            // Distribution (flat maroon & neutral grays)
            const distCtx = document.getElementById('distributionChart');
            if (distCtx) {
                new Chart(distCtx, {
                    type: 'doughnut',
                    data: {
                        labels: @json($distributionData['labels']),
                        datasets: [{
                            data: @json($distributionData['values']),
                            backgroundColor: ['#7f1d1d', '#991b1b', '#b91c1c', '#374151', '#6b7280', '#9ca3af', '#d1d5db'],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '70%',
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function (ctx) {
                                        return (ctx.label ? ctx.label + ': ' : '') + formatRupiahExact(ctx.raw);
                                    }
                                }
                            }
                        }
                    }
                });
            }
        });
    </script>
</x-app-layout>