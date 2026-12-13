<!-- Sidebar -->
<!-- Mobile: slide in/out via x-show + x-transition -->
<!-- Desktop: always visible, collapse via width class -->
<aside class="fixed inset-y-0 left-0 z-50 flex flex-col bg-primary-800 dark:bg-gray-800 shadow-[4px_0_24px_-2px_rgba(0,0,0,0.2)] sidebar-modern"
    x-cloak
    :class="[
           sidebarCollapsed ? 'w-20' : 'w-64',
           'transition-[width] duration-300 ease-in-out',
           sidebarOpen ? 'translate-x-0' : '-translate-x-full',
           'lg:translate-x-0'
       ]"
    style="transition: width 300ms ease-in-out, transform 300ms ease-in-out;">

    <!-- Logo Section -->
    <div class="flex h-16 shrink-0 items-center justify-between px-4 border-b border-primary-700/40">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
            <div class="flex-shrink-0 w-10 h-10 bg-white rounded-lg flex items-center justify-center overflow-hidden">
                <img src="{{ asset('images/logo-infodata.jpg') }}" alt="Infodata" class="w-full h-full object-cover">
            </div>
            <span class="text-white font-display font-bold text-xl transition-opacity duration-300"
                :class="sidebarCollapsed ? 'lg:opacity-0 lg:w-0' : 'opacity-100'">
                ConfirmMe
            </span>
        </a>

        <!-- Mobile close button -->
        <button @click="sidebarOpen = false" class="lg:hidden text-primary-200 hover:text-white">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>

        <!-- Desktop collapse button -->
        <button @click="sidebarCollapsed = !sidebarCollapsed"
            class="hidden lg:flex text-primary-200 hover:text-white p-1 rounded">
            <svg class="w-5 h-5 transition-transform" :class="sidebarCollapsed ? 'rotate-180' : ''" fill="none"
                stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
            </svg>
        </button>
    </div>


    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-1" x-init="$nextTick(() => { let active = $el.querySelector('[data-active=true]'); if(active) { active.scrollIntoView({block: 'center'}); } })">
        {{-- Dashboard - Users without Executive Dashboard --}}
        @if(!auth()->user()->can('menu-executive-dashboard'))
            <x-sidebar-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="home">
                {{ __('Dashboard') }}
            </x-sidebar-link>
        @endif

        {{-- Executive Menu - Dynamic via Permissions --}}
        @can('menu-executive-dashboard')
            {{-- Executive Dashboard at top level --}}
            <x-sidebar-link :href="route('executive.dashboard')" :active="request()->routeIs('executive.dashboard')"
                icon="building-office-2">
                {{ __('Dashboard') }}
            </x-sidebar-link>

            <x-sidebar-section title="{{ __('Executive') }}" :collapsed="$sidebarCollapsed ?? false">
                <x-sidebar-link :href="route('executive.approvals')" :active="request()->routeIs('executive.approvals*')"
                    icon="inbox-stack">
                    {{ __('Approval Queue') }}
                    @if(($sidebarBadges['presdirPendingCount'] ?? 0) > 0)
                        <span
                            class="ml-auto bg-primary-600 text-white text-xs font-bold px-2 py-0.5 rounded-full">{{ $sidebarBadges['presdirPendingCount'] }}</span>
                    @endif
                </x-sidebar-link>
                @if(feature_active('module_hris'))
                    @php $presdirLeaveCount = $sidebarBadges['presdirLeaveCount'] ?? 0; @endphp
                    <x-sidebar-link :href="route('leave-approvals.index')" :active="request()->routeIs('leave-approvals.*')"
                        icon="calendar-days">
                        {{ __('Approval Cuti') }}
                        @if($presdirLeaveCount > 0)
                            <span
                                class="ml-auto bg-orange-500 text-white text-xs font-bold px-2 py-0.5 rounded-full">{{ $presdirLeaveCount }}</span>
                        @endif
                    </x-sidebar-link>
                @endif

                <x-sidebar-link :href="route('executive.audit')" :active="request()->routeIs('executive.audit')"
                    icon="clock">
                    {{ __('Audit & History') }}
                </x-sidebar-link>
            </x-sidebar-section>
        @endcan

        {{-- Dokumen Menu - Based on permissions --}}
        @if(auth()->user()->can('create-document') || auth()->user()->can('view-document'))
            <x-sidebar-section title="{{ __('Dokumen') }}" :collapsed="$sidebarCollapsed ?? false">
                @can('create', App\Models\Document::class)
                    <x-sidebar-link :href="route('documents.create')" :active="request()->routeIs('documents.create')"
                        icon="plus-circle">
                        {{ __('Buat Pengajuan') }}
                    </x-sidebar-link>
                @endcan
                @if(auth()->user()->can('view-document'))
                    <x-sidebar-link :href="route('documents.index')" :active="request()->routeIs('documents.index')"
                        icon="document-text">
                        <span>{{ __('Daftar Pengajuan') }}</span>
                        @if(($sidebarBadges['revisionCount'] ?? 0) > 0)
                            <span
                                class="ml-auto bg-amber-500 text-white text-xs font-bold px-2 py-0.5 rounded-full">{{ $sidebarBadges['revisionCount'] }}</span>
                        @endif
                    </x-sidebar-link>
                @endif
                @if(feature_active('module_loan') && auth()->user()->can('menu-my-loans'))
                    <x-sidebar-link :href="route('my-loans.index')" :active="request()->routeIs('my-loans.*')"
                        icon="hand-raised">
                        {{ __('Pinjaman Saya') }}
                    </x-sidebar-link>
                @endif
                @if(feature_active('module_hris') && auth()->user()->can('menu-my-leaves'))
                    <x-sidebar-link :href="route('leave-requests.index')" :active="request()->routeIs('leave-requests.*')"
                        icon="calendar">
                        {{ __('Pengajuan Cuti') }}
                    </x-sidebar-link>
                @endif
            </x-sidebar-section>
        @endif

        {{-- Absensi - Active employees --}}
        @if(feature_active('module_hris') && auth()->user()->roles->isNotEmpty())
            <x-sidebar-section title="{{ __('Absensi') }}" :collapsed="$sidebarCollapsed ?? false">
                <x-sidebar-link :href="route('attendance.index')" :active="request()->routeIs('attendance.index')"
                    icon="clock">
                    {{ __('Check-in / Out') }}
                </x-sidebar-link>
                <x-sidebar-link :href="route('attendance.history')" :active="request()->routeIs('attendance.history')"
                    icon="calendar-days">
                    {{ __('Riwayat Absensi') }}
                </x-sidebar-link>
            </x-sidebar-section>
        @endif

        {{-- Approval Menu - Dynamic via Permissions --}}
        @if(auth()->user()->can('approve-document'))
            {{-- Users with Executive Dashboard use Executive section instead --}}
            @if(!auth()->user()->can('menu-executive-dashboard'))
                <x-sidebar-section title="{{ __('Approval') }}" :collapsed="$sidebarCollapsed ?? false">
                    <x-sidebar-link :href="route('approvals.index')" :active="request()->routeIs('approvals.index')"
                        icon="inbox-arrow-down">
                        {{ __('Approval Queue') }}
                        @if(($sidebarBadges['pendingApprovalCount'] ?? 0) > 0)
                            <span
                                class="ml-auto bg-danger-500 text-white text-xs font-bold px-2 py-0.5 rounded-full">{{ $sidebarBadges['pendingApprovalCount'] }}</span>
                        @endif
                    </x-sidebar-link>
                    
                    @if(feature_active('module_hris'))
                        @php $pendingLeaveCount = $sidebarBadges['pendingLeaveCount'] ?? 0; @endphp
                        <x-sidebar-link :href="route('leave-approvals.index')" :active="request()->routeIs('leave-approvals.*')"
                            icon="user-group">
                            {{ __('Approval Cuti') }}
                            @if($pendingLeaveCount > 0)
                                <span
                                    class="ml-auto bg-orange-500 text-white text-xs font-bold px-2 py-0.5 rounded-full">{{ $pendingLeaveCount }}</span>
                            @endif
                        </x-sidebar-link>
                    @endif

                    @can('menu-bulk-approval')
                        <x-sidebar-link :href="route('approvals.bulk')" :active="request()->routeIs('approvals.bulk')"
                            icon="squares-2x2">
                            {{ __('Bulk Approval') }}
                        </x-sidebar-link>
                    @endcan
                    <x-sidebar-link :href="route('approvals.history')" :active="request()->routeIs('approvals.history')"
                        icon="clock">
                        {{ __('Riwayat Approval') }}
                    </x-sidebar-link>
                </x-sidebar-section>
            @endif
        @endif



        <!-- Finance Menu - Dynamic via Permissions -->
        @php
            $hasBudgetAccess = auth()->user()->can('manage-budget');
            $hasPoAccess = auth()->user()->can('create-po');
            $hasInvoiceAccess = auth()->user()->can('create-invoice');
            $hasLoanFinanceAccess = feature_active('module_loan') && auth()->user()->canAny(['manage-budget', 'create-invoice', 'manage-purchasing']);
            $canSeeFinanceSection = feature_active('module_finance') && ($hasBudgetAccess || $hasPoAccess || $hasInvoiceAccess || $hasLoanFinanceAccess);
        @endphp
        @if($canSeeFinanceSection)
            <x-sidebar-section title="{{ __('Keuangan') }}" :collapsed="$sidebarCollapsed ?? false">

                @if($hasBudgetAccess)
                    <x-sidebar-link :href="route('finance.budgets.index')" :active="request()->routeIs('finance.budgets.*')"
                        icon="banknotes">
                        {{ __('Manajemen Anggaran') }}
                    </x-sidebar-link>
                @endif

                @if($hasPoAccess)
                    <x-sidebar-link :href="route('finance.po.index')" :active="request()->routeIs('finance.po.*')"
                        icon="document-duplicate">
                        {{ __('Purchase Orders') }}
                        @if(($sidebarBadges['pendingPOCount'] ?? 0) > 0)
                            <span
                                class="ml-auto bg-primary-500 text-white text-xs font-bold px-2 py-0.5 rounded-full animate-pulse">{{ $sidebarBadges['pendingPOCount'] }}</span>
                        @endif
                    </x-sidebar-link>
                @endif

                @if($hasInvoiceAccess)
                    <x-sidebar-link :href="route('finance.invoices.index')" :active="request()->routeIs('finance.invoices.*')"
                        icon="receipt-percent">
                        {{ __('Invoices') }}
                        @if(($sidebarBadges['pendingInvoiceCount'] ?? 0) > 0)
                            <span
                                class="ml-auto bg-orange-500 text-white text-xs font-bold px-2 py-0.5 rounded-full animate-pulse">{{ $sidebarBadges['pendingInvoiceCount'] }}</span>
                        @endif
                    </x-sidebar-link>
                @endif

                @if($hasLoanFinanceAccess)
                    <x-sidebar-link :href="route('finance.loans.index')" :active="request()->routeIs('finance.loans.*')"
                        icon="currency-dollar">
                        {{ __('Pinjaman Karyawan') }}
                        @if(($sidebarBadges['pendingLoanCount'] ?? 0) > 0)
                            <span
                                class="ml-auto bg-yellow-500 text-white text-xs font-bold px-2 py-0.5 rounded-full">{{ $sidebarBadges['pendingLoanCount'] }}</span>
                        @endif
                    </x-sidebar-link>
                @endif
            </x-sidebar-section>
        @endif

        <!-- Supervisory View - Dynamic via Permissions -->
        @can('menu-team-documents')
            <x-sidebar-section title="{{ __('Tim Saya') }}" :collapsed="$sidebarCollapsed ?? false">
                <x-sidebar-link :href="route('team.documents')" :active="request()->routeIs('team.*')" icon="user-group">
                    {{ __('Dokumen Tim') }}
                </x-sidebar-link>
            </x-sidebar-section>
        @endcan

        {{-- Reports - Dynamic via Permissions --}}
        @php
            $canViewGeneralReports = auth()->user()->can('view-reports');
            $canViewFinanceReports = feature_active('module_finance') && auth()->user()->canAny(['manage-budget', 'create-invoice', 'view-finance-documents', 'menu-executive-dashboard']);
            $canViewBpdReport = feature_active('module_bpd') && auth()->user()->can('view-bpd-report');
        @endphp
        @if($canViewGeneralReports || $canViewFinanceReports || $canViewBpdReport)
            <x-sidebar-section title="{{ __('Laporan') }}" :collapsed="$sidebarCollapsed ?? false">
                @if($canViewFinanceReports)
                    <x-sidebar-link :href="route('reports.finance')" :active="request()->routeIs('reports.finance')" icon="banknotes">
                        {{ __('Laporan Keuangan') }}
                    </x-sidebar-link>
                @endif
                @if($canViewGeneralReports)
                    <x-sidebar-link :href="route('reports.index')" :active="request()->routeIs('reports.index') || request()->routeIs('reports.documents')" icon="chart-bar">
                        {{ $canViewFinanceReports ? __('Laporan Dokumen') : __('Laporan') }}
                    </x-sidebar-link>
                @endif
                @if($canViewBpdReport)
                    <x-sidebar-link :href="route('reports.bpd.index')" :active="request()->routeIs('reports.bpd.*')" icon="presentation-chart-bar">
                        {{ __('Laporan BPD') }}
                    </x-sidebar-link>
                @endif
            </x-sidebar-section>
        @endif

        {{-- Attendance & Leave Admin - Dynamic via Permissions --}}
        @if(feature_active('module_hris') && auth()->user()->canAny(['manage-attendance', 'view-attendance']))
            <x-sidebar-section title="{{ __('Kelola Karyawan') }}" :collapsed="$sidebarCollapsed ?? false">
                <x-sidebar-link :href="route('attendance-admin.report')" :active="request()->routeIs('attendance-admin.report')"
                    icon="chart-bar-square">
                    {{ __('Laporan Absensi') }}
                </x-sidebar-link>
                <x-sidebar-link :href="route('leave-reports.index')" :active="request()->routeIs('leave-reports.*')"
                    icon="document-duplicate">
                    {{ __('Laporan Cuti') }}
                </x-sidebar-link>
                @can('menu-office-locations')
                    <x-sidebar-link :href="route('attendance-admin.locations')" :active="request()->routeIs('attendance-admin.locations')"
                        icon="map-pin">
                        {{ __('Lokasi Kantor') }}
                    </x-sidebar-link>
                @endcan
            </x-sidebar-section>
        @endif

        {{-- Pengumuman - Dynamic via Permissions --}}
        @if(auth()->user()->can('menu-announcements'))
            <x-sidebar-section title="HRIS" :collapsed="$sidebarCollapsed ?? false">
                <x-sidebar-link :href="route('announcements.index')" :active="request()->routeIs('announcements.*')"
                    icon="megaphone">
                    {{ __('Pengumuman') }}
                </x-sidebar-link>
            </x-sidebar-section>
        @endif

        <!-- Admin Menu - Dynamic via Permissions -->
        @canany(['manage-users', 'manage-roles', 'manage-features', 'manage-workflow', 'manage-departments', 'manage-templates', 'view-audit-log'])
            <x-sidebar-section title="{{ __('Pengaturan Sistem') }}" :collapsed="$sidebarCollapsed ?? false">
                @can('manage-users')
                <x-sidebar-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')"
                    icon="users">
                    {{ __('Manajemen User') }}
                </x-sidebar-link>
                @endcan
                @can('manage-roles')
                <x-sidebar-link :href="route('admin.roles.index')" :active="request()->routeIs('admin.roles.*')"
                    icon="shield-check">
                    {{ __('Role & Permission') }}
                </x-sidebar-link>
                @endcan
                @can('manage-features')
                <x-sidebar-link :href="route('admin.features.index')" :active="request()->routeIs('admin.features.*')"
                    icon="adjustments-horizontal">
                    {{ __('Fitur & Modul') }}
                </x-sidebar-link>
                @endcan
                @can('manage-workflow')
                <x-sidebar-link :href="route('admin.workflow.index')" :active="request()->routeIs('admin.workflow.*')"
                    icon="cog-6-tooth">
                    {{ __('Konfigurasi Workflow') }}
                </x-sidebar-link>
                @endcan
                @can('manage-departments')
                <x-sidebar-link :href="route('admin.departments.index')" :active="request()->routeIs('admin.departments.*')"
                    icon="building-office-2">
                    {{ __('Departemen') }}
                </x-sidebar-link>
                @endcan
                @can('manage-templates')
                <x-sidebar-link :href="route('admin.templates.index')" :active="request()->routeIs('admin.templates.*')"
                    icon="document-text">
                    {{ __('Template Dokumen') }}
                </x-sidebar-link>
                @endcan
                @can('view-audit-log')
                <x-sidebar-link :href="route('admin.audit-logs.index')" :active="request()->routeIs('admin.audit-logs.*')"
                    icon="clipboard-document-list">
                    {{ __('Audit Log') }}
                </x-sidebar-link>
                @endcan
            </x-sidebar-section>
        @endcanany

        {{-- Archive - Dynamic via Permissions --}}
        @can('menu-archive')
            <x-sidebar-section title="{{ __('Arsip') }}" :collapsed="$sidebarCollapsed ?? false">
                <x-sidebar-link :href="route('archive.index')" :active="request()->routeIs('archive.*')" icon="archive-box">
                    {{ __('Riwayat Dokumen') }}
                </x-sidebar-link>
            </x-sidebar-section>
        @endcan
    </nav>

    <!-- Bottom Section -->
    <div class="shrink-0 border-t border-primary-700/40 p-4">
        <x-sidebar-link :href="route('profile.edit')" :active="request()->routeIs('profile.*')" icon="user-circle">
            {{ __('Profil') }}
        </x-sidebar-link>
        <form method="POST" action="{{ route('logout') }}" class="mt-1">
            @csrf
            <button type="submit"
                class="w-full flex items-center gap-3 px-3 py-2 text-primary-200 hover:text-white hover:bg-primary-700 dark:hover:bg-gray-700 rounded-lg transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                </svg>
                <span :class="sidebarCollapsed ? 'lg:hidden' : ''">{{ __('Keluar') }}</span>
            </button>
        </form>
    </div>
</aside>