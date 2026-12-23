<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stiker Keranjang - {{ $stock->heat_number }}</title>
    <script src="{{ asset('js/tailwindcss.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('css/all.min.css') }}">
    <style>
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        @page {
            size: 90mm 50mm;
            margin: 0;
        }

        body {
            font-family: 'Courier New', Courier, monospace, 'Liberation Mono', monospace;
            background: #f1f5f9;
            margin: 0;
            padding: 16px;
            color: #000000;
        }

        /* Non-print toolbar */
        .no-print-toolbar {
            max-width: 90mm;
            margin: 0 auto 12px auto;
            background: #1e293b;
            color: #ffffff;
            padding: 8px 12px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        /* 90mm x 50mm Thermal Label Canvas (Identical to Lost Wax Input Cor) */
        .label-page {
            width: 90mm;
            height: 50mm;
            max-width: 90mm;
            max-height: 50mm;
            background: #ffffff;
            border: 2px solid #000000;
            padding: 1.5mm;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            margin: 0 auto 16px auto;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.15);
            position: relative;
            overflow: hidden;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .sticker-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1.5mm;
            border-bottom: 2px solid #000000;
            padding-bottom: 0.7mm;
            flex-shrink: 0;
        }

        .heat-block {
            min-width: 0;
            flex: 1;
        }

        .field-label {
            font-size: 7pt;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            line-height: 1;
            margin-bottom: 0.4mm;
        }

        .heat-value {
            font-size: 15pt;
            font-weight: 900;
            letter-spacing: 0.5px;
            line-height: 1.05;
            word-break: break-all;
        }

        .cancelled-badge {
            border: 2px solid #000000;
            background: #000000;
            color: #ffffff;
            font-size: 8.5pt;
            font-weight: 900;
            letter-spacing: 0.6px;
            padding: 0.8mm 1.8mm;
            line-height: 1;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .sticker-body {
            flex: 0 0 auto;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            padding: 0.6mm 0 0.8mm 0;
            min-height: 0;
            overflow: hidden;
        }

        .item-name-value {
            font-weight: 900;
            line-height: 1.15;
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .sticker-footer {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            border-top: 2px solid #000000;
            padding-top: 0.7mm;
            flex-shrink: 0;
        }

        .qty-value {
            font-size: 15pt;
            font-weight: 900;
            line-height: 1;
            white-space: nowrap;
        }

        @media print {
            body {
                background: none !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .no-print {
                display: none !important;
            }

            .label-page {
                box-shadow: none !important;
                margin: 0 !important;
                page-break-after: auto !important;
                break-after: auto !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
        }
    </style>
</head>
<body>
    @php
        $itemName = trim((string) $stock->item_name);
        $nameLen = mb_strlen($itemName);
        $itemFontSize = $nameLen > 75 ? '8pt' : ($nameLen > 50 ? '9pt' : '10.5pt');
        $isCancelled = $stock->status === \App\Models\FittingLegacyStock::STATUS_CANCELLED;
    @endphp

    <!-- Non-Print Toolbar -->
    <div class="no-print no-print-toolbar">
        <a href="{{ route('fitting.legacy-stock.print', $stock) }}"
           class="inline-flex items-center text-xs font-semibold text-slate-300 hover:text-white transition-colors">
            <i class="fas fa-arrow-left mr-1.5"></i> Kembali
        </a>

        <button type="button"
                onclick="window.print()"
                class="inline-flex items-center px-3 py-1.5 rounded bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold transition-colors">
            <i class="fas fa-print mr-1.5"></i> Browser Print
        </button>
    </div>

    <!-- 90mm x 50mm Basket Sticker -->
    <div class="label-page">
        <div class="sticker-header">
            <div class="heat-block">
                <div class="field-label">HEAT NUMBER</div>
                <div class="heat-value">{{ $stock->heat_number }}</div>
            </div>
            @if($isCancelled)
                <div class="cancelled-badge">DIBATALKAN</div>
            @endif
        </div>

        <div class="sticker-body">
            <div class="field-label">NAMA BARANG</div>
            <div class="item-name-value" style="font-size: {{ $itemFontSize }};">{{ $itemName }}</div>
        </div>

        <div class="sticker-footer">
            <span class="field-label" style="margin-bottom: 0; font-size: 8pt;">JUMLAH</span>
            <span class="qty-value">{{ number_format($stock->qty, 0, ',', '.') }} PCS</span>
        </div>
    </div>
</body>
</html>
