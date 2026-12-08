@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full">
        <div>
            <h1 class="text-lg font-bold text-slate-800 leading-tight">Executive Production Dashboard</h1>
            <p class="text-slate-500 text-xs">
                Periode: <span class="font-semibold text-slate-700">Today ({{ $dashboardData['meta']['formatted_date'] ?? '-' }})</span>
            </p>
        </div>
        <div class="flex items-center gap-3 text-xs text-slate-500">
            <span id="execLoadingIndicator" class="hidden items-center gap-1.5 text-blue-600 font-medium">
                <i class="fas fa-circle-notch fa-spin"></i> Memperbarui...
            </span>
            <div>
                Terakhir diperbarui: <span id="execLastUpdated" class="font-semibold text-slate-700">{{ $dashboardData['meta']['last_updated'] ?? '-' }}</span>
            </div>
            <button type="button" id="execManualRefreshBtn"
                class="px-2.5 py-1.5 rounded-md border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-medium transition-colors"
                title="Perbarui data">
                <i class="fas fa-sync-alt"></i>
            </button>
        </div>
    </div>
@endsection

@section('content')
    <div class="p-2 md:p-4 h-full overflow-y-auto">
        <div id="execErrorBanner" class="hidden mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 flex items-center justify-between">
            <span><i class="fas fa-exclamation-triangle mr-2"></i><span id="execErrorMessage">Gagal memperbarui data dashboard.</span></span>
            <button type="button" onclick="fetchExecutiveDashboard(true)" class="underline font-semibold ml-4">Coba lagi</button>
        </div>

        <div id="execCardsGrid" class="grid grid-cols-1 md:grid-cols-3 gap-6">
            @foreach(['lost_wax', 'sand_casting', 'fitting'] as $key)
                @php($card = $dashboardData['cards'][$key] ?? [])
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between" data-system="{{ $key }}">
                    <div>
                        <div class="flex items-start justify-between gap-3 mb-4">
                            <div>
                                <h2 class="text-lg font-bold text-slate-800">{{ $card['system'] ?? '-' }}</h2>
                                <p class="text-xs font-medium text-slate-500 uppercase tracking-wider mt-0.5">
                                    Checkpoint: <span class="text-slate-700">{{ $card['checkpoint'] ?? '-' }}</span>
                                </p>
                            </div>
                            <span class="js-kg-badge inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold
                                @if(($card['kg_status'] ?? 'complete') === 'complete') bg-emerald-50 text-emerald-700 border border-emerald-200
                                @elseif(($card['kg_status'] ?? '') === 'partial') bg-amber-50 text-amber-700 border border-amber-200
                                @else bg-slate-100 text-slate-600 border border-slate-200 @endif">
                                @if(($card['kg_status'] ?? 'complete') === 'complete')
                                    KG: Complete
                                @elseif(($card['kg_status'] ?? '') === 'partial')
                                    KG: Partial
                                @else
                                    KG: Unavailable
                                @endif
                            </span>
                        </div>

                        @if(!($card['authorized'] ?? false))
                            <div class="py-8 text-center text-sm text-slate-400 border border-dashed border-slate-200 rounded-lg">
                                <i class="fas fa-lock mb-2 text-lg"></i>
                                <p>Anda tidak memiliki akses ke sistem ini.</p>
                            </div>
                        @else
                            <!-- Primary Totals -->
                            <div class="grid grid-cols-2 gap-4 p-4 rounded-lg bg-slate-50 border border-slate-100 mb-4">
                                <div>
                                    <div class="text-xs text-slate-500 font-medium">Total PCS</div>
                                    <div class="js-total-pcs text-2xl font-extrabold text-slate-900 mt-0.5">
                                        {{ number_format($card['total_pcs'] ?? 0) }}
                                    </div>
                                </div>
                                <div>
                                    <div class="text-xs text-slate-500 font-medium">
                                        Total KG
                                        @if(($card['kg_status'] ?? '') === 'partial')
                                            <span class="text-[10px] text-amber-600 font-semibold">(Partial)</span>
                                        @endif
                                    </div>
                                    <div class="js-total-kg text-2xl font-extrabold text-slate-900 mt-0.5">
                                        {{ $card['total_kg'] !== null ? number_format($card['total_kg'], 2) : '-' }}
                                    </div>
                                </div>
                            </div>

                            <!-- Breakdown Good vs NG -->
                            <div class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm mb-6">
                                <div class="flex justify-between items-center border-b border-slate-100 pb-2">
                                    <span class="text-slate-500">Good PCS</span>
                                    <span class="js-good-pcs font-bold text-emerald-700">{{ number_format($card['good_pcs'] ?? 0) }}</span>
                                </div>
                                <div class="flex justify-between items-center border-b border-slate-100 pb-2">
                                    <span class="text-slate-500">NG PCS</span>
                                    <span class="js-ng-pcs font-bold text-rose-600">{{ number_format($card['ng_pcs'] ?? 0) }}</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-slate-500">Good KG</span>
                                    <span class="js-good-kg font-bold text-emerald-700">
                                        {{ $card['good_kg'] !== null ? number_format($card['good_kg'], 2) : '-' }}
                                    </span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-slate-500">NG KG</span>
                                    <span class="js-ng-kg font-bold text-rose-600">
                                        {{ $card['ng_kg'] !== null ? number_format($card['ng_kg'], 2) : '-' }}
                                    </span>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="pt-3 border-t border-slate-100">
                        <a href="{{ $card['url'] ?? '#' }}"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-900 text-white transition-colors">
                            <span>Buka Dashboard Operasional</span>
                            <i class="fas fa-arrow-right text-[10px]"></i>
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <script>
        const EXEC_DASHBOARD_URL = @json(route('dashboard.data'));
        const REFRESH_INTERVAL_MS = 300000; // 300 seconds
        let isFetchingExecutiveDashboard = false;

        function formatInt(val) {
            return Number(val || 0).toLocaleString('en-US');
        }

        function formatKg(val) {
            if (val === null || val === undefined) {
                return '-';
            }
            return Number(val).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function updateKgBadge(el, status) {
            el.className = 'js-kg-badge inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold ';
            if (status === 'complete') {
                el.className += 'bg-emerald-50 text-emerald-700 border border-emerald-200';
                el.textContent = 'KG: Complete';
            } else if (status === 'partial') {
                el.className += 'bg-amber-50 text-amber-700 border border-amber-200';
                el.textContent = 'KG: Partial';
            } else {
                el.className += 'bg-slate-100 text-slate-600 border border-slate-200';
                el.textContent = 'KG: Unavailable';
            }
        }

        async function fetchExecutiveDashboard(forceRefresh = false) {
            if (isFetchingExecutiveDashboard) {
                return;
            }
            isFetchingExecutiveDashboard = true;

            const loadingEl = document.getElementById('execLoadingIndicator');
            const errorEl = document.getElementById('execErrorBanner');
            loadingEl.classList.remove('hidden');
            loadingEl.classList.add('inline-flex');
            errorEl.classList.add('hidden');

            try {
                const url = forceRefresh ? `${EXEC_DASHBOARD_URL}?refresh=1` : EXEC_DASHBOARD_URL;
                const response = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const payload = await response.json();
                if (payload.meta && payload.meta.last_updated) {
                    document.getElementById('execLastUpdated').textContent = payload.meta.last_updated;
                }

                if (payload.cards) {
                    Object.entries(payload.cards).forEach(([key, card]) => {
                        const cardEl = document.querySelector(`[data-system="${key}"]`);
                        if (!cardEl || !card.authorized) {
                            return;
                        }
                        const badgeEl = cardEl.querySelector('.js-kg-badge');
                        if (badgeEl) updateKgBadge(badgeEl, card.kg_status);

                        const setTxt = (sel, txt) => {
                            const node = cardEl.querySelector(sel);
                            if (node) node.textContent = txt;
                        };
                        setTxt('.js-total-pcs', formatInt(card.total_pcs));
                        setTxt('.js-total-kg', formatKg(card.total_kg));
                        setTxt('.js-good-pcs', formatInt(card.good_pcs));
                        setTxt('.js-ng-pcs', formatInt(card.ng_pcs));
                        setTxt('.js-good-kg', formatKg(card.good_kg));
                        setTxt('.js-ng-kg', formatKg(card.ng_kg));
                    });
                }
            } catch (err) {
                document.getElementById('execErrorMessage').textContent = 'Gagal memperbarui data dashboard. Pastikan koneksi stabil.';
                errorEl.classList.remove('hidden');
            } finally {
                loadingEl.classList.add('hidden');
                loadingEl.classList.remove('inline-flex');
                isFetchingExecutiveDashboard = false;
            }
        }

        document.getElementById('execManualRefreshBtn')?.addEventListener('click', () => fetchExecutiveDashboard(true));
        setInterval(() => fetchExecutiveDashboard(false), REFRESH_INTERVAL_MS);
    </script>
@endsection
