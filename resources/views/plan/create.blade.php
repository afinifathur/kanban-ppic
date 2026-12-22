@extends('layouts.app')

@section('content')
    <div class="bg-white shadow-md rounded-lg p-6 h-full flex flex-col">
        <!-- Top Bar / Header -->
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 mb-4">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-xl font-bold text-gray-800">
                        {{ isset($targetGroup) && $targetGroup ? 'Tambah Item ke Rencana Produksi' : 'Rencana Produksi' }}
                    </h1>
                    @if(isset($targetGroup) && $targetGroup)
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900 border border-amber-300">
                            <i class="fas fa-lock text-[10px] mr-1"></i> Kelompok Terkunci
                        </span>
                    @endif
                </div>
                <p class="text-sm text-gray-500">
                    {{ isset($targetGroup) && $targetGroup
                        ? 'Tambahkan Production Code baru ke kelompok rencana yang sudah ada.'
                        : 'Masukkan data P.O. dari Customer untuk perencanaan produksi.' }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <!-- Planning Info Inputs -->
                <div class="bg-slate-50 p-2.5 rounded-lg flex flex-wrap items-center gap-3 border border-slate-200">
                    <div class="flex items-center gap-2">
                        <label class="text-xs font-bold text-slate-600 uppercase">Judul Rencana <span class="text-red-500">*</span>:</label>
                        <input type="text" id="planTitle"
                            value="{{ isset($targetGroup) && $targetGroup ? $targetGroup->title : '' }}"
                            {{ isset($targetGroup) && $targetGroup ? 'readonly' : 'required' }}
                            placeholder="Misal: Rencana A06"
                            class="text-sm border-gray-300 rounded focus:ring-blue-500 focus:border-blue-500 w-48 px-2.5 py-1.5 {{ isset($targetGroup) && $targetGroup ? 'bg-slate-100 text-slate-700 cursor-not-allowed' : 'bg-white' }}">
                    </div>

                    <div class="hidden sm:block h-6 w-px bg-slate-300"></div>

                    <div class="flex items-center gap-2">
                        <label class="text-xs font-bold text-slate-600 uppercase">Tanggal <span class="text-red-500">*</span>:</label>
                        <input type="date" id="planDate"
                            value="{{ isset($targetGroup) && $targetGroup ? $targetGroup->plan_date->format('Y-m-d') : date('Y-m-d') }}"
                            {{ isset($targetGroup) && $targetGroup ? 'readonly' : 'required' }}
                            class="text-sm border-gray-300 rounded focus:ring-blue-500 focus:border-blue-500 w-36 px-2 py-1.5 {{ isset($targetGroup) && $targetGroup ? 'bg-slate-100 text-slate-700 cursor-not-allowed' : 'bg-white' }}">
                    </div>

                    <div class="hidden sm:block h-6 w-px bg-slate-300"></div>

                    <!-- Production Domain Selection -->
                    <div class="flex items-center gap-2">
                        <label class="text-xs font-bold text-slate-600 uppercase">Proses Produksi <span class="text-red-500">*</span>:</label>
                        <select id="productionDomain" {{ isset($targetGroup) && $targetGroup ? 'disabled' : 'required' }}
                            class="text-sm border-gray-300 rounded focus:ring-blue-500 focus:border-blue-500 px-3 py-1.5 font-medium text-slate-700 {{ isset($targetGroup) && $targetGroup ? 'bg-slate-100 cursor-not-allowed' : 'bg-white' }}">
                            <option value="" disabled {{ !(isset($targetGroup) && $targetGroup) ? 'selected' : '' }}>-- Pilih Proses Produksi --</option>
                            <option value="LOST_WAX" {{ (isset($targetGroup) && $targetGroup && $targetGroup->production_domain === 'LOST_WAX') ? 'selected' : '' }}>Lost Wax</option>
                            <option value="SAND_CASTING" {{ (isset($targetGroup) && $targetGroup && $targetGroup->production_domain === 'SAND_CASTING') ? 'selected' : '' }}>Sand Casting</option>
                        </select>
                    </div>

                    @if(isset($targetGroup) && $targetGroup)
                        <div class="hidden sm:block h-6 w-px bg-slate-300"></div>
                        <div class="text-xs font-bold text-slate-600">
                            SCOPE: <span class="px-2 py-0.5 rounded bg-slate-200 text-slate-800">{{ $targetGroup->product_scope ?? 'LEGACY' }}</span>
                        </div>
                        <div class="hidden sm:block h-6 w-px bg-slate-300"></div>
                        <div class="text-xs font-bold text-slate-600">
                            TIPE:
                            @if(($targetGroup->origin_type ?? 'NORMAL') === 'LEGACY_STOCK')
                                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300">LEGACY_STOCK</span>
                            @else
                                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-900 border border-emerald-300">NORMAL</span>
                            @endif
                        </div>
                    @else
                        <div id="legacyStockWrapper" class="hidden items-center gap-2 pl-2 border-l border-slate-300">
                            <label class="inline-flex items-center gap-1.5 cursor-pointer select-none text-xs font-bold text-amber-800">
                                <input type="checkbox" id="isLegacyStock"
                                    class="rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                                <span>Rencana Stok Lama (Legacy Stock)</span>
                            </label>
                        </div>
                    @endif
                </div>

                @if(isset($targetGroup) && $targetGroup)
                    <a href="{{ route('plan.index', ['plan_group_id' => $targetGroup->id]) }}"
                        class="border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold py-2.5 px-4 rounded-lg text-sm">
                        Batal
                    </a>
                @endif

                <button onclick="savePlans()" id="saveBtn"
                    class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2.5 px-6 rounded-lg shadow-sm transition-all disabled:opacity-50 disabled:cursor-not-allowed text-sm flex items-center gap-2">
                    <i class="fas fa-save"></i> {{ isset($targetGroup) && $targetGroup ? 'Tambah ke Rencana' : 'Simpan Rencana' }}
                </button>
            </div>
        </div>

        <!-- Legacy Stock Notice (shown only when checkbox is checked) -->
        <div id="legacyStockNotice" class="hidden mb-4 p-3 bg-amber-50 border-l-4 border-amber-500 text-xs text-amber-900 rounded-r flex items-start gap-2">
            <i class="fas fa-archive text-amber-600 mt-0.5"></i>
            <div>
                <p><strong>Mode Stok Lama (LEGACY_STOCK) Aktif:</strong> Seluruh kode produksi dalam kelompok ini akan dikategorikan sebagai <strong>LEGACY_STOCK</strong>, otomatis tidak masuk ke pool Print Order Lost Wax, dan digunakan sebagai identitas stok lama Production Fitting.</p>
            </div>
        </div>

        <!-- Instructions Tip -->
        <div class="mb-4 p-3 bg-blue-50 border-l-4 border-blue-500 text-xs text-blue-800 rounded-r flex items-start gap-2">
            <i class="fas fa-info-circle text-blue-500 mt-0.5"></i>
            <div>
                <p><strong>Tips:</strong> Anda bisa Copy (Ctrl+C) data dari Excel dan Paste (Ctrl+V) langsung ke tabel di bawah. Semua baris di bawah akan mewarisi Proses Produksi yang dipilih di atas.</p>
                <p class="text-slate-600 mt-0.5">Format Kolom: Code | Item Code | Item Name | AISI | Size | Weight | P.O. Number | P.O. Quantity | Qty Plan | Line | Customer</p>
            </div>
        </div>

        <div id="planTable" class="flex-1 overflow-hidden border border-gray-200 rounded"></div>
    </div>

    <script>
        let hot;
        const container = document.getElementById('planTable');
        const customerList = @json($customers->pluck('name'));

        // Initial data: 30 empty rows
        const initialData = Array.from({ length: 30 }, () => [null, null, null, null, null, null, null, null, null, null, null]);

        hot = new Handsontable(container, {
            data: initialData,
            rowHeaders: true,
            colHeaders: [
                'Code', 'Item Code', 'Item Name', 'AISI', 'Size', 'Weight', 'P.O. Number', 'P.O. Quantity', 'Qty Plan', 'Line', 'Customer'
            ],
            columns: [
                { type: 'text' },
                { type: 'text' },
                { type: 'text' },
                { type: 'text' },
                { type: 'text' },
                { type: 'numeric' },
                { type: 'text' },
                { type: 'numeric' },
                { type: 'numeric' },
                { type: 'text' },
                {
                    type: 'autocomplete',
                    source: customerList,
                    strict: false // Allow manual entry if not in list
                },
            ],
            height: '100%',
            width: '100%',
            stretchH: 'all',
            manualColumnResize: true,
            contextMenu: true,
            filters: true,
            dropdownMenu: true,
            licenseKey: 'non-commercial-and-evaluation'
        });

        function savePlans() {
            const saveBtn = document.getElementById('saveBtn');
            const planTitle = document.getElementById('planTitle').value;
            const planDate = document.getElementById('planDate').value;
            const domainSelect = document.getElementById('productionDomain');
            const productionDomain = domainSelect ? domainSelect.value : '';

            // Priority 1: Judul Rencana
            if (!planTitle || planTitle.trim() === '') {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Judul Rencana Belum Diisi',
                        text: 'Silakan isi Judul Rencana terlebih dahulu.',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#2563eb'
                    }).then(() => {
                        document.getElementById('planTitle').focus();
                    });
                } else {
                    alert('Silakan isi Judul Rencana terlebih dahulu.');
                    document.getElementById('planTitle').focus();
                }
                return;
            }

            // Priority 2: Tanggal Rencana
            if (!planDate || planDate.trim() === '') {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Tanggal Rencana Belum Diisi',
                        text: 'Silakan pilih Tanggal Rencana terlebih dahulu.',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#2563eb'
                    }).then(() => {
                        document.getElementById('planDate').focus();
                    });
                } else {
                    alert('Silakan pilih Tanggal Rencana terlebih dahulu.');
                    document.getElementById('planDate').focus();
                }
                return;
            }

            // Priority 3: Proses Produksi
            if (!productionDomain || productionDomain.trim() === '') {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Proses Produksi Belum Dipilih',
                        text: 'Silakan pilih Proses Produksi terlebih dahulu: Lost Wax atau Sand Casting.',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#2563eb'
                    }).then(() => {
                        document.getElementById('productionDomain').focus();
                    });
                } else {
                    alert('Silakan pilih Proses Produksi terlebih dahulu: Lost Wax atau Sand Casting.');
                    document.getElementById('productionDomain').focus();
                }
                return;
            }

            const rawData = hot.getData();
            const plans = [];

            for (let i = 0; i < rawData.length; i++) {
                const row = rawData[i];
                // Check if the row is entirely blank
                const isEntirelyBlank = row.every(cell => cell === null || cell === undefined || (typeof cell === 'string' && cell.trim() === ''));
                if (isEntirelyBlank) {
                    continue; // Safely ignore intentionally empty spreadsheet rows
                }

                // Row has at least one cell populated -> submit for server validation
                plans.push({
                    row_number: i + 1,
                    code: row[0] !== null && row[0] !== undefined ? String(row[0]).trim() : null,
                    item_code: row[1] !== null && row[1] !== undefined ? String(row[1]).trim() : null,
                    item_name: row[2] !== null && row[2] !== undefined ? String(row[2]).trim() : null,
                    aisi: row[3] !== null && row[3] !== undefined ? String(row[3]).trim() : null,
                    size: row[4] !== null && row[4] !== undefined ? String(row[4]).trim() : null,
                    weight: row[5] !== null && row[5] !== '' && !isNaN(row[5]) ? Number(row[5]) : null,
                    po_number: row[6] !== null && row[6] !== undefined ? String(row[6]).trim() : null,
                    po_quantity: row[7] !== null && row[7] !== '' && !isNaN(row[7]) ? Number(row[7]) : null,
                    qty_planned: row[8] !== null && row[8] !== '' && !isNaN(row[8]) ? Number(row[8]) : null,
                    line_number: row[9] !== null && row[9] !== '' ? row[9] : null,
                    customer: row[10] !== null && row[10] !== undefined ? String(row[10]).trim() : null
                });
            }

            // Priority 4: Handsontable Rows
            if (plans.length === 0) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Data Rencana Kosong',
                        text: 'Silakan masukkan minimal satu baris data rencana pada tabel.',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#2563eb'
                    });
                } else {
                    alert('Silakan masukkan minimal satu baris data rencana pada tabel.');
                }
                return;
            }

            // Disable button and show loading
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Memproses...';

            const payload = {
                plans: plans,
                date: planDate,
                title: planTitle,
                production_domain: productionDomain
            };
            const legacyCheckbox = document.getElementById('isLegacyStock');
            if (legacyCheckbox && productionDomain === 'LOST_WAX') {
                payload.is_legacy_stock = legacyCheckbox.checked;
            }
            @if(isset($targetGroup) && $targetGroup)
                payload.plan_group_id = {{ $targetGroup->id }};
            @endif

            axios.post('{{ route('plan.store') }}', payload)
                .then(res => {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.data.message,
                            confirmButtonColor: '#2563eb'
                        }).then(() => {
                            if (res.data.redirect) {
                                window.location.href = res.data.redirect;
                            } else {
                                saveBtn.disabled = false;
                                saveBtn.innerHTML = '<i class="fas fa-save mr-2"></i> Simpan Rencana';
                            }
                        });
                    } else {
                        alert(res.data.message);
                        if (res.data.redirect) {
                            window.location.href = res.data.redirect;
                        } else {
                            saveBtn.disabled = false;
                            saveBtn.innerHTML = '<i class="fas fa-save mr-2"></i> Simpan Rencana';
                        }
                    }
                })
                .catch(err => {
                    console.error(err);
                    const data = err.response && err.response.data;
                    const msg = data && data.message ? data.message : 'Terjadi kesalahan saat menyimpan data. Periksa konsol.';

                    if (data && data.errors && Array.isArray(data.errors) && data.errors.length > 0) {
                        let errorHtml = '<div class="text-left text-xs max-h-64 overflow-y-auto space-y-1.5 my-3">';
                        data.errors.forEach(e => {
                            errorHtml += `<div class="p-2 bg-red-50 border border-red-200 rounded text-red-800">
                                <span class="font-bold">Baris ${e.row || '-'}:</span> ${e.code ? `[<strong>${e.code}</strong>] ` : ''}${e.reason}
                            </div>`;
                        });
                        errorHtml += '</div>';

                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'error',
                                title: 'Validasi Rencana Gagal',
                                html: `<div class="text-sm text-gray-700 font-medium mb-1">${msg}</div>` + errorHtml,
                                confirmButtonColor: '#2563eb',
                                width: '600px'
                            });
                        } else {
                            alert(msg);
                        }
                    } else {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'error',
                                title: 'Gagal Menyimpan',
                                text: msg,
                                confirmButtonColor: '#2563eb'
                            });
                        } else {
                            alert(msg);
                        }
                    }
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = '<i class="fas fa-save mr-2"></i> Simpan Rencana';
                });
        }

        (function initLegacyStockToggle() {
            const domainSelect = document.getElementById('productionDomain');
            const wrapper = document.getElementById('legacyStockWrapper');
            const checkbox = document.getElementById('isLegacyStock');
            const notice = document.getElementById('legacyStockNotice');
            if (!domainSelect || !wrapper || !checkbox) return;

            function syncLegacyToggle() {
                const isLostWax = domainSelect.value === 'LOST_WAX';
                if (isLostWax) {
                    wrapper.classList.remove('hidden');
                    wrapper.classList.add('flex');
                    checkbox.disabled = false;
                } else {
                    wrapper.classList.add('hidden');
                    wrapper.classList.remove('flex');
                    checkbox.checked = false;
                    checkbox.disabled = true;
                }
                if (notice) {
                    notice.classList.toggle('hidden', !(isLostWax && checkbox.checked));
                }
            }

            domainSelect.addEventListener('change', syncLegacyToggle);
            checkbox.addEventListener('change', syncLegacyToggle);
            syncLegacyToggle();
        })();
    </script>

    <style>
        /* Adjust Handsontable for better look */
        .handsontable th {
            background-color: #f8fafc !important;
            font-weight: bold !important;
            font-size: 11px !important;
            color: #475569 !important;
        }

        .handsontable td {
            font-size: 12px !important;
        }
    </style>
@endsection