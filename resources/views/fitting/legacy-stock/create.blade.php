@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div>
            <h1 class="text-xl font-bold text-slate-800">Registrasi Stok Lama (1 Basket = 1 Kitir)</h1>
            <p class="text-xs text-slate-500 mt-1">Setiap kartu mewakili satu keranjang fisik dan langsung menerbitkan 1 kitir <span class="font-mono font-bold text-slate-700">PFKTR-LEG-...</span> pada tahap <span class="font-bold text-slate-700">NETTO PF</span>.</p>
        </div>
        <a href="{{ route('fitting.legacy-stock.index') }}" class="inline-flex items-center justify-center bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-4 py-2 rounded-lg text-sm shrink-0">
            &larr; Kembali
        </a>
    </div>

    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-lg text-sm font-medium">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-lg text-sm">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('fitting.legacy-stock.store') }}" id="legacyStockForm" class="space-y-5">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Daftar Basket Hasil Opname</h2>
                    <p class="text-[11px] text-slate-500">Nomor kitir <span class="font-mono">PFKTR-LEG</span> &amp; identitas basket internal dibuat otomatis saat disimpan.</p>
                </div>
                <button type="button" id="addBasketRowBtn" class="inline-flex items-center justify-center bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-3.5 py-2 rounded-lg text-xs shadow-sm shrink-0">
                    <i class="fas fa-plus mr-1.5"></i> Tambah Baris Basket
                </button>
            </div>

            <div id="basketRowsContainer" class="space-y-4">
                <div class="basket-row rounded-xl border border-slate-200 bg-slate-50/50 p-4 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                        <span class="basket-row-title text-xs font-extrabold uppercase tracking-wider text-slate-700">Basket #1</span>
                        <button type="button" class="remove-row-btn inline-flex items-center gap-1 text-xs font-semibold text-rose-600 hover:text-rose-800 px-2 py-1 rounded hover:bg-rose-50 transition" title="Hapus baris">
                            <i class="fas fa-trash"></i> <span>Hapus</span>
                        </button>
                    </div>

                    {{-- BARIS 1: IDENTITAS PRODUK --}}
                    <div class="space-y-3">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Baris 1 &mdash; Identitas Produk</div>
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            {{-- Production Plan (Legacy) Full Width --}}
                            <div class="md:col-span-12 relative plan-autocomplete-wrapper">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Production Plan (Legacy) <span class="text-rose-500">*</span></label>
                                <div class="relative">
                                    <input type="text"
                                           class="plan-search-input w-full border border-slate-300 bg-white rounded-lg pl-3 pr-9 py-2 text-xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                           placeholder="Ketik Kode Produksi atau Nama Produk Legacy..."
                                           autocomplete="off">
                                    <button type="button" class="plan-clear-btn hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs px-1" title="Ganti Production Plan">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                                <input type="hidden" name="items[0][production_plan_id]" class="plan-id-input" required>
                                <input type="hidden" name="items[0][item_code]" class="item-code-input">
                                <input type="hidden" name="items[0][unit_weight]" class="unit-weight-input">

                                <div class="plan-selected-meta hidden mt-1.5 text-[11px] text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-md px-2.5 py-1"></div>

                                <div class="plan-results-dropdown hidden absolute z-30 left-0 right-0 mt-1 bg-white border border-slate-300 rounded-lg shadow-lg max-h-60 overflow-y-auto divide-y divide-slate-100"></div>
                            </div>

                            {{-- Nama Produk --}}
                            <div class="md:col-span-5">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Produk <span class="text-rose-500">*</span></label>
                                <input type="text" name="items[0][item_name]" required placeholder="Contoh: SS304 ELBOW 90"
                                       class="item-name-input w-full border border-slate-300 bg-white rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>

                            {{-- AISI --}}
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">AISI</label>
                                <input type="text" name="items[0][aisi]" placeholder="304 / 316"
                                       class="aisi-input w-full border border-slate-300 bg-white rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>

                            {{-- Size --}}
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Size</label>
                                <input type="text" name="items[0][size]" placeholder='Contoh: 2"'
                                       class="size-input w-full border border-slate-300 bg-white rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>

                            {{-- Heat Number --}}
                            <div class="md:col-span-3">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Heat Number <span class="text-rose-500">*</span></label>
                                <input type="text" name="items[0][heat_number]" list="heatNumberSuggestions" required placeholder="HN-..."
                                       class="heat-input w-full border border-slate-300 bg-white rounded-lg px-3 py-2 text-xs font-mono uppercase focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                        </div>
                    </div>

                    {{-- BARIS 2: OPNAME --}}
                    <div class="space-y-3 pt-2 border-t border-slate-200/80">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Baris 2 &mdash; Opname</div>
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            {{-- Qty (PCS) --}}
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Qty (PCS) <span class="text-rose-500">*</span></label>
                                <input type="number" name="items[0][qty]" min="1" required placeholder="0"
                                       class="w-full border border-slate-300 bg-white rounded-lg px-3 py-2 text-xs text-center font-bold focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>

                            {{-- Line Operasional --}}
                            <div class="md:col-span-3">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Line Operasional <span class="text-rose-500">*</span></label>
                                <select name="items[0][line_number]" required class="w-full border border-slate-300 bg-white rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                    @foreach($lineLabels as $num => $lbl)
                                        <option value="{{ $num }}">{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- Tanggal Opname --}}
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Opname <span class="text-rose-500">*</span></label>
                                <input type="date" name="items[0][opname_date]" value="{{ date('Y-m-d') }}" required
                                       class="w-full border border-slate-300 bg-white rounded-lg px-2.5 py-2 text-xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>

                            {{-- Tanggal Cor Aktual --}}
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Cor Aktual</label>
                                <input type="date" name="items[0][actual_cast_date]"
                                       class="w-full border border-slate-300 bg-white rounded-lg px-2.5 py-2 text-xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>

                            {{-- Catatan --}}
                            <div class="md:col-span-3">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                                <input type="text" name="items[0][notes]" placeholder="Sumber rak / catatan opname"
                                       class="w-full border border-slate-300 bg-white rounded-lg px-3 py-2 text-xs focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <datalist id="heatNumberSuggestions"></datalist>
        </div>

        <div class="flex flex-col-reverse sm:flex-row justify-end gap-3">
            <a href="{{ route('fitting.legacy-stock.index') }}" class="text-center bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold px-5 py-2.5 rounded-lg text-sm">Batal</a>
            <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white font-bold px-6 py-2.5 rounded-lg text-sm shadow-sm">
                <i class="fas fa-save mr-1"></i> Simpan &amp; Terbitkan Kitir
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('basketRowsContainer');
    const addBtn = document.getElementById('addBasketRowBtn');
    const heatList = document.getElementById('heatNumberSuggestions');
    const form = document.getElementById('legacyStockForm');
    const searchPlansUrl = '{{ route('fitting.legacy-stock.search-plans') }}';
    const searchHeatUrl = '{{ route('fitting.legacy-stock.search-heat') }}';
    let rowIdx = 1;

    function updateRowNumbers() {
        container.querySelectorAll('.basket-row').forEach((card, i) => {
            const titleEl = card.querySelector('.basket-row-title');
            if (titleEl) {
                titleEl.textContent = 'Basket #' + (i + 1);
            }
        });
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function bindRow(card) {
        const searchInput = card.querySelector('.plan-search-input');
        const planIdInput = card.querySelector('.plan-id-input');
        const clearBtn = card.querySelector('.plan-clear-btn');
        const dropdown = card.querySelector('.plan-results-dropdown');
        const selectedMeta = card.querySelector('.plan-selected-meta');
        const itemCodeInput = card.querySelector('.item-code-input');
        const unitWeightInput = card.querySelector('.unit-weight-input');
        const itemNameInput = card.querySelector('.item-name-input');
        const aisiInput = card.querySelector('.aisi-input');
        const sizeInput = card.querySelector('.size-input');
        let debounceTimer = null;

        function selectPlan(plan) {
            planIdInput.value = plan.id;
            searchInput.value = (plan.code || '') + ' — ' + (plan.item_name || '');
            searchInput.readOnly = true;
            searchInput.classList.add('bg-slate-100', 'font-semibold');
            clearBtn.classList.remove('hidden');
            dropdown.classList.add('hidden');

            itemCodeInput.value = plan.item_code || '';
            unitWeightInput.value = plan.weight || '';

            if (plan.item_name) {
                itemNameInput.value = plan.item_name;
            }
            if (plan.aisi) {
                aisiInput.value = plan.aisi;
            }
            if (plan.size) {
                sizeInput.value = plan.size;
            }

            const metaParts = [
                'Kode: ' + escapeHtml(plan.code),
                plan.aisi ? 'AISI: ' + escapeHtml(plan.aisi) : null,
                plan.size ? 'Size: ' + escapeHtml(plan.size) : null,
                plan.customer ? 'Customer: ' + escapeHtml(plan.customer) : null,
            ].filter(Boolean);
            selectedMeta.innerHTML = '<i class="fas fa-check-circle mr-1"></i> ' + metaParts.join(' &bull; ');
            selectedMeta.classList.remove('hidden');
        }

        function clearPlan() {
            planIdInput.value = '';
            searchInput.value = '';
            searchInput.readOnly = false;
            searchInput.classList.remove('bg-slate-100', 'font-semibold');
            clearBtn.classList.add('hidden');
            selectedMeta.classList.add('hidden');
            selectedMeta.innerHTML = '';
            itemCodeInput.value = '';
            unitWeightInput.value = '';
            searchInput.focus();
        }

        function fetchPlans(query) {
            fetch(searchPlansUrl + '?q=' + encodeURIComponent(query))
                .then(r => r.json())
                .then(res => {
                    const items = res.data || [];
                    if (items.length === 0) {
                        dropdown.innerHTML = '<div class="px-3 py-2.5 text-xs text-slate-500">Tidak ada Production Plan Legacy yang cocok.</div>';
                        dropdown.classList.remove('hidden');
                        return;
                    }

                    dropdown.innerHTML = items.map(plan => {
                        const badges = [
                            plan.aisi ? '<span class="bg-slate-100 text-slate-700 px-1.5 py-0.5 rounded text-[10px] font-semibold">AISI ' + escapeHtml(plan.aisi) + '</span>' : '',
                            plan.size ? '<span class="bg-slate-100 text-slate-700 px-1.5 py-0.5 rounded text-[10px] font-semibold">Size ' + escapeHtml(plan.size) + '</span>' : '',
                            plan.customer ? '<span class="bg-amber-50 text-amber-800 px-1.5 py-0.5 rounded text-[10px] font-semibold">' + escapeHtml(plan.customer) + '</span>' : '',
                        ].filter(Boolean).join(' ');

                        return '<button type="button" class="plan-option w-full text-left px-3 py-2 hover:bg-indigo-50 transition flex flex-col gap-0.5">'
                            + '<div class="flex items-center justify-between gap-2">'
                            + '<span class="font-mono font-bold text-xs text-indigo-700">' + escapeHtml(plan.code) + '</span>'
                            + '<div class="flex items-center gap-1 flex-wrap">' + badges + '</div>'
                            + '</div>'
                            + '<div class="text-xs font-medium text-slate-800">' + escapeHtml(plan.item_name) + '</div>'
                            + '</button>';
                    }).join('');

                    dropdown.querySelectorAll('.plan-option').forEach((btn, i) => {
                        btn.addEventListener('click', () => selectPlan(items[i]));
                    });
                    dropdown.classList.remove('hidden');
                })
                .catch(() => {
                    dropdown.classList.add('hidden');
                });
        }

        searchInput.addEventListener('input', function () {
            if (searchInput.readOnly) return;
            planIdInput.value = '';
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => fetchPlans(searchInput.value.trim()), 200);
        });

        searchInput.addEventListener('focus', function () {
            if (searchInput.readOnly) return;
            fetchPlans(searchInput.value.trim());
        });

        clearBtn.addEventListener('click', clearPlan);

        document.addEventListener('click', function (e) {
            if (!card.querySelector('.plan-autocomplete-wrapper').contains(e.target)) {
                dropdown.classList.add('hidden');
            }
        });

        const heatInput = card.querySelector('.heat-input');
        if (heatInput) {
            heatInput.addEventListener('input', function () {
                const q = heatInput.value.trim();
                if (q.length < 2) return;
                fetch(searchHeatUrl + '?q=' + encodeURIComponent(q))
                    .then(r => r.json())
                    .then(res => {
                        heatList.innerHTML = '';
                        (res.data || []).forEach(hn => {
                            const o = document.createElement('option');
                            o.value = hn;
                            heatList.appendChild(o);
                        });
                    }).catch(() => {});
            });
        }

        const remBtn = card.querySelector('.remove-row-btn');
        if (remBtn) {
            remBtn.addEventListener('click', function () {
                if (container.querySelectorAll('.basket-row').length > 1) {
                    card.remove();
                    updateRowNumbers();
                }
            });
        }
    }

    container.querySelectorAll('.basket-row').forEach(bindRow);

    addBtn.addEventListener('click', function () {
        const first = container.querySelector('.basket-row');
        const clone = first.cloneNode(true);
        const idx = rowIdx++;

        clone.querySelectorAll('input, select').forEach(el => {
            if (el.name) {
                el.name = el.name.replace(/items\[\d+\]/, 'items[' + idx + ']');
            }
            if (el.type === 'date') {
                if (el.name && el.name.includes('[opname_date]')) {
                    el.value = '{{ date('Y-m-d') }}';
                } else {
                    el.value = '';
                }
            } else if (el.tagName !== 'SELECT') {
                el.value = '';
            }
            el.readOnly = false;
            el.classList.remove('bg-slate-100', 'font-semibold');
        });

        const clearBtn = clone.querySelector('.plan-clear-btn');
        if (clearBtn) clearBtn.classList.add('hidden');
        const meta = clone.querySelector('.plan-selected-meta');
        if (meta) {
            meta.classList.add('hidden');
            meta.innerHTML = '';
        }
        const dropdown = clone.querySelector('.plan-results-dropdown');
        if (dropdown) {
            dropdown.classList.add('hidden');
            dropdown.innerHTML = '';
        }

        container.appendChild(clone);
        bindRow(clone);
        updateRowNumbers();
    });

    form.addEventListener('submit', function (e) {
        const missingPlan = Array.from(container.querySelectorAll('.plan-id-input')).some(el => !el.value);
        if (missingPlan) {
            e.preventDefault();
            alert('Silakan pilih Production Plan (Legacy) dari daftar autocomplete untuk setiap basket.');
        }
    });
});
</script>
@endsection
