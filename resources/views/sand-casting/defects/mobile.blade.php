@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full gap-2">
        <div>
            <h1 class="text-sm sm:text-base font-bold text-slate-800 leading-tight flex items-center gap-1.5">
                <i class="fas fa-mobile-alt text-amber-500"></i>
                Input Defect Mobile (Sand Casting)
            </h1>
            <p class="text-[11px] text-slate-500">Scan KTR &amp; catat delta defect (+/-) langsung di lantai produksi</p>
        </div>
        <a href="{{ route('sand-casting.defects.index') }}"
            class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shrink-0">
            Desktop
        </a>
    </div>
@endsection

@section('content')
    <div class="max-w-xl mx-auto pb-10 space-y-4">

        <!-- STEP 1: CARI KTR -->
        <div id="scanSection" class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">1. Cari KTR</h2>

            <form id="manualLookupForm" onsubmit="handleManualLookup(event)" class="flex gap-2">
                <input type="text" id="manualKtrInput" autocomplete="off" autocapitalize="characters"
                    placeholder="Ketik / scan nomor KTR (mis. KTR-20261214-0031)"
                    class="flex-1 rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-mono uppercase focus:ring-amber-500 focus:border-amber-500">
                <button type="submit" id="manualLookupBtn"
                    class="px-4 py-2.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold shrink-0">
                    Cari KTR
                </button>
            </form>

            <div id="lookupErrorBox" class="hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-800 font-medium"></div>
        </div>

        <!-- SCANNER KAMERA -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 space-y-3">
            <button type="button" id="toggleCameraBtn" onclick="toggleCameraScanner()"
                class="w-full px-3 py-2.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold flex items-center justify-center gap-1.5">
                <i class="fas fa-camera"></i>
                <span id="toggleCameraLabel">Buka Kamera</span>
            </button>

            <div id="cameraStatusMsg" class="hidden text-xs rounded-lg px-3 py-2 border"></div>

            <div id="cameraContainer" class="hidden space-y-2">
                <div class="relative rounded-xl overflow-hidden bg-slate-950 aspect-[4/3] flex items-center justify-center">
                    <video id="qrVideo" class="w-full h-full object-cover" autoplay playsinline muted></video>
                    <div class="pointer-events-none absolute inset-6 border-2 border-amber-400/80 rounded-xl"></div>
                </div>
                <p class="text-[11px] text-center text-slate-500">Arahkan kamera ke QR / Barcode nomor KTR pada kitir fisik.</p>
            </div>
        </div>

        <!-- STEP 2 & 3: DETAIL KTR & CHECKPOINTS -->
        <div id="detailSection" class="hidden space-y-4">
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 space-y-3">
                <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2.5">
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">Nomor KTR</div>
                        <div id="detailKtrNumber" class="font-mono text-base font-black text-slate-900">-</div>
                    </div>
                    <button type="button" onclick="reloadCurrentKtr()"
                        class="px-2.5 py-1 rounded-md border border-slate-300 bg-slate-50 hover:bg-slate-100 text-slate-700 text-[11px] font-bold">
                        <i class="fas fa-sync-alt mr-1"></i>Refresh
                    </button>
                </div>

                <div class="grid grid-cols-2 gap-2.5 text-xs">
                    <div class="bg-slate-50 rounded-lg p-2.5 border border-slate-100">
                        <div class="text-[10px] text-slate-500">Production Code</div>
                        <div id="detailProductionCode" class="font-mono font-bold text-slate-900">-</div>
                    </div>
                    <div class="bg-slate-50 rounded-lg p-2.5 border border-slate-100">
                        <div class="text-[10px] text-slate-500">Heat Number</div>
                        <div id="detailHeatNumber" class="font-mono font-bold text-blue-700">-</div>
                    </div>
                    <div class="col-span-2 bg-slate-50 rounded-lg p-2.5 border border-slate-100">
                        <div class="text-[10px] text-slate-500">Item</div>
                        <div id="detailItemName" class="font-bold text-slate-900">-</div>
                    </div>
                    <div class="bg-slate-50 rounded-lg p-2.5 border border-slate-100">
                        <div class="text-[10px] text-slate-500">Customer</div>
                        <div id="detailCustomer" class="font-semibold text-slate-800">-</div>
                    </div>
                    <div class="bg-slate-50 rounded-lg p-2.5 border border-slate-100">
                        <div class="text-[10px] text-slate-500">Jumlah Awal COR</div>
                        <div id="detailQtyCor" class="font-black text-slate-900">-</div>
                    </div>
                    <div class="col-span-2 bg-amber-50/70 rounded-lg p-2.5 border border-amber-200 flex items-center justify-between">
                        <span class="text-[11px] font-bold text-amber-800">Current Stage</span>
                        <span id="detailCurrentStage" class="font-mono font-black text-xs text-amber-900">-</span>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 space-y-2.5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">2. Pilih Checkpoint Proses</h2>
                <div id="checkpointsList" class="space-y-2"></div>
            </div>
        </div>

        <!-- STEP 4: FORM INPUT DELTA DEFECT -->
        <div id="inputSection" class="hidden bg-white rounded-xl border border-slate-200 shadow-xs p-4 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                <div>
                    <div class="text-[10px] font-bold uppercase text-slate-400">Lokasi / Proses Dipilih</div>
                    <div id="inputStageLabel" class="text-sm font-black text-amber-700">-</div>
                </div>
                <button type="button" onclick="cancelCheckpointSelection()"
                    class="text-xs font-bold text-slate-500 hover:text-slate-800 px-2 py-1 rounded border border-slate-200">
                    Ganti Proses
                </button>
            </div>

            <div class="grid grid-cols-3 gap-2 text-center text-xs">
                <div class="bg-slate-50 rounded-lg p-2 border border-slate-200">
                    <div class="text-[10px] text-slate-500">Effective Input</div>
                    <div id="inputEffectiveInput" class="font-black text-slate-900 text-sm">0</div>
                </div>
                <div class="bg-amber-50 rounded-lg p-2 border border-amber-200">
                    <div class="text-[10px] text-amber-700 font-bold">Defect Sebelumnya</div>
                    <div id="inputPreviousDefect" class="font-black text-amber-900 text-sm">0</div>
                </div>
                <div class="bg-emerald-50 rounded-lg p-2 border border-emerald-200">
                    <div class="text-[10px] text-emerald-700 font-bold">Good Efektif</div>
                    <div id="inputCurrentGood" class="font-black text-emerald-800 text-sm">0</div>
                </div>
            </div>

            <div>
                <label for="deltaQtyInput" class="block text-xs font-bold text-slate-700 mb-1.5">
                    Perubahan Defect (Delta +/- PCS) <span class="text-red-500">*</span>
                </label>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="stepDelta(-1)"
                        class="w-12 h-12 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-lg font-black text-slate-800">-</button>
                    <input type="number" id="deltaQtyInput" step="1" inputmode="numeric"
                        placeholder="0" oninput="updateLiveDeltaPreview()"
                        class="flex-1 h-12 text-center text-xl font-black rounded-xl border border-slate-300 focus:ring-amber-500 focus:border-amber-500">
                    <button type="button" onclick="stepDelta(1)"
                        class="w-12 h-12 rounded-xl border border-slate-300 bg-slate-100 hover:bg-slate-200 text-lg font-black text-slate-800">+</button>
                </div>
                <p id="deltaHelperText" class="text-[11px] text-slate-500 mt-1.5"></p>
            </div>

            <div class="bg-slate-50 rounded-xl p-3 border border-slate-200 space-y-1.5 text-xs">
                <div class="flex justify-between">
                    <span class="text-slate-600 font-semibold">Total Defect Baru:</span>
                    <span id="previewNewDefect" class="font-black text-red-600 text-sm">0 PCS</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-600 font-semibold">Good Qty Setelah Perubahan:</span>
                    <span id="previewNewGood" class="font-black text-emerald-700 text-sm">0 PCS</span>
                </div>
                <div id="previewValidationWarning" class="hidden text-[11px] text-red-600 font-bold pt-1 border-t border-slate-200"></div>
            </div>

            <div>
                <label for="mobileNotesInput" class="block text-xs font-bold text-slate-700 mb-1">
                    Alasan / Catatan <span id="mobileNotesRequiredTag" class="hidden text-red-600">* (Wajib untuk koreksi negatif)</span>
                </label>
                <textarea id="mobileNotesInput" rows="2" maxlength="500" oninput="updateLiveDeltaPreview()"
                    placeholder="Isi catatan atau alasan koreksi..."
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs focus:ring-amber-500 focus:border-amber-500"></textarea>
            </div>

            <div class="flex gap-2">
                <button type="button" onclick="cancelCheckpointSelection()"
                    class="flex-1 py-3 rounded-xl border border-slate-300 bg-white text-slate-700 text-xs font-bold">
                    Batal
                </button>
                <button type="button" id="openConfirmBtn" onclick="openConfirmModal()"
                    class="flex-1 py-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-xs">
                    Lanjut Konfirmasi
                </button>
            </div>
        </div>

        <!-- STEP 6: HASIL PENYIMPANAN -->
        <div id="resultSection" class="hidden rounded-xl border p-4 space-y-3">
            <div id="resultHeader" class="font-bold text-sm flex items-center gap-2"></div>
            <div id="resultDetails" class="text-xs space-y-1.5"></div>
            <div id="resultWarnings" class="hidden rounded-lg border border-amber-300 bg-amber-50 p-2.5 text-xs text-amber-900 space-y-1"></div>
            <div id="resultActions" class="flex gap-2 pt-1"></div>
        </div>

    </div>

    <!-- STEP 5: MODAL KONFIRMASI -->
    <div id="confirmModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden">
            <div class="px-4 py-3 bg-amber-50 border-b border-amber-200">
                <h3 class="text-sm font-bold text-amber-900">Konfirmasi Pencatatan Defect</h3>
                <p class="text-[11px] text-amber-700">Periksa kembali data sebelum disimpan ke sistem</p>
            </div>
            <div class="p-4 space-y-2 text-xs">
                <div class="flex justify-between"><span class="text-slate-500">Production Code:</span><span id="confCode" class="font-mono font-bold"></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Item:</span><span id="confItem" class="font-bold text-right max-w-[200px]"></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Customer:</span><span id="confCustomer" class="font-semibold"></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Heat Number:</span><span id="confHeat" class="font-mono font-bold text-blue-700"></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Proses:</span><span id="confStage" class="font-bold text-amber-700"></span></div>
                <div class="border-t border-slate-200 pt-2 flex justify-between"><span class="text-slate-500">Defect Sebelumnya:</span><span id="confPrev" class="font-mono font-bold"></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Perubahan Defect (Delta):</span><span id="confDelta" class="font-mono font-black"></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Total Defect Baru:</span><span id="confNewTotal" class="font-mono font-black text-red-600"></span></div>
                <div id="confNotesRow" class="hidden border-t border-slate-100 pt-2">
                    <div class="text-slate-500 mb-0.5">Alasan Koreksi:</div>
                    <div id="confNotes" class="font-medium text-slate-800 bg-slate-50 p-2 rounded border border-slate-200"></div>
                </div>
            </div>
            <div class="px-4 py-3 bg-slate-50 border-t border-slate-200 flex gap-2">
                <button type="button" onclick="closeConfirmModal()" id="confCancelBtn"
                    class="flex-1 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-700 text-xs font-bold">
                    Batal
                </button>
                <button type="button" onclick="submitConfirmedDefect()" id="confSaveBtn"
                    class="flex-1 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                    Simpan
                </button>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/zxing-browser.min.js') }}"></script>
    <script src="{{ asset('js/lost-wax-scanner-helper.js') }}"></script>
    <script>
        const MOBILE_DEFECT_CTX = {
            lookupBaseUrl: @json($lookupKtrBaseUrl),
            submitUrlTemplate: @json($submitUrlTemplate),
            csrfToken: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        };

        let currentKtrData = null;
        let selectedCheckpoint = null;
        let currentIdempotencyKey = null;
        let cameraActive = false;
        let mediaStream = null;
        let zxingControls = null;
        let scanLoopActive = false;

        function generateUuid() {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                return window.crypto.randomUUID();
            }
            return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
                const r = Math.random() * 16 | 0;
                const v = c === 'x' ? r : (r & 0x3 | 0x8);
                return v.toString(16);
            });
        }

        function showCameraStatus(msg, isError = false) {
            const box = document.getElementById('cameraStatusMsg');
            box.textContent = msg;
            box.className = isError
                ? 'text-xs rounded-lg px-3 py-2 border border-red-200 bg-red-50 text-red-800'
                : 'text-xs rounded-lg px-3 py-2 border border-amber-200 bg-amber-50 text-amber-900';
            box.classList.remove('hidden');
        }

        function stopCameraScanner() {
            scanLoopActive = false;
            cameraActive = false;
            if (zxingControls && typeof zxingControls.stop === 'function') {
                try { zxingControls.stop(); } catch (e) {}
                zxingControls = null;
            }
            if (mediaStream) {
                mediaStream.getTracks().forEach(t => t.stop());
                mediaStream = null;
            }
            const video = document.getElementById('qrVideo');
            if (video) video.srcObject = null;
            document.getElementById('cameraContainer').classList.add('hidden');
            document.getElementById('toggleCameraLabel').textContent = 'Buka Kamera';
        }

        async function toggleCameraScanner() {
            if (cameraActive) {
                stopCameraScanner();
                return;
            }

            if (!window.isSecureContext || !navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                showCameraStatus('Kamera tidak tersedia pada konteks browser ini. Gunakan input manual nomor KTR di bawah.', true);
                return;
            }

            try {
                document.getElementById('cameraStatusMsg').classList.add('hidden');
                const video = document.getElementById('qrVideo');
                const helper = window.LostWaxScannerHelper;
                const engineInfo = helper ? await helper.resolveScannerEngine(window.BarcodeDetector) : { engine: 'zxing', formats: [] };

                cameraActive = true;
                scanLoopActive = true;
                document.getElementById('cameraContainer').classList.remove('hidden');
                document.getElementById('toggleCameraLabel').textContent = 'Tutup Kamera';

                if (engineInfo.engine === 'native' && typeof window.BarcodeDetector === 'function') {
                    mediaStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
                    video.srcObject = mediaStream;
                    await video.play();
                    const detector = new window.BarcodeDetector({ formats: engineInfo.formats });
                    const tick = async () => {
                        if (!scanLoopActive) return;
                        try {
                            const codes = await detector.detect(video);
                            if (codes && codes.length > 0 && codes[0].rawValue) {
                                const val = String(codes[0].rawValue).trim();
                                if (val !== '') {
                                    stopCameraScanner();
                                    document.getElementById('manualKtrInput').value = val;
                                    await lookupKtr(val);
                                    return;
                                }
                            }
                        } catch (err) {}
                        if (scanLoopActive) requestAnimationFrame(tick);
                    };
                    requestAnimationFrame(tick);
                } else if (window.ZXingBrowser && window.ZXingBrowser.BrowserMultiFormatReader) {
                    const reader = new window.ZXingBrowser.BrowserMultiFormatReader();
                    zxingControls = await reader.decodeFromConstraints(
                        { video: { facingMode: { ideal: 'environment' } } },
                        video,
                        (result) => {
                            if (result && result.getText) {
                                const val = String(result.getText()).trim();
                                if (val !== '') {
                                    stopCameraScanner();
                                    document.getElementById('manualKtrInput').value = val;
                                    lookupKtr(val);
                                }
                            }
                        }
                    );
                } else {
                    stopCameraScanner();
                    showCameraStatus('Engine scanner tidak tersedia. Gunakan input manual nomor KTR.', true);
                }
            } catch (err) {
                stopCameraScanner();
                showCameraStatus('Gagal mengakses kamera: ' + (err.message || 'Izin ditolak'), true);
            }
        }

        function handleManualLookup(event) {
            event.preventDefault();
            const val = document.getElementById('manualKtrInput').value.trim();
            if (!val) return;
            lookupKtr(val);
        }

        async function lookupKtr(travelerNumber) {
            const errBox = document.getElementById('lookupErrorBox');
            errBox.classList.add('hidden');
            document.getElementById('resultSection').classList.add('hidden');
            document.getElementById('inputSection').classList.add('hidden');
            selectedCheckpoint = null;

            try {
                const res = await axios.get(`${MOBILE_DEFECT_CTX.lookupBaseUrl}/${encodeURIComponent(travelerNumber)}`);
                if (!res.data?.success) {
                    throw new Error(res.data?.message || 'KTR tidak ditemukan.');
                }
                currentKtrData = res.data.data;
                renderKtrDetail(currentKtrData);
            } catch (err) {
                currentKtrData = null;
                document.getElementById('detailSection').classList.add('hidden');
                errBox.textContent = err.response?.data?.message || err.message || 'Gagal memuat data KTR.';
                errBox.classList.remove('hidden');
            }
        }

        async function reloadCurrentKtr() {
            if (currentKtrData?.traveler_number) {
                await lookupKtr(currentKtrData.traveler_number);
            }
        }

        function renderKtrDetail(data) {
            document.getElementById('detailKtrNumber').textContent = data.traveler_number || '-';
            document.getElementById('detailProductionCode').textContent = data.production_code || '-';
            document.getElementById('detailHeatNumber').textContent = data.heat_number || '-';
            document.getElementById('detailItemName').textContent = data.item_name || '-';
            document.getElementById('detailCustomer').textContent = data.customer || '-';
            document.getElementById('detailQtyCor').textContent = `${data.qty_cor ?? 0} PCS`;
            document.getElementById('detailCurrentStage').textContent = data.current_stage_label || '-';

            const list = document.getElementById('checkpointsList');
            list.innerHTML = '';

            (data.checkpoints || []).forEach((cp) => {
                const card = document.createElement('div');
                card.className = 'rounded-xl border p-3 text-xs ' + (cp.can_submit ? 'border-slate-200 bg-white' : 'border-slate-200 bg-slate-50 opacity-80');

                let badgeHtml = `<span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-slate-200 text-slate-700">${cp.status}</span>`;
                if (cp.is_quality_locked) {
                    badgeHtml = `<span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-slate-200 text-slate-600"><i class="fas fa-lock mr-1"></i>TERKUNCI</span>`;
                } else if (cp.status === 'WAITING_DEFECT') {
                    badgeHtml = `<span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">BELUM DICATAT</span>`;
                } else if (cp.status === 'WAITING_QC') {
                    badgeHtml = `<span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-100 text-indigo-800">MENUNGGU QC</span>`;
                } else if (cp.status === 'CONFIRMED') {
                    badgeHtml = `<span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">CONFIRMED</span>`;
                }

                card.innerHTML = `
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <div class="font-bold text-slate-900">${cp.stage_label}</div>
                        ${badgeHtml}
                    </div>
                    <div class="grid grid-cols-3 gap-2 text-center bg-slate-50 rounded-lg p-2 border border-slate-100 mb-2">
                        <div><div class="text-[10px] text-slate-400">Eff. Input</div><div class="font-bold text-slate-800">${cp.effective_input_qty}</div></div>
                        <div><div class="text-[10px] text-slate-400">Defect</div><div class="font-bold text-red-600">${cp.defect_qty}</div></div>
                        <div><div class="text-[10px] text-slate-400">Eff. Good</div><div class="font-bold text-emerald-700">${cp.effective_good_qty}</div></div>
                    </div>
                `;

                if (cp.can_submit) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'w-full py-2 rounded-lg font-bold text-xs text-white ' + (cp.mode === 'INITIAL_RECORD' ? 'bg-amber-500 hover:bg-amber-600' : 'bg-emerald-600 hover:bg-emerald-700');
                    btn.textContent = cp.mode === 'INITIAL_RECORD' ? 'Catat Defect Awal' : 'Tambah / Koreksi Defect (+/-)';
                    btn.onclick = () => selectCheckpoint(cp);
                    card.appendChild(btn);
                }

                list.appendChild(card);
            });

            document.getElementById('detailSection').classList.remove('hidden');
        }

        function selectCheckpoint(cp) {
            selectedCheckpoint = cp;
            currentIdempotencyKey = generateUuid();

            document.getElementById('inputStageLabel').textContent = cp.stage_label;
            document.getElementById('inputEffectiveInput').textContent = cp.effective_input_qty;
            document.getElementById('inputPreviousDefect').textContent = cp.defect_qty;
            document.getElementById('inputCurrentGood').textContent = cp.effective_good_qty;
            document.getElementById('deltaQtyInput').value = '';
            document.getElementById('mobileNotesInput').value = '';

            document.getElementById('deltaHelperText').textContent = cp.mode === 'INITIAL_RECORD'
                ? 'Input awal: masukkan angka >= 0 (0 untuk nihil).'
                : 'Koreksi: masukkan delta + untuk menambah atau - untuk mengurangi defect.';

            document.getElementById('inputSection').classList.remove('hidden');
            document.getElementById('resultSection').classList.add('hidden');
            updateLiveDeltaPreview();
            document.getElementById('inputSection').scrollIntoView({ behavior: 'smooth' });
        }

        function cancelCheckpointSelection() {
            selectedCheckpoint = null;
            document.getElementById('inputSection').classList.add('hidden');
        }

        function stepDelta(step) {
            const input = document.getElementById('deltaQtyInput');
            const current = parseInt(input.value || '0', 10);
            input.value = String((isNaN(current) ? 0 : current) + step);
            updateLiveDeltaPreview();
        }

        function updateLiveDeltaPreview() {
            if (!selectedCheckpoint) return;
            const rawVal = document.getElementById('deltaQtyInput').value;
            const delta = rawVal === '' ? 0 : parseInt(rawVal, 10);
            const prev = selectedCheckpoint.defect_qty;
            const effInput = selectedCheckpoint.effective_input_qty;
            const newTotal = prev + (isNaN(delta) ? 0 : delta);
            const newGood = Math.max(0, effInput - newTotal);

            document.getElementById('previewNewDefect').textContent = `${newTotal} PCS`;
            document.getElementById('previewNewGood').textContent = `${newGood} PCS`;

            const notesTag = document.getElementById('mobileNotesRequiredTag');
            if (delta < 0) {
                notesTag.classList.remove('hidden');
            } else {
                notesTag.classList.add('hidden');
            }

            const warn = document.getElementById('previewValidationWarning');
            const openBtn = document.getElementById('openConfirmBtn');
            let errorMsg = '';

            if (rawVal === '' || isNaN(delta)) {
                errorMsg = 'Masukkan angka bulat perubahan defect.';
            } else if (selectedCheckpoint.mode === 'INITIAL_RECORD' && delta < 0) {
                errorMsg = 'Pencatatan defect awal tidak boleh bernilai negatif.';
            } else if (newTotal < 0) {
                errorMsg = `Total defect baru (${newTotal}) tidak boleh negatif.`;
            } else if (newTotal > effInput) {
                errorMsg = `Total defect baru (${newTotal}) melebihi effective input (${effInput} PCS).`;
            } else if (delta < 0 && document.getElementById('mobileNotesInput').value.trim() === '') {
                errorMsg = 'Alasan koreksi wajib diisi untuk pengurangan defect.';
            }

            if (errorMsg) {
                warn.textContent = errorMsg;
                warn.classList.remove('hidden');
                openBtn.disabled = true;
                openBtn.classList.add('opacity-50', 'cursor-not-allowed');
            } else {
                warn.classList.add('hidden');
                openBtn.disabled = false;
                openBtn.classList.remove('opacity-50', 'cursor-not-allowed');
            }
        }

        function openConfirmModal() {
            if (!currentKtrData || !selectedCheckpoint) return;
            const delta = parseInt(document.getElementById('deltaQtyInput').value, 10);
            const notes = document.getElementById('mobileNotesInput').value.trim();
            const prev = selectedCheckpoint.defect_qty;
            const newTotal = prev + delta;

            document.getElementById('confCode').textContent = currentKtrData.traveler_number + ' (' + currentKtrData.production_code + ')';
            document.getElementById('confItem').textContent = currentKtrData.item_name;
            document.getElementById('confCustomer').textContent = currentKtrData.customer;
            document.getElementById('confHeat').textContent = currentKtrData.heat_number;
            document.getElementById('confStage').textContent = selectedCheckpoint.stage_label;
            document.getElementById('confPrev').textContent = `${prev} PCS`;
            document.getElementById('confDelta').textContent = (delta > 0 ? `+${delta}` : `${delta}`) + ' PCS';
            document.getElementById('confNewTotal').textContent = `${newTotal} PCS`;

            if (notes) {
                document.getElementById('confNotes').textContent = notes;
                document.getElementById('confNotesRow').classList.remove('hidden');
            } else {
                document.getElementById('confNotesRow').classList.add('hidden');
            }

            const modal = document.getElementById('confirmModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeConfirmModal() {
            const modal = document.getElementById('confirmModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        async function submitConfirmedDefect() {
            if (!currentKtrData || !selectedCheckpoint) return;

            const saveBtn = document.getElementById('confSaveBtn');
            saveBtn.disabled = true;
            saveBtn.textContent = 'Menyimpan...';

            const delta = parseInt(document.getElementById('deltaQtyInput').value, 10);
            const notes = document.getElementById('mobileNotesInput').value.trim();
            const url = MOBILE_DEFECT_CTX.submitUrlTemplate.replace('__EXECUTION_ID__', selectedCheckpoint.execution_id);

            try {
                const res = await axios.post(url, {
                    traveler_number: currentKtrData.traveler_number,
                    stage: selectedCheckpoint.stage,
                    adjustment_qty: delta,
                    expected_current_defect_qty: selectedCheckpoint.defect_qty,
                    notes: notes || null,
                    idempotency_key: currentIdempotencyKey,
                }, {
                    headers: { 'X-CSRF-TOKEN': MOBILE_DEFECT_CTX.csrfToken },
                });

                closeConfirmModal();
                renderResultSuccess(res.data);
                await reloadCurrentKtr();
            } catch (err) {
                closeConfirmModal();
                if (err.response?.status === 409) {
                    renderResultConflict(err.response.data?.message || 'Konflik concurrency terdeteksi.');
                } else {
                    renderResultError(err.response?.data?.message || err.message || 'Gagal menyimpan defect.');
                }
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Simpan';
            }
        }

        function renderResultSuccess(payload) {
            const d = payload.data || {};
            const box = document.getElementById('resultSection');
            box.className = 'rounded-xl border border-emerald-300 bg-emerald-50 p-4 space-y-3 text-emerald-900';

            document.getElementById('resultHeader').innerHTML = `<i class="fas fa-check-circle text-emerald-600 text-base"></i><span>${payload.message}</span>`;
            document.getElementById('resultDetails').innerHTML = `
                <div>Total Defect Tersimpan: <strong>${d.new_defect_qty} PCS</strong></div>
                <div>Delta Diterapkan: <strong>${d.delta_qty > 0 ? '+' + d.delta_qty : d.delta_qty} PCS</strong></div>
                <div>Waktu Pencatatan: <strong class="font-mono">${d.defect_entered_at || '-'}</strong></div>
                <div class="pt-1 font-semibold text-emerald-800">Kitir fisik dapat ditandai agar tidak diproses ulang tanpa pemeriksaan baru.</div>
            `;

            const warnBox = document.getElementById('resultWarnings');
            if (Array.isArray(d.downstream_warnings) && d.downstream_warnings.length > 0) {
                warnBox.innerHTML = d.downstream_warnings.map(w => `<div><i class="fas fa-exclamation-triangle mr-1"></i>${w}</div>`).join('');
                warnBox.classList.remove('hidden');
            } else {
                warnBox.classList.add('hidden');
            }

            document.getElementById('resultActions').innerHTML = `
                <button type="button" onclick="resetForNextScan()" class="flex-1 py-2.5 rounded-xl bg-emerald-700 text-white text-xs font-bold">
                    Scan KTR Berikutnya
                </button>
            `;
            document.getElementById('inputSection').classList.add('hidden');
            box.classList.remove('hidden');
        }

        function renderResultConflict(msg) {
            const box = document.getElementById('resultSection');
            box.className = 'rounded-xl border border-amber-300 bg-amber-50 p-4 space-y-3 text-amber-900';
            document.getElementById('resultHeader').innerHTML = `<i class="fas fa-exclamation-triangle text-amber-600 text-base"></i><span>Konflik Data (HTTP 409)</span>`;
            document.getElementById('resultDetails').textContent = msg;
            document.getElementById('resultWarnings').classList.add('hidden');
            document.getElementById('resultActions').innerHTML = `
                <button type="button" onclick="reloadCurrentKtr()" class="flex-1 py-2.5 rounded-xl bg-amber-600 text-white text-xs font-bold">
                    Muat Ulang Data KTR
                </button>
            `;
            box.classList.remove('hidden');
        }

        function renderResultError(msg) {
            const box = document.getElementById('resultSection');
            box.className = 'rounded-xl border border-red-300 bg-red-50 p-4 space-y-3 text-red-900';
            document.getElementById('resultHeader').innerHTML = `<i class="fas fa-times-circle text-red-600 text-base"></i><span>Gagal Menyimpan</span>`;
            document.getElementById('resultDetails').textContent = msg;
            document.getElementById('resultWarnings').classList.add('hidden');
            document.getElementById('resultActions').innerHTML = '';
            box.classList.remove('hidden');
        }

        function resetForNextScan() {
            currentKtrData = null;
            selectedCheckpoint = null;
            document.getElementById('manualKtrInput').value = '';
            document.getElementById('detailSection').classList.add('hidden');
            document.getElementById('inputSection').classList.add('hidden');
            document.getElementById('resultSection').classList.add('hidden');
            document.getElementById('manualKtrInput').focus();
        }
    </script>
@endsection
