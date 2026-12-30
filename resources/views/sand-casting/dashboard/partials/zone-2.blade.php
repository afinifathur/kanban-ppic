{{-- Zone 2: WIP & Aliran Produksi Sand Casting (SCADA Style) --}}
<section id="zone-2-container" class="space-y-3 sm:space-y-4">
    <!-- Zone 2 Header Banner (Compact SCADA) -->
    <div class="flex items-center justify-between border-b border-slate-200 pb-2">
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center justify-center px-2 py-0.5 rounded bg-slate-800 text-white text-xs font-black tracking-wider">
                Z2
            </span>
            <h2 class="text-base sm:text-lg font-black tracking-tight text-slate-900 uppercase">
                WIP & ALIRAN PRODUKSI
            </h2>
        </div>
        <div class="flex items-center gap-2">
            <!-- Active WIP Aggregate Badge -->
            <div class="px-3 py-1 rounded bg-white border border-slate-300 flex items-center gap-2 text-xs shadow-2xs font-mono">
                <span class="text-slate-500 font-sans font-bold">Total WIP Aktif:</span>
                <span id="z2-total-wip-ton" class="text-slate-900 font-black text-sm">
                    {{ number_format($initialData['zone_2']['total_active_wip_ton'] ?? 0, 2) }} TON
                </span>
                <span class="text-slate-300">/</span>
                <span id="z2-total-wip-pcs" class="text-slate-600 font-bold">
                    {{ number_format($initialData['zone_2']['total_active_wip_pcs'] ?? 0) }} PCS
                </span>
            </div>
        </div>
    </div>

    <!-- 7-Stage Production Flow Cards (SCADA Pipeline) -->
    <div class="bg-white rounded-xl p-3 sm:p-4 border border-slate-200 shadow-2xs">
        <div class="flex items-center justify-between mb-2.5 text-xs">
            <span class="font-black text-slate-800 uppercase tracking-wider flex items-center gap-1.5 text-[11px]">
                <i class="fas fa-stream text-blue-600"></i>
                PIPELINE ALIRAN OPERASIONAL (7 TAHAP)
            </span>
            <span class="text-[11px] font-bold text-slate-500 flex items-center gap-2">
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-blue-600"></span> 5 WIP Aktif</span>
                <span class="text-slate-300">•</span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-slate-400"></span> Terminal Gudang</span>
            </span>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2">
            @php
                $distMap = collect($initialData['zone_2']['wip_distribution'] ?? [])->keyBy('stage');
                $maxWipTon = collect($initialData['zone_2']['wip_distribution'] ?? [])->max('wip_ton') ?? 0;
            @endphp

            <!-- Stage 1: Cor (Source / Origin) -->
            <div class="bg-slate-50 rounded-lg p-2.5 border border-slate-200 flex flex-col justify-between">
                <div>
                    <div class="text-[10px] font-black text-slate-400 uppercase tracking-wider mb-1">
                        1. COR
                    </div>
                    <div class="text-xs font-bold text-slate-800 leading-tight">Titik Awal</div>
                </div>
                <div class="mt-2 pt-1 border-t border-slate-200 text-[10px] text-slate-500 font-semibold">
                    Input Fisik
                </div>
            </div>

            @php
                $activeStages = [
                    ['stage' => 'netto', 'num' => '2', 'label' => 'NETTO', 'color' => '#2563eb'],
                    ['stage' => 'bubut_od', 'num' => '3', 'label' => 'BUBUT OD', 'color' => '#0284c7'],
                    ['stage' => 'bubut_cnc', 'num' => '4', 'label' => 'BUBUT CNC', 'color' => '#0d9488'],
                    ['stage' => 'bor', 'num' => '5', 'label' => 'BOR', 'color' => '#d97706'],
                    ['stage' => 'qc', 'num' => '6', 'label' => 'QC', 'color' => '#64748b'],
                ];
            @endphp

            @foreach($activeStages as $stg)
                @php
                    $sKey = $stg['stage'];
                    $sData = $distMap[$sKey] ?? [];
                    $sTon = (float) ($sData['wip_ton'] ?? 0);
                    $sPcs = (int) ($sData['wip_pcs'] ?? 0);
                    $sKtr = (int) ($sData['ktr_count'] ?? 0);
                    $isHighest = ($maxWipTon > 0 && $sTon === (float) $maxWipTon);
                @endphp
                <div class="{{ $isHighest ? 'bg-blue-50/60 border-2 border-blue-500 shadow-2xs' : 'bg-white border border-slate-200' }} rounded-lg p-2.5 flex flex-col justify-between">
                    <div>
                        <div class="text-[11px] font-black {{ $isHighest ? 'text-blue-900' : 'text-slate-700' }} uppercase tracking-wider mb-1 flex items-center justify-between">
                            <span>{{ $stg['num'] }}. {{ $stg['label'] }}</span>
                            @if($isHighest)
                                <span class="px-1 py-0.2 rounded bg-blue-600 text-white text-[8px] font-black tracking-widest uppercase">TERTINGGI</span>
                            @endif
                        </div>
                        <!-- Tonase WIP: Angka Utama Terbesar -->
                        <div id="p-{{ $sKey }}-ton" class="text-xl sm:text-2xl font-black text-slate-900 font-mono leading-none tracking-tight">
                            {{ number_format($sTon, 2) }} <span class="text-xs font-black text-blue-600 uppercase">TON</span>
                        </div>
                    </div>
                    <!-- PCS & KTR: Single Secondary Line -->
                    <div class="flex items-center justify-between text-xs text-slate-600 font-mono mt-2 pt-1 border-t {{ $isHighest ? 'border-blue-200' : 'border-slate-100' }}">
                        <span id="p-{{ $sKey }}-pcs" class="font-semibold">{{ number_format($sPcs) }} PCS</span>
                        <span id="p-{{ $sKey }}-ktr" class="font-bold text-slate-800">{{ $sKtr }} KTR</span>
                    </div>
                </div>
            @endforeach

            <!-- Stage 7: Gudang Jadi (Terminal Output) -->
            <div class="bg-slate-50 rounded-lg p-2.5 border border-slate-200 flex flex-col justify-between">
                <div>
                    <div class="text-[10px] font-black text-slate-400 uppercase tracking-wider mb-1 flex items-center justify-between">
                        <span>7. GUDANG JADI</span>
                        <span class="px-1 py-0.2 rounded bg-slate-200 text-slate-700 text-[8px] font-bold">TERMINAL</span>
                    </div>
                    <div class="text-xs font-bold text-slate-800 leading-tight">Penerimaan Selesai</div>
                </div>
                <div class="mt-2 pt-1 border-t border-slate-200 text-[10px] text-slate-500 font-semibold">
                    Non-WIP (Output)
                </div>
            </div>
        </div>
    </div>

    <!-- Full-Width: 5 Stage WIP Distribution by Production Line -->
    <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-2xs flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-xs sm:text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                    <i class="fas fa-layer-group text-blue-600"></i>
                    DISTRIBUSI WIP PER PRODUCTION LINE
                </h3>
                <span class="text-[10px] font-black px-2 py-0.5 rounded bg-blue-50 text-blue-800 border border-blue-200 uppercase tracking-wider">
                    BASIS BERAT (KG / TON)
                </span>
            </div>

            @php
                $lineColors = [
                    1 => '#2563eb',
                    2 => '#0284c7',
                    3 => '#0d9488',
                    4 => '#d97706',
                ];
            @endphp

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-2.5">
                    @foreach($activeStages as $stg)
                        @php
                            $sKey = $stg['stage'];
                            $sData = $distMap[$sKey] ?? [];
                            $sTon = (float) ($sData['wip_ton'] ?? 0);
                            $sPcs = (int) ($sData['wip_pcs'] ?? 0);
                            $lineDist = $sData['line_distribution'] ?? [];
                            $linesMap = collect($lineDist['lines'] ?? [])->keyBy('line_number');
                            $unassigned = $lineDist['unassigned'] ?? ['wip_pcs' => 0, 'weight_kg' => 0.0, 'wip_ton' => 0.0, 'weight_pct' => 0.0];
                            $hasUnassigned = ((int) ($unassigned['wip_pcs'] ?? 0) > 0 || (float) ($unassigned['weight_kg'] ?? 0) > 0);
                        @endphp
                        <div class="rounded-lg border border-slate-200 bg-slate-50/60 p-2.5 flex flex-col justify-between">
                            <div>
                                <!-- Card Header -->
                                <div class="flex items-center justify-between pb-1.5 mb-2 border-b border-slate-200">
                                    <span class="text-[11px] font-black text-slate-800 uppercase tracking-wider">{{ $stg['label'] }}</span>
                                    <div class="text-right font-mono leading-tight">
                                        <div id="z2-linecard-{{ $sKey }}-ton" class="text-xs font-black text-slate-900">
                                            {{ number_format($sTon, 2) }} TON
                                        </div>
                                        <div id="z2-linecard-{{ $sKey }}-pcs" class="text-[10px] font-bold text-slate-500">
                                            {{ number_format($sPcs) }} PCS
                                        </div>
                                    </div>
                                </div>

                                <!-- Horizontal Bars for Line 1 - 4 -->
                                <div class="space-y-1.5">
                                    @foreach([1, 2, 3, 4] as $ln)
                                        @php
                                            $lRow = $linesMap[$ln] ?? ['wip_pcs' => 0, 'weight_kg' => 0.0, 'wip_ton' => 0.0, 'weight_pct' => 0.0];
                                            $lPct = (float) ($lRow['weight_pct'] ?? 0);
                                            $lKg = (float) ($lRow['weight_kg'] ?? 0);
                                            $lTon = (float) ($lRow['wip_ton'] ?? 0);
                                            $lPcs = (int) ($lRow['wip_pcs'] ?? 0);
                                            $barColor = $lineColors[$ln] ?? '#475569';
                                        @endphp
                                        <div>
                                            <div class="flex items-center justify-between text-[10px] font-mono mb-0.5">
                                                <span class="font-sans font-bold text-slate-700">Line {{ $ln }}</span>
                                                <span id="z2-linecard-{{ $sKey }}-l{{ $ln }}-pct" class="font-black text-slate-900">
                                                    {{ number_format($lPct, 1) }}%
                                                </span>
                                            </div>
                                            <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                                                <div id="z2-linecard-{{ $sKey }}-l{{ $ln }}-bar"
                                                     class="h-full rounded-full transition-all duration-300"
                                                     style="width: {{ min(100, max(0, $lPct)) }}%; background-color: {{ $barColor }};"></div>
                                            </div>
                                            <div id="z2-linecard-{{ $sKey }}-l{{ $ln }}-metrics" class="text-[9.5px] font-mono text-slate-600 mt-0.5 flex items-center justify-between">
                                                <span>{{ number_format($lTon, 2) }} T ({{ number_format($lKg, 0) }} KG)</span>
                                                <span class="font-bold text-slate-700">{{ number_format($lPcs) }} PCS</span>
                                            </div>
                                        </div>
                                    @endforeach

                                    <!-- UNASSIGNED Row (Only visible if > 0) -->
                                    <div id="z2-linecard-{{ $sKey }}-unassigned" class="{{ $hasUnassigned ? '' : 'hidden' }} pt-1.5 mt-1 border-t border-dashed border-amber-300 bg-amber-50/80 rounded px-1.5 py-1">
                                        <div class="flex items-center justify-between text-[10px] font-mono">
                                            <span class="font-sans font-black text-amber-900">UNASSIGNED</span>
                                            <span id="z2-linecard-{{ $sKey }}-unassigned-pct" class="font-black text-amber-900">
                                                {{ number_format((float) ($unassigned['weight_pct'] ?? 0), 1) }}%
                                            </span>
                                        </div>
                                        <div id="z2-linecard-{{ $sKey }}-unassigned-metrics" class="text-[9.5px] font-mono text-amber-800 flex items-center justify-between">
                                            <span>{{ number_format((float) ($unassigned['wip_ton'] ?? 0), 2) }} T ({{ number_format((float) ($unassigned['weight_kg'] ?? 0), 0) }} KG)</span>
                                            <span class="font-bold">{{ number_format((int) ($unassigned['wip_pcs'] ?? 0)) }} PCS</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Concise Footer Link -->
            <div class="pt-2 mt-2 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500 font-sans">
                <span>Gudang Jadi (terminal) dikeluarkan dari perhitungan WIP aktif.</span>
                <a href="{{ route('sand-casting.production-status.index') }}" class="text-blue-700 hover:underline font-bold text-[11px]">
                    Lihat Status Lengkap <i class="fas fa-arrow-right ml-1 text-[9px]"></i>
                </a>
            </div>
    </div>
</section>
