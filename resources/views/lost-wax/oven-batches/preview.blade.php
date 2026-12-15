@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full">
        <div>
            <h1 class="text-lg font-bold text-slate-800 leading-tight">Preview Daftar Produk Siap Oven</h1>
            <p class="text-slate-500 text-xs">Verifikasi pengelompokan kategori, tanjek, dan PCS sebelum konfirmasi snapshot permanen</p>
        </div>
        <a href="{{ route('lost-wax.oven-batches.index') }}"
            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
            &larr; Kembali ke Pemilihan LCR
        </a>
    </div>
@endsection

@section('content')
    <div class="p-2 md:p-4 h-full overflow-y-auto space-y-6">

        @if(!empty($previewData['category_anomalies']))
            <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900 space-y-1">
                <div class="font-bold flex items-center gap-1.5">
                    <i class="fas fa-exclamation-circle text-amber-600"></i>
                    Terdeteksi Anomali Lintas Kategori (otomatis dimasukkan ke FITTING tanpa menggandakan tanjek/PCS):
                </div>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($previewData['category_anomalies'] as $anom)
                        <li><span class="font-mono font-semibold">{{ $anom['report_number'] }}</span> &mdash; {{ $anom['note'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- LCR Sumber & Ringkasan Kategori -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm p-4">
                <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-3">
                    LCR Terpilih ({{ count($previewData['selected_reports']) }})
                </h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 uppercase font-bold">
                            <tr>
                                <th class="px-3 py-2 text-left">Nomor LCR</th>
                                <th class="px-3 py-2 text-left">Rak</th>
                                <th class="px-3 py-2 text-left">Tgl Masuk</th>
                                <th class="px-3 py-2 text-left">Proses Tgl</th>
                                <th class="px-3 py-2 text-right">Tanjek</th>
                                <th class="px-3 py-2 text-right">Total PCS</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($previewData['selected_reports'] as $rep)
                                <tr>
                                    <td class="px-3 py-2 font-mono font-bold text-slate-900">{{ $rep['report_number'] }}</td>
                                    <td class="px-3 py-2 text-slate-700">{{ $rep['rack_label'] }}</td>
                                    <td class="px-3 py-2 font-mono text-slate-600">{{ $rep['entry_date'] ?? '-' }}</td>
                                    <td class="px-3 py-2 font-mono text-slate-700">{{ $rep['process_date'] ?? '-' }}</td>
                                    <td class="px-3 py-2 text-right font-mono font-semibold">{{ number_format($rep['tanjek_count']) }}</td>
                                    <td class="px-3 py-2 text-right font-mono font-semibold">{{ number_format($rep['pcs_count']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-4">
                <h2 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-3">Ringkasan Kategori</h2>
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
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($previewData['summary']['fitting_tanjek']) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($previewData['summary']['fitting_pcs']) }}</td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 font-semibold text-slate-800">FLANGE STAINLESS STEEL</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($previewData['summary']['flange_ss_tanjek']) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($previewData['summary']['flange_ss_pcs']) }}</td>
                        </tr>
                        <tr>
                            <td class="px-3 py-2 font-semibold text-slate-800">FLANGE BESI</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($previewData['summary']['flange_besi_tanjek']) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($previewData['summary']['flange_besi_pcs']) }}</td>
                        </tr>
                        <tr class="bg-slate-100 font-bold text-slate-900">
                            <td class="px-3 py-2">TOTAL</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($previewData['summary']['total_tanjek']) }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format($previewData['summary']['total_pcs']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tiga Tabel Kategori -->
        @foreach($previewData['categories'] as $idx => $cat)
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

        <!-- Form Konfirmasi -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
            <form id="confirmBatchForm" method="POST" action="{{ route('lost-wax.oven-batches.confirm') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                @foreach($previewData['lcr_ids'] as $lcrId)
                    <input type="hidden" name="lcr_ids[]" value="{{ $lcrId }}">
                @endforeach

                <div>
                    <label for="notes" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Catatan (Opsional)</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="1000"
                        placeholder="Masukkan catatan tambahan untuk dokumen Daftar Produk Siap Oven..."
                        class="w-full rounded-lg border-slate-300 text-sm focus:ring-amber-500 focus:border-amber-500">{{ old('notes', $notes) }}</textarea>
                </div>

                <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-900 flex items-start gap-2">
                    <i class="fas fa-info-circle text-sky-600 mt-0.5"></i>
                    <div>
                        <span class="font-bold">Perhatian Snapshot Permanen:</span>
                        Setelah dikonfirmasi, dokumen akan tersimpan sebagai snapshot historis dan <strong>tidak dapat diedit</strong>. Seluruh LCR terpilih akan dikunci sebagai bagian dari dokumen ini.
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3">
                    <a href="{{ route('lost-wax.oven-batches.index') }}"
                        class="px-4 py-2.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                        Batal
                    </a>
                    <button type="submit" id="btnConfirmBatch"
                        class="px-5 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold uppercase tracking-wider transition-colors inline-flex items-center gap-2">
                        <i class="fas fa-check-double"></i> KONFIRMASI DOKUMEN
                    </button>
                </div>
            </form>
        </div>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('confirmBatchForm');
            const btn = document.getElementById('btnConfirmBatch');
            let submitted = false;

            form.addEventListener('submit', function (e) {
                if (submitted) {
                    e.preventDefault();
                    return;
                }

                e.preventDefault();

                const proceedSubmit = function () {
                    submitted = true;
                    btn.disabled = true;
                    btn.classList.add('opacity-60', 'cursor-not-allowed');
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan Snapshot...';
                    form.submit();
                };

                if (window.Swal) {
                    window.Swal.fire({
                        title: 'Konfirmasi Dokumen Siap Oven?',
                        text: 'Dokumen akan disimpan sebagai snapshot permanen dan tidak dapat diedit setelah dikonfirmasi.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: '#059669',
                        cancelButtonColor: '#64748b',
                        confirmButtonText: 'Ya, Konfirmasi',
                        cancelButtonText: 'Batal'
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            proceedSubmit();
                        }
                    });
                } else if (window.confirm('Dokumen akan menjadi snapshot permanen dan tidak dapat diedit setelah dikonfirmasi. Lanjutkan?')) {
                    proceedSubmit();
                }
            });
        });
    </script>
@endsection
