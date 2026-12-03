<x-app-layout>
    <x-slot name="title">{{ __('Detail Audit Log') }}</x-slot>

    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.audit-logs.index') }}" class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                    <x-icon name="arrow-left" class="h-5 w-5" />
                </a>
                <div>
                    <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                        {{ __('Detail Audit Log') }} #{{ $auditLog->id }}
                    </h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ $auditLog->created_at->format('d/m/Y H:i:s') }}
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <x-ui.badge :status="$auditLog->event_color" size="lg">{{ $auditLog->event_label }}</x-ui.badge>
                <x-ui.button href="{{ route('admin.audit-logs.index') }}" variant="secondary" icon="arrow-left">
                    {{ __('Kembali') }}
                </x-ui.button>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        <x-ui.card>
            <h2 class="mb-4 text-base font-semibold text-gray-900 dark:text-white">{{ __('Informasi Aktivitas') }}</h2>
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Pelaku') }}</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-900 dark:text-white">{{ $auditLog->actor_name }}</dd>
                    @if($auditLog->user?->email)
                        <dd class="text-xs text-gray-500 dark:text-gray-400">{{ $auditLog->user->email }}</dd>
                    @endif
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Target / Objek') }}</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-900 dark:text-white">{{ $auditLog->target_summary }}</dd>
                    @if($auditLog->auditable_type)
                        <dd class="text-xs text-gray-500 dark:text-gray-400">{{ $auditLog->auditable_type }} ({{ $auditLog->auditable_id ?? '-' }})</dd>
                    @endif
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Alamat IP') }}</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-900 dark:text-white">{{ $auditLog->ip_address ?? '-' }}</dd>
                    <dd class="text-xs text-gray-500 dark:text-gray-400">{{ __('Event') }}: {{ $auditLog->event }}</dd>
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 sm:col-span-2 lg:col-span-3 dark:border-gray-700 dark:bg-gray-800/60">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('URL & Peramban') }}</dt>
                    <dd class="mt-1 break-all text-xs text-gray-700 dark:text-gray-300">{{ $auditLog->url ?? '-' }}</dd>
                    <dd class="mt-1 break-all text-xs text-gray-500 dark:text-gray-400">{{ $auditLog->user_agent ?? '-' }}</dd>
                </div>
            </dl>
        </x-ui.card>

        <x-ui.card :padding="false">
            <div class="border-b border-gray-200/80 px-6 py-4 dark:border-gray-700/80">
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Rincian Perubahan Data') }}</h2>
            </div>

            @if(!empty($auditLog->change_items))
                <div class="overflow-x-auto">
                    <table class="w-full divide-y divide-gray-200/80 dark:divide-gray-700/80">
                        <thead class="bg-gray-50/80 dark:bg-gray-800">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Atribut') }}</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Nilai Sebelumnya') }}</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Nilai Baru') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200/80 bg-white dark:divide-gray-700/80 dark:bg-gray-900">
                            @foreach($auditLog->change_items as $item)
                                <tr>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900 dark:text-white">
                                        {{ $item['label'] }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                        @if($item['old'] !== null)
                                            <span class="inline-block rounded-lg bg-gray-100 px-2.5 py-1 text-xs text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $item['old'] }}</span>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-900 dark:text-white">
                                        @if($item['new'] !== null)
                                            <span class="inline-block rounded-lg bg-primary-50 px-2.5 py-1 text-xs font-medium text-primary-700 dark:bg-primary-950/50 dark:text-primary-300">{{ $item['new'] }}</span>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="px-6 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Tidak ada rincian perubahan nilai yang tercatat untuk log ini.') }}
                </div>
            @endif
        </x-ui.card>
    </div>
</x-app-layout>
