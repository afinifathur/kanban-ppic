<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dokumen Rangkai Lilin - {{ $printOrder->print_order_number }}</title>
    <script src="{{ asset('js/tailwindcss.js') }}"></script>
    @php
        $draftMode = $printOrder->status === 'DRAFT';
    @endphp
    <style>
        body {
            font-family: 'Times New Roman', Times, serif;
            background-color: #f8fafc;
        }

        .print-form-page {
            position: relative;
        }

        .draft-watermark {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
            user-select: none;
            z-index: 30;
        }

        .draft-watermark__content {
            transform: rotate(-38deg);
            text-align: center;
            font-weight: 900;
            letter-spacing: 0.45em;
            color: rgba(239, 68, 68, 0.16);
            text-shadow: 0 0 2px rgba(239, 68, 68, 0.12);
            line-height: 0.95;
            white-space: nowrap;
        }

        .draft-watermark__title {
            display: block;
            font-size: 92px;
        }

        .draft-watermark__subtitle {
            display: block;
            margin-top: 8px;
            font-size: 11px;
            letter-spacing: 0.18em;
        }

        .rangkai-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            font-size: 7.5pt;
        }

        .rangkai-table thead {
            display: table-header-group;
        }

        .rangkai-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .rangkai-table th {
            font-size: 6.8pt;
            line-height: 1.15;
            padding: 4px 3px;
        }

        .rangkai-table td {
            font-size: 7.5pt;
            line-height: 1.2;
            padding: 3px 4px;
            word-wrap: break-word;
        }

        .qty-produksi-filled {
            background-color: #D6D6D6 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .rack-group-header td {
            background-color: #E2E8F0 !important;
            color: #0F172A !important;
            font-weight: bold;
            font-size: 8pt;
            padding: 4px 6px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            page-break-after: avoid;
            break-after: avoid;
        }

        .rack-group-header.is-unassigned td {
            background-color: #FEF3C7 !important;
            color: #92400E !important;
        }

        .rack-subtotal-row td {
            background-color: #F8FAFC !important;
            font-weight: bold;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 8mm;
            }

            body {
                background: #fff !important;
                color: #000 !important;
                margin: 0 !important;
                padding: 0 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .no-print {
                display: none !important;
            }

            .print-wrapper {
                display: block !important;
                width: 194mm !important;
            }
        }
    </style>
</head>
<body class="p-4 bg-slate-50 print:bg-white print:p-0" onload="window.print()">

    <div class="no-print max-w-[194mm] mx-auto mb-3 flex items-center justify-between bg-slate-800 text-white px-4 py-2 rounded-lg text-xs">
        <span class="font-bold">PREVIEW CETAK — FORM LAPORAN KERJA RANGKAI LILIN</span>
        <div class="flex items-center gap-2">
            <button type="button" onclick="window.print()" class="bg-emerald-600 hover:bg-emerald-700 px-3 py-1 rounded font-bold">Cetak</button>
            <button type="button" onclick="window.close()" class="bg-slate-600 hover:bg-slate-700 px-3 py-1 rounded font-bold">Tutup</button>
        </div>
    </div>

    <div class="print-wrapper">
        <div class="w-[194mm] max-w-full mx-auto bg-white p-4 shadow-sm border border-slate-200 print:border-none print:shadow-none print:w-[194mm] print:p-0">
            <div class="print-form-page">
                @if($draftMode)
                    <div class="draft-watermark">
                        <div class="draft-watermark__content">
                            <span class="draft-watermark__title">DRAFT</span>
                            <span class="draft-watermark__subtitle">BELUM DITERBITKAN - JANGAN DIGUNAKAN SEBAGAI PERINTAH PRODUKSI</span>
                        </div>
                    </div>
                @endif

                <div class="text-center mb-2 border-b border-black pb-1">
                    <h1 class="text-base font-extrabold uppercase tracking-wider">FORM LAPORAN KERJA RANGKAI LILIN</h1>
                </div>

                <!-- Header Metadata & Handwriting Fields -->
                <div class="grid grid-cols-4 gap-2 mb-2 text-xs border border-black p-2 font-bold">
                    <div>
                        <p class="text-[9px] text-slate-500 uppercase print:text-black">NO. DOKUMEN</p>
                        <p class="font-mono text-sm">{{ $printOrder->print_order_number }}</p>
                    </div>
                    <div>
                        <p class="text-[9px] text-slate-500 uppercase print:text-black">TANGGAL PERINTAH</p>
                        <p class="text-sm">{{ $printOrder->scheduled_date->format('d/m/Y') }}</p>
                    </div>
                    <div class="col-span-2 grid grid-cols-2 gap-1 border-l border-black pl-2">
                        <div class="flex items-center gap-1">
                            <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">MESIN :</span>
                            <span class="border-b border-black flex-1 h-4"></span>
                        </div>
                        <div class="flex items-center gap-1">
                            <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">SHIFT :</span>
                            <span class="border-b border-black flex-1 h-4"></span>
                        </div>
                        <div class="flex items-center gap-1">
                            <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">HARI :</span>
                            <span class="border-b border-black flex-1 h-4"></span>
                        </div>
                        <div class="flex items-center gap-1">
                            <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">TGL AKTUAL :</span>
                            <span class="border-b border-black flex-1 h-4"></span>
                        </div>
                    </div>
                </div>

                <!-- Grouped Table -->
                <table class="rangkai-table border border-black mb-2">
                    <colgroup>
                        <col style="width: 6mm;">
                        <col style="width: 19mm;">
                        <col style="width: 34mm;">
                        <col style="width: 12mm;">
                        <col style="width: 11mm;">
                        <col style="width: 13mm;">
                        <col style="width: 12mm;">
                        <col style="width: 13mm;">
                        <col style="width: 14mm;">
                        <col style="width: 14mm;">
                        <col style="width: 9mm;">
                        <col style="width: 13mm;">
                        <col style="width: 12mm;">
                        <col style="width: 12mm;">
                    </colgroup>
                    <thead>
                        <tr class="bg-slate-100 text-black border-b border-black font-bold uppercase text-center">
                            <th class="border border-black">NO</th>
                            <th class="border border-black">KODE<br>PRODUKSI</th>
                            <th class="border border-black text-left">NAMA<br>PRODUK</th>
                            <th class="border border-black">UKURAN</th>
                            <th class="border border-black">BERAT<br>(KG)</th>
                            <th class="border border-black">QTY<br>PRODUKSI</th>
                            <th class="border border-black">ISI PER<br>TANJEK</th>
                            <th class="border border-black">ESTIMASI<br>RANGKAI</th>
                            <th class="border border-black">TOTAL<br>BERAT<br>(KG)</th>
                            <th class="border border-black">TOTAL<br>BRUTO<br>(KG)</th>
                            <th class="border border-black">AISI</th>
                            <th class="border border-black">INIT<br>CUST</th>
                            <th class="border border-black">HASIL</th>
                            <th class="border border-black">RUSAK</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rackGroups as $group)
                            <tr class="rack-group-header {{ $group['is_unassigned'] ? 'is-unassigned' : '' }}">
                                <td colspan="14" class="border border-black uppercase tracking-wide">
                                    {{ $group['label'] }}
                                </td>
                            </tr>
                            @foreach($group['rows'] as $idx => $row)
                                @php $line = $row['line']; @endphp
                                <tr class="h-6">
                                    <td class="border border-black text-center font-bold">{{ $idx + 1 }}</td>
                                    <td class="border border-black font-mono text-center whitespace-nowrap">{{ $row['kode_produksi'] }}</td>
                                    <td class="border border-black font-bold">{{ $line->item_name }}</td>
                                    <td class="border border-black text-center font-mono">{{ $line->size ?: '-' }}</td>
                                    <td class="border border-black text-right font-mono">
                                        @if($row['weight_valid'])
                                            {{ number_format($row['unit_weight'], 2) }}
                                        @elseif(! $row['has_weight'])
                                            <span class="text-[5.5pt] text-rose-700 font-bold">BERAT TIDAK TERSEDIA</span>
                                        @else
                                            <span class="text-[5.5pt] text-rose-700 font-bold">BERAT TIDAK VALID</span>
                                        @endif
                                    </td>
                                    <td class="border border-black text-center font-bold qty-produksi-filled">{{ number_format($row['qty_ordered']) }}</td>
                                    <td class="border border-black text-center font-mono">{{ $row['isi_per_tanjek'] !== null ? number_format($row['isi_per_tanjek']) : '-' }}</td>
                                    <td class="border border-black text-right font-mono">{{ $row['estimasi_rangkai_display'] }}</td>
                                    <td class="border border-black text-right font-mono">{{ $row['line_total_weight'] !== null ? number_format(round($row['line_total_weight'], 2), 2) : '-' }}</td>
                                    <td class="border border-black text-right font-mono">
                                        @if($row['line_bruto'] !== null)
                                            {{ number_format(round($row['line_bruto'], 2), 2) }}
                                        @elseif($row['scope_key'] === 'UNKNOWN')
                                            <span class="text-[5.5pt] text-rose-700 font-bold">UNKNOWN</span>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="border border-black text-center font-mono">{{ $line->aisi ?: '-' }}</td>
                                    <td class="border border-black text-center uppercase font-bold">{{ $line->customer ?: '-' }}</td>
                                    <td class="border border-black text-right font-mono font-bold">{{ $row['hasil_good_display'] }}</td>
                                    <td class="border border-black text-center"></td>
                                </tr>
                            @endforeach
                            <tr class="rack-subtotal-row">
                                <td colspan="5" class="border border-black text-right uppercase">SUBTOTAL {{ $group['label'] }}</td>
                                <td class="border border-black text-center font-mono">{{ number_format($group['subtotal_qty']) }}</td>
                                <td class="border border-black"></td>
                                <td class="border border-black text-right font-mono">{{ $group['subtotal_estimasi_display'] }}</td>
                                <td class="border border-black text-right font-mono">{{ $group['subtotal_weight_display'] }}</td>
                                <td class="border border-black text-right font-mono">{{ $group['subtotal_bruto_display'] }}</td>
                                <td colspan="4" class="border border-black"></td>
                            </tr>
                        @endforeach
                        <tr class="bg-slate-200 font-extrabold text-[8.5pt]">
                            <td colspan="5" class="border border-black text-right uppercase">TOTAL KESELURUHAN</td>
                            <td class="border border-black text-center font-mono">{{ number_format($grandTotalQty) }}</td>
                            <td class="border border-black"></td>
                            <td class="border border-black text-right font-mono">{{ $grandTotalEstimasiDisplay }}</td>
                            <td class="border border-black text-right font-mono">{{ $grandTotalWeightDisplay }}</td>
                            <td class="border border-black text-right font-mono">{{ $grandTotalBrutoDisplay }}</td>
                            <td colspan="4" class="border border-black"></td>
                        </tr>
                    </tbody>
                </table>

                @if(($problematicCount ?? 0) > 0)
                    <div class="mb-1.5 px-2 py-1 border border-rose-400 bg-rose-50 text-[8px] font-bold text-rose-800">
                        ESTIMASI BELUM LENGKAP: {{ $problematicCount }} item bermasalah ({{ implode(', ', $incompleteReasons) }}) tidak dihitung dalam Total Bruto.
                    </div>
                @endif

                @if($grandMissingEstimasi > 0)
                    <div class="mb-2 px-2 py-1 border border-amber-400 bg-amber-50 text-[8px] font-bold text-amber-900">
                        * Estimasi Rangkai belum lengkap karena terdapat {{ $grandMissingEstimasi }} item tanpa Isi per Tanjek.
                    </div>
                @endif

                @if(!empty($parentOutcomeRefs))
                    <div class="mb-2 border border-slate-400 p-2 bg-slate-50 text-[7.5pt]">
                        <div class="font-bold uppercase text-[7.5pt] mb-1">Referensi Hasil Cetak Aktual (Tingkat Parent — Tidak Digandakan ke Tiap Rak)</div>
                        <table class="w-full border-collapse border border-slate-400 text-[7pt]">
                            <thead>
                                <tr class="bg-slate-200 font-bold">
                                    <th class="border border-slate-400 px-1.5 py-0.5 text-left">Kode Produksi</th>
                                    <th class="border border-slate-400 px-1.5 py-0.5 text-left">Nama Produk</th>
                                    <th class="border border-slate-400 px-1.5 py-0.5 text-left">Alokasi Rak</th>
                                    <th class="border border-slate-400 px-1.5 py-0.5 text-right">Qty Parent</th>
                                    <th class="border border-slate-400 px-1.5 py-0.5 text-right">Hasil Good Aktual (Parent)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($parentOutcomeRefs as $ref)
                                    <tr>
                                        <td class="border border-slate-400 px-1.5 py-0.5 font-mono font-bold">{{ $ref['kode_produksi'] }}</td>
                                        <td class="border border-slate-400 px-1.5 py-0.5">{{ $ref['item_name'] }}</td>
                                        <td class="border border-slate-400 px-1.5 py-0.5 font-mono">{{ $ref['racks'] }}</td>
                                        <td class="border border-slate-400 px-1.5 py-0.5 text-right font-mono">{{ number_format($ref['qty_ordered']) }}</td>
                                        <td class="border border-slate-400 px-1.5 py-0.5 text-right font-mono font-bold">{{ number_format($ref['hasil_good']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <!-- Signatures -->
                <div class="grid grid-cols-2 text-center text-xs font-bold mt-4 gap-8">
                    <div>
                        <p class="mb-8">Supervisor (SPV)</p>
                        <div class="border-t border-black w-40 mx-auto"></div>
                        <p class="text-[9px] font-normal mt-0.5">( Nama Terang )</p>
                    </div>
                    <div>
                        <p class="mb-8">Admin PPIC</p>
                        <div class="border-t border-black w-40 mx-auto text-slate-700"></div>
                        <p class="text-[9px] font-bold mt-0.5">{{ optional($printOrder->creator)->name }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
