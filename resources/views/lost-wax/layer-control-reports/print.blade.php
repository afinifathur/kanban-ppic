<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kartu Kontrol Item Lapisan - {{ $report->report_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 6mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7.5pt;
            line-height: 1.25;
            color: #000000;
            margin: 0;
            padding: 10px;
            background: #e5e7eb;
        }
        .no-print {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            max-width: 198mm;
            margin: 0 auto 8px auto;
        }
        .btn {
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 8.5pt;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid #1e293b;
        }
        .btn-primary {
            background: #1e293b;
            color: #ffffff;
        }
        .btn-secondary {
            background: #ffffff;
            color: #1e293b;
        }
        .sheet {
            background: #ffffff;
            width: 100%;
            max-width: 198mm;
            margin: 0 auto;
            padding: 4mm;
            border: 1px solid #94a3b8;
        }
        .doc-header {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }
        .doc-header td {
            border: 0.75pt solid #000000;
            padding: 4px 6px;
            vertical-align: middle;
        }
        .brand-cell {
            width: 18%;
            text-align: center;
        }
        .brand-cell img {
            max-height: 30px;
            width: auto;
            display: block;
            margin: 0 auto 2px auto;
        }
        .brand-name {
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: 0.3px;
        }
        .title-cell {
            width: 44%;
            text-align: center;
        }
        .title-cell h1 {
            font-size: 11pt;
            font-weight: bold;
            margin: 0 0 2px 0;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .title-cell .subtitle {
            font-size: 7.5pt;
            margin: 0;
        }
        .meta-cell {
            width: 38%;
            font-size: 7.5pt;
            line-height: 1.35;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            gap: 6px;
        }
        .section-label {
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 6px 0 3px 0;
            letter-spacing: 0.2px;
        }
        table.excel-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
            table-layout: fixed;
        }
        table.excel-table thead {
            display: table-header-group;
        }
        table.excel-table tr {
            page-break-inside: avoid;
        }
        table.excel-table th,
        table.excel-table td {
            border: 0.6pt solid #000000;
            padding: 2.5px 3px;
            font-size: 7.2pt;
            vertical-align: middle;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        table.excel-table th {
            background: #f1f5f9;
            font-weight: bold;
            text-align: center;
        }
        .text-left { text-align: left; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .mono { font-family: "Courier New", Courier, monospace; }
        .bold { font-weight: bold; }
        .alloc-sub {
            font-size: 6.5pt;
            font-weight: normal;
            color: #1e293b;
            margin-top: 1.5px;
            line-height: 1.2;
        }
        .row-category {
            background: #dcfce7;
            font-weight: bold;
        }
        .row-total {
            background: #e2e8f0;
            font-weight: bold;
        }
        .unit-hint {
            text-align: right;
            color: #334155;
            font-size: 7pt;
        }
        table.lower-table td {
            height: 19px;
        }
        .summary-meta-box {
            border: 0.6pt solid #000000;
            padding: 4px 6px;
            margin-bottom: 6px;
            font-size: 7.2pt;
            page-break-inside: avoid;
        }
        .summary-incomplete-box {
            border: 0.6pt solid #b45309;
            background: #fef3c7;
            color: #78350f;
            padding: 4px 6px;
            margin-bottom: 6px;
            font-size: 7pt;
            page-break-inside: avoid;
        }
        .notes-box {
            border: 0.6pt solid #000000;
            padding: 4px 6px;
            min-height: 44px;
            margin-bottom: 8px;
            page-break-inside: avoid;
        }
        .notes-title {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 2px;
        }
        .signatures {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        .signatures td {
            border: 0.6pt solid #000000;
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 4px 6px;
            font-size: 7.5pt;
        }
        .sig-space {
            height: 36px;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .sheet {
                border: none;
                padding: 0;
                max-width: 100%;
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <a href="{{ route('lost-wax.layer-control-reports.show', $report) }}" class="btn btn-secondary">&larr; Kembali ke Detail</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Cetak A4 Portrait</button>
    </div>

    @php
        $layerStandards = [
            1 => ['bahan' => 'ZIRCON FLOUR', 'viscosity' => 'DETIK', 'sand' => 'ZIRCON', 'humidity' => '%', 'temp' => '°C'],
            2 => ['bahan' => 'MOULD FLOUR', 'viscosity' => 'DETIK', 'sand' => 'ZIRCON / 60 S', 'humidity' => '%', 'temp' => '°C'],
            3 => ['bahan' => 'MOULD FLOUR', 'viscosity' => 'DETIK', 'sand' => '60 S / 35 S', 'humidity' => '%', 'temp' => '°C'],
            4 => ['bahan' => 'MOULD FLOUR', 'viscosity' => 'DETIK', 'sand' => '60 S / 35 S / 22 S', 'humidity' => '%', 'temp' => '°C'],
            5 => ['bahan' => 'MOULD FLOUR', 'viscosity' => 'DETIK', 'sand' => '35 S / 22 S', 'humidity' => '%', 'temp' => '°C'],
            6 => ['bahan' => 'MOULD FLOUR', 'viscosity' => 'DETIK', 'sand' => '22 S / MF', 'humidity' => '%', 'temp' => '°C'],
            7 => ['bahan' => 'MOULD FLOUR', 'viscosity' => 'DETIK', 'sand' => 'MF', 'humidity' => '%', 'temp' => '°C'],
        ];
        $hasOfficialLogo = file_exists(public_path('assets/img/logo-peroni.png'));
    @endphp

    <div class="sheet">
        <!-- BAGIAN A: HEADER -->
        <table class="doc-header">
            <tr>
                <td class="brand-cell">
                    @if($hasOfficialLogo)
                        <img src="{{ asset('assets/img/logo-peroni.png') }}" alt="Peroni">
                    @endif
                    <div class="brand-name">LOST WAX</div>
                </td>
                <td class="title-cell">
                    <h1>KARTU KONTROL ITEM LAPISAN</h1>
                    <p class="subtitle">Investment Casting &bull; Coating Rack Control</p>
                </td>
                <td class="meta-cell">
                    <div class="meta-row"><span>TANGGAL MASUK RAK:</span> <strong class="mono">{{ $snapshotData['entry_date'] }}</strong></div>
                    <div class="meta-row"><span>NO. REPORT:</span> <strong class="mono">{{ $report->report_number }}</strong></div>
                    <div class="meta-row"><span>NO. RAK:</span> <strong>{{ $snapshotData['rack_label'] }}</strong></div>
                    <div class="meta-row">
                        <span>DIKONFIRMASI:</span>
                        <span><strong>{{ $report->confirmed_by_name_snapshot ?? $report->confirmer?->name ?? '-' }}</strong> ({{ $report->confirmed_at?->format('d/m/Y H:i') }})</span>
                    </div>
                </td>
            </tr>
        </table>

        <!-- BAGIAN B: TABEL ITEM PRODUKSI (15 KOLOM) -->
        <table class="excel-table">
            <colgroup>
                <col style="width: 4.5%;">
                <col style="width: 11%;">
                <col style="width: 25.5%;">
                <col style="width: 6%;">
                <col style="width: 6.5%;">
                <col style="width: 6%;">
                <col style="width: 5.5%;">
                <col style="width: 7%;">
                <col style="width: 4%;">
                <col style="width: 4%;">
                <col style="width: 4%;">
                <col style="width: 4%;">
                <col style="width: 4%;">
                <col style="width: 4%;">
                <col style="width: 4%;">
            </colgroup>
            <thead>
                <tr>
                    <th rowspan="2">NO</th>
                    <th rowspan="2">KODE</th>
                    <th rowspan="2">ITEM</th>
                    <th rowspan="2">AISI</th>
                    <th rowspan="2">SIZE</th>
                    <th rowspan="2">TANJEK</th>
                    <th rowspan="2">ISI</th>
                    <th rowspan="2">TOTAL<br>(PCS)</th>
                    <th colspan="7">JUMLAH PCS/LAPISAN</th>
                </tr>
                <tr>
                    <th>1</th>
                    <th>2</th>
                    <th>3</th>
                    <th>4</th>
                    <th>5</th>
                    <th>6</th>
                    <th>7</th>
                </tr>
            </thead>
            <tbody>
                @foreach($snapshotData['grouped_rows'] as $idx => $row)
                    <tr>
                        <td class="text-center mono">{{ $idx + 1 }}</td>
                        <td class="text-left mono bold">
                            {{ $row['production_code'] }}
                            @if($row['has_multi_allocation'])
                                <div class="alloc-sub">
                                    [1 Tanjek: {{ $row['barcode'] }}]
                                    @foreach($row['allocations'] as $alloc)
                                        <div>&bull; {{ $alloc['production_code'] }}: {{ number_format($alloc['allocated_qty']) }} ({{ $alloc['product_category'] }})</div>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="text-left">{{ $row['item_name'] }}</td>
                        <td class="text-center">{{ $row['aisi'] }}</td>
                        <td class="text-center">{{ $row['size'] }}</td>
                        <td class="text-center mono">{{ number_format($row['tanjek']) }}</td>
                        <td class="text-center mono">{{ $row['isi_display'] ?? ((int) $row['tanjek'] > 0 ? number_format($row['isi_pcs']) : '-') }}</td>
                        <td class="text-center mono bold">{{ number_format($row['total_pcs']) }}</td>
                        @for($l = 1; $l <= 7; $l++)
                            <td class="text-center mono">{{ number_format($row['layers'][$l]) }}</td>
                        @endfor
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="row-category">
                    <td colspan="5" class="text-right">TOTAL FITTING</td>
                    <td class="text-center mono">{{ number_format($snapshotData['totals']['fitting_tanjek']) }}</td>
                    <td></td>
                    <td class="text-center mono">{{ number_format($snapshotData['totals']['fitting_pcs']) }}</td>
                    <td colspan="7"></td>
                </tr>
                <tr class="row-category">
                    <td colspan="5" class="text-right">TOTAL FLANGE</td>
                    <td class="text-center mono">{{ number_format($snapshotData['totals']['flange_tanjek']) }}</td>
                    <td></td>
                    <td class="text-center mono">{{ number_format($snapshotData['totals']['flange_pcs']) }}</td>
                    <td colspan="7"></td>
                </tr>
                <tr class="row-total">
                    <td colspan="5" class="text-right">TOTAL KESELURUHAN</td>
                    <td class="text-center mono">{{ number_format($snapshotData['totals']['total_tanjek']) }}</td>
                    <td></td>
                    <td class="text-center mono">{{ number_format($snapshotData['totals']['total_pcs']) }}</td>
                    @for($l = 1; $l <= 7; $l++)
                        <td class="text-center mono">{{ number_format($snapshotData['totals']['layers'][$l]) }}</td>
                    @endfor
                </tr>
            </tfoot>
        </table>

        <!-- BAGIAN C: KONTROL PROSES 7 LAPISAN (10 KOLOM) -->
        <p class="section-label">Kontrol Proses 7 Lapisan</p>
        <table class="excel-table lower-table">
            <colgroup>
                <col style="width: 4.5%;">
                <col style="width: 10.5%;">
                <col style="width: 13%;">
                <col style="width: 12%;">
                <col style="width: 14%;">
                <col style="width: 10%;">
                <col style="width: 10%;">
                <col style="width: 6.5%;">
                <col style="width: 6.5%;">
                <col style="width: 13%;">
            </colgroup>
            <thead>
                <tr>
                    <th rowspan="2">NO</th>
                    <th rowspan="2">TANGGAL</th>
                    <th rowspan="2">BAHAN LAPISAN</th>
                    <th rowspan="2">VISCOSITY /<br>KEKENTALAN</th>
                    <th rowspan="2">SAND</th>
                    <th rowspan="2">HUMIDITY /<br>KELEMBAPAN</th>
                    <th rowspan="2">TEMPERATUR<br>RUANG</th>
                    <th colspan="2">WAKTU</th>
                    <th rowspan="2">OPERATOR</th>
                </tr>
                <tr>
                    <th>AWAL</th>
                    <th>AKHIR</th>
                </tr>
            </thead>
            <tbody>
                @foreach($snapshotData['layers'] as $layer)
                    @php
                        $num = (int) $layer['layer_number'];
                        $std = $layerStandards[$num] ?? ['bahan' => '', 'viscosity' => '', 'sand' => '', 'humidity' => '%', 'temp' => '°C'];
                    @endphp
                    <tr>
                        <td class="text-center bold mono">{{ $num }}</td>
                        <td class="text-center mono">{{ $layer['scan_date'] ?? '' }}</td>
                        <td class="text-left bold">{{ $std['bahan'] }}</td>
                        <td class="unit-hint">{{ $std['viscosity'] }}</td>
                        <td class="text-center">{{ array_key_exists('sand_value', $layer) && $layer['sand_value'] !== null ? $layer['sand_value'] : $std['sand'] }}</td>
                        <td class="unit-hint">{{ $std['humidity'] }}</td>
                        <td class="unit-hint">{{ $std['temp'] }}</td>
                        <td></td>
                        <td></td>
                        <td class="text-left">{{ $layer['operator_name'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- BAGIAN C2: RINGKASAN KOMPOSISI DAN BERAT COATING RACK -->
        @php
            $cwSummary = $compositionWeightSummary ?? [
                'rows' => [],
                'totals' => ['total_pcs' => 0, 'total_berat_jadi' => 0.0, 'total_bruto' => 0.0, 'total_netto' => 0.0],
                'casting_estimate' => ['min_tuangan' => 0, 'max_tuangan' => 0, 'range_label' => '-'],
                'is_incomplete' => false,
                'problematic_count' => 0,
                'incomplete_reasons' => [],
            ];
        @endphp
        <p class="section-label">Ringkasan Komposisi dan Berat Coating Rack</p>
        <table class="excel-table" style="page-break-inside: avoid;">
            <colgroup>
                <col style="width: 28%;">
                <col style="width: 14%;">
                <col style="width: 19.33%;">
                <col style="width: 19.33%;">
                <col style="width: 19.34%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Jenis Produk</th>
                    <th>Total PCS</th>
                    <th>Total Berat Jadi (KG)</th>
                    <th>Total Berat Bruto (KG)</th>
                    <th>Total Berat Netto (KG)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($cwSummary['rows'] as $cwRow)
                    <tr>
                        <td class="text-left bold">{{ $cwRow['label'] }}</td>
                        <td class="text-center mono">{{ number_format($cwRow['total_pcs']) }}</td>
                        <td class="text-right mono">{{ number_format($cwRow['total_berat_jadi'], 2) }}</td>
                        <td class="text-right mono">{{ number_format($cwRow['total_bruto'], 2) }}</td>
                        <td class="text-right mono">{{ number_format($cwRow['total_netto'], 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center">Tidak ada item dengan data kategori &amp; berat valid untuk dihitung.</td>
                    </tr>
                @endforelse
            </tbody>
            @if(!empty($cwSummary['rows']))
                <tfoot>
                    <tr class="row-total">
                        <td class="text-right">{{ $cwSummary['is_incomplete'] ? 'TOTAL ITEM VALID (PARSIAL)' : 'TOTAL' }}</td>
                        <td class="text-center mono">{{ number_format($cwSummary['totals']['total_pcs']) }}</td>
                        <td class="text-right mono">{{ number_format($cwSummary['totals']['total_berat_jadi'], 2) }}</td>
                        <td class="text-right mono">{{ number_format($cwSummary['totals']['total_bruto'], 2) }}</td>
                        <td class="text-right mono">{{ number_format($cwSummary['totals']['total_netto'], 2) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>

        <div class="summary-meta-box">
            <div>
                <strong>ESTIMASI KEBUTUHAN TUANGAN:</strong>
                <strong class="mono">{{ $cwSummary['casting_estimate']['range_label'] }}</strong>
                <span style="color: #334155;">(Asumsi kapasitas 1 tuangan = 180–200 kg; estimasi perencanaan, bukan jumlah tuangan aktual{{ $cwSummary['is_incomplete'] ? '; hanya mencakup item valid' : '' }}).</span>
            </div>
        </div>

        @if($cwSummary['is_incomplete'])
            <div class="summary-incomplete-box">
                <strong>ESTIMASI BELUM LENGKAP:</strong>
                {{ $cwSummary['problematic_count'] }} item bermasalah ({{ implode(', ', $cwSummary['incomplete_reasons']) }}) tidak dimasukkan ke subtotal berat bruto/netto maupun estimasi kebutuhan tuangan.
            </div>
        @endif

        <!-- BAGIAN D: CATATAN DAN TANDA TANGAN -->
        <div class="notes-box">
            <div class="notes-title">CATATAN:</div>
        </div>

        <table class="signatures">
            <tr>
                <td>
                    <div class="bold">Admin PPIC</div>
                    <div class="sig-space"></div>
                    <div>( ________________________ )</div>
                </td>
                <td>
                    <div class="bold">Kabag Fitting</div>
                    <div class="sig-space"></div>
                    <div>( ________________________ )</div>
                </td>
                <td>
                    <div class="bold">SPV</div>
                    <div class="sig-space"></div>
                    <div>( ________________________ )</div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
