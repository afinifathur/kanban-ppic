@extends('layouts.app')

@section('top_bar')
    <div>
        <h1 class="text-lg font-bold text-slate-800 leading-tight">Layer Control Report Generator</h1>
        <p class="text-slate-500 text-xs">Lost Wax — Seleksi Kandidat Rak & Preview Kartu Kontrol Lapisan (A4 Landscape)</p>
    </div>
@endsection

@section('content')
    <div class="p-2 md:p-4 h-full overflow-y-auto space-y-6">

        @if(session('error'))
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 flex items-center gap-2">
                <i class="fas fa-exclamation-triangle"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if(!empty($errorMessage))
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 flex items-center gap-2">
                <i class="fas fa-exclamation-triangle"></i>
                <span>{{ $errorMessage }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- 1. Selection Screen -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
            <form method="GET" action="{{ route('lost-wax.layer-control-reports.index') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <div>
                    <label for="entry_date" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Tanggal Masuk Rak (Layer 1)</label>
                    <input type="date" id="entry_date" name="entry_date" value="{{ $entryDate }}" required
                        class="w-full rounded-lg border-slate-300 text-sm focus:ring-amber-500 focus:border-amber-500">
                </div>
                <div>
                    <label for="rack_id" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Pilih Rak</label>
                    <select id="rack_id" name="rack_id" required
                        class="w-full rounded-lg border-slate-300 text-sm focus:ring-amber-500 focus:border-amber-500">
                        <option value="">-- Pilih Coating Rack --</option>
                        @foreach($racks as $r)
                            <option value="{{ $r->id }}" {{ (int) $rackId === (int) $r->id ? 'selected' : '' }}>
                                {{ $r->label ?: ('RAK-' . str_pad($r->rack_number, 2, '0', STR_PAD_LEFT)) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit"
                        class="w-full md:w-auto px-5 py-2.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold uppercase tracking-wider transition-colors inline-flex items-center justify-center gap-2">
                        <i class="fas fa-search"></i> Generate Candidates
                    </button>
                </div>
            </form>
        </div>

        <!-- 2. Candidate Selection Table -->
        @if($candidatesData !== null)
            @php($selectedIds = $previewData['selected_tree_ids'] ?? [])
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 bg-slate-50">
                    <div>
                        <h2 class="text-sm font-bold text-slate-800">
                            Kandidat Barcode — {{ $candidatesData['rack_label'] }} ({{ $candidatesData['entry_date'] }})
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Ditemukan <span class="font-bold text-slate-700">{{ count($candidatesData['candidates']) }}</span> kandidat eligible
                            @if(count($candidatesData['excluded']) > 0)
                                &bull; <span class="font-bold text-amber-700">{{ count($candidatesData['excluded']) }}</span> dikecualikan
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <button type="button" id="btnSelectAll"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 font-semibold text-slate-700">
                            Pilih Semua
                        </button>
                        <button type="button" id="btnClearSelection"
                            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 font-semibold text-slate-700">
                            Bersihkan Pilihan
                        </button>
                    </div>
                </div>

                <form method="POST" action="{{ route('lost-wax.layer-control-reports.preview') }}" id="candidateForm">
                    @csrf
                    <input type="hidden" name="rack_id" value="{{ $rackId }}">
                    <input type="hidden" name="entry_date" value="{{ $entryDate }}">

                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left border-collapse">
                            <thead class="bg-slate-800 text-white uppercase text-[10px] tracking-wider">
                                <tr>
                                    <th class="py-2.5 px-3 w-10 text-center">
                                        <input type="checkbox" id="chkAllHeader" class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                    </th>
                                    <th class="py-2.5 px-3">Barcode</th>
                                    <th class="py-2.5 px-3">Production Code</th>
                                    <th class="py-2.5 px-3">Item</th>
                                    <th class="py-2.5 px-3">AISI</th>
                                    <th class="py-2.5 px-3">Size</th>
                                    <th class="py-2.5 px-3 text-right">Original Qty</th>
                                    <th class="py-2.5 px-3 text-right">Isi</th>
                                    <th class="py-2.5 px-3">First Layer 1</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($candidatesData['candidates'] as $cand)
                                    <tr class="hover:bg-slate-50">
                                        <td class="py-2.5 px-3 text-center">
                                            <input type="checkbox" name="tree_ids[]" value="{{ $cand['id'] }}"
                                                data-qty="{{ $cand['original_qty'] }}"
                                                class="cand-checkbox rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                                {{ in_array($cand['id'], $selectedIds, true) ? 'checked' : '' }}>
                                        </td>
                                        <td class="py-2.5 px-3 font-mono font-bold text-slate-900">{{ $cand['barcode'] }}</td>
                                        <td class="py-2.5 px-3 font-semibold text-slate-800">
                                            {{ $cand['production_code'] }}
                                            @if($cand['is_multi_allocation'])
                                                <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                    Multi-Allocation ({{ count($cand['allocations']) }})
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-3 text-slate-700">{{ $cand['item_name'] }}</td>
                                        <td class="py-2.5 px-3 text-slate-600">{{ $cand['aisi'] }}</td>
                                        <td class="py-2.5 px-3 text-slate-600">{{ $cand['size'] }}</td>
                                        <td class="py-2.5 px-3 text-right font-mono font-semibold">{{ number_format($cand['original_qty']) }}</td>
                                        <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">{{ number_format($cand['isi_qty']) }}</td>
                                        <td class="py-2.5 px-3 font-mono text-slate-600">{{ $cand['layer_1_at'] }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="py-8 text-center text-slate-400">
                                            Tidak ada kandidat barcode yang memenuhi syarat untuk rak dan tanggal ini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if(count($candidatesData['candidates']) > 0)
                        @php($activeSandSelection = old('sand_formula_option', $selectedSandOption))
                        <div class="px-5 py-4 border-t border-slate-200 bg-white space-y-3">
                            <div>
                                <div class="text-xs font-bold text-slate-800 uppercase tracking-wider mb-1">
                                    Pilih Formula SAND <span class="text-rose-600">*</span>
                                </div>
                                <p class="text-[11px] text-slate-500">
                                    Wajib pilih salah satu formula SAND sebelum tombol Preview A4 Report diaktifkan.
                                </p>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                @foreach(($sandOptions ?? []) as $optCode => $optData)
                                    <label class="flex items-start gap-2.5 p-3 rounded-lg border border-slate-300 cursor-pointer hover:border-amber-500 transition-colors has-[:checked]:border-amber-600 has-[:checked]:bg-amber-50/50">
                                        <input type="radio"
                                               name="sand_formula_option"
                                               value="{{ $optCode }}"
                                               class="sand-option-radio mt-0.5 text-amber-600 focus:ring-amber-500"
                                               {{ $activeSandSelection === $optCode ? 'checked' : '' }}>
                                        <div class="text-xs">
                                            <div class="font-bold text-slate-900">{{ $optData['label'] }}</div>
                                            <div class="text-[11px] text-slate-500">
                                                {{ $optCode === 'MANUAL' ? 'Sel SAND dikosongkan untuk tulis tangan' : '7 baris SAND terisi otomatis' }}
                                            </div>
                                        </div>
                                    </label>
                                @endforeach
                            </div>

                            <div id="sandFormulaPreviewBox" class="hidden rounded-lg border border-slate-200 bg-slate-50 p-3">
                                <div class="text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-2">
                                    Preview Formula SAND (Layer 1 – 7): <span id="sandPreviewLabel" class="text-amber-700 font-mono"></span>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2 text-[11px]" id="sandPreviewGrid"></div>
                            </div>
                        </div>

                        <div class="px-5 py-4 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-4">
                            <div class="text-xs text-slate-600 flex items-center gap-4">
                                <span>Terpilih: <strong id="selectedCount" class="text-slate-900">0</strong> tree</span>
                                <span>Total Original PCS: <strong id="selectedPcs" class="text-slate-900">0</strong> PCS</span>
                            </div>
                            <button type="submit" id="btnPreviewReport" disabled
                                class="px-5 py-2.5 rounded-lg bg-amber-600 hover:bg-amber-700 disabled:bg-slate-300 disabled:text-slate-500 disabled:cursor-not-allowed text-white text-xs font-bold uppercase tracking-wider transition-colors inline-flex items-center gap-2">
                                <i class="fas fa-eye"></i> Preview A4 Report
                            </button>
                        </div>
                    @endif
                </form>
            </div>

            @if(count($candidatesData['excluded']) > 0)
                <div class="bg-amber-50/70 rounded-xl border border-amber-200 p-4">
                    <h3 class="text-xs font-bold text-amber-800 uppercase tracking-wider mb-2">
                        <i class="fas fa-info-circle mr-1"></i> Barcode pada Rak Ini yang Dikecualikan ({{ count($candidatesData['excluded']) }})
                    </h3>
                    <ul class="text-xs text-amber-900 space-y-1 max-h-40 overflow-y-auto">
                        @foreach($candidatesData['excluded'] as $ex)
                            <li><span class="font-mono font-bold">{{ $ex['barcode'] }}</span> — {{ $ex['reason'] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endif

        <!-- 3. Read-Only A4 Landscape Report Preview -->
        @if($previewData !== null)
            <div class="bg-slate-200/70 p-4 rounded-xl border border-slate-300">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                        <i class="fas fa-file-alt mr-1"></i> Preview Read-Only (A4 Landscape — Belum Dikonfirmasi)
                    </span>
                    <div class="flex items-center gap-3">
                        <a href="#candidateForm" class="text-xs font-semibold text-blue-700 hover:underline">
                            &uarr; Ubah Pilihan Kandidat
                        </a>
                        <form method="POST" action="{{ route('lost-wax.layer-control-reports.confirm') }}" id="confirmSnapshotForm" class="inline">
                            @csrf
                            <input type="hidden" name="rack_id" value="{{ $previewData['rack']->id }}">
                            <input type="hidden" name="entry_date" value="{{ $previewData['entry_date'] }}">
                            <input type="hidden" name="sand_formula_option" value="{{ $previewData['sand_formula_option'] }}">
                            <input type="hidden" name="idempotency_key" id="confirmIdempotencyKey" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            @foreach($previewData['selected_tree_ids'] as $tid)
                                <input type="hidden" name="tree_ids[]" value="{{ $tid }}">
                            @endforeach
                            <button type="button" id="btnConfirmSnapshot"
                                data-summary="<div class='text-left text-xs space-y-1'><div><strong>Tanggal Masuk Rak:</strong> {{ e($previewData['entry_date']) }}</div><div><strong>No. Rak:</strong> {{ e($previewData['rack_label']) }}</div><div><strong>Formula SAND:</strong> {{ e($previewData['sand_formula_option']) }}</div><div><strong>Total Tanjek:</strong> {{ number_format($previewData['totals']['total_tanjek']) }}</div><div><strong>Total Isi / PCS:</strong> {{ number_format($previewData['totals']['total_pcs']) }} PCS</div><div><strong>Fitting PCS:</strong> {{ number_format($previewData['totals']['fitting_pcs']) }} PCS &bull; <strong>Flange PCS:</strong> {{ number_format($previewData['totals']['flange_pcs']) }} PCS</div></div>"
                                class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold uppercase tracking-wider transition-colors inline-flex items-center gap-2 shadow-sm">
                                <i class="fas fa-check-circle"></i> Konfirmasi &amp; Simpan Snapshot
                            </button>
                        </form>
                    </div>
                </div>

                <!-- A4 Landscape Sheet Container (297mm proportion) -->
                <div class="bg-white border border-slate-400 shadow-md p-6 mx-auto" style="max-width: 1120px;">
                    <div class="flex justify-between items-start border-b-2 border-slate-800 pb-3 mb-4">
                        <div>
                            <h2 class="text-base font-extrabold uppercase tracking-wide text-slate-900">KARTU KONTROL LAPISAN (LOST WAX)</h2>
                            <p class="text-xs text-slate-600">Preview Pra-Konfirmasi (Read-Only)</p>
                        </div>
                        <div class="text-right text-xs">
                            <div>Tanggal Masuk Rak: <span class="font-bold">{{ $previewData['entry_date'] }}</span></div>
                            <div>No. Rak: <span class="font-bold">{{ $previewData['rack_label'] }}</span></div>
                            <div>Formula SAND: <span class="font-bold">{{ $previewData['sand_formula_option'] ?? '-' }}</span></div>
                        </div>
                    </div>

                    <!-- Upper Table -->
                    <div class="overflow-x-auto mb-5">
                        <table class="w-full text-[11px] border-collapse border border-slate-700">
                            <thead class="bg-slate-100 text-slate-900 font-bold">
                                <tr>
                                    <th class="border border-slate-700 px-1.5 py-1 text-left">Date</th>
                                    <th class="border border-slate-700 px-1.5 py-1 text-center">Rack</th>
                                    <th class="border border-slate-700 px-1.5 py-1 text-left">Production Code</th>
                                    <th class="border border-slate-700 px-1.5 py-1 text-left">Item</th>
                                    <th class="border border-slate-700 px-1.5 py-1 text-center">AISI</th>
                                    <th class="border border-slate-700 px-1.5 py-1 text-center">Size</th>
                                    <th class="border border-slate-700 px-1.5 py-1 text-right">Tanjek</th>
                                    <th class="border border-slate-700 px-1.5 py-1 text-right">Isi</th>
                                    <th class="border border-slate-700 px-1.5 py-1 text-right">Total PCS</th>
                                    @for($l = 1; $l <= 7; $l++)
                                        <th class="border border-slate-700 px-1.5 py-1 text-right">L{{ $l }}</th>
                                    @endfor
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($previewData['grouped_rows'] as $row)
                                    <tr>
                                        <td class="border border-slate-400 px-1.5 py-1 font-mono">{{ $row['entry_date'] }}</td>
                                        <td class="border border-slate-400 px-1.5 py-1 text-center font-semibold">{{ $row['rack_label'] }}</td>
                                        <td class="border border-slate-400 px-1.5 py-1 font-mono font-semibold">
                                            {{ $row['production_code'] }}
                                            @if($row['has_multi_allocation'])
                                                <span class="ml-1 inline-block px-1 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[9px] font-sans">
                                                    Multi-Allocation (1 Tanjek: {{ $row['barcode'] }})
                                                </span>
                                                <div class="mt-1 space-y-0.5 text-[10px] font-normal text-slate-600">
                                                    @foreach($row['allocations'] as $alloc)
                                                        <div>
                                                            &bull; {{ $alloc['production_code'] }}: <strong>{{ number_format($alloc['allocated_qty']) }} PCS</strong> ({{ $alloc['product_category'] }})
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td class="border border-slate-400 px-1.5 py-1">{{ $row['item_name'] }}</td>
                                        <td class="border border-slate-400 px-1.5 py-1 text-center">{{ $row['aisi'] }}</td>
                                        <td class="border border-slate-400 px-1.5 py-1 text-center">{{ $row['size'] }}</td>
                                        <td class="border border-slate-400 px-1.5 py-1 text-right font-mono">{{ number_format($row['tanjek']) }}</td>
                                        <td class="border border-slate-400 px-1.5 py-1 text-right font-mono">{{ $row['isi_display'] ?? ((int) $row['tanjek'] > 0 ? number_format($row['isi_pcs']) : '-') }}</td>
                                        <td class="border border-slate-400 px-1.5 py-1 text-right font-mono font-bold">{{ number_format($row['total_pcs']) }}</td>
                                        @for($l = 1; $l <= 7; $l++)
                                            <td class="border border-slate-400 px-1.5 py-1 text-right font-mono">{{ number_format($row['layers'][$l]) }}</td>
                                        @endfor
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-slate-50 font-bold">
                                <tr>
                                    <td colspan="6" class="border border-slate-700 px-2 py-1 text-right">TOTAL FITTING</td>
                                    <td class="border border-slate-700 px-1.5 py-1 text-right font-mono">{{ number_format($previewData['totals']['fitting_tanjek']) }}</td>
                                    <td class="border border-slate-700 px-1.5 py-1"></td>
                                    <td class="border border-slate-700 px-1.5 py-1 text-right font-mono">{{ number_format($previewData['totals']['fitting_pcs']) }}</td>
                                    <td colspan="7" class="border border-slate-700 px-1.5 py-1"></td>
                                </tr>
                                <tr>
                                    <td colspan="6" class="border border-slate-700 px-2 py-1 text-right">TOTAL FLANGE</td>
                                    <td class="border border-slate-700 px-1.5 py-1 text-right font-mono">{{ number_format($previewData['totals']['flange_tanjek']) }}</td>
                                    <td class="border border-slate-700 px-1.5 py-1"></td>
                                    <td class="border border-slate-700 px-1.5 py-1 text-right font-mono">{{ number_format($previewData['totals']['flange_pcs']) }}</td>
                                    <td colspan="7" class="border border-slate-700 px-1.5 py-1"></td>
                                </tr>
                                <tr class="bg-slate-200">
                                    <td colspan="6" class="border border-slate-700 px-2 py-1 text-right">TOTAL KESELURUHAN</td>
                                    <td class="border border-slate-700 px-1.5 py-1 text-right font-mono">{{ number_format($previewData['totals']['total_tanjek']) }}</td>
                                    <td class="border border-slate-700 px-1.5 py-1"></td>
                                    <td class="border border-slate-700 px-1.5 py-1 text-right font-mono">{{ number_format($previewData['totals']['total_pcs']) }}</td>
                                    @for($l = 1; $l <= 7; $l++)
                                        <td class="border border-slate-700 px-1.5 py-1 text-right font-mono">{{ number_format($previewData['totals']['layers'][$l]) }}</td>
                                    @endfor
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <!-- Lower Table: 7 Layers Process Control -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-[11px] border-collapse border border-slate-700">
                            <thead class="bg-slate-100 text-slate-900 font-bold">
                                <tr>
                                    <th class="border border-slate-700 px-2 py-1 text-center">Layer</th>
                                    <th class="border border-slate-700 px-2 py-1 text-center">Date</th>
                                    <th class="border border-slate-700 px-2 py-1 text-center">Material</th>
                                    <th class="border border-slate-700 px-2 py-1 text-center">Viscosity</th>
                                    <th class="border border-slate-700 px-2 py-1 text-center">Sand</th>
                                    <th class="border border-slate-700 px-2 py-1 text-center">Humidity</th>
                                    <th class="border border-slate-700 px-2 py-1 text-center">Room Temp</th>
                                    <th class="border border-slate-700 px-2 py-1 text-center">Start Time</th>
                                    <th class="border border-slate-700 px-2 py-1 text-center">End Time</th>
                                    <th class="border border-slate-700 px-2 py-1 text-left">Operator</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($previewData['layers'] as $layer)
                                    <tr>
                                        <td class="border border-slate-400 px-2 py-2 text-center font-bold">Layer {{ $layer['layer_number'] }}</td>
                                        <td class="border border-slate-400 px-2 py-2 text-center font-mono">{{ $layer['scan_date'] ?? '' }}</td>
                                        <td class="border border-slate-400 px-2 py-2"></td>
                                        <td class="border border-slate-400 px-2 py-2"></td>
                                        <td class="border border-slate-400 px-2 py-2 text-center font-semibold">{{ $layer['sand_value'] ?? '' }}</td>
                                        <td class="border border-slate-400 px-2 py-2"></td>
                                        <td class="border border-slate-400 px-2 py-2"></td>
                                        <td class="border border-slate-400 px-2 py-2"></td>
                                        <td class="border border-slate-400 px-2 py-2"></td>
                                        <td class="border border-slate-400 px-2 py-2">{{ $layer['operator_name'] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <!-- 4. Confirmed Layer Control Reports History (Quick Reprint) -->
        @if(isset($recentReports) && $recentReports->isNotEmpty())
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3 border-b border-slate-200 bg-slate-50">
                    <h2 class="text-sm font-bold text-slate-800">Riwayat Layer Control Report Terkonfirmasi</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left border-collapse">
                        <thead class="bg-slate-800 text-white uppercase text-[10px] tracking-wider">
                            <tr>
                                <th class="py-2.5 px-3">No. Report</th>
                                <th class="py-2.5 px-3">Tanggal Masuk Rak</th>
                                <th class="py-2.5 px-3">Rak</th>
                                <th class="py-2.5 px-3 text-right">Tanjek</th>
                                <th class="py-2.5 px-3 text-right">Total PCS</th>
                                <th class="py-2.5 px-3">Dikonfirmasi Oleh</th>
                                <th class="py-2.5 px-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($recentReports as $rep)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-2.5 px-3 font-mono font-bold text-slate-900">{{ $rep->report_number }}</td>
                                    <td class="py-2.5 px-3 font-mono">{{ $rep->entry_date?->toDateString() }}</td>
                                    <td class="py-2.5 px-3 font-semibold">{{ $rep->rack_label_snapshot }}</td>
                                    <td class="py-2.5 px-3 text-right font-mono">{{ number_format($rep->total_tanjek) }}</td>
                                    <td class="py-2.5 px-3 text-right font-mono font-bold">{{ number_format($rep->total_pcs) }}</td>
                                    <td class="py-2.5 px-3 text-slate-600">{{ $rep->confirmed_by_name_snapshot ?? $rep->confirmer?->name ?? '-' }}</td>
                                    <td class="py-2.5 px-3 text-right space-x-2">
                                        <a href="{{ route('lost-wax.layer-control-reports.show', $rep) }}"
                                            class="inline-flex items-center px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold">
                                            Detail
                                        </a>
                                        <a href="{{ route('lost-wax.layer-control-reports.print', $rep) }}" target="_blank"
                                            class="inline-flex items-center px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-900 text-white font-semibold">
                                            <i class="fas fa-print mr-1"></i> Cetak A4
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if(method_exists($recentReports, 'hasPages') && $recentReports->hasPages())
                    <div class="px-5 py-3 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="text-xs text-slate-600">
                            Menampilkan <span class="font-semibold text-slate-900">{{ number_format($recentReports->firstItem()) }}–{{ number_format($recentReports->lastItem()) }}</span> dari <span class="font-semibold text-slate-900">{{ number_format($recentReports->total()) }}</span> report
                        </div>
                        <div class="overflow-x-auto">
                            {{ $recentReports->links() }}
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>

    <script>
        (function () {
            const sandOptionsData = @json($sandOptions ?? []);
            const sandRadios = Array.from(document.querySelectorAll('.sand-option-radio'));
            const sandPreviewBox = document.getElementById('sandFormulaPreviewBox');
            const sandPreviewLabel = document.getElementById('sandPreviewLabel');
            const sandPreviewGrid = document.getElementById('sandPreviewGrid');
            const btnPreviewReport = document.getElementById('btnPreviewReport');

            const checkboxes = Array.from(document.querySelectorAll('.cand-checkbox'));
            const headerChk = document.getElementById('chkAllHeader');
            const selectedCountEl = document.getElementById('selectedCount');
            const selectedPcsEl = document.getElementById('selectedPcs');

            function getSelectedSandOption() {
                const checked = sandRadios.find(r => r.checked);
                return checked ? checked.value : '';
            }

            function renderSandPreview() {
                const opt = getSelectedSandOption();
                if (!opt || !sandOptionsData[opt]) {
                    if (sandPreviewBox) sandPreviewBox.classList.add('hidden');
                    return;
                }
                if (sandPreviewBox) sandPreviewBox.classList.remove('hidden');
                if (sandPreviewLabel) sandPreviewLabel.textContent = sandOptionsData[opt].label || opt;
                if (sandPreviewGrid) {
                    const layers = sandOptionsData[opt].layers || {};
                    let html = '';
                    for (let l = 1; l <= 7; l++) {
                        const val = (layers[l] ?? '') !== '' ? layers[l] : '(Kosong)';
                        html += `<div class="bg-white border border-slate-200 rounded px-2 py-1.5"><div class="text-[10px] text-slate-400 font-bold">L${l}</div><div class="font-semibold text-slate-800">${val}</div></div>`;
                    }
                    sandPreviewGrid.innerHTML = html;
                }
            }

            function updateTotals() {
                let count = 0;
                let pcs = 0;
                checkboxes.forEach(cb => {
                    if (cb.checked) {
                        count++;
                        pcs += Number(cb.dataset.qty || 0);
                    }
                });
                if (selectedCountEl) selectedCountEl.textContent = count.toLocaleString('en-US');
                if (selectedPcsEl) selectedPcsEl.textContent = pcs.toLocaleString('en-US');
                if (headerChk && checkboxes.length > 0) {
                    headerChk.checked = count === checkboxes.length;
                }
                if (btnPreviewReport) {
                    const hasSand = getSelectedSandOption() !== '';
                    btnPreviewReport.disabled = !(count > 0 && hasSand);
                }
            }

            sandRadios.forEach(r => r.addEventListener('change', () => {
                renderSandPreview();
                updateTotals();
            }));

            renderSandPreview();
            checkboxes.forEach(cb => cb.addEventListener('change', updateTotals));
            headerChk?.addEventListener('change', () => {
                checkboxes.forEach(cb => { cb.checked = headerChk.checked; });
                updateTotals();
            });
            document.getElementById('btnSelectAll')?.addEventListener('click', () => {
                checkboxes.forEach(cb => { cb.checked = true; });
                updateTotals();
            });
            document.getElementById('btnClearSelection')?.addEventListener('click', () => {
                checkboxes.forEach(cb => { cb.checked = false; });
                updateTotals();
            });

            updateTotals();

            const confirmBtn = document.getElementById('btnConfirmSnapshot');
            const confirmForm = document.getElementById('confirmSnapshotForm');
            if (confirmBtn && confirmForm) {
                confirmBtn.addEventListener('click', function () {
                    const summaryHtml = confirmBtn.dataset.summary || '';

                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'Konfirmasi Snapshot Permanen?',
                            html: summaryHtml + '<p class="mt-3 text-xs text-slate-500">Data yang sudah dikonfirmasi bersifat immutable dan tidak dapat diubah.</p>',
                            icon: 'question',
                            showCancelButton: true,
                            confirmButtonColor: '#059669',
                            cancelButtonColor: '#64748b',
                            confirmButtonText: 'Ya, Konfirmasi & Simpan',
                            cancelButtonText: 'Batal'
                        }).then((res) => {
                            if (res.isConfirmed) {
                                confirmBtn.disabled = true;
                                confirmForm.submit();
                            }
                        });
                    } else {
                        confirmBtn.disabled = true;
                        confirmForm.submit();
                    }
                });
            }
        })();
    </script>
@endsection
