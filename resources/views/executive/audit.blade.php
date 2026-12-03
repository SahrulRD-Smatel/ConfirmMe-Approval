<x-app-layout>
    <x-slot name="title">{{ __('Audit & History - Executive') }}</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                    {{ __('Audit & History') }}
                </h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Riwayat keputusan strategis perusahaan') }}
                </p>
            </div>
        </div>
    </x-slot>

    {{-- Filters --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-soft border border-gray-200/80 dark:border-gray-700/80 p-4 mb-6">
        <form method="GET" class="flex flex-wrap items-end gap-4">
            <div class="flex-1 min-w-[120px]">
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Tipe') }}</label>
                <select name="type" class="w-full text-sm border-gray-300 dark:border-gray-600 dark:bg-gray-700 rounded-xl">
                    <option value="">{{ __('Semua Tipe') }}</option>
                    <option value="only" {{ request('type') == 'only' ? 'selected' : '' }}>{{ __('Dokumen Umum') }}</option>
                    <option value="po" {{ request('type') == 'po' ? 'selected' : '' }}>PO</option>
                    <option value="po_internal" {{ request('type') == 'po_internal' ? 'selected' : '' }}>PO Internal</option>
                    <option value="invoice" {{ request('type') == 'invoice' ? 'selected' : '' }}>Invoice</option>
                    <option value="loan" {{ request('type') == 'loan' ? 'selected' : '' }}>Loan</option>
                </select>
            </div>
            <div class="flex-1 min-w-[120px]">
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Dari Tanggal') }}</label>
                <input type="date" name="from" value="{{ request('from') }}" class="w-full text-sm border-gray-300 dark:border-gray-600 dark:bg-gray-700 rounded-xl">
            </div>
            <div class="flex-1 min-w-[120px]">
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Sampai Tanggal') }}</label>
                <input type="date" name="to" value="{{ request('to') }}" class="w-full text-sm border-gray-300 dark:border-gray-600 dark:bg-gray-700 rounded-xl">
            </div>
            <div class="flex items-center gap-2">
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="high_value" value="1" {{ request('high_value') ? 'checked' : '' }} class="rounded border-gray-300 dark:border-gray-600 text-primary-600 focus:ring-primary-500">
                    {{ __('High Value (≥Rp 100jt)') }}
                </label>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="px-4 py-2 bg-primary-700 hover:bg-primary-800 text-white text-sm font-medium rounded-xl">
                    {{ __('Filter') }}
                </button>
                <a href="{{ route('executive.audit') }}" class="px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 text-sm font-medium rounded-xl">
                    {{ __('Reset') }}
                </a>
            </div>
        </form>
    </div>

    {{-- Audit Log Table --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-soft border border-gray-200/80 dark:border-gray-700/80">
        @if($logs->isEmpty())
            <div class="px-6 py-16 text-center">
                <svg class="w-16 h-16 text-gray-300 dark:text-gray-600 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <p class="text-lg font-medium text-gray-900 dark:text-white">{{ __('Tidak ada data') }}</p>
                <p class="text-gray-500 dark:text-gray-400">{{ __('Sesuaikan filter untuk melihat data') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200/80 dark:divide-gray-700/80">
                    <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Tanggal') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Dokumen') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Tipe') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Nilai') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Aksi') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Oleh') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200/80 dark:divide-gray-700/80">
                        @foreach($logs as $log)
                            <tr class="hover:bg-primary-50/60 dark:hover:bg-gray-700/50">
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                    {{ $log->created_at->format('d M Y') }}<br>
                                    <span class="text-xs">{{ $log->created_at->format('H:i') }}</span>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm font-medium text-gray-900 dark:text-white">{{ $log->document->title ?? '-' }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $log->document->document_number ?? '-' }}</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @php
                                        $isPoInternal = ($log->document->approval_type ?? '') === 'po' && ($log->document->po_category ?? '') === 'internal';
                                        $effectiveType = $isPoInternal ? 'po_internal' : ($log->document->approval_type ?? '');
                                        $typeColors = [
                                            'po' => 'bg-blue-100 text-blue-800',
                                            'po_internal' => 'bg-primary-100 text-primary-800',
                                            'invoice' => 'bg-green-100 text-green-800',
                                            'loan' => 'bg-gray-200 text-gray-800',
                                        ];
                                    @endphp
                                    <span class="px-2 py-1 text-xs font-medium rounded-full {{ $typeColors[$effectiveType] ?? 'bg-gray-100 text-gray-800' }}">
                                        {{ $isPoInternal ? 'PO INTERNAL' : strtoupper($log->document->approval_type ?? '-') }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm font-medium text-gray-900 dark:text-white whitespace-nowrap">
                                    @if($log->document && $log->document->approval_type === 'loan' && isset($log->document->metadata['loan_amount']))
                                        Rp {{ number_format($log->document->metadata['loan_amount'], 0, ',', '.') }}
                                    @else
                                        Rp {{ number_format($log->document->approved_budget ?? $log->document->estimated_budget ?? 0, 0, ',', '.') }}
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @if($log->action === 'approved')
                                        <span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                            </svg>
                                            {{ __('Approved') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium rounded-full bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                            {{ __('Rejected') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-900 dark:text-white whitespace-nowrap">
                                    {{ $log->user->name ?? 'System' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            
            {{-- Pagination --}}
            <div class="px-6 py-4 border-t border-gray-200/80 dark:border-gray-700/80">
                {{ $logs->withQueryString()->links() }}
            </div>
        @endif
    </div>
</x-app-layout>
