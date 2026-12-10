@extends('layouts.app')

@section('title', 'Lost Wax — Scan Mobile Hasil Cor')

@section('top_bar')
<div class="flex items-center justify-between w-full min-w-0 gap-2">
    <div class="flex flex-col min-w-0">
        <div class="flex items-center gap-1.5 text-[11px] text-slate-400 font-medium">
            <span class="inline-flex items-center text-amber-600 font-bold">
                <i class="fas fa-mobile-alt mr-1 text-[10px]"></i>Mode Mobile
            </span>
            <span class="text-slate-300">•</span>
            <span class="text-slate-500 font-medium truncate">Scan Hasil Cor</span>
        </div>
        <h1 class="text-base font-bold text-slate-900 leading-tight tracking-tight truncate">
            Input Hasil Cor (Mobile)
        </h1>
    </div>
    <div class="flex items-center gap-1.5 shrink-0">
        <a href="{{ route('lost-wax.casting-results.create') }}"
           class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 transition shadow-xs">
            <i class="fas fa-desktop mr-1 text-slate-500"></i> <span class="hidden sm:inline">Mode Desktop</span>
        </a>
        <a href="{{ route('lost-wax.casting-results.index') }}"
           class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-900 text-white transition shadow-xs">
            <i class="fas fa-list mr-1 text-amber-400"></i> <span class="hidden sm:inline">Riwayat</span>
        </a>
    </div>
</div>
@endsection

@section('content')
<div class="max-w-xl mx-auto px-2 py-3 space-y-4 pb-28">

    {{-- Step 1: Informasi Penuangan (Heat) --}}
    <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center text-xs">
                    <i class="fas fa-fire"></i>
                </span>
                1. Informasi Penuangan (Heat)
            </h2>
            <span class="text-[10px] font-semibold text-rose-600">* Wajib diisi</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label for="mobile_heat_number" class="block text-xs font-bold text-slate-700 mb-1">
                    Heat Number <span class="text-rose-500">*</span>
                </label>
                <input type="text"
                       id="mobile_heat_number"
                       name="heat_number"
                       autocomplete="off"
                       autocapitalize="characters"
                       placeholder="Contoh: A409122601"
                       class="w-full bg-white border-2 border-slate-300 rounded-xl px-3.5 py-3 text-base text-slate-900 font-mono font-bold tracking-wide uppercase placeholder-slate-400 focus:outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20">
            </div>

            <div>
                <label for="mobile_cast_date" class="block text-xs font-bold text-slate-700 mb-1">
                    Tanggal Cor <span class="text-rose-500">*</span>
                </label>
                <input type="date"
                       id="mobile_cast_date"
                       name="cast_date"
                       value="{{ $defaultDate }}"
                       class="w-full bg-white border-2 border-slate-300 rounded-xl px-3.5 py-3 text-sm text-slate-900 font-semibold focus:outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20">
            </div>
        </div>

        {{-- Optional fields collapsible for clean mobile layout --}}
        <details class="group border border-slate-200 rounded-xl bg-slate-50/70">
            <summary class="px-3.5 py-2.5 text-xs font-semibold text-slate-700 cursor-pointer flex items-center justify-between select-none">
                <span><i class="fas fa-sliders-h mr-1.5 text-slate-400"></i> Detail Tambahan (Tungku, Shift, Operator, Catatan)</span>
                <i class="fas fa-chevron-down text-[10px] text-slate-400 group-open:rotate-180 transition-transform"></i>
            </summary>
            <div class="p-3.5 pt-1 grid grid-cols-1 sm:grid-cols-2 gap-3 border-t border-slate-200/80">
                <div>
                    <label for="mobile_furnace" class="block text-[11px] font-semibold text-slate-600 mb-1">Tungku</label>
                    <input type="text" id="mobile_furnace" name="furnace" placeholder="Contoh: 1 / A"
                           class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800">
                </div>
                <div>
                    <label for="mobile_shift" class="block text-[11px] font-semibold text-slate-600 mb-1">Shift</label>
                    <select id="mobile_shift" name="shift" class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800">
                        <option value="1" selected>Shift 1</option>
                        <option value="2">Shift 2</option>
                        <option value="3">Shift 3</option>
                    </select>
                </div>
                <div>
                    <label for="mobile_operator_name" class="block text-[11px] font-semibold text-slate-600 mb-1">Operator Penuangan</label>
                    <input type="text" id="mobile_operator_name" name="operator_name" placeholder="Nama Operator"
                           class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800">
                </div>
                <div>
                    <label for="mobile_notes" class="block text-[11px] font-semibold text-slate-600 mb-1">Catatan</label>
                    <input type="text" id="mobile_notes" name="notes" placeholder="Catatan opsional"
                           class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800">
                </div>
            </div>
        </details>
    </div>

    {{-- Step 2: Scan Barcode Pohon --}}
    <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm space-y-3">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs">
                    <i class="fas fa-qrcode"></i>
                </span>
                2. Scan Barcode Pohon
            </h2>
            <span id="scannerEngineBadge" class="hidden text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-600"></span>
        </div>

        {{-- Camera Controls --}}
        <div class="flex gap-2">
            <button type="button" id="btnStartCamera"
                    class="flex-1 py-3.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white font-bold text-sm shadow-sm flex items-center justify-center gap-2 transition">
                <i class="fas fa-camera text-base"></i> Buka Kamera Scan
            </button>
            <button type="button" id="btnStopCamera"
                    class="hidden flex-1 py-3.5 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm shadow-sm flex items-center justify-center gap-2 transition">
                <i class="fas fa-stop-circle text-base"></i> Tutup Kamera
            </button>
        </div>

        {{-- Live Camera Preview --}}
        <div id="cameraContainer" class="hidden relative rounded-xl overflow-hidden bg-slate-950 border-2 border-emerald-500">
            <video id="cameraVideo" class="w-full max-h-64 object-cover" autoplay playsinline muted></video>
            <div class="absolute inset-0 pointer-events-none flex items-center justify-center">
                <div class="w-56 h-36 border-2 border-emerald-400/80 rounded-xl shadow-[0_0_0_9999px_rgba(0,0,0,0.35)]"></div>
            </div>
            <div class="bg-slate-900/90 text-white text-[11px] px-3 py-1.5 flex items-center justify-between">
                <span id="cameraStatusText"><i class="fas fa-circle-notch fa-spin mr-1 text-emerald-400"></i> Arahkan kamera ke QR / Barcode...</span>
            </div>
        </div>

        {{-- Secure context / capability notice when camera unavailable --}}
        <div id="cameraHttpsNotice" class="hidden bg-amber-50 border border-amber-200 text-amber-900 rounded-xl px-3.5 py-2.5 text-xs leading-relaxed">
            <div class="font-bold flex items-center gap-1.5 mb-0.5">
                <i class="fas fa-exclamation-circle text-amber-600"></i>
                <span id="cameraUnavailableTitle">Kamera Tidak Tersedia</span>
            </div>
            <p id="cameraUnavailableDesc" class="text-[11px] text-amber-800">
                Browser tidak mengizinkan akses kamera pada konteks saat ini. Gunakan input manual atau scanner Bluetooth di bawah ini.
            </p>
        </div>

        {{-- Manual / Bluetooth Scanner Fallback (Always Available) --}}
        <div class="pt-1">
            <label for="manualBarcodeInput" class="block text-[11px] font-semibold text-slate-600 mb-1">
                Input Manual / Scanner Gun Barcode
            </label>
            <div class="flex gap-2">
                <input type="text"
                       id="manualBarcodeInput"
                       autocomplete="off"
                       placeholder="Ketik / scan barcode pohon..."
                       class="flex-1 bg-slate-50 border-2 border-slate-300 rounded-xl px-3.5 py-3 text-sm font-mono font-bold text-slate-900 focus:bg-white focus:outline-none focus:border-amber-500">
                <button type="button" id="btnLookupManual"
                        class="px-4 py-3 rounded-xl bg-amber-500 hover:bg-amber-600 active:bg-amber-700 text-white font-bold text-sm shadow-xs shrink-0 transition">
                    <i class="fas fa-search mr-1"></i> Cek
                </button>
            </div>
        </div>

        <div id="lookupFeedback" class="hidden rounded-xl px-3.5 py-2.5 text-xs font-medium"></div>
    </div>

    {{-- Step 4: Keranjang Pohon Terkonfirmasi --}}
    <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm space-y-3">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center text-xs">
                    <i class="fas fa-shopping-basket"></i>
                </span>
                3. Keranjang Pohon
            </h2>
            <button type="button" id="btnCancelSession"
                    class="hidden text-[11px] font-semibold text-rose-600 hover:text-rose-800 px-2 py-1 rounded-lg hover:bg-rose-50 transition">
                <i class="fas fa-trash-alt mr-1"></i> Kosongkan Sesi
            </button>
        </div>

        {{-- KPI Counters --}}
        <div class="grid grid-cols-2 gap-2.5">
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-center">
                <div class="text-[11px] font-semibold text-slate-500 uppercase">Total Pohon</div>
                <div id="basketTotalTrees" class="text-2xl font-extrabold text-slate-900 font-mono">0</div>
            </div>
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-center">
                <div class="text-[11px] font-semibold text-amber-700 uppercase">Total PCS</div>
                <div id="basketTotalPcs" class="text-2xl font-extrabold text-amber-700 font-mono">0</div>
            </div>
        </div>

        {{-- Grouped Summary by Production Code (Kitir grouping concept) --}}
        <div id="basketGroupSummaryContainer" class="hidden space-y-1.5">
            <div class="text-[11px] font-bold text-slate-600 uppercase tracking-wide">Ringkasan per Kode Produksi:</div>
            <div id="basketGroupSummaryList" class="space-y-1.5"></div>
        </div>

        {{-- Individual Confirmed Trees --}}
        <div id="basketEmptyState" class="py-6 text-center text-slate-400 text-xs border border-dashed border-slate-200 rounded-xl">
            <i class="fas fa-box-open text-2xl mb-1.5 text-slate-300 block"></i>
            Belum ada pohon di keranjang. Scan barcode untuk memulai.
        </div>
        <div id="basketItemsList" class="space-y-2.5"></div>
    </div>

</div>

{{-- Sticky Bottom Save Bar --}}
<div class="fixed bottom-0 left-0 right-0 z-30 bg-white/95 backdrop-blur border-t border-slate-200 px-3 py-3 shadow-lg">
    <div class="max-w-xl mx-auto flex items-center gap-2.5">
        <div class="min-w-0 flex-1">
            <div class="text-[11px] font-semibold text-slate-500 truncate">Heat: <span id="stickyHeatLabel" class="font-mono font-bold text-slate-900">-</span></div>
            <div class="text-xs font-bold text-slate-900"><span id="stickyCountLabel">0</span> Pohon • <span id="stickyPcsLabel" class="text-amber-600">0</span> PCS</div>
        </div>
        <button type="button" id="btnOpenFinalConfirm" disabled
                class="px-5 py-3.5 rounded-xl bg-amber-500 hover:bg-amber-600 disabled:bg-slate-300 disabled:text-slate-500 text-white font-bold text-sm shadow-sm transition shrink-0">
            <i class="fas fa-check-double mr-1.5"></i> Review & Simpan
        </button>
    </div>
</div>

{{-- Modal 1: Mandatory Scan Confirmation (Before Adding to Basket) --}}
<div id="scanConfirmModal" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white w-full sm:max-w-md rounded-t-2xl sm:rounded-2xl shadow-2xl overflow-hidden animate-fade-in">
        <div class="px-4 py-3.5 bg-amber-500 text-white flex items-center justify-between">
            <div class="font-bold text-sm flex items-center gap-2">
                <i class="fas fa-clipboard-check"></i> Konfirmasi Scan Pohon
            </div>
            <span class="text-[11px] font-mono bg-white/20 px-2 py-0.5 rounded" id="confirmModalBarcodeBadge">-</span>
        </div>
        <div class="p-4 space-y-3 text-sm">
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-2">
                <div class="flex justify-between gap-2">
                    <span class="text-xs text-slate-500">Barcode</span>
                    <span class="font-mono font-bold text-slate-900 text-xs" id="confirmBarcode">-</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-xs text-slate-500">Kode Produksi</span>
                    <span class="font-mono font-bold text-blue-700 text-xs" id="confirmProdCode">-</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-xs text-slate-500">Item</span>
                    <span class="font-semibold text-slate-900 text-xs text-right" id="confirmItemName">-</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-xs text-slate-500">Customer</span>
                    <span class="font-medium text-slate-800 text-xs text-right" id="confirmCustomer">-</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-xs text-slate-500">AISI / Size</span>
                    <span class="font-medium text-slate-800 text-xs" id="confirmSpec">-</span>
                </div>
                <div class="pt-2 border-t border-slate-200 flex justify-between items-center">
                    <span class="text-xs font-bold text-slate-700">Qty Siap Cor</span>
                    <span class="text-lg font-extrabold text-emerald-700 font-mono" id="confirmUsableQty">0 PCS</span>
                </div>
            </div>

            <div id="confirmMultiAllocBox" class="hidden bg-indigo-50 border border-indigo-200 rounded-xl p-3 text-xs space-y-1">
                <div class="font-bold text-indigo-800"><i class="fas fa-layer-group mr-1"></i> Multi-Alokasi</div>
                <div id="confirmMultiAllocList" class="text-indigo-700 space-y-0.5"></div>
            </div>

            <p class="text-[11px] text-slate-500 text-center">
                Pastikan data di atas sesuai dengan fisik Traveler Card sebelum dimasukkan ke keranjang.
            </p>
        </div>
        <div class="p-4 pt-0 grid grid-cols-2 gap-2.5">
            <button type="button" id="btnCancelScanAdd"
                    class="py-3.5 rounded-xl border-2 border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold text-sm transition">
                BATAL
            </button>
            <button type="button" id="btnConfirmScanAdd"
                    class="py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm shadow-sm transition">
                <i class="fas fa-plus-circle mr-1"></i> KONFIRMASI TAMBAH
            </button>
        </div>
    </div>
</div>

{{-- Modal 2: Final Save Confirmation --}}
<div id="finalConfirmModal" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white w-full sm:max-w-md max-h-[90vh] flex flex-col rounded-t-2xl sm:rounded-2xl shadow-2xl overflow-hidden">
        <div class="px-4 py-3.5 bg-slate-900 text-white flex items-center justify-between shrink-0">
            <div class="font-bold text-sm flex items-center gap-2">
                <i class="fas fa-save text-amber-400"></i> Konfirmasi Simpan Hasil Cor
            </div>
        </div>
        <div class="p-4 space-y-3 overflow-y-auto text-xs">
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 space-y-1.5">
                <div class="flex justify-between"><span class="text-slate-600">Heat Number:</span><strong class="font-mono text-slate-900 text-sm" id="finalHeat">-</strong></div>
                <div class="flex justify-between"><span class="text-slate-600">Tanggal Cor:</span><strong class="text-slate-900" id="finalCastDate">-</strong></div>
                <div class="flex justify-between"><span class="text-slate-600">Total Pohon:</span><strong class="font-mono text-slate-900" id="finalTotalTrees">0</strong></div>
                <div class="flex justify-between"><span class="text-slate-600">Total PCS:</span><strong class="font-mono text-amber-700 text-sm" id="finalTotalPcs">0 PCS</strong></div>
            </div>

            <div>
                <div class="font-bold text-slate-700 mb-1">Ringkasan per Kode Produksi:</div>
                <div id="finalGroupList" class="space-y-1"></div>
            </div>

            <div>
                <div class="font-bold text-slate-700 mb-1">Daftar Barcode:</div>
                <div id="finalBarcodeList" class="max-h-36 overflow-y-auto bg-slate-50 border border-slate-200 rounded-lg p-2 space-y-1 font-mono text-[11px]"></div>
            </div>

            <div id="finalSubmitError" class="hidden bg-rose-50 border border-rose-200 text-rose-800 rounded-xl p-3 font-medium"></div>
        </div>
        <div class="p-4 border-t border-slate-200 bg-slate-50 grid grid-cols-2 gap-2.5 shrink-0">
            <button type="button" id="btnBackFinalModal"
                    class="py-3.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-bold text-sm transition">
                Kembali
            </button>
            <button type="button" id="btnSubmitFinal"
                    class="py-3.5 rounded-xl bg-amber-500 hover:bg-amber-600 disabled:bg-slate-400 text-white font-bold text-sm shadow-sm transition">
                <i class="fas fa-check mr-1"></i> KONFIRMASI SIMPAN
            </button>
        </div>
    </div>
</div>

<script src="{{ asset('js/zxing-browser.min.js') }}"></script>
<script src="{{ asset('js/lost-wax-scanner-helper.js') }}"></script>
<script>
(function () {
    const LOOKUP_URL = @json(route('lost-wax.casting-results.lookup-tree'));
    const STORE_URL = @json(route('lost-wax.casting-results.store'));
    const INDEX_URL = @json(route('lost-wax.casting-results.index'));
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // State
    let basket = []; // Array of server-returned tree objects
    let pendingCandidate = null;
    let currentIdempotencyKey = null;
    let isSubmitting = false;
    let isLookingUp = false;

    // Camera state
    let cameraStream = null;
    let cameraControls = null;
    let scanAnimationId = null;
    let isCameraActive = false;
    let isDecodingLocked = false;

    // Elements
    const heatInput = document.getElementById('mobile_heat_number');
    const castDateInput = document.getElementById('mobile_cast_date');
    const furnaceInput = document.getElementById('mobile_furnace');
    const shiftInput = document.getElementById('mobile_shift');
    const operatorInput = document.getElementById('mobile_operator_name');
    const notesInput = document.getElementById('mobile_notes');

    const btnStartCamera = document.getElementById('btnStartCamera');
    const btnStopCamera = document.getElementById('btnStopCamera');
    const cameraContainer = document.getElementById('cameraContainer');
    const cameraVideo = document.getElementById('cameraVideo');
    const cameraHttpsNotice = document.getElementById('cameraHttpsNotice');
    const scannerEngineBadge = document.getElementById('scannerEngineBadge');

    const manualBarcodeInput = document.getElementById('manualBarcodeInput');
    const btnLookupManual = document.getElementById('btnLookupManual');
    const lookupFeedback = document.getElementById('lookupFeedback');

    const basketTotalTrees = document.getElementById('basketTotalTrees');
    const basketTotalPcs = document.getElementById('basketTotalPcs');
    const basketGroupSummaryContainer = document.getElementById('basketGroupSummaryContainer');
    const basketGroupSummaryList = document.getElementById('basketGroupSummaryList');
    const basketEmptyState = document.getElementById('basketEmptyState');
    const basketItemsList = document.getElementById('basketItemsList');
    const btnCancelSession = document.getElementById('btnCancelSession');

    const stickyHeatLabel = document.getElementById('stickyHeatLabel');
    const stickyCountLabel = document.getElementById('stickyCountLabel');
    const stickyPcsLabel = document.getElementById('stickyPcsLabel');
    const btnOpenFinalConfirm = document.getElementById('btnOpenFinalConfirm');

    // Modals
    const scanConfirmModal = document.getElementById('scanConfirmModal');
    const finalConfirmModal = document.getElementById('finalConfirmModal');
    const finalSubmitError = document.getElementById('finalSubmitError');
    const btnSubmitFinal = document.getElementById('btnSubmitFinal');

    function generateUuidV4() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
            const r = (Math.random() * 16) | 0;
            const v = c === 'x' ? r : (r & 0x3) | 0x8;
            return v.toString(16);
        });
    }

    function invalidateIdempotencyKey() {
        currentIdempotencyKey = null;
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showFeedback(type, msg) {
        lookupFeedback.classList.remove('hidden', 'bg-rose-50', 'text-rose-800', 'border-rose-200', 'bg-emerald-50', 'text-emerald-800', 'border-emerald-200', 'bg-amber-50', 'text-amber-800', 'border-amber-200');
        lookupFeedback.classList.add('border');
        if (type === 'error') {
            lookupFeedback.classList.add('bg-rose-50', 'text-rose-800', 'border-rose-200');
        } else if (type === 'warning') {
            lookupFeedback.classList.add('bg-amber-50', 'text-amber-800', 'border-amber-200');
        } else {
            lookupFeedback.classList.add('bg-emerald-50', 'text-emerald-800', 'border-emerald-200');
        }
        lookupFeedback.textContent = msg;
    }

    function hideFeedback() {
        lookupFeedback.classList.add('hidden');
    }

    function groupBasketByProductionCode() {
        const groups = {};
        basket.forEach((item) => {
            const code = (item.production_code || '-').trim();
            if (!groups[code]) {
                groups[code] = { production_code: code, tree_count: 0, total_pcs: 0 };
            }
            groups[code].tree_count += 1;
            groups[code].total_pcs += Number(item.usable_quantity || 0);
        });
        return Object.values(groups);
    }

    function renderBasket() {
        const totalTrees = basket.length;
        const totalPcs = basket.reduce((sum, item) => sum + Number(item.usable_quantity || 0), 0);
        const normalizedHeat = (heatInput.value || '').trim().toUpperCase();

        basketTotalTrees.textContent = String(totalTrees);
        basketTotalPcs.textContent = String(totalPcs);
        stickyHeatLabel.textContent = normalizedHeat || '-';
        stickyCountLabel.textContent = String(totalTrees);
        stickyPcsLabel.textContent = String(totalPcs);

        btnOpenFinalConfirm.disabled = totalTrees === 0 || isSubmitting;
        btnCancelSession.classList.toggle('hidden', totalTrees === 0);

        if (totalTrees === 0) {
            basketEmptyState.classList.remove('hidden');
            basketGroupSummaryContainer.classList.add('hidden');
            basketItemsList.innerHTML = '';
            return;
        }

        basketEmptyState.classList.add('hidden');
        basketGroupSummaryContainer.classList.remove('hidden');

        const groups = groupBasketByProductionCode();
        basketGroupSummaryList.innerHTML = groups.map((g) => `
            <div class="flex items-center justify-between bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs">
                <div>
                    <span class="font-mono font-bold text-blue-700">${escapeHtml(g.production_code)}</span>
                    <span class="text-slate-500 ml-1.5">(${g.tree_count} pohon)</span>
                </div>
                <span class="font-mono font-bold text-slate-900">${g.total_pcs} PCS</span>
            </div>
        `).join('');

        basketItemsList.innerHTML = basket.map((item, idx) => `
            <div class="border border-slate-200 rounded-xl p-3 bg-white shadow-2xs flex items-start justify-between gap-2">
                <div class="min-w-0 space-y-0.5">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-mono font-bold text-xs text-slate-900">${escapeHtml(item.barcode)}</span>
                        <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded bg-blue-50 text-blue-700">${escapeHtml(item.production_code)}</span>
                    </div>
                    <div class="text-xs font-semibold text-slate-800 truncate">${escapeHtml(item.item_name)}</div>
                    <div class="text-[11px] text-slate-500">${escapeHtml(item.customer)} • <strong class="text-emerald-700 font-mono">${item.usable_quantity} PCS</strong></div>
                </div>
                <button type="button" data-remove-idx="${idx}"
                        class="btn-remove-basket shrink-0 px-2.5 py-2 rounded-lg text-xs font-bold text-rose-600 hover:bg-rose-50 border border-rose-200 transition">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        `).join('');

        basketItemsList.querySelectorAll('.btn-remove-basket').forEach((btn) => {
            btn.addEventListener('click', function () {
                const index = Number(this.getAttribute('data-remove-idx'));
                if (!Number.isNaN(index) && index >= 0 && index < basket.length) {
                    basket.splice(index, 1);
                    invalidateIdempotencyKey();
                    renderBasket();
                }
            });
        });
    }

    // Lookup barcode via existing read-only endpoint
    async function lookupBarcode(rawBarcode) {
        const barcode = (rawBarcode || '').trim();
        if (!barcode) {
            showFeedback('warning', 'Masukkan atau scan barcode pohon terlebih dahulu.');
            return;
        }

        if (isLookingUp) return;

        // Prevent duplicate barcode already in basket
        const alreadyInBasket = basket.find((b) => b.barcode === barcode || b.human_barcode === barcode);
        if (alreadyInBasket) {
            showFeedback('warning', `Barcode [${barcode}] sudah ada di keranjang.`);
            return;
        }

        isLookingUp = true;
        hideFeedback();
        btnLookupManual.disabled = true;

        try {
            const url = `${LOOKUP_URL}?barcode=${encodeURIComponent(barcode)}`;
            const resp = await fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await resp.json();

            if (!resp.ok || !json.success) {
                showFeedback('error', json.message || `Gagal memeriksa barcode (${resp.status}).`);
                return;
            }

            const tree = json.data;
            if (basket.some((b) => Number(b.tree_id) === Number(tree.tree_id))) {
                showFeedback('warning', `Pohon [${tree.barcode}] sudah ada di keranjang.`);
                return;
            }

            // Show mandatory confirmation modal (never auto-add)
            openScanConfirmModal(tree);
        } catch (err) {
            showFeedback('error', 'Gagal terhubung ke server saat memeriksa barcode. Periksa koneksi jaringan.');
        } finally {
            isLookingUp = false;
            btnLookupManual.disabled = false;
        }
    }

    function openScanConfirmModal(tree) {
        pendingCandidate = tree;
        document.getElementById('confirmModalBarcodeBadge').textContent = tree.barcode || '-';
        document.getElementById('confirmBarcode').textContent = tree.barcode || '-';
        document.getElementById('confirmProdCode').textContent = tree.production_code || '-';
        document.getElementById('confirmItemName').textContent = tree.item_name || '-';
        document.getElementById('confirmCustomer').textContent = tree.customer || '-';
        const specParts = [tree.aisi, tree.size].filter((v) => v && v !== '-');
        document.getElementById('confirmSpec').textContent = specParts.length ? specParts.join(' / ') : '-';
        document.getElementById('confirmUsableQty').textContent = `${tree.usable_quantity} PCS`;

        const multiBox = document.getElementById('confirmMultiAllocBox');
        const multiList = document.getElementById('confirmMultiAllocList');
        if (tree.is_multi_allocated && Array.isArray(tree.allocations) && tree.allocations.length > 0) {
            multiBox.classList.remove('hidden');
            multiList.innerHTML = tree.allocations.map((a) => `<div>• ${escapeHtml(a.production_code || a.code || '-')}: ${escapeHtml(a.quantity || a.qty || 0)} PCS</div>`).join('');
        } else {
            multiBox.classList.add('hidden');
            multiList.innerHTML = '';
        }

        scanConfirmModal.classList.remove('hidden');
    }

    function closeScanConfirmModal() {
        pendingCandidate = null;
        scanConfirmModal.classList.add('hidden');
        isDecodingLocked = false;
    }

    document.getElementById('btnCancelScanAdd').addEventListener('click', () => {
        closeScanConfirmModal();
    });

    document.getElementById('btnConfirmScanAdd').addEventListener('click', () => {
        if (!pendingCandidate) return;
        const exists = basket.some((b) => Number(b.tree_id) === Number(pendingCandidate.tree_id));
        if (!exists) {
            basket.push(pendingCandidate);
            invalidateIdempotencyKey();
            renderBasket();
            showFeedback('success', `Pohon [${pendingCandidate.barcode}] ditambahkan ke keranjang.`);
        }
        manualBarcodeInput.value = '';
        closeScanConfirmModal();
    });

    // Camera capability check: rely on browser secure-context & mediaDevices APIs rather than location.protocol
    function canUseCamera() {
        return window.isSecureContext === true
            && Boolean(navigator.mediaDevices)
            && typeof navigator.mediaDevices.getUserMedia === 'function';
    }

    // Camera Scanner (Dual Engine: Native BarcodeDetector + ZXing Fallback)
    async function startCamera() {
        if (!canUseCamera()) {
            const titleEl = document.getElementById('cameraUnavailableTitle');
            const descEl = document.getElementById('cameraUnavailableDesc');
            if (window.isSecureContext !== true) {
                if (titleEl) titleEl.textContent = 'Konteks Browser Tidak Aman untuk Kamera';
                if (descEl) descEl.textContent = 'Browser tidak mengizinkan akses kamera pada konteks saat ini (isSecureContext = false). Gunakan HTTPS atau input manual / scanner Bluetooth di bawah ini.';
            } else {
                if (titleEl) titleEl.textContent = 'Kamera Tidak Didukung oleh Browser';
                if (descEl) descEl.textContent = 'Perangkat atau browser ini tidak menyediakan API kamera (getUserMedia). Gunakan input manual atau scanner Bluetooth di bawah ini.';
            }
            cameraHttpsNotice.classList.remove('hidden');
            showFeedback('warning', 'Kamera tidak tersedia pada konteks browser saat ini. Gunakan input manual.');
            return;
        }

        try {
            cameraStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false,
            });

            cameraVideo.srcObject = cameraStream;
            await cameraVideo.play();

            isCameraActive = true;
            isDecodingLocked = false;
            cameraContainer.classList.remove('hidden');
            btnStartCamera.classList.add('hidden');
            btnStopCamera.classList.remove('hidden');
            cameraHttpsNotice.classList.add('hidden');

            const engineChoice = await window.LostWaxScannerHelper.resolveScannerEngine(window.BarcodeDetector);
            if (engineChoice.engine === 'native') {
                scannerEngineBadge.textContent = 'NATIVE (QR+1D)';
                scannerEngineBadge.classList.remove('hidden');
                const detector = new BarcodeDetector({ formats: engineChoice.formats });
                detectNativeLoop(detector);
            } else if (typeof ZXingBrowser !== 'undefined') {
                scannerEngineBadge.textContent = engineChoice.reason === 'NATIVE_QR_UNSUPPORTED' ? 'ZXING (QR Fallback)' : 'ZXING (QR+1D)';
                scannerEngineBadge.classList.remove('hidden');
                if (engineChoice.reason === 'NATIVE_QR_UNSUPPORTED') {
                    console.info('Native BarcodeDetector does not support qr_code; switching to ZXing fallback.');
                }
                await startZxingLoop();
            } else {
                stopCamera();
                showFeedback('warning', 'Engine scanner kamera tidak tersedia. Gunakan input manual.');
            }
        } catch (err) {
            console.error('Camera / scanner start error:', err);
            stopCamera();
            let msg = 'Gagal mengakses kamera.';
            if (err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError')) {
                msg = 'Izin kamera ditolak. Izinkan akses kamera atau gunakan input manual.';
            } else if (err && (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError')) {
                msg = 'Kamera belakang tidak ditemukan pada perangkat ini.';
            } else if (err && err.message) {
                msg = err.message;
            }
            showFeedback('error', msg);
        }
    }

    let nativeFrameErrorCount = 0;

    async function detectNativeLoop(detector) {
        if (!isCameraActive || isDecodingLocked) return;
        try {
            if (cameraVideo.readyState === cameraVideo.HAVE_ENOUGH_DATA) {
                const barcodes = await detector.detect(cameraVideo);
                nativeFrameErrorCount = 0;
                if (barcodes && barcodes.length > 0) {
                    const match = barcodes.find((b) => b.format === 'qr_code') || barcodes[0];
                    const val = (match.rawValue || '').trim();
                    if (val) {
                        onBarcodeDetected(val);
                        return;
                    }
                    console.warn('QR/barcode detected with empty payload.');
                    showFeedback('warning', 'Kode terdeteksi tetapi payload kosong. Coba arahkan ulang kamera.');
                }
            }
        } catch (e) {
            nativeFrameErrorCount++;
            if (nativeFrameErrorCount === 1 || nativeFrameErrorCount % 30 === 0) {
                console.warn('Native BarcodeDetector frame error:', e);
            }
            if (nativeFrameErrorCount === 30) {
                showFeedback('warning', 'Decoder kamera mengalami gangguan saat membaca frame. Gunakan input manual jika berlanjut.');
            }
        }

        if (isCameraActive && !isDecodingLocked) {
            scanAnimationId = requestAnimationFrame(() => detectNativeLoop(detector));
        }
    }

    async function startZxingLoop() {
        try {
            const codeReader = window.LostWaxScannerHelper.createZxingReader(window.ZXingBrowser, {
                delayBetweenScanAttempts: 100,
                delayBetweenScanSuccess: 500,
            });

            cameraControls = await codeReader.decodeFromVideoElement(cameraVideo, (result, error) => {
                if (result && isCameraActive && !isDecodingLocked) {
                    const val = (result.getText() || '').trim();
                    if (val) {
                        onBarcodeDetected(val);
                    } else {
                        console.warn('ZXing decoded empty QR/barcode payload.');
                        showFeedback('warning', 'Kode terdeteksi tetapi payload kosong. Coba arahkan ulang kamera.');
                    }
                } else if (error && error.name !== 'NotFoundException' && error.constructor?.kind !== 'NotFoundException') {
                    console.warn('ZXing decode frame warning:', error);
                }
            });
        } catch (err) {
            console.error('ZXing initialization failed:', err);
            throw new Error('ZXing gagal diinisialisasi. Gunakan input manual atau refresh halaman.');
        }
    }

    function onBarcodeDetected(barcodeText) {
        if (isDecodingLocked) return;
        isDecodingLocked = true;
        stopCamera();
        manualBarcodeInput.value = barcodeText;
        lookupBarcode(barcodeText);
    }

    function stopCamera() {
        isCameraActive = false;
        if (scanAnimationId) {
            cancelAnimationFrame(scanAnimationId);
            scanAnimationId = null;
        }
        if (cameraControls) {
            try { cameraControls.stop(); } catch (e) {}
            cameraControls = null;
        }
        if (cameraStream) {
            try {
                cameraStream.getTracks().forEach((t) => t.stop());
            } catch (e) {}
            cameraStream = null;
        }
        cameraVideo.srcObject = null;
        cameraContainer.classList.add('hidden');
        btnStartCamera.classList.remove('hidden');
        btnStopCamera.classList.add('hidden');
    }

    btnStartCamera.addEventListener('click', startCamera);
    btnStopCamera.addEventListener('click', stopCamera);
    window.addEventListener('pagehide', stopCamera);
    window.addEventListener('beforeunload', stopCamera);

    btnLookupManual.addEventListener('click', () => lookupBarcode(manualBarcodeInput.value));
    manualBarcodeInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            lookupBarcode(manualBarcodeInput.value);
        }
    });

    heatInput.addEventListener('input', () => {
        heatInput.value = heatInput.value.toUpperCase();
        invalidateIdempotencyKey();
        renderBasket();
    });
    castDateInput.addEventListener('change', invalidateIdempotencyKey);

    btnCancelSession.addEventListener('click', () => {
        if (basket.length === 0) return;
        if (window.confirm('Kosongkan seluruh keranjang pohon yang belum disimpan?')) {
            basket = [];
            invalidateIdempotencyKey();
            renderBasket();
            hideFeedback();
        }
    });

    // Final Save Confirmation Modal
    btnOpenFinalConfirm.addEventListener('click', () => {
        const heat = (heatInput.value || '').trim().toUpperCase();
        const castDate = (castDateInput.value || '').trim();
        if (!heat) {
            showFeedback('error', 'Heat Number wajib diisi sebelum menyimpan.');
            heatInput.focus();
            return;
        }
        if (!castDate) {
            showFeedback('error', 'Tanggal Cor wajib diisi.');
            castDateInput.focus();
            return;
        }
        if (basket.length === 0) {
            showFeedback('error', 'Minimal satu pohon harus masuk keranjang.');
            return;
        }

        finalSubmitError.classList.add('hidden');
        document.getElementById('finalHeat').textContent = heat;
        document.getElementById('finalCastDate').textContent = castDate;
        document.getElementById('finalTotalTrees').textContent = `${basket.length} Pohon`;
        document.getElementById('finalTotalPcs').textContent = `${basket.reduce((s, i) => s + Number(i.usable_quantity || 0), 0)} PCS`;

        const groups = groupBasketByProductionCode();
        document.getElementById('finalGroupList').innerHTML = groups.map((g) => `
            <div class="flex justify-between bg-slate-50 px-2.5 py-1.5 rounded border border-slate-200">
                <span class="font-mono font-bold text-blue-700">${escapeHtml(g.production_code)} (${g.tree_count} pohon)</span>
                <span class="font-mono font-bold text-slate-900">${g.total_pcs} PCS</span>
            </div>
        `).join('');

        document.getElementById('finalBarcodeList').innerHTML = basket.map((i) => `
            <div class="flex justify-between">
                <span>${escapeHtml(i.barcode)} (${escapeHtml(i.production_code)})</span>
                <span class="font-bold">${i.usable_quantity} PCS</span>
            </div>
        `).join('');

        finalConfirmModal.classList.remove('hidden');
    });

    document.getElementById('btnBackFinalModal').addEventListener('click', () => {
        if (!isSubmitting) {
            finalConfirmModal.classList.add('hidden');
        }
    });

    btnSubmitFinal.addEventListener('click', async () => {
        if (isSubmitting || basket.length === 0) return;

        const heat = (heatInput.value || '').trim().toUpperCase();
        const castDate = (castDateInput.value || '').trim();

        if (!currentIdempotencyKey) {
            currentIdempotencyKey = generateUuidV4();
        }

        isSubmitting = true;
        btnSubmitFinal.disabled = true;
        btnSubmitFinal.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Menyimpan...';
        finalSubmitError.classList.add('hidden');

        try {
            const resp = await fetch(STORE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    heat_number: heat,
                    cast_date: castDate,
                    furnace: (furnaceInput.value || '').trim() || null,
                    shift: shiftInput.value || null,
                    operator_name: (operatorInput.value || '').trim() || null,
                    notes: (notesInput.value || '').trim() || null,
                    idempotency_key: currentIdempotencyKey,
                    tree_ids: basket.map((b) => Number(b.tree_id)),
                }),
            });

            const json = await resp.json();

            if (!resp.ok || !json.success) {
                if (resp.status === 422) {
                    invalidateIdempotencyKey();
                }
                const errMsg = json.message || (json.errors ? Object.values(json.errors).flat().join(' ') : 'Gagal menyimpan hasil cor.');
                finalSubmitError.textContent = errMsg;
                finalSubmitError.classList.remove('hidden');
                return;
            }

            stopCamera();
            currentIdempotencyKey = null;
            const targetUrl = json.data?.redirect_url || INDEX_URL;

            if (typeof Swal !== 'undefined') {
                await Swal.fire({
                    icon: 'success',
                    title: 'Berhasil Disimpan',
                    text: json.message || 'Hasil Cor berhasil disimpan.',
                    confirmButtonColor: '#f59e0b',
                });
            }
            window.location.href = targetUrl;
        } catch (err) {
            // Preserve currentIdempotencyKey on unresolved network failure so retry is safe
            finalSubmitError.textContent = 'Gangguan jaringan saat menyimpan. Tekan KONFIRMASI SIMPAN lagi untuk mencoba ulang dengan aman.';
            finalSubmitError.classList.remove('hidden');
        } finally {
            isSubmitting = false;
            btnSubmitFinal.disabled = false;
            btnSubmitFinal.innerHTML = '<i class="fas fa-check mr-1"></i> KONFIRMASI SIMPAN';
        }
    });

    renderBasket();
})();
</script>
@endsection
