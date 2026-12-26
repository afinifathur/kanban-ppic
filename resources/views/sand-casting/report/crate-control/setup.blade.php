@extends('layouts.app')

@section('title', 'Pengaturan Peti — ' . $planGroup->title)

@section('top_bar')
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 w-full">
    <div>
        <h1 class="text-lg font-bold text-slate-800 flex items-center gap-2">
            <i class="fas fa-boxes text-amber-600"></i>
            <span>Pengaturan Peti — {{ $planGroup->title }}</span>
        </h1>
        <p class="text-xs text-slate-500">Tanggal Plan: {{ $data['plan_group']['plan_date'] ?? '-' }} | Scope: {{ $data['plan_group']['product_scope'] ?? '-' }}</p>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('sand-casting.report.pengendalian-peti.index') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50">
            <i class="fas fa-arrow-left mr-1"></i>Daftar Plan Group
        </a>
        <a href="{{ route('sand-casting.report.pengendalian-peti.report', $planGroup) }}" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
            <i class="fas fa-file-alt mr-1"></i>Lihat Laporan
        </a>
    </div>
</div>
@endsection

@section('content')
<div class="max-w-7xl mx-auto px-4 py-5 space-y-4">
    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-xl px-4 py-3 text-xs font-semibold">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="bg-rose-50 border border-rose-300 text-rose-900 rounded-xl px-4 py-3 text-xs font-semibold">
            {{ session('error') }}
        </div>
    @endif
    @if($errors->any())
        <div class="bg-rose-50 border border-rose-300 text-rose-900 rounded-xl px-4 py-3 text-xs space-y-1">
            @foreach($errors->all() as $err)
                <div>• {{ $err }}</div>
            @endforeach
        </div>
    @endif

    {{-- Progress Summary --}}
    @php $sum = $data['summary']; @endphp
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-3">
            <div class="text-[11px] text-slate-500 font-semibold">Kombinasi Code + Heat</div>
            <div class="text-xl font-black text-slate-900">{{ $sum['total_combinations'] }}</div>
        </div>
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3">
            <div class="text-[11px] text-emerald-800 font-semibold">Sudah Masuk Peti</div>
            <div class="text-xl font-black text-emerald-700">{{ $sum['assigned_count'] }}</div>
        </div>
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-3">
            <div class="text-[11px] text-amber-800 font-semibold">Belum Masuk Peti</div>
            <div class="text-xl font-black text-amber-700">{{ $sum['unassigned_count'] }}</div>
        </div>
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
            <div class="text-[11px] text-slate-600 font-semibold">Belum Dicor</div>
            <div class="text-xl font-black text-slate-700">{{ $sum['uncast_count'] }}</div>
        </div>
        <div class="bg-rose-50 border border-rose-200 rounded-xl p-3">
            <div class="text-[11px] text-rose-800 font-semibold">Stale Assignment</div>
            <div class="text-xl font-black text-rose-700">{{ $sum['stale_count'] }}</div>
        </div>
    </div>

    {{-- Stale Assignment Warning --}}
    @if(!empty($data['stale_assignments']))
        <div class="bg-rose-50 border border-rose-300 rounded-xl p-4 space-y-2">
            <div class="text-xs font-bold text-rose-900 flex items-center gap-1.5">
                <i class="fas fa-exclamation-triangle"></i>
                <span>Peringatan Stale Assignment ({{ count($data['stale_assignments']) }} data tidak dipakai di laporan aktif)</span>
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

    {{-- Setup Table Form --}}
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <form action="{{ route('sand-casting.report.pengendalian-peti.save', $planGroup) }}" method="POST">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-800 text-white text-[11px] uppercase tracking-wider">
                            <th class="py-2.5 px-3 text-center w-10">No</th>
                            <th class="py-2.5 px-3">Production Code</th>
                            <th class="py-2.5 px-3">Customer</th>
                            <th class="py-2.5 px-3">Item Name</th>
                            <th class="py-2.5 px-3">Heat Number</th>
                            <th class="py-2.5 px-3">AISI</th>
                            <th class="py-2.5 px-3">Size</th>
                            <th class="py-2.5 px-3 text-right">COR Good</th>
                            <th class="py-2.5 px-3 w-36">Nomor Peti</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @php $no = 1; @endphp
                        @foreach($data['rows'] as $idx => $row)
                            <tr class="hover:bg-slate-50">
                                <td class="py-2 px-3 text-center text-slate-500">{{ $no++ }}</td>
                                <td class="py-2 px-3 font-mono font-bold text-slate-900">{{ $row['production_code'] }}</td>
                                <td class="py-2 px-3 text-slate-700">{{ $row['customer'] }}</td>
                                <td class="py-2 px-3 text-slate-800">{{ $row['item_name'] }}</td>
                                <td class="py-2 px-3 font-mono font-bold text-blue-700">{{ $row['heat_number'] }}</td>
                                <td class="py-2 px-3">{{ $row['aisi'] }}</td>
                                <td class="py-2 px-3">{{ $row['size'] }}</td>
                                <td class="py-2 px-3 text-right font-mono font-bold">{{ number_format($row['cor_good_pcs']) }}</td>
                                <td class="py-2 px-3">
                                    <input type="hidden" name="assignments[{{ $idx }}][production_code]" value="{{ $row['production_code'] }}">
                                    <input type="hidden" name="assignments[{{ $idx }}][heat_number]" value="{{ $row['heat_number'] }}">
                                    <input type="text"
                                           name="assignments[{{ $idx }}][crate_number]"
                                           value="{{ old("assignments.{$idx}.crate_number", $row['crate_number']) }}"
                                           placeholder="Contoh: 1"
                                           maxlength="50"
                                           {{ $canMutate ? '' : 'disabled' }}
                                           class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-bold text-center focus:border-emerald-600 outline-none {{ $canMutate ? 'bg-white' : 'bg-slate-100 text-slate-500' }}">
                                </td>
                            </tr>
                        @endforeach

                        @foreach($data['uncast_plans'] as $uncast)
                            <tr class="bg-slate-50/70 text-slate-500">
                                <td class="py-2 px-3 text-center">{{ $no++ }}</td>
                                <td class="py-2 px-3 font-mono font-semibold">{{ $uncast['production_code'] }}</td>
                                <td class="py-2 px-3">{{ $uncast['customer'] }}</td>
                                <td class="py-2 px-3">{{ $uncast['item_name'] }}</td>
                                <td class="py-2 px-3">
                                    <span class="inline-flex px-2 py-0.5 rounded bg-slate-200 text-slate-700 text-[10px] font-bold">Belum Dicor</span>
                                </td>
                                <td class="py-2 px-3">{{ $uncast['aisi'] }}</td>
                                <td class="py-2 px-3">{{ $uncast['size'] }}</td>
                                <td class="py-2 px-3 text-right font-mono">—</td>
                                <td class="py-2 px-3">
                                    <input type="text" disabled placeholder="Belum Dicor"
                                           class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-100 text-slate-400 text-xs text-center cursor-not-allowed">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($canMutate && !empty($data['rows']))
                <div class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
                    <span class="text-[11px] text-slate-500">Kosongkan Nomor Peti untuk mengeluarkan kombinasi Code + Heat dari peti.</span>
                    <button type="submit" class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm">
                        <i class="fas fa-save mr-1.5"></i>Simpan Pengaturan Peti
                    </button>
                </div>
            @endif
        </form>
    </div>
</div>
@endsection
