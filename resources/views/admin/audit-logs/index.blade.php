<x-app-layout>
    <x-slot name="title">{{ __('Audit Log') }}</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Audit Log') }}</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Log aktivitas dan rincian perubahan konfigurasi sistem') }}</p>
            </div>
            <x-ui.button href="{{ route('admin.audit-logs.export', request()->only(['search', 'event', 'user_id', 'from_date', 'to_date'])) }}" variant="secondary" icon="arrow-down-tray">
                {{ __('Export PDF') }}
            </x-ui.button>
        </div>
    </x-slot>

    <!-- Filters -->
    <x-ui.card class="mb-6">
        <form action="{{ route('admin.audit-logs.index') }}" method="GET" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-12 lg:items-end">
            <div class="lg:col-span-4">
                <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Pencarian') }}</label>
                <input type="text" name="search" value="{{ request('search') }}"
                    class="block w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                    placeholder="{{ __('Cari pengguna, target, role, atau IP...') }}">
            </div>
            <div class="lg:col-span-3">
                <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Peristiwa') }}</label>
                <select name="event"
                    class="block w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    <option value="">{{ __('Semua Event') }}</option>
                    @foreach($events as $eventName)
                        <option value="{{ $eventName }}" {{ request('event') === $eventName ? 'selected' : '' }}>
                            {{ \App\Models\AuditLog::labelForEvent($eventName) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Dari Tanggal') }}</label>
                <input type="date" name="from_date" value="{{ request('from_date') }}"
                    class="block w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
            </div>
            <div class="lg:col-span-2">
                <label class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Sampai Tanggal') }}</label>
                <input type="date" name="to_date" value="{{ request('to_date') }}"
                    class="block w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
            </div>
            <div class="flex items-center gap-2 lg:col-span-1 lg:justify-end">
                <x-ui.button type="submit" variant="secondary" class="w-full lg:w-auto">{{ __('Filter') }}</x-ui.button>
            </div>
        </form>
        @if(request()->hasAny(['search', 'event', 'user_id', 'from_date', 'to_date']) && count(array_filter(request()->only(['search', 'event', 'user_id', 'from_date', 'to_date']))) > 0)
            <div class="mt-3 flex items-center justify-end">
                <a href="{{ route('admin.audit-logs.index') }}" class="text-xs font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">
                    {{ __('Reset Filter') }}
                </a>
            </div>
        @endif
    </x-ui.card>

    <!-- Logs Table -->
    <x-ui.card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-[860px] w-full divide-y divide-gray-200/80 dark:divide-gray-700/80">
                <thead class="bg-gray-50/80 dark:bg-gray-800">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Waktu') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('User') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Event') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Target / Objek') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Rincian Perubahan') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('IP Address') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Aksi') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200/80 bg-white dark:divide-gray-700/80 dark:bg-gray-900">
                    @forelse($logs as $log)
                        <tr class="hover:bg-primary-50/60 dark:hover:bg-gray-800/80">
                            <td class="whitespace-nowrap px-4 py-3.5 text-xs text-gray-500 dark:text-gray-400">
                                <div class="font-medium text-gray-700 dark:text-gray-300">{{ $log->created_at->format('d/m/Y') }}</div>
                                <div>{{ $log->created_at->format('H:i:s') }}</div>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="text-sm font-medium text-gray-900 dark:text-white">{{ $log->actor_name }}</div>
                                @if($log->user?->email)
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $log->user->email }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <x-ui.badge :status="$log->event_color">{{ $log->event_label }}</x-ui.badge>
                            </td>
                            <td class="px-4 py-3.5 text-sm font-medium text-gray-800 dark:text-gray-200">
                                {{ $log->target_summary }}
                            </td>
                            <td class="max-w-xs px-4 py-3.5 text-xs leading-5 text-gray-600 dark:text-gray-300">
                                @if(empty($log->change_items))
                                    <span class="italic text-gray-400 dark:text-gray-500">{{ $log->change_summary }}</span>
                                @else
                                    {{ $log->change_summary }}
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-xs text-gray-500 dark:text-gray-400">
                                {{ $log->ip_address ?? '-' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-right text-sm">
                                <a href="{{ route('admin.audit-logs.show', $log) }}"
                                    class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 hover:border-primary-300 hover:text-primary-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:text-primary-400">
                                    <x-icon name="eye" class="h-3.5 w-3.5" />
                                    {{ __('Detail') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400">{{ __('Tidak ada log') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())
            <div class="border-t border-gray-200/80 px-6 py-4 dark:border-gray-700/80">{{ $logs->links() }}</div>
        @endif
    </x-ui.card>
</x-app-layout>
