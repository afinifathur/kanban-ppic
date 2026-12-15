@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full">
        <div>
            <h1 class="text-lg font-bold text-slate-800 leading-tight">Daftar Produk Siap Oven &mdash; {{ $batch->batch_number }}</h1>
            <p class="text-slate-500 text-xs">Snapshot Permanen (Immutable) &bull; Proses Tgl: {{ $batch->process_date?->format('Y-m-d') ?? '-' }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('lost-wax.oven-batches.index') }}"
                class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                &larr; Kembali ke Daftar
            </a>
            <a href="{{ route('lost-wax.oven-batches.print', $batch) }}" target="_blank"
                class="px-4 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold inline-flex items-center gap-1.5">
                <i class="fas fa-print"></i> Cetak A4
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

        <!-- Metadata Snapshot -->
        <div class="grid grid-cols-2 md:grid-cols-7 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">No. Dokumen RFO</div>
                <div class="text-sm font-mono font-extrabold text-slate-900 mt-1">{{ $batch->batch_number }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Status</div>
                <div class="mt-1">
                    @php $effStatus = $ovenProgress['effective_status'] ?? $batch->status; @endphp
                    @if($effStatus === 'COMPLETED')
                        <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold bg-sky-100 text-sky-800">COMPLETED</span>
                    @elseif($effStatus === \App\Models\LostWaxOvenBatch::STATUS_CONFIRMED)
                        <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">CONFIRMED</span>
                    @else
                        <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800">CANCELLED</span>
                    @endif
                </div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Selesai Oven</div>
                <div class="text-sm font-mono font-extrabold mt-1 {{ $effStatus === 'COMPLETED' ? 'text-sky-700' : 'text-slate-900' }}">
                    {{ $ovenProgress['completed_barcodes'] ?? 0 }} / {{ $ovenProgress['total_barcodes'] ?? 0 }}
                </div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Proses Tgl</div>
                <div class="text-sm font-mono font-bold text-slate-900 mt-1">{{ $batch->process_date?->format('Y-m-d') ?? '-' }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Total Tanjek</div>
                <div class="text-lg font-mono font-extrabold text-slate-900 mt-1">{{ number_format($snapshotData['summary']['total_tanjek']) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Total PCS</div>
                <div class="text-lg font-mono font-extrabold text-slate-900 mt-1">{{ number_format($snapshotData['summary']['total_pcs']) }}</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4">
                <div class="text-[11px] font-bold text-slate-500 uppercase">Dikonfirmasi</div>
                <div class="text-xs font-semibold text-slate-800 mt-1">{{ $batch->confirmed_by_name_snapshot ?? $batch->confirmer?->name ?? '-' }}</div>
                <div class="text-[10px] font-mono text-slate-500">{{ $batch->confirmed_at?->format('Y-m-d H:i') }}</div>
            </div>
        </div>

        @if($batch->status === \App\Models\LostWaxOvenBatch::STATUS_CANCELLED)
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
                <span class="font-bold">Dokumen Dibatalkan:</span>
                oleh {{ $batch->canceller?->name ?? '-' }} pada {{ $batch->cancelled_at?->format('Y-m-d H:i') ?? '-' }}.
                Alasan: {{ $batch->cancel_reason ?? '-' }}
            </div>
        @endif

        <!-- LCR Sumber & Ringkasan Kategori -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm p-4">
                <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-3">
                    LCR Sumber (Snapshot)
                </h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 uppercase font-bold">
                            <tr>
                                <th class="px-3 py-2 text-left">Nomor LCR</th>
                                <th class="px-3 py-2 text-left">Rak</th>
                                <th class="px-3 py-2 text-left">Proses Tgl</th>
                                <th class="px-3 py-2 text-right">Tanjek</th>
                                <th class="px-3 py-2 text-right">Total PCS</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($batch->reports as $rep)
                                <tr>
                                    <td class="px-3 py-2 font-mono font-bold text-slate-900">
                                        <a href="{{ route('lost-wax.layer-control-reports.show', $rep->lcr_report_id) }}" target="_blank"
                                            class="hover:text-amber-700 underline decoration-slate-300">
                                            {{ $rep->lcr_report_number_snapshot }}
                                        </a>
                                    </td>
                                    <td class="px-3 py-2 text-slate-700">{{ $rep->rack_label_snapshot }}</td>
                                    <td class="px-3 py-2 font-mono text-slate-700">{{ $rep->process_date_snapshot?->format('Y-m-d') ?? '-' }}</td>
                                    <td class="px-3 py-2 text-right font-mono font-semibold">{{ number_format($rep->tanjek_count) }}</td>
                                    <td class="px-3 py-2 text-right font-mono font-semibold">{{ number_format($rep->pcs_count) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-4">
                <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-3">Ringkasan Kategori (Snapshot)</h2>
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600 uppercase font-bold">
                        <tr>
                            <th class="px-3 py-2 text-left">Kategori</th>
                            <th class="px-3 py-2 text-right">Tanjek</th>
                            <th class="px-3 py-2 text-right">PCS</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr>
                            <td class="px-3 py-2 font-semibold text-slate-800">FITTING</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($snapshotData['summary']['fitting_tanjek']) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($snapshotData['summary']['fitting_pcs']) }}</td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 font-semibold text-slate-800">FLANGE STAINLESS STEEL</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($snapshotData['summary']['flange_ss_tanjek']) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($snapshotData['summary']['flange_ss_pcs']) }}</td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 font-semibold text-slate-800">FLANGE BESI</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($snapshotData['summary']['flange_besi_tanjek']) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($snapshotData['summary']['flange_besi_pcs']) }}</td>
                        </tr>
                        <tr class="bg-slate-100 font-bold text-slate-900">
                            <td class="px-3 py-2">TOTAL</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($snapshotData['summary']['total_tanjek']) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($snapshotData['summary']['total_pcs']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tiga Tabel Kategori Snapshot -->
        @foreach($snapshotData['categories'] as $cat)
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3 bg-slate-800 text-white flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-wider">{{ $cat['label'] }}</h3>
                    <div class="text-xs font-mono">
                        Tanjek: <span class="font-bold">{{ number_format($cat['tanjek_total']) }}</span> &bull;
                        Total PCS: <span class="font-bold">{{ number_format($cat['pcs_total']) }}</span>
                    </div>
                </div>

                @if(empty($cat['rows']))
                    <div class="p-5 text-center text-xs text-slate-500">
                        Tidak ada item pada kategori {{ $cat['label'] }}.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs">
                            <thead class="bg-slate-50 text-slate-600 uppercase font-bold">
                                <tr>
                                    <th class="px-3 py-2.5 text-center w-12">NO</th>
                                    <th class="px-3 py-2.5 text-left">KODE CUST</th>
                                    <th class="px-3 py-2.5 text-left">ITEM BARANG</th>
                                    <th class="px-3 py-2.5 text-center">AISI</th>
                                    <th class="px-3 py-2.5 text-center">SIZE</th>
                                    <th class="px-3 py-2.5 text-right">JUMLAH TANJEK</th>
                                    <th class="px-3 py-2.5 text-right">PCS / TANJEK</th>
                                    <th class="px-3 py-2.5 text-right">TOTAL (PCS)</th>
                                    <th class="px-3 py-2.5 text-center">PROSES TGL</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach($cat['rows'] as $rowIdx => $row)
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-3 py-2 text-center font-mono text-slate-500">{{ $rowIdx + 1 }}</td>
                                        <td class="px-3 py-2 font-mono font-bold text-slate-900">
                                            {{ $row['production_code'] }}
                                            @if($row['has_anomaly'])
                                                <span class="ml-1 inline-flex px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px]" title="{{ implode('; ', $row['anomaly_notes']) }}">
                                                    ANOMALI
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 text-slate-800">{{ $row['item_name'] }}</td>
                                        <td class="px-3 py-2 text-center font-mono text-slate-700">{{ $row['aisi'] }}</td>
                                        <td class="px-3 py-2 text-center font-mono text-slate-700">{{ $row['size'] }}</td>
                                        <td class="px-3 py-2 text-right font-mono font-bold text-slate-900">{{ number_format($row['tanjek_count']) }}</td>
                                        <td class="px-3 py-2 text-right font-mono text-slate-600">{{ number_format($row['pcs_per_tanjek']) }}</td>
                                        <td class="px-3 py-2 text-right font-mono font-bold text-slate-900">{{ number_format($row['total_pcs']) }}</td>
                                        <td class="px-3 py-2 text-center font-mono text-slate-700">{{ $row['process_date'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-slate-50 font-bold text-slate-900 border-t border-slate-200">
                                <tr>
                                    <td colspan="5" class="px-3 py-2.5 text-right uppercase">Subtotal {{ $cat['label'] }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ number_format($cat['tanjek_total']) }}</td>
                                    <td class="px-3 py-2.5"></td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ number_format($cat['pcs_total']) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach

        <!-- Catatan -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
            <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Catatan</h2>
            <p class="text-sm text-slate-800 whitespace-pre-line">{{ $batch->notes ?: '-' }}</p>
        </div>

    </div>
@endsection
