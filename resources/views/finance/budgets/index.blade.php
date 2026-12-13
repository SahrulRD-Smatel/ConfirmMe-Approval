<x-app-layout>
    <x-slot name="title">{{ __('Kelola Anggaran') }}</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Kelola Anggaran') }}</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Manajemen budget departemen') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form action="{{ route('finance.budgets.reconcile') }}" method="POST"
                    data-confirm-message="{{ __('Hitung ulang saldo Komitmen dan Terpakai seluruh budget berdasarkan transaksi PO, Invoice, Non-PO, dan Top-Up BPD?') }}"
                    onsubmit="confirmAction(event, this.dataset.confirmMessage, { plainText: true })">
                    @csrf
                    <x-ui.button type="submit" variant="secondary" icon="arrow-path" size="sm">
                        {{ __('Rekonsiliasi Saldo') }}
                    </x-ui.button>
                </form>
                <x-ui.button href="{{ route('finance.budgets.create') }}" icon="plus" size="sm">{{ __('Tambah Budget') }}</x-ui.button>
            </div>
        </div>
    </x-slot>

    <!-- Summary Cards (Flat Default Material, compact IDR with exact amount subtitle) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Total Budget') }}</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white" title="Rp {{ number_format($totalBudget, 0, ',', '.') }}">
                        {{ format_compact_idr($totalBudget) }}
                    </p>
                </div>
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-600 dark:bg-primary-900/30 dark:text-primary-400">
                    <x-icon name="banknotes" class="h-5 w-5" />
                </div>
            </div>
            <p class="mt-2.5 text-xs text-gray-500 dark:text-gray-400">Rp {{ number_format($totalBudget, 0, ',', '.') }}</p>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Komitmen (PO / Non-PO)') }}</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white" title="Rp {{ number_format($committedBudget, 0, ',', '.') }}">
                        {{ format_compact_idr($committedBudget) }}
                    </p>
                </div>
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                    <x-icon name="lock-closed" class="h-5 w-5" />
                </div>
            </div>
            <p class="mt-2.5 text-xs text-gray-500 dark:text-gray-400">Rp {{ number_format($committedBudget, 0, ',', '.') }}</p>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Terpakai (Aktual)') }}</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white" title="Rp {{ number_format($usedBudget, 0, ',', '.') }}">
                        {{ format_compact_idr($usedBudget) }}
                    </p>
                </div>
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                    <x-icon name="arrow-trending-down" class="h-5 w-5" />
                </div>
            </div>
            <p class="mt-2.5 text-xs text-gray-500 dark:text-gray-400">Rp {{ number_format($usedBudget, 0, ',', '.') }}</p>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Tersedia') }}</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white" title="Rp {{ number_format($availableBudget, 0, ',', '.') }}">
                        {{ format_compact_idr($availableBudget) }}
                    </p>
                </div>
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                    <x-icon name="arrow-trending-up" class="h-5 w-5" />
                </div>
            </div>
            <p class="mt-2.5 text-xs text-gray-500 dark:text-gray-400">Rp {{ number_format($availableBudget, 0, ',', '.') }}</p>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-800">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Budget Aktif') }}</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $activeBudgets }}</p>
                </div>
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                    <x-icon name="check-circle" class="h-5 w-5" />
                </div>
            </div>
            <p class="mt-2.5 text-xs text-gray-500 dark:text-gray-400">{{ __('Unit / Departemen') }}</p>
        </div>
    </div>

    <!-- Budgets Table -->
    <x-ui.card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-[920px] w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-800">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Nama Budget') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Departemen') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Total') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Komitmen') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Terpakai') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Tersedia') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Progress') }}</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('Aksi') }}</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($budgets as $budget)
                        <tr class="hover:bg-primary-50/50 dark:hover:bg-gray-800/80">
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900 dark:text-white">{{ $budget->name }}</div>
                                <div class="text-xs text-gray-500">{{ $budget->code }} | {{ $budget->fiscal_year }}</div>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-700 dark:text-gray-300">{{ $budget->department }}</td>
                            <td class="px-6 py-4 text-right text-sm text-gray-900 dark:text-white font-medium whitespace-nowrap">
                                Rp {{ number_format($budget->total_amount, 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 text-right text-sm text-gray-600 dark:text-gray-300 whitespace-nowrap">
                                Rp {{ number_format($budget->committed_budget ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 text-right text-sm text-gray-700 dark:text-gray-300 whitespace-nowrap">
                                Rp {{ number_format($budget->used_amount ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 text-right text-sm font-semibold whitespace-nowrap {{ $budget->available_amount < 0 ? 'text-danger-600' : 'text-gray-900 dark:text-white' }}">
                                Rp {{ number_format($budget->available_amount, 0, ',', '.') }}
                            </td>
                            <td class="px-6 py-4 min-w-[120px]">
                                @php
                                    $effectivePct = $budget->total_amount > 0
                                        ? round((($budget->used_amount + $budget->committed_budget) / $budget->total_amount) * 100, 1)
                                        : 0;
                                @endphp
                                <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                    <div class="h-2 rounded-full {{ $effectivePct > 90 ? 'bg-danger-600' : ($effectivePct > 70 ? 'bg-primary-600' : 'bg-success-600') }}"
                                        style="width: {{ min($effectivePct, 100) }}%"></div>
                                </div>
                                <span class="text-xs text-gray-500">{{ number_format($budget->usage_percentage, 1) }}% {{ __('terpakai') }}</span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    <a href="{{ route('finance.budgets.edit', $budget) }}"
                                        class="text-primary-600 hover:text-primary-800" title="{{ __('Edit Budget') }}">
                                        <x-icon name="pencil" class="w-5 h-5" />
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-gray-500">{{ __('Belum ada budget') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($budgets->hasPages())
            <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700">{{ $budgets->links() }}</div>
        @endif
    </x-ui.card>
</x-app-layout>
