@extends('layouts.app')

@section('top_bar')
    <div class="w-full flex items-center justify-between gap-2 min-w-0">
        <div class="flex flex-col min-w-0">
            <h1 class="text-[13px] sm:text-base font-bold text-slate-800 leading-tight flex items-center gap-1.5 min-w-0">
                <i class="fas fa-microscope text-blue-600 shrink-0"></i>
                <span class="truncate">Verifikasi QC Mobile</span>
            </h1>
            <p class="hidden sm:block text-[11px] text-slate-500 truncate">Klasifikasi defect Sand Casting &amp; sinkronisasi near real-time dengan PPIC</p>
        </div>
        <div class="flex items-center gap-1.5 shrink-0">
            <span id="liveSyncBadge" class="inline-flex items-center gap-1 px-2 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-bold">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                <span id="lastSyncTime">--:--:--</span>
            </span>
            <a href="{{ route('sand-casting.qc-defects.index') }}"
                class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shrink-0">
                Desktop
            </a>
        </div>
    </div>
@endsection

@section('content')
    <div class="max-w-xl mx-auto pb-12 space-y-3.5">

        <!-- SUMMARY STRIP -->
        <div class="grid grid-cols-3 gap-2 text-center">
            <div class="bg-white rounded-xl border border-blue-200 p-2.5 shadow-xs">
                <div class="text-[10px] font-bold uppercase text-blue-600">Antrean QC</div>
                <div id="sumWaitingCount" class="text-lg font-black text-slate-900">0</div>
                <div class="text-[10px] text-slate-500"><span id="sumWaitingPcs">0</span> PCS</div>
            </div>
            <div class="bg-white rounded-xl border border-emerald-200 p-2.5 shadow-xs">
                <div class="text-[10px] font-bold uppercase text-emerald-600">Hari Ini</div>
                <div id="sumTodayVerified" class="text-lg font-black text-emerald-700">0</div>
                <div class="text-[10px] text-slate-500">Terkonfirmasi</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-2.5 shadow-xs flex flex-col justify-center">
                <button type="button" onclick="fetchFeed(true)"
                    class="w-full h-full flex flex-col items-center justify-center text-blue-700 hover:text-blue-900 font-bold text-xs gap-1">
                    <i id="manualRefreshIcon" class="fas fa-sync-alt text-sm"></i>
                    <span>Refresh</span>
                </button>
            </div>
        </div>

        <!-- NEW PPIC UPDATE TOAST -->
        <div id="realtimeToast" class="hidden rounded-xl border border-blue-300 bg-blue-50 px-3.5 py-2.5 text-xs text-blue-900 font-semibold flex items-center justify-between gap-2 shadow-xs">
            <span id="realtimeToastText">Ada pembaruan defect baru dari PPIC.</span>
            <button type="button" onclick="document.getElementById('realtimeToast').classList.add('hidden')" class="text-blue-700 font-bold px-1.5">Tutup</button>
        </div>

        <!-- SCAN / CARI KTR -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 space-y-2.5">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">Scan / Cari KTR</h2>
                <button type="button" id="toggleCameraBtn" onclick="toggleCameraScanner()"
                    class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold flex items-center gap-1.5">
                    <i class="fas fa-camera"></i>
                    <span id="toggleCameraLabel">Buka Kamera</span>
                </button>
            </div>

            <div id="cameraStatusMsg" class="hidden text-xs rounded-lg px-3 py-2 border"></div>

            <div id="cameraContainer" class="hidden space-y-2">
                <div class="relative rounded-xl overflow-hidden bg-slate-950 aspect-[4/3] flex items-center justify-center">
                    <video id="qrVideo" class="w-full h-full object-cover" autoplay playsinline muted></video>
                    <div class="pointer-events-none absolute inset-6 border-2 border-blue-400/80 rounded-xl"></div>
                </div>
                <p class="text-[11px] text-center text-slate-500">Arahkan kamera ke QR / Barcode nomor KTR.</p>
            </div>

            <form onsubmit="handleKtrSearch(event)" class="flex gap-2">
                <input type="text" id="ktrSearchInput" autocomplete="off" autocapitalize="characters"
                    placeholder="Nomor KTR (mis. KTR-20261214-0031)"
                    class="flex-1 rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-mono uppercase focus:ring-blue-500 focus:border-blue-500">
                <button type="submit"
                    class="px-4 py-2.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold shrink-0">
                    Cari
                </button>
            </form>
            <div id="lookupErrorBox" class="hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-800 font-medium"></div>
        </div>

        <!-- ACTIVE CLASSIFICATION FORM (HIDDEN UNTIL ITEM SELECTED) -->
        <div id="classifySection" class="hidden bg-white rounded-xl border-2 border-blue-300 shadow-sm p-4 space-y-3.5">
            <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2.5">
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase text-blue-600" id="formStageBadge">TAHAP</div>
                    <div id="formKtrNumber" class="font-mono text-base font-black text-slate-900 truncate">-</div>
                    <div id="formItemInfo" class="text-xs text-slate-600 truncate">-</div>
                    <div id="formHeatInfo" class="text-[11px] font-mono text-blue-700">Heat: -</div>
                </div>
                <button type="button" onclick="closeClassifyForm()"
                    class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-slate-50 text-slate-700 text-xs font-bold shrink-0">
                    Tutup
                </button>
            </div>

            <!-- PPIC QUANTITY CHANGED WARNING -->
            <div id="syncConflictBanner" class="hidden rounded-xl border-2 border-red-400 bg-red-50 p-3 space-y-2">
                <div class="text-xs font-bold text-red-800 flex items-center gap-1.5">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span id="syncConflictText">Kuantitas defect PPIC telah berubah!</span>
                </div>
                <button type="button" onclick="resyncActiveItem()"
                    class="w-full py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white text-xs font-bold">
                    <i class="fas fa-sync-alt mr-1"></i> Sinkronkan Ulang Kuantitas Terbaru
                </button>
            </div>

            <!-- 3 QUANTITY COUNTERS -->
            <div class="grid grid-cols-3 gap-2 text-center">
                <div class="bg-slate-50 rounded-lg p-2 border border-slate-200">
                    <div class="text-[10px] text-slate-500 font-bold">Catat PPIC</div>
                    <div id="formTargetQty" class="text-base font-black text-slate-900">0</div>
                </div>
                <div class="bg-blue-50 rounded-lg p-2 border border-blue-200">
                    <div class="text-[10px] text-blue-700 font-bold">Diklasifikasi</div>
                    <div id="formClassifiedQty" class="text-base font-black text-blue-800">0</div>
                </div>
                <div id="formRemainingBox" class="bg-amber-50 rounded-lg p-2 border border-amber-200">
                    <div class="text-[10px] text-amber-700 font-bold">Sisa Belum</div>
                    <div id="formRemainingQty" class="text-base font-black text-amber-800">0</div>
                </div>
            </div>

            <!-- DEFECT BREAKDOWN ROWS -->
            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-700">Rincian Jenis Kerusakan</span>
                    <button type="button" onclick="addDefectRow()"
                        class="px-2.5 py-1.5 rounded-lg bg-blue-50 border border-blue-200 text-blue-700 text-xs font-bold hover:bg-blue-100">
                        + Tambah Jenis
                    </button>
                </div>
                <div id="defectRowsContainer" class="space-y-2"></div>
            </div>

            <div>
                <label for="formNotesInput" class="block text-xs font-bold text-slate-700 mb-1">Catatan QC (Opsional)</label>
                <input type="text" id="formNotesInput" maxlength="500" placeholder="Catatan tambahan pemeriksaan QC..."
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
            </div>

            <div id="formFeedbackBox" class="hidden rounded-lg px-3 py-2.5 text-xs font-bold border"></div>

            <!-- ACTION BUTTONS -->
            <div class="grid grid-cols-2 gap-2.5 pt-1">
                <button type="button" id="btnSaveDraft" onclick="submitClassification('draft')"
                    class="py-3 rounded-xl border-2 border-amber-400 bg-amber-50 hover:bg-amber-100 text-amber-900 text-xs font-black">
                    Simpan Draft
                </button>
                <button type="button" id="btnConfirmVerify" onclick="submitClassification('verify')"
                    class="py-3 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-40 text-white text-xs font-black">
                    Konfirmasi Selesai
                </button>
            </div>
        </div>

        <!-- QUEUE / HISTORY TABS -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="grid grid-cols-2 border-b border-slate-200 bg-slate-50">
                <button type="button" id="tabBtnQueue" onclick="switchListTab('queue')"
                    class="py-2.5 text-xs font-black border-b-2 border-blue-600 text-blue-700 bg-white">
                    Antrean QC (<span id="tabQueueCount">0</span>)
                </button>
                <button type="button" id="tabBtnHistory" onclick="switchListTab('history')"
                    class="py-2.5 text-xs font-bold border-b-2 border-transparent text-slate-500">
                    Riwayat (<span id="tabHistoryCount">0</span>)
                </button>
            </div>

            <!-- STAGE FILTER CHIPS -->
            <div class="p-2.5 border-b border-slate-100 flex gap-1.5 overflow-x-auto no-scrollbar">
                <button type="button" onclick="setStageFilter('')" data-stage-chip=""
                    class="stage-chip px-2.5 py-1 rounded-full text-[11px] font-bold bg-blue-600 text-white shrink-0">
                    Semua
                </button>
                @foreach($stages as $stg)
                    <button type="button" onclick="setStageFilter('{{ $stg }}')" data-stage-chip="{{ $stg }}"
                        class="stage-chip px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 shrink-0">
                        {{ $stageLabels[$stg] ?? strtoupper($stg) }}
                    </button>
                @endforeach
            </div>

            <div id="queueListContainer" class="divide-y divide-slate-100"></div>
            <div id="historyListContainer" class="hidden divide-y divide-slate-100"></div>
        </div>
    </div>

    <script src="{{ asset('js/zxing-browser.min.js') }}"></script>
    <script>
        const FEED_URL = @json($feedUrl);
        const LOOKUP_BASE_URL = @json($lookupKtrBaseUrl);
        const SAVE_DRAFT_TEMPLATE = @json($saveDraftUrlTemplate);
        const VERIFY_TEMPLATE = @json($verifyUrlTemplate);
        const DEFECT_TYPES_MAP = @json($defectTypesMap);

        let feedData = { summary: {}, queue: [], history: [], version_hash: null };
        let currentStageFilter = '';
        let currentListTab = 'queue';
        let activeExec = null;
        let expectedDefectQty = 0;
        let hasOutOfSyncConflict = false;
        let latestServerDefectQty = null;
        let currentIdempotencyKey = null;
        let pollTimer = null;

        let cameraActive = false;
        let zxingControls = null;
        let activeStream = null;
        let nativeScanFrameId = null;

        function newIdemKey() {
            return 'qc-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
        }

        function getExecId(item) {
            const id = Number(item?.execution_id ?? item?.id ?? 0);
            return Number.isInteger(id) && id > 0 ? id : 0;
        }

        function escHtml(str) {
            return String(str ?? '').replace(/[&<>"']/g, s => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[s]));
        }

        async function fetchFeed(manual = false) {
            const icon = document.getElementById('manualRefreshIcon');
            if (manual && icon) icon.classList.add('fa-spin');

            try {
                const params = new URLSearchParams();
                if (currentStageFilter) params.set('stage', currentStageFilter);
                const res = await fetch(FEED_URL + (params.toString() ? '?' + params.toString() : ''), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) return;
                const json = await res.json();
                if (!json.success || !json.data) return;

                const prevWaitingCount = Number(feedData.summary?.waiting_qc_count ?? 0);
                const nextData = json.data;
                const nextWaitingCount = Number(nextData.summary?.waiting_qc_count ?? 0);

                if (feedData.version_hash && nextWaitingCount > prevWaitingCount) {
                    const toast = document.getElementById('realtimeToast');
                    document.getElementById('realtimeToastText').textContent = `Antrean QC bertambah menjadi ${nextWaitingCount} KTR dari PPIC.`;
                    toast.classList.remove('hidden');
                }

                feedData = nextData;
                document.getElementById('lastSyncTime').textContent = nextData.server_time || '--:--:--';
                renderSummary();
                renderLists();
                checkActiveItemSync(nextData);
            } catch (e) {
                // Silent poll failure; next interval retries
            } finally {
                if (icon) icon.classList.remove('fa-spin');
            }
        }

        function checkActiveItemSync(nextData) {
            const activeId = getExecId(activeExec);
            if (!activeId) return;
            const found = [...(nextData.queue || []), ...(nextData.history || [])]
                .find(item => getExecId(item) === activeId);

            if (found && Number(found.defect_qty) !== Number(expectedDefectQty)) {
                hasOutOfSyncConflict = true;
                latestServerDefectQty = Number(found.defect_qty);
                activeExec = found;
                document.getElementById('syncConflictText').textContent =
                    `Kuantitas defect PPIC berubah dari ${expectedDefectQty} menjadi ${latestServerDefectQty} PCS!`;
                document.getElementById('syncConflictBanner').classList.remove('hidden');
                updateCounters();
            }
        }

        function resyncActiveItem() {
            if (!activeExec) return;
            hasOutOfSyncConflict = false;
            expectedDefectQty = Number(latestServerDefectQty ?? activeExec.defect_qty ?? 0);
            currentIdempotencyKey = newIdemKey();
            document.getElementById('syncConflictBanner').classList.add('hidden');
            document.getElementById('formTargetQty').textContent = expectedDefectQty;
            updateCounters();
        }

        function renderSummary() {
            const s = feedData.summary || {};
            document.getElementById('sumWaitingCount').textContent = s.waiting_qc_count ?? 0;
            document.getElementById('sumWaitingPcs').textContent = s.waiting_qc_defect_pcs ?? 0;
            document.getElementById('sumTodayVerified').textContent = s.today_verified_count ?? 0;
            document.getElementById('tabQueueCount').textContent = (feedData.queue || []).length;
            document.getElementById('tabHistoryCount').textContent = (feedData.history || []).length;
        }

        function renderLists() {
            const qBox = document.getElementById('queueListContainer');
            const hBox = document.getElementById('historyListContainer');

            const queue = feedData.queue || [];
            qBox.innerHTML = queue.length === 0
                ? '<div class="p-6 text-center text-xs text-slate-500">Tidak ada antrean defect menunggu klasifikasi QC.</div>'
                : queue.map(item => `
                    <div class="p-3.5 flex items-center justify-between gap-3 hover:bg-slate-50">
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 text-[10px] font-black">${escHtml(item.stage_label || item.stage)}</span>
                                <span class="font-mono text-xs font-black text-slate-900">${escHtml(item.traveler_number)}</span>
                                ${item.has_draft ? `<span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">Draft ${item.draft_defect_qty}/${item.defect_qty}</span>` : ''}
                            </div>
                            <div class="text-xs font-semibold text-slate-700 truncate">${escHtml(item.production_code)} · ${escHtml(item.item_name)}</div>
                            <div class="text-[11px] text-slate-500">Heat: <span class="font-mono font-bold">${escHtml(item.heat_number)}</span> · PPIC: ${escHtml(item.defect_entered_human || '-')}</div>
                        </div>
                        <button type="button" onclick='openClassifyById(${getExecId(item)}, "queue")'
                            class="px-3 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-black shrink-0">
                            ${item.defect_qty} PCS
                        </button>
                    </div>
                `).join('');

            const history = feedData.history || [];
            hBox.innerHTML = history.length === 0
                ? '<div class="p-6 text-center text-xs text-slate-500">Belum ada riwayat verifikasi QC.</div>'
                : history.map(item => `
                    <div class="p-3.5 flex items-center justify-between gap-3">
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-black">${escHtml(item.stage_label || item.stage)}</span>
                                <span class="font-mono text-xs font-black text-slate-900">${escHtml(item.traveler_number)}</span>
                                <span class="text-[10px] font-bold text-emerald-700">CONFIRMED</span>
                            </div>
                            <div class="text-xs text-slate-700 truncate">${escHtml(item.production_code)} · ${escHtml(item.item_name)}</div>
                            <div class="text-[11px] text-slate-500">QC: ${escHtml(item.qc_verified_by_name || '-')} · ${escHtml(item.qc_verified_at || '-')}</div>
                        </div>
                        <button type="button" onclick='openClassifyById(${getExecId(item)}, "history")'
                            class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-bold shrink-0">
                            ${item.defect_qty} PCS
                        </button>
                    </div>
                `).join('');
        }

        function openClassifyById(execId, source) {
            const targetId = Number(execId);
            if (!Number.isInteger(targetId) || targetId <= 0) return;
            const list = source === 'history' ? (feedData.history || []) : (feedData.queue || []);
            const item = list.find(x => getExecId(x) === targetId);
            if (item) openClassifyForm(item);
        }

        function openClassifyForm(item) {
            activeExec = item;
            expectedDefectQty = Number(item.defect_qty ?? 0);
            hasOutOfSyncConflict = false;
            latestServerDefectQty = null;
            currentIdempotencyKey = newIdemKey();

            document.getElementById('syncConflictBanner').classList.add('hidden');
            document.getElementById('formFeedbackBox').classList.add('hidden');
            document.getElementById('formStageBadge').textContent = item.stage_label || item.stage;
            document.getElementById('formKtrNumber').textContent = item.traveler_number || '-';
            document.getElementById('formItemInfo').textContent = `${item.production_code || '-'} · ${item.item_name || '-'}`;
            document.getElementById('formHeatInfo').textContent = `Heat: ${item.heat_number || '-'}`;
            document.getElementById('formTargetQty').textContent = expectedDefectQty;
            document.getElementById('formNotesInput').value = item.notes || '';

            const container = document.getElementById('defectRowsContainer');
            container.innerHTML = '';

            if (Array.isArray(item.defects) && item.defects.length > 0) {
                item.defects.forEach(d => addDefectRow(d.defect_type_id, d.qty, d.notes || ''));
            } else if (expectedDefectQty > 0) {
                addDefectRow(null, expectedDefectQty, '');
            }

            updateCounters();
            document.getElementById('classifySection').classList.remove('hidden');
            document.getElementById('classifySection').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        function closeClassifyForm() {
            activeExec = null;
            document.getElementById('classifySection').classList.add('hidden');
        }

        function addDefectRow(selectedTypeId = null, qty = 1, notes = '') {
            if (!activeExec) return;
            const types = DEFECT_TYPES_MAP[activeExec.stage] || [];
            const row = document.createElement('div');
            row.className = 'defect-row bg-slate-50 border border-slate-200 rounded-xl p-2.5 space-y-2';

            const optionsHtml = ['<option value="">-- Pilih Jenis Kerusakan --</option>']
                .concat(types.map(t => `<option value="${t.id}" ${Number(selectedTypeId) === Number(t.id) ? 'selected' : ''}>${escHtml(t.name)}</option>`))
                .join('');

            row.innerHTML = `
                <div class="flex items-center gap-2">
                    <select class="defect-type-select flex-1 rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold">
                        ${optionsHtml}
                    </select>
                    <button type="button" onclick="this.closest('.defect-row').remove(); updateCounters();"
                        class="w-9 h-9 rounded-lg border border-red-200 bg-red-50 text-red-600 text-xs font-bold shrink-0">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="stepRowQty(this, -1)"
                        class="w-10 h-10 rounded-lg border border-slate-300 bg-white text-base font-black">-</button>
                    <input type="number" min="1" step="1" inputmode="numeric" value="${Number(qty) > 0 ? Number(qty) : 1}"
                        oninput="updateCounters()"
                        class="defect-qty-input w-20 text-center rounded-lg border border-slate-300 bg-white py-2 text-sm font-black">
                    <button type="button" onclick="stepRowQty(this, 1)"
                        class="w-10 h-10 rounded-lg border border-slate-300 bg-white text-base font-black">+</button>
                    <input type="text" value="${escHtml(notes)}" placeholder="Catatan baris..."
                        class="defect-note-input flex-1 rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs">
                </div>
            `;
            document.getElementById('defectRowsContainer').appendChild(row);
            updateCounters();
        }

        function stepRowQty(btn, delta) {
            const input = btn.closest('.defect-row').querySelector('.defect-qty-input');
            const next = Math.max(1, (parseInt(input.value || '0', 10) || 0) + delta);
            input.value = next;
            updateCounters();
        }

        function collectDefectRows() {
            return Array.from(document.querySelectorAll('#defectRowsContainer .defect-row')).map(row => ({
                defect_type_id: parseInt(row.querySelector('.defect-type-select').value || '0', 10),
                qty: parseInt(row.querySelector('.defect-qty-input').value || '0', 10),
                notes: row.querySelector('.defect-note-input').value.trim(),
            }));
        }

        function updateCounters() {
            const rows = collectDefectRows();
            const classified = rows.reduce((sum, r) => sum + (r.qty > 0 ? r.qty : 0), 0);
            const remaining = expectedDefectQty - classified;

            document.getElementById('formClassifiedQty').textContent = classified;
            document.getElementById('formRemainingQty').textContent = remaining;

            const box = document.getElementById('formRemainingBox');
            const qtyEl = document.getElementById('formRemainingQty');
            box.className = 'rounded-lg p-2 border ' + (remaining === 0 ? 'bg-emerald-50 border-emerald-200' : (remaining < 0 ? 'bg-red-50 border-red-200' : 'bg-amber-50 border-amber-200'));
            qtyEl.className = 'text-base font-black ' + (remaining === 0 ? 'text-emerald-700' : (remaining < 0 ? 'text-red-700' : 'text-amber-800'));

            const confirmBtn = document.getElementById('btnConfirmVerify');
            const allTypesValid = rows.every(r => r.defect_type_id > 0 && r.qty > 0);
            const canVerify = !hasOutOfSyncConflict && classified === expectedDefectQty && (expectedDefectQty === 0 || (rows.length > 0 && allTypesValid));
            confirmBtn.disabled = !canVerify;
        }

        async function submitClassification(mode) {
            if (!activeExec) return;
            const feedback = document.getElementById('formFeedbackBox');
            feedback.classList.add('hidden');

            const defects = collectDefectRows().filter(r => r.qty > 0);
            if (mode === 'draft' && defects.length === 0) {
                showFormFeedback('Minimal 1 baris klasifikasi wajib diisi untuk menyimpan draft.', false);
                return;
            }
            if (defects.some(d => !d.defect_type_id)) {
                showFormFeedback('Pilih jenis kerusakan pada setiap baris sebelum menyimpan.', false);
                return;
            }

            const execId = getExecId(activeExec);
            if (!execId) {
                showFormFeedback('ID eksekusi QC tidak valid. Muat ulang data antrean terlebih dahulu.', false);
                return;
            }

            const url = (mode === 'draft' ? SAVE_DRAFT_TEMPLATE : VERIFY_TEMPLATE).replace('__EXECUTION_ID__', execId);

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'X-Idempotency-Key': currentIdempotencyKey,
                    },
                    body: JSON.stringify({
                        expected_defect_qty: expectedDefectQty,
                        defects,
                        notes: document.getElementById('formNotesInput').value.trim(),
                        idempotency_key: currentIdempotencyKey,
                    }),
                });
                const json = await res.json();

                if (res.status === 409 && json.conflict) {
                    hasOutOfSyncConflict = true;
                    latestServerDefectQty = json.latest_defect_qty;
                    document.getElementById('syncConflictText').textContent = json.message;
                    document.getElementById('syncConflictBanner').classList.remove('hidden');
                    updateCounters();
                    return;
                }

                if (!res.ok || !json.success) {
                    showFormFeedback(json.message || 'Gagal menyimpan klasifikasi QC.', false);
                    return;
                }

                currentIdempotencyKey = newIdemKey();
                showFormFeedback(json.message, true);
                await fetchFeed(false);
                if (mode === 'verify') {
                    setTimeout(() => closeClassifyForm(), 900);
                }
            } catch (e) {
                showFormFeedback('Koneksi terganggu. Coba lagi.', false);
            }
        }

        function showFormFeedback(msg, ok) {
            const box = document.getElementById('formFeedbackBox');
            box.textContent = msg;
            box.className = 'rounded-lg px-3 py-2.5 text-xs font-bold border ' + (ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800');
            box.classList.remove('hidden');
        }

        async function handleKtrSearch(e) {
            e.preventDefault();
            const val = document.getElementById('ktrSearchInput').value.trim();
            if (!val) return;
            await lookupKtr(val);
        }

        async function lookupKtr(ktrNumber) {
            const errBox = document.getElementById('lookupErrorBox');
            errBox.classList.add('hidden');

            try {
                const res = await fetch(LOOKUP_BASE_URL + '/' + encodeURIComponent(ktrNumber), {
                    headers: { 'Accept': 'application/json' }
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    errBox.textContent = json.message || 'KTR tidak ditemukan.';
                    errBox.classList.remove('hidden');
                    return;
                }

                const execs = json.data.executions || [];
                const waiting = execs.find(x => x.status === 'WAITING_QC' && Number(x.defect_qty) > 0) || execs[0];
                if (!waiting) {
                    errBox.textContent = `KTR ${json.data.traveler_number} belum memiliki defect yang menunggu verifikasi QC.`;
                    errBox.classList.remove('hidden');
                    return;
                }
                openClassifyForm(waiting);
            } catch (e) {
                errBox.textContent = 'Gagal mencari KTR.';
                errBox.classList.remove('hidden');
            }
        }

        function switchListTab(tab) {
            currentListTab = tab;
            const qBtn = document.getElementById('tabBtnQueue');
            const hBtn = document.getElementById('tabBtnHistory');
            const qBox = document.getElementById('queueListContainer');
            const hBox = document.getElementById('historyListContainer');

            if (tab === 'queue') {
                qBtn.className = 'py-2.5 text-xs font-black border-b-2 border-blue-600 text-blue-700 bg-white';
                hBtn.className = 'py-2.5 text-xs font-bold border-b-2 border-transparent text-slate-500';
                qBox.classList.remove('hidden');
                hBox.classList.add('hidden');
            } else {
                hBtn.className = 'py-2.5 text-xs font-black border-b-2 border-emerald-600 text-emerald-700 bg-white';
                qBtn.className = 'py-2.5 text-xs font-bold border-b-2 border-transparent text-slate-500';
                hBox.classList.remove('hidden');
                qBox.classList.add('hidden');
            }
        }

        function setStageFilter(stage) {
            currentStageFilter = stage;
            document.querySelectorAll('.stage-chip').forEach(btn => {
                const active = btn.getAttribute('data-stage-chip') === stage;
                btn.className = 'stage-chip px-2.5 py-1 rounded-full text-[11px] font-bold shrink-0 ' + (active ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700');
            });
            fetchFeed(false);
        }

        async function toggleCameraScanner() {
            if (cameraActive) {
                stopCamera();
                return;
            }
            const statusMsg = document.getElementById('cameraStatusMsg');
            statusMsg.classList.add('hidden');

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                statusMsg.textContent = 'Kamera tidak tersedia pada browser ini. Gunakan input KTR manual.';
                statusMsg.className = 'text-xs rounded-lg px-3 py-2 border border-amber-200 bg-amber-50 text-amber-800';
                statusMsg.classList.remove('hidden');
                return;
            }

            try {
                activeStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
                const video = document.getElementById('qrVideo');
                video.srcObject = activeStream;
                await video.play();
                document.getElementById('cameraContainer').classList.remove('hidden');
                document.getElementById('toggleCameraLabel').textContent = 'Tutup Kamera';
                cameraActive = true;

                if (window.ZXingBrowser && window.ZXingBrowser.BrowserMultiFormatReader) {
                    const reader = new window.ZXingBrowser.BrowserMultiFormatReader();
                    zxingControls = await reader.decodeFromVideoElement(video, (result) => {
                        if (result && result.getText) {
                            const code = result.getText().trim();
                            if (code) {
                                stopCamera();
                                document.getElementById('ktrSearchInput').value = code;
                                lookupKtr(code);
                            }
                        }
                    });
                }
            } catch (err) {
                stopCamera();
                statusMsg.textContent = 'Gagal membuka kamera. Pastikan izin kamera diberikan atau gunakan input manual.';
                statusMsg.className = 'text-xs rounded-lg px-3 py-2 border border-red-200 bg-red-50 text-red-800';
                statusMsg.classList.remove('hidden');
            }
        }

        function stopCamera() {
            cameraActive = false;
            if (nativeScanFrameId) { cancelAnimationFrame(nativeScanFrameId); nativeScanFrameId = null; }
            if (zxingControls && zxingControls.stop) { try { zxingControls.stop(); } catch {} zxingControls = null; }
            if (activeStream) { activeStream.getTracks().forEach(t => t.stop()); activeStream = null; }
            document.getElementById('cameraContainer').classList.add('hidden');
            document.getElementById('toggleCameraLabel').textContent = 'Buka Kamera';
        }

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) fetchFeed(false);
        });

        document.addEventListener('DOMContentLoaded', () => {
            fetchFeed(false);
            pollTimer = setInterval(() => {
                if (!document.hidden) fetchFeed(false);
            }, 7000);
        });
    </script>
@endsection
