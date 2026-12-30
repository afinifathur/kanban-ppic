<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Rincian Defect QC Sand Casting ({{ $filters['date_from'] }} s/d {{ $filters['date_to'] }})</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7.5pt;
            color: #0f172a;
            margin: 0;
            padding: 0;
            background: #ffffff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Interactive Non-print Toolbar */
        .no-print {
            background: #0f172a;
            color: #ffffff;
            padding: 8px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
            border-radius: 4px;
        }

        .no-print-title {
            font-weight: bold;
            font-size: 11pt;
            color: #f8fafc;
        }

        .btn {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            font-size: 10pt;
            cursor: pointer;
            border: none;
        }

        .btn-print {
            background: #2563eb;
            color: #ffffff;
        }

        .btn-close {
            background: #475569;
            color: #ffffff;
            margin-left: 6px;
        }

        @media print {
            .no-print {
                display: none !important;
            }
        }

        /* Document Corporate Header */
        .header {
            text-align: left;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }

        .company-name {
            font-size: 8pt;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin: 0 0 2px 0;
        }

        .report-title {
            font-size: 12pt;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.01em;
            margin: 0 0 3px 0;
            text-transform: uppercase;
        }

        .meta-strip {
            font-size: 7pt;
            color: #334155;
            background: #f8fafc;
            padding: 3px 6px;
            border: 0.5px solid #cbd5e1;
            border-radius: 2px;
            margin-top: 3px;
            line-height: 1.3;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        /* KPI Box */
        .kpi-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .kpi-table th, .kpi-table td {
            border: 0.5px solid #94a3b8;
            padding: 3px 5px;
            text-align: center;
        }

        .kpi-table th {
            background: #f1f5f9 !important;
            font-size: 6.5pt;
            font-weight: bold;
            color: #475569;
            text-transform: uppercase;
        }

        .kpi-table td {
            font-size: 9pt;
            font-weight: 800;
            font-family: 'Courier New', Courier, monospace;
            color: #0f172a;
        }

        /* Section Headings */
        .section-title {
            font-size: 9pt;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            margin: 7px 0 3px 0;
            border-left: 3px solid #2563eb;
            padding-left: 5px;
        }

        /* Tables */
        .report-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            font-size: 7.5pt;
            margin-bottom: 8px;
        }

        .report-table th, .report-table td {
            border: 0.5px solid #64748b;
            padding: 2.5px 3.5px;
            vertical-align: middle;
            line-height: 1.2;
            overflow-wrap: anywhere;
            word-wrap: break-word;
        }

        .report-table th {
            background: #0f172a !important;
            color: #ffffff !important;
            font-size: 8pt;
            font-weight: 800;
            text-align: center;
        }

        .report-table td {
            font-size: 7.5pt;
        }

        .report-table tbody tr:nth-child(even) {
            background-color: #f8fafc !important;
        }

        .report-table td.center { text-align: center; }
        .report-table td.right { text-align: right; }
        .report-table td.left { text-align: left; }
        .report-table td.bold { font-weight: bold; }
        .report-table td.mono { font-family: 'Courier New', Courier, monospace; }

        .nowrap-cell {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            overflow-wrap: normal !important;
            word-wrap: normal !important;
        }

        .item-name-clamp {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            line-height: 1.25;
        }

        .customer-sub {
            font-size: 6.5pt;
            color: #475569;
            margin-top: 1px;
            line-height: 1.15;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .report-table tfoot td {
            background: #e2e8f0 !important;
            font-weight: 800;
            font-size: 7.5pt;
            border-top: 1px solid #0f172a;
        }

        .badge-stage {
            display: inline-block;
            padding: 1px 3px;
            font-size: 6.5pt;
            font-weight: bold;
            border-radius: 2px;
            border: 0.5px solid #94a3b8;
            background: #f1f5f9 !important;
            white-space: nowrap;
        }

        .notes-text {
            font-size: 6.5pt;
            color: #475569;
            font-style: italic;
            margin-top: 2px;
        }

        thead { display: table-header-group !important; }
        tr { break-inside: avoid !important; page-break-inside: avoid !important; }
    </style>
</head>
<body>

    <!-- Non-print Toolbar -->
    <div class="no-print">
        <div class="no-print-title">
            Preview Cetak — Laporan Rincian Defect QC Sand Casting
        </div>
        <div>
            <button class="btn btn-print" onclick="window.print()">
                Cetak Dokumen / Simpan PDF
            </button>
            <button class="btn btn-close" onclick="window.close()">
                Tutup Jendela
            </button>
        </div>
    </div>

    <!-- Corporate Header -->
    <div class="header">
        <div class="company-name">PT. PERONI KARYA SENTRA</div>
        <div class="report-title">LAPORAN RINCIAN DEFECT QC — SAND CASTING</div>
        <div class="meta-strip">
            <strong>Periode Laporan:</strong> {{ \Carbon\Carbon::parse($filters['date_from'])->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($filters['date_to'])->format('d/m/Y') }}
            &nbsp;|&nbsp;
            <strong>Tahapan:</strong> {{ $filters['stage'] === 'all' ? 'SEMUA TAHAPAN' : strtoupper($stageLabels[$filters['stage']] ?? $filters['stage']) }}
            &nbsp;|&nbsp;
            <strong>Jenis Cacat:</strong> {{ ! empty($filters['selected_defect_labels']) ? implode(', ', $filters['selected_defect_labels']) : 'Semua Jenis Cacat' }}
            &nbsp;|&nbsp;
            <strong>Status Sumber:</strong> Verifikasi QC (CONFIRMED)
            &nbsp;|&nbsp;
            <strong>Dicetak Oleh:</strong> {{ auth()->user()->name ?? 'System' }} ({{ now()->format('d/m/Y H:i') }})
        </div>
    </div>

    <!-- KPI Summary Boxes -->
    <table class="kpi-table">
        <thead>
            <tr>
                <th style="width: 20%;">TOTAL DEFECT (PCS)</th>
                <th style="width: 25%;">ESTIMASI BERAT DEFECT (KG)*</th>
                <th style="width: 18%;">KTR TERDAMPAK</th>
                <th style="width: 22%;">JENIS CACAT TERBANYAK</th>
                <th style="width: 15%;">BEBAS CACAT (0 DEFECT)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="color: #b91c1c;">{{ number_format($summary['total_defect_pcs']) }} PCS</td>
                <td>{{ number_format($summary['total_estimated_kg'], 2) }} KG</td>
                <td>{{ number_format($summary['affected_ktr_count']) }} KTR</td>
                <td style="font-family: inherit; font-size: 9pt;">{{ $summary['top_defect_type'] }}</td>
                <td style="color: #047857;">{{ number_format($summary['zero_defect_ktr_count']) }} KTR</td>
            </tr>
        </tbody>
    </table>
    <div class="notes-text" style="margin-top: -6px; margin-bottom: 10px;">
        * Catatan: Metrik utama adalah kuantitas fisik (PCS). Estimasi berat dihitung berdasarkan unit weight master part dan bukan hasil timbangan riil scrap. Coverage data berat: {{ $summary['weight_coverage_pct'] }}%.
    </div>

    <!-- Section 1: Pareto Summary Table -->
    <div class="section-title">1. Ringkasan Pareto Defect (Per Jenis Cacat &amp; Tahapan)</div>
    <table class="report-table">
        <colgroup>
            <col style="width: 5%;">
            <col style="width: 22%;">
            <col style="width: 15%;">
            <col style="width: 15%;">
            <col style="width: 13%;">
            <col style="width: 16%;">
            <col style="width: 14%;">
        </colgroup>
        <thead>
            <tr>
                <th>No</th>
                <th>Jenis Cacat</th>
                <th>Tahap Produksi</th>
                <th>Jumlah Rusak (PCS)</th>
                <th>Kontribusi (%)</th>
                <th>Estimasi Berat (KG)</th>
                <th>Frekuensi KTR</th>
            </tr>
        </thead>
        <tbody>
            @forelse($paretoSummary as $pIdx => $p)
                <tr>
                    <td class="center mono">{{ $pIdx + 1 }}</td>
                    <td class="left bold">{{ $p['defect_name'] }}</td>
                    <td class="center"><span class="badge-stage">{{ $p['stage_label'] }}</span></td>
                    <td class="right bold mono" style="color: #b91c1c;">{{ number_format($p['qty_pcs']) }}</td>
                    <td class="right mono">{{ number_format($p['contribution_pct'], 1) }}%</td>
                    <td class="right mono">{{ number_format($p['estimated_kg'], 2) }}</td>
                    <td class="right mono">{{ number_format($p['ktr_count']) }} KTR</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="center" style="padding: 10px; color: #64748b;">
                        Tidak ada data defect QC pada periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if(count($paretoSummary) > 0)
            <tfoot>
                <tr>
                    <td colspan="3" class="right bold">TOTAL TERVERIFIKASI:</td>
                    <td class="right bold mono" style="color: #b91c1c;">{{ number_format($summary['total_defect_pcs']) }}</td>
                    <td class="right bold mono">100.0%</td>
                    <td class="right bold mono">{{ number_format($summary['total_estimated_kg'], 2) }}</td>
                    <td class="right bold mono">{{ number_format($summary['affected_ktr_count']) }} KTR</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <!-- Section 2: Detailed Traceability Table -->
    <div class="section-title" style="page-break-before: auto;">2. Rincian Data Defect QC (Traceability Detail)</div>
    <table class="report-table">
        <colgroup>
            <col style="width: 4%;">
            <col style="width: 9%;">
            <col style="width: 10%;">
            <col style="width: 9%;">
            <col style="width: 22%;">
            <col style="width: 9%;">
            <col style="width: 12%;">
            <col style="width: 6%;">
            <col style="width: 6%;">
            <col style="width: 6%;">
            <col style="width: 7%;">
        </colgroup>
        <thead>
            <tr>
                <th>No</th>
                <th>Tanggal Inspeksi</th>
                <th>Heat Number</th>
                <th>Kode Plan</th>
                <th>Nama Barang &amp; Customer</th>
                <th>Tahapan</th>
                <th>Jenis Cacat</th>
                <th>Qty</th>
                <th>Hasil Cor</th>
                <th>Persentase</th>
                <th>Berat (KG)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $idx => $r)
                <tr>
                    <td class="center mono">{{ $idx + 1 }}</td>
                    <td class="center mono nowrap-cell">{{ $r['date'] }}</td>
                    <td class="center mono bold nowrap-cell">{{ $r['heat_number'] }}</td>
                    <td class="center mono nowrap-cell">{{ $r['production_code'] }}</td>
                    <td class="left">
                        <div class="bold item-name-clamp">{{ $r['item_name'] }}</div>
                        <div class="customer-sub">{{ $r['customer'] }}</div>
                    </td>
                    <td class="center"><span class="badge-stage">{{ $r['stage_label'] }}</span></td>
                    <td class="left bold">{{ $r['defect_name'] }}</td>
                    <td class="right bold mono" style="color: #b91c1c;">{{ number_format($r['qty']) }}</td>
                    <td class="right mono">{{ ($r['hasil_cor'] !== null && $r['hasil_cor'] > 0) ? number_format($r['hasil_cor']) : '—' }}</td>
                    <td class="right mono" @if($r['defect_rate_pct'] !== null && $r['defect_rate_pct'] > 15) style="background-color: #fed7aa !important; color: #7c2d12; font-weight: bold;" @endif>{{ $r['defect_rate_pct'] !== null ? number_format($r['defect_rate_pct'], 2).'%' : '—' }}</td>
                    <td class="right mono">{{ $r['has_weight'] ? number_format($r['estimated_kg'], 2) : '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="center" style="padding: 10px; color: #64748b;">
                        Tidak ada data rincian defect QC yang memenuhi filter pencarian.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

</body>
</html>
