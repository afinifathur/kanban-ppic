@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full no-print">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[10px] font-black bg-amber-600 text-white tracking-wide uppercase">SAND CASTING</span>
                <h1 class="text-lg font-black text-slate-800 tracking-tight leading-tight uppercase">PRODUCTION STATUS</h1>
            </div>
            <p class="text-slate-500 text-[11px] mt-0.5">Posisi gate fisik dan status shortage per Kode Produksi</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('sand-casting.production-status.export', request()->query()) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-emerald-600 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition-colors" title="Download Excel (.xlsx)">
                <i class="fas fa-file-excel"></i>
                <span>Download Excel</span>
            </a>
            @if(!empty($printAll))
                <a href="{{ route('sand-casting.production-status.index', request()->except(['print_all', 'page'])) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-amber-300 bg-amber-100 hover:bg-amber-200 text-amber-900 text-xs font-bold shadow-xs transition-colors">
                    <i class="fas fa-arrow-left"></i>
                    <span>Kembali ke Pagination ({{ $totalCount ?? 0 }} Total)</span>
                </a>
            @else
                <a href="{{ route('sand-casting.production-status.index', array_merge(request()->except('page'), ['print_all' => 1])) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-300 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold shadow-xs transition-colors" title="Tampilkan seluruh baris hasil filter untuk dicetak">
                    <i class="fas fa-print text-slate-500"></i>
                    <span>Print Semua</span>
                </a>
            @endif
            <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-xs transition-colors">
                <i class="fas fa-print text-slate-500"></i>
                <span>Print / PDF</span>
            </button>
        </div>
    </div>
@endsection

@section('content')
<style>
    /* Table Density & Formatting (Aligned with Lost Wax) */
    .compact-th {
        padding: 5px 3px !important;
        font-size: 9.5px !important;
        font-weight: 700 !important;
        line-height: 1.15;
        vertical-align: middle;
        text-align: center;
        letter-spacing: 0.02em;
    }
    .compact-td {
        padding: 4.5px 3px !important;
        font-size: 10px !important;
        line-height: 1.15;
        vertical-align: middle;
    }
    .prod-name-cell {
        min-width: 170px;
        max-width: 220px;
        white-space: normal;
        word-wrap: break-word;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        line-height: 1.15;
    }

    /* Screen Styles & Sticky Two-Tier Headers */
    @media screen {
        .cell-physical-active {
            background-color: #ecfdf5 !important;
            color: #065f46 !important;
            font-weight: 700;
        }
        .cell-gd-active {
            background-color: #d1fae5 !important;
            color: #047857 !important;
            font-weight: 800;
        }
        .cell-defect-active {
            color: #e11d48 !important;
            font-weight: 700;
        }

        .table-scroll-container {
            max-height: calc(100vh - 230px);
            min-height: 400px;
        }

        #scProdStatusTable thead {
            position: sticky;
            top: 0;
            z-index: 25;
        }
        #scProdStatusTable thead tr:first-child th {
            position: sticky;
            top: 0;
            z-index: 25;
            background-color: #0f172a !important;
            box-shadow: inset 0 -1px 0 #334155;
        }
        #scProdStatusTable thead tr:nth-child(2) th {
            position: sticky;
            top: 21px;
            z-index: 24;
            background-color: #1e293b !important;
            box-shadow: inset 0 -1px 0 #334155, 0 1px 2px rgba(0,0,0,0.15);
        }

        .print-only-header {
            display: none !important;
        }
    }

    /* Print / PDF Styles (Single Table A4 Landscape) */
    @media print {
        .print-only-header {
            display: block !important;
        }
        .table-scroll-container {
            overflow: visible !important;
            max-height: none !important;
            height: auto !important;
        }
        .sticky { position: static !important; }
        .shadow-sm, .shadow-xs, .shadow { box-shadow: none !important; }

        html, body {
            display: block !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: white !important;
            font-family: Arial, Helvetica, sans-serif !important;
        }

        body > aside,
        body > main > header,
        .no-print {
            display: none !important;
        }

        body > main,
        body > main > div {
            display: block !important;
            width: 100% !important;
            max-width: none !important;
            padding: 0 !important;
            margin: 0 !important;
        }

        .print-header {
            text-align: left;
            margin-bottom: 3mm;
            padding-bottom: 2mm;
            border-bottom: 1.5px solid #0f172a;
            font-family: Arial, Helvetica, sans-serif !important;
        }
        .print-header .company {
            font-size: 8.5px;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: #475569;
            text-transform: uppercase;
            margin: 0;
        }
        .print-header .title {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: -0.01em;
            color: #0f172a;
            margin: 1mm 0 0.5mm 0;
        }
        .print-header .subtitle {
            font-size: 8px;
            color: #64748b;
            margin: 0;
        }
        .print-header .meta {
            font-size: 7.5px;
            color: #334155;
            background: #f8fafc;
            padding: 1.5mm 2.5mm;
            border: 0.5px solid #cbd5e1;
            border-radius: 2px;
            margin-top: 1.5mm;
            line-height: 1.3;
        }

        #scProdStatusTable {
            width: 100% !important;
            border-collapse: collapse !important;
            font-size: 8px !important;
            table-layout: fixed !important;
            font-family: Arial, Helvetica, sans-serif !important;
            white-space: normal !important;
        }
        #scProdStatusTable .filter-dropdown-trigger {
            display: none !important;
        }
        #scProdStatusTable th, #scProdStatusTable td {
            border: 0.5px solid #64748b !important;
            padding: 2.5px 2px !important;
            text-align: center !important;
            vertical-align: middle !important;
            line-height: 1.2 !important;
            font-size: 8px !important;
            min-width: 0 !important;
            max-width: none !important;
            white-space: normal !important;
            overflow: visible !important;
            text-overflow: clip !important;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
        }
        #scProdStatusTable th {
            background: #0f172a !important;
            color: #ffffff !important;
            font-weight: 800 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        #scProdStatusTable tbody tr:nth-child(even) {
            background-color: #f8fafc !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        /* Column widths via <colgroup> for A4 Landscape (100% of printable width) */
        #scProdStatusTable col:nth-child(1) { width: 2.5% !important; }
        #scProdStatusTable col:nth-child(2) { width: 7.5% !important; }
        #scProdStatusTable col:nth-child(3) { width: 20.5% !important; }
        #scProdStatusTable col:nth-child(4) { width: 9.0% !important; }
        #scProdStatusTable col:nth-child(5) { width: 4.5% !important; }
        #scProdStatusTable col:nth-child(6) { width: 4.5% !important; }
        #scProdStatusTable col:nth-child(7) { width: 4.5% !important; }
        #scProdStatusTable col:nth-child(8),
        #scProdStatusTable col:nth-child(10),
        #scProdStatusTable col:nth-child(12),
        #scProdStatusTable col:nth-child(14),
        #scProdStatusTable col:nth-child(16) { width: 4.2% !important; }
        #scProdStatusTable col:nth-child(9),
        #scProdStatusTable col:nth-child(11),
        #scProdStatusTable col:nth-child(13),
        #scProdStatusTable col:nth-child(15),
        #scProdStatusTable col:nth-child(17) { width: 2.8% !important; }
        #scProdStatusTable col:nth-child(18) { width: 4.5% !important; }
        #scProdStatusTable col:nth-child(19) { width: 7.5% !important; }

        /* Alignments scoped strictly to Tier 2 header and body cells (never Tier 1 colspan headers) */
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(2),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(3),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(4),
        #scProdStatusTable tbody td:nth-child(2),
        #scProdStatusTable tbody td:nth-child(3),
        #scProdStatusTable tbody td:nth-child(4) { text-align: left !important; }

        #scProdStatusTable thead tr:nth-child(2) th:nth-child(5),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(6),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(8),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(9),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(10),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(11),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(12),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(13),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(14),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(15),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(16),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(17),
        #scProdStatusTable thead tr:nth-child(2) th:nth-child(18),
        #scProdStatusTable tbody td:nth-child(5),
        #scProdStatusTable tbody td:nth-child(6),
        #scProdStatusTable tbody td:nth-child(8),
        #scProdStatusTable tbody td:nth-child(9),
        #scProdStatusTable tbody td:nth-child(10),
        #scProdStatusTable tbody td:nth-child(11),
        #scProdStatusTable tbody td:nth-child(12),
        #scProdStatusTable tbody td:nth-child(13),
        #scProdStatusTable tbody td:nth-child(14),
        #scProdStatusTable tbody td:nth-child(15),
        #scProdStatusTable tbody td:nth-child(16),
        #scProdStatusTable tbody td:nth-child(17),
        #scProdStatusTable tbody td:nth-child(18) { text-align: right !important; }

        #scProdStatusTable .prod-name-cell {
            min-width: 0 !important;
            max-width: none !important;
            white-space: normal !important;
            word-wrap: break-word !important;
        }
        .cell-physical-active {
            background: #ecfdf5 !important;
            color: #065f46 !important;
            font-weight: 700 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .cell-gd-active {
            background: #d1fae5 !important;
            color: #047857 !important;
            font-weight: 800 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .cell-defect-active {
            color: #dc2626 !important;
            font-weight: 700 !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .ps-badge-cor {
            display: inline-block;
            background: #fef3c7 !important;
            color: #92400e !important;
            border: 0.5px solid #fde68a !important;
            padding: 1px 3px;
            font-size: 7px;
            font-weight: 800;
            border-radius: 2px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .ps-badge-completed {
            display: inline-block;
            background: #dcfce7 !important;
            color: #166534 !important;
            border: 0.5px solid #86efac !important;
            padding: 1px 3px;
            font-size: 7px;
            font-weight: 800;
            border-radius: 2px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .ps-badge-active {
            display: inline-block;
            background: #eff6ff !important;
            color: #1e40af !important;
            border: 0.5px solid #bfdbfe !important;
            padding: 1px 3px;
            font-size: 7px;
            font-weight: 800;
            border-radius: 2px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        thead { display: table-header-group !important; }
        tr { break-inside: avoid !important; page-break-inside: avoid !important; }

        @page {
            size: A4 landscape;
            margin: 5mm;
        }
    }
</style>

{{-- ========================================================================= --}}
{{-- 1. UNIFIED WEB & PRINT PRESENTATION --}}
{{-- ========================================================================= --}}
<div class="production-status-web space-y-3">
    <!-- Corporate Print Header (Hidden on screen, visible on print) -->
    <div class="print-only-header print-header">
        <div class="company">PT. PERONI KARYA SENTRA</div>
        <div class="title">SAND CASTING &mdash; PRODUCTION STATUS REPORT</div>
        <div class="subtitle">Physical Gate Custody & Demand Shortage Overview per Production Code</div>
        <div class="meta">
            <strong>Printed By:</strong> {{ auth()->user()->name ?? 'System' }} &nbsp;|&nbsp;
            <strong>Printed At:</strong> {{ now()->format('d/m/Y H:i') }} &nbsp;|&nbsp;
            <strong>Status Filter:</strong> {{ strtoupper($filters['status'] ?? 'ALL') }} &nbsp;|&nbsp;
            <strong>Total Records:</strong> {{ count($rows) }} Production Codes
            @if(!empty($search)) &nbsp;|&nbsp; <strong>Search:</strong> "{{ $search }}" @endif
            @if(!empty($planningGroups)) &nbsp;|&nbsp; <strong>Kelompok:</strong> {{ implode(', ', $planningGroups) }} @endif
            @if(!empty($codes)) &nbsp;|&nbsp; <strong>Kode:</strong> {{ implode(', ', $codes) }} @endif
            @if(!empty($products)) &nbsp;|&nbsp; <strong>Product:</strong> {{ implode(', ', $products) }} @endif
            @if(!empty($customers)) &nbsp;|&nbsp; <strong>Customer:</strong> {{ implode(', ', $customers) }} @endif
        </div>
    </div>

    @if(!empty($printAll))
        <div class="bg-amber-50 border border-amber-300 text-amber-900 rounded-lg px-4 py-2.5 text-xs flex items-center justify-between no-print">
            <div>
                <i class="fas fa-print mr-1.5"></i>
                <strong>Mode Print Semua Aktif:</strong> Menampilkan seluruh <strong>{{ count($rows) }}</strong> baris hasil filter tanpa pagination.
            </div>
            <div class="flex items-center gap-3">
                <button type="button" onclick="window.print()" class="bg-amber-600 hover:bg-amber-700 text-white font-bold px-3 py-1 rounded text-xs">
                    Cetak Sekarang
                </button>
                <a href="{{ route('sand-casting.production-status.index', request()->except(['print_all', 'page'])) }}" class="text-amber-800 hover:underline font-semibold">
                    Kembali ke Pagination
                </a>
            </div>
        </div>
    @endif

    <!-- Filter Bar with Search, Column Filter Triggers, and Segmented Tabs (Aligned with Lost Wax) -->
    <div class="bg-white rounded-lg border border-slate-200/90 p-3 shadow-xs no-print">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <!-- Search & Filter Triggers -->
            <div class="flex flex-wrap items-center gap-3 flex-1">
                <form method="GET" action="{{ route('sand-casting.production-status.index') }}" id="searchForm" class="w-full sm:w-auto sm:min-w-[280px] relative">
                    <input type="hidden" name="filter" value="{{ $filter }}">
                    @if(!empty($perPage) && (int) $perPage !== 50)<input type="hidden" name="per_page" value="{{ $perPage }}">@endif
                    @foreach($planningGroups as $pg)<input type="hidden" name="planning_groups[]" value="{{ $pg }}">@endforeach
                    @foreach($codes as $c)<input type="hidden" name="codes[]" value="{{ $c }}">@endforeach
                    @foreach($products as $p)<input type="hidden" name="products[]" value="{{ $p }}">@endforeach
                    @foreach($customers as $cust)<input type="hidden" name="customers[]" value="{{ $cust }}">@endforeach

                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="search" value="{{ $search }}"
                        placeholder="Cari Kode / PO / Item / Heat Number / KTR..."
                        class="w-full pl-9 pr-3 py-1.5 rounded-lg border border-slate-300 text-xs focus:border-amber-500 focus:ring-amber-500 bg-white">
                </form>

                {{-- Kelompok Perencanaan Filter Trigger --}}
                <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($planningGroups) ? 'border-indigo-500 text-indigo-700 bg-indigo-50/20' : '' }}" data-filter-type="planning_groups">
                    <i class="fas fa-clipboard-list"></i> Kelompok
                    @if(!empty($planningGroups)) <span class="bg-indigo-100 text-indigo-800 text-[9px] px-1 rounded-full">{{ count($planningGroups) }}</span> @endif
                    <i class="fas fa-chevron-down text-[9px]"></i>
                </button>

                {{-- Kode Produksi Filter Trigger --}}
                <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($codes) ? 'border-amber-500 text-amber-700 bg-amber-50/20' : '' }}" data-filter-type="codes">
                    <i class="fas fa-barcode"></i> Kode
                    @if(!empty($codes)) <span class="bg-amber-100 text-amber-800 text-[9px] px-1 rounded-full">{{ count($codes) }}</span> @endif
                    <i class="fas fa-chevron-down text-[9px]"></i>
                </button>

                {{-- Product Name Filter Trigger --}}
                <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($products) ? 'border-amber-500 text-amber-700 bg-amber-50/20' : '' }}" data-filter-type="products">
                    <i class="fas fa-cube"></i> Product
                    @if(!empty($products)) <span class="bg-amber-100 text-amber-800 text-[9px] px-1 rounded-full">{{ count($products) }}</span> @endif
                    <i class="fas fa-chevron-down text-[9px]"></i>
                </button>

                {{-- Customer Filter Trigger --}}
                <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($customers) ? 'border-amber-500 text-amber-700 bg-amber-50/20' : '' }}" data-filter-type="customers">
                    <i class="fas fa-user-tie"></i> Customer
                    @if(!empty($customers)) <span class="bg-amber-100 text-amber-800 text-[9px] px-1 rounded-full">{{ count($customers) }}</span> @endif
                    <i class="fas fa-chevron-down text-[9px]"></i>
                </button>
            </div>

            <!-- Status Tabs (Lost Wax Segmented Pill Style) -->
            <div class="flex gap-1 bg-slate-100 rounded-lg p-1 shrink-0 self-start md:self-auto">
                <a href="{{ route('sand-casting.production-status.index', array_merge(request()->except('page'), ['filter' => 'active'])) }}" 
                   class="px-3 py-1 rounded-md text-[10px] font-bold flex items-center gap-1.5 transition-colors {{ ($filter ?? 'active') === 'active' ? 'bg-amber-500 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-200' }}">
                    <span>ACTIVE</span>
                    <span class="bg-white/20 text-[9px] px-1 rounded-full">{{ $summary['active_count'] ?? 0 }}</span>
                </a>
                <a href="{{ route('sand-casting.production-status.index', array_merge(request()->except('page'), ['filter' => 'completed'])) }}" 
                   class="px-3 py-1 rounded-md text-[10px] font-bold flex items-center gap-1.5 transition-colors {{ ($filter ?? '') === 'completed' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-200' }}">
                    <span>COMPLETED</span>
                    <span class="bg-white/20 text-[9px] px-1 rounded-full">{{ $summary['completed_count'] ?? 0 }}</span>
                </a>
                <a href="{{ route('sand-casting.production-status.index', array_merge(request()->except('page'), ['filter' => 'all'])) }}" 
                   class="px-3 py-1 rounded-md text-[10px] font-bold flex items-center gap-1.5 transition-colors {{ ($filter ?? '') === 'all' ? 'bg-slate-700 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-200' }}">
                    <span>ALL</span>
                    <span class="bg-white/20 text-[9px] px-1 rounded-full">{{ $summary['total_count'] ?? 0 }}</span>
                </a>
            </div>
        </div>
    </div>

    {{-- Active Filters Indicators (Aligned with Lost Wax) --}}
    @if(!empty($planningGroups) || !empty($codes) || !empty($products) || !empty($customers) || $search !== '')
        <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-600 bg-slate-50 border border-slate-200 p-2 rounded-lg no-print">
            <span class="font-semibold mr-1">Active Filters:</span>

            @if($search !== '')
                <span class="inline-flex items-center gap-1 bg-slate-200 text-slate-700 px-2.5 py-0.5 rounded-full font-medium">
                    Search: "{{ $search }}"
                    <button type="button" class="hover:text-red-500 font-bold ml-1 text-slate-500" onclick="clearGlobalSearch()">&times;</button>
                </span>
            @endif

            @foreach($planningGroups as $pg)
                <span class="inline-flex items-center gap-1 bg-indigo-100 text-indigo-800 px-2.5 py-0.5 rounded-full font-medium">
                    Kelompok: {{ $pg }}
                    <button type="button" class="hover:text-red-500 font-bold ml-1 text-indigo-700" onclick="removeFilterValue('planning_groups', '{{ $pg }}')">&times;</button>
                </span>
            @endforeach

            @foreach($codes as $c)
                <span class="inline-flex items-center gap-1 bg-amber-100 text-amber-800 px-2.5 py-0.5 rounded-full font-mono font-medium">
                    Kode: {{ $c }}
                    <button type="button" class="hover:text-red-500 font-bold ml-1 text-amber-700" onclick="removeFilterValue('codes', '{{ $c }}')">&times;</button>
                </span>
            @endforeach

            @foreach($products as $p)
                <span class="inline-flex items-center gap-1 bg-emerald-100 text-emerald-800 px-2.5 py-0.5 rounded-full font-medium">
                    Product: {{ $p }}
                    <button type="button" class="hover:text-red-500 font-bold ml-1 text-emerald-700" onclick="removeFilterValue('products', '{{ $p }}')">&times;</button>
                </span>
            @endforeach

            @foreach($customers as $cust)
                <span class="inline-flex items-center gap-1 bg-blue-100 text-blue-800 px-2.5 py-0.5 rounded-full font-medium">
                    Customer: {{ $cust }}
                    <button type="button" class="hover:text-red-500 font-bold ml-1 text-blue-700" onclick="removeFilterValue('customers', '{{ $cust }}')">&times;</button>
                </span>
            @endforeach

            <a href="{{ route('sand-casting.production-status.index', ['filter' => $filter]) }}" class="text-blue-600 hover:underline font-semibold ml-2">Clear All</a>
        </div>
    @endif

    <!-- Main Production Status Table Container (Independent Vertical Scroll & Sticky Two-Tier Header) -->
    <div class="bg-white rounded-lg border border-slate-200 shadow-sm overflow-hidden">
        <div class="table-scroll-container overflow-y-auto overflow-x-auto" style="max-height: calc(100vh - 230px); min-height: 400px;">
            <table class="w-full text-[10px] whitespace-nowrap border-collapse" id="scProdStatusTable">
                <colgroup>
                    <col><col><col><col><col><col>
                    <col>
                    <col><col><col><col><col><col><col><col><col><col><col>
                    <col>
                </colgroup>
                <!-- Grouped Header Tier 1 -->
                <thead>
                    <tr class="bg-slate-900 text-slate-300 text-[8.5px] font-black uppercase tracking-wider">
                        <th colspan="6" class="px-2 py-1 border-r border-slate-800 text-left">
                            <span class="text-slate-400">1. Production Identity</span>
                        </th>
                        <th colspan="1" class="px-1 py-1 border-r border-slate-800 text-center bg-amber-950/70 text-amber-300">
                            <span>2. Shortage</span>
                        </th>
                        <th colspan="11" class="px-2 py-1 border-r border-slate-800 text-center bg-slate-950 text-slate-200">
                            <span>3. Physical Gate Custody & Defect Handover Chain</span>
                        </th>
                        <th colspan="1" class="px-1.5 py-1 text-center">
                            <span class="text-slate-400">4. Status</span>
                        </th>
                    </tr>
                    <!-- Header Tier 2 (Sub-columns) -->
                    <tr class="bg-slate-800 text-white">
                        <th class="compact-th min-w-[28px]">No</th>
                        <th class="compact-th text-left min-w-[65px] px-1.5 relative">
                            <div class="flex items-center justify-between">
                                <span>Kode</span>
                                <button type="button" class="filter-dropdown-trigger text-slate-400 hover:text-white ml-1 p-0.5 rounded" data-filter-type="codes" title="Filter Kode Produksi">
                                    <i class="fas fa-filter text-[9px] {{ !empty($codes) ? 'text-amber-400' : '' }}"></i>
                                </button>
                            </div>
                        </th>
                        <th class="compact-th text-left min-w-[170px] max-w-[220px] px-1.5 relative">
                            <div class="flex items-center justify-between">
                                <span>Product Name</span>
                                <button type="button" class="filter-dropdown-trigger text-slate-400 hover:text-white ml-1 p-0.5 rounded" data-filter-type="products" title="Filter Nama Produk">
                                    <i class="fas fa-filter text-[9px] {{ !empty($products) ? 'text-amber-400' : '' }}"></i>
                                </button>
                            </div>
                        </th>
                        <th class="compact-th text-left min-w-[80px] px-1.5 relative">
                            <div class="flex items-center justify-between">
                                <span>Customer</span>
                                <button type="button" class="filter-dropdown-trigger text-slate-400 hover:text-white ml-1 p-0.5 rounded" data-filter-type="customers" title="Filter Customer">
                                    <i class="fas fa-filter text-[9px] {{ !empty($customers) ? 'text-amber-400' : '' }}"></i>
                                </button>
                            </div>
                        </th>
                        <th class="compact-th text-right min-w-[42px] px-1.5">PO</th>
                        <th class="compact-th text-right min-w-[45px] px-1.5 border-r border-slate-700">Plan</th>

                        <!-- Demand Shortage -->
                        <th class="compact-th text-center min-w-[36px] bg-amber-900/50 text-amber-200 border-r border-slate-700">COR</th>

                        <!-- Physical Gate 1: Netto & R (R = R_cor + R_netto) -->
                        <th class="compact-th text-right min-w-[38px] px-1">Netto</th>
                        <th class="compact-th text-right min-w-[22px] px-1 bg-rose-950/40 text-rose-300 border-r border-slate-700/60">R</th>

                        <!-- Physical Gate 2: Bubut OD & R -->
                        <th class="compact-th text-right min-w-[38px] px-1">OD</th>
                        <th class="compact-th text-right min-w-[22px] px-1 bg-rose-950/40 text-rose-300 border-r border-slate-700/60">R</th>

                        <!-- Physical Gate 3: Bubut CNC & R -->
                        <th class="compact-th text-right min-w-[38px] px-1">CNC</th>
                        <th class="compact-th text-right min-w-[22px] px-1 bg-rose-950/40 text-rose-300 border-r border-slate-700/60">R</th>

                        <!-- Physical Gate 4: Bor & R -->
                        <th class="compact-th text-right min-w-[38px] px-1">Bor</th>
                        <th class="compact-th text-right min-w-[22px] px-1 bg-rose-950/40 text-rose-300 border-r border-slate-700/60">R</th>

                        <!-- Physical Gate 5: QC & R -->
                        <th class="compact-th text-right min-w-[38px] px-1">QC</th>
                        <th class="compact-th text-right min-w-[22px] px-1 bg-rose-950/40 text-rose-300 border-r border-slate-700/60">R</th>

                        <!-- Physical Gate 6: GD (Gudang Jadi) -->
                        <th class="compact-th text-right min-w-[42px] px-1 bg-emerald-950/50 text-emerald-300 border-r border-slate-700">GD</th>

                        <!-- Status -->
                        <th class="compact-th text-center min-w-[65px] px-1">Status</th>
                    </tr>
                </thead>
                <!-- Body Rows -->
                <tbody class="divide-y divide-slate-200">
                    @forelse($rows as $row)
                        @php
                            $rNettoDisplay = (int) $row['r_cor'] + (int) $row['r_netto'];
                        @endphp
                        <tr class="sc-status-row hover:bg-blue-50/50 cursor-pointer transition-colors {{ $loop->even ? 'bg-slate-50/50' : 'bg-white' }}"
                            data-plan-id="{{ $row['production_plan_id'] }}"
                            data-code="{{ $row['code'] }}">
                            <!-- No -->
                            <td class="compact-td text-center font-bold text-slate-400 tabular-nums">
                                {{ $row['no'] }}
                            </td>

                            <!-- Kode Produksi (Clickable) -->
                            <td class="compact-td font-black text-slate-900 truncate px-1.5" title="{{ $row['code'] }}">
                                <a href="#" class="hover:text-amber-600 hover:underline sc-detail-link"
                                   data-plan-id="{{ $row['production_plan_id'] }}"
                                   data-code="{{ $row['code'] }}">{{ $row['code'] }}</a>
                            </td>

                            <!-- Product Name (Natural Multi-line Wrapping, Readable, Aligned with Lost Wax) -->
                            <td class="compact-td text-slate-800 font-medium px-1.5">
                                <div class="prod-name-cell" title="{{ $row['item_name'] }}">{{ $row['item_name'] }}</div>
                            </td>

                            <!-- Customer -->
                            <td class="compact-td text-slate-600 truncate px-1.5" title="{{ $row['customer'] }}">
                                {{ $row['customer'] }}
                            </td>

                            <!-- PO -->
                            <td class="compact-td text-right font-black text-slate-900 tabular-nums px-1.5">
                                {{ number_format($row['po_target']) }}
                            </td>

                            <!-- Plan -->
                            <td class="compact-td text-right text-slate-500 tabular-nums px-1.5 border-r border-slate-200">
                                {{ number_format($row['planned_qty']) }}
                            </td>

                            <!-- COR Shortage Indicator -->
                            <td class="compact-td text-center border-r border-slate-200 {{ $row['cor_indicator'] === 'COR' ? 'bg-amber-50/60' : '' }}">
                                @if($row['cor_indicator'] === 'COR')
                                    <span class="inline-block px-1.5 py-0.2 rounded text-[9px] font-black tracking-wider bg-amber-100 text-amber-900 border border-amber-300 leading-tight" title="Shortage: Usable ({{ number_format($row['net_available_good']) }}) < PO ({{ number_format($row['po_target']) }})">
                                        COR
                                    </span>
                                @else
                                    <span class="text-slate-300 font-bold">-</span>
                                @endif
                            </td>

                            <!-- Netto -->
                            <td class="compact-td text-right tabular-nums px-1 {{ $row['netto'] > 0 ? 'cell-physical-active' : 'text-slate-400' }}">
                                {{ $row['netto'] > 0 ? number_format($row['netto']) : '-' }}
                            </td>
                            <!-- Netto R (R_cor + R_netto) -->
                            <td class="compact-td text-right tabular-nums px-1 border-r border-slate-100 {{ $rNettoDisplay > 0 ? 'cell-defect-active' : 'text-slate-300' }}">
                                {{ $rNettoDisplay > 0 ? number_format($rNettoDisplay) : '-' }}
                            </td>

                            <!-- Bubut OD -->
                            <td class="compact-td text-right tabular-nums px-1 {{ $row['bubut_od'] > 0 ? 'cell-physical-active' : 'text-slate-400' }}">
                                {{ $row['bubut_od'] > 0 ? number_format($row['bubut_od']) : '-' }}
                            </td>
                            <!-- OD R -->
                            <td class="compact-td text-right tabular-nums px-1 border-r border-slate-100 {{ $row['r_od'] > 0 ? 'cell-defect-active' : 'text-slate-300' }}">
                                {{ $row['r_od'] > 0 ? number_format($row['r_od']) : '-' }}
                            </td>

                            <!-- Bubut CNC -->
                            <td class="compact-td text-right tabular-nums px-1 {{ $row['bubut_cnc'] > 0 ? 'cell-physical-active' : 'text-slate-400' }}">
                                {{ $row['bubut_cnc'] > 0 ? number_format($row['bubut_cnc']) : '-' }}
                            </td>
                            <!-- CNC R -->
                            <td class="compact-td text-right tabular-nums px-1 border-r border-slate-100 {{ $row['r_cnc'] > 0 ? 'cell-defect-active' : 'text-slate-300' }}">
                                {{ $row['r_cnc'] > 0 ? number_format($row['r_cnc']) : '-' }}
                            </td>

                            <!-- Bor -->
                            <td class="compact-td text-right tabular-nums px-1 {{ $row['bor'] > 0 ? 'cell-physical-active' : 'text-slate-400' }}">
                                {{ $row['bor'] > 0 ? number_format($row['bor']) : '-' }}
                            </td>
                            <!-- Bor R -->
                            <td class="compact-td text-right tabular-nums px-1 border-r border-slate-100 {{ $row['r_bor'] > 0 ? 'cell-defect-active' : 'text-slate-300' }}">
                                {{ $row['r_bor'] > 0 ? number_format($row['r_bor']) : '-' }}
                            </td>

                            <!-- QC -->
                            <td class="compact-td text-right tabular-nums px-1 {{ $row['qc'] > 0 ? 'cell-physical-active' : 'text-slate-400' }}">
                                {{ $row['qc'] > 0 ? number_format($row['qc']) : '-' }}
                            </td>
                            <!-- QC R -->
                            <td class="compact-td text-right tabular-nums px-1 border-r border-slate-100 {{ $row['r_qc'] > 0 ? 'cell-defect-active' : 'text-slate-300' }}">
                                {{ $row['r_qc'] > 0 ? number_format($row['r_qc']) : '-' }}
                            </td>

                            <!-- GD (Gudang Jadi) -->
                            <td class="compact-td text-right tabular-nums px-1 border-r border-slate-200 {{ $row['gd'] > 0 ? 'cell-gd-active' : 'text-slate-400' }}">
                                {{ $row['gd'] > 0 ? number_format($row['gd']) : '-' }}
                            </td>

                            <!-- Status -->
                            <td class="compact-td text-center px-1">
                                @if($row['status'] === 'COMPLETED')
                                    <span class="inline-block px-1.5 py-0.5 rounded text-[8.5px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200 leading-tight">
                                        COMPLETED
                                    </span>
                                @else
                                    <span class="inline-block px-1.5 py-0.5 rounded text-[8.5px] font-bold bg-blue-50 text-blue-800 border border-blue-200 leading-tight">
                                        ACTIVE
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="19" class="px-6 py-10 text-center text-slate-500 bg-slate-50/50">
                                <p class="text-xs font-bold text-slate-700">
                                    @if(!empty($search) || !empty($planningGroups) || !empty($codes) || !empty($products) || !empty($customers))
                                        Tidak ada data yang sesuai dengan filter.
                                    @else
                                        Tidak ada data Production Status Sand Casting.
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-slate-500 no-print">
        <div class="flex flex-wrap items-center gap-3">
            <div>
                @if(!empty($paginator))
                    Menampilkan <strong>{{ $paginator->firstItem() ?? 0 }}&ndash;{{ $paginator->lastItem() ?? 0 }}</strong> dari <strong>{{ $paginator->total() }}</strong> Kode Produksi
                    (Halaman {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }})
                @else
                    {{ count($rows) }} Kode Produksi ditampilkan.
                @endif
            </div>
            @if(empty($printAll))
                <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-600">
                    <span>Baris/hal:</span>
                    <select onchange="changePerPage(this.value)" class="px-2 py-0.5 border border-slate-300 rounded text-[11px] bg-white text-slate-700 focus:border-amber-500 focus:ring-amber-500">
                        @foreach([10, 25, 50, 100] as $optPerPage)
                            <option value="{{ $optPerPage }}" {{ (int) ($perPage ?? 50) === $optPerPage ? 'selected' : '' }}>{{ $optPerPage }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
        </div>
        @if(!empty($paginator) && $paginator->hasPages())
            <div>
                {!! $paginator->links() !!}
            </div>
        @endif
    </div>
</div>

{{-- ========================================================================= --}}
{{-- 3. PRODUCTION CODE DETAIL DRAWER (Aligned with Lost Wax Architecture) --}}
{{-- ========================================================================= --}}
<div id="scDetailModal" class="fixed inset-0 z-50 hidden no-print" style="background:rgba(0,0,0,0.5)">
    <div class="absolute right-0 top-0 h-full w-full max-w-lg bg-white shadow-2xl overflow-y-auto flex flex-col">
        <!-- Sticky Drawer Header -->
        <div class="sticky top-0 bg-slate-800 text-white px-5 py-4 flex items-center justify-between z-10 shadow-md">
            <div>
                <h3 class="font-bold text-sm tracking-tight" id="scModalTitle">Detail Kode Produksi</h3>
                <p class="text-xs text-slate-400 mt-0.5" id="scModalSubtitle"></p>
            </div>
            <button onclick="closeSCDetail()" class="text-white hover:text-slate-300 text-2xl leading-none font-bold p-1 rounded transition-colors" title="Tutup (Esc)">&times;</button>
        </div>

        <!-- Dynamic Drawer Content Container -->
        <div id="scDetailContent" class="p-5 flex-1 space-y-4">
            <div class="text-center py-12 text-slate-500">
                <i class="fas fa-spinner fa-spin text-3xl text-amber-500 mb-3"></i>
                <p class="text-xs font-semibold">Memuat detail physical KTR...</p>
            </div>
        </div>
    </div>
</div>

{{-- Dynamic Excel Dropdowns --}}
@foreach([
    'planning_groups' => ['title' => 'Filter Kelompok Perencanaan', 'active' => $planningGroups ?? []],
    'codes' => ['title' => 'Filter Kode Produksi', 'active' => $codes ?? []],
    'products' => ['title' => 'Filter Nama Produk', 'active' => $products ?? []],
    'customers' => ['title' => 'Filter Customer', 'active' => $customers ?? []],
] as $type => $conf)
    <div id="{{ $type }}-filter-dropdown" class="filter-dropdown-menu fixed hidden z-50 bg-white border border-slate-300 rounded-lg shadow-xl p-3 w-64 text-slate-800 text-[11px] no-print">
        <div class="flex items-center justify-between pb-1.5 mb-1.5 border-b border-slate-100">
            <span class="font-bold text-slate-700">{{ $conf['title'] }}</span>
            <button type="button" class="text-slate-400 hover:text-slate-600 font-bold text-sm leading-none" onclick="closeAllDropdowns()">&times;</button>
        </div>
        <div class="mb-2">
            <input type="text" placeholder="Cari pilihan..." class="w-full px-2 py-1 border border-slate-300 rounded text-[11px] filter-search-box focus:border-amber-500 focus:ring-amber-500" oninput="filterDropdownOptions('{{ $type }}', this.value)">
        </div>
        <div class="mb-2 flex items-center justify-between">
            <label class="flex items-center gap-1.5 cursor-pointer font-semibold text-slate-600">
                <input type="checkbox" class="select-all-checkbox rounded border-slate-300 text-amber-600 focus:ring-amber-500" onchange="toggleSelectAll('{{ $type }}', this.checked)">
                <span>(Select All)</span>
            </label>
            <button type="button" class="text-blue-600 hover:underline" onclick="clearAllOptions('{{ $type }}')">Clear</button>
        </div>
        <div class="max-h-48 overflow-y-auto space-y-0.5 border-t border-b border-slate-100 py-1.5 option-list-container">
            <div class="text-slate-400 text-[10px] py-2 text-center">Memuat opsi...</div>
        </div>
        <div class="flex justify-end gap-1.5 pt-2">
            <button type="button" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 rounded font-semibold text-[10px] text-slate-700" onclick="closeAllDropdowns()">Cancel</button>
            <button type="button" class="px-2.5 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded font-semibold text-[10px]" onclick="applyFilter('{{ $type }}')">Apply</button>
        </div>
    </div>
@endforeach

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Excel filter dropdown triggers
        document.querySelectorAll('.filter-dropdown-trigger').forEach(function(button) {
            button.addEventListener('click', function(e) {
                e.stopPropagation();
                const type = this.dataset.filterType;
                showDropdown(type, this);
            });
        });

        document.addEventListener('click', function(e) {
            if (!e.target.closest('.filter-dropdown-menu')) {
                closeAllDropdowns();
            }
        });

        document.querySelectorAll('.filter-dropdown-menu').forEach(function(menu) {
            menu.addEventListener('click', function(e) {
                e.stopPropagation();
            });
        });

        // Bind click on Code link
        document.querySelectorAll('.sc-detail-link').forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openSCDetail(this.dataset.planId, this.dataset.code);
            });
        });

        // Bind click on Table Row
        document.querySelectorAll('.sc-status-row').forEach(function(row) {
            row.addEventListener('click', function(e) {
                if (e.target.tagName !== 'A' && !e.target.closest('a') && !e.target.closest('input') && !e.target.closest('button')) {
                    openSCDetail(this.dataset.planId, this.dataset.code);
                }
            });
        });

        // Backdrop & Escape key close bindings
        const modal = document.getElementById('scDetailModal');
        if (modal) {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    closeSCDetail();
                }
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeSCDetail();
            }
        });
    });

    function openSCDetail(planId, code) {
        const modal = document.getElementById('scDetailModal');
        const content = document.getElementById('scDetailContent');
        const title = document.getElementById('scModalTitle');
        const subtitle = document.getElementById('scModalSubtitle');

        if (!modal || !content) return;

        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        content.innerHTML = `
            <div class="text-center py-12 text-slate-500">
                <i class="fas fa-spinner fa-spin text-3xl text-amber-500 mb-3"></i>
                <p class="text-xs font-semibold">Memuat detail physical KTR...</p>
            </div>
        `;
        title.textContent = 'Detail Kode Produksi: ' + (code || '-');
        subtitle.textContent = 'Memuat informasi...';

        const endpoint = '{{ route('sand-casting.production-status.details') }}?production_plan_id=' + encodeURIComponent(planId || code);

        fetch(endpoint, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(function(res) {
            if (!res.ok) {
                throw new Error('HTTP error ' + res.status);
            }
            return res.json();
        })
        .then(function(data) {
            renderSCDetailData(data);
        })
        .catch(function(err) {
            console.error('Failed to load detail:', err);
            content.innerHTML = `
                <div class="text-center py-12 text-rose-500">
                    <i class="fas fa-exclamation-triangle text-3xl mb-3 block opacity-80"></i>
                    <p class="text-sm font-bold">Gagal memuat detail data fisik.</p>
                    <p class="text-xs text-slate-400 mt-1">Silakan coba beberapa saat lagi.</p>
                </div>
            `;
        });
    }

    function closeSCDetail() {
        const modal = document.getElementById('scDetailModal');
        if (modal) {
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        }
    }

    function renderSCDetailData(data) {
        const title = document.getElementById('scModalTitle');
        const subtitle = document.getElementById('scModalSubtitle');
        const content = document.getElementById('scDetailContent');

        title.textContent = 'Kode: ' + (data.production_code || '-');
        subtitle.textContent = (data.item_name || '-') + ' · ' + (data.customer || '-');

        if (!data.items || data.items.length === 0) {
            content.innerHTML = `
                <div class="bg-slate-50 border border-slate-200 rounded-lg p-4 space-y-3">
                    <div class="flex items-center justify-between text-xs pb-2 border-b border-slate-200">
                        <span class="text-slate-500 font-semibold">Customer:</span>
                        <span class="font-bold text-slate-800">${escapeHtml(data.customer || '-')}</span>
                    </div>
                    <div class="flex items-center justify-between text-xs pb-2 border-b border-slate-200">
                        <span class="text-slate-500 font-semibold">Item:</span>
                        <span class="font-bold text-slate-800">${escapeHtml(data.item_name || '-')}</span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                        <div><span class="text-slate-400">PO Target:</span> <span class="font-bold font-mono">${(data.po_target || 0).toLocaleString('id-ID')}</span></div>
                        <div><span class="text-slate-400">Plan:</span> <span class="font-bold font-mono">${(data.planned_qty || 0).toLocaleString('id-ID')}</span></div>
                    </div>
                </div>
                <div class="text-center py-10 text-slate-500">
                    <i class="fas fa-inbox text-3xl mb-2 block opacity-30"></i>
                    <p class="text-sm font-semibold">Belum ada barcode / KTR terkait Kode Produksi ini.</p>
                </div>
            `;
            return;
        }

        // Summary Card
        let html = `
            <div class="bg-slate-50 border border-slate-200 rounded-lg p-3.5 space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider">Customer</div>
                        <div class="text-xs font-bold text-slate-800">${escapeHtml(data.customer || '-')}</div>
                    </div>
                    <div class="text-right">
                        ${data.status === 'COMPLETED' 
                            ? '<span class="inline-block px-2 py-0.5 rounded text-[9px] font-black bg-emerald-100 text-emerald-800 border border-emerald-300">COMPLETED</span>'
                            : '<span class="inline-block px-2 py-0.5 rounded text-[9px] font-black bg-blue-100 text-blue-800 border border-blue-300">ACTIVE</span>'}
                        ${data.cor_indicator === 'COR' 
                            ? '<span class="inline-block ml-1 px-1.5 py-0.5 rounded text-[9px] font-black bg-amber-100 text-amber-900 border border-amber-300">COR</span>' 
                            : ''}
                    </div>
                </div>
                <div>
                    <div class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider">Item Product</div>
                    <div class="text-xs font-bold text-slate-800">${escapeHtml(data.item_name || '-')}</div>
                </div>
                <div class="grid grid-cols-3 gap-2 text-xs pt-2 border-t border-slate-200">
                    <div>
                        <span class="text-[10px] text-slate-400 block font-semibold">PO Target</span>
                        <span class="font-extrabold font-mono text-slate-900">${(data.po_target || 0).toLocaleString('id-ID')}</span>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-400 block font-semibold">Plan Qty</span>
                        <span class="font-extrabold font-mono text-slate-700">${(data.planned_qty || 0).toLocaleString('id-ID')}</span>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-400 block font-semibold">Total Fisik</span>
                        <span class="font-extrabold font-mono text-emerald-700">${(data.total_physical_qty || 0).toLocaleString('id-ID')} PCS</span>
                    </div>
                </div>
            </div>

            <!-- List Section Header -->
            <div class="flex items-center justify-between pt-1">
                <span class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Produksi Fisik / KTR</span>
                <span class="bg-slate-100 text-slate-700 text-[10px] font-bold px-2 py-0.5 rounded-full border border-slate-200">${data.items.length} Traveler</span>
            </div>

            <!-- List of KTR Cards -->
            <div class="space-y-2.5">
        `;

        const badgeColors = {
            'NETTO': 'bg-amber-100 text-amber-900 border-amber-300',
            'OD': 'bg-blue-100 text-blue-900 border-blue-300',
            'CNC': 'bg-indigo-100 text-indigo-900 border-indigo-300',
            'BOR': 'bg-purple-100 text-purple-900 border-purple-300',
            'QC': 'bg-teal-100 text-teal-900 border-teal-300',
            'GD': 'bg-emerald-100 text-emerald-900 border-emerald-300',
            'COR': 'bg-slate-100 text-slate-800 border-slate-300'
        };

        data.items.forEach(function(item) {
            const badgeClass = badgeColors[item.current_stage_label] || 'bg-slate-100 text-slate-800 border-slate-300';
            html += `
                <div class="border border-slate-200 rounded-lg p-3 bg-white shadow-2xs hover:border-amber-400 transition-colors">
                    <div class="flex items-center justify-between mb-1.5">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-mono font-bold text-xs text-slate-900 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200">
                                <i class="fas fa-fire text-amber-600 text-[9px] mr-0.5"></i>${escapeHtml(item.heat_number)}
                            </span>
                            <span class="font-mono font-bold text-xs text-slate-700">
                                ${escapeHtml(item.traveler_number)}
                            </span>
                        </div>
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-black border tracking-wider ${badgeClass}">
                            ${escapeHtml(item.current_stage_label)}
                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-2 text-xs py-1.5 border-y border-slate-100 bg-slate-50/50 px-2 rounded">
                        <div>
                            <span class="text-[10px] text-slate-400 block font-semibold">Posisi Qty</span>
                            <span class="font-extrabold text-sm text-slate-900 font-mono">${(item.quantity || 0).toLocaleString('id-ID')} <span class="text-[10px] font-normal text-slate-500">PCS</span></span>
                        </div>
                        <div>
                            <span class="text-[10px] text-slate-400 block font-semibold">Hasil Cor</span>
                            <span class="font-bold text-xs text-slate-700 font-mono">${(item.qty_cor_good || 0).toLocaleString('id-ID')} pcs</span>
                        </div>
                        <div>
                            <span class="text-[10px] text-slate-400 block font-semibold">Total Rusak</span>
                            <span class="font-bold text-xs font-mono ${item.defect_qty > 0 ? 'text-rose-600' : 'text-slate-400'}">${(item.defect_qty || 0).toLocaleString('id-ID')} pcs</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-[10px] text-slate-400 pt-1.5">
                        <span>Tgl Cor: <strong class="text-slate-600">${escapeHtml(item.cast_date)}</strong></span>
                        <span>Update: <strong class="text-slate-600">${escapeHtml(item.last_activity_at)}</strong></span>
                    </div>
                </div>
            `;
        });

        html += `</div>`;
        content.innerHTML = html;
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Excel Dropdown Functions (Aligned with Lost Wax)
    const scFilterOptionsEndpoint = @json(route('sand-casting.production-status.filter-options'));
    const scFilterOptionsCache = {};
    const scFilterSelectedState = {
        planning_groups: new Set(@json($planningGroups ?? [])),
        codes: new Set(@json($codes ?? [])),
        products: new Set(@json($products ?? [])),
        customers: new Set(@json($customers ?? []))
    };
    const scFilterDebounceTimers = {};

    function changePerPage(val) {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.set('per_page', val);
        urlParams.delete('page');
        urlParams.delete('print_all');
        window.location.href = window.location.pathname + '?' + urlParams.toString();
    }

    function showDropdown(type, button) {
        closeAllDropdowns();
        const dropdown = document.getElementById(type + '-filter-dropdown');
        if (!dropdown) return;
        dropdown.classList.remove('hidden');

        const rect = button.getBoundingClientRect();
        const dropdownWidth = 256;
        let left = rect.left;
        let top = rect.bottom + 4;

        if (left + dropdownWidth > window.innerWidth) {
            left = window.innerWidth - dropdownWidth - 10;
        }

        dropdown.style.left = left + 'px';
        dropdown.style.top = top + 'px';

        const searchBox = dropdown.querySelector('.filter-search-box');
        const currentTerm = searchBox ? searchBox.value.trim() : '';
        loadScFilterOptions(type, currentTerm);
    }

    function loadScFilterOptions(type, term) {
        const dropdown = document.getElementById(type + '-filter-dropdown');
        const container = dropdown ? dropdown.querySelector('.option-list-container') : null;
        if (!container) return;

        const cacheKey = type + '::' + term.toLowerCase();
        if (scFilterOptionsCache[cacheKey]) {
            renderScFilterOptions(type, container, scFilterOptionsCache[cacheKey]);
            return;
        }

        container.innerHTML = '<div class="text-slate-400 text-[10px] py-2 text-center">Memuat opsi...</div>';

        const params = new URLSearchParams(window.location.search);
        params.set('type', type);
        params.set('term', term);
        params.delete('page');

        fetch(scFilterOptionsEndpoint + '?' + params.toString(), {
            headers: { 'Accept': 'application/json' }
        })
        .then(function(res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function(payload) {
            const opts = Array.isArray(payload.options) ? payload.options : [];
            scFilterOptionsCache[cacheKey] = opts;
            renderScFilterOptions(type, container, opts);
        })
        .catch(function() {
            container.innerHTML = '<div class="text-red-500 text-[10px] py-2 text-center">Gagal memuat opsi.</div>';
        });
    }

    function renderScFilterOptions(type, container, options) {
        const selectedSet = scFilterSelectedState[type] || new Set();
        const merged = [];
        const seen = new Set();

        selectedSet.forEach(function(val) {
            if (!seen.has(val)) {
                seen.add(val);
                merged.push(val);
            }
        });
        options.forEach(function(val) {
            if (!seen.has(val)) {
                seen.add(val);
                merged.push(val);
            }
        });

        container.innerHTML = '';
        if (merged.length === 0) {
            container.innerHTML = '<div class="text-slate-400 text-[10px] py-2 text-center">Tidak ada opsi cocok.</div>';
            return;
        }

        merged.forEach(function(opt) {
            const label = document.createElement('label');
            label.className = 'flex items-start gap-2 cursor-pointer py-0.5 px-1 rounded hover:bg-slate-50 option-item';

            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.value = opt;
            cb.className = 'option-checkbox rounded border-slate-300 text-amber-600 focus:ring-amber-500';
            cb.checked = selectedSet.has(opt);
            cb.addEventListener('change', function() {
                if (this.checked) {
                    selectedSet.add(opt);
                } else {
                    selectedSet.delete(opt);
                }
            });

            const span = document.createElement('span');
            span.className = 'option-text font-mono text-slate-700 break-words leading-tight';
            span.textContent = opt;

            label.appendChild(cb);
            label.appendChild(span);
            container.appendChild(label);
        });
    }

    function closeAllDropdowns() {
        document.querySelectorAll('.filter-dropdown-menu').forEach(function(menu) {
            menu.classList.add('hidden');
        });
    }

    function filterDropdownOptions(type, query) {
        if (scFilterDebounceTimers[type]) {
            clearTimeout(scFilterDebounceTimers[type]);
        }
        scFilterDebounceTimers[type] = setTimeout(function() {
            loadScFilterOptions(type, (query || '').trim());
        }, 250);
    }

    function toggleSelectAll(type, checked) {
        const dropdown = document.getElementById(type + '-filter-dropdown');
        if (!dropdown) return;
        const selectedSet = scFilterSelectedState[type] || new Set();
        dropdown.querySelectorAll('.option-checkbox').forEach(function(cb) {
            cb.checked = checked;
            if (checked) {
                selectedSet.add(cb.value);
            } else {
                selectedSet.delete(cb.value);
            }
        });
    }

    function clearAllOptions(type) {
        const dropdown = document.getElementById(type + '-filter-dropdown');
        if (!dropdown) return;
        const selectedSet = scFilterSelectedState[type] || new Set();
        selectedSet.clear();
        dropdown.querySelectorAll('.option-checkbox').forEach(function(cb) {
            cb.checked = false;
        });
        const selectAll = dropdown.querySelector('.select-all-checkbox');
        if (selectAll) selectAll.checked = false;
    }

    function applyFilter(type) {
        const selectedSet = scFilterSelectedState[type] || new Set();
        const checkedValues = Array.from(selectedSet);

        const urlParams = new URLSearchParams(window.location.search);
        urlParams.delete('page');
        urlParams.delete(type + '[]');
        urlParams.delete(type);

        if (type === 'planning_groups') { urlParams.delete('planning_group'); urlParams.delete('plan_titles'); urlParams.delete('plan_title'); urlParams.delete('title'); }
        if (type === 'codes') { urlParams.delete('production_code'); urlParams.delete('code'); }
        if (type === 'products') { urlParams.delete('product'); urlParams.delete('item_names'); urlParams.delete('item_name'); }
        if (type === 'customers') { urlParams.delete('customer'); }

        checkedValues.forEach(function(val) {
            urlParams.append(type + '[]', val);
        });

        window.location.href = window.location.pathname + '?' + urlParams.toString();
    }

    function removeFilterValue(type, value) {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.delete('page'); // Reset to page 1 on filter removal
        const values = urlParams.getAll(type + '[]');
        urlParams.delete(type + '[]');
        urlParams.delete(type);

        if (type === 'planning_groups') { urlParams.delete('planning_group'); urlParams.delete('plan_titles'); urlParams.delete('plan_title'); urlParams.delete('title'); }
        if (type === 'codes') { urlParams.delete('production_code'); urlParams.delete('code'); }
        if (type === 'products') { urlParams.delete('product'); urlParams.delete('item_names'); urlParams.delete('item_name'); }
        if (type === 'customers') { urlParams.delete('customer'); }

        values.forEach(function(val) {
            if (val !== value) {
                urlParams.append(type + '[]', val);
            }
        });

        window.location.href = window.location.pathname + '?' + urlParams.toString();
    }

    function clearGlobalSearch() {
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.delete('page');
        urlParams.delete('search');
        window.location.href = window.location.pathname + '?' + urlParams.toString();
    }
</script>
@endsection

