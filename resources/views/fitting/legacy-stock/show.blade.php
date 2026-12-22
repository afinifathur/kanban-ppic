@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex items-center justify-between bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div>
            <h1 class="text-xl font-bold text-slate-800">Detail Stok Lama: {{ $stock->basket_code }} ({{ $stock->stock_number }})</h1>
            <p class="text-xs text-slate-500 mt-1">Kitir: <span class="font-mono font-bold text-amber-700">{{ $stock->fittingItem?->traveler_number ?? '-' }}</span></p>
        </div>
        <div class="flex items-center gap-2">
            @if($stock->status === 'ACTIVE')
                <a href="{{ route('fitting.legacy-stock.print', $stock) }}" target="_blank" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-4 py-2 rounded-lg text-sm">
                    Cetak Kitir
                </a>
            @endif
            <a href="{{ route('fitting.legacy-stock.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold px-4 py-2 rounded-lg text-sm">Kembali</a>
        </div>
    </div>

    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-lg text-sm font-medium">{{ session('error') }}</div>
    @endif

    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
        <div><div class="text-xs text-slate-400">Production Code</div><div class="font-mono font-bold">{{ $stock->production_code }}</div></div>
        <div><div class="text-xs text-slate-400">Nama Produk</div><div class="font-bold">{{ $stock->item_name }}</div></div>
        <div><div class="text-xs text-slate-400">AISI / Size</div><div class="font-semibold">{{ $stock->aisi ?: '-' }} / {{ $stock->size ?: '-' }}</div></div>
        <div><div class="text-xs text-slate-400">Heat Number</div><div class="font-mono font-bold">{{ $stock->heat_number }}</div></div>
        <div><div class="text-xs text-slate-400">Quantity</div><div class="font-mono font-bold">{{ number_format($stock->qty) }} PCS</div></div>
        <div><div class="text-xs text-slate-400">Line</div><div class="font-bold">Line {{ $stock->line_number }}</div></div>
        <div><div class="text-xs text-slate-400">Tanggal Opname</div><div class="font-mono">{{ $stock->opname_date?->format('d/m/Y') }}</div></div>
        <div><div class="text-xs text-slate-400">Tanggal Cor Aktual</div><div class="font-mono">{{ $stock->actual_cast_date?->format('d/m/Y') ?? '-' }}</div></div>
    </div>

    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <h2 class="text-sm font-bold text-slate-800 uppercase mb-3">Riwayat Scan Lantai Produksi Fitting</h2>
        @php $execs = $stock->fittingItem?->stageExecutions ?? collect(); @endphp
        @if($execs->isEmpty())
            <p class="text-sm text-slate-500 italic">Belum ada scan produksi. Kitir berada pada tahap {{ strtoupper((string) ($stock->fittingItem?->current_stage ?? '-')) }}.</p>
        @else
            <table class="min-w-full text-xs border-collapse border border-slate-200">
                <thead class="bg-slate-50 font-bold">
                    <tr>
                        <th class="border border-slate-200 p-2 text-left">Tahap</th>
                        <th class="border border-slate-200 p-2 text-right">Input</th>
                        <th class="border border-slate-200 p-2 text-right">Defect</th>
                        <th class="border border-slate-200 p-2 text-right">Good</th>
                        <th class="border border-slate-200 p-2 text-left">Operator</th>
                        <th class="border border-slate-200 p-2 text-left">Waktu</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($execs as $ex)
                        <tr>
                            <td class="border border-slate-200 p-2 font-bold uppercase">{{ $ex->stage }}</td>
                            <td class="border border-slate-200 p-2 text-right font-mono">{{ number_format($ex->input_qty) }}</td>
                            <td class="border border-slate-200 p-2 text-right font-mono">{{ number_format($ex->defect_qty) }}</td>
                            <td class="border border-slate-200 p-2 text-right font-mono font-bold">{{ number_format($ex->good_qty) }}</td>
                            <td class="border border-slate-200 p-2">{{ $ex->operator?->name ?? '-' }}</td>
                            <td class="border border-slate-200 p-2 font-mono">{{ $ex->executed_at?->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
@endsection
