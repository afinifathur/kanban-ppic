<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KITIR PRODUKSI FITTING (LEGACY STOCK) - {{ $travelerNumber }}</title>
    <script src="{{ asset('js/tailwindcss.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('css/all.min.css') }}">
    <style>
        @page {
            size: A4 landscape;
            margin: 6mm 8mm;
        }

        body {
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #f1f5f9;
            color: #000;
            margin: 0;
            padding: 0;
        }

        .sheet-container {
            width: 281mm;
            min-height: 196mm;
            margin: 15px auto;
            background: #fff;
            padding: 32mm 5mm 16mm 5mm;
            box-sizing: border-box;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }

        .kitir-border {
            border: 2px solid #000;
        }

        .border-b-black-solid {
            border-bottom: 1.5px solid #000;
        }

        .border-r-black-solid {
            border-right: 1.5px solid #000;
        }

        .process-row {
            height: 14mm;
        }

        .item-name-wrap {
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        @media print {
            body {
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .sheet-container {
                width: 100% !important;
                height: 100% !important;
                min-height: 196mm !important;
                margin: 0 !important;
                padding: 32mm 0 0 0 !important;
                box-shadow: none !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                display: block !important;
            }

            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body class="antialiased">

    <!-- Screen Action Floating Controls -->
    <div class="no-print fixed top-4 right-4 z-50 flex items-center gap-2 bg-slate-900/90 text-white p-2.5 rounded-xl shadow-xl backdrop-blur-sm border border-slate-700">
        <a href="{{ route('fitting.legacy-stock.show', $stock) }}" class="bg-slate-700 hover:bg-slate-600 text-white font-bold text-xs px-3 py-2 rounded-lg transition flex items-center gap-1.5">
            <i class="fas fa-arrow-left"></i> Detail Stok
        </a>
        <a href="{{ route('fitting.legacy-stock.print-sticker', $stock) }}" target="_blank" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs px-3 py-2 rounded-lg transition flex items-center gap-1.5">
            <i class="fas fa-tag"></i> Cetak Stiker Keranjang
        </a>
        <button type="button" onclick="window.print()" class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-black text-xs px-4 py-2 rounded-lg transition flex items-center gap-1.5 shadow">
            <i class="fas fa-print"></i> Cetak Kitir (A4 Landscape)
        </button>
    </div>

    <!-- Printable A4 Landscape Sheet -->
    <div class="sheet-container">
        <div class="kitir-border bg-white">

            <!-- 1. Header Section -->
            <div class="grid grid-cols-12 border-b-black-solid">
                <div class="col-span-3 p-1.5 px-3 flex items-center justify-between border-r-black-solid">
                    <span class="text-2xl font-black tracking-wider text-black leading-none">PERONI</span>
                    <span class="px-2 py-0.5 rounded bg-amber-300 border border-black text-[9px] font-black uppercase tracking-wider text-black">LEGACY STOCK</span>
                </div>

                <div class="col-span-6 p-1.5 text-center flex items-center justify-center border-r-black-solid bg-slate-50/50">
                    <span class="text-2xl font-black tracking-widest text-black uppercase leading-none">KITIR PRODUKSI - FITTING</span>
                </div>

                <div class="col-span-3 p-1.5 px-3 flex items-center justify-end text-[10px] font-mono leading-none gap-3">
                    <div><span class="text-slate-500 font-sans font-bold text-[9px]">TGL CETAK :</span> <strong class="text-black">{{ now()->format('d-m-Y') }}</strong></div>
                    <div><span class="text-slate-500 font-sans font-bold text-[9px]">JAM :</span> <strong class="text-black">{{ now()->format('H:i') }} WIB</strong></div>
                </div>
            </div>

            <!-- 2. Product Information Section (Customer | Kode Produksi | Qty) -->
            <div class="grid grid-cols-12 border-b-black-solid bg-slate-50/40 items-center">
                <div class="col-span-4 p-2 px-3 border-r-black-solid flex items-center overflow-hidden">
                    <span class="text-[11px] font-black uppercase tracking-wider text-slate-600 mr-2 shrink-0">CUSTOMER :</span>
                    <span class="font-black text-base text-black uppercase truncate">{{ $stock->productionPlan?->customer ?: '-' }}</span>
                </div>

                <div class="col-span-4 p-2 px-3 border-r-black-solid flex items-center overflow-hidden">
                    <span class="text-[11px] font-black uppercase tracking-wider text-slate-600 mr-2 shrink-0">KODE PRODUKSI :</span>
                    <span class="font-mono font-black text-base text-black uppercase tracking-wider truncate">{{ $stock->production_code ?: '-' }}</span>
                </div>

                <div class="col-span-4 p-2 px-3 flex items-center">
                    <span class="text-[11px] font-black uppercase tracking-wider text-slate-600 mr-2 shrink-0">QTY :</span>
                    <span class="font-mono font-black text-xl text-black whitespace-nowrap">{{ number_format($stock->qty) }} PCS</span>
                </div>
            </div>

            <!-- 2b. Legacy Metadata Strip (AISI | Size | Line | Tgl Opname | Tgl Cor Aktual) -->
            <div class="grid grid-cols-12 border-b-black-solid bg-white text-[10px]">
                <div class="col-span-2 p-1.5 px-3 border-r-black-solid flex items-center gap-1.5">
                    <span class="font-black uppercase text-slate-600">AISI :</span>
                    <span class="font-mono font-black text-black">{{ $stock->aisi ?: '-' }}</span>
                </div>
                <div class="col-span-2 p-1.5 px-3 border-r-black-solid flex items-center gap-1.5">
                    <span class="font-black uppercase text-slate-600">SIZE :</span>
                    <span class="font-mono font-black text-black">{{ $stock->size ?: '-' }}</span>
                </div>
                <div class="col-span-2 p-1.5 px-3 border-r-black-solid flex items-center gap-1.5">
                    <span class="font-black uppercase text-slate-600">LINE :</span>
                    <span class="font-mono font-black text-black">Line {{ $stock->line_number }}</span>
                </div>
                <div class="col-span-3 p-1.5 px-3 border-r-black-solid flex items-center gap-1.5">
                    <span class="font-black uppercase text-slate-600">TGL OPNAME :</span>
                    <span class="font-mono font-black text-black">{{ $stock->opname_date ? $stock->opname_date->format('d/m/Y') : '-' }}</span>
                </div>
                <div class="col-span-3 p-1.5 px-3 flex items-center gap-1.5">
                    <span class="font-black uppercase text-slate-600">TGL COR AKTUAL :</span>
                    <span class="font-mono font-black text-black">{{ $stock->actual_cast_date ? $stock->actual_cast_date->format('d/m/Y') : '-' }}</span>
                </div>
            </div>

            <!-- 3. Main Section: Left Panel (Heat/Barcode/Item/KTR) & Right Panel (6-Row Process Table) -->
            <div class="flex flex-row w-full items-stretch">

                <!-- Left Panel -->
                <div class="w-[82mm] shrink-0 border-r-black-solid p-2.5 flex flex-col justify-between bg-white">
                    <div>
                        <div class="text-[10px] font-black uppercase tracking-wider text-slate-600 leading-none">HEAT NUMBER :</div>
                        <div class="font-mono font-black text-3xl tracking-wider text-black my-1 leading-none">
                            {{ $stock->heat_number }}
                        </div>
                        <div class="text-[9px] font-mono text-slate-700 leading-snug border-b border-slate-200 pb-1 mb-2">
                            No. Stok : {{ $stock->stock_number }} | Asal : LEGACY STOCK
                        </div>

                        <div class="mb-2">
                            <div class="text-[11px] font-black uppercase tracking-wider text-slate-600 leading-none mb-1">NAMA ITEM :</div>
                            <div class="font-black text-lg text-black uppercase leading-tight item-name-wrap tracking-wide">
                                {{ $stock->item_name ?: '-' }}
                            </div>
                        </div>
                    </div>

                    <!-- Dual Machine-Readable Codes (QR Code Primary + Code 128 Backup) -->
                    <div class="grid grid-cols-12 gap-1.5 items-stretch pt-1">
                        <div class="col-span-6 bg-slate-50/80 border border-slate-300 rounded p-1 flex flex-col items-center justify-between">
                            <div class="text-[7.5px] font-sans font-black text-slate-500 uppercase tracking-wider leading-none text-center">PRIMARY SCAN</div>
                            <div class="w-full aspect-square flex items-center justify-center p-0.5 bg-white border border-slate-200 rounded my-0.5 [&>svg]:w-full [&>svg]:h-full [&>svg]:max-w-full [&>svg]:max-h-full">
                                {!! $qrCodeSvg !!}
                            </div>
                            <div class="text-[7px] font-mono font-bold text-slate-600 leading-none text-center">QR (ECC LEVEL H)</div>
                        </div>

                        <div class="col-span-6 flex flex-col justify-between gap-1">
                            <div class="bg-slate-50/80 border border-slate-300 rounded p-1">
                                <div class="text-[7.5px] font-sans font-bold text-slate-500 uppercase leading-none mb-0.5">KITIR NO :</div>
                                <div class="font-mono font-black text-black text-[9.5px] truncate leading-tight">{{ $travelerNumber }}</div>
                            </div>

                            <div class="bg-amber-50 border border-amber-300 rounded p-1">
                                <div class="text-[7.5px] font-sans font-bold text-amber-800 uppercase leading-none mb-0.5">PENANDA :</div>
                                <div class="font-mono font-black text-amber-950 text-[10px] truncate leading-tight">LEGACY STOCK</div>
                            </div>

                            <div class="bg-slate-50/80 border border-slate-300 rounded p-1 flex flex-col items-center justify-center">
                                <div class="text-[7px] font-sans font-bold text-slate-500 uppercase leading-none mb-0.5 text-center">BACKUP CODE 128</div>
                                <img src="data:image/png;base64,{{ $barcodeBase64 }}" alt="Code 128 Barcode" class="h-6 w-full max-w-[110px] object-fill">
                                <div class="font-mono font-bold text-[7.5px] tracking-tight text-black mt-0.5 leading-none text-center">
                                    {{ $travelerNumber }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Panel: Full-height 6-Row Process Table -->
                <div class="flex-1 flex flex-col bg-white">
                    <table class="w-full text-xs text-left border-collapse h-full">
                        <thead>
                            <tr class="bg-slate-100 text-black font-black uppercase text-[10px] tracking-wider border-b-black-solid">
                                <th class="p-2 text-center w-9 border-r-black-solid">NO.</th>
                                <th class="p-2 text-left w-36 border-r-black-solid">PROSES / DEPT</th>
                                <th class="p-2 text-center w-22 border-r-black-solid">HASIL (PCS)</th>
                                <th class="p-2 text-center w-22 border-r-black-solid">RUSAK (PCS)</th>
                                <th class="p-2 text-center w-24 border-r-black-solid">TANGGAL</th>
                                <th class="p-2 text-center w-32 border-r-black-solid">KPI</th>
                                <th class="p-2 text-center w-28">OPERATOR / SPV</th>
                            </tr>
                        </thead>
                        <tbody class="text-black font-mono">
                            @foreach($processRows as $row)
                                <tr class="process-row {{ !$loop->last ? 'border-b-black-solid' : '' }}">
                                    <td class="text-center font-bold border-r-black-solid font-mono text-sm">{{ $row['no'] }}</td>
                                    <td class="font-black border-r-black-solid pl-2.5 text-[11px] font-sans">{{ $row['label'] }}</td>
                                    <td class="border-r-black-solid text-center font-bold font-mono text-sm">{{ $row['hasil'] !== null ? $row['hasil'] : '' }}</td>
                                    <td class="border-r-black-solid text-center font-bold font-mono text-sm">{{ $row['rusak'] !== null ? $row['rusak'] : '' }}</td>
                                    <td class="border-r-black-solid text-center font-bold font-mono text-xs">{{ $row['tanggal'] ?? '' }}</td>
                                    <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800">
                                        {!! $row['kpi'] !!}
                                    </td>
                                    <td class="text-center font-bold font-sans text-xs">{{ $row['operator'] ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

            </div>

        </div>

        <!-- ISO Document Code Footer -->
        <div class="mt-1.5 flex items-center justify-between text-left">
            <span class="font-mono text-[9pt] font-bold text-gray-800 tracking-wider">FR/PPIC/11-01/09/26-00-01 (LEGACY STOCK)</span>
        </div>
    </div>

</body>
</html>
