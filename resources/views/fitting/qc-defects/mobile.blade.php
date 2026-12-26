@extends('layouts.app')

@section('title', 'Mobile QC Defect Fitting')

@section('top_bar')
<div class="flex items-center justify-between gap-2 w-full">
    <div class="min-w-0">
        <h1 class="text-base font-bold text-slate-800 truncate flex items-center gap-1.5">
            <i class="fas fa-mobile-alt text-emerald-600"></i>
            <span>Mobile QC Defect Fitting</span>
        </h1>
        <p id="syncStatusText" class="text-[11px] text-slate-500 truncate">Sinkronisasi aktif (10d)...</p>
    </div>
    <a href="{{ $desktopUrl }}" class="shrink-0 inline-flex items-center px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50">
        <i class="fas fa-desktop mr-1.5"></i>Desktop
    </a>
</div>
@endsection

@section('content')
<div class="max-w-xl mx-auto px-3 py-3 space-y-3 overflow-x-hidden">

    {{-- Summary Cards --}}
    <div class="grid grid-cols-3 gap-2">
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-2.5 text-center">
            <div class="text-[11px] font-semibold text-amber-800">Antrean QC</div>
            <div id="sumWaitingCount" class="text-xl font-black text-amber-700 mt-0.5">0</div>
        </div>
        <div class="bg-rose-50 border border-rose-200 rounded-xl p-2.5 text-center">
            <div class="text-[11px] font-semibold text-rose-800">Defect Menunggu</div>
            <div class="text-xl font-black text-rose-700 mt-0.5"><span id="sumWaitingPcs">0</span> <span class="text-[10px] font-bold">PCS</span></div>
        </div>
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-2.5 text-center">
            <div class="text-[11px] font-semibold text-emerald-800">Verified Hari Ini</div>
            <div id="sumTodayVerified" class="text-xl font-black text-emerald-700 mt-0.5">0</div>
        </div>
    </div>

    {{-- Scanner & Manual PFKTR Lookup --}}
    <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-sm space-y-2.5">
        <div class="flex gap-2">
            <input type="text" id="manualKtrInput" placeholder="Scan / Ketik PFKTR..."
                   class="flex-1 min-w-0 rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-mono uppercase focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                   autocomplete="off">
            <button type="button" id="btnLookupKtr"
                    class="shrink-0 px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-bold">
                Cari
            </button>
            <button type="button" id="btnToggleCamera"
                    class="shrink-0 px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold">
                <i class="fas fa-qrcode"></i>
            </button>
        </div>

        <div id="cameraPanel" class="hidden space-y-2">
            <div class="relative rounded-xl overflow-hidden bg-black aspect-video">
                <video id="qrVideo" class="w-full h-full object-cover" playsinline muted></video>
            </div>
            <button type="button" id="btnStopCamera" class="w-full py-2 rounded-lg bg-rose-600 text-white text-xs font-bold">
                Tutup Kamera
            </button>
        </div>

        {{-- 6 Departemen Fitting Filter --}}
        <div class="flex flex-wrap gap-1.5 pt-1">
            <button type="button" data-stage="all" class="stage-chip px-2.5 py-1.5 rounded-lg text-xs font-bold bg-slate-800 text-white">
                Semua
            </button>
            @foreach($stages as $stg)
                <button type="button" data-stage="{{ $stg }}" class="stage-chip px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                    {{ $stageLabels[$stg] ?? strtoupper($stg) }}
                    <span class="stage-badge ml-1 text-[10px] font-mono opacity-80" data-stage-badge="{{ $stg }}">0</span>
                </button>
            @endforeach
        </div>
    </div>

    {{-- Mode Switcher: Antrean vs Riwayat CONFIRMED --}}
    <div class="grid grid-cols-2 gap-2 bg-slate-100 p-1 rounded-xl">
        <button type="button" id="tabWaiting" class="py-2 rounded-lg text-xs font-bold bg-white text-slate-900 shadow-sm">
            Antrean Menunggu QC
        </button>
        <button type="button" id="tabConfirmed" class="py-2 rounded-lg text-xs font-semibold text-slate-600">
            Riwayat Terverifikasi
        </button>
    </div>

    {{-- Queue / History List --}}
    <div id="cardsContainer" class="space-y-2.5 pb-16">
        <div class="text-center py-8 text-xs text-slate-400">Memuat data antrean QC Fitting...</div>
    </div>

</div>

{{-- Modal: Klasifikasi Defect QC Fitting --}}
<div id="classifyModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 flex items-end sm:items-center justify-center">
    <div class="bg-white w-full max-w-xl rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[92vh] flex flex-col overflow-hidden">
        <div class="px-4 py-3 bg-emerald-700 text-white flex items-center justify-between shrink-0">
            <div class="min-w-0">
                <div class="text-sm font-bold truncate" id="modalPfktr">PFKTR</div>
                <div class="text-[11px] text-emerald-100 truncate" id="modalMeta">-</div>
            </div>
            <button type="button" onclick="closeClassifyModal()" class="p-2 text-white/80 hover:text-white">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <div class="p-4 overflow-y-auto space-y-3 flex-1">
            {{-- Target & Live Totals --}}
            <div class="grid grid-cols-3 gap-2 bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-center">
                <div>
                    <div class="text-[10px] font-semibold text-slate-500">Target PPIC</div>
                    <div id="modalTargetQty" class="text-base font-black text-slate-900">0</div>
                </div>
                <div>
                    <div class="text-[10px] font-semibold text-slate-500">Total Input</div>
                    <div id="modalInputTotal" class="text-base font-black text-blue-700">0</div>
                </div>
                <div>
                    <div class="text-[10px] font-semibold text-slate-500" id="modalDiffLabel">Sisa</div>
                    <div id="modalDiffQty" class="text-base font-black text-amber-600">0</div>
                </div>
            </div>

            <div id="excessAlert" class="hidden bg-rose-50 border border-rose-300 text-rose-800 rounded-xl px-3 py-2 text-xs font-semibold">
                Total klasifikasi melebihi Target Defect PPIC! Kurangi jumlah sebelum menyimpan.
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Pemeriksaan</label>
                <input type="date" id="modalInspectionDate" max="{{ now()->toDateString() }}"
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-700">Rincian Jenis Kerusakan (17 Canonical)</span>
                    <button type="button" id="btnAddDefectRow" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white text-xs font-bold">
                        <i class="fas fa-plus mr-1"></i>Tambah Baris
                    </button>
                </div>
                <div id="defectRowsContainer" class="space-y-2"></div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan QC (Opsional)</label>
                <input type="text" id="modalNotes" maxlength="500" placeholder="Catatan singkat..."
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="p-3 bg-slate-50 border-t border-slate-200 grid grid-cols-2 gap-2 shrink-0">
            <button type="button" id="btnMobileSaveDraft"
                    class="py-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-sm font-bold shadow-sm">
                <i class="fas fa-save mr-1"></i>Simpan Draft
            </button>
            <button type="button" id="btnMobileVerify"
                    class="py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold shadow-sm">
                <i class="fas fa-check-double mr-1"></i>Verifikasi &amp; Konfirmasi
            </button>
        </div>
    </div>
</div>

{{-- Modal: Ajukan Koreksi (Reopen CONFIRMED) --}}
<div id="reopenModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-4 py-3 bg-purple-700 text-white flex items-center justify-between">
            <h3 class="font-bold text-sm"><i class="fas fa-unlock-alt mr-1.5"></i>Ajukan Koreksi (Reopen)</h3>
            <button type="button" onclick="closeReopenModal()" class="text-white/80 hover:text-white"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-4 space-y-3">
            <div class="text-xs text-purple-900 bg-purple-50 border border-purple-200 rounded-xl p-2.5">
                Verifikasi <strong id="reopenPfktr" class="font-mono"></strong> akan dibuka kembali (<span class="font-mono">REOPENED_FOR_CORRECTION</span>).
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Koreksi *</label>
                <textarea id="reopenReason" rows="3" minlength="3" maxlength="500"
                          class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                          placeholder="Alasan pembukaan kembali verifikasi..."></textarea>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" onclick="closeReopenModal()" class="py-2.5 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="button" id="btnConfirmReopen" class="py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-sm font-bold">Ajukan Reopen</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/zxing-browser.min.js') }}"></script>
<script>
(function () {
    const FEED_URL = @json($feedUrl);
    const LOOKUP_BASE_URL = @json($lookupKtrBaseUrl);
    const SAVE_DRAFT_URL_TEMPLATE = @json($saveDraftUrlTemplate);
    const VERIFY_URL_TEMPLATE = @json($verifyUrlTemplate);
    const REOPEN_URL_TEMPLATE = @json($reopenUrlTemplate);
    const DEFECT_TYPES_MAP = @json($defectTypesMap);
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let currentTab = 'waiting';
    let selectedStage = 'all';
    let feedData = { summary: {}, queue: [], recent_confirmed: [] };
    let activeItem = null;
    let currentIdempotencyKey = null;
    let reopenExecId = null;
    let pollTimer = null;
    let zxingControls = null;

    function getExecId(item) {
        return item?.execution_id ?? item?.id ?? null;
    }

    function newIdemKey() {
        return 'fqcm-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
    }

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    function isAnyModalOpen() {
        return !document.getElementById('classifyModal').classList.contains('hidden')
            || !document.getElementById('reopenModal').classList.contains('hidden');
    }

    async function fetchFeed() {
        if (document.hidden || isAnyModalOpen()) {
            return;
        }
        try {
            const params = new URLSearchParams();
            if (selectedStage && selectedStage !== 'all') params.set('stage', selectedStage);
            const searchVal = document.getElementById('manualKtrInput').value.trim();
            if (searchVal) params.set('search', searchVal);

            const res = await fetch(FEED_URL + '?' + params.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) return;
            const json = await res.json();
            if (!json.success) return;

            feedData = json.data;
            renderSummary();
            renderCards();
            document.getElementById('syncStatusText').textContent = 'Terakhir sinkron: ' + new Date().toLocaleTimeString('id-ID');
        } catch (e) {
            // Silent poll failure; next interval retries
        }
    }

    function renderSummary() {
        const s = feedData.summary || {};
        document.getElementById('sumWaitingCount').textContent = s.waiting_count ?? 0;
        document.getElementById('sumWaitingPcs').textContent = s.waiting_pcs ?? 0;
        document.getElementById('sumTodayVerified').textContent = s.today_verified_count ?? 0;
        const counts = s.stage_counts || {};
        document.querySelectorAll('[data-stage-badge]').forEach(el => {
            const stg = el.getAttribute('data-stage-badge');
            el.textContent = counts[stg] ?? 0;
        });
    }

    function renderCards() {
        const container = document.getElementById('cardsContainer');
        const list = currentTab === 'waiting' ? (feedData.queue || []) : (feedData.recent_confirmed || []);

        if (!list.length) {
            container.innerHTML = `<div class="bg-white border border-slate-200 rounded-xl p-6 text-center text-xs text-slate-400">
                Tidak ada data ${currentTab === 'waiting' ? 'antrean menunggu QC' : 'riwayat terverifikasi'}.
            </div>`;
            return;
        }

        container.innerHTML = list.map(item => {
            const execId = getExecId(item);
            const defectsHtml = (item.defects || []).length
                ? `<div class="flex flex-wrap gap-1 pt-1">` + item.defects.map(d =>
                    `<span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[11px] font-medium">${escapeHtml(d.defect_name)}: <strong>${d.qty}</strong></span>`
                ).join('') + `</div>`
                : '';

            let actionBtn = '';
            if (item.is_quality_locked) {
                actionBtn = `<span class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-500 text-xs font-semibold"><i class="fas fa-lock mr-1"></i>Terkunci</span>`;
            } else if (item.status === 'WAITING_QC') {
                actionBtn = `<button type="button" onclick="openClassifyModalById(${execId})"
                    class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm">
                    <i class="fas fa-check-double mr-1.5"></i>Klasifikasi / Verifikasi (${item.draft_qty}/${item.defect_qty} PCS)
                </button>`;
            } else if (item.status === 'CONFIRMED') {
                actionBtn = `<button type="button" onclick="openReopenModal(${execId}, '${escapeHtml(item.traveler_number)}')"
                    class="w-full py-2 rounded-xl border border-purple-300 bg-purple-50 hover:bg-purple-100 text-purple-700 text-xs font-bold">
                    <i class="fas fa-unlock-alt mr-1"></i>Ajukan Koreksi (Reopen)
                </button>`;
            }

            return `<div class="bg-white border border-slate-200 rounded-xl p-3 shadow-sm space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-mono font-black text-sm text-slate-900 truncate">${escapeHtml(item.traveler_number)}</div>
                        <div class="text-xs font-semibold text-slate-700 truncate">${escapeHtml(item.item_name)}</div>
                    </div>
                    <span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-bold ${item.status === 'CONFIRMED' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">
                        ${escapeHtml(item.status)}
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-x-2 gap-y-1 text-[11px] text-slate-600">
                    <div>Heat: <strong class="font-mono text-slate-800">${escapeHtml(item.heat_number)}</strong></div>
                    <div>Kode: <strong class="font-mono text-slate-800">${escapeHtml(item.production_code)}</strong></div>
                    <div>Line: <strong>${escapeHtml(item.line_number)}</strong></div>
                    <div>Tahap: <strong class="text-slate-800">${escapeHtml(item.stage_label)}</strong></div>
                </div>
                <div class="flex items-center justify-between text-xs bg-slate-50 rounded-lg px-2.5 py-1.5">
                    <span>Defect PPIC: <strong class="text-rose-700">${item.defect_qty} PCS</strong></span>
                    <span>Draft: <strong class="text-blue-700">${item.draft_qty} PCS</strong></span>
                </div>
                ${defectsHtml}
                <div class="pt-1">${actionBtn}</div>
            </div>`;
        }).join('');
    }

    window.openClassifyModalById = function (execId) {
        const allItems = [...(feedData.queue || []), ...(feedData.recent_confirmed || [])];
        const found = allItems.find(i => Number(getExecId(i)) === Number(execId));
        if (found) openClassifyModal(found);
    };

    function openClassifyModal(item) {
        activeItem = item;
        currentIdempotencyKey = newIdemKey();
        document.getElementById('modalPfktr').textContent = item.traveler_number;
        document.getElementById('modalMeta').textContent = `${item.stage_label} • ${item.item_name}`;
        document.getElementById('modalTargetQty').textContent = item.defect_qty;
        document.getElementById('modalInspectionDate').value = item.inspection_date || new Date().toISOString().slice(0, 10);
        document.getElementById('modalNotes').value = '';

        const container = document.getElementById('defectRowsContainer');
        container.innerHTML = '';
        if ((item.defects || []).length > 0) {
            item.defects.forEach(d => addDefectRow(d.defect_type_id, d.qty));
        } else {
            addDefectRow('', '');
        }
        recalcTotals();
        document.getElementById('classifyModal').classList.remove('hidden');
    }

    window.closeClassifyModal = function () {
        document.getElementById('classifyModal').classList.add('hidden');
        activeItem = null;
        fetchFeed();
    };

    function addDefectRow(selectedId = '', qty = '') {
        const stageOptions = DEFECT_TYPES_MAP[activeItem?.stage] || Object.values(DEFECT_TYPES_MAP)[0] || [];
        const optionsHtml = [`<option value="">-- Pilih 17 Kategori --</option>`]
            .concat(stageOptions.map(dt => `<option value="${dt.id}" ${Number(selectedId) === Number(dt.id) ? 'selected' : ''}>${escapeHtml(dt.name)}</option>`))
            .join('');

        const row = document.createElement('div');
        row.className = 'defect-row flex items-center gap-2';
        row.innerHTML = `
            <select class="defect-type-select flex-1 min-w-0 rounded-xl border border-slate-300 px-2.5 py-2.5 text-sm bg-white">
                ${optionsHtml}
            </select>
            <input type="number" min="1" step="1" inputmode="numeric" value="${qty}" placeholder="PCS"
                   class="defect-qty-input w-20 rounded-xl border border-slate-300 px-2.5 py-2.5 text-sm font-bold text-center">
            <button type="button" class="btn-remove-row shrink-0 px-2.5 py-2.5 rounded-xl bg-rose-50 text-rose-600 border border-rose-200">
                <i class="fas fa-trash"></i>
            </button>
        `;
        row.querySelector('.defect-qty-input').addEventListener('input', recalcTotals);
        row.querySelector('.btn-remove-row').addEventListener('click', () => {
            row.remove();
            recalcTotals();
        });
        document.getElementById('defectRowsContainer').appendChild(row);
    }

    function recalcTotals() {
        const target = Number(activeItem?.defect_qty || 0);
        let sum = 0;
        document.querySelectorAll('#defectRowsContainer .defect-qty-input').forEach(inp => {
            const val = parseInt(inp.value, 10);
            if (!isNaN(val) && val > 0) sum += val;
        });

        document.getElementById('modalInputTotal').textContent = sum;
        const diff = target - sum;
        const diffLabel = document.getElementById('modalDiffLabel');
        const diffQty = document.getElementById('modalDiffQty');
        const excessAlert = document.getElementById('excessAlert');

        if (diff >= 0) {
            diffLabel.textContent = 'Sisa';
            diffQty.textContent = diff;
            diffQty.className = 'text-base font-black ' + (diff === 0 ? 'text-emerald-600' : 'text-amber-600');
            excessAlert.classList.add('hidden');
        } else {
            diffLabel.textContent = 'Kelebihan';
            diffQty.textContent = Math.abs(diff);
            diffQty.className = 'text-base font-black text-rose-600';
            excessAlert.classList.remove('hidden');
        }
    }

    async function submitClassification(mode) {
        const execId = getExecId(activeItem);
        if (!execId) return;

        const defects = [];
        let invalidQty = false;
        document.querySelectorAll('#defectRowsContainer .defect-row').forEach(row => {
            const typeId = row.querySelector('.defect-type-select').value;
            const rawQty = row.querySelector('.defect-qty-input').value;
            const qty = parseInt(rawQty, 10);
            if (rawQty !== '' && (isNaN(qty) || qty <= 0)) {
                invalidQty = true;
            }
            if (typeId && qty > 0) {
                defects.push({ defect_type_id: Number(typeId), qty });
            }
        });

        if (invalidQty) {
            alert('Kuantitas PCS harus bilangan bulat positif minimal 1.');
            return;
        }
        if (defects.length === 0) {
            alert('Pilih minimal 1 kategori defect dan isi jumlah PCS.');
            return;
        }

        const total = defects.reduce((acc, d) => acc + d.qty, 0);
        const target = Number(activeItem.defect_qty || 0);
        if (mode === 'draft' && total > target) {
            alert(`Total draft (${total} PCS) melebihi defect PPIC (${target} PCS).`);
            return;
        }
        if (mode === 'verify' && total !== target) {
            alert(`Total verifikasi (${total} PCS) harus sama persis dengan defect PPIC (${target} PCS).`);
            return;
        }

        const url = (mode === 'draft' ? SAVE_DRAFT_URL_TEMPLATE : VERIFY_URL_TEMPLATE).replace('__EXECUTION_ID__', execId);

        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'X-Idempotency-Key': currentIdempotencyKey,
                },
                body: JSON.stringify({
                    expected_defect_qty: target,
                    inspection_date: document.getElementById('modalInspectionDate').value || null,
                    notes: document.getElementById('modalNotes').value || null,
                    defects,
                    idempotency_key: currentIdempotencyKey,
                }),
            });

            const json = await res.json();
            if (res.status === 409 && json.conflict) {
                alert(json.message + '\nData akan disinkronkan ulang.');
                closeClassifyModal();
                return;
            }
            if (!res.ok || !json.success) {
                alert(json.message || 'Gagal menyimpan klasifikasi QC.');
                return;
            }

            currentIdempotencyKey = newIdemKey();
            alert(json.message);
            closeClassifyModal();
        } catch (e) {
            alert('Koneksi gagal saat mengirim data. Anda dapat mencoba kirim ulang dengan aman.');
        }
    }

    async function lookupPfktr(code) {
        const cleaned = String(code || '').trim().toUpperCase();
        if (!cleaned) return;
        try {
            const res = await fetch(LOOKUP_BASE_URL + '/' + encodeURIComponent(cleaned), {
                headers: { 'Accept': 'application/json' }
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                alert(json.message || 'PFKTR tidak ditemukan.');
                return;
            }
            const waitingExec = (json.data.executions || []).find(e => e.status === 'WAITING_QC');
            if (waitingExec) {
                openClassifyModal(waitingExec);
            } else if ((json.data.executions || []).length > 0) {
                currentTab = 'confirmed';
                updateTabUi();
                document.getElementById('manualKtrInput').value = cleaned;
                fetchFeed();
            } else {
                alert(`PFKTR ${cleaned} tidak memiliki antrean defect QC.`);
            }
        } catch (e) {
            alert('Gagal mencari PFKTR.');
        }
    }

    window.openReopenModal = function (execId, pfktr) {
        reopenExecId = execId;
        document.getElementById('reopenPfktr').textContent = pfktr;
        document.getElementById('reopenReason').value = '';
        document.getElementById('reopenModal').classList.remove('hidden');
    };

    window.closeReopenModal = function () {
        document.getElementById('reopenModal').classList.add('hidden');
        reopenExecId = null;
        fetchFeed();
    };

    document.getElementById('btnConfirmReopen').addEventListener('click', async () => {
        if (!reopenExecId) return;
        const reason = document.getElementById('reopenReason').value.trim();
        if (reason.length < 3) {
            alert('Alasan koreksi minimal 3 karakter.');
            return;
        }
        const url = REOPEN_URL_TEMPLATE.replace('__EXECUTION_ID__', reopenExecId);
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
            },
            body: JSON.stringify({ reason }),
        });
        const json = await res.json();
        alert(json.message || (res.ok ? 'Berhasil diajukan.' : 'Gagal reopen.'));
        if (res.ok) closeReopenModal();
    });

    function updateTabUi() {
        const w = document.getElementById('tabWaiting');
        const c = document.getElementById('tabConfirmed');
        w.className = currentTab === 'waiting'
            ? 'py-2 rounded-lg text-xs font-bold bg-white text-slate-900 shadow-sm'
            : 'py-2 rounded-lg text-xs font-semibold text-slate-600';
        c.className = currentTab === 'confirmed'
            ? 'py-2 rounded-lg text-xs font-bold bg-white text-slate-900 shadow-sm'
            : 'py-2 rounded-lg text-xs font-semibold text-slate-600';
    }

    document.getElementById('tabWaiting').addEventListener('click', () => { currentTab = 'waiting'; updateTabUi(); renderCards(); });
    document.getElementById('tabConfirmed').addEventListener('click', () => { currentTab = 'confirmed'; updateTabUi(); renderCards(); });
    document.getElementById('btnAddDefectRow').addEventListener('click', () => addDefectRow('', ''));
    document.getElementById('btnMobileSaveDraft').addEventListener('click', () => submitClassification('draft'));
    document.getElementById('btnMobileVerify').addEventListener('click', () => submitClassification('verify'));
    document.getElementById('btnLookupKtr').addEventListener('click', () => lookupPfktr(document.getElementById('manualKtrInput').value));
    document.getElementById('manualKtrInput').addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); lookupPfktr(e.target.value); }
    });

    document.querySelectorAll('.stage-chip').forEach(btn => {
        btn.addEventListener('click', () => {
            selectedStage = btn.getAttribute('data-stage');
            document.querySelectorAll('.stage-chip').forEach(b => {
                const active = b.getAttribute('data-stage') === selectedStage;
                b.className = active
                    ? 'stage-chip px-2.5 py-1.5 rounded-lg text-xs font-bold bg-slate-800 text-white'
                    : 'stage-chip px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200';
            });
            fetchFeed();
        });
    });

    document.getElementById('btnToggleCamera').addEventListener('click', async () => {
        const panel = document.getElementById('cameraPanel');
        panel.classList.remove('hidden');
        try {
            if (window.ZXingBrowser && window.ZXingBrowser.BrowserMultiFormatReader) {
                const reader = new window.ZXingBrowser.BrowserMultiFormatReader();
                const video = document.getElementById('qrVideo');
                zxingControls = await reader.decodeFromVideoElement(video, (result) => {
                    if (result) {
                        const txt = result.getText();
                        document.getElementById('btnStopCamera').click();
                        document.getElementById('manualKtrInput').value = txt;
                        lookupPfktr(txt);
                    }
                });
            }
        } catch (e) {
            alert('Kamera tidak tersedia atau izin ditolak.');
            panel.classList.add('hidden');
        }
    });

    document.getElementById('btnStopCamera').addEventListener('click', () => {
        if (zxingControls && zxingControls.stop) { try { zxingControls.stop(); } catch {} zxingControls = null; }
        document.getElementById('cameraPanel').classList.add('hidden');
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !isAnyModalOpen()) {
            fetchFeed();
        }
    });

    fetchFeed();
    pollTimer = setInterval(fetchFeed, 10000);
})();
</script>
@endpush
