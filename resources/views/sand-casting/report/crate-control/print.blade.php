<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Pengendalian Peti — {{ $planGroup->title }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 5mm 6mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7.5pt;
            color: #0f172a;
            margin: 0;
            padding: 0;
            background: #ffffff;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .no-print {
            background: #1e293b;
            color: #ffffff;
            padding: 8px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .btn { padding: 5px 12px; border-radius: 4px; border: none; font-size: 11px; font-weight: bold; cursor: pointer; color: #fff; }
        .btn-print { background: #059669; }
        .btn-close { background: #475569; margin-left: 6px; }
        .header {
            text-align: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }
        .header h1 { margin: 0; font-size: 11.5pt; text-transform: uppercase; }
        .header .meta { margin-top: 2px; font-size: 8pt; color: #334155; }
        table.main-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 8px;
        }
        table.main-table thead {
            display: table-header-group;
        }
        tr { page-break-inside: avoid; break-inside: avoid; }
        table.main-table th {
            background-color: #17365D !important;
            color: #ffffff !important;
            font-weight: bold;
            font-size: 7.5pt;
            text-align: center;
            text-transform: uppercase;
            border: 1px solid #0f294a;
            padding: 4px 2px;
            word-wrap: break-word;
        }
        table.main-table td {
            border: 1px solid #94a3b8;
            padding: 2.5px 3px;
            font-size: 7.5pt;
            word-wrap: break-word;
        }
        tr.crate-separator td {
            background-color: #E5E7EB !important;
            color: #111827 !important;
            font-weight: bold;
            font-size: 8pt;
            padding: 4.5px 6px;
            border-top: 2px solid #475569;
            border-bottom: 1.5px solid #475569;
            page-break-after: avoid;
            break-after: avoid;
        }
        td.qty-positive {
            background-color: #DCFCE7 !important;
            color: #0f172a !important;
            font-weight: bold;
        }
        td.rsk-positive {
            color: #dc2626 !important;
            font-weight: bold;
        }
        td.cor-uncast {
            background-color: #FFEDD5 !important;
            color: #9A3412 !important;
            font-weight: bold;
            text-align: center;
        }
        tr.plan-group-summary-row td {
            background-color: #EFF6FF !important;
            color: #0f172a !important;
            font-weight: bold;
            font-size: 7pt;
            border-top: 2px solid #17365D;
            border-bottom: 2px solid #17365D;
            padding: 3.5px 2px;
            vertical-align: middle;
        }
        .summary-kg {
            display: block;
            font-size: 6.5pt;
            font-weight: normal;
            color: #334155;
            margin-top: 1px;
        }
        .section-title-stale {
            background: #be123c !important;
            color: #ffffff !important;
            padding: 4px 8px;
            font-size: 8pt;
            font-weight: bold;
            margin-top: 8px;
            page-break-after: avoid;
        }
        table.stale-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 6px;
        }
        table.stale-table th {
            background: #f1f5f9;
            border: 1px solid #94a3b8;
            padding: 3px 4px;
            font-size: 7.5pt;
            text-align: center;
            text-transform: uppercase;
        }
        table.stale-table td {
            border: 1px solid #94a3b8;
            padding: 3px 4px;
            font-size: 7.5pt;
            word-wrap: break-word;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .font-mono { font-family: monospace; }
        .font-bold { font-weight: bold; }
        @media print {
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <strong>PRINT PREVIEW — LAPORAN PENGENDALIAN PETI (A4 LANDSCAPE)</strong>
        <div>
            <button class="btn btn-print" onclick="window.print()">Cetak Dokumen</button>
            <button class="btn btn-close" onclick="window.close()">Tutup</button>
        </div>
    </div>

    <div class="header">
        <h1>LAPORAN PENGENDALIAN PETI — SAND CASTING</h1>
        <div class="meta">
            Plan Group: <strong>{{ $data['meta']['plan_group_title'] }}</strong>
            | Departemen: <strong>{{ $data['meta']['department_label'] ?? 'Gudang Jadi' }}</strong>
            | Mode: <strong>{{ $data['meta']['detail_mode_label'] ?? 'Semua Departemen' }}</strong>
            | Tanggal Plan: <strong>{{ $data['meta']['plan_date'] ?? '-' }}</strong>
            | Dicetak: <strong>{{ $data['meta']['generated_at'] }}</strong>
            | User: <strong>{{ $data['meta']['generated_by'] }}</strong>
        </div>
    </div>

    <table class="main-table">
        <thead>
            <tr>
                <th style="width:8%">PROD CODE</th>
                <th style="width:8.5%">HEAT</th>
                <th style="width:15.5%">ITEM NAME</th>
                <th style="width:5%">COR GOOD</th>
                <th style="width:5%">COR REJECT</th>
                <th style="width:4.5%">NETTO</th>
                <th style="width:4.5%">RSK NETTO</th>
                <th style="width:4.5%">OD</th>
                <th style="width:4.5%">RSK OD</th>
                <th style="width:4.5%">CNC</th>
                <th style="width:4.5%">RSK CNC</th>
                <th style="width:4.5%">BOR</th>
                <th style="width:4.5%">RSK BOR</th>
                <th style="width:4.5%">QC</th>
                <th style="width:4.5%">RSK QC</th>
                <th style="width:5.5%">GD JADI</th>
                <th style="width:6.5%">STATUS</th>
            </tr>
        </thead>
        <tbody>
            @php
                $pgSummary = $data['plan_group_summary'] ?? [];
                $pgWip = $pgSummary['wip_by_stage'] ?? [];
                $pgKg = $pgSummary['wip_weight_by_stage'] ?? [];
                $pgGdPcs = (int) ($pgSummary['gudang_jadi_pcs'] ?? 0);
                $pgGdKg = (float) ($pgSummary['gudang_jadi_kg'] ?? 0.0);
            @endphp
            <tr class="plan-group-summary-row">
                <td colspan="3">TOTAL PLAN GROUP</td>
                <td></td>
                <td></td>
                <td class="text-right font-mono">{{ number_format((int) ($pgWip['netto'] ?? 0)) }} PCS<span class="summary-kg">{{ number_format((float) ($pgKg['netto'] ?? 0.0), 2) }} KG</span></td>
                <td></td>
                <td class="text-right font-mono">{{ number_format((int) ($pgWip['bubut_od'] ?? 0)) }} PCS<span class="summary-kg">{{ number_format((float) ($pgKg['bubut_od'] ?? 0.0), 2) }} KG</span></td>
                <td></td>
                <td class="text-right font-mono">{{ number_format((int) ($pgWip['bubut_cnc'] ?? 0)) }} PCS<span class="summary-kg">{{ number_format((float) ($pgKg['bubut_cnc'] ?? 0.0), 2) }} KG</span></td>
                <td></td>
                <td class="text-right font-mono">{{ number_format((int) ($pgWip['bor'] ?? 0)) }} PCS<span class="summary-kg">{{ number_format((float) ($pgKg['bor'] ?? 0.0), 2) }} KG</span></td>
                <td></td>
                <td class="text-right font-mono">{{ number_format((int) ($pgWip['qc'] ?? 0)) }} PCS<span class="summary-kg">{{ number_format((float) ($pgKg['qc'] ?? 0.0), 2) }} KG</span></td>
                <td></td>
                <td class="text-right font-mono">{{ number_format($pgGdPcs) }} PCS<span class="summary-kg">{{ number_format($pgGdKg, 2) }} KG</span></td>
                <td></td>
            </tr>
            @foreach($data['crate_groups'] as $grp)
                <tr class="crate-separator">
                    <td colspan="17">
                        PETI {{ $grp['crate_number'] }} — {{ $grp['totals']['item_count'] }} Item | COR Good: {{ number_format($grp['totals']['cor_good_pcs']) }} | WIP: {{ number_format($grp['totals']['total_wip_pcs']) }} | Rusak: {{ number_format($grp['totals']['total_rusak_pcs']) }} | Gudang Jadi: {{ number_format($grp['totals']['gudang_jadi_pcs']) }}@if(($grp['totals']['cor_reject_pcs'] ?? 0) > 0) | COR Reject: {{ number_format($grp['totals']['cor_reject_pcs']) }}@endif
                    </td>
                </tr>
                @foreach($grp['items'] as $row)
                    @php
                        $corGood = (int) ($row['cor_good_pcs'] ?? 0);
                        $corReject = (int) ($row['cor_reject_pcs'] ?? 0);
                        $netto = (int) ($row['wip_by_stage']['netto'] ?? 0);
                        $rskNetto = (int) ($row['rusak_by_stage']['netto'] ?? 0);
                        $od = (int) ($row['wip_by_stage']['bubut_od'] ?? 0);
                        $rskOd = (int) ($row['rusak_by_stage']['bubut_od'] ?? 0);
                        $cnc = (int) ($row['wip_by_stage']['bubut_cnc'] ?? 0);
                        $rskCnc = (int) ($row['rusak_by_stage']['bubut_cnc'] ?? 0);
                        $bor = (int) ($row['wip_by_stage']['bor'] ?? 0);
                        $rskBor = (int) ($row['rusak_by_stage']['bor'] ?? 0);
                        $qc = (int) ($row['wip_by_stage']['qc'] ?? 0);
                        $rskQc = (int) ($row['rusak_by_stage']['qc'] ?? 0);
                        $gdJadi = (int) ($row['gudang_jadi_pcs'] ?? 0);
                    @endphp
                    <tr>
                        <td class="font-mono font-bold">{{ $row['production_code'] }}</td>
                        <td class="font-mono font-bold">{{ $row['heat_number'] }}</td>
                        <td>{{ $row['item_name'] }}</td>
                        <td class="text-right font-mono {{ $corGood > 0 ? 'qty-positive' : '' }}">{{ $corGood !== 0 ? number_format($corGood) : '' }}</td>
                        <td class="text-right font-mono">{{ $corReject !== 0 ? number_format($corReject) : '' }}</td>
                        <td class="text-right font-mono {{ $netto > 0 ? 'qty-positive' : '' }}">{{ $netto !== 0 ? number_format($netto) : '' }}</td>
                        <td class="text-right font-mono {{ $rskNetto > 0 ? 'rsk-positive' : '' }}">{{ $rskNetto !== 0 ? number_format($rskNetto) : '' }}</td>
                        <td class="text-right font-mono {{ $od > 0 ? 'qty-positive' : '' }}">{{ $od !== 0 ? number_format($od) : '' }}</td>
                        <td class="text-right font-mono {{ $rskOd > 0 ? 'rsk-positive' : '' }}">{{ $rskOd !== 0 ? number_format($rskOd) : '' }}</td>
                        <td class="text-right font-mono {{ $cnc > 0 ? 'qty-positive' : '' }}">{{ $cnc !== 0 ? number_format($cnc) : '' }}</td>
                        <td class="text-right font-mono {{ $rskCnc > 0 ? 'rsk-positive' : '' }}">{{ $rskCnc !== 0 ? number_format($rskCnc) : '' }}</td>
                        <td class="text-right font-mono {{ $bor > 0 ? 'qty-positive' : '' }}">{{ $bor !== 0 ? number_format($bor) : '' }}</td>
                        <td class="text-right font-mono {{ $rskBor > 0 ? 'rsk-positive' : '' }}">{{ $rskBor !== 0 ? number_format($rskBor) : '' }}</td>
                        <td class="text-right font-mono {{ $qc > 0 ? 'qty-positive' : '' }}">{{ $qc !== 0 ? number_format($qc) : '' }}</td>
                        <td class="text-right font-mono {{ $rskQc > 0 ? 'rsk-positive' : '' }}">{{ $rskQc !== 0 ? number_format($rskQc) : '' }}</td>
                        <td class="text-right font-mono {{ $gdJadi > 0 ? 'qty-positive' : '' }}">{{ $gdJadi !== 0 ? number_format($gdJadi) : '' }}</td>
                        <td class="text-center">{{ $row['status_label'] }}</td>
                    </tr>
                @endforeach
            @endforeach

            @if(!empty($data['unassigned_rows']))
                @php
                    $unassignedHeatCount = count(array_filter($data['unassigned_rows'], fn (array $r) => ! ($r['is_uncast'] ?? false)));
                    $unassignedUncastCount = count($data['unassigned_rows']) - $unassignedHeatCount;
                @endphp
                <tr class="crate-separator">
                    <td colspan="17">
                        BELUM MASUK PETI — {{ $unassignedHeatCount }} Item @if($unassignedUncastCount > 0)| Belum Dicor: {{ $unassignedUncastCount }} Item @endif
                    </td>
                </tr>
                @foreach($data['unassigned_rows'] as $row)
                    @php
                        $isUncast = (bool) ($row['is_uncast'] ?? false);
                        $corGood = (int) ($row['cor_good_pcs'] ?? 0);
                        $corReject = (int) ($row['cor_reject_pcs'] ?? 0);
                        $netto = (int) ($row['wip_by_stage']['netto'] ?? 0);
                        $rskNetto = (int) ($row['rusak_by_stage']['netto'] ?? 0);
                        $od = (int) ($row['wip_by_stage']['bubut_od'] ?? 0);
                        $rskOd = (int) ($row['rusak_by_stage']['bubut_od'] ?? 0);
                        $cnc = (int) ($row['wip_by_stage']['bubut_cnc'] ?? 0);
                        $rskCnc = (int) ($row['rusak_by_stage']['bubut_cnc'] ?? 0);
                        $bor = (int) ($row['wip_by_stage']['bor'] ?? 0);
                        $rskBor = (int) ($row['rusak_by_stage']['bor'] ?? 0);
                        $qc = (int) ($row['wip_by_stage']['qc'] ?? 0);
                        $rskQc = (int) ($row['rusak_by_stage']['qc'] ?? 0);
                        $gdJadi = (int) ($row['gudang_jadi_pcs'] ?? 0);
                    @endphp
                    <tr>
                        <td class="font-mono font-bold">{{ $row['production_code'] }}</td>
                        <td class="font-mono font-bold">{{ $isUncast ? '' : $row['heat_number'] }}</td>
                        <td>{{ $row['item_name'] }}</td>
                        @if($isUncast)
                            <td class="cor-uncast">COR</td>
                        @else
                            <td class="text-right font-mono {{ $corGood > 0 ? 'qty-positive' : '' }}">{{ $corGood !== 0 ? number_format($corGood) : '' }}</td>
                        @endif
                        <td class="text-right font-mono">{{ $isUncast ? '' : ($corReject !== 0 ? number_format($corReject) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $netto > 0 ? 'qty-positive' : '' }}">{{ $isUncast ? '' : ($netto !== 0 ? number_format($netto) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $rskNetto > 0 ? 'rsk-positive' : '' }}">{{ $isUncast ? '' : ($rskNetto !== 0 ? number_format($rskNetto) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $od > 0 ? 'qty-positive' : '' }}">{{ $isUncast ? '' : ($od !== 0 ? number_format($od) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $rskOd > 0 ? 'rsk-positive' : '' }}">{{ $isUncast ? '' : ($rskOd !== 0 ? number_format($rskOd) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $cnc > 0 ? 'qty-positive' : '' }}">{{ $isUncast ? '' : ($cnc !== 0 ? number_format($cnc) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $rskCnc > 0 ? 'rsk-positive' : '' }}">{{ $isUncast ? '' : ($rskCnc !== 0 ? number_format($rskCnc) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $bor > 0 ? 'qty-positive' : '' }}">{{ $isUncast ? '' : ($bor !== 0 ? number_format($bor) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $rskBor > 0 ? 'rsk-positive' : '' }}">{{ $isUncast ? '' : ($rskBor !== 0 ? number_format($rskBor) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $qc > 0 ? 'qty-positive' : '' }}">{{ $isUncast ? '' : ($qc !== 0 ? number_format($qc) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $rskQc > 0 ? 'rsk-positive' : '' }}">{{ $isUncast ? '' : ($rskQc !== 0 ? number_format($rskQc) : '') }}</td>
                        <td class="text-right font-mono {{ !$isUncast && $gdJadi > 0 ? 'qty-positive' : '' }}">{{ $isUncast ? '' : ($gdJadi !== 0 ? number_format($gdJadi) : '') }}</td>
                        <td class="text-center">{{ $row['status_label'] }}</td>
                    </tr>
                @endforeach
            @endif
        </tbody>
    </table>

    @if(!empty($data['stale_assignments']))
        <div class="section-title-stale">PERINGATAN STALE ASSIGNMENT ({{ count($data['stale_assignments']) }} Data)</div>
        <table class="stale-table">
            <thead>
                <tr>
                    <th style="width:20%">Production Code Lama</th>
                    <th style="width:20%">Heat Number</th>
                    <th style="width:15%">Nomor Peti Lama</th>
                    <th style="width:45%">Alasan Stale</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['stale_assignments'] as $stale)
                    <tr>
                        <td class="font-mono font-bold">{{ $stale['production_code'] }}</td>
                        <td class="font-mono">{{ $stale['heat_number'] }}</td>
                        <td class="text-center font-bold">Peti {{ $stale['crate_number'] }}</td>
                        <td>{{ $stale['reason'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
