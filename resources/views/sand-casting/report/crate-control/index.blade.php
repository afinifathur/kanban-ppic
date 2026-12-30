@extends('layouts.app')

@section('title', 'Pengendalian Peti — Sand Casting')

@section('top_bar')
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 w-full">
    <div>
        <h1 class="text-lg font-bold text-slate-800 flex items-center gap-2">
            <i class="fas fa-box-open text-emerald-600"></i>
            <span>Report → Pengendalian Peti (Sand Casting)</span>
        </h1>
        <p class="text-xs text-slate-500">Pilih Plan Group untuk mengatur nomor peti per kombinasi Production Code + Heat Number atau melihat laporan pengiriman.</p>
    </div>
</div>
@endsection

@section('content')
<div class="max-w-7xl mx-auto px-4 py-5 space-y-4">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
        <form action="{{ route('sand-casting.report.pengendalian-peti.index') }}" method="GET" class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-end">
            <div class="flex-1">
                <label for="search" class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                    Cari Plan Group / Kode Produksi / Nama Item
                </label>
                <input type="text" name="search" id="search" value="{{ $filters['search'] ?? '' }}"
                       placeholder="Contoh: E02 JANUARI atau 268ET..."
                       class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-lg text-xs text-slate-900 focus:bg-white focus:border-emerald-600 outline-none">
            </div>
            <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg">
                <i class="fas fa-search mr-1"></i>Cari
            </button>
        </form>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-800 text-white text-[11px] uppercase tracking-wider">
                        <th class="py-3 px-3">Tanggal Plan</th>
                        <th class="py-3 px-3">Nama Plan Group</th>
                        <th class="py-3 px-3">Product Scope</th>
                        <th class="py-3 px-3 text-center">Jml Code</th>
                        <th class="py-3 px-3 text-center">Code + Heat</th>
                        <th class="py-3 px-3 text-center">Sudah Masuk Peti</th>
                        <th class="py-3 px-3 text-center">Belum Masuk Peti</th>
                        <th class="py-3 px-3 text-center">Stale</th>
                        <th class="py-3 px-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($groups as $grp)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-3 font-mono text-slate-700 whitespace-nowrap">{{ $grp['plan_date'] ?? '-' }}</td>
                            <td class="py-2.5 px-3 font-bold text-slate-900">{{ $grp['title'] }}</td>
                            <td class="py-2.5 px-3 text-slate-600">{{ $grp['product_scope'] ?? '-' }}</td>
                            <td class="py-2.5 px-3 text-center font-mono font-bold">{{ $grp['production_code_count'] }}</td>
                            <td class="py-2.5 px-3 text-center font-mono font-bold text-slate-800">{{ $grp['code_heat_count'] }}</td>
                            <td class="py-2.5 px-3 text-center font-mono font-bold text-emerald-700">{{ $grp['assigned_count'] }}</td>
                            <td class="py-2.5 px-3 text-center font-mono font-bold {{ $grp['unassigned_count'] > 0 ? 'text-amber-600' : 'text-slate-400' }}">{{ $grp['unassigned_count'] }}</td>
                            <td class="py-2.5 px-3 text-center">
                                @if($grp['stale_count'] > 0)
                                    <span class="inline-flex px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[11px]">{{ $grp['stale_count'] }}</span>
                                @else
                                    <span class="text-slate-400">0</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-right whitespace-nowrap space-x-1.5">
                                @if($canMutate)
                                <a href="{{ route('sand-casting.report.pengendalian-peti.setup', $grp['id']) }}"
                                   class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold">
                                    <i class="fas fa-boxes mr-1"></i>Pengaturan Peti
                                </a>
                                @endif
                                <a href="{{ route('sand-casting.report.pengendalian-peti.report', $grp['id']) }}"
                                   class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                                    <i class="fas fa-file-alt mr-1"></i>Lihat Laporan
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-10 text-center text-slate-400">Belum ada Plan Group Sand Casting.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
