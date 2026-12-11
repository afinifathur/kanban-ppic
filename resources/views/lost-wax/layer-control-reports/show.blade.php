@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full">
        <div>
            <h1 class="text-lg font-bold text-slate-800 leading-tight">Layer Control Report — {{ $report->report_number }}</h1>
            <p class="text-slate-500 text-xs">Snapshot Permanen (Immutable) &bull; {{ $snapshotData['rack_label'] }} &bull; {{ $snapshotData['entry_date'] }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('lost-wax.layer-control-reports.index') }}"
                class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                &larr; Kembali ke Generator
            </a>
            <a href="{{ route('lost-wax.layer-control-reports.print', $report) }}" target="_blank"
                class="px-4 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold inline-flex items-center gap-1.5">
                <i class="fas fa-print"></i> Cetak A4 Portrait
            </a>
        </div>
    </div>
@endsection

@section('content')
    <div class="p-2 md:p-4 h-full overflow-y-auto space-y-6">
        @if(session('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 flex items-center gap-2">
                <i class="fas fa-check-circle"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        <!-- Snapshot Metadata Summary -->
        <div class="grid grid-cols-2 md:grid-cols-6 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">No. Report</div>
                <div class="text-sm font-mono font-extrabold text-slate-900 mt-1">{{ $report->report_number }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Tanggal / Rak</div>
                <div class="text-sm font-bold text-slate-900 mt-1">{{ $snapshotData['entry_date'] }} &bull; {{ $snapshotData['rack_label'] }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Total Tanjek</div>
                <div class="text-lg font-mono font-extrabold text-slate-900 mt-1">{{ number_format($snapshotData['totals']['total_tanjek']) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Total Isi / PCS</div>
                <div class="text-lg font-mono font-extrabold text-slate-900 mt-1">{{ number_format($snapshotData['totals']['total_pcs']) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Fitting / Flange</div>
                <div class="text-xs font-mono font-bold text-slate-800 mt-1">
                    Fit: {{ number_format($snapshotData['totals']['fitting_pcs']) }} PCS<br>
                    Flg: {{ number_format($snapshotData['totals']['flange_pcs']) }} PCS
                </div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Dikonfirmasi</div>
                <div class="text-xs font-semibold text-slate-800 mt-1">{{ $report->confirmed_by_name_snapshot ?? $report->confirmer?->name ?? '-' }}</div>
                <div class="text-[10px] font-mono text-slate-500">{{ $report->confirmed_at?->format('Y-m-d H:i') }}</div>
            </div>
        </div>

        <!-- Product Summary (Upper Table from Snapshot) -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 overflow-x-auto">
            <h2 class="text-sm font-bold text-slate-800 mb-3">Ringkasan Produk &amp; Sisa PCS Historis per Layer (Snapshot)</h2>
            <table class="w-full text-xs border-collapse border border-slate-300">
                <thead class="bg-slate-800 text-white font-bold">
                    <tr>
                        <th class="border border-slate-600 px-2 py-1.5 text-left">Date</th>
                        <th class="border border-slate-600 px-2 py-1.5 text-center">Rack</th>
                        <th class="border border-slate-600 px-2 py-1.5 text-left">Production Code</th>
                        <th class="border border-slate-600 px-2 py-1.5 text-left">Item</th>
                        <th class="border border-slate-600 px-2 py-1.5 text-center">AISI</th>
                        <th class="border border-slate-600 px-2 py-1.5 text-center">Size</th>
                        <th class="border border-slate-600 px-2 py-1.5 text-right">Tanjek</th>
                        <th class="border border-slate-600 px-2 py-1.5 text-right">Isi</th>
                        <th class="border border-slate-600 px-2 py-1.5 text-right">Total PCS</th>
                        @for($l = 1; $l <= 7; $l++)
                            <th class="border border-slate-600 px-2 py-1.5 text-right">L{{ $l }}</th>
                        @endfor
                    </tr>
                </thead>
                <tbody>
                    @foreach($snapshotData['grouped_rows'] as $row)
                        <tr class="hover:bg-slate-50">
                            <td class="border border-slate-300 px-2 py-1.5 font-mono">{{ $row['entry_date'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-center font-semibold">{{ $row['rack_label'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 font-mono font-semibold">
                                {{ $row['production_code'] }}
                                @if($row['has_multi_allocation'])
                                    <span class="ml-1 inline-block px-1 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[9px] font-sans">
                                        Multi-Allocation (1 Tanjek: {{ $row['barcode'] }})
                                    </span>
                                    <div class="mt-1 space-y-0.5 text-[10px] font-normal text-slate-600">
                                        @foreach($row['allocations'] as $alloc)
                                            <div>&bull; {{ $alloc['production_code'] }}: <strong>{{ number_format($alloc['allocated_qty']) }} PCS</strong> ({{ $alloc['product_category'] }})</div>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="border border-slate-300 px-2 py-1.5">{{ $row['item_name'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $row['aisi'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-center">{{ $row['size'] }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($row['tanjek']) }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ $row['isi_display'] ?? ((int) $row['tanjek'] > 0 ? number_format($row['isi_pcs']) : '-') }}</td>
                            <td class="border border-slate-300 px-2 py-1.5 text-right font-mono font-bold">{{ number_format($row['total_pcs']) }}</td>
                            @for($l = 1; $l <= 7; $l++)
                                <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($row['layers'][$l]) }}</td>
                            @endfor
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-100 font-bold">
                    <tr>
                        <td colspan="6" class="border border-slate-300 px-2 py-1.5 text-right">TOTAL FITTING</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($snapshotData['totals']['fitting_tanjek']) }}</td>
                        <td class="border border-slate-300 px-2 py-1.5"></td>
                        <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($snapshotData['totals']['fitting_pcs']) }}</td>
                        <td colspan="7" class="border border-slate-300 px-2 py-1.5"></td>
                    </tr>
                    <tr>
                        <td colspan="6" class="border border-slate-300 px-2 py-1.5 text-right">TOTAL FLANGE</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($snapshotData['totals']['flange_tanjek']) }}</td>
                        <td class="border border-slate-300 px-2 py-1.5"></td>
                        <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($snapshotData['totals']['flange_pcs']) }}</td>
                        <td colspan="7" class="border border-slate-300 px-2 py-1.5"></td>
                    </tr>
                    <tr class="bg-slate-200">
                        <td colspan="6" class="border border-slate-300 px-2 py-1.5 text-right">TOTAL KESELURUHAN</td>
                        <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($snapshotData['totals']['total_tanjek']) }}</td>
                        <td class="border border-slate-300 px-2 py-1.5"></td>
                        <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($snapshotData['totals']['total_pcs']) }}</td>
                        @for($l = 1; $l <= 7; $l++)
                            <td class="border border-slate-300 px-2 py-1.5 text-right font-mono">{{ number_format($snapshotData['totals']['layers'][$l]) }}</td>
                        @endfor
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Seven Layer Process Control Snapshot -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 overflow-x-auto">
            <h2 class="text-sm font-bold text-slate-800 mb-3">Kontrol Proses 7 Lapisan (Snapshot)</h2>
            <table class="w-full text-xs border-collapse border border-slate-300">
                <thead class="bg-slate-100 text-slate-800 font-bold">
                    <tr>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">Layer</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">Date</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">Material</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">Viscosity</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">Sand</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">Humidity</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">Room Temp</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">Start Time</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-center">End Time</th>
                        <th class="border border-slate-300 px-2 py-1.5 text-left">Operator</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($snapshotData['layers'] as $layer)
                        <tr>
                            <td class="border border-slate-300 px-2 py-2 text-center font-bold">Layer {{ $layer['layer_number'] }}</td>
                            <td class="border border-slate-300 px-2 py-2 text-center font-mono">{{ $layer['scan_date'] ?? '' }}</td>
                            <td class="border border-slate-300 px-2 py-2"></td>
                            <td class="border border-slate-300 px-2 py-2"></td>
                            <td class="border border-slate-300 px-2 py-2"></td>
                            <td class="border border-slate-300 px-2 py-2"></td>
                            <td class="border border-slate-300 px-2 py-2"></td>
                            <td class="border border-slate-300 px-2 py-2"></td>
                            <td class="border border-slate-300 px-2 py-2"></td>
                            <td class="border border-slate-300 px-2 py-2">{{ $layer['operator_name'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
