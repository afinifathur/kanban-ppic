<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daftar Produk Siap Oven - {{ $batch->batch_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 7mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8pt;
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
            max-width: 196mm;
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
            max-width: 196mm;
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
            width: 30%;
            text-align: center;
        }
        .brand-cell img {
            max-height: 30px;
            max-width: 100%;
            display: block;
            margin: 0 auto 2px auto;
        }
        .brand-name {
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 0.3px;
        }
        .title-cell {
            width: 40%;
            text-align: center;
            font-size: 11.5pt;
            font-weight: bold;
            letter-spacing: 0.5px;
        }
        .meta-cell {
            width: 30%;
            font-size: 7.5pt;
            line-height: 1.35;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            gap: 6px;
        }
        .meta-label {
            font-weight: bold;
        }
        .lcr-sources {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 7.5pt;
        }
        .lcr-sources td {
            border: 0.75pt solid #000000;
            padding: 3px 6px;
        }
        .cancelled-banner {
            border: 1pt solid #991b1b;
            background: #fef2f2;
            color: #991b1b;
            padding: 4px 8px;
            margin-bottom: 6px;
            font-size: 8pt;
            font-weight: bold;
            text-align: center;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 8px;
            font-size: 7.5pt;
        }
        .data-table thead {
            display: table-header-group;
        }
        .data-table tfoot {
            display: table-row-group;
        }
        .data-table tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .data-table th,
        .data-table td {
            border: 0.6pt solid #000000;
            padding: 3px 4px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .cat-banner {
            background: #e2e8f0;
            text-align: left;
            font-size: 8.5pt;
            font-weight: bold;
            padding: 4px 6px !important;
            letter-spacing: 0.3px;
        }
        .col-header th {
            background: #f1f5f9;
            font-weight: bold;
            text-align: center;
            font-size: 7pt;
        }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        .text-right { text-align: right; }
        .font-mono { font-family: "Courier New", Courier, monospace; }
        .font-bold { font-weight: bold; }
        .subtotal-row td {
            background: #36EB78 !important;
            color: #000000;
            font-weight: bold;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .empty-row td {
            text-align: center;
            color: #475569;
            font-style: italic;
            padding: 6px;
        }
        .keep-together {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .bottom-grid {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 6px;
            margin-bottom: 8px;
        }
        .bottom-grid > tbody > tr > td {
            border: none;
            padding: 0;
            vertical-align: top;
        }
        .notes-col {
            width: 42%;
            padding-right: 8px !important;
        }
        .summary-col {
            width: 58%;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 7pt;
        }
        .summary-table th,
        .summary-table td {
            border: 0.75pt solid #000000;
            padding: 3px 4px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .summary-incomplete-box {
            border: 0.75pt solid #b45309;
            background: #fef3c7;
            color: #78350f;
            padding: 4px 6px;
            margin-bottom: 6px;
            font-size: 7.2pt;
        }
        .summary-table th {
            background: #e2e8f0;
            font-weight: bold;
        }
        .summary-total td {
            background: #f1f5f9;
            font-weight: bold;
        }
        .notes-box {
            border: 0.75pt solid #000000;
            padding: 5px 7px;
            min-height: 26mm;
            height: 100%;
            font-size: 8pt;
        }
        .notes-title {
            font-weight: bold;
            margin-bottom: 3px;
        }
        .sign-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
        }
        .sign-table td {
            border: 0.75pt solid #000000;
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 4px 6px;
        }
        .sign-role {
            font-weight: bold;
            margin-bottom: 14mm;
        }
        .sign-name {
            font-size: 7.5pt;
        }
        @media print {
            body {
                background: #ffffff;
                padding: 0;
                margin: 0;
            }
            .no-print {
                display: none !important;
            }
            .sheet {
                border: none;
                padding: 0;
                max-width: 100%;
                width: 100%;
                margin: 0;
            }
        }
    </style>
</head>
<body>
    @include('lost-wax.oven-batches._partials.split-display-groups')
    @php
        $hasOfficialLogo = file_exists(public_path('assets/img/logo-peroni.png'));
        $splitDisplay = lwOvenBatchSplitDisplayGroups($snapshotData['categories'] ?? []);
    @endphp

    <div class="no-print">
        <a href="{{ route('lost-wax.oven-batches.show', $batch) }}" class="btn btn-secondary">&larr; Kembali ke Detail</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Cetak / Save PDF (A4)</button>
    </div>

    <div class="sheet">
        @if($batch->status === \App\Models\LostWaxOvenBatch::STATUS_CANCELLED)
            <div class="cancelled-banner">
                DOKUMEN DIBATALKAN ({{ $batch->cancelled_at?->format('d/m/Y H:i') ?? '-' }}) &mdash; Alasan: {{ $batch->cancel_reason ?? '-' }}
            </div>
        @endif

        <table class="doc-header">
            <tr>
                <td class="brand-cell">
                    @if($hasOfficialLogo)
                        <img src="{{ asset('assets/img/logo-peroni.png') }}" alt="PT. PERONI KARYA SENTRA">
                    @endif
                    <div class="brand-name">PT. PERONI KARYA SENTRA</div>
                </td>
                <td class="title-cell">
                    DAFTAR PRODUK SIAP OVEN
                </td>
                <td class="meta-cell">
                    <div class="meta-row"><span class="meta-label">NO. DOKUMEN:</span><span class="font-mono font-bold">{{ $batch->batch_number }}</span></div>
                    <div class="meta-row"><span class="meta-label">PROSES TGL:</span><span class="font-mono">{{ $batch->process_date?->format('d/m/Y') ?? '-' }}</span></div>
                    <div class="meta-row"><span class="meta-label">KONFIRMASI:</span><span class="font-mono">{{ $batch->confirmed_at?->format('d/m/Y H:i') ?? '-' }}</span></div>
                    <div class="meta-row"><span class="meta-label">ADMIN PPIC:</span><span>{{ $batch->confirmed_by_name_snapshot ?? $batch->confirmer?->name ?? '-' }}</span></div>
                </td>
            </tr>
        </table>

        <table class="lcr-sources">
            <tr>
                <td>
                    <span class="font-bold">LCR SUMBER:</span>
                    @foreach($batch->reports as $idx => $rep)
                        <span class="font-mono">{{ $rep->lcr_report_number_snapshot }}</span> ({{ $rep->rack_label_snapshot }})@if(! $loop->last), @endif
                    @endforeach
                </td>
            </tr>
        </table>

        @foreach($splitDisplay['groups'] as $catKey => $cat)
            <table class="data-table">
                <colgroup>
                    <col style="width: 7.5mm;">
                    <col style="width: 21mm;">
                    <col style="width: 43mm;">
                    <col style="width: 11mm;">
                    <col style="width: 15mm;">
                    <col style="width: 13mm;">
                    <col style="width: 12mm;">
                    <col style="width: 14mm;">
                    <col style="width: 18mm;">
                    <col style="width: 20mm;">
                    <col style="width: 21.5mm;">
                </colgroup>
                <thead>
                    <tr>
                        <th colspan="11" class="cat-banner">{{ $cat['letter'] }}. {{ $cat['label'] }}</th>
                    </tr>
                    <tr class="col-header">
                        <th>NO</th>
                        <th>KODE CUST</th>
                        <th>ITEM BARANG</th>
                        <th>AISI</th>
                        <th>SIZE</th>
                        <th>JUMLAH TANJEK</th>
                        <th>PCS</th>
                        <th>TOTAL</th>
                        <th>TUANG</th>
                        <th>SALDO RANGKAI</th>
                        <th>PROSES TGL</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cat['rows'] as $rowIdx => $row)
                        <tr>
                            <td class="text-center font-mono">{{ $rowIdx + 1 }}</td>
                            <td class="text-left font-mono font-bold">{{ $row['production_code'] }}</td>
                            <td class="text-left">{{ $row['item_name'] }}</td>
                            <td class="text-center font-mono">{{ $row['aisi'] }}</td>
                            <td class="text-center font-mono">{{ $row['size'] }}</td>
                            <td class="text-right font-mono font-bold">{{ number_format($row['tanjek_count']) }}</td>
                            <td class="text-right font-mono">{{ number_format($row['pcs_per_tanjek']) }}</td>
                            <td class="text-right font-mono font-bold">{{ number_format($row['total_pcs']) }}</td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                    @empty
                        <tr class="empty-row">
                            <td colspan="11">Tidak ada item pada kategori {{ $cat['label'] }}.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if(!empty($cat['rows']))
                    <tfoot>
                        <tr class="subtotal-row">
                            <td colspan="5" class="text-right">SUBTOTAL {{ $cat['label'] }}</td>
                            <td class="text-right font-mono">{{ number_format($cat['tanjek_total']) }}</td>
                            <td></td>
                            <td class="text-right font-mono">{{ number_format($cat['pcs_total']) }}</td>
                            <td></td>
                            <td></td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        @endforeach

        <div class="keep-together">
            <table class="bottom-grid">
                <tr>
                    <td class="notes-col">
                        <div class="notes-box">
                            <div class="notes-title">CATATAN:</div>
                            <div style="white-space: pre-line;">{{ $batch->notes ?? '' }}</div>
                        </div>
                    </td>
                    <td class="summary-col">
                        @php
                            $wSummary = $weightSummary ?? [
                                'rows' => [],
                                'totals' => [
                                    'total_tanjek' => (int) ($snapshotData['summary']['total_tanjek'] ?? 0),
                                    'total_pcs' => (int) ($snapshotData['summary']['total_pcs'] ?? 0),
                                    'total_berat_jadi' => 0.0,
                                    'total_bruto' => 0.0,
                                ],
                                'is_incomplete' => false,
                                'problematic_count' => 0,
                                'incomplete_reasons' => [],
                            ];
                        @endphp
                        <table class="summary-table">
                            <colgroup>
                                <col style="width: 19%;">
                                <col style="width: 17%;">
                                <col style="width: 17%;">
                                <col style="width: 23.5%;">
                                <col style="width: 23.5%;">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th class="text-left">KATEGORI</th>
                                    <th class="text-right">JUMLAH TANJEK</th>
                                    <th class="text-right">TOTAL PCS</th>
                                    <th class="text-right">TOTAL BERAT JADI (KG)</th>
                                    <th class="text-right">TOTAL BERAT BRUTO (KG)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($wSummary['rows'] as $sRow)
                                    <tr>
                                        <td>{{ $sRow['label'] }}</td>
                                        <td class="text-right font-mono">{{ number_format($sRow['tanjek']) }}</td>
                                        <td class="text-right font-mono">{{ number_format($sRow['pcs']) }}</td>
                                        <td class="text-right font-mono">{{ number_format($sRow['total_berat_jadi'], 2) }}</td>
                                        <td class="text-right font-mono">{{ number_format($sRow['total_bruto'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center">Tidak ada item.</td>
                                    </tr>
                                @endforelse
                                <tr class="summary-total">
                                    <td>TOTAL</td>
                                    <td class="text-right font-mono">{{ number_format($wSummary['totals']['total_tanjek']) }}</td>
                                    <td class="text-right font-mono">{{ number_format($wSummary['totals']['total_pcs']) }}</td>
                                    <td class="text-right font-mono">{{ number_format($wSummary['totals']['total_berat_jadi'], 2) }}</td>
                                    <td class="text-right font-mono">{{ number_format($wSummary['totals']['total_bruto'], 2) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </td>
                </tr>
            </table>

            @if($wSummary['is_incomplete'])
                <div class="summary-incomplete-box">
                    <strong>ESTIMASI BELUM LENGKAP:</strong>
                    {{ $wSummary['problematic_count'] }} item bermasalah ({{ implode(', ', $wSummary['incomplete_reasons']) }}) tidak dimasukkan ke subtotal berat jadi/bruto. Total berat di atas hanya mencakup item yang memiliki kategori &amp; berat valid.
                </div>
            @endif

            <table class="sign-table">
                <tr>
                    <td>
                        <div class="sign-role">KA. BAGIAN</div>
                        <div class="sign-name">( ........................................ )</div>
                    </td>
                    <td>
                        <div class="sign-role">SPV. LAPISAN</div>
                        <div class="sign-name">( ........................................ )</div>
                    </td>
                    <td>
                        <div class="sign-role">OPERATOR OVEN</div>
                        <div class="sign-name">( ........................................ )</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
