<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>FIFO Tracking - Production System</title>
    <script src="{{ asset('js/tailwindcss.js') }}"></script>
    <script src="{{ asset('js/axios.min.js') }}"></script>
    <!-- Fonts -->
    <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            if (window.axios) {
                window.axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfToken;
                window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
            }

            // Sidebar Collapse Event Listener
            const sidebar = document.getElementById('app-sidebar');
            const toggleIcon = document.getElementById('sidebarToggleIcon');
            const toggleBtn = document.getElementById('sidebarToggle');

            if (sidebar && sidebar.classList.contains('sidebar-collapsed') && toggleIcon) {
                toggleIcon.classList.remove('fa-chevron-left');
                toggleIcon.classList.add('fa-chevron-right');
            }

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function () {
                    const collapsed = sidebar.classList.toggle('sidebar-collapsed');
                    localStorage.setItem('sidebar-collapsed', collapsed ? 'true' : 'false');

                    if (toggleIcon) {
                        if (collapsed) {
                            toggleIcon.classList.remove('fa-chevron-left');
                            toggleIcon.classList.add('fa-chevron-right');
                        } else {
                            toggleIcon.classList.remove('fa-chevron-right');
                            toggleIcon.classList.add('fa-chevron-left');
                        }
                    }
                });
            }
            // Mobile Sidebar Drawer Event Listener
            const mobileSidebarToggle = document.getElementById('mobileSidebarToggle');
            const mobileBackdrop = document.getElementById('sidebarMobileBackdrop');

            function openMobileSidebar() {
                if (sidebar) sidebar.classList.remove('-translate-x-full');
                if (mobileBackdrop) mobileBackdrop.classList.remove('hidden');
            }

            function closeMobileSidebar() {
                if (sidebar) sidebar.classList.add('-translate-x-full');
                if (mobileBackdrop) mobileBackdrop.classList.add('hidden');
            }

            if (mobileSidebarToggle && mobileBackdrop) {
                mobileSidebarToggle.addEventListener('click', function () {
                    if (sidebar && sidebar.classList.contains('-translate-x-full')) {
                        openMobileSidebar();
                    } else {
                        closeMobileSidebar();
                    }
                });
                mobileBackdrop.addEventListener('click', closeMobileSidebar);
            }
        });

        function toggleSandCastingMenu() {
            if (typeof handleCollapsedClick === 'function' && handleCollapsedClick('sandCastingMenu', 'sandCastingMenuIcon')) return;
            const menu = document.getElementById('sandCastingMenu') || document.getElementById('corPasirMenu');
            const icon = document.getElementById('sandCastingMenuIcon') || document.getElementById('corPasirMenuIcon');
            if (menu) menu.classList.toggle('hidden');
            if (icon) icon.classList.toggle('rotate-90');
        }
        function toggleCorPasirMenu() {
            toggleSandCastingMenu();
        }

        function toggleLostWaxMenu() {
            if (typeof handleCollapsedClick === 'function' && handleCollapsedClick('lostWaxMenu', 'lostWaxMenuIcon')) return;
            const menu = document.getElementById('lostWaxMenu');
            const icon = document.getElementById('lostWaxMenuIcon');
            if (menu) menu.classList.toggle('hidden');
            if (icon) icon.classList.toggle('rotate-90');
        }

        function toggleFittingMenu() {
            if (typeof handleCollapsedClick === 'function' && handleCollapsedClick('fittingMenu', 'fittingMenuIcon')) return;
            const menu = document.getElementById('fittingMenu');
            const icon = document.getElementById('fittingMenuIcon');
            if (menu) menu.classList.toggle('hidden');
            if (icon) icon.classList.toggle('rotate-90');
        }

        function toggleSettingsMenu() {
            if (typeof handleCollapsedClick === 'function' && handleCollapsedClick('settingsMenu', 'settingsMenuIcon')) return;
            const menu = document.getElementById('settingsMenu');
            const icon = document.getElementById('settingsMenuIcon');
            if (menu) menu.classList.toggle('hidden');
            if (icon) icon.classList.toggle('rotate-90');
        }
    </script>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="{{ asset('css/all.min.css') }}">
    <!-- Handsontable -->
    <link rel="stylesheet" href="{{ asset('css/handsontable.full.min.css') }}">
    <script src="{{ asset('js/handsontable.full.min.js') }}"></script>
    <!-- SweetAlert2 -->
    <script src="{{ asset('js/sweetalert2.all.min.js') }}"></script>
    <style>
        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            /* slate-300 */
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
            /* slate-400 */
        }

        /* Sidebar Collapse Styles */
        #app-sidebar {
            transition: width 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        #app-sidebar.sidebar-collapsed {
            width: 4rem !important; /* w-16 */
        }

        #app-sidebar.sidebar-collapsed .sidebar-text,
        #app-sidebar.sidebar-collapsed .sidebar-header,
        #app-sidebar.sidebar-collapsed nav button i.fa-chevron-right,
        #app-sidebar.sidebar-collapsed .sidebar-footer-text {
            display: none !important;
        }

        #app-sidebar.sidebar-collapsed nav ul ul {
            display: none !important;
        }

        #app-sidebar.sidebar-collapsed .sidebar-compact {
            display: block !important;
        }

        #app-sidebar.sidebar-collapsed .sidebar-link,
        #app-sidebar.sidebar-collapsed nav button {
            padding-left: 0 !important;
            padding-right: 0 !important;
            justify-content: center !important;
        }

        #app-sidebar.sidebar-collapsed .sidebar-link i,
        #app-sidebar.sidebar-collapsed nav button i:first-child {
            margin-right: 0 !important;
            width: 1.5rem !important;
            text-align: center;
        }
    </style>
</head>

<body id="app-body" class="bg-gray-100 font-sans text-gray-900 flex h-screen overflow-hidden">

    <!-- Mobile Sidebar Backdrop Overlay -->
    <div id="sidebarMobileBackdrop" class="fixed inset-0 bg-slate-900/60 z-40 hidden md:hidden"></div>

    <!-- Sidebar -->
    <aside id="app-sidebar" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:relative md:translate-x-0 w-64 bg-slate-900 text-white flex-shrink-0 flex flex-col transition-transform duration-200 ease-in-out md:transition-all">
        <script>
            if (localStorage.getItem('sidebar-collapsed') === 'true') {
                document.getElementById('app-sidebar').classList.add('sidebar-collapsed');
            }
        </script>
        <div class="p-4 border-b border-slate-700 relative">
            <div class="sidebar-text">
                <h1 class="text-xl font-bold">FIFO Tracking</h1>
                <p class="text-xs text-slate-400 mb-4">Production System</p>
            </div>
            <div class="sidebar-compact hidden text-center mb-4">
                <span class="text-xl font-bold text-blue-500">FT</span>
            </div>

            <!-- Toggle Button -->
            <button id="sidebarToggle" class="absolute -right-3 top-6 bg-slate-800 text-slate-400 hover:text-white border border-slate-700 rounded-full w-6 h-6 flex items-center justify-center focus:outline-none transition-all z-50 shadow-sm" title="Toggle Sidebar">
                <i class="fas fa-chevron-left text-[10px]" id="sidebarToggleIcon"></i>
            </button>

            <!-- User Profile in Sidebar -->
            <div class="flex items-center gap-3 p-2 bg-slate-800/50 rounded-lg border border-slate-700/50 group">
                <div
                    class="h-9 w-9 rounded-full bg-blue-600 flex items-center justify-center text-white text-sm font-bold shadow-inner shrink-0"
                    title="User Profile: {{ Auth::user()->name ?? 'User' }}">
                    {{ substr(Auth::user()->getOperationalTitle() ?? 'U', 0, 1) }}
                </div>
                <div class="flex-1 min-w-0 sidebar-text">
                    <div class="text-sm font-bold text-slate-100 truncate" title="{{ Auth::user()->name ?? 'User' }}">
                        {{ Auth::user()->getOperationalTitle() }}
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] text-slate-400 uppercase tracking-wider font-semibold truncate" title="{{ Auth::user()->getOperationalSubtitle() }}">
                            {{ Auth::user()->getOperationalSubtitle() }}
                        </span>
                        <form action="{{ route('logout') }}" method="POST" class="inline">
                            @csrf
                            <button type="submit"
                                class="text-slate-500 hover:text-red-400 transition-colors text-xs p-1"
                                title="Sign Out">
                                <i class="fas fa-sign-out-alt"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <nav class="flex-1 overflow-y-auto py-4">
            <ul class="space-y-1">
                @if(Auth::user() && Auth::user()->hasRole('spv') && Auth::user()->assigned_stage)
                    <!-- OPERASIONAL (SPV SAND CASTING) -->
                    @php
                        $hasAllKanbanAccess = \App\Services\SandCasting\SandCastingStageAuthorizationService::hasFullKanbanVisibility(Auth::user());
                        $spvStageSlug = str_replace('_', '-', Auth::user()->assigned_stage);
                        $spvKanbanUrl = $hasAllKanbanAccess 
                            ? route('sand-casting.kanban.index') 
                            : route('sand-casting.kanban.show', $spvStageSlug);
                        $spvScanUrl = route('sand-casting.scan.stage', $spvStageSlug);
                    @endphp
                    <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                        <span class="sidebar-text">Operasional</span>
                    </li>
                    <li>
                        <a href="{{ $spvKanbanUrl }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.kanban.*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Kanban Floor">
                            <i class="fas fa-columns w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Kanban Floor</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ $spvScanUrl }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.scan.*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Scanner">
                            <i class="fas fa-qrcode w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Scanner</span>
                        </a>
                    </li>
                    @if(Auth::user()->hasAnyPermission(['access_crate_control_report_view']))
                    <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                        <span class="sidebar-text">Report</span>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.report.pengendalian-peti.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.pengendalian-peti.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Pengendalian Peti">
                            <i class="fas fa-box-open w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Pengendalian Peti</span>
                        </a>
                    </li>
                    @endif
                @elseif(Auth::user() && Auth::user()->hasRole('spv_fitting') && Auth::user()->assigned_stage)
                    <!-- OPERASIONAL (SPV FITTING PRODUCTION) -->
                    @php
                        $hasAllFittingKanban = \App\Services\Fitting\FittingStageAuthorizationService::hasFullKanbanVisibility(Auth::user());
                        $fittingStageCode = \App\Services\Fitting\FittingStageAuthorizationService::normalizeStage(Auth::user()->assigned_stage);
                        $fittingStageSlug = str_replace('_', '-', $fittingStageCode ?? Auth::user()->assigned_stage);
                        $fittingStageLabel = \App\Services\Fitting\FittingStageAuthorizationService::STAGE_LABELS[$fittingStageCode] ?? strtoupper($fittingStageSlug);
                        $fittingKanbanUrl = $hasAllFittingKanban
                            ? (\Illuminate\Support\Facades\Route::has('fitting.kanban.index') ? route('fitting.kanban.index') : null)
                            : (\Illuminate\Support\Facades\Route::has('fitting.kanban.show') ? route('fitting.kanban.show', $fittingStageSlug) : null);
                        $fittingScanUrl = \Illuminate\Support\Facades\Route::has('fitting.scan.stage')
                            ? route('fitting.scan.stage', $fittingStageSlug)
                            : null;
                    @endphp
                    <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-emerald-400 uppercase">
                        <span class="sidebar-text">Operasional Fitting</span>
                    </li>
                    <li>
                        @if($fittingKanbanUrl)
                            <a href="{{ $fittingKanbanUrl }}"
                                class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.kanban.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                title="Kanban Floor Fitting">
                                <i class="fas fa-columns w-6 shrink-0 text-center"></i>
                                <span class="text-sm sidebar-text ml-2">Kanban Floor</span>
                            </a>
                        @else
                            <div class="sidebar-link flex items-center px-6 py-2.5 text-slate-400 cursor-default"
                                title="Kanban Floor Fitting ({{ $hasAllFittingKanban ? 'Semua Stage' : $fittingStageLabel }}) — Fase 3">
                                <i class="fas fa-columns w-6 shrink-0 text-center opacity-70"></i>
                                <span class="text-sm sidebar-text ml-2">Kanban Floor</span>
                                <span class="ml-auto text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-emerald-400 sidebar-text">{{ $hasAllFittingKanban ? 'ALL' : $fittingStageLabel }}</span>
                            </div>
                        @endif
                    </li>
                    <li>
                        @if($fittingScanUrl)
                            <a href="{{ $fittingScanUrl }}"
                                class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.scan.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                title="Scanner Fitting">
                                <i class="fas fa-qrcode w-6 shrink-0 text-center"></i>
                                <span class="text-sm sidebar-text ml-2">Scanner</span>
                            </a>
                        @else
                            <div class="sidebar-link flex items-center px-6 py-2.5 text-slate-400 cursor-default"
                                title="Scanner Fitting ({{ $fittingStageLabel }}) — Fase 3">
                                <i class="fas fa-qrcode w-6 shrink-0 text-center opacity-70"></i>
                                <span class="text-sm sidebar-text ml-2">Scanner</span>
                                <span class="ml-auto text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-emerald-400 sidebar-text">{{ $fittingStageLabel }}</span>
                            </div>
                        @endif
                    </li>
                @elseif(Auth::user() && Auth::user()->hasRole('sales'))
                    <!-- SALES VISIBILITY -->
                    <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                        <span class="sidebar-text">Sand Casting</span>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.kanban.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.kanban.*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Kanban Floor">
                            <i class="fas fa-th-list w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Kanban Floor</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.production-status.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.production-status.*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Production Status">
                            <i class="fas fa-table w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Production Status</span>
                        </a>
                    </li>

                    <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                        <span class="sidebar-text">Lost Wax</span>
                    </li>
                    <li>
                        <a href="{{ route('lost-wax.production-status') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('lost-wax.production-status') ? 'bg-amber-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Production Status">
                            <i class="fas fa-table w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Production Status</span>
                        </a>
                    </li>

                    @php
                        $salesHasFittingRoutes = \Illuminate\Support\Facades\Route::has('fitting.kanban.index')
                            || \Illuminate\Support\Facades\Route::has('fitting.production-status.index');
                    @endphp
                    @if($salesHasFittingRoutes && \App\Services\Fitting\FittingStageAuthorizationService::canViewProductionStatus(Auth::user()))
                        <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-emerald-400 uppercase">
                            <span class="sidebar-text">Fitting Production</span>
                        </li>
                        @if(\Illuminate\Support\Facades\Route::has('fitting.kanban.index'))
                            <li>
                                <a href="{{ route('fitting.kanban.index') }}"
                                    class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.kanban.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                    title="Kanban Floor Fitting">
                                    <i class="fas fa-th-list w-6 shrink-0 text-center"></i>
                                    <span class="text-sm sidebar-text ml-2">Kanban Floor</span>
                                </a>
                            </li>
                        @endif
                        @if(\Illuminate\Support\Facades\Route::has('fitting.production-status.index'))
                            <li>
                                <a href="{{ route('fitting.production-status.index') }}"
                                    class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.production-status.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                    title="Production Status Fitting">
                                    <i class="fas fa-table w-6 shrink-0 text-center"></i>
                                    <span class="text-sm sidebar-text ml-2">Production Status</span>
                                </a>
                            </li>
                        @endif
                    @endif
                @elseif(Auth::user() && Auth::user()->hasRole('auditor'))
                    <!-- AUDITOR VISIBILITY (READ-ONLY) -->
                    <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                        <span class="sidebar-text">Sand Casting</span>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.dashboard') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.dashboard*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Dashboard Sand Casting">
                            <i class="fas fa-tachometer-alt w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.kanban.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.kanban.*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Kanban Floor">
                            <i class="fas fa-th-list w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Kanban Floor</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.production-status.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.production-status.*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Production Status">
                            <i class="fas fa-table w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Production Status</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.report.production.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.production.*') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Laporan Produksi">
                            <i class="fas fa-file-alt w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Laporan Produksi</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.report.accounting.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.accounting.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Laporan Accounting">
                            <i class="fas fa-calculator w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Laporan Accounting</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.report.qc-defects.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.qc-defects.*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Laporan Defect (QC)">
                            <i class="fas fa-file-signature w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Laporan Defect (QC)</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('sand-casting.report.pengendalian-peti.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.pengendalian-peti.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Pengendalian Peti">
                            <i class="fas fa-box-open w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Pengendalian Peti</span>
                        </a>
                    </li>

                    <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                        <span class="sidebar-text">Lost Wax</span>
                    </li>
                    <li>
                        <a href="{{ route('lost-wax.production-status') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('lost-wax.production-status') ? 'bg-amber-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Production Status">
                            <i class="fas fa-table w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Production Status</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('lost-wax.quality.defects.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('lost-wax.quality.defects.*') ? 'bg-rose-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Rekap Kerusakan">
                            <i class="fas fa-shield-alt w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Rekap Kerusakan</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('lost-wax.report.production.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('lost-wax.report.production.*') ? 'bg-blue-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Report Produksi">
                            <i class="fas fa-chart-line w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Report Produksi</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('lost-wax.report.accounting.index') }}"
                            class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('lost-wax.report.accounting.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                            title="Laporan Accounting">
                            <i class="fas fa-calculator w-6 shrink-0 text-center"></i>
                            <span class="text-sm sidebar-text ml-2">Laporan Accounting</span>
                        </a>
                    </li>

                    @php
                        $auditorHasFittingRoutes = \Illuminate\Support\Facades\Route::has('fitting.dashboard')
                            || \Illuminate\Support\Facades\Route::has('fitting.kanban.index')
                            || \Illuminate\Support\Facades\Route::has('fitting.production-status.index')
                            || \Illuminate\Support\Facades\Route::has('fitting.report.production.index')
                            || \Illuminate\Support\Facades\Route::has('fitting.report.qc-defects.index');
                    @endphp
                    @if($auditorHasFittingRoutes && \App\Services\Fitting\FittingStageAuthorizationService::canViewProductionStatus(Auth::user()))
                        <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-emerald-400 uppercase">
                            <span class="sidebar-text">Fitting Production</span>
                        </li>
                        @if(\Illuminate\Support\Facades\Route::has('fitting.dashboard'))
                            <li>
                                <a href="{{ route('fitting.dashboard') }}"
                                    class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.dashboard*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                    title="Dashboard Fitting">
                                    <i class="fas fa-tachometer-alt w-6 shrink-0 text-center"></i>
                                    <span class="text-sm sidebar-text ml-2">Dashboard</span>
                                </a>
                            </li>
                        @endif
                        @if(\Illuminate\Support\Facades\Route::has('fitting.kanban.index'))
                            <li>
                                <a href="{{ route('fitting.kanban.index') }}"
                                    class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.kanban.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                    title="Kanban Floor Fitting">
                                    <i class="fas fa-th-list w-6 shrink-0 text-center"></i>
                                    <span class="text-sm sidebar-text ml-2">Kanban Floor</span>
                                </a>
                            </li>
                        @endif
                        @if(\Illuminate\Support\Facades\Route::has('fitting.production-status.index'))
                            <li>
                                <a href="{{ route('fitting.production-status.index') }}"
                                    class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.production-status.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                    title="Production Status Fitting">
                                    <i class="fas fa-table w-6 shrink-0 text-center"></i>
                                    <span class="text-sm sidebar-text ml-2">Production Status</span>
                                </a>
                            </li>
                        @endif
                        @if(\Illuminate\Support\Facades\Route::has('fitting.report.production.index'))
                            <li>
                                <a href="{{ route('fitting.report.production.index') }}"
                                    class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.report.production.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                    title="Laporan Produksi Fitting">
                                    <i class="fas fa-file-alt w-6 shrink-0 text-center"></i>
                                    <span class="text-sm sidebar-text ml-2">Laporan Produksi</span>
                                </a>
                            </li>
                        @endif
                        @if(\Illuminate\Support\Facades\Route::has('fitting.report.qc-defects.index'))
                            <li>
                                <a href="{{ route('fitting.report.qc-defects.index') }}"
                                    class="sidebar-link flex items-center px-6 py-2.5 hover:bg-slate-800 {{ request()->routeIs('fitting.report.qc-defects.*') ? 'bg-emerald-600 text-white font-bold' : 'text-slate-300' }}"
                                    title="Laporan Defect QC Fitting">
                                    <i class="fas fa-file-signature w-6 shrink-0 text-center"></i>
                                    <span class="text-sm sidebar-text ml-2">Laporan Defect (QC)</span>
                                </a>
                            </li>
                        @endif
                    @endif
                @else
                <!-- 1. DASHBOARD -->
                <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                    <span class="sidebar-text">Dashboard</span>
                </li>
                <li>
                    <a href="{{ route('dashboard') }}"
                        class="sidebar-link flex items-center px-6 py-2 hover:bg-slate-800 {{ request()->routeIs('dashboard') ? 'bg-blue-600 text-white font-medium' : 'text-slate-300' }}"
                        title="Dashboard">
                        <i class="fas fa-chart-line w-6 shrink-0 text-center"></i>
                        <span class="text-sm sidebar-text ml-2">Dashboard</span>
                    </a>
                </li>

                <!-- 2. PLANNING / SHARED -->
                @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'ppic') || Auth::user()->roles->contains('name', 'admin_qc_fitting')))
                <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                    <span class="sidebar-text">Planning</span>
                </li>
                <li>
                    <a href="{{ route('plan.index') }}"
                        class="sidebar-link flex items-center px-6 py-2 hover:bg-slate-800 {{ request()->routeIs('plan.index') ? 'bg-blue-600 text-white font-medium border-l-4 border-blue-300' : 'text-slate-300' }}"
                        title="Daftar Rencana">
                        <i class="fas fa-clipboard-list w-6 shrink-0 text-center"></i>
                        <span class="text-sm sidebar-text ml-2">Daftar Rencana</span>
                    </a>
                </li>
                @endif

                @php
                    $navUserEmail = strtolower(trim((string) (Auth::user()?->email ?? '')));
                    $canViewSandCastingNav = ($navUserEmail !== 'adminppicpf@peroniks.com');
                    $canViewLostWaxNav = ($navUserEmail !== 'adminppicfl@peroniks.com');
                @endphp

                @if($canViewSandCastingNav)
                <!-- 3. SAND CASTING -->
                <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                    <span class="sidebar-text">Sand Casting</span>
                </li>
                @php
                    $isSandCastingActive = request()->is('sand-casting*');
                @endphp
                <li>
                    <button onclick="toggleSandCastingMenu()"
                        class="w-full flex items-center px-6 py-3 hover:bg-slate-800 transition-colors focus:outline-none group {{ $isSandCastingActive ? 'bg-slate-800/80 text-blue-400 border-l-4 border-blue-500 font-bold' : '' }}"
                        title="Sand Casting">
                        <i class="fas fa-cubes w-6 shrink-0 text-center mr-2 {{ $isSandCastingActive ? 'text-blue-400' : 'text-slate-400 group-hover:text-slate-300' }}"></i>
                        <span class="text-xs font-semibold uppercase group-hover:text-slate-300 sidebar-text {{ $isSandCastingActive ? 'text-blue-400' : 'text-slate-555' }}">Sand Casting</span>
                        <i id="sandCastingMenuIcon"
                            class="fas fa-chevron-right text-xs text-slate-500 transition-transform duration-200 ml-auto {{ $isSandCastingActive ? 'rotate-90 text-blue-400' : '' }}"></i>
                    </button>
                    <ul id="sandCastingMenu"
                        class="{{ $isSandCastingActive ? '' : 'hidden' }} space-y-1 bg-slate-800/30 pb-2">
                        @if(Auth::user() && \App\Http\Controllers\SandCasting\SandCastingDashboardController::isUserAuthorized(Auth::user()))
                        <li>
                            <a href="{{ route('sand-casting.dashboard') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.dashboard*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Sand Casting Dashboard">
                                <i class="fas fa-tachometer-alt w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Sand Casting Dashboard</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'ppic') || Auth::user()->roles->contains('name', 'admin_qc_fitting')))
                        <li>
                            <a href="{{ route('sand-casting.casting-orders.plans') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.casting-orders.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Perintah Cor">
                                <i class="fas fa-file-invoice w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Perintah Cor</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('sand-casting.casting-results.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.casting-results.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Hasil Cor">
                                <i class="fas fa-fire-alt w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Hasil Cor</span>
                            </a>
                        </li>
                        @endif
                        <li>
                            <a href="{{ route('sand-casting.scan.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.scan.*') ? 'text-white font-medium border-l-2 border-emerald-500' : 'text-slate-300' }}"
                                title="Scanner Production">
                                <i class="fas fa-qrcode w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Scanner Production</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('sand-casting.kanban.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.kanban.*') ? 'text-white font-medium border-l-2 border-indigo-500' : 'text-slate-300' }}"
                                title="Kanban Floor">
                                <i class="fas fa-th-list w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Kanban Floor</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('sand-casting.production-status.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.production-status.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Production Status">
                                <i class="fas fa-table w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Production Status</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('sand-casting.report.production.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.production.*') ? 'text-white font-medium border-l-2 border-indigo-500' : 'text-slate-300' }}"
                                title="Laporan Produksi">
                                <i class="fas fa-file-alt w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Laporan Produksi</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('sand-casting.report.accounting.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.accounting.*') ? 'text-white font-medium border-l-2 border-emerald-500' : 'text-slate-300' }}"
                                title="Laporan Accounting">
                                <i class="fas fa-calculator w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Laporan Accounting</span>
                            </a>
                        </li>
                        @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'ppic') || in_array(strtolower(trim((string) Auth::user()->email)), ['adminppicfl@peroniks.com', 'ppicflange@peroniks.com', 'adminppicpf@peroniks.com'])))
                        <li>
                            <a href="{{ route('sand-casting.defects.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.defects.*') ? 'text-white font-medium border-l-2 border-amber-500' : 'text-slate-300' }}"
                                title="Pencatatan Kerusakan">
                                <i class="fas fa-tools w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Pencatatan Kerusakan</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'qc') || Auth::user()->roles->contains('name', 'admin_qc_fitting') || in_array(strtolower(trim((string) Auth::user()->email)), ['adminqcflange@peroniks.com', 'adminqcfitting@peroniks.com'])))
                        <li>
                            <a href="{{ route('sand-casting.qc-defects.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.qc-defects.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Verifikasi Defect (QC)">
                                <i class="fas fa-clipboard-check w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Verifikasi Defect (QC)</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'ppic') || Auth::user()->roles->contains('name', 'qc') || Auth::user()->roles->contains('name', 'admin_qc_fitting') || in_array(strtolower(trim((string) Auth::user()->email)), ['adminppicfl@peroniks.com', 'ppicflange@peroniks.com', 'adminppicpf@peroniks.com', 'adminqcflange@peroniks.com', 'adminqcfitting@peroniks.com'])))
                        <li>
                            <a href="{{ route('sand-casting.report.qc-defects.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.qc-defects.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Laporan Defect (QC)">
                                <i class="fas fa-file-signature w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Laporan Defect (QC)</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user() && Auth::user()->hasAnyPermission(['access_planning', 'access_execution', 'access_production_visibility', 'access_auditor_visibility', 'access_crate_control_report_view']))
                        <li>
                            <a href="{{ route('sand-casting.report.pengendalian-peti.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('sand-casting.report.pengendalian-peti.*') ? 'text-white font-medium border-l-2 border-emerald-500' : 'text-slate-300' }}"
                                title="Pengendalian Peti">
                                <i class="fas fa-box-open w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Pengendalian Peti</span>
                            </a>
                        </li>
                        @endif
                    </ul>
                </li>
                @endif

                @if($canViewLostWaxNav)
                <!-- 4. LOST WAX -->
                <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                    <span class="sidebar-text">Lost Wax</span>
                </li>
                @php
                    $isLostWaxActive = request()->is('lost-wax*');
                @endphp
                <li>
                    <button onclick="toggleLostWaxMenu()"
                        class="w-full flex items-center px-6 py-3 hover:bg-slate-800 transition-colors focus:outline-none group {{ $isLostWaxActive ? 'bg-slate-800/80 text-amber-400 border-l-4 border-amber-400 font-bold' : '' }}"
                        title="Lost Wax">
                        <i class="fas fa-layer-group w-6 shrink-0 text-center mr-2 {{ $isLostWaxActive ? 'text-amber-400' : 'text-slate-400 group-hover:text-slate-300' }}"></i>
                        <span class="text-xs font-semibold uppercase group-hover:text-slate-300 sidebar-text {{ $isLostWaxActive ? 'text-amber-400' : 'text-slate-555' }}">Lost Wax</span>
                        <i id="lostWaxMenuIcon"
                            class="fas fa-chevron-right text-xs text-slate-500 transition-transform duration-200 ml-auto {{ $isLostWaxActive ? 'rotate-90 text-amber-400' : '' }}"></i>
                    </button>
                    <ul id="lostWaxMenu"
                        class="{{ $isLostWaxActive ? '' : 'hidden' }} space-y-1 bg-slate-800/30 pb-2">
                        @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'ppic') || Auth::user()->roles->contains('name', 'admin_qc_fitting')))
                        <li>
                            <a href="{{ route('lost-wax.print-orders.plans') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.print-orders.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Perintah Cetak">
                                <i class="fas fa-print w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Perintah Cetak</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'spv') || Auth::user()->roles->contains('name', 'admin_qc_fitting')))
                        <li>
                            <a href="{{ route('lost-wax.outcomes.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.outcomes.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Hasil Cetak">
                                <i class="fas fa-edit w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Hasil Cetak</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.assemblies.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ (request()->routeIs('lost-wax.assemblies.index') || request()->routeIs('lost-wax.assemblies.create')) ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Rangkai">
                                <i class="fas fa-link w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Rangkai</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.assemblies.work-orders.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.assemblies.work-orders.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Hasil Rangkai">
                                <i class="fas fa-clipboard-list w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Hasil Rangkai</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.trees.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.trees.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Rangkaian / Traveler">
                                <i class="fas fa-sitemap w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Rangkaian / Traveler</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.scan.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.scan.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Scan Lapisan">
                                <i class="fas fa-qrcode w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Scan Lapisan</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.scan-oven.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.scan-oven.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Scan Masuk Oven Dewaxing">
                                <i class="fas fa-fire-alt w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Scan Masuk Oven Dewaxing</span>
                            </a>
                        </li>
                        @endif
                        <li>
                            <a href="{{ route('lost-wax.reports.ready-for-oven.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.reports.ready-for-oven.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Antrean Siap Oven Dewaxing">
                                <i class="fas fa-temperature-high w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Antrean Siap Oven Dewaxing</span>
                            </a>
                        </li>
                        @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'spv') || Auth::user()->roles->contains('name', 'admin_qc_fitting')))
                        <li>
                            <a href="{{ route('lost-wax.scan-siap-cor.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.scan-siap-cor.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Scan Selesai Dewaxing">
                                <i class="fas fa-check-double w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Scan Selesai Dewaxing</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user() && (Auth::user()->roles->contains('name', 'admin') || Auth::user()->roles->contains('name', 'ppic') || Auth::user()->roles->contains('name', 'spv') || Auth::user()->roles->contains('name', 'admin_qc_fitting')))
                        <li>
                            <a href="{{ route('lost-wax.reports.ready-for-casting.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.reports.ready-for-casting.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Persediaan Pasca Dewaxing">
                                <i class="fas fa-clipboard-check w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Persediaan Pasca Dewaxing</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.casting-results.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.casting-results.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Input Hasil Cor">
                                <i class="fas fa-fire w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Input Hasil Cor</span>
                            </a>
                        </li>
                        @endif
                        <li>
                            <a href="{{ route('lost-wax.rack-monitor.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.rack-monitor.index') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Rack Monitoring">
                                <i class="fas fa-desktop w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Rack Monitoring</span>
                            </a>
                        </li>
                        @if(Auth::user() && Auth::user()->hasRole('admin'))
                        <li>
                            <a href="{{ route('lost-wax.layer-control-reports.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.layer-control-reports.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Layer Control Report">
                                <i class="fas fa-layer-group w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Layer Control Report</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.oven-batches.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.oven-batches.*') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Daftar Produk Siap Oven">
                                <i class="fas fa-fire-burner w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Daftar Produk Siap Oven</span>
                            </a>
                        </li>
                        @endif
                        <li>
                            <a href="{{ route('lost-wax.production-status') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.production-status') ? 'text-white font-medium border-l-2 border-amber-400' : 'text-slate-300' }}"
                                title="Production Status">
                                <i class="fas fa-table w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Production Status</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.quality.defects.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.quality.defects.*') ? 'text-white font-medium border-l-2 border-rose-400' : 'text-slate-300' }}"
                                title="Rekap Kerusakan">
                                <i class="fas fa-shield-alt w-4 shrink-0 text-center text-xs text-rose-400 mr-2"></i>
                                <span class="text-sm sidebar-text">Rekap Kerusakan</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.report.production.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.report.production.*') ? 'text-white font-medium border-l-2 border-blue-400' : 'text-slate-300' }}"
                                title="Report Produksi">
                                <i class="fas fa-chart-line w-4 shrink-0 text-center text-xs text-blue-400 mr-2"></i>
                                <span class="text-sm sidebar-text">Report Produksi</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('lost-wax.report.accounting.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('lost-wax.report.accounting.*') ? 'text-white font-medium border-l-2 border-emerald-400' : 'text-slate-300' }}"
                                title="Laporan Accounting">
                                <i class="fas fa-calculator w-4 shrink-0 text-center text-xs text-emerald-400 mr-2"></i>
                                <span class="text-sm sidebar-text">Laporan Accounting</span>
                            </a>
                        </li>
                    </ul>
                </li>
                @endif

                @php
                    $fittingAuth = app(\App\Services\Fitting\FittingStageAuthorizationService::class);
                    $fittingMenuUser = Auth::user();
                    $hasVisibleFittingLinks = $fittingMenuUser && \App\Services\Fitting\FittingStageAuthorizationService::canAccessFittingModule($fittingMenuUser) && (
                        (\App\Services\Fitting\FittingStageAuthorizationService::canViewDashboard($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.dashboard'))
                        || ($fittingAuth->canTransferKitir($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.transfers.index'))
                        || ($fittingAuth->canManageLegacyStock($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.legacy-stock.index'))
                        || (\App\Services\Fitting\FittingStageAuthorizationService::hasFullKanbanVisibility($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.kanban.index'))
                        || (\App\Services\Fitting\FittingStageAuthorizationService::canViewProductionStatus($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.production-status.index'))
                        || ($fittingAuth->canRecordDefect($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.defects.index'))
                        || ($fittingAuth->canVerifyQc($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.qc-defects.index'))
                        || (\App\Services\Fitting\FittingStageAuthorizationService::canViewReports($fittingMenuUser) && (
                            \Illuminate\Support\Facades\Route::has('fitting.report.production.index')
                            || \Illuminate\Support\Facades\Route::has('fitting.report.qc-defects.index')
                        ))
                    );
                @endphp
                @if($hasVisibleFittingLinks)
                <!-- 4B. FITTING PRODUCTION -->
                <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                    <span class="sidebar-text">Fitting Production</span>
                </li>
                <li>
                    <button onclick="toggleFittingMenu()"
                        class="w-full flex items-center px-6 py-3 hover:bg-slate-800 transition-colors focus:outline-none group {{ request()->is('fitting*') ? 'bg-slate-800/80 text-emerald-400 border-l-4 border-emerald-500 font-bold' : '' }}"
                        title="Fitting Production">
                        <i class="fas fa-cubes w-6 shrink-0 text-center mr-2 {{ request()->is('fitting*') ? 'text-emerald-400' : 'text-slate-400 group-hover:text-slate-300' }}"></i>
                        <span class="text-xs font-semibold uppercase group-hover:text-slate-300 sidebar-text {{ request()->is('fitting*') ? 'text-emerald-400' : 'text-slate-500' }}">Fitting Production</span>
                        <i id="fittingMenuIcon"
                            class="fas fa-chevron-right text-xs text-slate-500 transition-transform duration-200 ml-auto {{ request()->is('fitting*') ? 'rotate-90 text-emerald-400' : '' }}"></i>
                    </button>
                    <ul id="fittingMenu"
                        class="{{ request()->is('fitting*') ? '' : 'hidden' }} space-y-1 bg-slate-800/30 pb-2">
                        @if(\App\Services\Fitting\FittingStageAuthorizationService::canViewDashboard($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.dashboard'))
                            <li>
                                <a href="{{ route('fitting.dashboard') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.dashboard*') ? 'text-white font-medium border-l-2 border-emerald-500' : 'text-slate-300' }}"
                                    title="Fitting Dashboard">
                                    <i class="fas fa-tachometer-alt w-4 shrink-0 text-center text-xs text-emerald-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Fitting Dashboard</span>
                                </a>
                            </li>
                        @endif
                        @if($fittingAuth->canTransferKitir($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.transfers.index'))
                            <li>
                                <a href="{{ route('fitting.transfers.index') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.transfers.*') ? 'text-white font-medium border-l-2 border-emerald-500' : 'text-slate-300' }}"
                                    title="Transfer Kitir">
                                    <i class="fas fa-exchange-alt w-4 shrink-0 text-center text-xs text-emerald-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Transfer Kitir</span>
                                </a>
                            </li>
                        @endif
                        @if($fittingAuth->canManageLegacyStock($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.legacy-stock.index'))
                            <li>
                                <a href="{{ route('fitting.legacy-stock.index') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.legacy-stock.*') ? 'text-white font-medium border-l-2 border-amber-500' : 'text-slate-300' }}"
                                    title="Stok Lama (Legacy)">
                                    <i class="fas fa-archive w-4 shrink-0 text-center text-xs text-amber-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Stok Lama (Legacy)</span>
                                </a>
                            </li>
                        @endif
                        @if(\App\Services\Fitting\FittingStageAuthorizationService::hasFullKanbanVisibility($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.kanban.index'))
                            <li>
                                <a href="{{ route('fitting.kanban.index') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.kanban.*') ? 'text-white font-medium border-l-2 border-emerald-500' : 'text-slate-300' }}"
                                    title="Kanban Floor Fitting">
                                    <i class="fas fa-th-list w-4 shrink-0 text-center text-xs text-emerald-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Kanban Floor</span>
                                </a>
                            </li>
                        @endif
                        @if(\App\Services\Fitting\FittingStageAuthorizationService::canViewProductionStatus($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.production-status.index'))
                            <li>
                                <a href="{{ route('fitting.production-status.index') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.production-status.*') ? 'text-white font-medium border-l-2 border-emerald-500' : 'text-slate-300' }}"
                                    title="Production Status Fitting">
                                    <i class="fas fa-table w-4 shrink-0 text-center text-xs text-emerald-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Production Status</span>
                                </a>
                            </li>
                        @endif
                        @if($fittingAuth->canRecordDefect($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.defects.index'))
                            <li>
                                <a href="{{ route('fitting.defects.index') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.defects.*') ? 'text-white font-medium border-l-2 border-rose-500' : 'text-slate-300' }}"
                                    title="Pencatatan Kerusakan Fitting">
                                    <i class="fas fa-exclamation-circle w-4 shrink-0 text-center text-xs text-rose-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Pencatatan Kerusakan</span>
                                </a>
                            </li>
                        @endif
                        @if($fittingAuth->canVerifyQc($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.qc-defects.index'))
                            <li>
                                <a href="{{ route('fitting.qc-defects.index') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.qc-defects.*') ? 'text-white font-medium border-l-2 border-emerald-500' : 'text-slate-300' }}"
                                    title="Verifikasi Defect QC Fitting">
                                    <i class="fas fa-check-double w-4 shrink-0 text-center text-xs text-emerald-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Verifikasi Defect (QC)</span>
                                </a>
                            </li>
                        @endif
                        @if(\App\Services\Fitting\FittingStageAuthorizationService::canViewReports($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.report.production.index'))
                            <li>
                                <a href="{{ route('fitting.report.production.index') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.report.production.*') ? 'text-white font-medium border-l-2 border-indigo-500' : 'text-slate-300' }}"
                                    title="Laporan Produksi Fitting">
                                    <i class="fas fa-file-alt w-4 shrink-0 text-center text-xs text-indigo-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Laporan Produksi</span>
                                </a>
                            </li>
                        @endif
                        @if(\App\Services\Fitting\FittingStageAuthorizationService::canViewReports($fittingMenuUser) && \Illuminate\Support\Facades\Route::has('fitting.report.qc-defects.index'))
                            <li>
                                <a href="{{ route('fitting.report.qc-defects.index') }}"
                                    class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('fitting.report.qc-defects.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                    title="Laporan Defect QC Fitting">
                                    <i class="fas fa-file-signature w-4 shrink-0 text-center text-xs text-blue-400 mr-2"></i>
                                    <span class="text-sm sidebar-text">Laporan Defect (QC)</span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </li>
                @endif

                <!-- 5. SETTING -->
                <li class="sidebar-header px-6 pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase">
                    <span class="sidebar-text">Setting</span>
                </li>
                <li>
                    <button onclick="toggleSettingsMenu()"
                        class="w-full flex items-center px-6 py-3 hover:bg-slate-800 transition-colors focus:outline-none group {{ request()->is('settings*') ? 'bg-slate-800/80 text-blue-400 border-l-4 border-blue-500 font-bold' : '' }}"
                        title="Setting">
                        <i class="fas fa-cog w-6 shrink-0 text-center mr-2 {{ request()->is('settings*') ? 'text-blue-400' : 'text-slate-400 group-hover:text-slate-300' }}"></i>
                        <span class="text-xs font-semibold uppercase group-hover:text-slate-300 sidebar-text {{ request()->is('settings*') ? 'text-blue-400' : 'text-slate-500' }}">Setting</span>
                        <i id="settingsMenuIcon"
                            class="fas fa-chevron-right text-xs text-slate-500 transition-transform duration-200 ml-auto {{ request()->is('settings*') ? 'rotate-90 text-blue-400' : '' }}"></i>
                    </button>
                    <ul id="settingsMenu"
                        class="{{ request()->is('settings*') ? '' : 'hidden' }} space-y-1 bg-slate-800/30 pb-2">
                        <li>
                            <a href="{{ route('settings.defect-types.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('settings.defect-types.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Setting Kerusakan">
                                <i class="fas fa-exclamation-triangle w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Setting Kerusakan</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('settings.customers.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('settings.customers.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Setting Customer">
                                <i class="fas fa-users w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Setting Customer</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('settings.assembly-photos.index') }}"
                                class="sidebar-link flex items-center pl-10 pr-6 py-2 hover:bg-slate-800 {{ request()->routeIs('settings.assembly-photos.*') ? 'text-white font-medium border-l-2 border-blue-500' : 'text-slate-300' }}"
                                title="Foto Rangkai">
                                <i class="fas fa-camera w-4 shrink-0 text-center text-xs opacity-70 mr-2"></i>
                                <span class="text-sm sidebar-text">Foto Rangkai</span>
                            </a>
                        </li>
                    </ul>
                </li>
                @endif

                <script>
                    function handleCollapsedClick(menuId, iconId) {
                        const sidebar = document.getElementById('app-sidebar');
                        const menu = document.getElementById(menuId);
                        const icon = document.getElementById(iconId);

                        if (!menu || !icon) return false;

                        if (sidebar && sidebar.classList.contains('sidebar-collapsed')) {
                            sidebar.classList.remove('sidebar-collapsed');
                            const toggleIcon = document.getElementById('sidebarToggleIcon');
                            if (toggleIcon) {
                                toggleIcon.classList.remove('fa-chevron-right');
                                toggleIcon.classList.add('fa-chevron-left');
                            }
                            menu.classList.remove('hidden');
                            icon.classList.add('rotate-90');
                            return true; // Click handled for collapsed state
                        }
                        return false;
                    }

                    function toggleSandCastingMenu() {
                        if (handleCollapsedClick('sandCastingMenu', 'sandCastingMenuIcon')) return;
                        const menu = document.getElementById('sandCastingMenu');
                        const icon = document.getElementById('sandCastingMenuIcon');
                        if (menu) menu.classList.toggle('hidden');
                        if (icon) icon.classList.toggle('rotate-90');
                    }
                    function toggleCorPasirMenu() {
                        toggleSandCastingMenu();
                    }
                    function toggleLostWaxMenu() {
                        if (handleCollapsedClick('lostWaxMenu', 'lostWaxMenuIcon')) return;
                        const menu = document.getElementById('lostWaxMenu');
                        const icon = document.getElementById('lostWaxMenuIcon');
                        if (menu) menu.classList.toggle('hidden');
                        if (icon) icon.classList.toggle('rotate-90');
                    }
                    function toggleSettingsMenu() {
                        if (handleCollapsedClick('settingsMenu', 'settingsMenuIcon')) return;
                        const menu = document.getElementById('settingsMenu');
                        const icon = document.getElementById('settingsMenuIcon');
                        menu.classList.toggle('hidden');
                        icon.classList.toggle('rotate-90');
                    }
                </script>
            </ul>
        </nav>

        <div class="p-4 border-t border-slate-700 text-xs text-center text-slate-500">
            <span class="sidebar-footer-text">v1.0.0</span>
        </div>
    </aside>

    <!-- Main Content -->
    <!-- Main Content -->
    <main id="app-main" class="flex-1 flex flex-col overflow-hidden bg-slate-50 relative">

        <!-- Top Navigation Bar -->
        <header id="app-main-header"
            class="bg-white border-b border-gray-200 h-14 sm:h-16 flex items-center justify-between px-2 sm:px-4 shadow-sm z-20 shrink-0">
            <!-- Mobile Sidebar Toggle Button -->
            <button type="button" id="mobileSidebarToggle"
                class="md:hidden p-2 rounded-lg text-slate-600 hover:bg-slate-100 mr-1.5 flex items-center justify-center min-w-[36px] min-h-[36px] shrink-0"
                title="Menu Navigasi">
                <i class="fas fa-bars text-base"></i>
            </button>

            <!-- Dynamic Top Bar Content (Process Flow) -->
            <div class="flex-1 flex items-center overflow-x-auto no-scrollbar gap-2 min-w-0">
                @yield('top_bar')
            </div>

            <!-- Right Side: Actions -->
            <div class="flex items-center gap-3 shrink-0 ml-2">
                @if(request()->routeIs('kanban.index'))
                    <button onclick="openReorderModal()"
                        class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold py-1.5 px-3 rounded shadow-sm flex items-center gap-2 transition-all">
                        <i class="fas fa-sort"></i>
                        <span class="hidden sm:inline">Edit Antrian</span>
                    </button>
                @endif
            </div>
        </header>

        <!-- Scrollable Content -->
        <div id="app-main-content" class="flex-1 overflow-y-auto overflow-x-auto p-2 sm:p-4 md:p-6 lg:p-8 custom-scrollbar">
            @if(session('success'))
                <div
                    class="mb-6 bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-lg flex items-center shadow-sm">
                    <i class="fas fa-check-circle mr-3 text-emerald-500"></i>
                    <span class="font-medium">{{ session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div
                    class="mb-6 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg flex items-center shadow-sm">
                    <i class="fas fa-exclamation-circle mr-3 text-red-500"></i>
                    <span class="font-medium">{{ session('error') }}</span>
                </div>
            @endif

            @yield('content')
        </div>
    </main>

</body>

</html>
