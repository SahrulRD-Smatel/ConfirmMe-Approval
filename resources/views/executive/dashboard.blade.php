<x-app-layout>
    <x-slot name="title">{{ __('Executive Dashboard') }}</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                    {{ __('Executive Overview') }}
                </h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Ringkasan strategis perusahaan dan dokumen menunggu persetujuan Anda.') }}
                </p>
            </div>
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-3">
                @can('view-reports')
                <div class="flex items-center gap-2">
                    <a href="{{ route('reports.index') }}" class="inline-flex items-center px-4 py-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 hover:text-primary-600 dark:hover:text-primary-400 transition-colors shadow-sm">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                        </svg>
                        {{ __('Laporan & Statistik') }}
                    </a>
                </div>
                @endcan
                <span class="inline-flex items-center px-3 py-2 rounded-xl text-sm font-semibold bg-primary-50 text-primary-700 dark:bg-primary-950/40 dark:text-primary-300 shadow-sm border border-primary-200 dark:border-primary-800">
                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    {{ auth()->user()->position ?? (auth()->user()->getRoleNames()->first() ? role_label(auth()->user()->getRoleNames()->first()) : __('Eksekutif')) }}
                </span>
            </div>
        </div>
    </x-slot>

    {{-- Financial Overview (Pastel Cards) --}}
    <div class="mb-8 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
        {{-- Total Pengeluaran --}}
        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="flex justify-between items-start mb-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{{ __('Total Pengeluaran (Tahun Ini)') }}</p>
                    <h3 class="text-3xl font-bold text-gray-900 dark:text-white mb-1 truncate" title="Rp {{ number_format($financeStats['total']['value'], 0, ',', '.') }}">
                        Rp {{ number_format($financeStats['total']['value'], 0, ',', '.') }}
                    </h3>
                </div>
                <div class="p-2.5 bg-primary-50 dark:bg-primary-950/50 rounded-xl text-primary-600 dark:text-primary-400 shrink-0">
                    <x-icon name="banknotes" class="w-5 h-5" />
                </div>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="inline-flex items-center px-2 py-0.5 rounded {{ $financeStats['total']['growth'] >= 0 ? 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400' }} text-[10px] font-semibold">
                    {{ $financeStats['total']['growth'] >= 0 ? '+' : '-' }}{{ abs($financeStats['total']['growth']) }}%
                </span>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('vs bulan lalu') }}</span>
            </div>
        </div>

        {{-- Total PO --}}
        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="flex justify-between items-start mb-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{{ __('Total PO Disetujui') }}</p>
                    <h3 class="text-3xl font-bold text-gray-900 dark:text-white mb-1 truncate" title="Rp {{ number_format($financeStats['po']['value'], 0, ',', '.') }}">
                        Rp {{ number_format($financeStats['po']['value'], 0, ',', '.') }}
                    </h3>
                </div>
                <div class="p-2.5 bg-green-50 dark:bg-green-950/50 rounded-xl text-green-600 dark:text-green-400 shrink-0">
                    <x-icon name="document-duplicate" class="w-5 h-5" />
                </div>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="inline-flex items-center px-2 py-0.5 rounded {{ $financeStats['po']['growth'] >= 0 ? 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400' }} text-[10px] font-semibold">
                    {{ $financeStats['po']['growth'] >= 0 ? '+' : '-' }}{{ abs($financeStats['po']['growth']) }}%
                </span>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('vs bulan lalu') }}</span>
            </div>
        </div>

        {{-- Total Invoice --}}
        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="flex justify-between items-start mb-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{{ __('Total Invoice Dibayar') }}</p>
                    <h3 class="text-3xl font-bold text-gray-900 dark:text-white mb-1 truncate" title="Rp {{ number_format($financeStats['invoice']['value'], 0, ',', '.') }}">
                        Rp {{ number_format($financeStats['invoice']['value'], 0, ',', '.') }}
                    </h3>
                </div>
                <div class="p-2.5 bg-blue-50 dark:bg-blue-950/50 rounded-xl text-blue-600 dark:text-blue-400 shrink-0">
                    <x-icon name="receipt-percent" class="w-5 h-5" />
                </div>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="inline-flex items-center px-2 py-0.5 rounded {{ $financeStats['invoice']['growth'] >= 0 ? 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400' }} text-[10px] font-semibold">
                    {{ $financeStats['invoice']['growth'] >= 0 ? '+' : '-' }}{{ abs($financeStats['invoice']['growth']) }}%
                </span>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('vs bulan lalu') }}</span>
            </div>
        </div>

        {{-- Total Pinjaman --}}
        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="flex justify-between items-start mb-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">{{ __('Total Pinjaman Aktif') }}</p>
                    <h3 class="text-3xl font-bold text-gray-900 dark:text-white mb-1 truncate" title="Rp {{ number_format($financeStats['loan']['value'], 0, ',', '.') }}">
                        Rp {{ number_format($financeStats['loan']['value'], 0, ',', '.') }}
                    </h3>
                </div>
                <div class="p-2.5 bg-gray-100 dark:bg-gray-700 rounded-xl text-gray-700 dark:text-gray-300 shrink-0">
                    <x-icon name="currency-dollar" class="w-5 h-5" />
                </div>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="inline-flex items-center px-2 py-0.5 rounded {{ $financeStats['loan']['growth'] >= 0 ? 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400' }} text-[10px] font-semibold">
                    {{ $financeStats['loan']['growth'] >= 0 ? '+' : '-' }}{{ abs($financeStats['loan']['growth']) }}%
                </span>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('vs bulan lalu') }}</span>
            </div>
        </div>
    </div>

    {{-- Charts Row --}}
    <div class="mb-8 grid grid-cols-1 gap-5 lg:grid-cols-2">
        {{-- Monthly Spending Chart --}}
        <x-ui.card>
            <h3 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Pengeluaran 6 Bulan Terakhir') }}</h3>
            <div class="h-64" id="monthlyChart">
                @if($monthlySpending->isEmpty() || $monthlySpending->sum('total') <= 0)
                    <div class="flex flex-col items-center justify-center h-full text-gray-400">
                        <div class="w-12 h-12 rounded-full bg-gray-50 flex items-center justify-center mb-3">
                            <x-icon name="chart-bar" class="w-6 h-6 text-gray-300" />
                        </div>
                        <p class="text-sm font-medium">{{ __('Belum ada data pengeluaran') }}</p>
                    </div>
                @else
                    <canvas id="spendingChart"></canvas>
                @endif
            </div>
        </x-ui.card>

        {{-- Division Distribution --}}
        <x-ui.card>
            <h3 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Distribusi per Divisi') }}</h3>
            <div class="h-64" id="divisionChart">
                @if($divisionData->isEmpty())
                    <div class="flex flex-col items-center justify-center h-full text-gray-400">
                        <div class="w-12 h-12 rounded-full bg-gray-50 flex items-center justify-center mb-3">
                            <x-icon name="chart-pie" class="w-6 h-6 text-gray-300" />
                        </div>
                        <p class="text-sm font-medium">{{ __('Belum ada data divisi') }}</p>
                    </div>
                @else
                    <canvas id="divChart"></canvas>
                @endif
            </div>
        </x-ui.card>
    </div>

    {{-- Action Items & Table --}}
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        
        {{-- Action Summary --}}
        <div class="lg:col-span-1 flex flex-col gap-4">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">{{ __('Tindakan Diperlukan') }}</h3>
            
            <div class="bg-white dark:bg-gray-800 border-l-4 border-primary-500 rounded-r-xl shadow-sm p-4 hover:shadow-md transition-shadow cursor-pointer" onclick="window.location='{{ route('executive.approvals') }}'">
                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">{{ __('Menunggu Approval') }}</p>
                <div class="flex items-end gap-2">
                    <p class="text-3xl font-black text-gray-900 dark:text-white">{{ $stats['pending_count'] ?? 0 }}</p>
                    <p class="text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">{{ __('dokumen') }}</p>
                </div>
                <p class="text-sm font-semibold text-primary-600 dark:text-primary-400 mt-2">Rp {{ number_format($stats['pending_total_value'] ?? 0, 0, ',', '.') }}</p>
            </div>

            <div class="bg-white dark:bg-gray-800 border-l-4 border-red-600 rounded-r-xl shadow-sm p-4 border border-gray-200 dark:border-gray-700">
                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">{{ __('Urgent / Overdue (>7 Hari)') }}</p>
                <div class="flex items-center gap-4 mt-1">
                    <a href="{{ route('executive.approvals', ['priority' => 'urgent']) }}" class="flex items-center gap-1.5 text-red-600 dark:text-red-400 hover:underline" title="{{ __('Lihat dokumen Urgent') }}">
                        <x-icon name="x-circle" class="w-5 h-5" />
                        <span class="text-xl font-bold">{{ $stats['urgent_count'] ?? 0 }}</span>
                        <span class="text-xs font-medium">{{ __('Urgent') }}</span>
                    </a>
                    <a href="{{ route('executive.approvals', ['overdue' => 1]) }}" class="flex items-center gap-1.5 text-primary-700 dark:text-primary-400 border-l border-gray-200 dark:border-gray-700 pl-4 hover:underline" title="{{ __('Lihat dokumen Overdue (>7 hari)') }}">
                        <x-icon name="clock" class="w-5 h-5" />
                        <span class="text-xl font-bold">{{ $stats['overdue_count'] ?? 0 }}</span>
                        <span class="text-xs font-medium">{{ __('Overdue') }}</span>
                    </a>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">{{ __('Klik angka untuk menyaring antrean Urgent atau Overdue (>7 hari)') }}</p>
            </div>
            
            <div class="mt-auto pt-4">
                <a href="{{ route('executive.approvals') }}" class="w-full inline-flex justify-center items-center px-4 py-2 bg-primary-600 text-white rounded-xl text-sm font-semibold hover:bg-primary-700 transition-colors shadow-sm">
                    {{ __('Buka Antrean Approval') }} →
                </a>
            </div>
        </div>

        {{-- Pending Approvals Table --}}
        <div class="lg:col-span-3">
            <x-ui.card :padding="false">
                <div class="px-6 py-4 border-b border-gray-200/80 dark:border-gray-700/80 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Dokumen Menunggu Persetujuan Anda') }}</h3>
                    <a href="{{ route('executive.approvals') }}" class="text-sm font-medium text-primary-600 hover:text-primary-800 dark:text-primary-400">
                        {{ __('Lihat Semua') }} →
                    </a>
                </div>
        
        @if($pendingApprovals->isEmpty())
            <div class="px-6 py-12 text-center">
                <svg class="w-12 h-12 text-gray-300 dark:text-gray-600 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="text-gray-500 dark:text-gray-400">{{ __('Tidak ada dokumen yang menunggu persetujuan Anda') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-[900px] w-full divide-y divide-gray-200/80 dark:divide-gray-700/80">
                    <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Dokumen') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Tipe') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Divisi') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Nominal') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Priority') }}</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('Aksi') }}</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200/80 dark:divide-gray-700/80">
                        @foreach($pendingApprovals->take(5) as $document)
                            <tr class="hover:bg-primary-50/60 dark:hover:bg-gray-700/50">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <span class="text-sm font-medium text-gray-900 dark:text-white">{{ $document->title }}</span>
                                            @if($document->is_executive_overdue ?? false)
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300">{{ __('Overdue >7h') }}</span>
                                            @endif
                                        </div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $document->document_number }}</div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @php
                                        $isPoInternal = $document->approval_type === 'po' && $document->po_category === 'internal';
                                        $effectiveType = $isPoInternal ? 'po_internal' : $document->approval_type;
                                        $typeColors = [
                                            'po' => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
                                            'po_internal' => 'bg-primary-100 text-primary-800 dark:bg-primary-900/40 dark:text-primary-300',
                                            'invoice' => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
                                            'loan' => 'bg-gray-200 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
                                            'only' => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
                                            'bulk' => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
                                        ];
                                        $typeLabels = ['po' => 'PO', 'po_internal' => 'PO Internal', 'invoice' => 'Invoice', 'loan' => __('Pinjaman'), 'only' => __('Umum'), 'bulk' => 'Bulk'];
                                    @endphp
                                    <span class="px-2 py-1 text-xs font-medium rounded-full {{ $typeColors[$effectiveType] ?? 'bg-gray-100 text-gray-800' }}">
                                        {{ $typeLabels[$effectiveType] ?? ucfirst($document->approval_type) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                    {{ $document->department ?? '-' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                    @php
                                        $financeApprovalDash = $document->approvals
                                            ->where('approver_role', 'finance')
                                            ->where('status', 'approved')
                                            ->first(fn ($a) => $a->approved_amount !== null);
                                        $dashAmount = $financeApprovalDash
                                            ? (float) $financeApprovalDash->approved_amount
                                            : (($document->approval_type === 'loan' && isset($document->metadata['loan_amount']))
                                                ? (float) $document->metadata['loan_amount']
                                                : (float) ($document->estimated_budget ?? 0));
                                    @endphp
                                    Rp {{ number_format($dashAmount, 0, ',', '.') }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @php
                                        $priorityColors = [
                                            'urgent' => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
                                            'high' => 'bg-primary-100 text-primary-800 dark:bg-primary-900/40 dark:text-primary-300',
                                            'normal' => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
                                            'low' => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
                                        ];
                                    @endphp
                                    <span class="px-2 py-1 text-xs font-medium rounded-full {{ $priorityColors[$document->priority] ?? 'bg-gray-100 text-gray-800' }}">
                                        {{ ucfirst($document->priority) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <a href="{{ route('executive.approvals.show', $document) }}" class="text-primary-600 hover:text-primary-800 dark:text-primary-400">
                                        {{ __('Review') }} →
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
    @push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC" crossorigin="anonymous"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Monthly Spending Chart
            @if(!$monthlySpending->isEmpty() && $monthlySpending->sum('total') > 0)
            const spendingCtx = document.getElementById('spendingChart');
            if (spendingCtx) {
                new Chart(spendingCtx, {
                    type: 'line',
                    data: {
                        labels: {!! json_encode($monthlySpending->map(fn($m) => $m->label ?? sprintf('%02d/%04d', $m->month, $m->year))) !!},
                        datasets: [{
                            label: '{{ __('Total Pengeluaran') }}',
                            data: {!! json_encode($monthlySpending->pluck('total')) !!},
                            borderColor: 'rgb(153, 27, 27)',
                            backgroundColor: 'rgba(153, 27, 27, 0.08)',
                            tension: 0.3,
                            fill: true
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: {
                                ticks: {
                                    callback: function(value) {
                                        if (value >= 1000000000) {
                                            return 'Rp ' + (value / 1000000000).toLocaleString('id-ID', {maximumFractionDigits: 1}) + ' M';
                                        }
                                        if (value >= 1000000) {
                                            return 'Rp ' + (value / 1000000).toLocaleString('id-ID', {maximumFractionDigits: 1}) + ' Jt';
                                        }
                                        if (value >= 1000) {
                                            return 'Rp ' + (value / 1000).toLocaleString('id-ID', {maximumFractionDigits: 0}) + ' Rb';
                                        }
                                        return 'Rp ' + value.toLocaleString('id-ID');
                                    }
                                }
                            }
                        }
                    }
                });
            }
            @endif

            // Division Chart
            @if(!$divisionData->isEmpty())
            const divCtx = document.getElementById('divChart');
            if (divCtx) {
                new Chart(divCtx, {
                    type: 'doughnut',
                    data: {
                        labels: {!! json_encode($divisionData->pluck('department')) !!},
                        datasets: [{
                            data: {!! json_encode($divisionData->pluck('total')) !!},
                            backgroundColor: [
                                'rgb(153, 27, 27)',
                                'rgb(37, 99, 235)',
                                'rgb(22, 163, 74)',
                                'rgb(75, 85, 99)',
                                'rgb(185, 28, 28)',
                                'rgb(107, 114, 128)'
                            ]
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false
                    }
                });
            }
            @endif
        });
    </script>
    @endpush
</x-app-layout>
