@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full gap-3 min-w-0">
        <div class="min-w-0 shrink">
            <h1 class="text-sm sm:text-lg font-bold text-slate-800 leading-tight truncate">Buat Perintah Cetak Baru</h1>
            <p class="hidden sm:block text-gray-500 text-[10px] truncate">Tentukan tanggal dan jumlah cetak untuk setiap item terpilih</p>
        </div>

        <div class="flex flex-col items-end gap-1 min-w-0 max-w-full shrink-0">
            {{-- Summary Bar --}}
            <div id="selection-summary-bar" class="flex flex-nowrap items-stretch divide-x divide-slate-200 bg-white border border-slate-200 rounded-lg shadow-sm max-w-full overflow-x-auto no-scrollbar">
                <div class="flex items-center gap-1.5 sm:gap-2 px-2 sm:px-2.5 py-1.5 shrink-0">
                    <span class="text-blue-500 text-xs sm:text-sm" aria-hidden="true"><i class="fas fa-check-square"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Item Terpilih</div>
                        <div id="summary-item-count" class="text-xs sm:text-sm font-bold text-slate-800 whitespace-nowrap" aria-live="polite">{{ count($plans) }} item</div>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 sm:gap-2 px-2 sm:px-2.5 py-1.5 shrink-0">
                    <span class="text-indigo-500 text-xs sm:text-sm" aria-hidden="true"><i class="fas fa-cubes"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Total Qty (PCS)</div>
                        <div id="summary-total-pcs" class="text-xs sm:text-sm font-bold text-slate-800 whitespace-nowrap" aria-live="polite">0 pcs</div>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 sm:gap-2 px-2 sm:px-2.5 py-1.5 shrink-0">
                    <span class="text-emerald-500 text-xs sm:text-sm" aria-hidden="true"><i class="fas fa-weight-hanging"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Total Berat (KG)</div>
                        <div id="summary-total-kg" class="text-xs sm:text-sm font-bold text-emerald-600 whitespace-nowrap" aria-live="polite">0.00 kg</div>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 sm:gap-2 px-2 sm:px-2.5 py-1.5 bg-amber-50/40 shrink-0">
                    <span class="text-amber-600 text-xs sm:text-sm" aria-hidden="true"><i class="fas fa-fire"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-amber-700 uppercase tracking-wider whitespace-nowrap">Total Berat Bruto (KG)</div>
                        <div id="summary-bruto-weight" class="text-xs sm:text-sm font-bold text-amber-700 whitespace-nowrap" aria-live="polite">0.00 kg</div>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 sm:gap-2 px-2 sm:px-2.5 py-1.5 bg-sky-50/40 shrink-0">
                    <span class="text-sky-600 text-xs sm:text-sm" aria-hidden="true"><i class="fas fa-balance-scale"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-sky-700 uppercase tracking-wider whitespace-nowrap">Total Berat Netto (KG)</div>
                        <div id="summary-netto-weight" class="text-xs sm:text-sm font-bold text-sky-700 whitespace-nowrap" aria-live="polite">0.00 kg</div>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 sm:gap-2 px-2 sm:px-2.5 py-1.5 bg-rose-50/40 shrink-0">
                    <span class="text-rose-600 text-xs sm:text-sm" aria-hidden="true"><i class="fas fa-fill-drip"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-rose-700 uppercase tracking-wider whitespace-nowrap">Estimasi Tuangan</div>
                        <div id="summary-tuangan" class="text-xs sm:text-sm font-bold text-rose-700 whitespace-nowrap" aria-live="polite">0 tuangan</div>
                        <div class="text-[8px] text-slate-400 whitespace-nowrap">(180–200 kg/tuangan)</div>
                    </div>
                </div>
            </div>
            <div id="summary-incomplete-badge" class="hidden text-[10px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded px-2 py-0.5 flex items-center gap-1.5" aria-live="polite">
                <i class="fas fa-exclamation-triangle"></i>
                <span id="summary-incomplete-text">ESTIMASI BELUM LENGKAP</span>
            </div>
        </div>
    </div>
@endsection

@section('content')
    <div class="max-w-6xl mx-auto space-y-6">
        <form action="{{ route('lost-wax.print-orders.store') }}" method="POST" class="space-y-6">
            @csrf

            <!-- Card Header info -->
            <div class="bg-white shadow-sm rounded-xl border border-slate-200 p-6">
                <h3 class="text-slate-800 font-bold mb-4 flex items-center gap-2 border-b border-slate-100 pb-2">
                    <i class="fas fa-file-invoice text-amber-500"></i> Informasi Dokumen Perintah Cetak
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">No Dokumen Perintah Cetak (Unique)</label>
                        <input type="text" name="print_order_number" value="{{ old('print_order_number', $printOrderNumber) }}" required
                            class="w-full bg-white border @error('print_order_number') border-red-500 @else border-slate-300 @enderror rounded-lg px-3 py-2 text-sm text-slate-700 font-mono focus:outline-none focus:border-amber-500">
                        @error('print_order_number')
                            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Tanggal Cetak / Produksi</label>
                        <input type="date" name="scheduled_date" id="scheduled_date" value="{{ old('scheduled_date', $date) }}" required
                            class="w-full bg-white border @error('scheduled_date') border-red-500 @else border-slate-300 @enderror rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:border-amber-500">
                        @error('scheduled_date')
                            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <!-- Card Items table -->
            <div class="bg-white shadow-sm rounded-xl border border-slate-200 p-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-100 pb-3 mb-4 gap-2">
                    <h3 class="text-slate-800 font-bold flex items-center gap-2">
                        <i class="fas fa-list text-amber-500"></i> Daftar Item Cetak Lilin
                    </h3>
                    <div class="text-xs text-slate-500">
                        Total item dalam dokumen: <span class="font-bold text-slate-800">{{ count($plans) }}</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full border-collapse border border-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="border border-slate-200 p-3 text-center w-12">No</th>
                                <th class="border border-slate-200 p-3 text-left">Kode Cust</th>
                                <th class="border border-slate-200 p-3 text-left">Customer</th>
                                <th class="border border-slate-200 p-3 text-left">Nama Produk</th>
                                <th class="border border-slate-200 p-3 text-center">Planned Qty</th>
                                <th class="border border-slate-200 p-3 text-center">Belum Dijadwalkan (Sisa)</th>
                                <th class="border border-slate-200 p-3 text-center w-40">Qty Perintah Cetak</th>
                                <th class="border border-slate-200 p-3 text-center w-36">Isi per Tanjek</th>
                                <th class="border border-slate-200 p-3 text-center w-32">Estimasi Rangkai</th>
                                <th class="border border-slate-200 p-3 text-center w-36">Perkiraan Rak</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($plans as $index => $plan)
                                @php
                                    $sisa = $plan->qty_remaining_scheduled;
                                    $defaultQty = $sisa > 0 ? $sisa : 1;
                                @endphp
                                <tr class="hover:bg-slate-50/50 transition-colors" data-plan-id="{{ $plan->id }}">
                                    <td class="border border-slate-200 p-3 text-center text-slate-400">
                                        {{ $index + 1 }}
                                        <input type="hidden" name="items[{{ $index }}][production_plan_id]" value="{{ $plan->id }}">
                                    </td>
                                    <td class="border border-slate-200 p-3 font-mono text-xs font-bold text-slate-700">
                                        {{ $plan->code }}
                                    </td>
                                    <td class="border border-slate-200 p-3 font-bold text-slate-700 uppercase">
                                        {{ $plan->customer ?: '-' }}
                                    </td>
                                    <td class="border border-slate-200 p-3">
                                        <div class="font-bold text-slate-800">{{ $plan->item_name }}</div>
                                        <div class="text-[10px] text-slate-500 font-mono">{{ $plan->item_code }} | AISI {{ $plan->aisi ?: '-' }} | Size {{ $plan->size ?: '-' }}</div>
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center font-bold text-slate-600" data-planned-qty="{{ $plan->qty_planned }}">
                                        {{ number_format($plan->qty_planned) }}
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center font-bold text-slate-500" data-remaining-qty="{{ $sisa }}">
                                        @if($sisa < 0)
                                            <span class="text-amber-600">{{ number_format($sisa) }} (Lebih)</span>
                                        @else
                                            <span>{{ number_format($sisa) }}</span>
                                        @endif
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center">
                                        <input type="number" name="items[{{ $index }}][qty_ordered]" 
                                            value="{{ old("items.{$index}.qty_ordered", $defaultQty) }}" 
                                            min="1" required
                                            data-index="{{ $index }}"
                                            data-weight-per-piece="{{ $plan->weight !== null ? $plan->weight : '' }}"
                                            data-scope="{{ $plan->product_scope ?: 'UNKNOWN' }}"
                                            class="qty-input w-full bg-white border border-slate-300 rounded px-3 py-1.5 text-sm text-center font-bold text-slate-800 focus:outline-none focus:border-amber-500">
                                        <div class="warning-text text-[10px] text-amber-600 mt-1 font-semibold hidden">
                                            Over-scheduled!
                                        </div>
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center">
                                        <input type="number" name="items[{{ $index }}][isi_per_tanjek]"
                                            value="{{ old("items.{$index}.isi_per_tanjek") }}"
                                            min="1" step="1" placeholder="-"
                                            class="isi-tanjek-input w-full bg-white border border-slate-300 rounded px-3 py-1.5 text-sm text-center font-bold text-slate-800 focus:outline-none focus:border-amber-500">
                                        @error("items.{$index}.isi_per_tanjek")
                                            <p class="text-red-500 text-[10px] mt-1">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center font-mono font-bold text-slate-700">
                                        <span class="estimasi-rangkai-display">-</span>
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center">
                                        <input type="text" name="items[{{ $index }}][perkiraan_rak]"
                                            value="{{ old("items.{$index}.perkiraan_rak") }}"
                                            maxlength="50" placeholder="Mis: 1, 1-1, A"
                                            class="w-full min-w-[100px] bg-white border border-slate-300 rounded px-2.5 py-1.5 text-sm text-center font-semibold text-slate-800 focus:outline-none focus:border-amber-500">
                                        @error("items.{$index}.perkiraan_rak")
                                            <p class="text-red-500 text-[10px] mt-1">{{ $message }}</p>
                                        @enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Submit action -->
            @php
                $selectionStorageKey = 'lost-wax-print-orders-selection-v2-'.auth()->id().'-'.(auth()->user()->product_scope ?: 'all');
                $legacySelectionStorageKey = 'lost-wax-print-orders-selection-'.auth()->id().'-'.(auth()->user()->product_scope ?: 'all');
            @endphp
            <div class="flex justify-end gap-3">
                <a href="{{ route('lost-wax.print-orders.plans') }}" onclick="sessionStorage.removeItem(@json($selectionStorageKey)); sessionStorage.removeItem(@json($legacySelectionStorageKey));" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold py-2 px-6 rounded-lg text-sm transition-all">
                    Batal
                </a>
                <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white font-bold py-2 px-6 rounded-lg text-sm shadow transition-all flex items-center gap-2">
                    <i class="fas fa-save"></i> Simpan Draft
                </button>
            </div>
        </form>
    </div>

    <!-- Alert / Concurrency Logic & Live KG Calculator -->
    <script src="{{ asset('js/lost-wax-weight-calculator-v1.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const calc = window.LostWaxWeightCalculatorV1;
            const dateInput = document.getElementById('scheduled_date');
            const qtyInputs = document.querySelectorAll('.qty-input');
            const summaryTotalPcsEl = document.getElementById('summary-total-pcs');
            const summaryTotalKgEl = document.getElementById('summary-total-kg');
            const summaryBrutoWeightEl = document.getElementById('summary-bruto-weight');
            const summaryNettoWeightEl = document.getElementById('summary-netto-weight');
            const summaryTuanganEl = document.getElementById('summary-tuangan');
            const summaryIncompleteBadgeEl = document.getElementById('summary-incomplete-badge');
            const summaryIncompleteTextEl = document.getElementById('summary-incomplete-text');
            const summaryItemCountEl = document.getElementById('summary-item-count');

            function recalcSummary() {
                const items = Array.from(qtyInputs).map(function (input) {
                    const rawQty = parseInt(input.value, 10);
                    return {
                        qty: (!isNaN(rawQty) && rawQty > 0) ? rawQty : 0,
                        weight: input.getAttribute('data-weight-per-piece'),
                        scope: input.getAttribute('data-scope'),
                    };
                });

                const summary = calc.computeSummary(items);
                calc.renderSummaryDom(summary, {
                    countEl: summaryItemCountEl,
                    qtyEl: summaryTotalPcsEl,
                    jadiEl: summaryTotalKgEl,
                    brutoEl: summaryBrutoWeightEl,
                    nettoEl: summaryNettoWeightEl,
                    tuanganEl: summaryTuanganEl,
                    incompleteBadgeEl: summaryIncompleteBadgeEl,
                    incompleteTextEl: summaryIncompleteTextEl,
                });
            }
            
            // Watch date input changes to fetch concurrency-safe document number
            if (dateInput) {
                dateInput.addEventListener('change', function () {
                    const selectedDate = dateInput.value;
                    if (!selectedDate) return;
                    
                    // Simple AJAX query to print-order create page to load sequential code
                    axios.get('{{ route("lost-wax.print-orders.create") }}', {
                        params: {
                            scheduled_date: selectedDate,
                            plan_ids: {!! json_encode($plans->pluck('id')) !!}
                        }
                    }).then(function (response) {
                        // Extract print_order_number from response page
                        const parser = new DOMParser();
                        const doc = parser.parseFromString(response.data, 'text/html');
                        const newNumberInput = doc.querySelector('input[name="print_order_number"]');
                        if (newNumberInput) {
                            document.querySelector('input[name="print_order_number"]').value = newNumberInput.value;
                        }
                    }).catch(function (error) {
                        console.error('Gagal mengambil nomor sequential dokumen.', error);
                    });
                });
            }
            
            function checkWarning(input) {
                const tr = input.closest('tr');
                if (!tr) return;
                const remainingEl = tr.querySelector('[data-remaining-qty]');
                if (!remainingEl) return;
                const remaining = parseInt(remainingEl.getAttribute('data-remaining-qty')) || 0;
                const inputVal = parseInt(input.value) || 0;
                const warningDiv = tr.querySelector('.warning-text');

                if (!warningDiv) return;

                // If input quantity is greater than remaining, trigger a clear warning message
                if (remaining > 0 && inputVal > remaining) {
                    const diff = inputVal - remaining;
                    warningDiv.textContent = 'Penjadwalan lebih (' + diff + ' pcs)';
                    warningDiv.classList.remove('hidden');
                } else if (remaining <= 0 && inputVal > 0) {
                    warningDiv.textContent = 'Penjadwalan lebih (' + inputVal + ' pcs)';
                    warningDiv.classList.remove('hidden');
                } else {
                    warningDiv.classList.add('hidden');
                }
            }

            qtyInputs.forEach(function (input) {
                input.addEventListener('input', function () {
                    checkWarning(input);
                    recalcSummary();
                    updateRowEstimasiRangkai(input.closest('tr'));
                });
                checkWarning(input);
                updateRowEstimasiRangkai(input.closest('tr'));
            });

            document.querySelectorAll('.isi-tanjek-input').forEach(function (input) {
                input.addEventListener('input', function () {
                    updateRowEstimasiRangkai(input.closest('tr'));
                });
            });

            function updateRowEstimasiRangkai(tr) {
                if (!tr) return;
                const qtyEl = tr.querySelector('.qty-input');
                const isiEl = tr.querySelector('.isi-tanjek-input');
                const displayEl = tr.querySelector('.estimasi-rangkai-display');
                if (!qtyEl || !isiEl || !displayEl) return;

                const qty = parseInt(qtyEl.value, 10);
                const isiRaw = String(isiEl.value || '').trim();
                const isValidInt = /^\d+$/.test(isiRaw);
                const isi = isValidInt ? parseInt(isiRaw, 10) : 0;

                if (!Number.isFinite(qty) || qty <= 0 || !isValidInt || isi <= 0) {
                    displayEl.textContent = '-';
                    return;
                }

                const estimasi = qty / isi;
                displayEl.textContent = estimasi.toLocaleString('id-ID', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                });
            }

            // Initial calculation on load
            recalcSummary();
        });
    </script>
@endsection

