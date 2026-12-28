@extends('layouts.app')

@section('title', 'Laporan Pengendalian Peti — ' . $planGroup->title)

@section('top_bar')
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 w-full">
    <div>
        <h1 class="text-lg font-bold text-slate-800 flex items-center gap-2">
            <i class="fas fa-box-open text-emerald-600"></i>
            <span>Laporan Pengendalian Peti — {{ $planGroup->title }}</span>
        </h1>
        <p class="text-xs text-slate-500">Tanggal Plan: {{ $data['meta']['plan_date'] ?? '-' }} | Dicetak: {{ $data['meta']['generated_at'] }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('sand-casting.report.pengendalian-peti.index') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50">
            <i class="fas fa-arrow-left mr-1"></i>Daftar
        </a>
        @if($canMutate)
            <a href="{{ route('sand-casting.report.pengendalian-peti.setup', $planGroup) }}" class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold">
                <i class="fas fa-boxes mr-1"></i>Pengaturan Peti
            </a>
        @endif
        <a href="{{ route('sand-casting.report.pengendalian-peti.export.excel', $planGroup) }}" class="px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
            <i class="fas fa-file-excel mr-1"></i>Export Excel
        </a>
        <a href="{{ route('sand-casting.report.pengendalian-peti.export.pdf', array_merge(['planGroup' => $planGroup], $filters ?? [])) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">
            <i class="fas fa-file-pdf mr-1"></i>Export PDF
        </a>
    </div>
</div>
@endsection

@section('content')
<div class="max-w-7xl mx-auto px-4 py-5 space-y-4">
    {{-- Filter Panel (Departemen & Mode Detail) --}}
    @php
        $activeDepartment = $filters['department'] ?? ($data['meta']['department'] ?? 'gudang_jadi');
        $activeDetailMode = $filters['detail_mode'] ?? ($data['meta']['detail_mode'] ?? 'non_detail');
        $isGudangJadi = $activeDepartment === 'gudang_jadi';
    @endphp
    <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
        <form action="{{ route('sand-casting.report.pengendalian-peti.report', $planGroup) }}" method="GET" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            <div>
                <label for="department" class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                    Departemen
                </label>
                <select name="department" id="department"
                        class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-lg text-xs font-semibold text-slate-900 focus:bg-white focus:border-emerald-600 outline-none">
                    @foreach(\App\Services\SandCasting\CrateControlReportService::FILTER_DEPARTMENTS as $deptKey => $deptLabel)
                        <option value="{{ $deptKey }}" {{ $activeDepartment === $deptKey ? 'selected' : '' }}>
                            {{ $deptLabel }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="detail_mode" class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                    Mode Detail
                </label>
                <select name="detail_mode" id="detail_mode"
                        {{ $isGudangJadi ? 'disabled' : '' }}
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-semibold outline-none {{ $isGudangJadi ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-slate-50 text-slate-900 focus:bg-white focus:border-emerald-600' }}">
                    @foreach(\App\Services\SandCasting\CrateControlReportService::FILTER_DETAIL_MODES as $modeKey => $modeLabel)
                        <option value="{{ $modeKey }}" {{ $activeDetailMode === $modeKey ? 'selected' : '' }}>
                            {{ $modeLabel }}
                        </option>
                    @endforeach
                </select>
                <input type="hidden" name="detail_mode" id="detail_mode_fallback" value="{{ $activeDetailMode }}" {{ $isGudangJadi ? '' : 'disabled' }}>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold">
                    <i class="fas fa-filter mr-1"></i>Terapkan Filter
                </button>
                <a href="{{ route('sand-casting.report.pengendalian-peti.report', ['planGroup' => $planGroup, 'department' => 'gudang_jadi', 'detail_mode' => 'non_detail']) }}"
                   class="px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                    Reset
                </a>
            </div>

            <div class="text-[11px] text-slate-500">
                <span id="detailModeHint" class="{{ $isGudangJadi ? '' : 'hidden' }}">
                    Pilihan Detail tidak berpengaruh untuk Gudang Jadi (menampilkan semua departemen).
                </span>
            </div>
        </form>
    </div>

    {{-- Summary Strip --}}
    @php $sum = $data['summary']; @endphp
    <div class="grid grid-cols-2 sm:grid-cols-6 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-3">
            <div class="text-[11px] text-slate-500 font-semibold">Total COR Good</div>
            <div class="text-lg font-black text-slate-900 font-mono">{{ number_format($sum['cor_good_pcs']) }} PCS</div>
        </div>
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-3">
            <div class="text-[11px] text-amber-800 font-semibold">Total WIP</div>
            <div class="text-lg font-black text-amber-700 font-mono">{{ number_format($sum['total_wip_pcs']) }} PCS</div>
        </div>
        <div class="bg-rose-50 border border-rose-200 rounded-xl p-3">
            <div class="text-[11px] text-rose-800 font-semibold">Total Rusak</div>
            <div class="text-lg font-black text-rose-700 font-mono">{{ number_format($sum['total_rusak_pcs']) }} PCS</div>
        </div>
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3">
            <div class="text-[11px] text-emerald-800 font-semibold">Gudang Jadi</div>
            <div class="text-lg font-black text-emerald-700 font-mono">{{ number_format($sum['gudang_jadi_pcs']) }} PCS</div>
        </div>
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
            <div class="text-[11px] text-slate-600 font-semibold">COR Reject</div>
            <div class="text-lg font-black text-slate-700 font-mono">{{ number_format($sum['cor_reject_pcs']) }} PCS</div>
        </div>
        <div class="bg-orange-50 border border-orange-200 rounded-xl p-3">
            <div class="text-[11px] text-orange-800 font-semibold">Belum Dicor</div>
            <div class="text-lg font-black text-orange-700 font-mono">{{ number_format($sum['uncast_count'] ?? 0) }} Kode</div>
        </div>
    </div>

    {{-- Crate Groups (Peti 1, Peti 2, ...) --}}
    @forelse($data['crate_groups'] as $grp)
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-4 py-2.5 bg-slate-800 text-white flex items-center justify-between text-xs">
                <span class="font-bold"><i class="fas fa-box mr-1.5 text-emerald-400"></i>PETI {{ $grp['crate_number'] }} ({{ $grp['totals']['item_count'] }} item)</span>
                <span class="font-mono text-[11px] text-slate-200">
                    COR: {{ number_format($grp['totals']['cor_good_pcs']) }} | WIP: {{ number_format($grp['totals']['total_wip_pcs']) }} | Rusak: {{ number_format($grp['totals']['total_rusak_pcs']) }} | GD Jadi: {{ number_format($grp['totals']['gudang_jadi_pcs']) }}
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 text-[10px] uppercase border-b border-slate-200">
                            <th class="py-2 px-2">Prod Code</th>
                            <th class="py-2 px-2">Heat</th>
                            <th class="py-2 px-2">Item Name</th>
                            <th class="py-2 px-1.5 text-right">COR Good</th>
                            <th class="py-2 px-1.5 text-right">COR Reject</th>
                            <th class="py-2 px-1.5 text-right">Netto</th>
                            <th class="py-2 px-1.5 text-right">RSK Netto</th>
                            <th class="py-2 px-1.5 text-right">OD</th>
                            <th class="py-2 px-1.5 text-right">RSK OD</th>
                            <th class="py-2 px-1.5 text-right">CNC</th>
                            <th class="py-2 px-1.5 text-right">RSK CNC</th>
                            <th class="py-2 px-1.5 text-right">Bor</th>
                            <th class="py-2 px-1.5 text-right">RSK Bor</th>
                            <th class="py-2 px-1.5 text-right">QC</th>
                            <th class="py-2 px-1.5 text-right">RSK QC</th>
                            <th class="py-2 px-1.5 text-right">GD Jadi</th>
                            <th class="py-2 px-2 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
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
                            <tr class="hover:bg-slate-50">
                                <td class="py-2 px-2 font-mono font-bold text-slate-900 whitespace-nowrap">{{ $row['production_code'] }}</td>
                                <td class="py-2 px-2 font-mono font-bold text-blue-700 whitespace-nowrap">{{ $row['heat_number'] }}</td>
                                <td class="py-2 px-2 text-slate-800">{{ $row['item_name'] }}</td>
                                <td class="py-2 px-1.5 text-right font-mono font-bold {{ $corGood > 0 ? 'bg-emerald-50 text-slate-900' : '' }}">{{ $corGood !== 0 ? number_format($corGood) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono">{{ $corReject !== 0 ? number_format($corReject) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $netto > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $netto !== 0 ? number_format($netto) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $rskNetto > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $rskNetto !== 0 ? number_format($rskNetto) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $od > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $od !== 0 ? number_format($od) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $rskOd > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $rskOd !== 0 ? number_format($rskOd) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $cnc > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $cnc !== 0 ? number_format($cnc) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $rskCnc > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $rskCnc !== 0 ? number_format($rskCnc) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $bor > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $bor !== 0 ? number_format($bor) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $rskBor > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $rskBor !== 0 ? number_format($rskBor) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $qc > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $qc !== 0 ? number_format($qc) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ $rskQc > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $rskQc !== 0 ? number_format($rskQc) : '' }}</td>
                                <td class="py-2 px-1.5 text-right font-mono font-bold {{ $gdJadi > 0 ? 'bg-emerald-50 text-emerald-800' : '' }}">{{ $gdJadi !== 0 ? number_format($gdJadi) : '' }}</td>
                                <td class="py-2 px-2 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $row['status_label'] === 'SELESAI GUDANG JADI' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $row['status_label'] }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="bg-white rounded-xl border border-slate-200 p-6 text-center text-xs text-slate-400">
            Belum ada kombinasi Production Code + Heat Number yang dimasukkan ke nomor peti.
        </div>
    @endforelse

    {{-- Belum Masuk Peti --}}
    @if(!empty($data['unassigned_rows']))
        @php
            $unassignedHeatCount = count(array_filter($data['unassigned_rows'], fn (array $r) => ! ($r['is_uncast'] ?? false)));
            $unassignedUncastCount = count($data['unassigned_rows']) - $unassignedHeatCount;
        @endphp
        <div class="bg-white rounded-xl shadow-sm border border-amber-300 overflow-hidden">
            <div class="px-4 py-2.5 bg-amber-600 text-white text-xs font-bold">
                <i class="fas fa-exclamation-circle mr-1.5"></i>Belum Masuk Peti ({{ $unassignedHeatCount }} item @if($unassignedUncastCount > 0)| {{ $unassignedUncastCount }} Belum Dicor @endif)
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-amber-50 text-amber-900 text-[10px] uppercase border-b border-amber-200">
                            <th class="py-2 px-2">Prod Code</th>
                            <th class="py-2 px-2">Heat</th>
                            <th class="py-2 px-2">Item Name</th>
                            <th class="py-2 px-1.5 text-right">COR Good</th>
                            <th class="py-2 px-1.5 text-right">COR Reject</th>
                            <th class="py-2 px-1.5 text-right">Netto</th>
                            <th class="py-2 px-1.5 text-right">RSK Netto</th>
                            <th class="py-2 px-1.5 text-right">OD</th>
                            <th class="py-2 px-1.5 text-right">RSK OD</th>
                            <th class="py-2 px-1.5 text-right">CNC</th>
                            <th class="py-2 px-1.5 text-right">RSK CNC</th>
                            <th class="py-2 px-1.5 text-right">Bor</th>
                            <th class="py-2 px-1.5 text-right">RSK Bor</th>
                            <th class="py-2 px-1.5 text-right">QC</th>
                            <th class="py-2 px-1.5 text-right">RSK QC</th>
                            <th class="py-2 px-1.5 text-right">GD Jadi</th>
                            <th class="py-2 px-2 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-amber-100">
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
                                <td class="py-2 px-2 font-mono font-bold">{{ $row['production_code'] }}</td>
                                <td class="py-2 px-2 font-mono font-bold text-blue-700">{{ $isUncast ? '' : $row['heat_number'] }}</td>
                                <td class="py-2 px-2">{{ $row['item_name'] }}</td>
                                @if($isUncast)
                                    <td class="py-2 px-1.5 text-center font-bold bg-orange-100 text-orange-800">COR</td>
                                @else
                                    <td class="py-2 px-1.5 text-right font-mono font-bold {{ $corGood > 0 ? 'bg-emerald-50 text-slate-900' : '' }}">{{ $corGood !== 0 ? number_format($corGood) : '' }}</td>
                                @endif
                                <td class="py-2 px-1.5 text-right font-mono">{{ $isUncast ? '' : ($corReject !== 0 ? number_format($corReject) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $netto > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $isUncast ? '' : ($netto !== 0 ? number_format($netto) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $rskNetto > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $isUncast ? '' : ($rskNetto !== 0 ? number_format($rskNetto) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $od > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $isUncast ? '' : ($od !== 0 ? number_format($od) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $rskOd > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $isUncast ? '' : ($rskOd !== 0 ? number_format($rskOd) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $cnc > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $isUncast ? '' : ($cnc !== 0 ? number_format($cnc) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $rskCnc > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $isUncast ? '' : ($rskCnc !== 0 ? number_format($rskCnc) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $bor > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $isUncast ? '' : ($bor !== 0 ? number_format($bor) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $rskBor > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $isUncast ? '' : ($rskBor !== 0 ? number_format($rskBor) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $qc > 0 ? 'bg-emerald-50 font-bold text-slate-900' : '' }}">{{ $isUncast ? '' : ($qc !== 0 ? number_format($qc) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono {{ !$isUncast && $rskQc > 0 ? 'text-rose-600 font-bold' : '' }}">{{ $isUncast ? '' : ($rskQc !== 0 ? number_format($rskQc) : '') }}</td>
                                <td class="py-2 px-1.5 text-right font-mono font-bold {{ !$isUncast && $gdJadi > 0 ? 'bg-emerald-50 text-emerald-800' : '' }}">{{ $isUncast ? '' : ($gdJadi !== 0 ? number_format($gdJadi) : '') }}</td>
                                <td class="py-2 px-2 text-center">
                                    @if($isUncast)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-orange-100 text-orange-800">BELUM DICOR</span>
                                    @else
                                        {{ $row['status_label'] }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Stale Assignments --}}
    @if(!empty($data['stale_assignments']))
        <div class="bg-rose-50 border border-rose-300 rounded-xl p-4 space-y-2">
            <div class="text-xs font-bold text-rose-900">
                <i class="fas fa-exclamation-triangle mr-1.5"></i>Stale Assignment ({{ count($data['stale_assignments']) }} data tidak digabung ke isi peti aktif)
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs bg-white rounded-lg overflow-hidden border border-rose-200">
                    <thead>
                        <tr class="bg-rose-100 text-rose-900 text-[11px]">
                            <th class="py-1.5 px-3">Production Code Lama</th>
                            <th class="py-1.5 px-3">Heat Number</th>
                            <th class="py-1.5 px-3">Nomor Peti Lama</th>
                            <th class="py-1.5 px-3">Alasan Stale</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-100">
                        @foreach($data['stale_assignments'] as $stale)
                            <tr>
                                <td class="py-1.5 px-3 font-mono font-bold">{{ $stale['production_code'] }}</td>
                                <td class="py-1.5 px-3 font-mono">{{ $stale['heat_number'] }}</td>
                                <td class="py-1.5 px-3 font-bold">Peti {{ $stale['crate_number'] }}</td>
                                <td class="py-1.5 px-3 text-rose-800">{{ $stale['reason'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

<script>
(function () {
    const deptEl = document.getElementById('department');
    const modeEl = document.getElementById('detail_mode');
    const fallbackEl = document.getElementById('detail_mode_fallback');
    const hintEl = document.getElementById('detailModeHint');
    if (!deptEl || !modeEl || !fallbackEl) return;

    function syncDetailModeState() {
        const isGd = deptEl.value === 'gudang_jadi';
        modeEl.disabled = isGd;
        fallbackEl.disabled = !isGd;
        fallbackEl.value = modeEl.value;
        if (hintEl) {
            hintEl.classList.toggle('hidden', !isGd);
        }
        modeEl.className = 'w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-semibold outline-none ' +
            (isGd ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-slate-50 text-slate-900 focus:bg-white focus:border-emerald-600');
    }

    deptEl.addEventListener('change', syncDetailModeState);
    modeEl.addEventListener('change', () => { fallbackEl.value = modeEl.value; });
})();
</script>
@endsection
