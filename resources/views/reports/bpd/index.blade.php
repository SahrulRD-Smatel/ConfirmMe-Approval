<x-app-layout>
    <x-slot name="title">{{ __('Laporan BPD') }}</x-slot>

    @php
        $canManageBpd = auth()->user()->can('manage-bpd-report');
        $canExportBpd = auth()->user()->can('export-bpd-report');
        $pendingDocsList = $pendingBpdDocuments ?? collect();
        $budgetsList = $availableBudgets ?? collect();
        $pendingDocPayloads = $pendingDocsList->mapWithKeys(fn ($row) => [
            (string) $row['document']->id => $row['payload'],
        ]);
        $period = $monthly['period'];
        $isClosed = $period && $period->is_closed;
        $summary = $monthly['summary'];
        $annualSummary = $annual['summary'];
        $allCategories = collect($categories)->merge($monthly['category_summary']->pluck('category'))->unique()->values();
        $defaultFormDate = ($year === now()->year && $month === now()->month)
            ? now()->format('Y-m-d')
            : sprintf('%04d-%02d-01', $year, $month);
        $fmtRp = fn($val) => ($val < 0 ? '-Rp ' : 'Rp ') . number_format(abs((float) $val), 0, ',', '.');
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                        {{ __('Laporan BPD') }}
                    </h1>
                    @if($mode === 'monthly')
                        <x-ui.badge :status="$isClosed ? 'red' : ($period ? 'green' : 'gray')">
                            {{ $isClosed ? __('Periode Terkunci') : ($period ? __('Periode Terbuka') : __('Belum Ada Data')) }}
                        </x-ui.badge>
                    @endif
                </div>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Rekapitulasi anggaran, penambahan saldo, dan realisasi Biaya Perjalanan Dinas (BPD) secara bulanan dan tahunan.') }}
                </p>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-2 lg:flex-nowrap">
                <div class="inline-flex shrink-0 rounded-xl border border-gray-200 bg-gray-100 p-1 dark:border-gray-700 dark:bg-gray-800">
                    <a href="{{ route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $month]) }}"
                        class="whitespace-nowrap rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $mode === 'monthly' ? 'bg-white text-primary-700 shadow-sm dark:bg-gray-900 dark:text-primary-400' : 'text-gray-600 hover:text-gray-900 dark:text-gray-300' }}">
                        {{ __('Bulanan') }}
                    </a>
                    <a href="{{ route('reports.bpd.index', ['mode' => 'yearly', 'year' => $year]) }}"
                        class="whitespace-nowrap rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $mode === 'yearly' ? 'bg-white text-primary-700 shadow-sm dark:bg-gray-900 dark:text-primary-400' : 'text-gray-600 hover:text-gray-900 dark:text-gray-300' }}">
                        {{ __('Tahunan') }}
                    </a>
                </div>

                @if($canExportBpd)
                    <a href="{{ route('reports.bpd.export-pdf', ['mode' => $mode, 'year' => $year, 'month' => $month, 'project' => request('project'), 'category' => request('category'), 'search' => request('search')]) }}"
                        download
                        class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        <x-icon name="printer" class="h-4 w-4 text-primary-600" />
                        {{ __('Export PDF') }}
                    </a>
                    <a href="{{ route('reports.bpd.export-xlsx', ['mode' => $mode, 'year' => $year, 'month' => $month, 'project' => request('project'), 'category' => request('category'), 'search' => request('search')]) }}"
                        download
                        class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        <x-icon name="arrow-down-tray" class="h-4 w-4 text-primary-600" />
                        {{ __('Export Excel') }}
                    </a>
                @endif
            </div>
        </div>
    </x-slot>

    @if ($errors->any())
        <div class="mb-5 rounded-2xl border border-danger-200 bg-danger-50 p-4 dark:border-danger-800/60 dark:bg-danger-900/20">
            <div class="flex items-start gap-3">
                <x-icon name="x-circle" class="mt-0.5 h-5 w-5 shrink-0 text-danger-600" />
                <div>
                    <p class="text-sm font-semibold text-danger-800 dark:text-danger-200">{{ __('Mohon periksa kembali input Anda:') }}</p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-4 text-xs text-danger-700 dark:text-danger-300">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <div x-data="{
        showPeriodModal: false,
        showTopupModal: false,
        showExpenseModal: false,
        showImportModal: false,
        showDocBridgeModal: false,
        editingTopupId: null,
        topupTargetYear: {{ $year }},
        topupTargetMonth: {{ $month }},
        topupDate: '{{ $defaultFormDate }}',
        topupDescription: '{{ __('Anggaran Masuk') }}',
        topupNotes: '',
        topupBudgetId: '',
        removeTopupAttachment: false,
        hasTopupAttachment: false,
        editingExpenseId: null,
        expenseTargetYear: {{ $year }},
        expenseTargetMonth: {{ $month }},
        expenseDate: '{{ $defaultFormDate }}',
        expenseCategory: '{{ $categories[0] }}',
        expenseTitle: '',
        expenseDescription: '',
        expenseQty: 1,
        expensePerson: '',
        expenseProject: '',
        removeExpenseReceipt: false,
        hasExpenseReceipt: false,
        docBridgeMap: {{ Js::from($pendingDocPayloads) }},
        docBridge: {
            document_id: null,
            document_number: '',
            title: '',
            approved_budget: 0,
            year: {{ $year }},
            month: {{ $month }},
            items: []
        },
        init() {
            const urlParams = new URLSearchParams(window.location.search);
            const recordDoc = urlParams.get('record_doc');
            if (recordDoc && this.docBridgeMap && this.docBridgeMap[recordDoc]) {
                this.openDocumentBridge(this.docBridgeMap[recordDoc]);
            }
        },
        openDocumentBridge(payload) {
            if (!payload) return;
            const clonedItems = (payload.items || []).map(row => ({
                include: true,
                expense_date: row.expense_date || '{{ $defaultFormDate }}',
                category: row.category || '{{ $categories[0] }}',
                title: row.title || '',
                description: row.description || '',
                unit_cost: Math.round(Number(row.unit_cost || 0)),
                quantity: Number(row.quantity || 1),
                person_name: row.person_name || '',
                project_name: row.project_name || ''
            }));
            this.docBridge = {
                document_id: payload.document_id,
                document_number: payload.document_number,
                title: payload.title,
                approved_budget: Number(payload.approved_budget || 0),
                year: {{ $year }},
                month: {{ $month }},
                items: clonedItems
            };
            this.showDocBridgeModal = true;
        },
        addDocBridgeItem() {
            this.docBridge.items.push({
                include: true,
                expense_date: '{{ $defaultFormDate }}',
                category: '{{ $categories[0] }}',
                title: '',
                description: this.docBridge.document_number || '',
                unit_cost: 0,
                quantity: 1,
                person_name: '',
                project_name: ''
            });
        },
        docBridgeSelectedTotal() {
            return (this.docBridge.items || []).reduce((sum, r) => {
                if (!r.include) return sum;
                const cost = Number(String(r.unit_cost || 0).replace(/[^\d]/g, '')) || 0;
                const qty = Math.max(1, Number(r.quantity || 1));
                return sum + (cost * qty);
            }, 0);
        },
        setCurrencyInput(refEl, numericVal) {
            if (!refEl) return;
            const raw = numericVal ? String(Math.round(Number(numericVal))) : '';
            refEl.value = raw;
            if (refEl.dataset.currencyInit === 'true') {
                refEl.dispatchEvent(new Event('input', { bubbles: true }));
            } else {
                const siblingHidden = refEl.nextElementSibling;
                if (siblingHidden && siblingHidden.type === 'hidden') {
                    siblingHidden.value = raw;
                }
            }
        },
        openNewTopup() {
            this.editingTopupId = null;
            this.topupTargetYear = {{ $year }};
            this.topupTargetMonth = {{ $month }};
            this.topupDate = '{{ $defaultFormDate }}';
            this.topupDescription = '{{ __('Anggaran Masuk') }}';
            this.topupNotes = '';
            this.topupBudgetId = '';
            this.removeTopupAttachment = false;
            this.hasTopupAttachment = false;
            this.showTopupModal = true;
            this.$nextTick(() => this.setCurrencyInput(this.$refs.topupAmountInput, ''));
        },
        openEditTopup(item) {
            this.editingTopupId = item.id;
            this.topupTargetYear = {{ $year }};
            this.topupTargetMonth = {{ $month }};
            this.topupDate = item.topup_date;
            this.topupDescription = item.description;
            this.topupNotes = item.notes || '';
            this.topupBudgetId = item.budget_id ? String(item.budget_id) : '';
            this.removeTopupAttachment = false;
            this.hasTopupAttachment = !!item.has_attachment;
            this.showTopupModal = true;
            this.$nextTick(() => this.setCurrencyInput(this.$refs.topupAmountInput, item.amount));
        },
        openNewExpense() {
            this.editingExpenseId = null;
            this.expenseTargetYear = {{ $year }};
            this.expenseTargetMonth = {{ $month }};
            this.expenseDate = '{{ $defaultFormDate }}';
            this.expenseCategory = '{{ $categories[0] }}';
            this.expenseTitle = '';
            this.expenseDescription = '';
            this.expenseQty = 1;
            this.expensePerson = '';
            this.expenseProject = '';
            this.removeExpenseReceipt = false;
            this.hasExpenseReceipt = false;
            this.showExpenseModal = true;
            this.$nextTick(() => this.setCurrencyInput(this.$refs.expenseCostInput, ''));
        },
        openEditExpense(item) {
            this.editingExpenseId = item.id;
            this.expenseTargetYear = {{ $year }};
            this.expenseTargetMonth = {{ $month }};
            this.expenseDate = item.expense_date;
            this.expenseCategory = item.category;
            this.expenseTitle = item.title;
            this.expenseDescription = item.description || '';
            this.expenseQty = item.quantity;
            this.expensePerson = item.person_name;
            this.expenseProject = item.project_name;
            this.removeExpenseReceipt = false;
            this.hasExpenseReceipt = !!item.has_receipt;
            this.showExpenseModal = true;
            this.$nextTick(() => this.setCurrencyInput(this.$refs.expenseCostInput, item.unit_cost));
        }
    }" class="space-y-6">

        {{-- Filter & Action Toolbar --}}
        <x-ui.card>
            <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                <form action="{{ route('reports.bpd.index') }}" method="GET" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="mode" value="{{ $mode }}">

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('Tahun') }}</label>
                        <select name="year" onchange="this.form.submit()"
                            class="h-10 min-w-[92px] rounded-xl border border-gray-300 bg-white pl-3 pr-8 text-sm text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            @foreach($availableYears as $yr)
                                <option value="{{ $yr }}" {{ (int) $yr === $year ? 'selected' : '' }}>{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if($mode === 'monthly')
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('Bulan') }}</label>
                            <select name="month" onchange="this.form.submit()"
                                class="h-10 min-w-[145px] rounded-xl border border-gray-300 bg-white pl-3 pr-8 text-sm text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                @for($m = 1; $m <= 12; $m++)
                                    <option value="{{ $m }}" {{ $m === $month ? 'selected' : '' }}>{{ \App\Models\BpdPeriod::monthName($m) }}</option>
                                @endfor
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('Project') }}</label>
                            <select name="project"
                                class="h-10 rounded-xl border border-gray-300 bg-white pl-3 pr-8 text-sm text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                <option value="">{{ __('Semua Project') }}</option>
                                @foreach($monthly['available_projects'] as $proj)
                                    <option value="{{ $proj }}" {{ request('project') === $proj ? 'selected' : '' }}>{{ $proj }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('Kategori') }}</label>
                            <select name="category"
                                class="h-10 rounded-xl border border-gray-300 bg-white pl-3 pr-8 text-sm text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                <option value="">{{ __('Semua Kategori') }}</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat }}" {{ request('category') === $cat ? 'selected' : '' }}>{{ __($cat) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('Cari') }}</label>
                            <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('Personil, akomodasi, ket...') }}"
                                class="h-10 w-48 rounded-xl border border-gray-300 bg-white px-3 text-sm text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        </div>

                        <x-ui.button type="submit" variant="secondary" size="sm">{{ __('Terapkan Filter') }}</x-ui.button>

                        @if(request()->filled('project') || request()->filled('category') || request()->filled('search'))
                            <a href="{{ route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $month]) }}"
                                class="inline-flex h-9 items-center rounded-xl px-3 text-xs font-semibold text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800">
                                {{ __('Reset') }}
                            </a>
                        @endif
                    @endif
                </form>

                @if($mode === 'monthly' && $canManageBpd)
                    <div class="flex flex-wrap items-center gap-2">
                        @if(!$isClosed)
                            <x-ui.button type="button" @click="openNewExpense()" icon="plus-circle" size="sm">
                                {{ __('Tambah Pengeluaran') }}
                            </x-ui.button>
                            <x-ui.button type="button" @click="openNewTopup()" variant="secondary" icon="banknotes" size="sm">
                                {{ __('Tambah Anggaran') }}
                            </x-ui.button>
                            <x-ui.button type="button" @click="showImportModal = true" variant="secondary" icon="arrow-down-tray" size="sm">
                                {{ __('Impor Excel') }}
                            </x-ui.button>
                            <x-ui.button type="button" @click="showPeriodModal = true" variant="secondary" icon="adjustments-horizontal" size="sm">
                                {{ __('Saldo Awal') }}
                            </x-ui.button>
                        @endif

                        @if($period)
                            <form action="{{ route('reports.bpd.period.toggle-lock', $period) }}" method="POST" class="inline"
                                data-confirm-message="{{ $isClosed ? __('Buka kembali kunci periode :period agar data dapat diubah?', ['period' => $period->period_label]) : __('Tutup buku dan kunci periode :period? Data tidak dapat diubah saat terkunci.', ['period' => $period->period_label]) }}"
                                onsubmit="confirmAction(event, this.dataset.confirmMessage, { isDanger: {{ $isClosed ? 'false' : 'true' }}, plainText: true })">
                                @csrf
                                @method('PATCH')
                                <x-ui.button type="submit" variant="{{ $isClosed ? 'secondary' : 'danger' }}" icon="shield-check" size="sm">
                                    {{ $isClosed ? __('Buka Kunci') : __('Tutup Buku') }}
                                </x-ui.button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        </x-ui.card>

        @if($mode === 'monthly')
            {{-- ===================== MODE BULANAN ===================== --}}
            @if($canManageBpd && $pendingDocsList->isNotEmpty())
                <x-ui.card :padding="false" class="border-l-4 border-l-primary-600">
                    <div class="flex flex-col gap-2 border-b border-gray-200 bg-primary-50/40 px-5 py-3.5 dark:border-gray-700 dark:bg-primary-900/10 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-center gap-2.5">
                            <x-icon name="document-check" class="h-5 w-5 text-primary-700 dark:text-primary-400" />
                            <div>
                                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">
                                    {{ __('Pengajuan BPD Siap Dicatat') }} ({{ $pendingDocsList->count() }})
                                </h2>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('Dokumen pengajuan dinas bertaut BPD yang telah disetujui dan siap masuk ke buku kas.') }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($pendingDocsList as $pendingRow)
                            @php
                                $pDoc = $pendingRow['document'];
                                $pPayload = $pendingRow['payload'];
                            @endphp
                            <div class="flex flex-col gap-3 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('documents.show', $pDoc) }}" class="text-xs font-bold text-primary-700 hover:underline dark:text-primary-400">
                                            {{ $pDoc->document_number }}
                                        </a>
                                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ $pDoc->title }}</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $pDoc->user?->name ?? '-' }} ({{ $pDoc->department ?? '-' }}) •
                                        {{ __('Nominal Disetujui:') }} <strong class="text-gray-800 dark:text-gray-200">{{ $fmtRp($pPayload['approved_budget']) }}</strong> •
                                        {{ count($pPayload['items']) }} {{ __('baris rincian') }}
                                    </p>
                                </div>
                                <div class="shrink-0">
                                    <x-ui.button type="button" size="sm" icon="arrow-down-tray"
                                        @click="openDocumentBridge(docBridgeMap['{{ $pDoc->id }}'])">
                                        {{ __('Catat ke BPD') }}
                                    </x-ui.button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <x-ui.card class="p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Anggaran Masuk') }}</p>
                    <p class="mt-1.5 text-xl font-bold text-gray-900 dark:text-white">{{ $fmtRp($summary['opening_balance']) }}</p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ ($period && $period->manual_opening_balance !== null) ? __('Saldo Awal Manual') : __('Carry-Over Bulan Lalu') }}
                    </p>
                </x-ui.card>

                <x-ui.card class="p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Penambahan Anggaran') }}</p>
                    <p class="mt-1.5 text-xl font-bold text-gray-900 dark:text-white">{{ $fmtRp($summary['total_topup']) }}</p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ $summary['topup_count'] }} {{ __('catatan anggaran masuk') }}
                    </p>
                </x-ui.card>

                <x-ui.card class="p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Total Pemasukan') }}</p>
                    <p class="mt-1.5 text-xl font-bold text-gray-900 dark:text-white">{{ $fmtRp($summary['total_income']) }}</p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('Saldo Awal + Penambahan') }}
                    </p>
                </x-ui.card>

                <x-ui.card class="p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Anggaran Keluar') }}</p>
                    <p class="mt-1.5 text-xl font-bold text-primary-700 dark:text-primary-400">{{ $fmtRp($summary['total_expense']) }}</p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ $summary['expense_count'] }} {{ __('item pengeluaran') }}
                    </p>
                </x-ui.card>

                <x-ui.card class="p-5 border-l-4 {{ $summary['closing_balance'] < 0 ? 'border-l-danger-600' : 'border-l-primary-600' }}">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Sisa Anggaran') }}</p>
                        @if($summary['closing_balance'] < 0)
                            <x-ui.badge status="red">{{ __('Defisit') }}</x-ui.badge>
                        @endif
                    </div>
                    <p class="mt-1.5 text-xl font-bold {{ $summary['closing_balance'] < 0 ? 'text-danger-600' : 'text-gray-900 dark:text-white' }}">
                        {{ $fmtRp($summary['closing_balance']) }}
                    </p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('Saldo otomatis ke bulan berikutnya') }}
                    </p>
                </x-ui.card>
            </div>

            {{-- Penambahan Anggaran (Top-Up & Bukti Transfer) --}}
            <x-ui.card :padding="false">
                <div class="flex flex-col gap-2 border-b border-gray-200 px-5 py-4 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Tambahan Anggaran — :period', ['period' => $monthly['period_label']]) }}</h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Catatan dana masuk beserta bukti transfer/setor bank yang tersimpan aman.') }}</p>
                    </div>
                    @if($canManageBpd && !$isClosed)
                        <x-ui.button type="button" @click="openNewTopup()" variant="secondary" size="sm" icon="plus">
                            {{ __('Catat Top-Up') }}
                        </x-ui.button>
                    @endif
                </div>

                @if($monthly['topups']->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-800/60">
                                <tr>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Tanggal') }}</th>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Keterangan') }}</th>
                                    <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Nominal') }}</th>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Catatan') }}</th>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Bukti Transfer') }}</th>
                                    @if($canManageBpd && !$isClosed)
                                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Aksi') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-700 dark:bg-gray-900">
                                @foreach($monthly['topups'] as $topup)
                                    <tr>
                                        <td class="whitespace-nowrap px-5 py-3 text-gray-700 dark:text-gray-300">{{ $topup->topup_date?->format('d/m/Y') }}</td>
                                        <td class="px-5 py-3 font-medium text-gray-900 dark:text-white">
                                            <div>{{ $topup->description }}</div>
                                            @if(!empty($topup->budget_id) && $topup->relationLoaded('budget') && $topup->budget)
                                                <span class="mt-0.5 inline-flex items-center rounded-md border border-gray-200 bg-gray-50 px-1.5 py-0.5 text-[10px] font-semibold text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                                    {{ __('Budget:') }} {{ $topup->budget->code }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-5 py-3 text-right font-semibold text-gray-900 dark:text-white">{{ $fmtRp($topup->amount) }}</td>
                                        <td class="px-5 py-3 text-xs text-gray-500 dark:text-gray-400">{{ $topup->notes ?: '-' }}</td>
                                        <td class="whitespace-nowrap px-5 py-3">
                                            @if($topup->attachment_path)
                                                <a href="{{ route('reports.bpd.topups.attachment', $topup) }}" target="_blank"
                                                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-1 text-xs font-medium text-primary-700 hover:bg-primary-50 dark:border-gray-700 dark:bg-gray-800 dark:text-primary-400">
                                                    <x-icon name="paper-clip" class="h-3.5 w-3.5" />
                                                    <span>{{ __('Lihat Bukti') }}</span>
                                                </a>
                                            @else
                                                <span class="text-xs text-gray-400">-</span>
                                            @endif
                                        </td>
                                        @if($canManageBpd && !$isClosed)
                                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                                <div class="inline-flex items-center gap-2">
                                                    <button type="button"
                                                        @click="openEditTopup({{ Js::from([
                                                            'id' => $topup->id,
                                                            'topup_date' => $topup->topup_date?->format('Y-m-d'),
                                                            'amount' => (float) $topup->amount,
                                                            'description' => $topup->description,
                                                            'notes' => $topup->notes,
                                                            'budget_id' => $topup->budget_id ?? null,
                                                            'has_attachment' => (bool) $topup->attachment_path,
                                                        ]) }})"
                                                        class="text-xs font-semibold text-primary-700 hover:text-primary-900 dark:text-primary-400">
                                                        {{ __('Edit') }}
                                                    </button>
                                                    <form action="{{ route('reports.bpd.topups.destroy', $topup) }}" method="POST" class="inline"
                                                        data-confirm-message="{{ __('Hapus catatan tambahan anggaran ini? Saldo periode berikutnya akan dihitung ulang.') }}"
                                                        onsubmit="confirmAction(event, this.dataset.confirmMessage, { isDanger: true, plainText: true })">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-xs font-semibold text-danger-600 hover:text-danger-800 dark:text-danger-400">
                                                            {{ __('Hapus') }}
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-gray-50 font-semibold dark:bg-gray-800">
                                <tr>
                                    <td colspan="2" class="px-5 py-3 text-right text-xs uppercase text-gray-600 dark:text-gray-300">{{ __('Total Penambahan Anggaran') }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right text-gray-900 dark:text-white">{{ $fmtRp($summary['total_topup']) }}</td>
                                    <td colspan="{{ ($canManageBpd && !$isClosed) ? 3 : 2 }}"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @else
                    <div class="px-5 py-6 text-center text-xs text-gray-500 dark:text-gray-400">
                        {{ __('Belum ada penambahan anggaran pada periode ini.') }}
                    </div>
                @endif
            </x-ui.card>

            {{-- Rincian Pengeluaran BPD (Single Source of Truth) --}}
            <x-ui.card :padding="false">
                <div class="flex flex-col gap-2 border-b border-gray-200 px-5 py-4 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Rincian Pengeluaran BPD — :period', ['period' => $monthly['period_label']]) }}</h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Cukup input satu kali. Rekap per project dan saldo akhir periode berikutnya terhitung otomatis.') }}</p>
                    </div>
                    <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        {{ __('Menampilkan') }} {{ $monthly['expenses']->count() }} {{ __('dari') }} {{ $monthly['all_expenses_count'] }} {{ __('baris') }}
                    </span>
                </div>

                @if($monthly['expenses']->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-800/60">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Tanggal') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Akomodasi / Item') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Deskripsi') }}</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Biaya') }}</th>
                                    <th class="px-3 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Jml') }}</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Jumlah') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Keterangan') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Ket Project') }}</th>
                                    <th class="px-3 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Bukti') }}</th>
                                    @if($canManageBpd && !$isClosed)
                                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Aksi') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-700 dark:bg-gray-900">
                                @foreach($monthly['expenses'] as $expense)
                                    <tr class="hover:bg-gray-50/80 dark:hover:bg-gray-800/60">
                                        <td class="whitespace-nowrap px-4 py-3 text-xs text-gray-600 dark:text-gray-300">{{ $expense->expense_date?->format('d/m/Y') }}</td>
                                        <td class="px-4 py-3">
                                            <div class="font-medium text-gray-900 dark:text-white">{{ $expense->title }}</div>
                                            <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                                                <span>{{ __($expense->category) }}</span>
                                                @if(!empty($expense->document_id) && $expense->relationLoaded('document') && $expense->document)
                                                    <a href="{{ route('documents.show', $expense->document_id) }}"
                                                        class="inline-flex items-center rounded border border-gray-200 bg-gray-50 px-1.5 py-0.2 text-[10px] font-semibold text-primary-700 hover:underline dark:border-gray-700 dark:bg-gray-800 dark:text-primary-400">
                                                        {{ $expense->document->document_number }}
                                                    </a>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ $expense->description ?: '-' }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700 dark:text-gray-300">{{ number_format((float) $expense->unit_cost, 0, ',', '.') }}</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-center text-gray-700 dark:text-gray-300">{{ $expense->quantity }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-gray-900 dark:text-white">{{ number_format((float) $expense->total_amount, 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ $expense->person_name }}</td>
                                        <td class="px-4 py-3">
                                            <a href="{{ route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $month, 'project' => $expense->project_name]) }}"
                                                class="inline-flex rounded-lg border border-gray-200 bg-gray-50 px-2 py-0.5 text-xs font-medium text-gray-700 hover:border-primary-200 hover:bg-primary-50 hover:text-primary-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                                {{ $expense->project_name }}
                                            </a>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-center">
                                            @if($expense->receipt_path)
                                                <a href="{{ route('reports.bpd.expenses.receipt', $expense) }}" target="_blank"
                                                    class="inline-flex items-center justify-center rounded-lg border border-gray-200 p-1.5 text-primary-700 hover:bg-primary-50 dark:border-gray-700 dark:text-primary-400"
                                                    title="{{ __('Lihat Bukti') }}">
                                                    <x-icon name="paper-clip" class="h-4 w-4" />
                                                </a>
                                            @else
                                                <span class="text-xs text-gray-400">-</span>
                                            @endif
                                        </td>
                                        @if($canManageBpd && !$isClosed)
                                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                                <div class="inline-flex items-center gap-2">
                                                    <button type="button"
                                                        @click="openEditExpense({{ Js::from([
                                                            'id' => $expense->id,
                                                            'category' => $expense->category,
                                                            'title' => $expense->title,
                                                            'description' => $expense->description,
                                                            'unit_cost' => (float) $expense->unit_cost,
                                                            'quantity' => (int) $expense->quantity,
                                                            'person_name' => $expense->person_name,
                                                            'expense_date' => $expense->expense_date?->format('Y-m-d'),
                                                            'project_name' => $expense->project_name,
                                                            'has_receipt' => (bool) $expense->receipt_path,
                                                        ]) }})"
                                                        class="text-xs font-semibold text-primary-700 hover:text-primary-900 dark:text-primary-400">
                                                        {{ __('Edit') }}
                                                    </button>
                                                    <form action="{{ route('reports.bpd.expenses.destroy', $expense) }}" method="POST" class="inline"
                                                        data-confirm-message="{{ __('Hapus item pengeluaran :title?', ['title' => $expense->title]) }}"
                                                        onsubmit="confirmAction(event, this.dataset.confirmMessage, { isDanger: true, plainText: true })">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-xs font-semibold text-danger-600 hover:text-danger-800 dark:text-danger-400">
                                                            {{ __('Hapus') }}
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-gray-50 font-semibold dark:bg-gray-800">
                                <tr>
                                    <td colspan="5" class="px-4 py-3 text-right text-xs uppercase text-gray-600 dark:text-gray-300">
                                        {{ (request()->filled('project') || request()->filled('category') || request()->filled('search')) ? __('Total Terfilter') : __('Total Pengeluaran Bulan Ini') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-primary-700 dark:text-primary-400">{{ $fmtRp($monthly['filtered_expense_total']) }}</td>
                                    <td colspan="{{ ($canManageBpd && !$isClosed) ? 4 : 3 }}"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @else
                    <div class="px-5 py-12 text-center">
                        <x-icon name="document-text" class="mx-auto mb-3 h-10 w-10 text-gray-300 dark:text-gray-600" />
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ __('Belum ada data pengeluaran BPD untuk periode ini.') }}</p>
                        @if($canManageBpd && !$isClosed)
                            <div class="mt-4 flex flex-wrap justify-center gap-2">
                                <x-ui.button type="button" @click="openNewExpense()" size="sm" icon="plus">{{ __('Tambah Pengeluaran') }}</x-ui.button>
                                <x-ui.button type="button" @click="showImportModal = true" variant="secondary" size="sm" icon="arrow-down-tray">{{ __('Impor dari Excel') }}</x-ui.button>
                            </div>
                        @endif
                    </div>
                @endif
            </x-ui.card>

            {{-- Rekap Otomatis per Project & per Kategori --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <x-ui.card :padding="false">
                    <div class="border-b border-gray-200 px-5 py-4 dark:border-gray-700">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Rekapitulasi Otomatis per Project') }}</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Klik nama project untuk menyaring rincian pengeluaran.') }}</p>
                    </div>
                    <div class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($monthly['project_summary'] as $proj)
                            <a href="{{ route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $month, 'project' => $proj['project_name']]) }}"
                                class="flex items-center justify-between px-5 py-3 text-sm transition hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                <div>
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $proj['project_name'] }}</span>
                                    <span class="ml-2 text-xs text-gray-500">({{ $proj['count'] }} {{ __('item') }})</span>
                                </div>
                                <span class="font-semibold text-gray-900 dark:text-white">{{ $fmtRp($proj['total_amount']) }}</span>
                            </a>
                        @empty
                            <div class="px-5 py-6 text-center text-xs text-gray-500">{{ __('Belum ada data project.') }}</div>
                        @endforelse
                    </div>
                </x-ui.card>

                <x-ui.card :padding="false">
                    <div class="border-b border-gray-200 px-5 py-4 dark:border-gray-700">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Rekapitulasi per Kategori Biaya') }}</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Distribusi realisasi berdasarkan komponen perjalanan dinas.') }}</p>
                    </div>
                    <div class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($monthly['category_summary'] as $catRow)
                            @php
                                $pct = $summary['total_expense'] > 0 ? round(($catRow['total_amount'] / $summary['total_expense']) * 100, 1) : 0;
                            @endphp
                            <div class="px-5 py-3">
                                <div class="flex items-center justify-between text-sm">
                                    <div>
                                        <span class="font-medium text-gray-900 dark:text-white">{{ __($catRow['category']) }}</span>
                                        <span class="ml-2 text-xs text-gray-500">({{ $catRow['count'] }} {{ __('item') }} / {{ $pct }}%)</span>
                                    </div>
                                    <span class="font-semibold text-gray-900 dark:text-white">{{ $fmtRp($catRow['total_amount']) }}</span>
                                </div>
                                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                    <div class="h-full rounded-full bg-primary-600" style="width: {{ min(100, $pct) }}%"></div>
                                </div>
                            </div>
                        @empty
                            <div class="px-5 py-6 text-center text-xs text-gray-500">{{ __('Belum ada data kategori.') }}</div>
                        @endforelse
                    </div>
                </x-ui.card>
            </div>
        @else
            {{-- ===================== MODE TAHUNAN ===================== --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.card class="p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Saldo Awal Tahun :year', ['year' => $year]) }}</p>
                    <p class="mt-1.5 text-xl font-bold text-gray-900 dark:text-white">{{ $fmtRp($annualSummary['opening_balance']) }}</p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ $annualSummary['manual_adjustment'] != 0 ? __('Penyesuaian saldo manual: :amt', ['amt' => $fmtRp($annualSummary['manual_adjustment'])]) : __('Carry-Over awal periode tahunan') }}
                    </p>
                </x-ui.card>

                <x-ui.card class="p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Total Penambahan Anggaran') }}</p>
                    <p class="mt-1.5 text-xl font-bold text-gray-900 dark:text-white">{{ $fmtRp($annualSummary['total_topup']) }}</p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('Akumulasi top-up sepanjang :year', ['year' => $year]) }}</p>
                </x-ui.card>

                <x-ui.card class="p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Total Pengeluaran BPD') }}</p>
                    <p class="mt-1.5 text-xl font-bold text-primary-700 dark:text-primary-400">{{ $fmtRp($annualSummary['total_expense']) }}</p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ $annualSummary['total_transactions'] }} {{ __('transaksi pada :cnt bulan aktif', ['cnt' => $annualSummary['active_months']]) }}
                    </p>
                </x-ui.card>

                <x-ui.card class="p-5 border-l-4 {{ $annualSummary['closing_balance'] < 0 ? 'border-l-danger-600' : 'border-l-primary-600' }}">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Saldo Akhir Desember :year', ['year' => $year]) }}</p>
                    <p class="mt-1.5 text-xl font-bold {{ $annualSummary['closing_balance'] < 0 ? 'text-danger-600' : 'text-gray-900 dark:text-white' }}">
                        {{ $fmtRp($annualSummary['closing_balance']) }}
                    </p>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('Rata-rata/bulan aktif:') }} {{ $fmtRp($annualSummary['avg_monthly_expense']) }}</p>
                </x-ui.card>
            </div>

            <x-ui.card :padding="false">
                <div class="border-b border-gray-200 px-5 py-4 dark:border-gray-700">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Rekapitulasi BPD Tahunan (12 Bulan) — Tahun :year', ['year' => $year]) }}</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Kontinuitas saldo dari Januari hingga Desember. Klik bulan untuk membuka rincian bulanan.') }}</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-800/60">
                            <tr>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Bulan') }}</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Status') }}</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Saldo Awal') }}</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Penambahan') }}</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Total Pemasukan') }}</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Pengeluaran') }}</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Sisa Akhir') }}</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Transaksi') }}</th>
                                <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Aksi') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-700 dark:bg-gray-900">
                            @foreach($annual['months'] as $row)
                                <tr class="hover:bg-gray-50/80 dark:hover:bg-gray-800/60 {{ !$row['exists'] ? 'opacity-70' : '' }}">
                                    <td class="whitespace-nowrap px-5 py-3 font-medium text-gray-900 dark:text-white">{{ __($row['month_name']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        @if(!$row['exists'])
                                            <x-ui.badge status="gray">{{ __('Belum Ada') }}</x-ui.badge>
                                        @elseif($row['status'] === 'closed')
                                            <x-ui.badge status="red">{{ __('Terkunci') }}</x-ui.badge>
                                        @else
                                            <x-ui.badge status="green">{{ __('Terbuka') }}</x-ui.badge>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700 dark:text-gray-300">{{ $fmtRp($row['opening_balance']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700 dark:text-gray-300">{{ $fmtRp($row['total_topup']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700 dark:text-gray-300">{{ $fmtRp($row['total_income']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-primary-700 dark:text-primary-400">{{ $fmtRp($row['total_expense']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold {{ $row['closing_balance'] < 0 ? 'text-danger-600' : 'text-gray-900 dark:text-white' }}">
                                        {{ $fmtRp($row['closing_balance']) }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-center text-xs text-gray-500">{{ $row['expenses_count'] }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">
                                        <a href="{{ route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $row['month']]) }}"
                                            class="text-xs font-semibold text-primary-700 hover:text-primary-900 dark:text-primary-400">
                                            {{ __('Detail') }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-gray-50 font-semibold dark:bg-gray-800">
                            <tr>
                                <td colspan="2" class="px-5 py-3 text-xs uppercase text-gray-700 dark:text-gray-200">{{ __('Total Tahun :year', ['year' => $year]) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-gray-700 dark:text-gray-200">{{ $fmtRp($annualSummary['opening_balance']) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-gray-900 dark:text-white">{{ $fmtRp($annualSummary['total_topup']) }}</td>
                                <td class="px-4 py-3"></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-primary-700 dark:text-primary-400">{{ $fmtRp($annualSummary['total_expense']) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-gray-900 dark:text-white">{{ $fmtRp($annualSummary['closing_balance']) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-center text-xs text-gray-600">{{ $annualSummary['total_transactions'] }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </x-ui.card>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <x-ui.card :padding="false">
                    <div class="border-b border-gray-200 px-5 py-4 dark:border-gray-700">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Rekap Tahunan per Project — :year', ['year' => $year]) }}</h3>
                    </div>
                    <div class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($annual['project_summary'] as $proj)
                            <div class="flex items-center justify-between px-5 py-3 text-sm">
                                <div>
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $proj['project_name'] }}</span>
                                    <span class="ml-2 text-xs text-gray-500">({{ $proj['count'] }} {{ __('item') }})</span>
                                </div>
                                <span class="font-semibold text-gray-900 dark:text-white">{{ $fmtRp($proj['total_amount']) }}</span>
                            </div>
                        @empty
                            <div class="px-5 py-6 text-center text-xs text-gray-500">{{ __('Belum ada data project pada tahun ini.') }}</div>
                        @endforelse
                    </div>
                </x-ui.card>

                <x-ui.card :padding="false">
                    <div class="border-b border-gray-200 px-5 py-4 dark:border-gray-700">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ __('Rekap Tahunan per Kategori — :year', ['year' => $year]) }}</h3>
                    </div>
                    <div class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($annual['category_summary'] as $catRow)
                            <div class="flex items-center justify-between px-5 py-3 text-sm">
                                <div>
                                    <span class="font-medium text-gray-900 dark:text-white">{{ __($catRow['category']) }}</span>
                                    <span class="ml-2 text-xs text-gray-500">({{ $catRow['count'] }} {{ __('item') }})</span>
                                </div>
                                <span class="font-semibold text-gray-900 dark:text-white">{{ $fmtRp($catRow['total_amount']) }}</span>
                            </div>
                        @empty
                            <div class="px-5 py-6 text-center text-xs text-gray-500">{{ __('Belum ada data kategori pada tahun ini.') }}</div>
                        @endforelse
                    </div>
                </x-ui.card>
            </div>
        @endif

        {{-- ===================== MODALS (Hanya untuk manage-bpd-report) ===================== --}}
        @if($canManageBpd)
            {{-- Modal 1: Saldo Awal Manual & Catatan Periode --}}
            <template x-teleport="body">
            <div x-show="showPeriodModal" x-cloak class="fixed inset-0 z-[9998] flex items-center justify-center bg-gray-950/75 p-4" @click.self="showPeriodModal = false">
                <div class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-6 shadow-lg dark:border-gray-700 dark:bg-gray-900" @click.stop>
                    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-3 dark:border-gray-700">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">{{ __('Pengaturan Saldo Awal — :period', ['period' => $monthly['period_label']]) }}</h3>
                        <button type="button" @click="showPeriodModal = false" class="text-gray-400 hover:text-gray-600"><x-icon name="x-mark" class="h-5 w-5" /></button>
                    </div>
                    <form action="{{ route('reports.bpd.period.store') }}" method="POST" class="space-y-4">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="month" value="{{ $month }}">

                        <div class="rounded-xl border border-gray-200 bg-gray-50 p-3 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                            {{ __('Carry-over otomatis dari bulan sebelumnya:') }}
                            <strong class="text-gray-900 dark:text-white">{{ $fmtRp($monthly['projected_opening']) }}</strong>
                        </div>

                        <label class="flex items-start gap-2.5 text-sm">
                            <input type="checkbox" name="use_manual_opening" value="1"
                                {{ ($period && $period->manual_opening_balance !== null) ? 'checked' : '' }}
                                class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                            <span class="text-gray-700 dark:text-gray-300">{{ __('Gunakan Saldo Awal Manual (khusus jika mulai migrasi di pertengahan tahun dari Excel lama)') }}</span>
                        </label>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Nominal Saldo Awal Manual (Rp)') }}</label>
                            <input type="text" name="manual_opening_balance"
                                value="{{ $period && $period->manual_opening_balance !== null ? number_format((float) $period->manual_opening_balance, 0, ',', '.') : '' }}"
                                placeholder="{{ __('Contoh: 17.633.028 atau -500.000') }}"
                                class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Catatan Periode') }}</label>
                            <textarea name="notes" rows="2" class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-800 dark:text-white">{{ $period->notes ?? '' }}</textarea>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="secondary" @click="showPeriodModal = false">{{ __('Batal') }}</x-ui.button>
                            <x-ui.button type="submit">{{ __('Simpan') }}</x-ui.button>
                        </div>
                    </form>
                </div>
            </div>
            </template>

            {{-- Modal 2: Tambah / Edit Top-Up --}}
            <template x-teleport="body">
            <div x-show="showTopupModal" x-cloak class="fixed inset-0 z-[9998] flex items-center justify-center bg-gray-950/75 p-4" @click.self="showTopupModal = false">
                <div class="w-full max-w-lg rounded-2xl border border-gray-200 bg-white p-6 shadow-lg dark:border-gray-700 dark:bg-gray-900" @click.stop>
                    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-3 dark:border-gray-700">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white" x-text="editingTopupId ? '{{ __('Edit Penambahan Anggaran') }}' : '{{ __('Tambah Penambahan Anggaran (Top-Up)') }}'"></h3>
                        <button type="button" @click="showTopupModal = false" class="text-gray-400 hover:text-gray-600"><x-icon name="x-mark" class="h-5 w-5" /></button>
                    </div>
                    <form :action="editingTopupId ? '{{ url('/reports/bpd/topups') }}/' + editingTopupId : '{{ route('reports.bpd.topups.store') }}'"
                        method="POST" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        <template x-if="editingTopupId"><input type="hidden" name="_method" value="PUT"></template>
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="month" value="{{ $month }}">

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Tanggal Top-Up') }} <span class="text-danger-500">*</span></label>
                                <input type="date" name="topup_date" x-model="topupDate" required
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Nominal (Rp)') }} <span class="text-danger-500">*</span></label>
                                <input type="text" x-ref="topupAmountInput" name="amount" required
                                    class="currency-input block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Keterangan') }} <span class="text-danger-500">*</span></label>
                            <input type="text" name="description" x-model="topupDescription" required placeholder="{{ __('Contoh: Anggaran Masuk / Transfer BRI') }}"
                                class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Catatan Tambahan') }}</label>
                            <input type="text" name="notes" x-model="topupNotes" placeholder="{{ __('Opsional: nomor referensi atau nama bank') }}"
                                class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        </div>

                        @if($budgetsList->isNotEmpty())
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Sumber Budget Finance (Opsional)') }}</label>
                                <select name="budget_id" x-model="topupBudgetId"
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                    <option value="">{{ __('Tanpa Tautan Budget (Stand-alone)') }}</option>
                                    @foreach($budgetsList as $bItem)
                                        <option value="{{ $bItem->id }}">
                                            {{ $bItem->code }} — {{ $bItem->name }} ({{ $bItem->department }}, {{ $bItem->fiscal_year }})
                                        </option>
                                    @endforeach
                                </select>
                                <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ __('Jika dipilih, nominal top-up otomatis dicatat sebagai realisasi pada Budget Finance terkait.') }}</p>
                            </div>
                        @endif

                        <div x-show="editingTopupId" class="grid grid-cols-2 gap-4 rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/60">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-gray-600 dark:text-gray-300">{{ __('Periode Bulan') }}</label>
                                <select name="target_month" x-model="topupTargetMonth" :disabled="!editingTopupId"
                                    class="block w-full rounded-lg border border-gray-300 bg-white pl-2.5 pr-8 py-2 text-xs text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                    @for($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}">{{ \App\Models\BpdPeriod::monthName($m) }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-gray-600 dark:text-gray-300">{{ __('Periode Tahun') }}</label>
                                <select name="target_year" x-model="topupTargetYear" :disabled="!editingTopupId"
                                    class="block w-full rounded-lg border border-gray-300 bg-white pl-2.5 pr-8 py-2 text-xs text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                    @foreach($availableYears as $yr)
                                        <option value="{{ $yr }}">{{ $yr }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Bukti Transfer / Slip Bank (JPG, PNG, PDF — maks 5MB)') }}</label>
                            <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf"
                                class="block w-full rounded-xl border border-gray-300 bg-gray-50 px-3 py-2 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <template x-if="editingTopupId && hasTopupAttachment">
                                <label class="mt-2 flex items-center gap-2 text-xs text-gray-600 dark:text-gray-400">
                                    <input type="checkbox" name="remove_attachment" value="1" x-model="removeTopupAttachment" class="rounded border-gray-300 text-danger-600">
                                    <span>{{ __('Hapus bukti transfer yang ada') }}</span>
                                </label>
                            </template>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="secondary" @click="showTopupModal = false">{{ __('Batal') }}</x-ui.button>
                            <x-ui.button type="submit">{{ __('Simpan') }}</x-ui.button>
                        </div>
                    </form>
                </div>
            </div>
            </template>

            {{-- Modal 3: Tambah / Edit Pengeluaran BPD --}}
            <template x-teleport="body">
            <div x-show="showExpenseModal" x-cloak class="fixed inset-0 z-[9998] flex items-center justify-center bg-gray-950/75 p-4" @click.self="showExpenseModal = false">
                <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-6 shadow-lg dark:border-gray-700 dark:bg-gray-900" @click.stop>
                    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-3 dark:border-gray-700">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white" x-text="editingExpenseId ? '{{ __('Edit Pengeluaran BPD') }}' : '{{ __('Tambah Pengeluaran BPD') }}'"></h3>
                        <button type="button" @click="showExpenseModal = false" class="text-gray-400 hover:text-gray-600"><x-icon name="x-mark" class="h-5 w-5" /></button>
                    </div>
                    <form :action="editingExpenseId ? '{{ url('/reports/bpd/expenses') }}/' + editingExpenseId : '{{ route('reports.bpd.expenses.store') }}'"
                        method="POST" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        <template x-if="editingExpenseId"><input type="hidden" name="_method" value="PUT"></template>
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="month" value="{{ $month }}">

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Tanggal') }} <span class="text-danger-500">*</span></label>
                                <input type="date" name="expense_date" x-model="expenseDate" required
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Kategori Biaya') }} <span class="text-danger-500">*</span></label>
                                <select name="category" x-model="expenseCategory" required
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                    @foreach($allCategories as $cat)
                                        <option value="{{ $cat }}">{{ __($cat) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Akomodasi / Judul Item') }} <span class="text-danger-500">*</span></label>
                                <input type="text" name="title" x-model="expenseTitle" required placeholder="{{ __('Contoh: BPD 12D11N, Tiket Berangkat, Hotel 6 Malam') }}"
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Deskripsi / Rute / Lokasi') }}</label>
                                <input type="text" name="description" x-model="expenseDescription" placeholder="{{ __('Contoh: Tabanan Bali, CGK - DPS') }}"
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Biaya Satuan (Rp)') }} <span class="text-danger-500">*</span></label>
                                <input type="text" x-ref="expenseCostInput" name="unit_cost" required
                                    class="currency-input block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Jumlah (Jml)') }} <span class="text-danger-500">*</span></label>
                                <input type="number" name="quantity" x-model="expenseQty" min="1" max="9999" required
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Keterangan / Personil') }} <span class="text-danger-500">*</span></label>
                                <input type="text" name="person_name" x-model="expensePerson" required placeholder="{{ __('Contoh: Teguh Santosa / Team Infra') }}"
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Ket Project') }} <span class="text-danger-500">*</span></label>
                                <input type="text" name="project_name" x-model="expenseProject" required list="bpd-project-list" placeholder="{{ __('Contoh: Mounting SAP Tabanan') }}"
                                    class="block w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                <datalist id="bpd-project-list">
                                    @foreach($monthly['available_projects'] as $projOpt)
                                        <option value="{{ $projOpt }}">
                                    @endforeach
                                </datalist>
                            </div>
                        </div>

                        <div x-show="editingExpenseId" class="grid grid-cols-2 gap-4 rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/60">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-gray-600 dark:text-gray-300">{{ __('Periode Bulan') }}</label>
                                <select name="target_month" x-model="expenseTargetMonth" :disabled="!editingExpenseId"
                                    class="block w-full rounded-lg border border-gray-300 bg-white pl-2.5 pr-8 py-2 text-xs text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                    @for($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}">{{ \App\Models\BpdPeriod::monthName($m) }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-gray-600 dark:text-gray-300">{{ __('Periode Tahun') }}</label>
                                <select name="target_year" x-model="expenseTargetYear" :disabled="!editingExpenseId"
                                    class="block w-full rounded-lg border border-gray-300 bg-white pl-2.5 pr-8 py-2 text-xs text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                    @foreach($availableYears as $yr)
                                        <option value="{{ $yr }}">{{ $yr }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Bukti Struk / Tiket (Opsional: JPG, PNG, PDF — maks 5MB)') }}</label>
                            <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.pdf"
                                class="block w-full rounded-xl border border-gray-300 bg-gray-50 px-3 py-2 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <template x-if="editingExpenseId && hasExpenseReceipt">
                                <label class="mt-2 flex items-center gap-2 text-xs text-gray-600 dark:text-gray-400">
                                    <input type="checkbox" name="remove_receipt" value="1" x-model="removeExpenseReceipt" class="rounded border-gray-300 text-danger-600">
                                    <span>{{ __('Hapus bukti struk yang ada') }}</span>
                                </label>
                            </template>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="secondary" @click="showExpenseModal = false">{{ __('Batal') }}</x-ui.button>
                            <x-ui.button type="submit">{{ __('Simpan') }}</x-ui.button>
                        </div>
                    </form>
                </div>
            </div>
            </template>

            {{-- Modal 4: Impor Excel BPD --}}
            <template x-teleport="body">
            <div x-show="showImportModal" x-cloak class="fixed inset-0 z-[9998] flex items-center justify-center bg-gray-950/75 p-4" @click.self="showImportModal = false">
                <div class="w-full max-w-lg rounded-2xl border border-gray-200 bg-white p-6 shadow-lg dark:border-gray-700 dark:bg-gray-900" @click.stop>
                    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-3 dark:border-gray-700">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">{{ __('Impor Pengeluaran BPD dari Excel — :period', ['period' => $monthly['period_label']]) }}</h3>
                        <button type="button" @click="showImportModal = false" class="text-gray-400 hover:text-gray-600"><x-icon name="x-mark" class="h-5 w-5" /></button>
                    </div>
                    <form action="{{ route('reports.bpd.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="month" value="{{ $month }}">

                        <div class="rounded-xl border border-gray-200 bg-gray-50 p-3.5 text-xs leading-relaxed text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                            <p>{{ __('Unggah file .xlsx atau .csv berisi tabel pengeluaran BPD. Sistem otomatis mengenali header seperti Akomodasi, Deskripsi, Biaya, Jml, Keterangan, Tanggal, dan Ket Project serta mengabaikan baris Total agar data rekap bawah tidak terimpor ganda.') }}</p>
                            <a href="{{ route('reports.bpd.import-template') }}" download class="mt-2 inline-flex items-center gap-1.5 font-semibold text-primary-700 hover:underline dark:text-primary-400">
                                <x-icon name="arrow-down-tray" class="h-3.5 w-3.5" />
                                {{ __('Download Template Import BPD (.xlsx)') }}
                            </a>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Pilih File Excel / CSV') }} <span class="text-danger-500">*</span></label>
                            <input type="file" name="file" required accept=".xlsx,.csv,.txt"
                                class="block w-full rounded-xl border border-gray-300 bg-gray-50 px-3 py-2 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300">
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="secondary" @click="showImportModal = false">{{ __('Batal') }}</x-ui.button>
                            <x-ui.button type="submit">{{ __('Mulai Impor') }}</x-ui.button>
                        </div>
                    </form>
                </div>
            </div>
            </template>

            {{-- Modal 5: Catat Rincian Pengajuan BPD (Dokumen Terintegrasi) --}}
            <template x-teleport="body">
            <div x-show="showDocBridgeModal" x-cloak class="fixed inset-0 z-[9998] flex items-center justify-center bg-gray-950/75 p-4" @click.self="showDocBridgeModal = false">
                <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-6 shadow-lg dark:border-gray-700 dark:bg-gray-900" @click.stop>
                    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-3 dark:border-gray-700">
                        <div>
                            <h3 class="text-base font-bold text-gray-900 dark:text-white">
                                {{ __('Catat Pengajuan ke Laporan BPD') }} — <span x-text="docBridge.document_number"></span>
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400" x-text="docBridge.title"></p>
                        </div>
                        <button type="button" @click="showDocBridgeModal = false" class="text-gray-400 hover:text-gray-600"><x-icon name="x-mark" class="h-5 w-5" /></button>
                    </div>

                    <form :action="'{{ url('/reports/bpd/from-document') }}/' + docBridge.document_id" method="POST" class="space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-gray-50 p-3.5 sm:grid-cols-3 dark:border-gray-700 dark:bg-gray-800/60">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Masuk Periode Bulan') }}</label>
                                <select name="month" x-model="docBridge.month" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                    @for($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}">{{ \App\Models\BpdPeriod::monthName($m) }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Tahun') }}</label>
                                <select name="year" x-model="docBridge.year" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                    @foreach($availableYears as $yr)
                                        <option value="{{ $yr }}">{{ $yr }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex flex-col justify-center">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">{{ __('Nominal Disetujui Dokumen') }}</span>
                                <span class="text-sm font-bold text-primary-700 dark:text-primary-400"
                                    x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(docBridge.approved_budget || 0)"></span>
                            </div>
                        </div>

                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-semibold text-gray-700 dark:text-gray-300">{{ __('Rincian Item yang Akan Dicatat:') }}</p>
                                <button type="button" @click="addDocBridgeItem()" class="text-xs font-semibold text-primary-700 hover:underline dark:text-primary-400">+ {{ __('Tambah Baris') }}</button>
                            </div>

                            <template x-for="(item, idx) in docBridge.items" :key="idx">
                                <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-700">
                                    <div class="mb-2 flex items-center justify-between gap-2">
                                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-gray-800 dark:text-gray-200">
                                            <input type="hidden" :name="`items[${idx}][include]`" value="0">
                                            <input type="checkbox" :name="`items[${idx}][include]`" value="1" x-model="item.include" class="rounded border-gray-300 text-primary-600">
                                            <span>{{ __('Catat Item') }} #<span x-text="idx + 1"></span></span>
                                        </label>
                                        <button type="button" x-show="docBridge.items.length > 1" @click="docBridge.items.splice(idx, 1)" class="text-xs text-danger-600 hover:underline">{{ __('Hapus') }}</button>
                                    </div>
                                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                                        <div>
                                            <label class="mb-0.5 block text-[11px] text-gray-500">{{ __('Akomodasi / Judul') }}</label>
                                            <input type="text" :name="`items[${idx}][title]`" x-model="item.title" required class="block w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                        </div>
                                        <div>
                                            <label class="mb-0.5 block text-[11px] text-gray-500">{{ __('Kategori') }}</label>
                                            <select :name="`items[${idx}][category]`" x-model="item.category" class="block w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                                @foreach($allCategories as $catOpt)
                                                    <option value="{{ $catOpt }}">{{ __($catOpt) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="mb-0.5 block text-[11px] text-gray-500">{{ __('Tanggal') }}</label>
                                            <input type="date" :name="`items[${idx}][expense_date]`" x-model="item.expense_date" required class="block w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                        </div>
                                        <div>
                                            <label class="mb-0.5 block text-[11px] text-gray-500">{{ __('Biaya Satuan (Rp)') }}</label>
                                            <input type="text" :name="`items[${idx}][unit_cost]`" x-model="item.unit_cost" required class="block w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                        </div>
                                        <div>
                                            <label class="mb-0.5 block text-[11px] text-gray-500">{{ __('Jumlah (Jml)') }}</label>
                                            <input type="number" min="1" :name="`items[${idx}][quantity]`" x-model="item.quantity" required class="block w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                        </div>
                                        <div>
                                            <label class="mb-0.5 block text-[11px] text-gray-500">{{ __('Deskripsi') }}</label>
                                            <input type="text" :name="`items[${idx}][description]`" x-model="item.description" class="block w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                        </div>
                                        <div>
                                            <label class="mb-0.5 block text-[11px] text-gray-500">{{ __('Keterangan / Personil') }}</label>
                                            <input type="text" :name="`items[${idx}][person_name]`" x-model="item.person_name" required class="block w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="mb-0.5 block text-[11px] text-gray-500">{{ __('Ket Project') }}</label>
                                            <input type="text" :name="`items[${idx}][project_name]`" x-model="item.project_name" required class="block w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-3 dark:border-gray-700">
                            <p class="text-xs text-gray-600 dark:text-gray-300">
                                {{ __('Total Tercatat:') }}
                                <strong class="text-sm text-primary-700 dark:text-primary-400" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(docBridgeSelectedTotal())"></strong>
                            </p>
                            <div class="flex gap-2">
                                <x-ui.button type="button" variant="secondary" @click="showDocBridgeModal = false">{{ __('Batal') }}</x-ui.button>
                                <x-ui.button type="submit">{{ __('Simpan ke Laporan BPD') }}</x-ui.button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            </template>
        @endif
    </div>
</x-app-layout>
