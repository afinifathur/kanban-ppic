@php
    $currentDesign = request('design') === 'lama' ? 'lama' : 'upgrade';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KITIR PRODUKSI - {{ $line->traveler_number }}</title>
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

        /* Base Container */
        .sheet-container {
            width: 281mm;
            min-height: 196mm;
            margin: 15px auto;
            background: #fff;
            box-sizing: border-box;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }

        /* Screen: Kitir Lama Padding & Row Height */
        body[data-design="lama"] .sheet-container {
            padding: 36mm 5mm 20mm 5mm;
        }
        body[data-design="lama"] .process-row {
            height: 12mm;
        }
        body[data-design="lama"] #section-rincian-kerusakan {
            display: none !important;
        }

        /* Screen: Kitir Upgrade Padding & Row Height */
        body[data-design="upgrade"] .sheet-container {
            padding: 6mm 5mm 12mm 5mm;
        }
        body[data-design="upgrade"] .process-row {
            height: 11mm;
        }
        body[data-design="upgrade"] #section-rincian-kerusakan {
            display: block !important;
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

        .defect-row {
            height: 6.5mm;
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

            .no-print {
                display: none !important;
            }

            .sheet-container {
                width: 100% !important;
                height: 100% !important;
                min-height: 196mm !important;
                margin: 0 !important;
                box-shadow: none !important;
                page-break-after: avoid !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                display: block !important;
            }

            /* Print: Kitir Lama (Preserves original 36mm top padding and hides defect section) */
            body[data-design="lama"] .sheet-container {
                padding: 36mm 0 0 0 !important;
            }
            body[data-design="lama"] .process-row {
                height: 12mm !important;
            }
            body[data-design="lama"] #section-rincian-kerusakan {
                display: none !important;
            }

            /* Print: Kitir Upgrade (6mm top padding & 11mm row height to fit defect table on 1 page) */
            body[data-design="upgrade"] .sheet-container {
                padding: 6mm 0 0 0 !important;
            }
            body[data-design="upgrade"] .process-row {
                height: 11mm !important;
            }
            body[data-design="upgrade"] #section-rincian-kerusakan {
                display: block !important;
            }
        }
    </style>
</head>
<body class="antialiased" data-design="{{ $currentDesign }}">

    <!-- Screen Action Floating Controls (Top Right) -->
    <div class="no-print fixed top-4 right-4 z-50 flex items-center gap-2 bg-slate-900/95 text-white p-2 rounded-xl shadow-2xl backdrop-blur-md border border-slate-700">
        <a href="{{ route('sand-casting.casting-results.show', $castingResult) }}" class="bg-slate-700 hover:bg-slate-600 text-white font-bold text-xs px-3 py-2 rounded-lg transition flex items-center gap-1.5">
            <i class="fas fa-arrow-left"></i> Kembali ke Heat
        </a>

        <!-- Design Switcher in Floating Bar -->
        <div class="flex items-center bg-slate-800 p-1 rounded-lg border border-slate-700 gap-1">
            <button type="button" id="btn-design-lama" onclick="switchDesign('lama')" class="text-xs px-3 py-1.5 rounded-md transition flex items-center gap-1.5 {{ $currentDesign === 'lama' ? 'bg-amber-500 text-slate-950 font-black shadow ring-2 ring-amber-300/40' : 'bg-transparent text-slate-300 hover:text-white hover:bg-slate-700/60 font-bold' }}">
                <i class="fas fa-file-alt"></i> KITIR LAMA
            </button>
            <button type="button" id="btn-design-upgrade" onclick="switchDesign('upgrade')" class="text-xs px-3 py-1.5 rounded-md transition flex items-center gap-1.5 {{ $currentDesign === 'upgrade' ? 'bg-amber-500 text-slate-950 font-black shadow ring-2 ring-amber-300/40' : 'bg-transparent text-slate-300 hover:text-white hover:bg-slate-700/60 font-bold' }}">
                <i class="fas fa-sparkles"></i> KITIR UPGRADE
            </button>
        </div>

        <button type="button" onclick="window.print()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-xs px-4 py-2 rounded-lg transition flex items-center gap-1.5 shadow">
            <i class="fas fa-print"></i> Cetak Kitir (A4 Landscape)
        </button>
    </div>

    <!-- Screen Header Control Banner (Before Preview Area) -->
    <div class="no-print max-w-[281mm] mx-auto pt-6 pb-2 px-2 flex items-center justify-between">
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-black bg-blue-100 text-blue-800">
                KONTROL DOKUMEN
            </span>
            <span class="text-sm font-bold text-slate-700">Pilihan Tampilan Desain Kitir:</span>
        </div>
        <div class="inline-flex rounded-lg bg-slate-200 p-1 border border-slate-300 shadow-sm gap-1">
            <button type="button" id="banner-btn-lama" onclick="switchDesign('lama')" class="text-xs px-4 py-2 rounded-md transition flex items-center gap-1.5 {{ $currentDesign === 'lama' ? 'bg-white text-slate-900 font-black shadow' : 'text-slate-600 hover:text-slate-900 font-bold' }}">
                <i class="fas fa-file-alt"></i> KITIR LAMA
            </button>
            <button type="button" id="banner-btn-upgrade" onclick="switchDesign('upgrade')" class="text-xs px-4 py-2 rounded-md transition flex items-center gap-1.5 {{ $currentDesign === 'upgrade' ? 'bg-white text-slate-900 font-black shadow' : 'text-slate-600 hover:text-slate-900 font-bold' }}">
                <i class="fas fa-sparkles text-amber-500"></i> KITIR UPGRADE
            </button>
        </div>
    </div>

    <!-- Printable A4 Landscape Sheet -->
    <div class="sheet-container">
        <div class="kitir-border bg-white">

            <!-- 1. Header Section -->
            <div class="grid grid-cols-12 border-b-black-solid">
                <!-- Left: Peroni Brand -->
                <div class="col-span-3 p-1.5 px-3 flex items-center border-r-black-solid">
                    <span class="text-2xl font-black tracking-wider text-black leading-none">PERONI</span>
                </div>

                <!-- Center: Kitir Produksi Title -->
                <div class="col-span-6 p-1.5 text-center flex items-center justify-center border-r-black-solid bg-slate-50/50">
                    <span class="text-2xl font-black tracking-widest text-black uppercase leading-none">KITIR PRODUKSI</span>
                </div>

                <!-- Right: Print Metadata -->
                <div class="col-span-3 p-1.5 px-3 flex items-center justify-end text-[10px] font-mono leading-none gap-3">
                    <div><span class="text-slate-500 font-sans font-bold text-[9px]">TGL CETAK :</span> <strong class="text-black">{{ now()->format('d-m-Y') }}</strong></div>
                    <div><span class="text-slate-500 font-sans font-bold text-[9px]">JAM :</span> <strong class="text-black">{{ now()->format('H:i') }} WIB</strong></div>
                </div>
            </div>

            <!-- 2. Product Information Section (Customer | Kode Produksi | Hasil Cor) -->
            <div class="grid grid-cols-12 border-b-black-solid bg-slate-50/40 items-center">
                <!-- Col 1: Customer -->
                <div class="col-span-4 p-2 px-3 border-r-black-solid flex items-center overflow-hidden">
                    <span class="text-[11px] font-black uppercase tracking-wider text-slate-600 mr-2 shrink-0">CUSTOMER :</span>
                    <span class="font-black text-base text-black uppercase truncate">{{ $line->castingOrderLine->customer ?? $line->productionPlan->customer ?? '-' }}</span>
                </div>

                <!-- Col 2: Kode Produksi -->
                <div class="col-span-4 p-2 px-3 border-r-black-solid flex items-center overflow-hidden">
                    <span class="text-[11px] font-black uppercase tracking-wider text-slate-600 mr-2 shrink-0">KODE PRODUKSI :</span>
                    <span class="font-mono font-black text-base text-black uppercase tracking-wider truncate">{{ $line->castingOrderLine->code ?? $line->productionPlan->code ?? '-' }}</span>
                </div>

                <!-- Col 3: Hasil Cor -->
                <div class="col-span-4 p-2 px-3 flex items-center">
                    <span class="text-[11px] font-black uppercase tracking-wider text-slate-600 mr-2 shrink-0">HASIL COR :</span>
                    <span class="font-mono font-black text-xl text-black whitespace-nowrap">{{ number_format($line->qty_good) }} PCS</span>
                </div>
            </div>

            <!-- 3. Main Section: Left Panel (Heat/Barcode/Item/PCOR/KTR) & Right Panel (Full-height Process Table) -->
            <div class="flex flex-row w-full items-stretch">

                <!-- Left Panel: Heat Number, Prominently Scaled Item Name, Dual Machine-Readable Code (QR + Code 128) -->
                <div class="w-[82mm] shrink-0 border-r-black-solid p-2 flex flex-col justify-between bg-white">
                    <div>
                        <!-- Heat Number -->
                        <div class="text-[10px] font-black uppercase tracking-wider text-slate-600 leading-none">HEAT NUMBER :</div>
                        <div class="font-mono font-black text-3xl tracking-wider text-black my-1 leading-none">
                            {{ $castingResult->heat_number }}
                        </div>
                        <div class="text-[9px] font-mono text-slate-700 leading-snug border-b border-slate-200 pb-1 mb-1.5">
                            Tgl : {{ $castingResult->cast_date ? $castingResult->cast_date->format('d/m/Y') : '-' }} | F : {{ $castingResult->furnace ?: '-' }} | Shift : {{ $castingResult->shift ?: '-' }}
                        </div>

                        <!-- Item Name -->
                        <div class="mb-1">
                            <div class="text-[10px] font-black uppercase tracking-wider text-slate-600 leading-none mb-1">NAMA ITEM :</div>
                            <div class="font-black text-base text-black uppercase leading-tight item-name-wrap tracking-wide">
                                {{ $line->castingOrderLine->item_name ?? $line->productionPlan->item_name ?? '-' }}
                            </div>
                        </div>
                    </div>

                    <!-- Dual Machine-Readable Codes (QR Code Primary + Code 128 Backup) below NAMA ITEM -->
                    <div class="grid grid-cols-12 gap-1.5 items-stretch pt-1">
                        <!-- Left: Large QR Code (Primary Camera Scanning) -->
                        <div class="col-span-6 bg-slate-50/80 border border-slate-300 rounded p-1 flex flex-col items-center justify-between">
                            <div class="text-[7.5px] font-sans font-black text-slate-500 uppercase tracking-wider leading-none text-center">PRIMARY SCAN</div>
                            <div class="w-full aspect-square flex items-center justify-center p-0.5 bg-white border border-slate-200 rounded my-0.5 [&>svg]:w-full [&>svg]:h-full [&>svg]:max-w-full [&>svg]:max-h-full">
                                {!! $qrCodeSvg !!}
                            </div>
                            <div class="text-[7px] font-mono font-bold text-slate-600 leading-none text-center">QR (ECC LEVEL H)</div>
                        </div>

                        <!-- Right: PCOR, KTR, and Backup Code 128 -->
                        <div class="col-span-6 flex flex-col justify-between gap-1">
                            <!-- PCOR -->
                            <div class="bg-slate-50/80 border border-slate-300 rounded p-1">
                                <div class="text-[7.5px] font-sans font-bold text-slate-500 uppercase leading-none mb-0.5">PCOR :</div>
                                <div class="font-mono font-bold text-black text-[10px] truncate leading-tight">{{ $line->castingOrderLine->castingOrder->casting_order_number ?? '-' }}</div>
                            </div>

                            <!-- KTR -->
                            <div class="bg-slate-50/80 border border-slate-300 rounded p-1">
                                <div class="text-[7.5px] font-sans font-bold text-slate-500 uppercase leading-none mb-0.5">KTR :</div>
                                <div class="font-mono font-black text-black text-[10px] truncate leading-tight">{{ $line->traveler_number }}</div>
                            </div>

                            <!-- Backup Code 128 Barcode -->
                            <div class="bg-slate-50/80 border border-slate-300 rounded p-1 flex flex-col items-center justify-center">
                                <div class="text-[7px] font-sans font-bold text-slate-500 uppercase leading-none mb-0.5 text-center">BACKUP CODE 128</div>
                                <img src="data:image/png;base64,{{ $barcodeBase64 }}" alt="Code 128 Barcode" class="h-5 w-full max-w-[110px] object-fill">
                                <div class="font-mono font-bold text-[8px] tracking-tight text-black mt-0.5 leading-none text-center">
                                    {{ $line->traveler_number }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Panel: Full-height 7-Row Process Table -->
                <div class="flex-1 flex flex-col bg-white">
                    <table class="w-full text-xs text-left border-collapse h-full">
                        <thead>
                            <tr class="bg-slate-100 text-black font-black uppercase text-[10px] tracking-wider border-b-black-solid">
                                <th class="p-2 text-center w-9 border-r-black-solid">NO.</th>
                                <th class="p-2 text-left w-28 border-r-black-solid" colspan="2">PROSES / DEPT</th>
                                <th class="p-2 text-center w-22 border-r-black-solid">HASIL (PCS)</th>
                                <th class="p-2 text-center w-22 border-r-black-solid">RUSAK (PCS)</th>
                                <th class="p-2 text-center w-24 border-r-black-solid">TANGGAL</th>
                                <th class="p-2 text-center w-32 border-r-black-solid">KPI</th>
                                <th class="p-2 text-center w-28">OPERATOR / SPV</th>
                            </tr>
                        </thead>
                        <tbody class="text-black font-mono">
                            @if(isset($kitirRows) && count($kitirRows) > 0)
                                @foreach($kitirRows as $row)
                                    <tr class="process-row {{ !$loop->last ? 'border-b-black-solid' : '' }}">
                                        @if($row['stage'] === 'marking')
                                            <td rowspan="2" class="text-center font-bold border-r-black-solid font-mono text-sm align-middle bg-white">2</td>
                                            <td rowspan="2" class="font-black border-r-black-solid text-center text-xs font-sans w-10 bg-slate-50/60 align-middle">OD</td>
                                            <td class="font-black border-r-black-solid pl-2 text-[11px] font-sans">MARKING</td>
                                        @elseif($row['stage'] === 'bubut_od')
                                            <td class="font-black border-r-black-solid pl-2 text-[11px] font-sans">OD FINISH</td>
                                        @else
                                            <td class="text-center font-bold border-r-black-solid font-mono text-sm">{{ $row['no'] }}</td>
                                            <td colspan="2" class="font-black border-r-black-solid pl-2 text-[11px] font-sans">{{ $row['label'] }}</td>
                                        @endif
                                        <td class="border-r-black-solid text-center font-bold font-mono text-sm">{{ $row['hasil'] !== null ? $row['hasil'] : '' }}</td>
                                        <td class="border-r-black-solid text-center font-bold font-mono text-sm">{{ $row['rusak'] !== null ? $row['rusak'] : '' }}</td>
                                        <td class="border-r-black-solid text-center font-bold font-mono text-xs">{{ $row['tanggal'] ?? '' }}</td>
                                        <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800">
                                            @if(($row['stage'] ?? '') !== 'bubut_cnc')
                                                &#215;
                                            @endif
                                        </td>
                                        <td class="text-center font-bold font-sans text-xs">{{ $row['operator'] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            @else
                                <!-- 1. NETTO -->
                                <tr class="process-row border-b-black-solid">
                                    <td class="text-center font-bold border-r-black-solid font-mono text-sm">1</td>
                                    <td colspan="2" class="font-black border-r-black-solid pl-2 text-[11px] font-sans">NETTO</td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800">&#215;</td>
                                    <td></td>
                                </tr>

                                <!-- 2. OD (Marking & OD Finish) -->
                                <tr class="process-row border-b-black-solid">
                                    <td rowspan="2" class="text-center font-bold border-r-black-solid font-mono text-sm align-middle bg-white">2</td>
                                    <td rowspan="2" class="font-black border-r-black-solid text-center text-xs font-sans w-10 bg-slate-50/60 align-middle">OD</td>
                                    <td class="font-black border-r-black-solid pl-2 text-[11px] font-sans">MARKING</td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800">&#215;</td>
                                    <td></td>
                                </tr>
                                <tr class="process-row border-b-black-solid">
                                    <td class="font-black border-r-black-solid pl-2 text-[11px] font-sans">OD FINISH</td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800">&#215;</td>
                                    <td></td>
                                </tr>

                                <!-- 3. BUBUT CNC -->
                                <tr class="process-row border-b-black-solid">
                                    <td class="text-center font-bold border-r-black-solid font-mono text-sm">3</td>
                                    <td colspan="2" class="font-black border-r-black-solid pl-2 text-[11px] font-sans">BUBUT CNC</td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800"></td>
                                    <td></td>
                                </tr>

                                <!-- 4. BOR -->
                                <tr class="process-row border-b-black-solid">
                                    <td class="text-center font-bold border-r-black-solid font-mono text-sm">4</td>
                                    <td colspan="2" class="font-black border-r-black-solid pl-2 text-[11px] font-sans">BOR</td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800">&#215;</td>
                                    <td></td>
                                </tr>

                                <!-- 5. QC -->
                                <tr class="process-row border-b-black-solid">
                                    <td class="text-center font-bold border-r-black-solid font-mono text-sm">5</td>
                                    <td colspan="2" class="font-black border-r-black-solid pl-2 text-[11px] font-sans">QC</td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800">&#215;</td>
                                    <td></td>
                                </tr>

                                <!-- 6. GUDANG JADI -->
                                <tr class="process-row">
                                    <td class="text-center font-bold border-r-black-solid font-mono text-sm">6</td>
                                    <td colspan="2" class="font-black border-r-black-solid pl-2 text-[11px] font-sans">GUDANG JADI</td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid"></td>
                                    <td class="border-r-black-solid text-center align-middle font-bold text-[8.5pt] text-slate-800">&#215;</td>
                                    <td></td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>

            </div>

            <!-- 4. Rincian Jenis Kerusakan Section (16 Kolom x 6 Baris Departemen - Kitir Upgrade) -->
            <div id="section-rincian-kerusakan" class="bg-white">
                <!-- Border pemisah tabel proses utama -->
                <div class="border-t-black-solid"></div>

                <!-- Garis Panduan Potong / Lipat (Dashed Guide Line) -->
                <div class="py-1 px-2 bg-white flex items-center">
                    <div class="w-full border-b-[1.5px] border-dashed border-slate-500"></div>
                </div>

                <div class="border-t-black-solid">
                    <!-- Title Bar -->
                    <div class="bg-slate-100 border-b-black-solid py-1 px-3 text-center">
                        <span class="text-xs font-black tracking-widest text-black uppercase leading-none">RINCIAN JENIS KERUSAKAN (PCS)</span>
                    </div>

                <!-- Defect Matrix Table -->
                <table class="w-full text-xs border-collapse">
                    <thead>
                        <tr class="bg-sky-100 text-black font-black uppercase tracking-tight border-b-black-solid">
                            <th class="p-1 text-center w-[30mm] border-r-black-solid text-[8pt]">PROSES / DEPT</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Cekung</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">ID<br>Blong</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">OD<br>Blong</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Tebal<br>Blong</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Keropos</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Keriput</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Kotoran</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Oleng</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Pasir<br>Jatuh</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Retak</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Rusak<br>Bubut</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Rusak<br>Drat</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Serong<br>Besar</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Tebal<br>Sebelah</th>
                            <th class="p-0.5 text-center w-[15.6mm] border-r-black-solid text-[7pt] leading-tight font-black">Bocor</th>
                            <th class="p-0.5 text-center w-[15.6mm] text-[7pt] leading-tight font-black">Lainnya</th>
                        </tr>
                    </thead>
                    <tbody class="text-black font-mono">
                        @php
                            $defectDepts = [
                                ['no' => 1, 'name' => 'NETTO'],
                                ['no' => 2, 'name' => 'OD'],
                                ['no' => 3, 'name' => 'BUBUT CNC'],
                                ['no' => 4, 'name' => 'BOR'],
                                ['no' => 5, 'name' => 'QC'],
                                ['no' => 6, 'name' => 'GUDANG JADI'],
                            ];
                        @endphp
                        @foreach($defectDepts as $dept)
                            <tr class="defect-row {{ !$loop->last ? 'border-b-black-solid' : '' }}">
                                <td class="font-black border-r-black-solid pl-2 text-[10px] font-sans bg-slate-50/60">{{ $dept['name'] }}</td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td class="border-r-black-solid"></td>
                                <td></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            </div>

        </div>

        <!-- ISO Document Code Footer (Outside Main Form Border, Bottom Left) -->
        <div class="mt-1.5 text-left">
            <span class="font-mono text-[9pt] font-bold text-gray-800 tracking-wider">FR/PPIC/11-01/09/26-00-01</span>
        </div>
    </div>

    <!-- Client-side Switcher Script -->
    <script>
        function switchDesign(design) {
            if (design !== 'lama' && design !== 'upgrade') {
                design = 'upgrade';
            }

            // 1. Update data-design on body
            document.body.setAttribute('data-design', design);

            // 2. Update Floating Bar Buttons
            const btnLama = document.getElementById('btn-design-lama');
            const btnUpgrade = document.getElementById('btn-design-upgrade');
            if (btnLama && btnUpgrade) {
                if (design === 'upgrade') {
                    btnUpgrade.className = 'text-xs px-3 py-1.5 rounded-md transition flex items-center gap-1.5 bg-amber-500 text-slate-950 font-black shadow ring-2 ring-amber-300/40';
                    btnLama.className = 'text-xs px-3 py-1.5 rounded-md transition flex items-center gap-1.5 bg-transparent text-slate-300 hover:text-white hover:bg-slate-700/60 font-bold';
                } else {
                    btnLama.className = 'text-xs px-3 py-1.5 rounded-md transition flex items-center gap-1.5 bg-amber-500 text-slate-950 font-black shadow ring-2 ring-amber-300/40';
                    btnUpgrade.className = 'text-xs px-3 py-1.5 rounded-md transition flex items-center gap-1.5 bg-transparent text-slate-300 hover:text-white hover:bg-slate-700/60 font-bold';
                }
            }

            // 3. Update Banner Buttons
            const bannerLama = document.getElementById('banner-btn-lama');
            const bannerUpgrade = document.getElementById('banner-btn-upgrade');
            if (bannerLama && bannerUpgrade) {
                if (design === 'upgrade') {
                    bannerUpgrade.className = 'text-xs px-4 py-2 rounded-md transition flex items-center gap-1.5 bg-white text-slate-900 font-black shadow';
                    bannerLama.className = 'text-xs px-4 py-2 rounded-md transition flex items-center gap-1.5 text-slate-600 hover:text-slate-900 font-bold';
                } else {
                    bannerLama.className = 'text-xs px-4 py-2 rounded-md transition flex items-center gap-1.5 bg-white text-slate-900 font-black shadow';
                    bannerUpgrade.className = 'text-xs px-4 py-2 rounded-md transition flex items-center gap-1.5 text-slate-600 hover:text-slate-900 font-bold';
                }
            }

            // 4. Synchronize URL query parameter without full reload
            try {
                const url = new URL(window.location.href);
                if (design === 'upgrade') {
                    url.searchParams.delete('design');
                } else {
                    url.searchParams.set('design', 'lama');
                }
                window.history.replaceState({}, '', url.toString());
            } catch (e) {
                // Ignore history error if running in an isolated frame
            }
        }
    </script>

</body>
</html>
