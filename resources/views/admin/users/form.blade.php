<x-app-layout>
    <x-slot name="title">{{ isset($user) ? __('Edit Pengguna') : __('Tambah Pengguna') }}</x-slot>

    <x-slot name="header">
        <div class="flex items-center gap-4">
            <a href="{{ route('admin.users.index') }}" class="w-10 h-10 flex items-center justify-center rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-500 hover:text-primary-600 dark:text-gray-400 dark:hover:text-primary-400 shadow-soft transition-colors">
                <x-icon name="arrow-left" class="w-5 h-5" />
            </a>
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                    {{ isset($user) ? __('Edit Pengguna') : __('Tambah Pengguna') }}
                </h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('Atur identitas, akses, dan detail direktori pengguna.') }}</p>
            </div>
        </div>
    </x-slot>

    @php
        $checkedDirect = old('sync_direct_permissions') ? (array) old('direct_permissions', []) : (array) ($directPermissions ?? []);
    @endphp

    <form action="{{ isset($user) ? route('admin.users.update', $user) : route('admin.users.store') }}" method="POST"
        class="w-full space-y-6"
        x-data="{
            selectedRole: @js(old('role', isset($user) ? ($user->roles->first()?->name ?? '') : '')),
            selectedDirect: @js(array_values($checkedDirect)),
            rolePerms: @js($rolePermissionsMap ?? []),
            hasRolePerm(perm) {
                const list = this.rolePerms[this.selectedRole] || [];
                return list.includes(perm);
            },
            hasDirectPerm(perm) {
                return this.selectedDirect.includes(perm);
            }
        }">
        @csrf
        @if(isset($user)) @method('PUT') @endif
        <input type="hidden" name="sync_direct_permissions" value="1">

        {{-- Row 1: Identity & Directory (Left) + Access & Placement (Sticky Right) --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
            <div class="space-y-6 lg:col-span-8">
                <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-soft dark:border-gray-700 dark:bg-gray-800">
                    <div class="border-b border-gray-200 bg-gray-50 px-6 py-4 dark:border-gray-700 dark:bg-gray-900/50">
                        <div class="flex items-start gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-600 border border-primary-200 dark:bg-primary-900/30 dark:text-primary-400 dark:border-primary-800">
                                <x-icon name="identification" class="h-5 w-5" />
                            </div>
                            <div>
                                <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-primary-600 dark:text-primary-400">{{ __('01 / Identity') }}</p>
                                <h2 class="mt-0.5 text-base font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Identitas pengguna') }}</h2>
                                <p class="mt-0.5 text-xs leading-5 text-gray-500 dark:text-gray-400">{{ __('Informasi utama yang digunakan untuk mengenali akun di seluruh sistem.') }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-5 p-6 sm:grid-cols-2">
                        <div>
                            <label class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Nama') }} <span class="text-danger-500">*</span></label>
                            <input type="text" name="name" value="{{ old('name', $user->name ?? '') }}" required
                                class="block h-11 w-full rounded-xl border border-gray-200 bg-gray-50 px-4 text-sm text-gray-900 outline-none transition focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                            @error('name')<p class="mt-2 text-sm text-danger-600">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Email') }} <span class="text-danger-500">*</span></label>
                            <input type="email" name="email" value="{{ old('email', $user->email ?? '') }}" required
                                class="block h-11 w-full rounded-xl border border-gray-200 bg-gray-50 px-4 text-sm text-gray-900 outline-none transition focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                            @error('email')<p class="mt-2 text-sm text-danger-600">{{ $message }}</p>@enderror
                        </div>

                        <div class="sm:col-span-2" x-data="{ show: false }">
                            <div class="mb-2 flex items-center justify-between gap-3">
                                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Password') }} {{ isset($user) ? __('(kosongkan jika tidak diubah)') : '' }}</label>
                                <span class="text-[10px] font-bold uppercase tracking-[0.14em] text-gray-400">{{ __('Secure credential') }}</span>
                            </div>
                            <div class="relative">
                                <input :type="show ? 'text' : 'password'" name="password" {{ isset($user) ? '' : 'required' }} autocomplete="new-password"
                                    class="block h-11 w-full rounded-xl border border-gray-200 bg-gray-50 px-4 pr-12 text-sm text-gray-900 outline-none transition focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                                <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-4 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                                    <x-icon name="eye" class="h-5 w-5" x-show="!show" />
                                    <x-icon name="eye-slash" class="h-5 w-5" x-show="show" x-cloak />
                                </button>
                            </div>
                            @error('password')<p class="mt-2 text-sm text-danger-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-soft dark:border-gray-700 dark:bg-gray-800">
                    <div class="border-b border-gray-200 bg-gray-50 px-6 py-4 dark:border-gray-700 dark:bg-gray-900/50">
                        <div class="flex items-start gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 border border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700">
                                <x-icon name="identification" class="h-5 w-5" />
                            </div>
                            <div>
                                <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-gray-500 dark:text-gray-400">{{ __('03 / Directory') }}</p>
                                <h2 class="mt-0.5 text-base font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Detail direktori') }}</h2>
                                <p class="mt-0.5 text-xs leading-5 text-gray-500 dark:text-gray-400">{{ __('Informasi tambahan untuk pencarian dan konteks organisasi.') }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-5 p-6 sm:grid-cols-3">
                        <div>
                            <label class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Posisi/Jabatan') }}</label>
                            <input type="text" name="position" value="{{ old('position', $user->position ?? '') }}"
                                class="block h-11 w-full rounded-xl border border-gray-200 bg-gray-50 px-4 text-sm text-gray-900 outline-none transition focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('ID Karyawan') }}</label>
                            <input type="text" name="employee_id" value="{{ old('employee_id', $user->employee_id ?? '') }}"
                                class="block h-11 w-full rounded-xl border border-gray-200 bg-gray-50 px-4 text-sm text-gray-900 outline-none transition focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Telepon') }}</label>
                            <input type="text" name="phone" value="{{ old('phone', $user->phone ?? '') }}"
                                class="block h-11 w-full rounded-xl border border-gray-200 bg-gray-50 px-4 text-sm text-gray-900 outline-none transition focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                        </div>
                    </div>
                </section>
            </div>

            <div class="space-y-6 lg:col-span-4 lg:sticky lg:top-6">
                <section class="overflow-hidden rounded-2xl border border-primary-200 bg-white shadow-soft dark:border-primary-800 dark:bg-gray-800">
                    <div class="border-b border-primary-200 bg-primary-50 px-6 py-4 dark:border-primary-800 dark:bg-primary-900/20">
                        <div class="flex items-start gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-600 text-white shadow-soft">
                                <x-icon name="shield-check" class="h-5 w-5" />
                            </div>
                            <div>
                                <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-primary-700 dark:text-primary-300">{{ __('02 / Access') }}</p>
                                <h2 class="mt-0.5 text-base font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Akses & penempatan') }}</h2>
                                <p class="mt-0.5 text-xs leading-5 text-gray-600 dark:text-gray-400">{{ __('Role dan departemen menentukan pengalaman serta cakupan akses pengguna.') }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-5 p-6">
                        <div>
                            <label class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Role') }} <span class="text-danger-500">*</span></label>
                            <select name="role" required x-model="selectedRole"
                                class="block h-11 w-full rounded-xl border border-gray-200 bg-gray-50 px-4 text-sm text-gray-900 outline-none transition focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                                <option value="">{{ __('Pilih Role') }}</option>
                                @foreach($roles as $role)
                                    <option value="{{ $role->name }}" {{ old('role', isset($user) ? $user->roles->first()?->name : '') === $role->name ? 'selected' : '' }}>
                                        {{ role_label($role->name) }}
                                    </option>
                                @endforeach
                            </select>
                            @error('role')<p class="mt-2 text-sm text-danger-600">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Departemen') }}</label>
                            <select name="department"
                                class="block h-11 w-full rounded-xl border border-gray-200 bg-gray-50 px-4 text-sm text-gray-900 outline-none transition focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                                <option value="">{{ __('Pilih Departemen') }}</option>
                                @foreach(\App\Models\Department::allActive() as $dept)
                                    <option value="{{ $dept->name }}" {{ old('department', $user->department ?? '') === $dept->name ? 'selected' : '' }}>
                                        {{ $dept->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('department')<p class="mt-2 text-sm text-danger-600">{{ $message }}</p>@enderror
                        </div>

                        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/50">
                            <div class="flex items-start gap-2.5">
                                <x-icon name="information-circle" class="mt-0.5 h-5 w-5 shrink-0 text-primary-600 dark:text-primary-400" />
                                <div class="text-xs leading-5 text-gray-600 dark:text-gray-300">
                                    <p class="font-semibold text-gray-800 dark:text-white">{{ __('Sebelum menyimpan') }}</p>
                                    <p class="mt-1">{{ __('Pastikan role dan departemen sudah sesuai dengan tanggung jawab pengguna.') }}</p>
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <span class="rounded border border-gray-200 bg-white px-2 py-0.5 text-[11px] font-medium text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                            Role: <strong x-text="(rolePerms[selectedRole] || []).length">0</strong> {{ __('izin') }}
                                        </span>
                                        <span class="rounded border border-primary-200 bg-primary-50 px-2 py-0.5 text-[11px] font-medium text-primary-700 dark:border-primary-800 dark:bg-primary-900/40 dark:text-primary-300">
                                            {{ __('Izin Khusus') }}: <strong x-text="selectedDirect.length">0</strong>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        {{-- Row 2: Full-width Direct Permissions Matrix (3 columns per group, aligned cleanly like Role & Izin) --}}
        @if(!empty($permGroups))
        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-soft dark:border-gray-700 dark:bg-gray-800">
            <div class="border-b border-gray-200 bg-gray-50 px-6 py-4 dark:border-gray-700 dark:bg-gray-900/50">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-600 border border-primary-200 dark:bg-primary-900/30 dark:text-primary-400 dark:border-primary-800">
                            <x-icon name="shield-check" class="h-5 w-5" />
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-primary-600 dark:text-primary-400">{{ __('04 / Direct Permissions') }}</p>
                            <h2 class="mt-0.5 text-base font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Izin Tambahan Khusus User') }}</h2>
                            <p class="mt-0.5 text-xs leading-5 text-gray-500 dark:text-gray-400">{{ __('Opsional. Gunakan bagian ini untuk memberi akses khusus (misalnya Laporan BPD) kepada pengguna tertentu saja tanpa mengubah izin Role yang dipakai bersama.') }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-[11px] shrink-0">
                        <span class="rounded border border-gray-200 bg-white px-2.5 py-1 font-medium text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ __('Aktif dari Role') }} = {{ __('warisan Role') }}</span>
                        <span class="rounded border border-primary-200 bg-primary-50 px-2.5 py-1 font-medium text-primary-700 dark:border-primary-800 dark:bg-primary-900/40 dark:text-primary-300">{{ __('Izin Khusus') }} = {{ __('aktif per user') }}</span>
                    </div>
                </div>
            </div>

            <div class="space-y-4 p-6">
                @foreach($permGroups as $groupName => $groupPerms)
                    @php
                        $groupNames = array_column($groupPerms, 'name');
                        $groupCheckedCount = count(array_intersect($groupNames, $checkedDirect));
                        $defaultOpen = $groupName === __('Laporan') || $groupCheckedCount > 0;
                    @endphp
                    <details {{ $defaultOpen ? 'open' : '' }} class="group/perm overflow-hidden rounded-xl border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/40">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-gray-800 dark:text-gray-200 [&::-webkit-details-marker]:hidden">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="uppercase tracking-wide text-xs font-bold">{{ $groupName }}</span>
                                <span x-data="{ groupList: @js($groupNames) }"
                                      x-show="groupList.filter(p => selectedDirect.includes(p)).length > 0"
                                      x-cloak
                                      class="rounded border border-primary-200 bg-primary-50 px-2 py-0.5 text-[10px] font-bold text-primary-700 dark:border-primary-800 dark:bg-primary-900/40 dark:text-primary-300">
                                    +<span x-text="groupList.filter(p => selectedDirect.includes(p)).length">{{ $groupCheckedCount }}</span> {{ __('khusus') }}
                                </span>
                            </div>
                            <x-icon name="chevron-down" class="h-4 w-4 text-gray-400 transition-transform group-open/perm:rotate-180" />
                        </summary>
                        <div class="grid grid-cols-1 gap-3 border-t border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach($groupPerms as $perm)
                                @php
                                    $permBadgeClass = ($perm['type'] ?? '') === 'MENU'
                                        ? 'bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-900/40 dark:text-primary-300 dark:border-primary-800'
                                        : 'bg-gray-100 text-gray-700 border border-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-600';
                                @endphp
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-gray-200 p-3 transition hover:border-primary-300 hover:bg-primary-50/40 dark:border-gray-700 dark:hover:border-primary-700"
                                       :class="hasDirectPerm('{{ $perm['name'] }}') ? 'border-primary-300 bg-primary-50/40 dark:border-primary-700 dark:bg-primary-900/20' : ''">
                                    <input type="checkbox"
                                        name="direct_permissions[]"
                                        value="{{ $perm['name'] }}"
                                        x-model="selectedDirect"
                                        {{ in_array($perm['name'], $checkedDirect, true) ? 'checked' : '' }}
                                        class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-xs font-semibold text-gray-900 dark:text-white">{{ __($perm['label']) }}</span>
                                            <span class="rounded px-1.5 py-0.5 text-[9px] font-bold {{ $permBadgeClass }}">{{ $perm['type'] }}</span>
                                            <span x-show="hasRolePerm('{{ $perm['name'] }}')" x-cloak
                                                class="rounded border border-gray-200 bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium text-gray-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200">
                                                {{ __('Aktif dari Role') }}
                                            </span>
                                            <span x-show="hasDirectPerm('{{ $perm['name'] }}')" x-cloak
                                                class="rounded border border-primary-200 bg-primary-50 px-1.5 py-0.5 text-[10px] font-semibold text-primary-700 dark:border-primary-800 dark:bg-primary-900/40 dark:text-primary-300">
                                                {{ __('Izin Khusus') }}
                                            </span>
                                        </div>
                                        <p class="mt-0.5 text-[10px] font-mono text-gray-400">{{ $perm['name'] }}</p>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>
        </section>
        @endif

        <div class="sticky bottom-4 z-30 flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-soft dark:border-gray-700 dark:bg-gray-800 sm:flex-row sm:items-center sm:justify-between">
            <p class="hidden text-xs text-gray-500 dark:text-gray-400 sm:block">{{ __('Perubahan akan diterapkan setelah form disimpan.') }}</p>
            <div class="flex items-center justify-end gap-3">
                <x-ui.button type="button" variant="secondary"
                    href="{{ route('admin.users.index') }}">{{ __('Batal') }}</x-ui.button>
                <x-ui.button type="submit" icon="check">{{ isset($user) ? __('Simpan Perubahan') : __('Simpan') }}</x-ui.button>
            </div>
        </div>
    </form>
</x-app-layout>
