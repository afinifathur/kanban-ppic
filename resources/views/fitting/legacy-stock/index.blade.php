@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div>
            <h1 class="text-xl font-bold text-slate-800 flex items-center gap-2">
                <i class="fas fa-archive text-amber-500"></i>
                Legacy Stock Registration — Production Fitting
            </h1>
            <p class="text-xs text-slate-500 mt-1">Pencatatan stok lama hasil opname per basket fisik &amp; penerbitan kitir PFKTR-LEG.</p>
        </div>
        <a href="{{ route('fitting.legacy-stock.create') }}"
           class="inline-flex items-center gap-2 bg-amber-600 hover:bg-amber-700 text-white font-bold px-4 py-2.5 rounded-lg text-sm shadow-sm transition-all">
            <i class="fas fa-plus-circle"></i> Registrasi Stok Lama
        </a>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-lg text-sm font-medium">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-lg text-sm font-medium">
            {{ session('error') }}
        </div>
    @endif

    <!-- Dashboard 3 Buckets -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <a href="{{ route('fitting.legacy-stock.index', ['bucket' => 'IN_PROCESS', 'search' => $search]) }}"
           class="bg-white p-4 rounded-xl border {{ $statusFilter === 'IN_PROCESS' ? 'border-blue-500 ring-2 ring-blue-100' : 'border-slate-200' }} shadow-sm hover:border-blue-300 transition-all">
            <div class="text-xs font-bold text-slate-500 uppercase">Dalam Proses</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-extrabold text-blue-700">{{ number_format($summary['in_process_count']) }} <span class="text-xs font-normal text-slate-500">basket</span></span>
                <span class="text-sm font-bold text-slate-700">{{ number_format($summary['in_process_qty']) }} PCS</span>
            </div>
        </a>

        <a href="{{ route('fitting.legacy-stock.index', ['bucket' => 'COMPLETED', 'search' => $search]) }}"
           class="bg-white p-4 rounded-xl border {{ $statusFilter === 'COMPLETED' ? 'border-emerald-500 ring-2 ring-emerald-100' : 'border-slate-200' }} shadow-sm hover:border-emerald-300 transition-all">
            <div class="text-xs font-bold text-slate-500 uppercase">Selesai (Gudang Jadi)</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-extrabold text-emerald-700">{{ number_format($summary['completed_count']) }} <span class="text-xs font-normal text-slate-500">basket</span></span>
                <span class="text-sm font-bold text-slate-700">{{ number_format($summary['completed_qty']) }} PCS</span>
            </div>
        </a>

        <a href="{{ route('fitting.legacy-stock.index', ['bucket' => 'CANCELLED', 'search' => $search]) }}"
           class="bg-white p-4 rounded-xl border {{ $statusFilter === 'CANCELLED' ? 'border-rose-500 ring-2 ring-rose-100' : 'border-slate-200' }} shadow-sm hover:border-rose-300 transition-all">
            <div class="text-xs font-bold text-slate-500 uppercase">Dibatalkan</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-extrabold text-rose-700">{{ number_format($summary['cancelled_count']) }} <span class="text-xs font-normal text-slate-500">basket</span></span>
                <span class="text-sm font-bold text-slate-700">{{ number_format($summary['cancelled_qty']) }} PCS</span>
            </div>
        </a>
    </div>

    <!-- Filter & Table -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <form method="GET" action="{{ route('fitting.legacy-stock.index') }}" class="flex items-center gap-2 flex-1 max-w-lg">
                <input type="hidden" name="bucket" value="{{ $statusFilter }}">
                <input type="text" name="search" value="{{ $search }}" placeholder="Cari Basket / PFKTR-LEG / Kode Plan / Heat / Produk..."
                       class="w-full border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:border-amber-500">
                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white font-bold px-4 py-1.5 rounded-lg text-sm">Cari</button>
                @if($search !== '' || $statusFilter !== 'ALL')
                    <a href="{{ route('fitting.legacy-stock.index') }}" class="text-xs text-slate-500 hover:text-slate-800 px-2">Reset</a>
                @endif
            </form>
            <div class="text-xs text-slate-500">Menampilkan <strong>{{ $stocks->count() }}</strong> basket</div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-xs divide-y divide-slate-200">
                <thead class="bg-slate-50 text-slate-600 uppercase font-bold">
                    <tr>
                        <th class="p-3 text-left">Basket / No. Stok</th>
                        <th class="p-3 text-left">Kitir (PFKTR)</th>
                        <th class="p-3 text-left">Kode Plan &amp; Produk</th>
                        <th class="p-3 text-left">Heat Number</th>
                        <th class="p-3 text-center">Line</th>
                        <th class="p-3 text-right">Qty</th>
                        <th class="p-3 text-center">Tgl Opname</th>
                        <th class="p-3 text-center">Status / Posisi</th>
                        <th class="p-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($stocks as $stock)
                        @php
                            $item = $stock->fittingItem;
                            $bucket = $stock->resolveOperationalBucket();
                            $hasScan = $item && $item->stageExecutions->isNotEmpty();
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="p-3">
                                <div class="font-bold text-slate-900">{{ $stock->basket_code }}</div>
                                <div class="font-mono text-[11px] text-slate-500">{{ $stock->stock_number }}</div>
                            </td>
                            <td class="p-3 font-mono font-bold text-amber-700">{{ $item?->traveler_number ?? '-' }}</td>
                            <td class="p-3">
                                <div class="font-mono font-bold text-slate-700">{{ $stock->production_code }}</div>
                                <div class="font-semibold text-slate-900">{{ $stock->item_name }}</div>
                                <div class="text-[11px] text-slate-500">{{ $stock->aisi ?: '-' }} &bull; {{ $stock->size ?: '-' }}</div>
                            </td>
                            <td class="p-3 font-mono font-bold">{{ $stock->heat_number }}</td>
                            <td class="p-3 text-center font-bold">Line {{ $stock->line_number }}</td>
                            <td class="p-3 text-right font-mono font-bold">{{ number_format($stock->qty) }}</td>
                            <td class="p-3 text-center font-mono">{{ $stock->opname_date?->format('d/m/Y') }}</td>
                            <td class="p-3 text-center">
                                @if($bucket === 'CANCELLED')
                                    <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold">DIBATALKAN</span>
                                @elseif($bucket === 'COMPLETED')
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">SELESAI</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 font-bold">
                                        {{ strtoupper(str_replace('_', ' ', (string) ($item?->current_stage ?? 'netto_pf'))) }}
                                    </span>
                                @endif
                            </td>
                            <td class="p-3 text-center whitespace-nowrap space-x-1">
                                <a href="{{ route('fitting.legacy-stock.show', $stock) }}" class="inline-block bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-2.5 py-1 rounded">Detail</a>
                                @if($bucket !== 'CANCELLED')
                                    <a href="{{ route('fitting.legacy-stock.print', $stock) }}" target="_blank" class="inline-block bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold px-2.5 py-1 rounded">Cetak Kitir</a>
                                @endif
                                @if($bucket === 'IN_PROCESS' && !$hasScan)
                                    <form method="POST" action="{{ route('fitting.legacy-stock.cancel', $stock) }}" class="inline-block" onsubmit="return confirm('Batalkan basket {{ $stock->basket_code }}?');">
                                        @csrf
                                        <input type="hidden" name="cancellation_reason" value="Dibatalkan oleh Admin PPIC sebelum scan Netto">
                                        <button type="submit" class="bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold px-2.5 py-1 rounded">Batal</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-6 text-center text-slate-400 italic">Belum ada data stok lama yang terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
