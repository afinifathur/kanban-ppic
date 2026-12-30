@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full gap-4">
        <div class="shrink-0">
            <h1 class="text-lg font-bold text-slate-800 leading-tight">Edit Perintah Cetak: {{ $printOrder->print_order_number }}</h1>
            <p class="text-gray-500 text-[10px]">Ubah informasi dokumen atau kuantitas untuk Perintah Cetak draft ini</p>
        </div>
        <div class="flex flex-col items-end gap-1 shrink-0">
            <div id="selection-summary-bar" class="flex flex-wrap items-stretch divide-x divide-slate-200 bg-white border border-slate-200 rounded-lg shadow-sm shrink-0">
                <div class="flex items-center gap-2 px-2.5 py-1.5">
                    <span class="text-blue-500 text-sm" aria-hidden="true"><i class="fas fa-list"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Item</div>
                        <div id="summary-item-count" class="text-xs sm:text-sm font-bold text-slate-800 whitespace-nowrap" aria-live="polite">0 ITEM</div>
                    </div>
                </div>
                <div class="flex items-center gap-2 px-2.5 py-1.5">
                    <span class="text-indigo-500 text-sm" aria-hidden="true"><i class="fas fa-cubes"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Total Qty (PCS)</div>
                        <div id="summary-total-pcs" class="text-xs sm:text-sm font-bold text-slate-800 whitespace-nowrap" aria-live="polite">0 pcs</div>
                    </div>
                </div>
                <div class="flex items-center gap-2 px-2.5 py-1.5">
                    <span class="text-emerald-500 text-sm" aria-hidden="true"><i class="fas fa-weight-hanging"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider whitespace-nowrap">Total Berat (KG)</div>
                        <div id="summary-total-kg" class="text-xs sm:text-sm font-bold text-emerald-600 whitespace-nowrap" aria-live="polite">0.00 kg</div>
                    </div>
                </div>
                <div class="flex items-center gap-2 px-2.5 py-1.5 bg-amber-50/40">
                    <span class="text-amber-600 text-sm" aria-hidden="true"><i class="fas fa-fire"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-amber-700 uppercase tracking-wider whitespace-nowrap">Total Berat Bruto (KG)</div>
                        <div id="summary-bruto-weight" class="text-xs sm:text-sm font-bold text-amber-700 whitespace-nowrap" aria-live="polite">0.00 kg</div>
                    </div>
                </div>
                <div class="flex items-center gap-2 px-2.5 py-1.5 bg-sky-50/40">
                    <span class="text-sky-600 text-sm" aria-hidden="true"><i class="fas fa-balance-scale"></i></span>
                    <div class="text-right leading-tight">
                        <div class="text-[9px] font-bold text-sky-700 uppercase tracking-wider whitespace-nowrap">Total Berat Netto (KG)</div>
                        <div id="summary-netto-weight" class="text-xs sm:text-sm font-bold text-sky-700 whitespace-nowrap" aria-live="polite">0.00 kg</div>
                    </div>
                </div>
                <div class="flex items-center gap-2 px-2.5 py-1.5 bg-rose-50/40">
                    <span class="text-rose-600 text-sm" aria-hidden="true"><i class="fas fa-fill-drip"></i></span>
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
    <div class="max-w-6xl mx-auto">
        <form action="{{ route('lost-wax.print-orders.update', $printOrder) }}" method="POST" class="space-y-6">
            @csrf
            @method('PUT')

            <!-- Card Header info -->
            <div class="bg-white shadow-sm rounded-xl border border-slate-200 p-6">
                <h3 class="text-slate-800 font-bold mb-4 flex items-center gap-2 border-b border-slate-100 pb-2">
                    <i class="fas fa-file-invoice text-amber-500"></i> Informasi Dokumen Perintah Cetak
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">No Dokumen Perintah Cetak</label>
                        <input type="text" name="print_order_number" value="{{ old('print_order_number', $printOrder->print_order_number) }}" required
                            class="w-full bg-white border @error('print_order_number') border-red-500 @else border-slate-300 @enderror rounded-lg px-3 py-2 text-sm text-slate-700 font-mono focus:outline-none focus:border-amber-500">
                        @error('print_order_number')
                            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Tanggal Cetak / Produksi</label>
                        <input type="date" name="scheduled_date" id="scheduled_date" value="{{ old('scheduled_date', $printOrder->scheduled_date->format('Y-m-d')) }}" required
                            class="w-full bg-white border @error('scheduled_date') border-red-500 @else border-slate-300 @enderror rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:border-amber-500">
                        @error('scheduled_date')
                            <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <!-- Card Items table -->
            <div class="bg-white shadow-sm rounded-xl border border-slate-200 p-6">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <h3 class="text-slate-800 font-bold flex items-center gap-2">
                        <i class="fas fa-list text-amber-500"></i> Daftar Item Cetak Lilin
                    </h3>
                    @if($printOrder->status === 'DRAFT')
                        <button type="button" id="openAddItemModalBtn" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-3.5 rounded-lg text-xs shadow-sm transition-all flex items-center gap-1.5 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <i class="fas fa-plus-circle"></i> Tambah Item
                        </button>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full border-collapse border border-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="border border-slate-200 p-3 text-center w-12">No</th>
                                <th class="border border-slate-200 p-3 text-left">Kode Cust (Snapshot)</th>
                                <th class="border border-slate-200 p-3 text-left">Customer (Snapshot)</th>
                                <th class="border border-slate-200 p-3 text-left">Nama Produk (Snapshot)</th>
                                <th class="border border-slate-200 p-3 text-center">Planned Qty</th>
                                <th class="border border-slate-200 p-3 text-center">Belum Dijadwalkan (Sisa)</th>
                                <th class="border border-slate-200 p-3 text-center w-40">Qty Perintah Cetak</th>
                                <th class="border border-slate-200 p-3 text-center w-36">Isi per Tanjek</th>
                                <th class="border border-slate-200 p-3 text-center w-32">Estimasi Rangkai</th>
                                <th class="border border-slate-200 p-3 text-center w-36">Perkiraan Rak</th>
                                <th class="border border-slate-200 p-3 text-center w-16">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($printOrder->lines as $index => $line)
                                @php
                                    $plan = $line->productionPlan;
                                    // Sisa excluding current line quantity (so we add it back to show the sisa available before this line was made)
                                    $sisa = $plan ? ($plan->qty_remaining_scheduled + $line->qty_ordered) : 0;
                                    $oldRackAllocs = old("items.{$index}.rack_allocations");
                                    $existingAllocs = $line->rackAllocations ?? collect();
                                    $oldSplitMode = old("items.{$index}.split_mode");
                                    $isSplit = $oldSplitMode !== null
                                        ? $oldSplitMode === 'split'
                                        : ($oldRackAllocs !== null ? count($oldRackAllocs) > 0 : $existingAllocs->isNotEmpty());
                                    $childRowsData = $oldRackAllocs !== null
                                        ? array_values($oldRackAllocs)
                                        : ($existingAllocs->isNotEmpty()
                                            ? $existingAllocs->map(fn ($a) => ['perkiraan_rak' => $a->perkiraan_rak, 'qty_allocated' => $a->qty_allocated])->all()
                                            : []);
                                    $hasHistory = $line->hasExecutionHistory();
                                @endphp
                                <tr class="hover:bg-slate-50/50 transition-colors parent-item-row" data-item-index="{{ $index }}">
                                    <td class="border border-slate-200 p-3 text-center text-slate-400">
                                        {{ $index + 1 }}
                                        <input type="hidden" name="items[{{ $index }}][id]" value="{{ $line->id }}">
                                        <input type="hidden" name="items[{{ $index }}][split_mode]" class="split-mode-input" value="{{ $isSplit ? 'split' : 'single' }}">
                                    </td>
                                    <td class="border border-slate-200 p-3 font-mono text-xs font-bold text-slate-700">
                                        {{ $line->code }}
                                    </td>
                                    <td class="border border-slate-200 p-3 font-bold text-slate-700 uppercase">
                                        {{ $line->customer ?: '-' }}
                                    </td>
                                    <td class="border border-slate-200 p-3">
                                        <div class="font-bold text-slate-800">{{ $line->item_name }}</div>
                                        <div class="text-[10px] text-slate-500 font-mono">Size {{ $line->size ?: '-' }} | AISI {{ $line->aisi ?: '-' }}</div>
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center font-bold text-slate-600">
                                        {{ $plan ? number_format($plan->qty_planned) : '-' }}
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center font-bold text-slate-500" data-remaining-qty="{{ $sisa }}">
                                        @if($plan)
                                            @if($sisa < 0)
                                                <span class="text-amber-600">{{ number_format($sisa) }} (Lebih)</span>
                                            @else
                                                <span>{{ number_format($sisa) }}</span>
                                            @endif
                                        @else
                                            <span class="text-slate-400 font-normal italic">Rencana dihapus</span>
                                        @endif
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center">
                                        <input type="number" name="items[{{ $index }}][qty_ordered]" 
                                             value="{{ old("items.{$index}.qty_ordered", $line->qty_ordered) }}" 
                                             min="1" required
                                             data-weight-per-piece="{{ $line->productionPlan && $line->productionPlan->weight !== null ? $line->productionPlan->weight : '' }}"
                                             data-scope="{{ $line->productionPlan?->product_scope ?: 'UNKNOWN' }}"
                                             class="qty-input w-full bg-white border border-slate-300 rounded px-3 py-1.5 text-sm text-center font-bold text-slate-800 focus:outline-none focus:border-amber-500">
                                        <div class="warning-text text-[10px] text-amber-600 mt-1 font-semibold hidden">
                                            Over-scheduled!
                                        </div>
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center">
                                        <input type="number" name="items[{{ $index }}][isi_per_tanjek]"
                                            value="{{ old("items.{$index}.isi_per_tanjek", $line->isi_per_tanjek) }}"
                                            min="1" step="1" placeholder="-"
                                            class="isi-tanjek-input w-full bg-white border border-slate-300 rounded px-3 py-1.5 text-sm text-center font-bold text-slate-800 focus:outline-none focus:border-amber-500">
                                        @error("items.{$index}.isi_per_tanjek")
                                            <p class="text-red-500 text-[10px] mt-1">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center font-mono font-bold text-slate-700">
                                        @php
                                            $initEstimasi = ($line->isi_per_tanjek && $line->isi_per_tanjek > 0 && $line->qty_ordered > 0)
                                                ? number_format($line->qty_ordered / $line->isi_per_tanjek, 2, ',', '.')
                                                : '-';
                                        @endphp
                                        <span class="estimasi-rangkai-display">{{ $initEstimasi }}</span>
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center">
                                        <input type="text" name="items[{{ $index }}][perkiraan_rak]"
                                            value="{{ old("items.{$index}.perkiraan_rak", $line->perkiraan_rak) }}"
                                            maxlength="50" placeholder="Mis: 1, 1-1, A"
                                            class="parent-rak-input w-full min-w-[100px] bg-white border border-slate-300 rounded px-2.5 py-1.5 text-sm text-center font-semibold text-slate-800 focus:outline-none focus:border-amber-500 {{ $isSplit ? 'hidden' : '' }}">
                                        @if(! $hasHistory)
                                            <button type="button"
                                                class="btn-split-rack mt-1.5 inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 {{ $isSplit ? 'hidden' : '' }}"
                                                data-item-index="{{ $index }}">
                                                <i class="fas fa-code-branch"></i> Pecah ke Beberapa Rak
                                            </button>
                                            <span class="split-active-badge text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded px-2 py-0.5 {{ $isSplit ? 'inline-block' : 'hidden' }}">
                                                Dipecah ke Beberapa Rak
                                            </span>
                                        @else
                                            <span class="block text-[10px] text-slate-400 italic mt-1">Terkunci (ada hasil cetak)</span>
                                        @endif
                                        @error("items.{$index}.perkiraan_rak")
                                            <p class="text-red-500 text-[10px] mt-1">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="border border-slate-200 p-3 text-center">
                                        <button type="button"
                                            data-delete-url="{{ route('lost-wax.print-orders.lines.destroy', [$printOrder, $line->id]) }}"
                                            data-line-code="{{ $line->code }}"
                                            data-line-qty="{{ $line->qty_ordered }}"
                                            class="delete-line-btn bg-red-50 hover:bg-red-100 text-red-600 font-bold py-1.5 px-2.5 rounded text-xs border border-red-200 transition-all"
                                            title="Hapus Item">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <tr class="split-panel-row bg-indigo-50/40 {{ $isSplit ? '' : 'hidden' }}" data-item-index="{{ $index }}">
                                    <td colspan="11" class="border border-slate-200 p-4">
                                        <div class="bg-white border border-indigo-200 rounded-lg p-3 space-y-3">
                                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                                                <div class="text-xs font-bold text-indigo-900">
                                                    <i class="fas fa-sitemap mr-1.5 text-indigo-600"></i>
                                                    Alokasi Rak untuk {{ $line->code }} (Qty Parent: <span class="split-parent-qty font-mono">{{ number_format((int) old("items.{$index}.qty_ordered", $line->qty_ordered)) }}</span> PCS)
                                                </div>
                                                @if(! $hasHistory)
                                                    <div class="flex items-center gap-2">
                                                        <button type="button" class="btn-add-rack-child px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold" data-item-index="{{ $index }}">
                                                            <i class="fas fa-plus mr-1"></i> Tambah Rak
                                                        </button>
                                                        <button type="button" class="btn-cancel-split px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 text-[11px] font-bold" data-item-index="{{ $index }}">
                                                            Batalkan Pemecahan
                                                        </button>
                                                    </div>
                                                @endif
                                            </div>
                                            <table class="w-full text-xs border-collapse border border-slate-200">
                                                <thead class="bg-slate-50 text-slate-600 uppercase text-[10px]">
                                                    <tr>
                                                        <th class="border border-slate-200 p-2 text-left">Perkiraan Rak</th>
                                                        <th class="border border-slate-200 p-2 text-center w-36">Qty Alokasi (PCS)</th>
                                                        <th class="border border-slate-200 p-2 text-center w-32">Isi per Tanjek</th>
                                                        <th class="border border-slate-200 p-2 text-center w-32">Estimasi Rangkai</th>
                                                        <th class="border border-slate-200 p-2 text-center w-20">Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="split-children-tbody">
                                                    @foreach($childRowsData as $cIdx => $childRow)
                                                        <tr class="split-child-row">
                                                            <td class="border border-slate-200 p-2">
                                                                <input type="text"
                                                                    name="items[{{ $index }}][rack_allocations][{{ $cIdx }}][perkiraan_rak]"
                                                                    value="{{ $childRow['perkiraan_rak'] ?? '' }}"
                                                                    maxlength="50" placeholder="Mis: 1, 1-1, A"
                                                                    {{ $hasHistory ? 'readonly' : '' }}
                                                                    class="child-rak-input w-full bg-white border border-slate-300 rounded px-2.5 py-1 text-xs font-semibold text-slate-800">
                                                            </td>
                                                            <td class="border border-slate-200 p-2 text-center">
                                                                <input type="number"
                                                                    name="items[{{ $index }}][rack_allocations][{{ $cIdx }}][qty_allocated]"
                                                                    value="{{ $childRow['qty_allocated'] ?? '' }}"
                                                                    min="1" step="1" {{ $isSplit ? 'required' : '' }}
                                                                    {{ $hasHistory ? 'readonly' : '' }}
                                                                    class="child-qty-input w-full bg-white border border-slate-300 rounded px-2.5 py-1 text-xs text-center font-bold text-slate-800">
                                                            </td>
                                                            <td class="border border-slate-200 p-2 text-center font-mono text-slate-600 child-isi-readonly">
                                                                {{ old("items.{$index}.isi_per_tanjek", $line->isi_per_tanjek) ?: '-' }}
                                                            </td>
                                                            <td class="border border-slate-200 p-2 text-center font-mono font-bold text-slate-800 child-est-display">
                                                                @php
                                                                    $cIsi = (int) old("items.{$index}.isi_per_tanjek", $line->isi_per_tanjek);
                                                                    $cQty = (int) ($childRow['qty_allocated'] ?? 0);
                                                                @endphp
                                                                {{ ($cIsi > 0 && $cQty > 0) ? number_format($cQty / $cIsi, 2, ',', '.') : '-' }}
                                                            </td>
                                                            <td class="border border-slate-200 p-2 text-center">
                                                                @if(! $hasHistory)
                                                                    <button type="button" class="btn-remove-rack-child text-rose-600 hover:text-rose-800 font-bold text-xs px-2 py-1 rounded bg-rose-50 border border-rose-200">
                                                                        <i class="fas fa-times"></i>
                                                                    </button>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                            <div class="split-diff-banner flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded border text-xs font-bold">
                                                <div>
                                                    Total Alokasi: <span class="split-total-alloc font-mono">0</span> PCS
                                                    &bull; Qty Parent: <span class="split-target-qty font-mono">0</span> PCS
                                                </div>
                                                <div>
                                                    Selisih: <span class="split-diff-value font-mono">0</span> PCS
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Panel Simulasi Berat Per Rak (Manual Refresh) -->
            <div id="rack-simulation-panel" class="bg-white shadow-sm rounded-xl border border-slate-200 p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-slate-800 font-bold flex items-center gap-2">
                            <i class="fas fa-balance-scale-right text-indigo-600"></i>
                            SIMULASI BERAT PER RAK
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Estimasi PCS dan berat bruto per rak dari nilai form saat ini (manual refresh, tidak tersimpan ke database).
                            &bull; <span id="rack-sim-timestamp" class="font-mono text-slate-600">Belum dihitung</span>
                        </p>
                    </div>
                    <button type="button" id="btn-recalc-rack-sim"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition-all">
                        <i class="fas fa-calculator"></i>
                        <span>HITUNG ULANG SIMULASI</span>
                    </button>
                </div>

                <div id="rack-sim-stale-banner" class="hidden rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-bold text-amber-800 flex items-center gap-2">
                    <i class="fas fa-exclamation-triangle text-amber-600"></i>
                    <span>Data berubah — klik Hitung Ulang Simulasi untuk memperbarui.</span>
                </div>

                <div id="rack-sim-problematic-banner" class="hidden rounded-lg border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-800 flex items-center gap-2">
                    <i class="fas fa-exclamation-circle text-rose-600"></i>
                    <span id="rack-sim-problematic-text"></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-2.5 flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-600 uppercase">Total PCS Seluruh Rak</span>
                        <span id="rack-sim-total-pcs" class="text-sm font-black font-mono text-slate-900">—</span>
                    </div>
                    <div class="rounded-lg border border-amber-200 bg-amber-50/50 px-4 py-2.5 flex items-center justify-between">
                        <span class="text-xs font-bold text-amber-800 uppercase">Total Berat Bruto Seluruh Rak</span>
                        <span id="rack-sim-total-bruto" class="text-sm font-black font-mono text-amber-800">—</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="rack-sim-table" class="w-full text-xs text-left border-collapse border border-slate-200">
                        <thead class="bg-slate-50 text-slate-600 uppercase text-[10px]">
                            <tr>
                                <th class="border border-slate-200 p-2.5">Nama Rak</th>
                                <th class="border border-slate-200 p-2.5 text-center w-28">Alokasi</th>
                                <th class="border border-slate-200 p-2.5 text-right w-32">Total PCS</th>
                                <th class="border border-slate-200 p-2.5 text-right w-40">Total Bruto (KG)</th>
                                <th class="border border-slate-200 p-2.5 text-center w-44">Status Estimasi</th>
                            </tr>
                        </thead>
                        <tbody id="rack-sim-tbody">
                            <tr>
                                <td colspan="5" class="border border-slate-200 p-4 text-center text-slate-400 italic">
                                    Klik tombol <strong>HITUNG ULANG SIMULASI</strong> untuk menampilkan estimasi per rak.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Submit action -->
            <div class="flex justify-end gap-3">
                <a href="{{ route('lost-wax.print-orders.show', $printOrder) }}" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold py-2 px-6 rounded-lg text-sm transition-all">
                    Batal
                </a>
                <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white font-bold py-2 px-6 rounded-lg text-sm shadow transition-all flex items-center gap-2">
                    <i class="fas fa-save"></i> Perbarui Perintah Cetak
                </button>
            </div>
        </form>
    </div>

    <!-- Hidden helper form for deleting a single line -->
    <form id="delete-line-form" method="POST" class="hidden">
        @csrf
        @method('DELETE')
    </form>

    @if($printOrder->status === 'DRAFT')
        <!-- MODAL TAMBAH ITEM -->
        <div id="addItemModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4" aria-labelledby="add-item-modal-title" role="dialog" aria-modal="true">
            <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl border border-slate-200 transform transition-all flex flex-col max-h-[90vh]">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center">
                            <i class="fas fa-plus"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900" id="add-item-modal-title">Tambah Item ke Perintah Cetak</h3>
                            <p class="text-[11px] text-slate-500">Pilih Production Plan aktif untuk ditambahkan sebagai line baru</p>
                        </div>
                    </div>
                    <button type="button" id="closeAddItemModalBtn" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg text-sm">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <form action="{{ route('lost-wax.print-orders.lines.store', $printOrder) }}" method="POST" id="addItemForm" class="flex flex-col flex-1 overflow-hidden mt-4 space-y-4">
                    @csrf

                    <!-- Search Box -->
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-2.5 text-slate-400 text-xs"></i>
                        <input type="text" id="planSearchInput" placeholder="Cari Kode Produksi / Customer / Nama Produk..."
                            class="w-full pl-9 pr-4 py-2 border border-slate-300 rounded-lg text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                    </div>

                    <!-- Available Plans Table -->
                    <div class="border border-slate-200 rounded-lg overflow-y-auto max-h-56">
                        <table class="min-w-full text-xs divide-y divide-slate-200">
                            <thead class="bg-slate-50 sticky top-0">
                                <tr>
                                    <th class="p-2 text-left font-bold text-slate-600">Kode</th>
                                    <th class="p-2 text-left font-bold text-slate-600">Customer</th>
                                    <th class="p-2 text-left font-bold text-slate-600">Produk</th>
                                    <th class="p-2 text-center font-bold text-slate-600">Sisa Tersedia</th>
                                    <th class="p-2 text-center font-bold text-slate-600 w-16">Pilih</th>
                                </tr>
                            </thead>
                            <tbody id="availablePlansTableBody" class="divide-y divide-slate-100 bg-white">
                                @forelse($availablePlans ?? [] as $avPlan)
                                    @php
                                        $remaining = $avPlan->qty_remaining_scheduled;
                                    @endphp
                                    <tr class="plan-row hover:bg-indigo-50/50 cursor-pointer transition-colors"
                                        data-plan-id="{{ $avPlan->id }}"
                                        data-plan-code="{{ $avPlan->code }}"
                                        data-plan-customer="{{ $avPlan->customer }}"
                                        data-plan-product="{{ $avPlan->item_name }}"
                                        data-plan-size="{{ $avPlan->size }}"
                                        data-plan-aisi="{{ $avPlan->aisi }}"
                                        data-plan-remaining="{{ $remaining }}"
                                        data-plan-weight="{{ $avPlan->weight ?? 0 }}"
                                        data-search-text="{{ strtolower($avPlan->code . ' ' . $avPlan->customer . ' ' . $avPlan->item_name . ' ' . $avPlan->size . ' ' . $avPlan->aisi) }}">
                                        <td class="p-2 font-mono font-bold text-slate-700">{{ $avPlan->code }}</td>
                                        <td class="p-2 text-slate-700 uppercase">{{ $avPlan->customer ?: '-' }}</td>
                                        <td class="p-2">
                                            <div class="font-semibold text-slate-800">{{ $avPlan->item_name }}</div>
                                            <div class="text-[10px] text-slate-400 font-mono">{{ $avPlan->size }} · {{ $avPlan->aisi }}</div>
                                        </td>
                                        <td class="p-2 text-center font-bold text-indigo-700">{{ number_format($remaining) }} pcs</td>
                                        <td class="p-2 text-center">
                                            <button type="button" class="select-plan-btn bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold px-2 py-1 rounded text-[11px] border border-indigo-200">
                                                Pilih
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr id="emptyPlansRow">
                                        <td colspan="5" class="p-4 text-center text-slate-400 italic">
                                            Tidak ada Production Plan aktif yang tersedia untuk ditambahkan.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <!-- Selected Plan Form Details -->
                    <div id="selectedPlanSection" class="hidden bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-3">
                        <input type="hidden" name="production_plan_id" id="selectedPlanIdInput" value="">
                        
                        <div class="flex items-start justify-between">
                            <div>
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Item Dipilih</span>
                                <div class="font-bold text-slate-800 text-xs mt-0.5" id="selectedPlanTitle">-</div>
                                <div class="text-[10px] text-slate-500 font-mono" id="selectedPlanMeta">-</div>
                            </div>
                            <div class="text-right">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Maksimum Sisa</span>
                                <span class="font-bold text-indigo-700 text-xs" id="selectedPlanRemainingLabel">0 pcs</span>
                            </div>
                        </div>

                        <div class="border-t border-slate-200 pt-2 flex items-center justify-between gap-4">
                            <label for="modalQtyInput" class="text-xs font-bold text-slate-700 whitespace-nowrap">
                                Qty yang Ditambahkan: <span class="text-red-500">*</span>
                            </label>
                            <div class="flex items-center gap-1.5">
                                <input type="number" name="qty_ordered" id="modalQtyInput" min="1" max="1" required
                                    class="w-32 bg-white border border-slate-300 rounded-lg px-3 py-1.5 text-xs text-center font-bold text-slate-800 focus:outline-none focus:border-indigo-500">
                                <span class="text-xs text-slate-500">pcs</span>
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-4">
                            <label for="modalPerkiraanRakInput" class="text-xs font-bold text-slate-700 whitespace-nowrap">
                                Perkiraan Rak:
                            </label>
                            <input type="text" name="perkiraan_rak" id="modalPerkiraanRakInput" maxlength="50" placeholder="Mis: 1, 1-1, A"
                                class="w-40 bg-white border border-slate-300 rounded-lg px-3 py-1.5 text-xs text-center font-semibold text-slate-800 focus:outline-none focus:border-indigo-500">
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" id="cancelAddItemBtn" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-1.5 px-4 rounded-lg text-xs transition-all">
                            Batal
                        </button>
                        <button type="submit" id="submitAddItemBtn" disabled class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-5 rounded-lg text-xs shadow-sm transition-all flex items-center gap-1.5 opacity-50 cursor-not-allowed">
                            <i class="fas fa-plus"></i> Tambahkan ke Dokumen
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Alert / Concurrency Logic -->
    <script src="{{ asset('js/lost-wax-weight-calculator-v1.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const calc = window.LostWaxWeightCalculatorV1;
            // Watch qty inputs for warnings
            const qtyInputs = document.querySelectorAll('.qty-input');

            const summaryTotalPcsEl = document.getElementById('summary-total-pcs');
            const summaryTotalKgEl = document.getElementById('summary-total-kg');
            const summaryBrutoWeightEl = document.getElementById('summary-bruto-weight');
            const summaryNettoWeightEl = document.getElementById('summary-netto-weight');
            const summaryTuanganEl = document.getElementById('summary-tuangan');
            const summaryIncompleteBadgeEl = document.getElementById('summary-incomplete-badge');
            const summaryIncompleteTextEl = document.getElementById('summary-incomplete-text');
            const summaryItemCountEl = document.getElementById('summary-item-count');

            function formatPcs(value) {
                return calc.formatQty(value);
            }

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
                    countSuffix: ' ITEM',
                    qtyEl: summaryTotalPcsEl,
                    jadiEl: summaryTotalKgEl,
                    brutoEl: summaryBrutoWeightEl,
                    nettoEl: summaryNettoWeightEl,
                    tuanganEl: summaryTuanganEl,
                    incompleteBadgeEl: summaryIncompleteBadgeEl,
                    incompleteTextEl: summaryIncompleteTextEl,
                });
            }

            function checkWarning(input) {
                const tr = input.closest('tr');
                const remainingCell = tr.querySelector('[data-remaining-qty]');
                if (!remainingCell) return;
                
                const remaining = parseInt(remainingCell.getAttribute('data-remaining-qty')) || 0;
                const inputVal = parseInt(input.value) || 0;
                const warningDiv = tr.querySelector('.warning-text');

                // Check if user has scheduled more than what's available
                if (remaining > 0 && inputVal > remaining) {
                    const diff = inputVal - remaining;
                    warningDiv.textContent = 'Penjadwalan lebih (' + diff + ' pcs)';
                    warningDiv.classList.remove('hidden');
                } else {
                    warningDiv.classList.add('hidden');
                }
            }

            qtyInputs.forEach(input => {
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

            recalcSummary();

            // Delete single line (DRAFT-only)
            const deleteForm = document.getElementById('delete-line-form');
            document.querySelectorAll('.delete-line-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const url = btn.getAttribute('data-delete-url');
                    const code = btn.getAttribute('data-line-code');
                    const qty = btn.getAttribute('data-line-qty');

                    const message = 'Hapus item ' + code + ' dari Perintah Cetak?\n\n' + qty + ' pcs akan dikembalikan ke Rencana Cetak.';
                    if (confirm(message) && deleteForm) {
                        deleteForm.action = url;
                        deleteForm.submit();
                    }
                });
            });

            // Modal Add Item Logic
            const openModalBtn = document.getElementById('openAddItemModalBtn');
            const closeModalBtn = document.getElementById('closeAddItemModalBtn');
            const cancelModalBtn = document.getElementById('cancelAddItemBtn');
            const modal = document.getElementById('addItemModal');
            const planSearchInput = document.getElementById('planSearchInput');
            const planRows = document.querySelectorAll('.plan-row');
            const selectedPlanSection = document.getElementById('selectedPlanSection');
            const selectedPlanIdInput = document.getElementById('selectedPlanIdInput');
            const selectedPlanTitle = document.getElementById('selectedPlanTitle');
            const selectedPlanMeta = document.getElementById('selectedPlanMeta');
            const selectedPlanRemainingLabel = document.getElementById('selectedPlanRemainingLabel');
            const modalQtyInput = document.getElementById('modalQtyInput');
            const submitAddItemBtn = document.getElementById('submitAddItemBtn');

            function openModal() {
                if (modal) {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    if (planSearchInput) {
                        planSearchInput.value = '';
                        filterPlans('');
                        planSearchInput.focus();
                    }
                }
            }

            function closeModal() {
                if (modal) {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                }
            }

            function filterPlans(query) {
                const q = (query || '').toLowerCase().trim();
                let visibleCount = 0;
                planRows.forEach(row => {
                    const text = row.getAttribute('data-search-text') || '';
                    if (!q || text.includes(q)) {
                        row.classList.remove('hidden');
                        visibleCount++;
                    } else {
                        row.classList.add('hidden');
                    }
                });
            }

            if (openModalBtn) {
                openModalBtn.addEventListener('click', openModal);
            }

            if (closeModalBtn) {
                closeModalBtn.addEventListener('click', closeModal);
            }

            if (cancelModalBtn) {
                cancelModalBtn.addEventListener('click', closeModal);
            }

            if (modal) {
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) {
                        closeModal();
                    }
                });
            }

            document.addEventListener('keydown', function (e) {
                if (modal && !modal.classList.contains('hidden') && e.key === 'Escape') {
                    closeModal();
                }
            });

            if (planSearchInput) {
                planSearchInput.addEventListener('input', function () {
                    filterPlans(this.value);
                });
            }

            // Plan row selection
            planRows.forEach(row => {
                row.addEventListener('click', function () {
                    const planId = this.getAttribute('data-plan-id');
                    const code = this.getAttribute('data-plan-code');
                    const cust = this.getAttribute('data-plan-customer') || '-';
                    const product = this.getAttribute('data-plan-product');
                    const size = this.getAttribute('data-plan-size') || '-';
                    const aisi = this.getAttribute('data-plan-aisi') || '-';
                    const remaining = parseInt(this.getAttribute('data-plan-remaining'), 10) || 0;

                    // Highlight selected row
                    planRows.forEach(r => r.classList.remove('bg-indigo-100'));
                    this.classList.add('bg-indigo-100');

                    // Fill selection details
                    selectedPlanIdInput.value = planId;
                    selectedPlanTitle.textContent = `${code} · ${product}`;
                    selectedPlanMeta.textContent = `Customer: ${cust} | Size: ${size} | AISI: ${aisi}`;
                    selectedPlanRemainingLabel.textContent = `${formatPcs(remaining)} pcs`;

                    modalQtyInput.max = remaining;
                    modalQtyInput.value = remaining;
                    modalQtyInput.min = 1;

                    selectedPlanSection.classList.remove('hidden');
                    submitAddItemBtn.disabled = false;
                    submitAddItemBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                    modalQtyInput.focus();
                });
            });

            // Parent-Child Rack Allocation Split UI
            function refreshSplitPanel(itemIndex) {
                const parentRow = document.querySelector(`.parent-item-row[data-item-index="${itemIndex}"]`);
                const splitRow = document.querySelector(`.split-panel-row[data-item-index="${itemIndex}"]`);
                if (!parentRow || !splitRow) return;

                const parentQty = parseInt(parentRow.querySelector('.qty-input')?.value || '0', 10) || 0;
                const parentIsi = parseInt(parentRow.querySelector('.isi-tanjek-input')?.value || '0', 10) || 0;
                const isSplit = parentRow.querySelector('.split-mode-input')?.value === 'split';

                const parentQtyLabel = splitRow.querySelector('.split-parent-qty');
                const targetQtyLabel = splitRow.querySelector('.split-target-qty');
                if (parentQtyLabel) parentQtyLabel.textContent = parentQty.toLocaleString('en-US');
                if (targetQtyLabel) targetQtyLabel.textContent = parentQty.toLocaleString('en-US');

                const tbody = splitRow.querySelector('.split-children-tbody');
                const childRows = tbody ? Array.from(tbody.querySelectorAll('.split-child-row')) : [];
                let sumAlloc = 0;

                childRows.forEach((cr, cIdx) => {
                    const rakInput = cr.querySelector('.child-rak-input');
                    const qtyInput = cr.querySelector('.child-qty-input');
                    const isiCell = cr.querySelector('.child-isi-readonly');
                    const estCell = cr.querySelector('.child-est-display');

                    if (rakInput) rakInput.name = `items[${itemIndex}][rack_allocations][${cIdx}][perkiraan_rak]`;
                    if (qtyInput) {
                        qtyInput.name = `items[${itemIndex}][rack_allocations][${cIdx}][qty_allocated]`;
                        qtyInput.required = isSplit;
                    }

                    const cQty = parseInt(qtyInput?.value || '0', 10) || 0;
                    sumAlloc += cQty;

                    if (isiCell) isiCell.textContent = parentIsi > 0 ? parentIsi : '-';
                    if (estCell) {
                        estCell.textContent = (parentIsi > 0 && cQty > 0)
                            ? (cQty / parentIsi).toFixed(2).replace('.', ',')
                            : '-';
                    }
                });

                const diff = sumAlloc - parentQty;
                const totalEl = splitRow.querySelector('.split-total-alloc');
                const diffEl = splitRow.querySelector('.split-diff-value');
                const banner = splitRow.querySelector('.split-diff-banner');

                if (totalEl) totalEl.textContent = sumAlloc.toLocaleString('en-US');
                if (diffEl) diffEl.textContent = (diff > 0 ? '+' : '') + diff.toLocaleString('en-US');
                if (banner) {
                    banner.classList.remove('bg-emerald-50', 'border-emerald-300', 'text-emerald-800', 'bg-rose-50', 'border-rose-300', 'text-rose-800');
                    if (diff === 0 && sumAlloc > 0) {
                        banner.classList.add('bg-emerald-50', 'border-emerald-300', 'text-emerald-800');
                    } else {
                        banner.classList.add('bg-rose-50', 'border-rose-300', 'text-rose-800');
                    }
                }
            }

            function appendChildRow(itemIndex, rakValue = '', qtyValue = '') {
                const splitRow = document.querySelector(`.split-panel-row[data-item-index="${itemIndex}"]`);
                const tbody = splitRow?.querySelector('.split-children-tbody');
                if (!tbody) return;

                const tr = document.createElement('tr');
                tr.className = 'split-child-row';
                tr.innerHTML = `
                    <td class="border border-slate-200 p-2">
                        <input type="text" maxlength="50" placeholder="Mis: 1, 1-1, A"
                            class="child-rak-input w-full bg-white border border-slate-300 rounded px-2.5 py-1 text-xs font-semibold text-slate-800">
                    </td>
                    <td class="border border-slate-200 p-2 text-center">
                        <input type="number" min="1" step="1"
                            class="child-qty-input w-full bg-white border border-slate-300 rounded px-2.5 py-1 text-xs text-center font-bold text-slate-800">
                    </td>
                    <td class="border border-slate-200 p-2 text-center font-mono text-slate-600 child-isi-readonly">-</td>
                    <td class="border border-slate-200 p-2 text-center font-mono font-bold text-slate-800 child-est-display">-</td>
                    <td class="border border-slate-200 p-2 text-center">
                        <button type="button" class="btn-remove-rack-child text-rose-600 hover:text-rose-800 font-bold text-xs px-2 py-1 rounded bg-rose-50 border border-rose-200">
                            <i class="fas fa-times"></i>
                        </button>
                    </td>
                `;
                const rakEl = tr.querySelector('.child-rak-input');
                const qtyEl = tr.querySelector('.child-qty-input');
                if (rakEl) rakEl.value = rakValue ?? '';
                if (qtyEl) qtyEl.value = qtyValue ?? '';
                tbody.appendChild(tr);
                refreshSplitPanel(itemIndex);
            }

            document.querySelectorAll('.btn-split-rack').forEach(btn => {
                btn.addEventListener('click', function () {
                    const idx = this.getAttribute('data-item-index');
                    const parentRow = document.querySelector(`.parent-item-row[data-item-index="${idx}"]`);
                    const splitRow = document.querySelector(`.split-panel-row[data-item-index="${idx}"]`);
                    if (!parentRow || !splitRow) return;

                    parentRow.querySelector('.split-mode-input').value = 'split';
                    parentRow.querySelector('.parent-rak-input')?.classList.add('hidden');
                    this.classList.add('hidden');
                    parentRow.querySelector('.split-active-badge')?.classList.remove('hidden');
                    parentRow.querySelector('.split-active-badge')?.classList.add('inline-block');
                    splitRow.classList.remove('hidden');

                    const tbody = splitRow.querySelector('.split-children-tbody');
                    if (tbody && tbody.querySelectorAll('.split-child-row').length === 0) {
                        const parentRak = parentRow.querySelector('.parent-rak-input')?.value || '';
                        const parentQty = parentRow.querySelector('.qty-input')?.value || '';
                        appendChildRow(idx, parentRak, parentQty);
                        appendChildRow(idx, '', '');
                    } else {
                        refreshSplitPanel(idx);
                    }
                });
            });

            document.querySelectorAll('.btn-cancel-split').forEach(btn => {
                btn.addEventListener('click', function () {
                    const idx = this.getAttribute('data-item-index');
                    const parentRow = document.querySelector(`.parent-item-row[data-item-index="${idx}"]`);
                    const splitRow = document.querySelector(`.split-panel-row[data-item-index="${idx}"]`);
                    if (!parentRow || !splitRow) return;

                    parentRow.querySelector('.split-mode-input').value = 'single';
                    parentRow.querySelector('.parent-rak-input')?.classList.remove('hidden');
                    parentRow.querySelector('.btn-split-rack')?.classList.remove('hidden');
                    parentRow.querySelector('.split-active-badge')?.classList.add('hidden');
                    splitRow.classList.add('hidden');
                    const tbody = splitRow.querySelector('.split-children-tbody');
                    if (tbody) tbody.innerHTML = '';
                    refreshSplitPanel(idx);
                });
            });

            document.querySelectorAll('.btn-add-rack-child').forEach(btn => {
                btn.addEventListener('click', function () {
                    appendChildRow(this.getAttribute('data-item-index'));
                });
            });

            document.addEventListener('click', function (e) {
                const removeBtn = e.target.closest('.btn-remove-rack-child');
                if (!removeBtn) return;
                const splitRow = removeBtn.closest('.split-panel-row');
                const idx = splitRow?.getAttribute('data-item-index');
                const cr = removeBtn.closest('.split-child-row');
                if (cr) cr.remove();
                if (idx !== null) refreshSplitPanel(idx);
            });

            document.addEventListener('input', function (e) {
                if (e.target.classList.contains('child-qty-input')) {
                    const splitRow = e.target.closest('.split-panel-row');
                    if (splitRow) refreshSplitPanel(splitRow.getAttribute('data-item-index'));
                } else if (e.target.classList.contains('qty-input') || e.target.classList.contains('isi-tanjek-input')) {
                    const parentRow = e.target.closest('.parent-item-row');
                    if (parentRow) refreshSplitPanel(parentRow.getAttribute('data-item-index'));
                }
            });

            document.querySelectorAll('.split-panel-row').forEach(sr => {
                refreshSplitPanel(sr.getAttribute('data-item-index'));
            });

            // Simulasi Berat Per Rak (Manual Refresh + Stale State)
            const btnRecalcRackSim = document.getElementById('btn-recalc-rack-sim');
            const rackSimStaleBanner = document.getElementById('rack-sim-stale-banner');
            const rackSimProbBanner = document.getElementById('rack-sim-problematic-banner');
            const rackSimProbText = document.getElementById('rack-sim-problematic-text');
            const rackSimTotalPcsEl = document.getElementById('rack-sim-total-pcs');
            const rackSimTotalBrutoEl = document.getElementById('rack-sim-total-bruto');
            const rackSimTimestampEl = document.getElementById('rack-sim-timestamp');
            const rackSimTbodyEl = document.getElementById('rack-sim-tbody');

            let hasCalculatedSimulation = false;
            let isSimulationStale = false;

            function escapeSimHtml(str) {
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function markSimulationStale() {
                if (!hasCalculatedSimulation) return;
                isSimulationStale = true;
                if (rackSimStaleBanner) {
                    rackSimStaleBanner.classList.remove('hidden');
                }
            }

            function collectRackSimulationEntries() {
                const entries = [];
                document.querySelectorAll('tr.parent-item-row').forEach(function (parentRow) {
                    const idx = parentRow.getAttribute('data-item-index');
                    const qtyInput = parentRow.querySelector('.qty-input');
                    const weight = qtyInput ? qtyInput.getAttribute('data-weight-per-piece') : '';
                    const scope = qtyInput ? qtyInput.getAttribute('data-scope') : 'UNKNOWN';
                    const splitMode = parentRow.querySelector('.split-mode-input')?.value || 'single';

                    if (splitMode === 'split') {
                        const splitRow = document.querySelector(`.split-panel-row[data-item-index="${idx}"]`);
                        const childRows = splitRow ? splitRow.querySelectorAll('.split-child-row') : [];
                        childRows.forEach(function (cr) {
                            const childQtyRaw = parseInt(cr.querySelector('.child-qty-input')?.value || '0', 10);
                            const childQty = (!isNaN(childQtyRaw) && childQtyRaw > 0) ? childQtyRaw : 0;
                            const childRak = cr.querySelector('.child-rak-input')?.value || '';
                            entries.push({
                                rak: childRak,
                                qty: childQty,
                                weight: weight,
                                scope: scope,
                            });
                        });
                    } else {
                        const parentQtyRaw = parseInt(qtyInput?.value || '0', 10);
                        const parentQty = (!isNaN(parentQtyRaw) && parentQtyRaw > 0) ? parentQtyRaw : 0;
                        const parentRak = parentRow.querySelector('.parent-rak-input')?.value || '';
                        entries.push({
                            rak: parentRak,
                            qty: parentQty,
                            weight: weight,
                            scope: scope,
                        });
                    }
                });

                return entries;
            }

            function runRackSimulation() {
                if (!calc || !rackSimTbodyEl) return;

                const allEntries = collectRackSimulationEntries();
                const groupsMap = {};

                allEntries.forEach(function (entry) {
                    const trimmed = String(entry.rak || '').trim();
                    const rackName = trimmed !== '' ? trimmed : 'BELUM DITENTUKAN';
                    if (!groupsMap[rackName]) {
                        groupsMap[rackName] = [];
                    }
                    groupsMap[rackName].push({
                        qty: entry.qty,
                        weight: entry.weight,
                        scope: entry.scope,
                    });
                });

                const rackNames = Object.keys(groupsMap).sort(function (a, b) {
                    if (a === 'BELUM DITENTUKAN') return 1;
                    if (b === 'BELUM DITENTUKAN') return -1;
                    return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
                });

                const grandSummary = calc.computeSummary(allEntries);

                if (rackSimTotalPcsEl) {
                    rackSimTotalPcsEl.textContent = calc.formatQty(grandSummary.totalQty) + ' pcs';
                }
                if (rackSimTotalBrutoEl) {
                    rackSimTotalBrutoEl.textContent = (grandSummary.itemCount > 0 && grandSummary.totalBruto > 0)
                        ? calc.formatWeight(grandSummary.totalBruto) + ' kg'
                        : (grandSummary.problematicItemCount > 0 ? 'Belum tersedia' : '0.00 kg');
                }

                if (rackSimProbBanner && rackSimProbText) {
                    if (grandSummary.problematicItemCount > 0) {
                        const reasons = [];
                        if (grandSummary.unknownCount > 0) reasons.push(grandSummary.unknownCount + ' UNKNOWN');
                        if (grandSummary.missingWeightCount > 0) reasons.push(grandSummary.missingWeightCount + ' BERAT TIDAK TERSEDIA');
                        if (grandSummary.invalidWeightCount > 0) reasons.push(grandSummary.invalidWeightCount + ' BERAT TIDAK VALID');
                        rackSimProbText.textContent = 'Terdapat ' + grandSummary.problematicItemCount + ' alokasi dengan estimasi bruto tidak lengkap (' + reasons.join(', ') + ').';
                        rackSimProbBanner.classList.remove('hidden');
                    } else {
                        rackSimProbBanner.classList.add('hidden');
                    }
                }

                if (rackNames.length === 0) {
                    rackSimTbodyEl.innerHTML = '<tr><td colspan="5" class="border border-slate-200 p-4 text-center text-slate-400 italic">Tidak ada item alokasi pada Perintah Cetak ini.</td></tr>';
                } else {
                    rackSimTbodyEl.innerHTML = rackNames.map(function (rackName) {
                        const groupItems = groupsMap[rackName];
                        const rSummary = calc.computeSummary(groupItems);
                        const hasProblem = rSummary.problematicItemCount > 0;
                        const brutoDisplay = rSummary.totalBruto > 0
                            ? calc.formatWeight(rSummary.totalBruto) + ' kg'
                            : (hasProblem ? 'Belum tersedia' : '0.00 kg');

                        const statusBadge = hasProblem
                            ? '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 font-bold text-[10px]">' + rSummary.problematicItemCount + ' item bermasalah</span>'
                            : '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold text-[10px]">Lengkap</span>';

                        return '<tr class="hover:bg-slate-50/70">'
                            + '<td class="border border-slate-200 p-2.5 font-bold text-slate-800">' + escapeSimHtml(rackName) + '</td>'
                            + '<td class="border border-slate-200 p-2.5 text-center font-mono text-slate-600">' + rSummary.itemCount + '</td>'
                            + '<td class="border border-slate-200 p-2.5 text-right font-mono font-bold text-slate-900">' + calc.formatQty(rSummary.totalQty) + ' pcs</td>'
                            + '<td class="border border-slate-200 p-2.5 text-right font-mono font-bold text-amber-700">' + brutoDisplay + '</td>'
                            + '<td class="border border-slate-200 p-2.5 text-center">' + statusBadge + '</td>'
                            + '</tr>';
                    }).join('');
                }

                hasCalculatedSimulation = true;
                isSimulationStale = false;
                if (rackSimStaleBanner) {
                    rackSimStaleBanner.classList.add('hidden');
                }
                if (rackSimTimestampEl) {
                    const now = new Date();
                    const hh = String(now.getHours()).padStart(2, '0');
                    const mm = String(now.getMinutes()).padStart(2, '0');
                    const ss = String(now.getSeconds()).padStart(2, '0');
                    rackSimTimestampEl.textContent = 'Terakhir dihitung: ' + hh + ':' + mm + ':' + ss;
                }
            }

            if (btnRecalcRackSim) {
                btnRecalcRackSim.addEventListener('click', runRackSimulation);
            }

            document.addEventListener('input', function (e) {
                if (
                    e.target.classList.contains('qty-input') ||
                    e.target.classList.contains('parent-rak-input') ||
                    e.target.classList.contains('child-qty-input') ||
                    e.target.classList.contains('child-rak-input')
                ) {
                    markSimulationStale();
                }
            });

            document.addEventListener('click', function (e) {
                if (
                    e.target.closest('.btn-split-rack') ||
                    e.target.closest('.btn-cancel-split') ||
                    e.target.closest('.btn-add-rack-child') ||
                    e.target.closest('.btn-remove-rack-child')
                ) {
                    markSimulationStale();
                }
            });
        });
    </script>
@endsection
