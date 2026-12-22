<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perintah Cetak Lilin - {{ $printOrder->print_order_number }}</title>
    <script src="{{ asset('js/tailwindcss.js') }}"></script>
    @php
        $lines = $printOrder->lines;
        $lineCount = $lines->count();
        $isExpandedPrint = $lineCount > 10;
        $draftMode = $printOrder->status === 'DRAFT';
        $compactRowCount = 10;
        $expandedRowCount = 30;

        $v1ScopeFactors = [
            'FLANGE_STAINLESS' => ['bruto' => 1.20, 'netto' => 1.10],
            'FLANGE_BESI' => ['bruto' => 1.20, 'netto' => 1.10],
            'FITTING_STAINLESS' => ['bruto' => 1.45, 'netto' => 1.10],
        ];

        $printRows = [];
        $totalQtyProduksi = 0;
        $grandTotalWeight = 0.0;
        $grandTotalBruto = 0.0;
        $grandTotalNetto = 0.0;
        $totalEstimasiRangkai = 0.0;
        $validEstimasiCount = 0;
        $missingEstimasiCount = 0;
        $unknownCount = 0;
        $missingWeightCount = 0;
        $invalidWeightCount = 0;
        $problematicCount = 0;

        foreach ($lines as $line) {
            $plan = $line->productionPlan;
            $kodeProduksi = $plan?->code ?: ($line->code ?: '-');
            $qtyOrdered = max(0, (int) ($line->qty_ordered ?? 0));
            $qtyDisplay = (int) ($line->qty_outstanding ?? $qtyOrdered);
            $rawScope = strtoupper(trim((string) ($plan?->product_scope ?? '')));
            $scopeKey = isset($v1ScopeFactors[$rawScope]) ? $rawScope : 'UNKNOWN';

            $rawWeight = $plan?->weight;
            $hasWeight = $rawWeight !== null && $rawWeight !== '';
            $unitWeight = $hasWeight ? (float) $rawWeight : null;
            $weightValid = $hasWeight && $unitWeight > 0;

            if ($scopeKey === 'UNKNOWN') {
                $unknownCount++;
            }
            if (! $hasWeight) {
                $missingWeightCount++;
            } elseif (! $weightValid) {
                $invalidWeightCount++;
            }

            $lineTotalWeight = $weightValid ? ($qtyOrdered * $unitWeight) : null;
            $lineBruto = ($scopeKey !== 'UNKNOWN' && $weightValid)
                ? ($lineTotalWeight * $v1ScopeFactors[$scopeKey]['bruto'])
                : null;
            $lineNetto = ($scopeKey !== 'UNKNOWN' && $weightValid)
                ? ($lineTotalWeight * $v1ScopeFactors[$scopeKey]['netto'])
                : null;

            $totalQtyProduksi += $qtyDisplay;
            if ($lineTotalWeight !== null) {
                $grandTotalWeight += $lineTotalWeight;
            }
            if ($lineBruto !== null && $lineNetto !== null) {
                $grandTotalBruto += $lineBruto;
                $grandTotalNetto += $lineNetto;
            } else {
                $problematicCount++;
            }

            $isiPerTanjek = ($line->isi_per_tanjek !== null && (int) $line->isi_per_tanjek > 0)
                ? (int) $line->isi_per_tanjek
                : null;
            $estimasiRangkaiRaw = ($isiPerTanjek !== null && $qtyOrdered > 0)
                ? ($qtyOrdered / $isiPerTanjek)
                : null;
            $estimasiRangkaiDisplay = $estimasiRangkaiRaw !== null
                ? number_format($estimasiRangkaiRaw, 2, ',', '.')
                : '-';

            if ($estimasiRangkaiRaw !== null) {
                $totalEstimasiRangkai += $estimasiRangkaiRaw;
                $validEstimasiCount++;
            } else {
                $missingEstimasiCount++;
            }

            $printRows[] = [
                'line' => $line,
                'kode_produksi' => $kodeProduksi,
                'qty_display' => $qtyDisplay,
                'isi_per_tanjek' => $isiPerTanjek,
                'estimasi_rangkai_display' => $estimasiRangkaiDisplay,
                'has_weight' => $hasWeight,
                'weight_valid' => $weightValid,
                'unit_weight' => $unitWeight,
                'scope_key' => $scopeKey,
                'line_total_weight' => $lineTotalWeight,
                'line_bruto' => $lineBruto,
                'line_netto' => $lineNetto,
            ];
        }

        $incompleteReasons = [];
        if ($unknownCount > 0) $incompleteReasons[] = $unknownCount.' UNKNOWN';
        if ($missingWeightCount > 0) $incompleteReasons[] = $missingWeightCount.' BERAT TIDAK TERSEDIA';
        if ($invalidWeightCount > 0) $incompleteReasons[] = $invalidWeightCount.' BERAT TIDAK VALID';

        $totalEstimasiRangkaiDisplay = $validEstimasiCount === 0
            ? '-'
            : number_format($totalEstimasiRangkai, 2, ',', '.').($missingEstimasiCount > 0 ? '*' : '');
    @endphp
    <style>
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

        .print-page {
            position: relative;
        }

        .form1-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            font-size: 7pt;
        }

        .form1-table th {
            font-size: 6.5pt;
            line-height: 1.15;
            padding: 3px 2px;
            word-break: normal;
            overflow-wrap: normal;
        }

        .form1-table td {
            font-size: 7pt;
            line-height: 1.15;
            padding: 2px 3px;
        }

        .qty-produksi-filled {
            background-color: #D6D6D6 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        @if($isExpandedPrint)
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
            }

            .no-print {
                display: none !important;
            }

            .print-wrapper {
                display: block !important;
                width: 194mm !important;
            }

            .print-page {
                break-after: page;
                page-break-after: always;
                width: 194mm !important;
            }

            .print-page:last-child {
                break-after: auto;
                page-break-after: auto;
            }

            .print-page__content {
                display: block !important;
                width: 194mm !important;
            }
        }
        @else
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
            }
            .no-print {
                display: none !important;
            }
            .print-wrapper {
                display: block !important;
                width: 194mm !important;
            }
        }
        @endif

        body {
            font-family: 'Times New Roman', Times, serif;
            background-color: #f8fafc;
        }

        .print-wrapper {
            display: block;
        }
    </style>
</head>
<body class="p-4 bg-slate-50 print:bg-white print:p-0" onload="window.print()" data-print-layout="{{ $isExpandedPrint ? 'expanded' : 'compact' }}">

    <div class="print-wrapper">
        @if(! $isExpandedPrint)
            <div class="w-[194mm] max-w-full mx-auto bg-white p-4 shadow-sm border border-slate-200 print:border-none print:shadow-none print:w-[194mm] print:p-0">

                <!-- ========================================== -->
                <!-- FORM 1: FORM LAPORAN KERJA CETAK LILIN     -->
                <!-- ========================================== -->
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
                        <h1 class="text-base font-extrabold uppercase tracking-wider">FORM LAPORAN KERJA CETAK LILIN</h1>
                    </div>

                    <!-- Metadata & Handwriting Fields (Form 1) -->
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

                    <!-- Table Form 1 -->
                    <table class="form1-table border border-black mb-1.5">
                        <colgroup>
                            <col style="width: 6mm;">
                            <col style="width: 19mm;">
                            <col style="width: 31mm;">
                            <col style="width: 12mm;">
                            <col style="width: 10mm;">
                            <col style="width: 13mm;">
                            <col style="width: 12mm;">
                            <col style="width: 13mm;">
                            <col style="width: 14mm;">
                            <col style="width: 14mm;">
                            <col style="width: 9mm;">
                            <col style="width: 8mm;">
                            <col style="width: 13mm;">
                            <col style="width: 10mm;">
                            <col style="width: 10mm;">
                        </colgroup>
                        <thead>
                            <tr class="bg-slate-100 text-black border-b border-black font-bold uppercase text-center">
                                <th class="border border-black">NO</th>
                                <th class="border border-black">KODE<br>PRODUKSI</th>
                                <th class="border border-black text-left">NAMA<br>PRODUK</th>
                                <th class="border border-black">UKURAN</th>
                                <th class="border border-black">BERAT<br>(KG)</th>
                                <th class="border border-black">QTY<br>PRODUKSI</th>
                                <th class="border border-black">ISI<br>PER<br>TANJEK</th>
                                <th class="border border-black">ESTIMASI<br>RANGKAI</th>
                                <th class="border border-black">TOTAL<br>BERAT<br>(KG)</th>
                                <th class="border border-black">TOTAL<br>BRUTO<br>(KG)</th>
                                <th class="border border-black">AISI</th>
                                <th class="border border-black">LOGO</th>
                                <th class="border border-black">INIT<br>CUST</th>
                                <th class="border border-black">HASIL</th>
                                <th class="border border-black">RUSAK</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(array_slice($printRows, 0, $compactRowCount) as $index => $row)
                                @php $line = $row['line']; @endphp
                                <tr class="h-6">
                                    <td class="border border-black text-center font-bold">{{ $index + 1 }}</td>
                                    <td class="border border-black font-mono text-center whitespace-nowrap">{{ $row['kode_produksi'] }}</td>
                                    <td class="border border-black font-bold break-words">{{ $line->item_name }}</td>
                                    <td class="border border-black text-center font-mono break-words">{{ $line->size ?: '-' }}</td>
                                    <td class="border border-black text-right font-mono">
                                        @if($row['weight_valid'])
                                            {{ number_format($row['unit_weight'], 2) }}
                                        @elseif(! $row['has_weight'])
                                            <span class="text-[6pt] text-rose-700 font-bold">BERAT TIDAK TERSEDIA</span>
                                        @else
                                            <span class="text-[6pt] text-rose-700 font-bold">BERAT TIDAK VALID</span>
                                        @endif
                                    </td>
                                    @php $hasQtyValue = $row['qty_display'] !== null && $row['qty_display'] !== '' && is_numeric($row['qty_display']); @endphp
                                    <td class="border border-black text-center font-bold {{ $hasQtyValue ? 'qty-produksi-filled' : '' }}">{{ $hasQtyValue ? number_format($row['qty_display']) : '' }}</td>
                                    <td class="border border-black text-center font-mono">{{ $row['isi_per_tanjek'] !== null ? number_format($row['isi_per_tanjek']) : '-' }}</td>
                                    <td class="border border-black text-right font-mono">{{ $row['estimasi_rangkai_display'] }}</td>
                                    <td class="border border-black text-right font-mono">{{ $row['line_total_weight'] !== null ? number_format(round($row['line_total_weight'], 2), 2) : '-' }}</td>
                                    <td class="border border-black text-right font-mono">
                                        @if($row['line_bruto'] !== null)
                                            {{ number_format(round($row['line_bruto'], 2), 2) }}
                                        @elseif($row['scope_key'] === 'UNKNOWN')
                                            <span class="text-[6pt] text-rose-700 font-bold">UNKNOWN</span>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="border border-black text-center font-mono break-words">{{ $line->aisi ?: '-' }}</td>
                                    <td class="border border-black text-center"></td>
                                    <td class="border border-black text-center uppercase font-bold break-words">{{ $line->customer ?: '-' }}</td>
                                    <td class="border border-black text-center"></td>
                                    <td class="border border-black text-center"></td>
                                </tr>
                            @endforeach
                            @for($i = $lineCount; $i < $compactRowCount; $i++)
                                <tr class="h-6">
                                    <td class="border border-black px-1 py-0.5 text-center font-bold text-slate-300">{{ $i + 1 }}</td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                    <td class="border border-black px-1 py-0.5"></td>
                                </tr>
                            @endfor
                            <tr class="bg-slate-100 font-extrabold text-[9px]">
                                <td colspan="5" class="border border-black px-1.5 py-1 text-right uppercase">TOTAL</td>
                                <td class="border border-black px-1 py-1 text-center"><span>{{ number_format($totalQtyProduksi) }}</span></td>
                                <td class="border border-black px-1 py-1"></td>
                                <td class="border border-black px-1 py-1 text-right font-mono">{{ $totalEstimasiRangkaiDisplay }}</td>
                                <td class="border border-black px-1 py-1 text-right font-mono">{{ number_format(round($grandTotalWeight, 2), 2) }}</td>
                                <td class="border border-black px-1 py-1 text-right font-mono">{{ number_format(round($grandTotalBruto, 2), 2) }}</td>
                                <td colspan="5" class="border border-black px-1 py-1"></td>
                            </tr>
                        </tbody>
                    </table>
                    @if($problematicCount > 0)
                        <div class="mb-1.5 px-2 py-1 border border-rose-400 bg-rose-50 text-[8px] font-bold text-rose-800">
                            ESTIMASI BELUM LENGKAP: {{ $problematicCount }} item bermasalah ({{ implode(', ', $incompleteReasons) }}) tidak dihitung dalam Total Bruto/Netto.
                        </div>
                    @endif

                    <!-- Signatures (Form 1) -->
                    <div class="grid grid-cols-3 text-center text-xs font-bold mt-2">
                        <div>
                            <p class="mb-6">Operator Cetak Lilin</p>
                            <div class="border-t border-black w-32 mx-auto"></div>
                            <p class="text-[9px] font-normal mt-0.5">( Nama Terang )</p>
                        </div>
                        <div>
                            <p class="mb-6">Supervisor (SPV)</p>
                            <div class="border-t border-black w-32 mx-auto"></div>
                            <p class="text-[9px] font-normal mt-0.5">( Nama Terang )</p>
                        </div>
                        <div>
                            <p class="mb-6">Admin PPIC</p>
                            <div class="border-t border-black w-32 mx-auto text-slate-700"></div>
                            <p class="text-[9px] font-bold mt-0.5">{{ optional($printOrder->creator)->name }}</p>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- DIVIDER                                    -->
                <!-- ========================================== -->
                <div class="border-t border-dashed border-black my-3"></div>

                <!-- ========================================== -->
                <!-- FORM 2: FORM SETTING MESIN CETAK           -->
                <!-- ========================================== -->
                <div class="print-form-page">
                    @if($draftMode)
                        <div class="draft-watermark">
                            <div class="draft-watermark__content">
                                <span class="draft-watermark__title">DRAFT</span>
                                <span class="draft-watermark__subtitle">BELUM DITERBITKAN - JANGAN DIGUNAKAN SEBAGAI PERINTAH PRODUKSI</span>
                            </div>
                        </div>
                    @endif

                    <div class="text-center mb-2">
                        <h1 class="text-base font-extrabold uppercase tracking-wider">FORM SETTING MESIN CETAK</h1>
                    </div>

                    <!-- Metadata & Handwriting Fields (Form 2) -->
                    <div class="grid grid-cols-5 gap-2 mb-2 text-xs border border-black p-2 font-bold">
                        <div>
                            <p class="text-[9px] text-slate-500 uppercase print:text-black">NO. DOKUMEN</p>
                            <p class="font-mono text-sm leading-none mt-0.5">{{ $printOrder->print_order_number }}</p>
                        </div>
                        <div>
                            <p class="text-[9px] text-slate-500 uppercase print:text-black">TANGGAL PERINTAH</p>
                            <p class="text-sm leading-none mt-0.5">{{ $printOrder->scheduled_date->format('d/m/Y') }}</p>
                        </div>
                        <div class="col-span-3 grid grid-cols-3 gap-1 border-l border-black pl-2">
                            <div class="flex items-center gap-1">
                                <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">NAMA OPERATOR :</span>
                                <span class="border-b border-black flex-1 h-4"></span>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">MESIN :</span>
                                <span class="border-b border-black flex-1 h-4"></span>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">TANGGAL :</span>
                                <span class="border-b border-black flex-1 h-4"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Table Form 2 -->
                    <table class="w-full border-collapse border border-black text-xs mb-2 table-fixed">
                        <thead>
                            <tr class="bg-slate-100 text-black border-b border-black font-bold text-[8px] uppercase text-center leading-tight">
                                <th class="border border-black p-1 w-[4%]">NO</th>
                                <th class="border border-black p-1 w-[12%]">KODE</th>
                                <th class="border border-black p-1 text-left w-[28%]">ITEM</th>
                                <th class="border border-black p-1 w-[8%]">SIZE</th>
                                <th class="border border-black p-1 w-[7%]">TEMP. LILIN</th>
                                <th class="border border-black p-1 w-[6%]">PRESS 1</th>
                                <th class="border border-black p-1 w-[6%]">PRESS 2</th>
                                <th class="border border-black p-1 w-[6%]">COOLING</th>
                                <th class="border border-black p-1 w-[5%]">CLAMP</th>
                                <th class="border border-black p-1 w-[6%]">BONGKAR</th>
                                <th class="border border-black p-1 w-[7%]">HASIL CETAK</th>
                                <th class="border border-black p-1 w-[5%]">RUSAK</th>
                                <th class="border border-black p-1 w-[5%]">JAM AWAL</th>
                                <th class="border border-black p-1 w-[5%]">JAM AKHIR</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lines->take($compactRowCount) as $index => $line)
                                <tr class="h-6">
                                    <td class="border border-black p-1 text-center font-bold">{{ $index + 1 }}</td>
                                    <td class="border border-black p-1 font-mono text-center break-all text-[9px] leading-tight">{{ $line->code ?: '-' }}</td>
                                    <td class="border border-black p-1 font-bold leading-tight break-words text-[10px]">{{ $line->item_name }}</td>
                                    <td class="border border-black p-1 text-center font-mono break-words text-[9px] leading-tight">{{ $line->size ?: '-' }}</td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                    <td class="border border-black p-1 text-center"></td>
                                </tr>
                            @endforeach
                            @for($i = $lineCount; $i < $compactRowCount; $i++)
                                <tr class="h-6">
                                    <td class="border border-black p-1 text-center font-bold text-slate-300">{{ $i + 1 }}</td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                    <td class="border border-black p-1"></td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>

                    <!-- Form 2 Bottom: Kendala & TTD Operator -->
                    <div class="grid grid-cols-3 gap-2 mt-2 text-xs">
                        <div class="col-span-2 border border-black p-1.5 h-16 relative">
                            <span class="text-[9px] text-slate-500 uppercase font-bold absolute top-1 left-2">KENDALA :</span>
                        </div>
                        <div class="border border-black p-1.5 h-16 flex flex-col justify-between text-center font-bold">
                            <span class="text-[9px] text-slate-500 uppercase font-bold block">Tanda Tangan Operator</span>
                            <div class="border-t border-dashed border-black w-24 mx-auto mb-1"></div>
                        </div>
                    </div>
                </div>
            </div>
        @else
            <div class="print-page">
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
                            <h1 class="text-base font-extrabold uppercase tracking-wider">FORM LAPORAN KERJA CETAK LILIN</h1>
                        </div>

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

                        <table class="form1-table border border-black mb-1.5">
                            <colgroup>
                                <col style="width: 6mm;">
                                <col style="width: 19mm;">
                                <col style="width: 31mm;">
                                <col style="width: 12mm;">
                                <col style="width: 10mm;">
                                <col style="width: 13mm;">
                                <col style="width: 12mm;">
                                <col style="width: 13mm;">
                                <col style="width: 14mm;">
                                <col style="width: 14mm;">
                                <col style="width: 9mm;">
                                <col style="width: 8mm;">
                                <col style="width: 13mm;">
                                <col style="width: 10mm;">
                                <col style="width: 10mm;">
                            </colgroup>
                            <thead>
                                <tr class="bg-slate-100 text-black border-b border-black font-bold uppercase text-center">
                                    <th class="border border-black">NO</th>
                                    <th class="border border-black">KODE<br>PRODUKSI</th>
                                    <th class="border border-black text-left">NAMA<br>PRODUK</th>
                                    <th class="border border-black">UKURAN</th>
                                    <th class="border border-black">BERAT<br>(KG)</th>
                                    <th class="border border-black">QTY<br>PRODUKSI</th>
                                    <th class="border border-black">ISI<br>PER<br>TANJEK</th>
                                    <th class="border border-black">ESTIMASI<br>RANGKAI</th>
                                    <th class="border border-black">TOTAL<br>BERAT<br>(KG)</th>
                                    <th class="border border-black">TOTAL<br>BRUTO<br>(KG)</th>
                                    <th class="border border-black">AISI</th>
                                    <th class="border border-black">LOGO</th>
                                    <th class="border border-black">INIT<br>CUST</th>
                                    <th class="border border-black">HASIL</th>
                                    <th class="border border-black">RUSAK</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($printRows as $index => $row)
                                    @php $line = $row['line']; @endphp
                                    <tr class="h-6">
                                        <td class="border border-black text-center font-bold">{{ $index + 1 }}</td>
                                        <td class="border border-black font-mono text-center whitespace-nowrap">{{ $row['kode_produksi'] }}</td>
                                        <td class="border border-black font-bold break-words">{{ $line->item_name }}</td>
                                        <td class="border border-black text-center font-mono break-words">{{ $line->size ?: '-' }}</td>
                                        <td class="border border-black text-right font-mono">
                                            @if($row['weight_valid'])
                                                {{ number_format($row['unit_weight'], 2) }}
                                            @elseif(! $row['has_weight'])
                                                <span class="text-[6pt] text-rose-700 font-bold">BERAT TIDAK TERSEDIA</span>
                                            @else
                                                <span class="text-[6pt] text-rose-700 font-bold">BERAT TIDAK VALID</span>
                                            @endif
                                        </td>
                                        @php $hasQtyValue = $row['qty_display'] !== null && $row['qty_display'] !== '' && is_numeric($row['qty_display']); @endphp
                                        <td class="border border-black text-center font-bold {{ $hasQtyValue ? 'qty-produksi-filled' : '' }}">{{ $hasQtyValue ? number_format($row['qty_display']) : '' }}</td>
                                        <td class="border border-black text-center font-mono">{{ $row['isi_per_tanjek'] !== null ? number_format($row['isi_per_tanjek']) : '-' }}</td>
                                        <td class="border border-black text-right font-mono">{{ $row['estimasi_rangkai_display'] }}</td>
                                        <td class="border border-black text-right font-mono">{{ $row['line_total_weight'] !== null ? number_format(round($row['line_total_weight'], 2), 2) : '-' }}</td>
                                        <td class="border border-black text-right font-mono">
                                            @if($row['line_bruto'] !== null)
                                                {{ number_format(round($row['line_bruto'], 2), 2) }}
                                            @elseif($row['scope_key'] === 'UNKNOWN')
                                                <span class="text-[6pt] text-rose-700 font-bold">UNKNOWN</span>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td class="border border-black text-center font-mono break-words">{{ $line->aisi ?: '-' }}</td>
                                        <td class="border border-black text-center"></td>
                                        <td class="border border-black text-center uppercase font-bold break-words">{{ $line->customer ?: '-' }}</td>
                                        <td class="border border-black text-center"></td>
                                        <td class="border border-black text-center"></td>
                                    </tr>
                                @endforeach
                                @for($i = $lineCount; $i < $expandedRowCount; $i++)
                                    <tr class="h-6">
                                        <td class="border border-black px-1 py-0.5 text-center font-bold text-slate-300">{{ $i + 1 }}</td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                        <td class="border border-black px-1 py-0.5"></td>
                                    </tr>
                                @endfor
                                <tr class="bg-slate-100 font-extrabold text-[9px]">
                                    <td colspan="5" class="border border-black px-1.5 py-1 text-right uppercase">TOTAL</td>
                                    <td class="border border-black px-1 py-1 text-center"><span>{{ number_format($totalQtyProduksi) }}</span></td>
                                    <td class="border border-black px-1 py-1"></td>
                                    <td class="border border-black px-1 py-1 text-right font-mono">{{ $totalEstimasiRangkaiDisplay }}</td>
                                    <td class="border border-black px-1 py-1 text-right font-mono">{{ number_format(round($grandTotalWeight, 2), 2) }}</td>
                                    <td class="border border-black px-1 py-1 text-right font-mono">{{ number_format(round($grandTotalBruto, 2), 2) }}</td>
                                    <td colspan="5" class="border border-black px-1 py-1"></td>
                                </tr>
                            </tbody>
                        </table>
                        @if($problematicCount > 0)
                            <div class="mb-1.5 px-2 py-1 border border-rose-400 bg-rose-50 text-[8px] font-bold text-rose-800">
                                ESTIMASI BELUM LENGKAP: {{ $problematicCount }} item bermasalah ({{ implode(', ', $incompleteReasons) }}) tidak dihitung dalam Total Bruto/Netto.
                            </div>
                        @endif

                        <div class="border border-black p-2 mb-2 text-xs min-h-[48px]">
                            <div class="text-[9px] text-slate-500 uppercase font-bold mb-1">KETERANGAN / CATATAN :</div>
                            <div class="min-h-[24px]"></div>
                        </div>

                        <div class="grid grid-cols-3 text-center text-xs font-bold mt-2">
                            <div>
                                <p class="mb-6">Operator Cetak Lilin</p>
                                <div class="border-t border-black w-32 mx-auto"></div>
                                <p class="text-[9px] font-normal mt-0.5">( Nama Terang )</p>
                            </div>
                            <div>
                                <p class="mb-6">Supervisor (SPV)</p>
                                <div class="border-t border-black w-32 mx-auto"></div>
                                <p class="text-[9px] font-normal mt-0.5">( Nama Terang )</p>
                            </div>
                            <div>
                                <p class="mb-6">Admin PPIC</p>
                                <div class="border-t border-black w-32 mx-auto text-slate-700"></div>
                                <p class="text-[9px] font-bold mt-0.5">{{ optional($printOrder->creator)->name }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="print-page">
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

                        <div class="text-center mb-2">
                            <h1 class="text-base font-extrabold uppercase tracking-wider">FORM SETTING MESIN CETAK</h1>
                        </div>

                        <div class="grid grid-cols-5 gap-2 mb-2 text-xs border border-black p-2 font-bold">
                            <div>
                                <p class="text-[9px] text-slate-500 uppercase print:text-black">NO. DOKUMEN</p>
                                <p class="font-mono text-sm leading-none mt-0.5">{{ $printOrder->print_order_number }}</p>
                            </div>
                            <div>
                                <p class="text-[9px] text-slate-500 uppercase print:text-black">TANGGAL PERINTAH</p>
                                <p class="text-sm leading-none mt-0.5">{{ $printOrder->scheduled_date->format('d/m/Y') }}</p>
                            </div>
                            <div class="col-span-3 grid grid-cols-3 gap-1 border-l border-black pl-2">
                                <div class="flex items-center gap-1">
                                    <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">NAMA OPERATOR :</span>
                                    <span class="border-b border-black flex-1 h-4"></span>
                                </div>
                                <div class="flex items-center gap-1">
                                    <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">MESIN :</span>
                                    <span class="border-b border-black flex-1 h-4"></span>
                                </div>
                                <div class="flex items-center gap-1">
                                    <span class="text-[9px] text-slate-500 uppercase print:text-black shrink-0">TANGGAL :</span>
                                    <span class="border-b border-black flex-1 h-4"></span>
                                </div>
                            </div>
                        </div>

                        <table class="w-full border-collapse border border-black text-xs mb-2 table-fixed">
                            <thead>
                                <tr class="bg-slate-100 text-black border-b border-black font-bold text-[8px] uppercase text-center leading-tight">
                                    <th class="border border-black p-1 w-[4%]">NO</th>
                                    <th class="border border-black p-1 w-[12%]">KODE</th>
                                    <th class="border border-black p-1 text-left w-[28%]">ITEM</th>
                                    <th class="border border-black p-1 w-[8%]">SIZE</th>
                                    <th class="border border-black p-1 w-[7%]">TEMP. LILIN</th>
                                    <th class="border border-black p-1 w-[6%]">PRESS 1</th>
                                    <th class="border border-black p-1 w-[6%]">PRESS 2</th>
                                    <th class="border border-black p-1 w-[6%]">COOLING</th>
                                    <th class="border border-black p-1 w-[5%]">CLAMP</th>
                                    <th class="border border-black p-1 w-[6%]">BONGKAR</th>
                                    <th class="border border-black p-1 w-[7%]">HASIL CETAK</th>
                                    <th class="border border-black p-1 w-[5%]">RUSAK</th>
                                    <th class="border border-black p-1 w-[5%]">JAM AWAL</th>
                                    <th class="border border-black p-1 w-[5%]">JAM AKHIR</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($lines as $index => $line)
                                    <tr class="h-6">
                                        <td class="border border-black p-1 text-center font-bold">{{ $index + 1 }}</td>
                                        <td class="border border-black p-1 font-mono text-center break-all text-[9px] leading-tight">{{ $line->code ?: '-' }}</td>
                                        <td class="border border-black p-1 font-bold leading-tight break-words text-[10px]">{{ $line->item_name }}</td>
                                        <td class="border border-black p-1 text-center font-mono break-words text-[9px] leading-tight">{{ $line->size ?: '-' }}</td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                        <td class="border border-black p-1 text-center"></td>
                                    </tr>
                                @endforeach
                                @for($i = $lineCount; $i < $expandedRowCount; $i++)
                                    <tr class="h-6">
                                        <td class="border border-black p-1 text-center font-bold text-slate-300">{{ $i + 1 }}</td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                        <td class="border border-black p-1"></td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>

                        <div class="grid grid-cols-3 gap-2 mt-2 text-xs">
                            <div class="col-span-2 border border-black p-1.5 h-16 relative">
                                <span class="text-[9px] text-slate-500 uppercase font-bold absolute top-1 left-2">KENDALA :</span>
                            </div>
                            <div class="border border-black p-1.5 h-16 flex flex-col justify-between text-center font-bold">
                                <span class="text-[9px] text-slate-500 uppercase font-bold block">Tanda Tangan Operator</span>
                                <div class="border-t border-dashed border-black w-24 mx-auto mb-1"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <!-- Print control bar for screen viewing -->
    <div class="no-print fixed bottom-6 left-1/2 -translate-x-1/2 flex gap-3 shadow-lg p-3 bg-white border border-slate-200 rounded-xl z-50">
        <button onclick="window.print()" class="bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold py-2 px-6 rounded-lg shadow transition-all">
            <i class="fas fa-print mr-1"></i> Cetak Ulang
        </button>
        <button onclick="window.close()" class="bg-slate-600 hover:bg-slate-700 text-white text-sm font-bold py-2 px-6 rounded-lg shadow transition-all">
            Tutup
        </button>
    </div>

    <link rel="stylesheet" href="{{ asset('css/all.min.css') }}">
</body>
</html>
