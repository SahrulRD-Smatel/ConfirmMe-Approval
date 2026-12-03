<x-app-layout>
    <x-slot name="title">{{ __('Edit Purchase Order') }} {{ $po->po_number }}</x-slot>

    <x-slot name="header">
        <div class="flex items-center gap-4">
            <a href="{{ route('finance.po.show', $po) }}"
                class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                <x-icon name="arrow-left" class="w-5 h-5" />
            </a>
            <div>
                <h1 class="font-display text-2xl font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Edit') }} {{ $po->po_number }}</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Ubah data Purchase Order') }}
                </p>
            </div>
        </div>
    </x-slot>

    <form action="{{ route('finance.po.update', $po) }}" method="POST" x-data="poForm()">
        @csrf
        @method('PUT')

        @if($errors->any())
            <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-xl">
                <strong class="font-bold">{{ __('Error!') }}</strong>
                <ul class="mt-2 list-disc list-inside">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <!-- Main Form -->
            <div class="lg:col-span-2 space-y-6">
                <!-- Vendor Information -->
                <x-ui.card>
                    <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Informasi Vendor') }}</h2>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label for="vendor_name"
                                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                {{ __('Nama Vendor') }} <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="vendor_name" id="vendor_name"
                                value="{{ old('vendor_name', $po->vendor_name) }}" required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">
                        </div>

                        <div class="md:col-span-2">
                            <label for="vendor_address"
                                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                {{ __('Alamat Vendor') }}
                            </label>
                            <textarea name="vendor_address" id="vendor_address" rows="2"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">{{ old('vendor_address', $po->vendor_address) }}</textarea>
                        </div>

                        <div>
                            <label for="vendor_phone"
                                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                {{ __('Telepon') }}
                            </label>
                            <input type="text" name="vendor_phone" id="vendor_phone"
                                value="{{ old('vendor_phone', $po->vendor_phone) }}"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">
                        </div>

                        <div>
                            <label for="vendor_email"
                                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                {{ __('Email') }}
                            </label>
                            <input type="email" name="vendor_email" id="vendor_email"
                                value="{{ old('vendor_email', $po->vendor_email) }}"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">
                        </div>
                    </div>
                </x-ui.card>

                <!-- Order Details -->
                <x-ui.card>
                    <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Detail Pesanan') }}</h2>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                        <div>
                            <label for="order_date"
                                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                {{ __('Tanggal Order') }} <span class="text-red-500">*</span>
                            </label>
                            <input type="date" name="order_date" id="order_date"
                                value="{{ old('order_date', $po->order_date->format('Y-m-d')) }}" required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">
                        </div>

                        <div>
                            <label for="expected_delivery_date"
                                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                {{ __('Estimasi Pengiriman') }}
                            </label>
                            <input type="date" name="expected_delivery_date" id="expected_delivery_date"
                                value="{{ old('expected_delivery_date', $po->expected_delivery_date?->format('Y-m-d')) }}"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">
                        </div>
                    </div>

                    <!-- Items -->
                    <div class="border-t pt-4">
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-4">{{ __('Item Pesanan') }}</h3>

                        <template x-for="(item, index) in items" :key="index">
                            <div class="grid grid-cols-12 gap-2 mb-3 items-start">
                                <div class="col-span-4">
                                    <input type="text" :name="'items['+index+'][item_name]'" x-model="item.name"
                                        required placeholder="{{ __('Nama Item') }}"
                                        class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                </div>
                                <div class="col-span-2">
                                    <input type="number" :name="'items['+index+'][quantity]'" x-model="item.qty"
                                        @input="calculateTotal()" required min="1" placeholder="{{ __('Qty') }}"
                                        class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                </div>
                                <div class="col-span-2">
                                    <input type="text" :name="'items['+index+'][unit]'" x-model="item.unit" required
                                        placeholder="{{ __('Unit') }}"
                                        class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                </div>
                                <div class="col-span-3">
                                    <div class="relative">
                                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-500">Rp</span>
                                        <input type="text" x-model="item.price_formatted" @input="formatPrice(item)"
                                            required placeholder="0" inputmode="numeric"
                                            class="w-full pl-10 pr-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                        <input type="hidden" :name="'items['+index+'][unit_price]'" :value="item.price">
                                    </div>
                                </div>
                                <div class="col-span-1 flex justify-center">
                                    <button type="button" @click="removeItem(index)"
                                        class="text-red-500 hover:text-red-700 p-2" x-show="items.length > 1">
                                        <x-icon name="trash" class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </template>

                        <button type="button" @click="addItem()"
                            class="text-primary-600 hover:text-primary-800 text-sm font-medium flex items-center gap-1 mt-2">
                            <x-icon name="plus" class="w-4 h-4" /> {{ __('Tambah Item') }}
                        </button>
                    </div>
                </x-ui.card>

                <!-- Additional Info -->
                <x-ui.card>
                    <h2 class="mb-5 text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Informasi Tambahan') }}</h2>

                    <div class="space-y-4">
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label for="tax_amount"
                                    class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                    {{ __('Pajak') }} (Rp)
                                </label>
                                <button type="button" @click="applyPpn11()"
                                    class="text-xs font-semibold text-primary-700 hover:underline dark:text-primary-400">
                                    {{ __('Hitung PPN 11%') }}
                                </button>
                            </div>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-500">Rp</span>
                                <input type="text" id="tax_amount" x-model="tax_formatted" @input="formatTax()"
                                    placeholder="0" inputmode="numeric"
                                    class="w-full pl-10 pr-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">
                                <input type="hidden" name="tax_amount" :value="tax">
                            </div>
                            <div x-show="hasSubtotalMismatch()" x-cloak
                                class="mt-3 rounded-xl border border-primary-200 bg-primary-50 p-3 text-xs text-primary-900 dark:border-primary-800 dark:bg-primary-950/30 dark:text-primary-200">
                                <p class="leading-relaxed">
                                    {{ __('Subtotal item PO') }} (<strong x-text="formatRp(subtotal)"></strong>) {{ __('berbeda dengan subtotal pengajuan dokumen') }} (<strong x-text="formatRp(docSubtotal)"></strong>).
                                    <span x-show="tax > 0">
                                        {{ __('Pajak saat ini') }} (<strong x-text="effectiveTaxPercent() + '%'"></strong>) {{ __('sebaiknya disesuaikan ulang terhadap subtotal PO.') }}
                                    </span>
                                </p>
                                <button type="button" @click="applyPpn11()"
                                    class="mt-2 inline-flex items-center font-semibold text-primary-700 underline hover:text-primary-800 dark:text-primary-300">
                                    {{ __('Sesuaikan PPN 11% dari Subtotal PO') }}
                                </button>
                            </div>
                            <div x-show="!hasSubtotalMismatch() && hasTaxRateAnomaly()" x-cloak
                                class="mt-3 rounded-xl border border-gray-300 bg-gray-50 p-3 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                {{ __('Tarif pajak efektif saat ini') }} <strong x-text="effectiveTaxPercent() + '%'"></strong> {{ __('dari subtotal item. Pastikan nominal pajak sudah sesuai.') }}
                            </div>
                        </div>

                        <div>
                            <label for="terms_conditions"
                                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                {{ __('Syarat & Ketentuan') }}
                            </label>
                            <textarea name="terms_conditions" id="terms_conditions" rows="3"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">{{ old('terms_conditions', $po->terms_conditions) }}</textarea>
                        </div>

                        <div>
                            <label for="notes" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                {{ __('Catatan') }}
                            </label>
                            <textarea name="notes" id="notes" rows="2"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-4 focus:ring-primary-500/20/10">{{ old('notes', $po->notes) }}</textarea>
                        </div>
                    </div>
                </x-ui.card>
            </div>

            <!-- Sidebar -->
            <div class="space-y-7">
                <!-- Document Info -->
                @if($po->document)
                    <x-ui.card>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">{{ __('Dokumen Referensi') }}</h3>
                        <div class="space-y-2 text-sm">
                            <p><span class="text-gray-500">{{ __('Nomor') }}:</span>
                                <strong>{{ $po->document->document_number }}</strong>
                            </p>
                            <p><span class="text-gray-500">{{ __('Judul') }}:</span> {{ $po->document->title }}</p>
                            @if($po->document->approved_budget)
                                <p><span class="text-gray-500">{{ __('Budget') }}:</span> <strong class="text-green-600">Rp
                                        {{ number_format($po->document->approved_budget, 0, ',', '.') }}</strong></p>
                            @endif
                        </div>
                    </x-ui.card>
                @endif

                <!-- Summary -->
                <x-ui.card>
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">{{ __('Ringkasan') }}</h3>

                    <div class="space-y-3">
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">{{ __('Subtotal') }}</span>
                            <span class="text-gray-900 dark:text-white"
                                x-text="formatRp(subtotal)"></span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">{{ __('Pajak') }}</span>
                            <span class="text-gray-900 dark:text-white"
                                x-text="formatRp(tax)"></span>
                        </div>
                        <div class="border-t pt-2 flex justify-between">
                            <span class="font-semibold">{{ __('Total') }}</span>
                            <span class="font-bold text-primary-600"
                                x-text="formatRp(total)"></span>
                        </div>
                        <template x-if="docApprovedBudget > 0">
                            <div class="border-t pt-2 space-y-1 text-xs">
                                <div class="flex justify-between text-gray-500 dark:text-gray-400">
                                    <span>{{ __('Budget Disetujui') }}</span>
                                    <span x-text="formatRp(docApprovedBudget)"></span>
                                </div>
                                <div class="flex justify-between font-medium"
                                    :class="total > docApprovedBudget ? 'text-red-600 dark:text-red-400' : 'text-gray-600 dark:text-gray-300'">
                                    <span x-text="total > docApprovedBudget ? '{{ __('Melebihi Budget') }}' : '{{ __('Selisih Budget') }}'"></span>
                                    <span x-text="(total > docApprovedBudget ? '+' : '') + formatRp(Math.abs(docApprovedBudget - total))"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </x-ui.card>

                <!-- Actions -->
                <x-ui.card>
                    <div class="flex flex-col gap-3">
                        <x-ui.button type="submit" class="w-full" icon="check">
                            {{ __('Simpan Perubahan') }}
                        </x-ui.button>
                        <x-ui.button href="{{ route('finance.po.show', $po) }}" variant="secondary" class="w-full">
                            {{ __('Batal') }}
                        </x-ui.button>
                    </div>
                </x-ui.card>
            </div>
        </div>
    </form>

    @php
        $itemsData = $po->items->map(function ($item) {
            $p = (int) $item->unit_price;
            return [
                'name' => $item->item_name,
                'qty' => $item->quantity,
                'unit' => $item->unit,
                'price' => $p,
                'price_formatted' => number_format($p, 0, ',', '.')
            ];
        })->toArray();
    @endphp

    <script>
        function poForm() {
            return {
                items: @json($itemsData),
                tax: {{ (int) ($po->tax_amount ?? 0) }},
                tax_formatted: '{{ number_format((int)($po->tax_amount ?? 0), 0, ',', '.') }}',
                subtotal: {{ (int) ($po->subtotal ?? 0) }},
                total: {{ (int) ($po->total_amount ?? 0) }},
                docApprovedBudget: {{ (int) ($po->document?->approved_budget ?? $po->document?->estimated_budget ?? 0) }},
                docSubtotal: {{ (int) ($po->document?->metadata['subtotal'] ?? 0) }},

                formatPrice(item) {
                    let raw = String(item.price_formatted).replace(/[^\d]/g, '');
                    item.price = parseInt(raw) || 0;
                    item.price_formatted = raw ? raw.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
                    this.calculateTotal();
                },

                formatTax() {
                    let raw = String(this.tax_formatted).replace(/[^\d]/g, '');
                    this.tax = parseInt(raw) || 0;
                    this.tax_formatted = raw ? raw.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
                    this.calculateTotal();
                },

                applyPpn11() {
                    this.tax = Math.round(this.subtotal * 0.11);
                    this.tax_formatted = String(this.tax).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                    this.calculateTotal();
                },

                formatRp(val) {
                    return 'Rp ' + (Number(val || 0)).toLocaleString('id-ID');
                },

                effectiveTaxPercent() {
                    if (this.subtotal <= 0 || this.tax <= 0) return 0;
                    return Math.round((this.tax / this.subtotal) * 1000) / 10;
                },

                hasSubtotalMismatch() {
                    return this.docSubtotal > 0 && this.subtotal > 0 && this.subtotal !== this.docSubtotal;
                },

                hasTaxRateAnomaly() {
                    return this.effectiveTaxPercent() > 15;
                },

                addItem() {
                    this.items.push({ name: '', qty: 1, unit: 'pcs', price: 0, price_formatted: '0' });
                },

                removeItem(index) {
                    this.items.splice(index, 1);
                    this.calculateTotal();
                },

                calculateTotal() {
                    this.subtotal = this.items.reduce((sum, item) => {
                        return sum + (parseInt(item.qty || 0) * parseInt(item.price || 0));
                    }, 0);
                    this.total = this.subtotal + parseInt(this.tax || 0);
                }
            }
        }
    </script>
</x-app-layout>