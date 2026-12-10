@extends('layouts.app')

@section('title', 'Lost Wax — Correction Workspace ' . $castingResult->heat_number)

@section('top_bar')
<div class="flex items-center justify-between w-full min-w-0 gap-2">
    <div class="flex flex-col min-w-0">
        <div class="flex items-center gap-1.5 text-[11px] text-slate-400 font-medium">
            <a href="{{ route('lost-wax.casting-results.index') }}" class="hover:text-amber-600 transition-colors">Hasil Cor Lost Wax</a>
            <span class="text-slate-300">•</span>
            <span class="text-amber-600 font-bold">Correction Workspace (Review)</span>
        </div>
        <div class="flex items-baseline gap-2 min-w-0">
            <h1 class="text-base font-bold text-slate-900 leading-tight tracking-tight truncate">
                Workspace Koreksi Heat: <span class="font-mono text-amber-600">{{ $castingResult->heat_number }}</span>
            </h1>
            <span class="hidden sm:inline text-[11px] text-slate-500 font-mono">
                CR#{{ $castingResult->id }}
            </span>
        </div>
    </div>
    <div class="flex items-center gap-1.5 shrink-0">
        <a href="{{ route('lost-wax.casting-results.show', $castingResult) }}"
           class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 transition shadow-xs">
            <i class="fas fa-eye mr-1.5 text-slate-500"></i> Detail Transaksi
        </a>
        <a href="{{ route('lost-wax.casting-results.index') }}"
           class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-900 text-white transition shadow-xs">
            <i class="fas fa-arrow-left mr-1.5"></i> Kembali
        </a>
    </div>
</div>

@can(\App\Services\LostWax\LostWaxCastingResultService::PERMISSION_CORRECT_CASTING_RESULT)
@if(! $headerBlocksCorrection)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const panel = document.getElementById('appendTreePanel');
    const btnToggle = document.getElementById('btnToggleAppendPanel');
    const btnClose = document.getElementById('btnCloseAppendPanel');
    const barcodeInput = document.getElementById('appendBarcodeInput');
    const btnLookup = document.getElementById('btnLookupAppendBarcode');
    const feedback = document.getElementById('appendLookupFeedback');
    const cartBody = document.getElementById('appendCartBody');
    const hiddenInputs = document.getElementById('appendTreeHiddenInputs');
    const countEl = document.getElementById('appendSelectedCount');
    const pcsEl = document.getElementById('appendSelectedPcs');
    const btnSubmit = document.getElementById('btnSubmitAppend');
    const idempotencyInput = document.getElementById('appendIdempotencyKey');
    const form = document.getElementById('appendTreesForm');

    const pfktrMap = @json($pfktrSummaries->keyBy('production_code'));
    const lookupUrl = @json(route('lost-wax.casting-results.lookup-tree'));
    const selectedTrees = new Map();

    if (idempotencyInput && !idempotencyInput.value) {
        idempotencyInput.value = (window.crypto && crypto.randomUUID)
            ? crypto.randomUUID()
            : 'append-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
    }

    function showFeedback(isError, msg) {
        if (!feedback) return;
        feedback.textContent = msg;
        feedback.className = isError
            ? 'text-xs px-3 py-2 rounded-lg bg-rose-50 text-rose-800 border border-rose-200 font-semibold'
            : 'text-xs px-3 py-2 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold';
        feedback.classList.remove('hidden');
    }

    function renderCart() {
        cartBody.innerHTML = '';
        hiddenInputs.innerHTML = '';
        let totalPcs = 0;
        let hasLockedPfktr = false;

        if (selectedTrees.size === 0) {
            cartBody.innerHTML = '<tr><td colspan="6" class="px-3 py-4 text-center text-slate-400">Belum ada pohon dipilih.</td></tr>';
            countEl.textContent = '0';
            pcsEl.textContent = '0';
            btnSubmit.disabled = true;
            return;
        }

        selectedTrees.forEach((t) => {
            totalPcs += parseInt(t.usable_quantity || 0, 10);
            const targetPfktr = pfktrMap[t.production_code] || null;
            const pfktrLabel = targetPfktr ? targetPfktr.eligibility_label : 'NEW / NOT TRANSFERRED';
            const locked = targetPfktr ? Boolean(targetPfktr.is_locked) : false;
            if (locked) hasLockedPfktr = true;

            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'tree_ids[]';
            inp.value = t.tree_id;
            hiddenInputs.appendChild(inp);

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="px-3 py-2 font-mono font-bold">${t.barcode}</td>
                <td class="px-3 py-2 font-mono">${t.production_code}</td>
                <td class="px-3 py-2">${t.item_name}</td>
                <td class="px-3 py-2 text-right font-mono font-bold">${t.usable_quantity}</td>
                <td class="px-3 py-2">
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold ${locked ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'}">${pfktrLabel}</span>
                </td>
                <td class="px-3 py-2 text-center">
                    <button type="button" data-remove-id="${t.tree_id}" class="text-rose-600 hover:text-rose-800 font-bold text-xs cursor-pointer">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;
            cartBody.appendChild(tr);
        });

        countEl.textContent = String(selectedTrees.size);
        pcsEl.textContent = totalPcs.toLocaleString('id-ID');
        btnSubmit.disabled = selectedTrees.size === 0 || hasLockedPfktr;
    }

    async function lookupAndAdd() {
        const barcode = (barcodeInput.value || '').trim();
        if (!barcode) return;

        for (const t of selectedTrees.values()) {
            if (t.barcode.toLowerCase() === barcode.toLowerCase()) {
                showFeedback(true, `Barcode [${barcode}] sudah ada di daftar append.`);
                return;
            }
        }

        btnLookup.disabled = true;
        try {
            const resp = await axios.get(lookupUrl, { params: { barcode } });
            const data = resp.data?.data;
            if (!data || selectedTrees.has(data.tree_id)) {
                showFeedback(true, `Barcode [${barcode}] sudah dipilih.`);
                return;
            }
            selectedTrees.set(data.tree_id, data);
            barcodeInput.value = '';
            renderCart();
            showFeedback(false, `Barcode [${data.barcode}] (${data.production_code}, ${data.usable_quantity} PCS) siap ditambahkan.`);
        } catch (err) {
            const msg = err.response?.data?.message || 'Gagal memeriksa barcode.';
            showFeedback(true, msg);
        } finally {
            btnLookup.disabled = false;
            barcodeInput.focus();
        }
    }

    btnToggle?.addEventListener('click', () => {
        panel.classList.remove('hidden');
        barcodeInput?.focus();
    });
    btnClose?.addEventListener('click', () => panel.classList.add('hidden'));
    btnLookup?.addEventListener('click', lookupAndAdd);
    barcodeInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            lookupAndAdd();
        }
    });
    cartBody?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-remove-id]');
        if (!btn) return;
        selectedTrees.delete(parseInt(btn.dataset.removeId, 10));
        renderCart();
    });
    form?.addEventListener('submit', () => {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Menyimpan...';
    });
});
</script>
@endif
@endcan
@endsection

@section('content')
<div class="space-y-4">

    {{-- Flash Messages --}}
    @if(session('success'))
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs">
        <i class="fas fa-check-circle text-emerald-600"></i>
        <span>{{ session('success') }}</span>
    </div>
    @endif

    @if($errors->any())
    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-xl text-xs shadow-xs">
        <div class="font-bold flex items-center gap-1.5 mb-1">
            <i class="fas fa-exclamation-triangle text-rose-600"></i> Koreksi gagal diproses:
        </div>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    {{-- Correction Action Bar --}}
    <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div class="text-xs text-slate-700">
            <div class="font-bold text-slate-900 flex items-center gap-1.5">
                <i class="fas fa-sliders-h text-amber-600"></i>
                Panel Koreksi Heat Number ({{ $castingResult->heat_number }} — CR#{{ $castingResult->id }})
            </div>
            <p class="text-[11px] text-slate-500 mt-0.5">
                @if($headerBlocksCorrection)
                    Header ini tidak dapat menerima append/koreksi ({{ $isPendingReview ? 'PENDING_REVIEW' : ($isLegacySecondary ? 'Legacy Secondary — gunakan header primer' : 'CANCELLED') }}).
                @else
                    Append Tree aktif. Remove dan Transfer akan diaktifkan pada fase berikutnya.
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @can(\App\Services\LostWax\LostWaxCastingResultService::PERMISSION_CORRECT_CASTING_RESULT)
                @if(! $headerBlocksCorrection)
                    <button type="button" id="btnToggleAppendPanel"
                            class="px-3 py-1.5 rounded-lg text-[11px] font-bold bg-amber-600 hover:bg-amber-700 text-white shadow-xs transition cursor-pointer">
                        <i class="fas fa-plus mr-1"></i> Append Tree
                    </button>
                @else
                    <button type="button" disabled
                            class="px-3 py-1.5 rounded-lg text-[11px] font-semibold bg-slate-200 text-slate-500 border border-slate-300 cursor-not-allowed">
                        <i class="fas fa-plus mr-1"></i> Append Tree (Terkunci oleh Status Header)
                    </button>
                @endif
            @endcan
            <button type="button" disabled title="Coming in Phase 1.7B.3–1.7B.4"
                    class="px-3 py-1.5 rounded-lg text-[11px] font-semibold bg-slate-200 text-slate-500 border border-slate-300 cursor-not-allowed">
                <i class="fas fa-minus-circle mr-1"></i> Remove Tree (Coming in Phase 1.7B.3–1.7B.4)
            </button>
            <button type="button" disabled title="Coming in Phase 1.7B.3–1.7B.4"
                    class="px-3 py-1.5 rounded-lg text-[11px] font-semibold bg-slate-200 text-slate-500 border border-slate-300 cursor-not-allowed">
                <i class="fas fa-exchange-alt mr-1"></i> Transfer Heat (Coming in Phase 1.7B.3–1.7B.4)
            </button>
        </div>
    </div>

    {{-- Interactive Append Tree Panel (Phase 1.7B.2) --}}
    @can(\App\Services\LostWax\LostWaxCastingResultService::PERMISSION_CORRECT_CASTING_RESULT)
    @if(! $headerBlocksCorrection)
    <div id="appendTreePanel" class="hidden bg-white border-2 border-amber-300 rounded-xl p-4 shadow-sm space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-100 pb-3">
            <div>
                <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                    Append Tree ke Heat <span class="font-mono text-amber-600">{{ $castingResult->heat_number }}</span> (CR#{{ $castingResult->id }})
                </h2>
                <p class="text-[11px] text-slate-500">Scan atau ketik barcode Traveler Card Siap Cor untuk ditambahkan ke transaksi ini.</p>
            </div>
            <button type="button" id="btnCloseAppendPanel" class="text-xs text-slate-500 hover:text-slate-800 font-semibold self-start sm:self-auto">
                <i class="fas fa-times mr-1"></i> Tutup
            </button>
        </div>

        <div class="flex flex-col sm:flex-row gap-2">
            <input type="text" id="appendBarcodeInput" placeholder="Scan / ketik barcode pohon (contoh: LWT-...) lalu Enter"
                   class="flex-1 bg-white border border-slate-300 rounded-lg px-3 py-2 text-xs font-mono text-slate-900 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500">
            <button type="button" id="btnLookupAppendBarcode"
                    class="px-4 py-2 rounded-lg text-xs font-bold bg-slate-800 hover:bg-slate-900 text-white transition cursor-pointer shrink-0">
                <i class="fas fa-search mr-1"></i> Cek &amp; Tambah Barcode
            </button>
        </div>

        <div id="appendLookupFeedback" class="hidden text-xs px-3 py-2 rounded-lg"></div>

        <form id="appendTreesForm" method="POST" action="{{ route('lost-wax.casting-results.append-trees', $castingResult) }}" class="space-y-3">
            @csrf
            <input type="hidden" name="idempotency_key" id="appendIdempotencyKey" value="">
            <div id="appendTreeHiddenInputs"></div>

            <div class="overflow-x-auto border border-slate-200 rounded-lg">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-600 uppercase text-[10px] font-bold border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-2">Barcode</th>
                            <th class="px-3 py-2">Kode Produksi</th>
                            <th class="px-3 py-2">Item</th>
                            <th class="px-3 py-2 text-right">Qty (PCS)</th>
                            <th class="px-3 py-2">Kelayakan Target PFKTR</th>
                            <th class="px-3 py-2 text-center">Hapus</th>
                        </tr>
                    </thead>
                    <tbody id="appendCartBody" class="divide-y divide-slate-100">
                        <tr id="appendCartEmpty">
                            <td colspan="6" class="px-3 py-4 text-center text-slate-400">Belum ada pohon dipilih.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">
                    Alasan Koreksi (Append) <span class="text-rose-500">*</span>
                </label>
                <input type="text" name="reason" id="appendReasonInput" required minlength="3"
                       placeholder="Contoh: Pohon tertinggal dari tuangan Heat {{ $castingResult->heat_number }}..."
                       class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500">
            </div>

            <div class="flex items-center justify-between pt-2">
                <div class="text-xs text-slate-600">
                    Dipilih: <strong id="appendSelectedCount">0</strong> pohon (<strong id="appendSelectedPcs">0</strong> PCS)
                </div>
                <button type="submit" id="btnSubmitAppend" disabled
                        class="px-4 py-2 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white transition cursor-pointer">
                    <i class="fas fa-save mr-1"></i> Simpan Append ke Heat {{ $castingResult->heat_number }}
                </button>
            </div>
        </form>
    </div>
    @endif
    @endcan

    {{-- PENDING_REVIEW Warning --}}
    @if($isPendingReview)
    <div class="bg-rose-50 border border-rose-300 rounded-xl p-4 shadow-xs">
        <div class="flex items-start gap-3">
            <span class="w-8 h-8 rounded-lg bg-rose-100 text-rose-700 flex items-center justify-center shrink-0 mt-0.5">
                <i class="fas fa-exclamation-triangle"></i>
            </span>
            <div class="text-xs text-rose-900 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-600 text-white">PENDING_REVIEW</span>
                    <span class="font-bold">Duplikasi Legacy Heat Number Belum Diselesaikan</span>
                </div>
                <p class="text-rose-800">
                    Heat Number <span class="font-mono font-bold">{{ $castingResult->heat_number }}</span> memiliki duplikasi historis yang memerlukan tinjauan manual. Pembuatan transaksi Casting Result baru untuk Heat Number ini <strong>diblokir</strong> dan operasi koreksi belum diizinkan hingga review selesai.
                </p>
                @if($legacyMapping)
                <p class="text-[11px] text-rose-700 font-mono">
                    Klasifikasi: {{ $legacyMapping->classification }} — {{ $legacyMapping->reason }}
                </p>
                @endif
            </div>
        </div>
    </div>
    @endif

    {{-- Workspace Header --}}
    <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-xs">
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-3 text-xs">
            <div>
                <div class="text-[10px] font-semibold uppercase text-slate-400">Heat Number</div>
                <div class="font-mono font-bold text-amber-600 text-sm">{{ $castingResult->heat_number }}</div>
            </div>
            <div>
                <div class="text-[10px] font-semibold uppercase text-slate-400">Casting Result ID</div>
                <div class="font-mono font-bold text-slate-800">CR#{{ $castingResult->id }}</div>
            </div>
            <div>
                <div class="text-[10px] font-semibold uppercase text-slate-400">Tanggal Cor</div>
                <div class="font-semibold text-slate-800">{{ $castingResult->cast_date ? $castingResult->cast_date->format('d/m/Y') : '-' }}</div>
            </div>
            <div>
                <div class="text-[10px] font-semibold uppercase text-slate-400">Tungku / Shift</div>
                <div class="font-semibold text-slate-800">{{ $castingResult->furnace ?: '-' }} / Shift {{ $castingResult->shift ?: '-' }}</div>
            </div>
            <div>
                <div class="text-[10px] font-semibold uppercase text-slate-400">Status Header</div>
                <div>
                    @if($castingResult->is_completed)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">COMPLETED</span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">CANCELLED</span>
                    @endif
                </div>
            </div>
            <div>
                <div class="text-[10px] font-semibold uppercase text-slate-400">Identitas Legacy</div>
                <div>
                    @if($isPendingReview)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">PENDING_REVIEW</span>
                    @elseif($isLegacyPrimary)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">Legacy Primary</span>
                    @elseif($isLegacySecondary)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">Legacy Secondary</span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">Standar</span>
                    @endif
                </div>
            </div>
            <div>
                <div class="text-[10px] font-semibold uppercase text-slate-400">Pohon Aktif</div>
                <div class="font-mono font-bold text-slate-900">{{ number_format($activeTreeCount) }} @if($removedTreeCount > 0)<span class="text-[10px] text-rose-600">({{ $removedTreeCount }} removed)</span>@endif</div>
            </div>
            <div>
                <div class="text-[10px] font-semibold uppercase text-slate-400">Qty Aktif (PCS)</div>
                <div class="font-mono font-bold text-slate-900">{{ number_format($activeTotalPcs) }} PCS</div>
            </div>
        </div>

        {{-- Legacy Mapping Details --}}
        @if($isLegacyPrimary || $isLegacySecondary)
        <div class="mt-4 pt-3 border-t border-slate-100 text-xs text-slate-700 space-y-1">
            @if($isLegacyPrimary)
                <div class="font-semibold text-indigo-800">
                    <i class="fas fa-sitemap mr-1"></i> Header Primer untuk Legacy Split ({{ $castingResult->active_heat_number }})
                </div>
                <div class="text-[11px] text-slate-600">
                    Header sekunder terkait:
                    @foreach($legacySecondaryMappings as $secMap)
                        <a href="{{ route('lost-wax.casting-results.correction-workspace', $secMap->secondary_casting_result_id) }}"
                           class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 font-mono text-[10px] font-semibold text-slate-800 mr-1">
                            CR#{{ $secMap->secondary_casting_result_id }} ({{ $secMap->resolution_status }})
                        </a>
                    @endforeach
                </div>
            @elseif($isLegacySecondary && $legacyMapping)
                <div class="font-semibold text-amber-800">
                    <i class="fas fa-code-branch mr-1"></i> Legacy Secondary ({{ $legacyMapping->classification }} — {{ $legacyMapping->resolution_status }})
                </div>
                <div class="text-[11px] text-slate-600">
                    Normalized Heat: <span class="font-mono font-bold">{{ $legacyMapping->normalized_heat_number }}</span>
                    @if($legacyMapping->primaryCastingResult)
                        • Header Primer:
                        <a href="{{ route('lost-wax.casting-results.correction-workspace', $legacyMapping->primaryCastingResult) }}"
                           class="font-mono font-bold text-indigo-700 hover:underline">
                            CR#{{ $legacyMapping->primaryCastingResult->id }} ({{ $legacyMapping->primaryCastingResult->heat_number }})
                        </a>
                    @endif
                </div>
            @endif
        </div>
        @endif
    </div>

    {{-- PFKTR Summary Table --}}
    <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
        <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                Ringkasan Kelayakan Koreksi per PFKTR ({{ $pfktrSummaries->count() }} Kelompok)
            </h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[10px] font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">PFKTR</th>
                        <th class="px-3 py-2.5">Kode Produksi</th>
                        <th class="px-3 py-2.5 text-right">Pohon</th>
                        <th class="px-3 py-2.5 text-right">Qty (PCS)</th>
                        <th class="px-3 py-2.5">Status Terbit / Cetak</th>
                        <th class="px-3 py-2.5">Status Transfer</th>
                        <th class="px-3 py-2.5">Stage Fitting</th>
                        <th class="px-3 py-2.5">Scan Netto</th>
                        <th class="px-3 py-2.5">Kelayakan Koreksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($pfktrSummaries as $pfktr)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-3 py-2 font-mono font-bold text-slate-800 whitespace-nowrap">
                            {{ $pfktr['traveler_number'] ?? '-' }}
                        </td>
                        <td class="px-3 py-2 font-mono font-semibold text-slate-700">
                            {{ $pfktr['production_code'] }}
                        </td>
                        <td class="px-3 py-2 text-right font-mono">{{ number_format($pfktr['tree_count']) }}</td>
                        <td class="px-3 py-2 text-right font-mono font-bold">{{ number_format($pfktr['quantity_pcs']) }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            @if($pfktr['is_issued'])
                                <span class="text-blue-700 font-semibold">Terbit</span>
                                @if($pfktr['print_count'] > 0)
                                    <span class="text-emerald-700 font-semibold">({{ $pfktr['print_count'] }}x cetak)</span>
                                @else
                                    <span class="text-slate-500">(Belum cetak)</span>
                                @endif
                                @if(!empty($pfktr['needs_reprint']))
                                    <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Perlu Reprint</span>
                                @endif
                            @else
                                <span class="text-slate-400">Belum terbit</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            @if($pfktr['fitting_item_id'])
                                <span class="font-mono text-slate-800">FI#{{ $pfktr['fitting_item_id'] }}</span>
                            @else
                                <span class="text-slate-400">Belum transfer</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-[11px] text-slate-700">
                            {{ $pfktr['current_fitting_stage'] ?? '-' }}
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ $pfktr['scan_netto_status'] }}
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            @if($pfktr['eligibility_code'] === 'LOCKED_NETTO_COMPLETED')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                    {{ $pfktr['eligibility_label'] }}
                                </span>
                            @elseif($pfktr['eligibility_code'] === 'TRANSFERRED_CANCEL_REQUIRED')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                    {{ $pfktr['eligibility_label'] }}
                                </span>
                            @elseif($pfktr['eligibility_code'] === 'ISSUED_OR_PRINTED_NOT_TRANSFERRED')
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                    {{ $pfktr['eligibility_label'] }}
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    {{ $pfktr['eligibility_label'] }}
                                </span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="px-4 py-6 text-center text-slate-500">Tidak ada kelompok PFKTR.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Tree Review Table --}}
    <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
        <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                Daftar Tinjauan Pohon ({{ $treeReviewRows->count() }} Baris)
            </h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[10px] font-bold border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">Barcode</th>
                        <th class="px-3 py-2.5">Human Barcode</th>
                        <th class="px-3 py-2.5">Kode Produksi</th>
                        <th class="px-3 py-2.5">Item / Produk</th>
                        <th class="px-3 py-2.5">AISI</th>
                        <th class="px-3 py-2.5 text-right">Qty</th>
                        <th class="px-3 py-2.5 text-center">Status Detail</th>
                        <th class="px-3 py-2.5">Stage Pohon</th>
                        <th class="px-3 py-2.5">PFKTR</th>
                        <th class="px-3 py-2.5">FittingItem</th>
                        <th class="px-3 py-2.5">Scan Netto</th>
                        <th class="px-3 py-2.5">Kelayakan Koreksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($treeReviewRows as $row)
                    <tr class="{{ $row['is_removed'] ? 'bg-slate-50 text-slate-400' : 'hover:bg-slate-50/70' }}">
                        <td class="px-3 py-2 font-mono font-bold whitespace-nowrap">{{ $row['barcode'] }}</td>
                        <td class="px-3 py-2 font-mono whitespace-nowrap">{{ $row['human_barcode'] ?: '-' }}</td>
                        <td class="px-3 py-2 font-mono font-semibold">{{ $row['production_code'] }}</td>
                        <td class="px-3 py-2">{{ $row['item_name'] }}</td>
                        <td class="px-3 py-2 font-mono">{{ $row['aisi'] }}</td>
                        <td class="px-3 py-2 text-right font-mono font-bold">{{ number_format($row['quantity_pcs']) }}</td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            @if($row['is_removed'])
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-slate-200 text-slate-600">REMOVED</span>
                            @else
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">ACTIVE</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-[11px]">{{ $row['current_stage'] }}</td>
                        <td class="px-3 py-2 font-mono whitespace-nowrap">{{ $row['pfktr_number'] ?? '-' }}</td>
                        <td class="px-3 py-2 font-mono whitespace-nowrap">{{ $row['fitting_item_id'] ? 'FI#'.$row['fitting_item_id'] : '-' }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $row['scan_netto_status'] }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            @if($row['eligibility_code'] === 'LOCKED_NETTO_COMPLETED')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">{{ $row['eligibility_label'] }}</span>
                            @elseif($row['eligibility_code'] === 'TRANSFERRED_CANCEL_REQUIRED')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">{{ $row['eligibility_label'] }}</span>
                            @elseif($row['eligibility_code'] === 'ISSUED_OR_PRINTED_NOT_TRANSFERRED')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">{{ $row['eligibility_label'] }}</span>
                            @elseif($row['is_removed'])
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-200 text-slate-600">REMOVED</span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">{{ $row['eligibility_label'] }}</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="12" class="px-4 py-6 text-center text-slate-500">Tidak ada data pohon.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@can(\App\Services\LostWax\LostWaxCastingResultService::PERMISSION_CORRECT_CASTING_RESULT)
@if(! $headerBlocksCorrection)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const panel = document.getElementById('appendTreePanel');
    const btnToggle = document.getElementById('btnToggleAppendPanel');
    const btnClose = document.getElementById('btnCloseAppendPanel');
    const barcodeInput = document.getElementById('appendBarcodeInput');
    const btnLookup = document.getElementById('btnLookupAppendBarcode');
    const feedback = document.getElementById('appendLookupFeedback');
    const cartBody = document.getElementById('appendCartBody');
    const hiddenInputs = document.getElementById('appendTreeHiddenInputs');
    const countEl = document.getElementById('appendSelectedCount');
    const pcsEl = document.getElementById('appendSelectedPcs');
    const btnSubmit = document.getElementById('btnSubmitAppend');
    const idempotencyInput = document.getElementById('appendIdempotencyKey');
    const form = document.getElementById('appendTreesForm');

    const pfktrMap = @json($pfktrSummaries->keyBy('production_code'));
    const lookupUrl = @json(route('lost-wax.casting-results.lookup-tree'));
    const selectedTrees = new Map();

    if (idempotencyInput && !idempotencyInput.value) {
        idempotencyInput.value = (window.crypto && crypto.randomUUID)
            ? crypto.randomUUID()
            : 'append-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
    }

    function showFeedback(isError, msg) {
        if (!feedback) return;
        feedback.textContent = msg;
        feedback.className = isError
            ? 'text-xs px-3 py-2 rounded-lg bg-rose-50 text-rose-800 border border-rose-200 font-semibold'
            : 'text-xs px-3 py-2 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold';
        feedback.classList.remove('hidden');
    }

    function renderCart() {
        cartBody.innerHTML = '';
        hiddenInputs.innerHTML = '';
        let totalPcs = 0;
        let hasLockedPfktr = false;

        if (selectedTrees.size === 0) {
            cartBody.innerHTML = '<tr><td colspan="6" class="px-3 py-4 text-center text-slate-400">Belum ada pohon dipilih.</td></tr>';
            countEl.textContent = '0';
            pcsEl.textContent = '0';
            btnSubmit.disabled = true;
            return;
        }

        selectedTrees.forEach((t) => {
            totalPcs += parseInt(t.usable_quantity || 0, 10);
            const targetPfktr = pfktrMap[t.production_code] || null;
            const pfktrLabel = targetPfktr ? targetPfktr.eligibility_label : 'NEW / NOT TRANSFERRED';
            const locked = targetPfktr ? Boolean(targetPfktr.is_locked) : false;
            if (locked) hasLockedPfktr = true;

            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'tree_ids[]';
            inp.value = t.tree_id;
            hiddenInputs.appendChild(inp);

            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="px-3 py-2 font-mono font-bold">${t.barcode}</td>
                <td class="px-3 py-2 font-mono">${t.production_code}</td>
                <td class="px-3 py-2">${t.item_name}</td>
                <td class="px-3 py-2 text-right font-mono font-bold">${t.usable_quantity}</td>
                <td class="px-3 py-2">
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold ${locked ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'}">${pfktrLabel}</span>
                </td>
                <td class="px-3 py-2 text-center">
                    <button type="button" data-remove-id="${t.tree_id}" class="text-rose-600 hover:text-rose-800 font-bold text-xs cursor-pointer">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;
            cartBody.appendChild(tr);
        });

        countEl.textContent = String(selectedTrees.size);
        pcsEl.textContent = totalPcs.toLocaleString('id-ID');
        btnSubmit.disabled = selectedTrees.size === 0 || hasLockedPfktr;
    }

    async function lookupAndAdd() {
        const barcode = (barcodeInput.value || '').trim();
        if (!barcode) return;

        for (const t of selectedTrees.values()) {
            if (t.barcode.toLowerCase() === barcode.toLowerCase()) {
                showFeedback(true, `Barcode [${barcode}] sudah ada di daftar append.`);
                return;
            }
        }

        btnLookup.disabled = true;
        try {
            const resp = await axios.get(lookupUrl, { params: { barcode } });
            const data = resp.data?.data;
            if (!data || selectedTrees.has(data.tree_id)) {
                showFeedback(true, `Barcode [${barcode}] sudah dipilih.`);
                return;
            }
            selectedTrees.set(data.tree_id, data);
            barcodeInput.value = '';
            renderCart();
            showFeedback(false, `Barcode [${data.barcode}] (${data.production_code}, ${data.usable_quantity} PCS) siap ditambahkan.`);
        } catch (err) {
            const msg = err.response?.data?.message || 'Gagal memeriksa barcode.';
            showFeedback(true, msg);
        } finally {
            btnLookup.disabled = false;
            barcodeInput.focus();
        }
    }

    btnToggle?.addEventListener('click', () => {
        panel.classList.remove('hidden');
        barcodeInput?.focus();
    });
    btnClose?.addEventListener('click', () => panel.classList.add('hidden'));
    btnLookup?.addEventListener('click', lookupAndAdd);
    barcodeInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            lookupAndAdd();
        }
    });
    cartBody?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-remove-id]');
        if (!btn) return;
        selectedTrees.delete(parseInt(btn.dataset.removeId, 10));
        renderCart();
    });
    form?.addEventListener('submit', () => {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Menyimpan...';
    });
});
</script>
@endif
@endcan
@endsection
