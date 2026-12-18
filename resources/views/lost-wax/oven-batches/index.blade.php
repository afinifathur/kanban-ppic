@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full">
        <div>
            <h1 class="text-lg font-bold text-slate-800 leading-tight">Daftar Produk Siap Oven</h1>
            <p class="text-slate-500 text-xs">Lost Wax — Pemilihan LCR Siap Oven &amp; Workspace Dokumen RFO</p>
        </div>
    </div>
@endsection

@section('content')
    <div class="p-2 md:p-4 h-full overflow-y-auto space-y-5">

        @if(session('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 flex items-center gap-2">
                <i class="fas fa-check-circle"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if(session('error'))
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 flex items-center gap-2">
                <i class="fas fa-exclamation-triangle"></i>
                <span>{{ session('error') }}</span>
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

        <!-- Two Main Tabs -->
        <div class="border-b border-slate-200 bg-white rounded-t-xl px-4 pt-2 shadow-sm">
            <nav class="flex flex-wrap gap-2 -mb-px" aria-label="Tabs">
                <button type="button" data-tab-btn="selection"
                    class="tab-btn px-4 py-2.5 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors inline-flex items-center gap-2 {{ $activeTab === 'selection' ? 'border-amber-500 text-amber-700' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}">
                    <i class="fas fa-tasks"></i>
                    <span>PEMILIHAN LCR</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-emerald-100 text-emerald-800 font-mono">{{ count($readyReports) }}</span>
                </button>
                <button type="button" data-tab-btn="batches"
                    class="tab-btn px-4 py-2.5 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors inline-flex items-center gap-2 {{ $activeTab === 'batches' ? 'border-amber-500 text-amber-700' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}">
                    <i class="fas fa-file-alt"></i>
                    <span>DOKUMEN RFO</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-100 text-slate-700 font-mono">{{ $recentBatches->total() }}</span>
                </button>
            </nav>
        </div>

        <!-- TAB 1: PEMILIHAN LCR -->
        <div id="tab-selection" class="space-y-6 {{ $activeTab === 'selection' ? '' : 'hidden' }}">

            <!-- Filter / Search LCR -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-4">
                <form method="GET" action="{{ route('lost-wax.oven-batches.index') }}" class="flex flex-col sm:flex-row gap-3 items-end">
                    <input type="hidden" name="tab" value="selection">
                    <div class="flex-1 w-full">
                        <label for="search" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Cari Nomor LCR atau Rak</label>
                        <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Contoh: LCR-20261214 atau RAK-08"
                            class="w-full rounded-lg border-slate-300 text-sm focus:ring-amber-500 focus:border-amber-500">
                    </div>
                    <div class="flex gap-2">
                        <button type="submit"
                            class="px-4 py-2.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold uppercase tracking-wider transition-colors inline-flex items-center gap-1.5">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        @if($search !== '')
                            <a href="{{ route('lost-wax.oven-batches.index', ['tab' => 'selection']) }}"
                                class="px-4 py-2.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                                Reset
                            </a>
                        @endif
                    </div>
                </form>
            </div>

            <!-- 1. LCR SIAP DIPILIH -->
            <form id="lcrSelectionForm" method="POST" action="{{ route('lost-wax.oven-batches.preview') }}" class="space-y-4">
                @csrf

                <div class="bg-white rounded-xl border border-emerald-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 bg-emerald-50/70 border-b border-emerald-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div>
                            <h2 class="text-sm font-bold text-emerald-900 flex items-center gap-2">
                                <i class="fas fa-check-circle text-emerald-600"></i>
                                LCR SIAP DIPILIH ({{ count($readyReports) }})
                            </h2>
                            <p class="text-xs text-emerald-700 mt-0.5">Seluruh barcode aktif pada LCR berikut telah memenuhi kriteria Siap Oven dan belum tergabung dalam dokumen aktif.</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 bg-white border border-emerald-200 rounded-lg px-4 py-2.5 shadow-sm">
                            <div class="text-xs">
                                <span class="text-slate-500">LCR Dipilih:</span>
                                <span id="selectedCount" class="font-mono font-bold text-slate-900 ml-1">0</span>
                            </div>
                            <div class="h-4 w-px bg-slate-200"></div>
                            <div class="text-xs">
                                <span class="text-slate-500">Total Tanjek:</span>
                                <span id="selectedTanjek" class="font-mono font-bold text-slate-900 ml-1">0</span>
                            </div>
                            <div class="h-4 w-px bg-slate-200"></div>
                            <div class="text-xs">
                                <span class="text-slate-500">Total PCS:</span>
                                <span id="selectedPcs" class="font-mono font-bold text-emerald-700 ml-1">0</span>
                            </div>
                            <button type="submit" id="btnPreviewBatch" disabled
                                class="ml-2 px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white text-xs font-bold uppercase tracking-wider transition-colors inline-flex items-center gap-1.5">
                                <i class="fas fa-eye"></i> Preview Dokumen
                            </button>
                        </div>
                    </div>

                    @if(empty($readyReports))
                        <div class="p-6 text-center text-sm text-slate-500">
                            Tidak ada Layer Control Report yang siap dipilih saat ini.
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 text-xs">
                                <thead class="bg-slate-50 text-slate-600 uppercase font-bold">
                                    <tr>
                                        <th class="px-4 py-3 text-center w-10">
                                            <input type="checkbox" id="selectAllReady" class="rounded border-slate-300 text-amber-600 focus:ring-amber-500" title="Pilih Semua LCR Siap">
                                        </th>
                                        <th class="px-4 py-3 text-left">Nomor LCR &amp; Rak</th>
                                        <th class="px-4 py-3 text-left">Tgl Masuk LCR</th>
                                        <th class="px-4 py-3 text-right">Barcode Aktif / Siap</th>
                                        <th class="px-4 py-3 text-right">Tanjek</th>
                                        <th class="px-4 py-3 text-right">Total PCS</th>
                                        <th class="px-4 py-3 text-left">Proses Tgl</th>
                                        <th class="px-4 py-3 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @foreach($readyReports as $eval)
                                        @php
                                            $sc = $eval['status_counts'] ?? [];
                                            $isPartial = ! ($eval['is_fully_ready'] ?? true);
                                        @endphp
                                        <tr class="hover:bg-emerald-50/30">
                                            <td class="px-4 py-3 text-center">
                                                <input type="checkbox" name="lcr_ids[]" value="{{ $eval['report_id'] }}"
                                                    data-tanjek="{{ $eval['tanjek_count'] }}"
                                                    data-pcs="{{ $eval['pcs_count'] }}"
                                                    class="ready-lcr-checkbox rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <a href="{{ route('lost-wax.layer-control-reports.show', $eval['report_id']) }}" target="_blank"
                                                        class="font-mono font-bold text-slate-900 hover:text-amber-700 underline decoration-slate-300">
                                                        {{ $eval['report_number'] }}
                                                    </a>
                                                    <button type="button" onclick="toggleLcrBarcodeDrawer({{ $eval['report_id'] }})"
                                                        class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200">
                                                        Pilih Barcode
                                                    </button>
                                                </div>
                                                <div class="text-[11px] text-slate-500">{{ $eval['rack_label'] }}</div>
                                                <div class="flex flex-wrap gap-1 mt-1 text-[10px]">
                                                    <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold">Eligible: {{ $sc['ELIGIBLE'] ?? $eval['ready_count'] }}</span>
                                                    @if(($sc['WAITING_COATING'] ?? 0) > 0)
                                                        <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Coating: {{ $sc['WAITING_COATING'] }}</span>
                                                    @endif
                                                    @if(($sc['CLAIMED'] ?? 0) > 0)
                                                        <span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-800">Claimed: {{ $sc['CLAIMED'] }}</span>
                                                    @endif
                                                    @if(($sc['PAST_OVEN'] ?? 0) > 0)
                                                        <span class="px-1.5 py-0.5 rounded bg-slate-200 text-slate-700">Lewat Oven: {{ $sc['PAST_OVEN'] }}</span>
                                                    @endif
                                                    @if(($sc['EXCEPTION'] ?? 0) > 0)
                                                        <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-800">Exception: {{ $sc['EXCEPTION'] }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 font-mono text-slate-700">{{ $eval['report']->entry_date?->format('Y-m-d') ?? '-' }}</td>
                                            <td class="px-4 py-3 text-right font-mono">
                                                <span class="font-bold text-emerald-700">{{ $eval['ready_count'] }}</span> / {{ $eval['active_count'] }}
                                                @if(!empty($eval['excluded_items']))
                                                    <div class="text-[10px] text-slate-400">({{ count($eval['excluded_items']) }} non-aktif/afkir)</div>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-right font-mono font-bold text-slate-900">{{ number_format($eval['tanjek_count']) }}</td>
                                            <td class="px-4 py-3 text-right font-mono font-bold text-slate-900">{{ number_format($eval['pcs_count']) }}</td>
                                            <td class="px-4 py-3 font-mono text-slate-700">{{ $eval['process_date'] ?? '-' }}</td>
                                            <td class="px-4 py-3 text-center">
                                                @if($isPartial)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                                        SIAP PARSIAL
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                                        SIAP OVEN
                                                    </span>
                                                @endif
                                            </td>
                                        </tr>
                                        <tr id="lcrTreesRow-{{ $eval['report_id'] }}" class="hidden bg-slate-50/80">
                                            <td colspan="8" class="px-6 py-3">
                                                <div class="text-[11px] font-bold text-slate-700 mb-2">
                                                    Daftar Barcode {{ $eval['report_number'] }} (centang barcode yang akan masuk RFO):
                                                </div>
                                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2">
                                                    @foreach(($eval['barcode_items'] ?? []) as $bItem)
                                                        @php $isElig = $bItem['status'] === 'ELIGIBLE'; @endphp
                                                        <label class="flex items-start gap-2 p-2 rounded border text-[11px] {{ $isElig ? 'bg-white border-emerald-200 cursor-pointer' : 'bg-slate-100 border-slate-200 opacity-75 cursor-not-allowed' }}">
                                                            @if($isElig)
                                                                <input type="checkbox" name="tree_ids[]" value="{{ $bItem['tree_id'] }}"
                                                                    data-lcr-id="{{ $eval['report_id'] }}"
                                                                    data-pcs="{{ $bItem['usable_qty'] }}"
                                                                    class="ready-tree-checkbox mt-0.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500">
                                                            @else
                                                                <input type="checkbox" disabled class="mt-0.5 rounded border-slate-300 bg-slate-200">
                                                            @endif
                                                            <div class="min-w-0 flex-1">
                                                                <div class="font-mono font-bold text-slate-900">{{ $bItem['barcode'] }}</div>
                                                                <div class="text-slate-800 font-semibold leading-snug break-words">{{ $bItem['item_name'] ?: 'Nama item tidak tersedia' }}</div>
                                                                <div class="text-slate-600 truncate">{{ $bItem['production_code'] }} &bull; {{ $bItem['usable_qty'] }} PCS</div>
                                                                <div class="text-[10px] {{ $isElig ? 'text-emerald-700' : 'text-rose-700' }}">{{ $bItem['status'] }}: {{ $bItem['reason'] }}</div>
                                                            </div>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </form>

            <!-- 2. LCR BELUM SIAP (Accordion) -->
            <div class="bg-white rounded-xl border border-amber-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 bg-amber-50/70 border-b border-amber-200">
                    <h2 class="text-sm font-bold text-amber-900 flex items-center gap-2">
                        <i class="fas fa-hourglass-half text-amber-600"></i>
                        LCR BELUM SIAP ({{ count($notReadyReports) }})
                    </h2>
                    <p class="text-xs text-amber-700 mt-0.5">LCR di bawah ini belum dapat dipilih karena masih memiliki barcode aktif yang belum mencapai tahap akhir coating atau sudah masuk oven.</p>
                </div>

                @if(empty($notReadyReports))
                    <div class="p-5 text-center text-sm text-slate-500">Tidak ada LCR berstatus belum siap.</div>
                @else
                    <div class="divide-y divide-slate-200">
                        @foreach($notReadyReports as $eval)
                            <details class="group bg-white" data-lcr-accordion="{{ $eval['report_id'] }}">
                                <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer select-none px-4 py-3 hover:bg-amber-50/30 transition-colors flex flex-wrap md:flex-nowrap items-center justify-between gap-3 text-xs">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <input type="checkbox" disabled class="rounded border-slate-200 bg-slate-100 cursor-not-allowed shrink-0" onclick="event.stopPropagation();">
                                        <span class="w-5 h-5 inline-flex items-center justify-center rounded text-slate-500 group-hover:text-amber-700 shrink-0" aria-hidden="true">
                                            <i class="fas fa-chevron-right text-[11px] transition-transform duration-150 group-open:rotate-90"></i>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <a href="{{ route('lost-wax.layer-control-reports.show', $eval['report_id']) }}" target="_blank"
                                                    onclick="event.stopPropagation();"
                                                    class="font-mono font-bold text-slate-900 hover:text-amber-700 underline decoration-slate-300">
                                                    {{ $eval['report_number'] }}
                                                </a>
                                                <span class="text-slate-400">|</span>
                                                <span class="text-slate-600 font-medium">{{ $eval['rack_label'] }}</span>
                                            </div>
                                            <div class="text-[11px] text-slate-500 mt-0.5">
                                                Tgl Masuk LCR: <span class="font-mono text-slate-700">{{ $eval['report']->entry_date?->format('Y-m-d') ?? '-' }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-3 ml-auto">
                                        <div class="text-right font-mono">
                                            <span class="font-bold text-amber-700">{{ $eval['ready_count'] }}</span> / {{ $eval['active_count'] }}
                                            <span class="text-slate-500 font-sans">siap</span>
                                            @if(!empty($eval['excluded_items']))
                                                <span class="text-[10px] text-slate-400 font-sans">({{ count($eval['excluded_items']) }} non-aktif)</span>
                                            @endif
                                        </div>

                                        @if(!empty($eval['blocking_items']))
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800">
                                                <i class="fas fa-ban text-[10px]"></i>
                                                Penghambat: {{ count($eval['blocking_items']) }} barcode
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">
                                                Belum Siap
                                            </span>
                                        @endif
                                    </div>
                                </summary>

                                <div class="px-4 pb-4 pt-2 pl-12 bg-amber-50/20 border-t border-slate-100">
                                    @if(!empty($eval['blocking_items']))
                                        <div class="text-[11px] font-bold text-rose-700 uppercase tracking-wider mb-2">
                                            Daftar Barcode Penghambat ({{ count($eval['blocking_items']) }})
                                        </div>
                                        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                                            <table class="min-w-full divide-y divide-slate-200 text-[11px]">
                                                <thead class="bg-slate-50 text-slate-600 uppercase font-bold">
                                                    <tr>
                                                        <th class="px-3 py-2 text-left">Barcode</th>
                                                        <th class="px-3 py-2 text-left">Nama Item</th>
                                                        <th class="px-3 py-2 text-left">Stage Terakhir</th>
                                                        <th class="px-3 py-2 text-left">Alasan Belum Siap</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100">
                                                    @foreach($eval['blocking_items'] as $blocker)
                                                        <tr>
                                                            <td class="px-3 py-2 font-mono font-bold text-slate-900">{{ $blocker['barcode'] }}</td>
                                                            <td class="px-3 py-2 text-slate-800 font-medium">{{ $blocker['item_name'] ?? 'Nama item tidak tersedia' }}</td>
                                                            <td class="px-3 py-2 font-mono text-slate-700">{{ $blocker['current_stage'] ?? '-' }}</td>
                                                            <td class="px-3 py-2 text-slate-600">{{ $blocker['reason'] }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @else
                                        <div class="text-xs text-rose-700">
                                            {{ implode(' ', $eval['ineligible_reasons']) }}
                                        </div>
                                    @endif
                                </div>
                            </details>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <!-- TAB 2: DOKUMEN RFO -->
        <div id="tab-batches" class="{{ $activeTab === 'batches' ? '' : 'hidden' }}">
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                            <i class="fas fa-history text-slate-500"></i>
                            Daftar Dokumen RFO (Daftar Produk Siap Oven)
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">Riwayat permanen dokumen RFO beserta progres scan Selesai Oven per barcode.</p>
                    </div>
                </div>

                @if($recentBatches->isEmpty())
                    <div class="p-6 text-center text-sm text-slate-500">Belum ada dokumen Daftar Produk Siap Oven yang dikonfirmasi.</div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50 text-slate-600 uppercase font-bold">
                                <tr>
                                    <th class="px-4 py-3 text-left">No. Dokumen</th>
                                    <th class="px-4 py-3 text-left">Status</th>
                                    <th class="px-4 py-3 text-left">Proses Tgl</th>
                                    <th class="px-4 py-3 text-right">LCR</th>
                                    <th class="px-4 py-3 text-right">Tanjek</th>
                                    <th class="px-4 py-3 text-right">Total PCS</th>
                                    <th class="px-4 py-3 text-center">Barcode Selesai Oven</th>
                                    <th class="px-4 py-3 text-left">Dikonfirmasi</th>
                                    <th class="px-4 py-3 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach($recentBatches as $b)
                                    @php
                                        $prog = $batchProgressMap[(int) $b->id] ?? [
                                            'total_barcodes' => 0,
                                            'completed_barcodes' => 0,
                                            'effective_status' => $b->status,
                                        ];
                                        $effStatus = $prog['effective_status'];
                                    @endphp
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ $b->batch_number }}</td>
                                        <td class="px-4 py-3">
                                            @if($effStatus === 'COMPLETED')
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">COMPLETED</span>
                                            @elseif($effStatus === \App\Models\LostWaxOvenBatch::STATUS_CONFIRMED)
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">CONFIRMED</span>
                                            @else
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">CANCELLED</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 font-mono text-slate-700">{{ $b->process_date?->format('Y-m-d') ?? '-' }}</td>
                                        <td class="px-4 py-3 text-right font-mono">{{ $b->reports->count() }}</td>
                                        <td class="px-4 py-3 text-right font-mono font-bold">{{ number_format($b->total_tanjek) }}</td>
                                        <td class="px-4 py-3 text-right font-mono font-bold">{{ number_format($b->total_pcs) }}</td>
                                        <td class="px-4 py-3 text-center font-mono">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold {{ $effStatus === 'COMPLETED' ? 'bg-sky-100 text-sky-800' : 'bg-slate-100 text-slate-800' }}">
                                                {{ $prog['completed_barcodes'] }} / {{ $prog['total_barcodes'] }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="font-semibold text-slate-800">{{ $b->confirmed_by_name_snapshot ?? $b->confirmer?->name ?? '-' }}</div>
                                            <div class="text-[10px] font-mono text-slate-500">{{ $b->confirmed_at?->format('Y-m-d H:i') }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-center whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <a href="{{ route('lost-wax.oven-batches.show', $b) }}"
                                                    class="px-2.5 py-1 rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold inline-flex items-center gap-1">
                                                    <i class="fas fa-file-alt"></i> Detail
                                                </a>
                                                <a href="{{ route('lost-wax.oven-batches.print', $b) }}" target="_blank"
                                                    class="px-2.5 py-1 rounded-md bg-slate-800 hover:bg-slate-900 text-white font-semibold inline-flex items-center gap-1">
                                                    <i class="fas fa-print"></i> Cetak
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 py-3 border-t border-slate-200">
                        {{ $recentBatches->links() }}
                    </div>
                @endif
            </div>
        </div>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Tab switching
            const tabButtons = Array.from(document.querySelectorAll('.tab-btn'));
            const tabPanels = {
                selection: document.getElementById('tab-selection'),
                batches: document.getElementById('tab-batches'),
            };

            function activateTab(tabName) {
                Object.keys(tabPanels).forEach(key => {
                    if (tabPanels[key]) {
                        tabPanels[key].classList.toggle('hidden', key !== tabName);
                    }
                });

                tabButtons.forEach(btn => {
                    const isTarget = btn.dataset.tabBtn === tabName;
                    btn.classList.toggle('border-amber-500', isTarget);
                    btn.classList.toggle('text-amber-700', isTarget);
                    btn.classList.toggle('border-transparent', !isTarget);
                    btn.classList.toggle('text-slate-500', !isTarget);
                });

                if (window.history && window.history.replaceState) {
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', tabName);
                    window.history.replaceState({}, '', url.toString());
                }
            }

            tabButtons.forEach(btn => {
                btn.addEventListener('click', function () {
                    activateTab(btn.dataset.tabBtn);
                });
            });

            // LCR & per-barcode selection summary
            const checkboxes = Array.from(document.querySelectorAll('.ready-lcr-checkbox'));
            const treeCheckboxes = Array.from(document.querySelectorAll('.ready-tree-checkbox'));
            const selectAll = document.getElementById('selectAllReady');
            const selectedCountEl = document.getElementById('selectedCount');
            const selectedTanjekEl = document.getElementById('selectedTanjek');
            const selectedPcsEl = document.getElementById('selectedPcs');
            const btnPreview = document.getElementById('btnPreviewBatch');

            window.toggleLcrBarcodeDrawer = function (reportId) {
                const row = document.getElementById('lcrTreesRow-' + reportId);
                if (row) row.classList.toggle('hidden');
            };

            function refreshSelectionSummary() {
                let lcrCount = 0;
                let tanjek = 0;
                let pcs = 0;

                checkboxes.forEach(cb => {
                    const trees = treeCheckboxes.filter(t => t.dataset.lcrId === cb.value);
                    const checkedTrees = trees.filter(t => t.checked);
                    if (trees.length > 0 && checkedTrees.length > 0) {
                        cb.checked = true;
                        lcrCount++;
                        tanjek += checkedTrees.length;
                        checkedTrees.forEach(t => { pcs += parseInt(t.dataset.pcs || '0', 10); });
                    } else if (cb.checked && trees.length === 0) {
                        lcrCount++;
                        tanjek += parseInt(cb.dataset.tanjek || '0', 10);
                        pcs += parseInt(cb.dataset.pcs || '0', 10);
                    } else {
                        cb.checked = false;
                    }
                });

                if (selectedCountEl) selectedCountEl.textContent = lcrCount.toLocaleString('id-ID');
                if (selectedTanjekEl) selectedTanjekEl.textContent = tanjek.toLocaleString('id-ID');
                if (selectedPcsEl) selectedPcsEl.textContent = pcs.toLocaleString('id-ID');
                if (btnPreview) btnPreview.disabled = tanjek === 0;

                if (selectAll && checkboxes.length > 0) {
                    selectAll.checked = lcrCount === checkboxes.length;
                    selectAll.indeterminate = lcrCount > 0 && lcrCount < checkboxes.length;
                }
            }

            checkboxes.forEach(cb => cb.addEventListener('change', function () {
                treeCheckboxes.filter(t => t.dataset.lcrId === cb.value).forEach(t => {
                    t.checked = cb.checked;
                });
                refreshSelectionSummary();
            }));

            treeCheckboxes.forEach(tb => tb.addEventListener('change', refreshSelectionSummary));

            if (selectAll) {
                selectAll.addEventListener('change', function () {
                    checkboxes.forEach(cb => {
                        cb.checked = selectAll.checked;
                    });
                    treeCheckboxes.forEach(t => {
                        t.checked = selectAll.checked;
                    });
                    refreshSelectionSummary();
                });
            }

            refreshSelectionSummary();
        });
    </script>
@endsection
