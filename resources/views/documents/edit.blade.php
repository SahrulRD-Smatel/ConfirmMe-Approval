<x-app-layout>
    <x-slot name="title">Edit Dokumen</x-slot>

    <x-slot name="header">
        <div class="flex items-center gap-4">
            <a href="{{ ($isApproverEdit ?? false) ? route('approvals.show', $document) : route('documents.show', $document) }}"
                class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                <x-icon name="arrow-left" class="w-5 h-5" />
            </a>
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">
                    {{ ($isApproverEdit ?? false) ? __('Penyesuaian Dokumen (Approver)') : __('Edit Dokumen') }}
                </h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ $document->document_number }}
                </p>
            </div>
        </div>
    </x-slot>

    @php
        $metadata = $document->metadata ?? [];
    @endphp

    <form action="{{ route('documents.update', $document) }}" method="POST" enctype="multipart/form-data"
        class="space-y-7" @submit="window.dispatchEvent(new CustomEvent('recompute-totals'))" x-data="{ 
              approvalType: '{{ old('approval_type', $document->approval_type) }}',
              selectedTemplate: {
                  code: '{{ $document->template }}',
                  dynamicFields: {{ Js::from($templates->where('code', $document->template)->first()?->fields['dynamic_fields'] ?? []) }}
              },
              metadata: {{ Js::from($metadata ?: new stdClass) }}
          }">
        @csrf
        @method('PUT')

        @if($isApproverEdit ?? false)
            <div class="flex items-start gap-3 p-4 rounded-2xl bg-amber-50/90 border border-amber-200 text-amber-900 dark:bg-amber-950/30 dark:border-amber-800 dark:text-amber-200">
                <x-icon name="information-circle" class="w-5 h-5 flex-shrink-0 text-amber-600 dark:text-amber-400 mt-0.5" />
                <div class="text-sm">
                    <span class="font-bold">{{ __('Mode Penyesuaian Approver') }}:</span>
                    {{ __('Anda sedang menyesuaikan rincian dokumen sebagai approver/verifikator aktif. Perubahan rincian (seperti tiket atau rincian biaya dinas) akan disimpan dan dicatat dalam riwayat audit dokumen tanpa mengubah urutan workflow.') }}
                </div>
            </div>
        @endif

        @php
            $currentTemplate = $templates->where('code', $document->template)->first();
            $templateName = $currentTemplate ? $currentTemplate->name : match($document->approval_type) {
                'only' => 'Administratif',
                'po' => 'Purchase Order',
                'invoice' => 'Invoice',
                'loan' => 'Employee Loan',
                default => 'Unknown'
            };
        @endphp

        <!-- Selected Module Indicator (Read-Only) -->
        <div class="flex items-center justify-between rounded-3xl border border-gray-200/80 bg-gray-50/80 p-5 shadow-soft dark:border-gray-700/80 dark:bg-gray-900/70">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-gray-200 dark:bg-gray-700 flex items-center justify-center text-gray-500 dark:text-gray-400">
                    <x-icon name="lock-closed" class="w-6 h-6" />
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wider mb-1">Modul Terpilih (Terkunci)</p>
                    <h3 class="text-lg font-bold text-gray-900 dark:text-white">{{ $templateName }}</h3>
                </div>
            </div>
            <div class="text-right hidden sm:block">
                <p class="text-xs text-gray-500 dark:text-gray-400">Jenis Approval</p>
                <p class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase">{{ $document->approval_type }}</p>
            </div>
        </div>

        <!-- Hidden Inputs to preserve the locked values -->
        <input type="hidden" name="approval_type" value="{{ $document->approval_type }}">
        <input type="hidden" name="template" value="{{ $document->template }}">

        <!-- Document Info -->
        <x-ui.card>
            <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">Informasi Dokumen</h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <!-- Title -->
                <div class="md:col-span-2">
                    <label for="title" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                        Judul Dokumen <span class="text-danger-500">*</span>
                    </label>
                    <input type="text" name="title" id="title" value="{{ old('title', $document->title) }}" required
                        class="block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-primary-500/20/10 focus:border-transparent"
                        placeholder="Masukkan judul dokumen">
                    @error('title')
                        <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Priority -->
                <div>
                    <label for="priority" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                        Prioritas <span class="text-danger-500">*</span>
                    </label>
                    <select name="priority" id="priority" required
                        class="block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-primary-500/20/10">
                        <option value="low" {{ old('priority', $document->priority) === 'low' ? 'selected' : '' }}>Rendah
                        </option>
                        <option value="normal" {{ old('priority', $document->priority) === 'normal' ? 'selected' : '' }}>
                            Normal</option>
                        <option value="high" {{ old('priority', $document->priority) === 'high' ? 'selected' : '' }}>
                            Tinggi</option>
                        <option value="urgent" {{ old('priority', $document->priority) === 'urgent' ? 'selected' : '' }}>
                            Urgent</option>
                    </select>
                    @error('priority')
                        <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Description -->
                <div class="md:col-span-2">
                    <label for="description" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                        Deskripsi <span class="text-danger-500">*</span>
                    </label>
                    <textarea name="description" id="description" rows="5" required
                        class="block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-primary-500/20/10 focus:border-transparent"
                        placeholder="Jelaskan detail pengajuan Anda...">{{ old('description', $document->description) }}</textarea>
                    @error('description')
                        <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-ui.card>

        <!-- Type-Specific Fields: APPROVAL ONLY -->
        <div x-show="approvalType === 'only'" x-transition>
            <x-ui.card>
                <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">Detail Dokumen Administratif</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="document_category" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Kategori Dokumen
                        </label>
                        <input type="text" name="document_category" id="document_category" readonly :value="selectedTemplate ? selectedTemplate.code : ''"
                            class="block w-full px-3 py-2 border border-gray-200/80 dark:border-gray-700/80 rounded-xl bg-gray-50/80 dark:bg-gray-800 text-gray-500 dark:text-gray-400 cursor-not-allowed">
                    </div>
                    <div>
                        <label for="effective_date" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Tanggal Berlaku
                        </label>
                        <input type="date" name="effective_date" id="effective_date" value="{{ old('effective_date', $metadata['effective_date'] ?? '') }}"
                            class="block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-primary-500/20/10">
                    </div>
                </div>
            </x-ui.card>
        </div>

        <!-- Type-Specific Fields: PO (Purchase Order) -->
        <div x-show="approvalType === 'po'" x-transition x-data="{
            subtotal: {{ old('subtotal', $metadata['subtotal'] ?? 0) }},
            taxType: '{{ (old('tax_amount', $metadata['tax_amount'] ?? 0) > 0) ? 'custom' : 'none' }}',
            taxAmount: {{ old('tax_amount', $metadata['tax_amount'] ?? 0) }},
            grandTotal: 0,
            calculateTax() {
                if (this.taxType === 'ppn11') {
                    this.taxAmount = Math.round(this.subtotal * 0.11);
                } else if (this.taxType === 'none') {
                    this.taxAmount = 0;
                }
                this.grandTotal = parseInt(this.subtotal || 0) + parseInt(this.taxAmount || 0);
            },
            formatCustomTax(e) {
                let raw = String(e.target.value || '').replace(/[^\d]/g, '');
                this.taxAmount = parseInt(raw) || 0;
                this.calculateTax();
            },
            formatNumber(num) {
                return new Intl.NumberFormat('id-ID').format(num || 0);
            }
        }" x-init="calculateTax()">
            <x-ui.card>
                <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">Detail Purchase Order</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="vendor_name" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Nama Vendor <span class="text-danger-500">*</span>
                        </label>
                        <input type="text" name="vendor_name" id="vendor_name" value="{{ old('vendor_name', $metadata['vendor_name'] ?? '') }}"
                            class="block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-primary-500/20/10"
                            placeholder="PT Supplier Indonesia">
                    </div>
                    <div>
                        <label for="po_category" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Kategori Pembelian <span class="text-danger-500">*</span>
                        </label>
                        <select name="po_category" id="po_category" class="block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-primary-500/20/10">
                            <option value="internal" {{ old('po_category', $document->po_category) === 'internal' ? 'selected' : '' }}>Internal Use</option>
                            <option value="external" {{ old('po_category', $document->po_category) === 'external' ? 'selected' : '' }}>External / Client</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label for="item_description" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Rincian Barang/Jasa <span class="text-danger-500">*</span>
                        </label>
                        <textarea name="item_description" id="item_description" rows="3"
                            class="block w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-primary-500/20/10"
                            placeholder="1. Laptop x 5 unit @ Rp 15.000.000">{{ old('item_description', $metadata['item_description'] ?? '') }}</textarea>
                    </div>
                    <div class="md:col-span-2 bg-gray-50/80 dark:bg-gray-800/50 p-4 rounded-xl border border-gray-100 dark:border-gray-700">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="subtotal" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    Subtotal (DPP) <span class="text-danger-500">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-500">Rp</span>
                                    <input type="text" name="subtotal" id="subtotal" value="{{ old('subtotal', $metadata['subtotal'] ?? 0) }}"
                                        class="currency-input block w-full pl-10 pr-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-4 focus:ring-primary-500/20/10"
                                        inputmode="numeric" @currency-change="subtotal = $event.detail.value; calculateTax()">
                                </div>
                            </div>
                            <div>
                                <label for="tax_amount" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    {{ __('Pajak (PPN / PPh)') }}
                                </label>
                                <div class="flex items-center gap-2">
                                    <select x-model="taxType" @change="calculateTax()"
                                            class="w-40 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm focus:outline-none focus:ring-4 focus:ring-primary-500/20">
                                        <option value="none">{{ __('Non-PPN (0%)') }}</option>
                                        <option value="ppn11">{{ __('PPN 11%') }}</option>
                                        <option value="custom">{{ __('Custom Rp') }}</option>
                                    </select>
                                    <div class="relative flex-1">
                                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-500">Rp</span>
                                        <input type="text" :value="formatNumber(taxAmount)" :readonly="taxType !== 'custom'"
                                            @input="if (taxType === 'custom') formatCustomTax($event)"
                                            :class="taxType === 'custom' ? 'bg-white dark:bg-gray-700' : 'bg-gray-100 dark:bg-gray-800 cursor-not-allowed'"
                                            class="block w-full pl-10 pr-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl text-gray-700 dark:text-gray-300 font-medium text-sm">
                                        <input type="hidden" name="tax_amount" :value="taxAmount">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mt-4 flex justify-between items-center text-lg font-bold text-primary-700">
                            <span>Grand Total</span>
                            <span x-text="'Rp ' + formatNumber(grandTotal)"></span>
                        </div>
                    </div>
                </div>
            </x-ui.card>
        </div>

        <!-- DYNAMIC FIELDS -->
        <div x-show="selectedTemplate && selectedTemplate.dynamicFields && selectedTemplate.dynamicFields.length > 0" 
             x-data="{
                numValues: {},
                init() {
                    let fields = selectedTemplate?.dynamicFields || [];
                    fields.forEach(f => {
                        if (f.type === 'number' && metadata[f.name]) {
                            this.numValues[f.name] = parseInt(String(metadata[f.name]).replace(/[^\d]/g, '')) || 0;
                        }
                    });
                },
                isTotalField(f) {
                    if (!f) return false;
                    if (typeof f.auto_sum !== 'undefined' && f.auto_sum !== null) {
                        return Boolean(f.auto_sum === true || f.auto_sum === 1 || f.auto_sum === '1' || f.auto_sum === 'true');
                    }
                    if (typeof f.is_total !== 'undefined' && f.is_total !== null) {
                        return Boolean(f.is_total === true || f.is_total === 1 || f.is_total === '1' || f.is_total === 'true');
                    }

                    let n = (f.name || '').toLowerCase().trim();
                    let l = (f.label || '').toLowerCase().trim();

                    // Exclude line items that merely mention (total rp) or (total jam) or allowance/rates
                    if (/uang_saku|insidental|per_hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i.test(n) ||
                        /uang\s*saku|insidental|per\s*hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i.test(l)) {
                        return false;
                    }

                    // Must be a grand total / summary field:
                    let nameMatches = /^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan)/i.test(n);
                    let labelMatches = /^(?:\d+[\.\)]\s*)?(?:total\b|grand\s*total|jumlah\s*total|jumlah\s*keseluruhan)/i.test(l);

                    return nameMatches || labelMatches;
                },
                computeTotal(targetField) {
                    let fields = selectedTemplate?.dynamicFields || [];
                    let targetIdx = fields.findIndex(f => f.name === targetField.name);
                    if (targetIdx === -1) targetIdx = fields.length;
                    let sum = 0;
                    for (let i = 0; i < targetIdx; i++) {
                        let f = fields[i];
                        if (f.type === 'number' && !this.isTotalField(f)) {
                            let fn = (f.name || '').toLowerCase();
                            let fl = (f.label || '').toLowerCase();
                            if (/umur|usia|\banak\b|persen|percent/i.test(fn) || /umur|usia|\banak\b|persen/i.test(fl)) {
                                continue;
                            }
                            let val = parseInt(this.numValues[f.name] || 0) || 0;
                            sum += val;
                        } else if (f.type === 'table') {
                            let tVal = parseInt(this.tableValues[f.name] || 0) || 0;
                            sum += tVal;
                        }
                    }
                    return sum;
                },
                tableValues: {},
                setTableNum(tableName, sum) {
                    let parsed = parseInt(sum) || 0;
                    this.tableValues[tableName] = parsed;
                    window.dispatchEvent(new CustomEvent('recompute-totals'));
                },
                setNum(fieldName, val) {
                    let parsed = parseInt(val) || 0;
                    this.numValues[fieldName] = parsed;
                    metadata[fieldName] = parsed;
                    window.dispatchEvent(new CustomEvent('recompute-totals'));
                }
             }"
             class="rounded-2xl border border-gray-100 bg-gray-50/60 p-4 dark:border-gray-800 dark:bg-gray-800/40 sm:p-5" x-cloak>
            <h4 class="text-sm font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-4">{{ __('Informasi Spesifik') }}</h4>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <template x-for="field in (selectedTemplate?.dynamicFields || [])" :key="field.name">
                    <div :class="['textarea', 'table', 'section'].includes(field.type) ? 'md:col-span-2' : ''">
                        <!-- Section Heading -->
                        <template x-if="field.type === 'section'">
                            <div class="pt-3 pb-1 border-b border-gray-200 dark:border-gray-700">
                                <h5 class="text-sm font-bold text-gray-800 dark:text-gray-100 tracking-wide" x-text="field.label"></h5>
                            </div>
                        </template>

                        <template x-if="field.type !== 'section'">
                            <div x-data="{
                                isAutoLocked: true
                            }">
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                        <span x-text="field.label"></span>
                                        <span x-show="field.required == '1' || field.required === true" class="text-danger-500">*</span>
                                    </label>
                                    <template x-if="field.type === 'number' && isTotalField(field)">
                                        <div class="flex items-center gap-1.5">
                                            <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-primary-700 bg-primary-100/70 dark:bg-primary-900/40 dark:text-primary-300 px-2 py-0.5 rounded-full">
                                                <x-icon name="calculator" class="w-3 h-3" />
                                                <span x-text="isAutoLocked ? '{{ __('Auto-Jumlah') }}' : '{{ __('Manual') }}'"></span>
                                            </span>
                                            <button type="button" @click="isAutoLocked = !isAutoLocked; if (isAutoLocked) window.dispatchEvent(new CustomEvent('recompute-totals'))" class="text-[10px] text-gray-400 hover:text-primary-600 underline cursor-pointer">
                                                <span x-text="isAutoLocked ? '{{ __('Ubah Manual') }}' : '{{ __('Kunci Otomatis') }}'"></span>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                        
                        <!-- Number -->
                        <template x-if="field.type === 'number'">
                            <div class="relative" x-data="{
                                valFormatted: '',
                                recalc() {
                                    if (!isTotalField(field) || !this.isAutoLocked) return;
                                    let calc = computeTotal(field);
                                    this.valFormatted = calc > 0 ? new Intl.NumberFormat('id-ID').format(calc) : '';
                                    metadata[field.name] = calc > 0 ? calc : '';
                                },
                                init() {
                                    if (isTotalField(field)) {
                                        this.recalc();
                                        if (!this.valFormatted && metadata[field.name]) {
                                            let raw = String(metadata[field.name]).replace(/[^\d]/g, '');
                                            this.valFormatted = raw ? new Intl.NumberFormat('id-ID').format(raw) : '';
                                        }
                                    } else if (metadata[field.name]) {
                                        let raw = String(metadata[field.name]).replace(/[^\d]/g, '');
                                        this.valFormatted = raw ? new Intl.NumberFormat('id-ID').format(raw) : '';
                                        setNum(field.name, raw);
                                    }
                                },
                                formatNum(e) {
                                    let raw = e.target.value.replace(/[^\d]/g, '');
                                    metadata[field.name] = raw;
                                    this.valFormatted = raw ? new Intl.NumberFormat('id-ID').format(raw) : '';
                                    if (!isTotalField(field)) {
                                        setNum(field.name, raw);
                                    }
                                }
                            }"
                            @recompute-totals.window="recalc()">
                                <input type="text" x-model="valFormatted" @input="formatNum($event)" inputmode="numeric" 
                                    :readonly="isTotalField(field) && isAutoLocked"
                                    :placeholder="isTotalField(field) ? '{{ __('Otomatis dijumlahkan dari rincian di atas') }}' : field.label" 
                                    :required="field.required == '1' || field.required === true"
                                    :class="isTotalField(field) ? 'border-primary-400 bg-primary-50/30 dark:bg-primary-950/20 dark:border-primary-700 font-bold text-primary-900 dark:text-primary-100 cursor-default' : 'border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white'"
                                    class="block w-full px-4 py-3 border rounded-xl focus:ring-4 focus:ring-primary-500/20 font-medium text-sm">
                                <input type="hidden" :name="`metadata[${field.name}]`" :value="metadata[field.name]">
                            </div>
                        </template>

                        <!-- Text / Date -->
                        <template x-if="['text', 'date'].includes(field.type)">
                            <input :type="field.type" :name="`metadata[${field.name}]`" x-model="metadata[field.name]" :required="field.required == '1' || field.required === true"
                                class="block w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20">
                        </template>

                        <!-- Time (WIB 24-Jam Format) -->
                        <template x-if="field.type === 'time'">
                            <div class="flex items-center gap-2" x-data="{
                                hour: '',
                                minute: '',
                                init() {
                                    let val = metadata[field.name] || '';
                                    if (val) {
                                        let parts = String(val).split(':');
                                        if (parts.length >= 2) {
                                            let h = parseInt(parts[0], 10);
                                            if (String(val).toLowerCase().includes('pm') && h < 12) h += 12;
                                            if (String(val).toLowerCase().includes('am') && h === 12) h = 0;
                                            this.hour = String(h).padStart(2, '0');
                                            let m = parseInt(parts[1], 10);
                                            this.minute = isNaN(m) ? '00' : String(m).padStart(2, '0');
                                        }
                                    }
                                },
                                updateTime() {
                                    if (!this.hour && !this.minute) {
                                        metadata[field.name] = '';
                                    } else {
                                        let h = this.hour || '00';
                                        let m = this.minute || '00';
                                        metadata[field.name] = `${h}:${m}`;
                                    }
                                }
                            }">
                                <div class="relative flex-1">
                                    <select x-model="hour" @change="updateTime()" :required="field.required == '1' || field.required === true"
                                        class="block w-full px-3 py-3 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm focus:ring-4 focus:ring-primary-500/20 font-medium">
                                        <option value="">{{ __('-- Jam --') }}</option>
                                        <template x-for="h in Array.from({length: 24}, (_, i) => String(i).padStart(2, '0'))" :key="h">
                                            <option :value="h" x-text="h"></option>
                                        </template>
                                    </select>
                                </div>
                                <span class="text-gray-400 font-bold text-lg select-none">:</span>
                                <div class="relative flex-1">
                                    <select x-model="minute" @change="updateTime()" :required="field.required == '1' || field.required === true"
                                        class="block w-full px-3 py-3 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm focus:ring-4 focus:ring-primary-500/20 font-medium">
                                        <option value="">{{ __('-- Menit --') }}</option>
                                        <template x-for="m in Array.from({length: 60}, (_, i) => String(i).padStart(2, '0'))" :key="m">
                                            <option :value="m" x-text="m"></option>
                                        </template>
                                    </select>
                                </div>
                                <span class="px-3.5 py-3 bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 text-xs font-bold rounded-xl shrink-0 select-none">
                                    WIB
                                </span>
                                <input type="hidden" :name="`metadata[${field.name}]`" :value="metadata[field.name]">
                            </div>
                        </template>

                        <!-- Textarea -->
                        <template x-if="field.type === 'textarea'">
                            <textarea :name="`metadata[${field.name}]`" x-model="metadata[field.name]" rows="3" :required="field.required == '1' || field.required === true"
                                class="block w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20"></textarea>
                        </template>

                        <!-- Select -->
                        <template x-if="field.type === 'select'">
                            <select :name="`metadata[${field.name}]`" x-model="metadata[field.name]" :required="field.required == '1' || field.required === true"
                                class="block w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20">
                                <option value="">{{ __('-- Pilih --') }}</option>
                                <template x-for="opt in (field.options ? (typeof field.options === 'string' ? field.options.split(/[\n,]+/) : field.options).map(s=>typeof s==='string'?s.trim():s).filter(s=>s) : [])">
                                    <option :value="opt" x-text="opt"></option>
                                </template>
                            </select>
                        </template>

                        <!-- File -->
                        <template x-if="field.type === 'file'">
                            <div>
                                <!-- Show existing file link if present -->
                                <template x-if="metadata[field.name]">
                                    <div class="mb-2 text-sm text-gray-600 dark:text-gray-400">
                                        {{ __('File saat ini:') }} 
                                        <a :href="`/storage/${metadata[field.name]}`" target="_blank" class="text-primary-600 hover:underline">Lihat Lampiran</a>
                                    </div>
                                </template>
                                <!-- File input for replacement -->
                                <input type="file" :name="`metadata_files[${field.name}]`" 
                                    class="block w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                                <p class="mt-1 text-xs text-gray-500">{{ __('Biarkan kosong jika tidak ingin mengubah file.') }}</p>
                            </div>
                        </template>

                        <!-- Table -->
                        <template x-if="field.type === 'table'">
                            <div class="bg-gray-50/50 dark:bg-gray-800/50 border border-gray-200 dark:border-gray-700 rounded-xl overflow-hidden"
                                 x-data="{
                                    rows: Array.isArray(metadata[field.name]) && metadata[field.name].length > 0 ? metadata[field.name].map(r => {
                                        let newR = {...r};
                                        Object.keys(newR).forEach(k => {
                                            if (/harga|biaya|nominal|tarif|price|rp/i.test(k) && newR[k] && !isNaN(String(newR[k]).replace(/[^\d]/g, ''))) {
                                                let raw = String(newR[k]).replace(/[^\d]/g, '');
                                                if (raw) newR[k] = new Intl.NumberFormat('id-ID').format(raw);
                                            }
                                        });
                                        return newR;
                                    }) : [{}],
                                    init() {
                                        this.syncTableSum();
                                    },
                                    addRow() { this.rows.push({}); this.syncTableSum(); },
                                    removeRow(rIndex) { if(this.rows.length > 1) { this.rows.splice(rIndex, 1); this.syncTableSum(); } },
                                    getCols(colsStr) { return colsStr ? (typeof colsStr === 'string' ? colsStr.split(',') : colsStr).map(s=>typeof s==='string'?s.trim():s) : []; },
                                    isPriceCol(col) {
                                        let low = (col || '').toLowerCase();
                                        return /(?:harga|biaya|nominal|tarif|price|rp|satuan|perk)/i.test(low) && !/(?:subtotal|total)/i.test(low);
                                    },
                                    isQtyCol(col) {
                                        let low = (col || '').toLowerCase();
                                        if (/(?:qty|kuantitas|permintaan|unit|volume|banyak|pcs|pieces)/i.test(low)) return true;
                                        if (/\bjumlah\b/i.test(low) && !/(?:harga|biaya|nominal|tarif|rp|total)/i.test(low)) return true;
                                        return false;
                                    },
                                    isSubtotalCol(col) {
                                        return /(?:subtotal|total_harga|total_biaya|jumlah_harga)/i.test(col);
                                    },
                                    isNumericCol(col) {
                                        return this.isPriceCol(col) || this.isQtyCol(col) || this.isSubtotalCol(col) || /(?:harga|biaya|nominal|tarif|price|subtotal|total|rp)/i.test(col);
                                    },
                                    getQtyCol() {
                                        return this.getCols(field.columns).find(c => this.isQtyCol(c)) || null;
                                    },
                                    getPriceCol() {
                                        return this.getCols(field.columns).find(c => this.isPriceCol(c)) || null;
                                    },
                                    getSubtotalCol() {
                                        return this.getCols(field.columns).find(c => this.isSubtotalCol(c)) || null;
                                    },
                                    getRowTotal(row) {
                                        let subCol = this.getSubtotalCol();
                                        if (subCol && row[subCol] !== undefined) {
                                            let val = parseInt(String(row[subCol] || '').replace(/[^\d]/g, '')) || 0;
                                            if (val > 0) return val;
                                        }
                                        let qtyCol = this.getQtyCol();
                                        let priceCol = this.getPriceCol();
                                        if (priceCol) {
                                            let price = parseInt(String(row[priceCol] || '').replace(/[^\d]/g, '')) || 0;
                                            let qty = 1;
                                            if (qtyCol && row[qtyCol] !== undefined && row[qtyCol] !== '' && String(row[qtyCol]).trim() !== '') {
                                                qty = parseInt(String(row[qtyCol] || '').replace(/[^\d]/g, '')) || 0;
                                            }
                                            return qty * price;
                                        }
                                        return 0;
                                    },
                                    getTableGrandTotal() {
                                        return this.rows.reduce((sum, row) => sum + this.getRowTotal(row), 0);
                                    },
                                    colTotal(col) {
                                        let subCol = this.getSubtotalCol();
                                        let priceCol = this.getPriceCol();
                                        let qtyCol = this.getQtyCol();

                                        if (subCol && col === subCol) {
                                             return this.getTableGrandTotal();
                                        }
                                        if (!subCol && priceCol && col === priceCol && qtyCol) {
                                             return this.getTableGrandTotal();
                                        }
                                        return this.rows.reduce((sum, row) => {
                                            let val = row[col] || '';
                                            let num = parseInt(String(val).replace(/[^\d]/g, '')) || 0;
                                            return sum + num;
                                        }, 0);
                                    },
                                    syncTableSum() {
                                        let total = this.getTableGrandTotal();
                                        if (total === 0) {
                                            let numCols = this.getCols(field.columns).filter(c => /(?:harga|biaya|nominal|tarif|price|subtotal|total|rp)/i.test(c));
                                            numCols.forEach(col => {
                                                total += this.colTotal(col);
                                            });
                                        }
                                        setTableNum(field.name, total);
                                    },
                                    hasNumericCol() {
                                        return this.getCols(field.columns).some(c => this.isNumericCol(c));
                                    }
                                 }">
                                <div class="overflow-x-auto">
                                    <table class="min-w-[680px] w-full text-left text-sm">
                                        <thead class="text-xs text-gray-700 uppercase bg-gray-100 dark:bg-gray-700 dark:text-gray-400">
                                            <tr>
                                                <template x-for="col in getCols(field.columns)">
                                                    <th :class="isNumericCol(col) ? 'text-right' : 'text-left'" class="px-4 py-3" x-text="col"></th>
                                                </template>
                                                <th class="px-4 py-3 w-16 text-center">{{ __('Aksi') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <template x-for="(row, rIndex) in rows">
                                                <tr class="border-b dark:border-gray-700">
                                                    <template x-for="col in getCols(field.columns)">
                                                        <td class="p-2">
                                                            <input type="text" :name="`metadata[${field.name}][${rIndex}][${col}]`" x-model="row[col]" :placeholder="col" :required="field.required == '1' || field.required === true"
                                                                @input="
                                                                    let raw = $event.target.value.replace(/[^\d]/g, '');
                                                                    if (isPriceCol(col) || isSubtotalCol(col)) {
                                                                        row[col] = raw ? new Intl.NumberFormat('id-ID').format(raw) : '';
                                                                    } else if (isQtyCol(col)) {
                                                                        row[col] = raw;
                                                                    }
                                                                    syncTableSum();
                                                                "
                                                                :class="isNumericCol(col) ? 'text-right font-mono' : ''"
                                                                class="block w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-primary-500 focus:border-primary-500 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                                        </td>
                                                    </template>
                                                    <td class="p-2 text-center">
                                                        <button type="button" @click="removeRow(rIndex)" class="text-danger-500 hover:text-danger-700" title="{{ __('Hapus Baris') }}">
                                                            <x-icon name="trash" class="w-4 h-4 mx-auto" />
                                                        </button>
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                        <tfoot x-show="hasNumericCol()" class="bg-gray-100 dark:bg-gray-700/80 font-bold border-t-2 border-gray-300 dark:border-gray-600">
                                            <tr>
                                                <template x-for="(col, cIdx) in getCols(field.columns)">
                                                    <td :class="isNumericCol(col) ? 'text-right px-3 py-2.5 font-mono text-sm text-gray-900 dark:text-white' : 'px-3 py-2.5 text-xs text-gray-700 dark:text-gray-300'">
                                                        <template x-if="isPriceCol(col) || isSubtotalCol(col)">
                                                            <span>Rp <span x-text="new Intl.NumberFormat('id-ID').format(colTotal(col))"></span></span>
                                                        </template>
                                                        <template x-if="isQtyCol(col)">
                                                            <span x-text="new Intl.NumberFormat('id-ID').format(colTotal(col))"></span>
                                                        </template>
                                                        <template x-if="!isNumericCol(col) && cIdx === 0">
                                                            <span class="font-bold text-gray-800 dark:text-gray-200 uppercase tracking-wider text-xs">{{ __('Total') }}</span>
                                                        </template>
                                                    </td>
                                                </template>
                                                <td class="p-2"></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                                <div class="p-3 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
                                    <button type="button" @click="addRow" class="text-xs font-semibold text-primary-600 hover:text-primary-700 flex items-center gap-1">
                                        <x-icon name="plus" class="w-3 h-3" /> {{ __('Tambah Baris') }}
                                    </button>
                                </div>
                            </div>
                        </template>
                                </div>
                            </template>
                        </div>
                    </template>
            </div>
        </div>

        <!-- Existing Attachments -->
        @if($document->attachments->count() > 0)
            <x-ui.card>
                <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">Lampiran Saat Ini</h2>
                <div class="space-y-2">
                    @foreach($document->attachments as $attachment)
                        <div class="flex items-center justify-between p-3 bg-gray-50/80 dark:bg-gray-800 rounded-xl">
                            <div class="flex items-center gap-3">
                                <x-icon name="document-text" class="w-5 h-5 text-gray-400" />
                                <div>
                                    <p class="text-sm font-medium text-gray-900 dark:text-white">
                                        {{ $attachment->original_filename }}
                                    </p>
                                    <p class="text-xs text-gray-500">{{ $attachment->file_size_human }}</p>
                                </div>
                            </div>
                            <a href="{{ $attachment->url }}" target="_blank"
                                class="text-primary-600 hover:text-primary-800 text-sm">
                                Lihat
                            </a>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        @endif

        <!-- New Attachments -->
        <x-ui.card>
            <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">Tambah Lampiran Baru</h2>

            <div
                class="border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-xl p-8 text-center hover:border-primary-400 transition-colors">
                <input type="file" name="attachments[]" id="attachments" multiple
                    accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png" class="hidden">
                <label for="attachments" class="cursor-pointer">
                    <x-icon name="arrow-down-tray" class="w-10 h-10 text-gray-400 mx-auto mb-3" />
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <span class="text-primary-600 dark:text-primary-400 font-medium">Klik untuk upload</span> atau
                        drag & drop
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-500 mt-1">
                        PDF, DOC, XLS, JPG, PNG (Max 10MB per file)
                    </p>
                </label>
            </div>
            <div id="file-list" class="mt-4 space-y-2"></div>
            @error('attachments.*')
                <p class="mt-2 text-sm text-danger-600">{{ $message }}</p>
            @enderror
        </x-ui.card>

        <!-- Actions -->
        <div class="flex flex-wrap items-center justify-end gap-3">
            <x-ui.button type="button" variant="secondary" href="{{ ($isApproverEdit ?? false) ? route('approvals.show', $document) : route('documents.show', $document) }}">
                {{ __('Batal') }}
            </x-ui.button>
            <x-ui.button type="submit" icon="check">
                {{ ($isApproverEdit ?? false) ? __('Simpan Penyesuaian & Lanjutkan Review') : __('Simpan Perubahan') }}
            </x-ui.button>
        </div>
    </form>

    @push('scripts')
        <script>
            // Prevent double submission
            document.querySelector('form').addEventListener('submit', function (e) {
                const submitBtn = this.querySelector('button[type="submit"]');
                if (submitBtn.disabled) {
                    e.preventDefault();
                    return false;
                }
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<svg class="animate-spin h-4 w-4 mr-2 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyimpan...';
            });

            // File upload preview
            const attachmentsInput = document.getElementById('attachments');
            if (attachmentsInput) {
                attachmentsInput.addEventListener('change', function (e) {
                    const fileList = document.getElementById('file-list');
                    if (!fileList) return;
                    fileList.innerHTML = '';

                    if (!e.target.files || e.target.files.length === 0) return;

                    Array.from(e.target.files).forEach(file => {
                        if (!file || !file.name) return;

                        const div = document.createElement('div');
                        div.className = 'flex items-center justify-between rounded-xl bg-gray-50/80 p-3 dark:bg-gray-800';
                        div.innerHTML = `
                                            <div class="flex items-center gap-3">
                                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                                </svg>
                                                <span class="text-sm text-gray-700 dark:text-gray-300">${file.name}</span>
                                            </div>
                                            <span class="text-xs text-gray-500">${(file.size / 1024 / 1024).toFixed(2)} MB</span>
                                        `;
                        fileList.appendChild(div);
                    });
                });
            }

            // Approval type selection
            document.querySelectorAll('input[name="approval_type"]').forEach(radio => {
                radio.addEventListener('change', function () {
                    document.querySelectorAll('input[name="approval_type"]').forEach(r => {
                        r.closest('label').classList.remove('border-primary-600', 'bg-primary-50', 'dark:bg-primary-900/20', 'ring-2', 'ring-primary-600');
                        r.closest('label').classList.add('border-gray-200', 'dark:border-gray-700');
                    });
                    this.closest('label').classList.remove('border-gray-200', 'dark:border-gray-700');
                    this.closest('label').classList.add('border-primary-600', 'bg-primary-50', 'dark:bg-primary-900/20', 'ring-2', 'ring-primary-600');
                });
            });
        </script>
    @endpush
</x-app-layout>