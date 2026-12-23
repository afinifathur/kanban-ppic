@extends('layouts.app')

@section('top_bar')
    <div class="flex items-center justify-between w-full">
        <div>
            <h1 class="text-lg font-bold text-slate-800 leading-tight">LOST WAX &mdash; PRODUCTION STATUS</h1>
            <p class="text-gray-500 text-[10px]">Posisi produksi per Kode Produksi / Work Order</p>
        </div>
        <div class="flex items-center gap-2 no-print">
            @if(!empty($printAll))
                <a href="{{ route('lost-wax.production-status', array_merge(request()->except(['print_all', 'page']))) }}"
                    class="text-xs bg-amber-100 border border-amber-300 hover:bg-amber-200 text-amber-800 font-bold py-1.5 px-3 rounded">
                    <i class="fas fa-arrow-left mr-1"></i> Kembali ke Pagination ({{ $totalCount }} Total)
                </a>
            @else
                <a href="{{ route('lost-wax.production-status', array_merge(request()->except('page'), ['print_all' => 1])) }}"
                    class="text-xs bg-slate-100 border border-slate-300 hover:bg-slate-200 text-slate-700 font-bold py-1.5 px-3 rounded"
                    title="Tampilkan seluruh baris hasil filter untuk dicetak">
                    <i class="fas fa-print mr-1"></i> Print Semua
                </a>
            @endif
            <button onclick="window.print()"
                class="text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded">
                <i class="fas fa-print mr-1"></i> Print
            </button>
            <a href="{{ route('lost-wax.production-status.export', request()->query()) }}"
                class="text-xs bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-1.5 px-3 rounded">
                <i class="fas fa-file-excel mr-1"></i> XLSX
            </a>
        </div>
    </div>
@endsection

@section('content')
    <style>
        .compact-th {
            padding: 5px 4px !important;
            font-size: 9.5px !important;
            font-weight: 700 !important;
            line-height: 1.15;
            vertical-align: middle;
            text-align: center;
            letter-spacing: 0.02em;
        }
        .compact-td {
            padding: 4.5px 4px !important;
            font-size: 10px !important;
            line-height: 1.15;
            vertical-align: middle;
        }
        .prod-name-cell {
            max-width: 190px;
            white-space: normal;
            word-wrap: break-word;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            line-height: 1.15;
        }

        @media screen {
            .cell-layer-active { background: #ecfdf5; color: #065f46; font-weight: 700; }
            .cell-oven { background: #ccfbf1; color: #0f766e; font-weight: 700; }
            #prodStatusTable thead {
                position: sticky;
                top: 0;
                z-index: 20;
            }
            #prodStatusTable thead th {
                position: sticky;
                top: 0;
                z-index: 20;
                background-color: #0f172a !important;
                box-shadow: inset 0 -1px 0 #334155;
            }
            #prodStatusTable thead th:first-child { z-index: 25; }
            .print-only-header { display: none; }
        }

        @media print {
            .table-scroll-container {
                overflow: visible !important;
                max-height: none !important;
                height: auto !important;
            }
            .print-only-header { display: block !important; }

            html, body {
                display: block !important;
                width: auto !important;
                height: auto !important;
                min-height: 0 !important;
                overflow: visible !important;
                margin: 0 !important;
                padding: 0 !important;
                background: white !important;
                flex-direction: row !important;
                font-family: Arial, Helvetica, sans-serif !important;
            }
            body { display: block !important; }

            body > aside { display: none !important; }
            body > main { display: block !important; width: 100% !important; max-width: none !important; overflow: visible !important; flex: none !important; }
            body > main > header { display: none !important; }
            body > main > div { display: block !important; overflow: visible !important; padding: 0 !important; margin: 0 !important; flex: none !important; width: 100% !important; }
            body > main > div > div { display: block !important; overflow: visible !important; padding: 0 !important; margin: 0 !important; }

            .sticky { position: static !important; }
            .fixed { position: static !important; }
            .rounded-lg, .rounded-xl, .rounded-sm { border-radius: 0 !important; }
            .shadow-sm, .shadow-xl, .shadow { box-shadow: none !important; }
            .border, .border-slate-200, .border-slate-300 { border: none !important; }
            .divide-y { border: none !important; }
            .no-print { display: none !important; }

            .print-header { 
                text-align: left;
                margin-bottom: 3.5mm; 
                padding-bottom: 2mm;
                border-bottom: 1.5px solid #0f172a;
                font-family: Arial, Helvetica, sans-serif !important; 
            }
            .print-header .company { 
                font-size: 9px; 
                font-weight: 700; 
                letter-spacing: 0.08em; 
                color: #475569; 
                text-transform: uppercase;
                margin: 0; 
            }
            .print-header .title { 
                font-size: 14px; 
                font-weight: 800; 
                letter-spacing: -0.01em; 
                color: #0f172a; 
                margin: 1mm 0 0.5mm 0; 
            }
            .print-header .subtitle { 
                font-size: 8.5px; 
                color: #64748b; 
                margin: 0; 
            }
            .print-header .meta { 
                font-size: 8px; 
                color: #334155; 
                background: #f8fafc;
                padding: 1.5mm 2.5mm;
                border: 0.5px solid #cbd5e1;
                border-radius: 2px;
                margin-top: 1.5mm;
                line-height: 1.3;
            }

            #prodStatusTable {
                width: 100% !important;
                border-collapse: collapse !important;
                font-size: 8px !important;
                table-layout: fixed !important;
                font-family: Arial, Helvetica, sans-serif !important;
                white-space: normal !important;
            }
            #prodStatusTable th, #prodStatusTable td {
                border: 0.5px solid #64748b !important;
                padding: 2.5px 1.5px !important;
                text-align: center !important;
                vertical-align: middle !important;
                font-size: 8px !important;
                line-height: 1.15 !important;
                min-width: 0 !important;
            }
            #prodStatusTable th {
                background: #0f172a !important;
                color: #ffffff !important;
                font-weight: 800 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                letter-spacing: 0.01em !important;
            }
            #prodStatusTable tbody tr:nth-child(even) {
                background-color: #f8fafc !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            #prodStatusTable td:nth-child(1),
            #prodStatusTable th:nth-child(1) { width: 22mm !important; text-align: left !important; }
            #prodStatusTable td:nth-child(2),
            #prodStatusTable th:nth-child(2) { width: 48mm !important; text-align: left !important; }
            #prodStatusTable th:nth-child(3) { width: 9mm !important; }
            #prodStatusTable th:nth-child(4) { width: 10mm !important; }
            #prodStatusTable th:nth-child(5) { width: 10mm !important; }
            #prodStatusTable th:nth-child(6) { width: 11mm !important; }
            #prodStatusTable th:nth-child(7) { width: 9mm !important; }
            #prodStatusTable th:nth-child(8) { width: 7mm !important; }
            #prodStatusTable th:nth-child(9) { width: 4.5mm !important; }
            #prodStatusTable th:nth-child(10) { width: 7mm !important; }
            #prodStatusTable th:nth-child(11) { width: 4.5mm !important; }
            #prodStatusTable th:nth-child(12),
            #prodStatusTable th:nth-child(14),
            #prodStatusTable th:nth-child(16),
            #prodStatusTable th:nth-child(18),
            #prodStatusTable th:nth-child(20),
            #prodStatusTable th:nth-child(22),
            #prodStatusTable th:nth-child(24) { width: 6.5mm !important; }
            #prodStatusTable th:nth-child(13),
            #prodStatusTable th:nth-child(15),
            #prodStatusTable th:nth-child(17),
            #prodStatusTable th:nth-child(19),
            #prodStatusTable th:nth-child(21),
            #prodStatusTable th:nth-child(23),
            #prodStatusTable th:nth-child(25),
            #prodStatusTable th:nth-child(27) { width: 4.5mm !important; }
            #prodStatusTable th:nth-child(26) { width: 7mm !important; }
            #prodStatusTable th:nth-child(28) { width: 9.5mm !important; }
            #prodStatusTable th:nth-child(29) { width: 9.5mm !important; }
            #prodStatusTable th:nth-child(30) { width: 14mm !important; }
            #prodStatusTable .prod-name-cell {
                max-width: none !important;
                max-height: 2.3em;
                line-height: 1.15;
            }
            .cell-layer-active {
                background: #ecfdf5 !important;
                color: #065f46 !important;
                font-weight: 700 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .cell-oven {
                background: #ccfbf1 !important;
                color: #0f766e !important;
                font-weight: 700 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .ps-cell-total {
                font-weight: 800 !important;
                background: #f1f5f9 !important;
                color: #0f172a !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .ps-cell-green { 
                background: #ecfdf5 !important;
                color: #065f46 !important;
                font-weight: 700;
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact; 
            }
            .ps-cell-oven { 
                background: #ccfbf1 !important;
                color: #0f766e !important;
                font-weight: 700;
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact; 
            }
            .ps-cell-red { 
                background: #fee2e2 !important;
                color: #dc2626 !important;
                font-weight: 800;
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact; 
            }
            .ps-cell-siap-cor {
                background: #e0e7ff !important;
                color: #3730a3 !important;
                font-weight: 700;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .ps-cell-cor {
                background: #ffedd5 !important;
                color: #9a3412 !important;
                font-weight: 700;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .ps-status-cell {
                padding: 1px 1px !important;
                text-align: center !important;
                vertical-align: middle !important;
                white-space: nowrap !important;
            }
            .ps-badge {
                display: inline-block;
                padding: 1.5px 3.5px;
                font-size: 7.5px;
                font-weight: 800;
                line-height: 1;
                border-radius: 2.5px;
                text-align: center;
                letter-spacing: 0.02em;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .ps-badge-active {
                background: #dbeafe !important;
                color: #1e40af !important;
                border: 0.5px solid #93c5fd !important;
            }
            .ps-badge-completed {
                background: #dcfce7 !important;
                color: #166534 !important;
                border: 0.5px solid #86efac !important;
            }
            .ps-badge-closed {
                background: #f1f5f9 !important;
                color: #475569 !important;
                border: 0.5px solid #cbd5e1 !important;
            }
            .ps-badge-cutoff {
                background: #f3e8ff !important;
                color: #6b21a8 !important;
                border: 0.5px solid #d8b4fe !important;
            }
            .ps-badge-normal {
                background: #dcfce7 !important;
                color: #166534 !important;
                border: 0.5px solid #86efac !important;
            }
            .ps-badge-watch {
                background: #fef3c7 !important;
                color: #92400e !important;
                border: 0.5px solid #fde68a !important;
            }
            .ps-badge-kurang {
                background: #ffedd5 !important;
                color: #9a3412 !important;
                border: 0.5px solid #fed7aa !important;
            }

            thead { display: table-header-group !important; }
            tr { break-inside: avoid !important; page-break-inside: avoid !important; }

            @page { size: A4 landscape; margin: 5mm; }
        }
    </style>

    {{-- WEB & PRINT UNIFIED VIEW --}}
    <div class="production-status-web space-y-4">
        <div class="print-only-header print-header">
            <div style="display: flex; justify-content: space-between; align-items: flex-end;">
                <div>
                    <p class="company">PT. PERONI KARYA SENTRA</p>
                    <h1 class="title">LOST WAX &mdash; PRODUCTION STATUS REPORT</h1>
                    <p class="subtitle">Posisi produksi per Kode Produksi / Work Order</p>
                </div>
                <div style="text-align: right; font-size: 8px; color: #475569; line-height: 1.3;">
                    <div>Dicetak: <strong>{{ now()->format('d/m/Y H:i') }}</strong></div>
                    <div>Status Filter: <strong>{{ strtoupper($filter) }}</strong> ({{ count($rows) }} Items)</div>
                </div>
            </div>
            @if($search || !empty($planning_groups) || !empty($codes) || !empty($customers) || !empty($po_numbers) || !empty($aisis))
                <div class="meta">
                    @if($search) Search: <strong>"{{ $search }}"</strong> &nbsp;|&nbsp; @endif
                    @if(!empty($planning_groups)) Kelompok: <strong>{{ implode(', ', $planning_groups) }}</strong> &nbsp;|&nbsp; @endif
                    @if(!empty($codes)) Kode Produksi: <strong>{{ implode(', ', $codes) }}</strong> &nbsp;|&nbsp; @endif
                    @if(!empty($customers)) Customer: <strong>{{ implode(', ', $customers) }}</strong> &nbsp;|&nbsp; @endif
                    @if(!empty($po_numbers)) PO: <strong>{{ implode(', ', $po_numbers) }}</strong> &nbsp;|&nbsp; @endif
                    @if(!empty($aisis)) AISI: <strong>{{ implode(', ', $aisis) }}</strong> @endif
                </div>
            @endif
        </div>

        @if(!empty($printAll))
            <div class="bg-amber-50 border border-amber-300 text-amber-900 rounded-lg px-4 py-2.5 text-xs flex items-center justify-between no-print">
                <div>
                    <i class="fas fa-print mr-1.5"></i>
                    <strong>Mode Print Semua Aktif:</strong> Menampilkan seluruh <strong>{{ count($rows) }}</strong> baris hasil filter tanpa pagination.
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="window.print()" class="bg-amber-600 hover:bg-amber-700 text-white font-bold px-3 py-1 rounded text-xs">
                        Cetak Sekarang
                    </button>
                    <a href="{{ route('lost-wax.production-status', request()->except(['print_all', 'page'])) }}" class="text-amber-800 hover:underline font-semibold">
                        Kembali ke Pagination
                    </a>
                </div>
            </div>
        @endif

        <div class="bg-white rounded-lg shadow-sm border border-slate-200 p-4 no-print">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                {{-- Left: Global Search and Categorical dropdowns --}}
                <div class="flex flex-wrap items-center gap-3 flex-1">
                    <form method="GET" action="{{ route('lost-wax.production-status') }}" id="searchForm" class="w-full sm:w-auto sm:min-w-[280px] relative">
                        <input type="hidden" name="filter" value="{{ $filter }}">
                        @foreach($planning_groups as $pg)<input type="hidden" name="planning_groups[]" value="{{ $pg }}">@endforeach
                        @foreach($codes as $c)<input type="hidden" name="codes[]" value="{{ $c }}">@endforeach
                        @foreach($customers as $cust)<input type="hidden" name="customers[]" value="{{ $cust }}">@endforeach
                        @foreach($po_numbers as $po)<input type="hidden" name="po_numbers[]" value="{{ $po }}">@endforeach
                        @foreach($aisis as $a)<input type="hidden" name="aisis[]" value="{{ $a }}">@endforeach

                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                        <input type="text" name="search" value="{{ $search }}"
                            placeholder="Search Kode / Product / PO..."
                            class="w-full pl-9 pr-3 py-1.5 rounded-lg border border-slate-300 text-xs focus:border-amber-500 focus:ring-amber-500 bg-white">
                    </form>

                    {{-- Kelompok Perencanaan Filter Trigger --}}
                    <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($planning_groups) ? 'border-amber-500 text-amber-700 bg-amber-50/20' : '' }}" data-filter-type="planning_groups">
                        <i class="fas fa-clipboard-list"></i> Kelompok
                        @if(!empty($planning_groups)) <span class="bg-amber-100 text-amber-800 text-[9px] px-1 rounded-full">{{ count($planning_groups) }}</span> @endif
                        <i class="fas fa-chevron-down text-[9px]"></i>
                    </button>

                    {{-- Kode Produksi Filter Trigger --}}
                    <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($codes) ? 'border-amber-500 text-amber-700 bg-amber-50/20' : '' }}" data-filter-type="codes">
                        <i class="fas fa-barcode"></i> Kode Produksi
                        @if(!empty($codes)) <span class="bg-amber-100 text-amber-800 text-[9px] px-1 rounded-full">{{ count($codes) }}</span> @endif
                        <i class="fas fa-chevron-down text-[9px]"></i>
                    </button>

                    {{-- Customer Filter Trigger --}}
                    <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($customers) ? 'border-amber-500 text-amber-700 bg-amber-50/20' : '' }}" data-filter-type="customers">
                        <i class="fas fa-user-tie"></i> Customer
                        @if(!empty($customers)) <span class="bg-amber-100 text-amber-800 text-[9px] px-1 rounded-full">{{ count($customers) }}</span> @endif
                        <i class="fas fa-chevron-down text-[9px]"></i>
                    </button>

                    {{-- PO Filter Trigger --}}
                    <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($po_numbers) ? 'border-amber-500 text-amber-700 bg-amber-50/20' : '' }}" data-filter-type="po_numbers">
                        <i class="fas fa-file-invoice"></i> PO
                        @if(!empty($po_numbers)) <span class="bg-amber-100 text-amber-800 text-[9px] px-1 rounded-full">{{ count($po_numbers) }}</span> @endif
                        <i class="fas fa-chevron-down text-[9px]"></i>
                    </button>

                    {{-- AISI Filter Trigger --}}
                    <button type="button" class="filter-dropdown-trigger text-xs bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold py-1.5 px-3 rounded-lg flex items-center gap-1.5 {{ !empty($aisis) ? 'border-amber-500 text-amber-700 bg-amber-50/20' : '' }}" data-filter-type="aisis">
                        <i class="fas fa-cog"></i> AISI
                        @if(!empty($aisis)) <span class="bg-amber-100 text-amber-800 text-[9px] px-1 rounded-full">{{ count($aisis) }}</span> @endif
                        <i class="fas fa-chevron-down text-[9px]"></i>
                    </button>
                </div>

                {{-- Right: Status Tabs --}}
                <div class="flex gap-1 bg-slate-100 rounded-lg p-1 self-start md:self-auto">
                    <a href="{{ route('lost-wax.production-status', array_merge(request()->except('page'), ['filter' => 'active'])) }}" 
                       class="px-3 py-1 rounded-md text-[10px] font-bold flex items-center gap-1 {{ $filter==='active' ? 'bg-amber-500 text-white' : 'text-slate-600 hover:bg-slate-200' }}">
                        <span>ACTIVE</span>
                        <span class="bg-white/20 text-[9px] px-1 rounded-full">{{ $activeCount }}</span>
                    </a>
                    <a href="{{ route('lost-wax.production-status', array_merge(request()->except('page'), ['filter' => 'completed'])) }}" 
                       class="px-3 py-1 rounded-md text-[10px] font-bold flex items-center gap-1 {{ $filter==='completed' ? 'bg-emerald-500 text-white' : 'text-slate-600 hover:bg-slate-200' }}">
                        <span>COMPLETED</span>
                        <span class="bg-white/20 text-[9px] px-1 rounded-full">{{ $completedCount }}</span>
                    </a>
                    <a href="{{ route('lost-wax.production-status', array_merge(request()->except('page'), ['filter' => 'all'])) }}" 
                       class="px-3 py-1 rounded-md text-[10px] font-bold flex items-center gap-1 {{ $filter==='all' ? 'bg-slate-600 text-white' : 'text-slate-600 hover:bg-slate-200' }}">
                        <span>ALL</span>
                        <span class="bg-white/20 text-[9px] px-1 rounded-full">{{ $totalCount }}</span>
                    </a>
                </div>
            </div>
        </div>

        {{-- Active Filters Indicators --}}
        @if(!empty($planning_groups) || !empty($codes) || !empty($customers) || !empty($po_numbers) || !empty($aisis) || $search !== '')
            <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-600 bg-slate-50 border border-slate-200 p-2 rounded-lg no-print">
                <span class="font-semibold mr-1">Active Filters:</span>
                
                @if($search !== '')
                    <span class="inline-flex items-center gap-1 bg-slate-200 text-slate-700 px-2.5 py-0.5 rounded-full font-medium">
                        Search: "{{ $search }}"
                        <button type="button" class="hover:text-red-500 font-bold ml-1 text-slate-500" onclick="clearGlobalSearch()">&times;</button>
                    </span>
                @endif

                @foreach($planning_groups as $pg)
                    <span class="inline-flex items-center gap-1 bg-indigo-100 text-indigo-800 px-2.5 py-0.5 rounded-full font-medium">
                        Kelompok: {{ $pg }}
                        <button type="button" class="hover:text-red-500 font-bold ml-1 text-indigo-700" onclick="removeFilterValue('planning_groups', '{{ $pg }}')">&times;</button>
                    </span>
                @endforeach

                @foreach($codes as $c)
                    <span class="inline-flex items-center gap-1 bg-amber-100 text-amber-800 px-2.5 py-0.5 rounded-full font-mono font-medium">
                        Code: {{ $c }}
                        <button type="button" class="hover:text-red-500 font-bold ml-1 text-amber-700" onclick="removeFilterValue('codes', '{{ $c }}')">&times;</button>
                    </span>
                @endforeach

                @foreach($customers as $cust)
                    <span class="inline-flex items-center gap-1 bg-blue-100 text-blue-800 px-2.5 py-0.5 rounded-full font-medium">
                        Customer: {{ $cust }}
                        <button type="button" class="hover:text-red-500 font-bold ml-1 text-blue-700" onclick="removeFilterValue('customers', '{{ $cust }}')">&times;</button>
                    </span>
                @endforeach

                @foreach($po_numbers as $po)
                    <span class="inline-flex items-center gap-1 bg-indigo-100 text-indigo-800 px-2.5 py-0.5 rounded-full font-mono font-medium">
                        PO: {{ $po }}
                        <button type="button" class="hover:text-red-500 font-bold ml-1 text-indigo-700" onclick="removeFilterValue('po_numbers', '{{ $po }}')">&times;</button>
                    </span>
                @endforeach

                @foreach($aisis as $a)
                    <span class="inline-flex items-center gap-1 bg-teal-100 text-teal-800 px-2.5 py-0.5 rounded-full font-mono font-medium">
                        AISI: {{ $a }}
                        <button type="button" class="hover:text-red-500 font-bold ml-1 text-teal-700" onclick="removeFilterValue('aisis', '{{ $a }}')">&times;</button>
                    </span>
                @endforeach

                <a href="{{ route('lost-wax.production-status', ['filter' => $filter]) }}" class="text-blue-600 hover:underline font-semibold ml-2">Clear All</a>
            </div>
        @endif

        <div class="bg-white rounded-lg shadow-sm border border-slate-200 overflow-hidden">
            <div class="table-scroll-container overflow-y-auto overflow-x-auto" style="max-height: calc(100vh - 230px); min-height: 400px;">
                <table class="w-full text-[10px] whitespace-nowrap border-collapse" id="prodStatusTable">
                    <thead class="sticky top-0 z-20 bg-slate-800 text-white shadow-xs">
                        <tr class="bg-slate-800 text-white">
                            <th class="compact-th text-left min-w-[58px] relative">
                                <div class="flex items-center justify-between">
                                    <span>Kode Produksi</span>
                                    <button type="button" class="filter-dropdown-trigger text-slate-400 hover:text-white ml-1 p-0.5 rounded no-print" data-filter-type="codes">
                                        <i class="fas fa-filter text-[9px] {{ !empty($codes) ? 'text-amber-400' : '' }}"></i>
                                    </button>
                                </div>
                            </th>
                            <th class="compact-th text-left min-w-[170px] max-w-[190px]">Product Name</th>
                            <th class="compact-th text-left min-w-[45px] relative">
                                <div class="flex items-center justify-between">
                                    <span>AISI</span>
                                    <button type="button" class="filter-dropdown-trigger text-slate-400 hover:text-white ml-1 p-0.5 rounded no-print" data-filter-type="aisis">
                                        <i class="fas fa-filter text-[9px] {{ !empty($aisis) ? 'text-amber-400' : '' }}"></i>
                                    </button>
                                </div>
                            </th>
                            <th class="compact-th text-right min-w-[42px]">PO Qty</th>
                            <th class="compact-th text-right min-w-[45px]">Plan Qty</th>
                            <th class="compact-th text-center min-w-[45px]" title="Total Terdistribusi">Total</th>
                            <th class="compact-th text-center min-w-[45px]">Tot Rsk</th>
                            
                            <!-- Cetak/Rangkai flow columns -->
                            <th class="compact-th text-center min-w-[32px]">CTK</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            <th class="compact-th text-center min-w-[32px]">RGKI</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            
                            <!-- Coating flow columns -->
                            <th class="compact-th text-center min-w-[30px]">L1</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            <th class="compact-th text-center min-w-[30px]">L2</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            <th class="compact-th text-center min-w-[30px]">L3</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            <th class="compact-th text-center min-w-[30px]">L4</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            <th class="compact-th text-center min-w-[30px]">L5</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            <th class="compact-th text-center min-w-[30px]">L6</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            <th class="compact-th text-center min-w-[30px]">L7</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>
                            <th class="compact-th text-center min-w-[38px]">Oven</th>
                            <th class="compact-th text-center text-slate-400 min-w-[20px]">R</th>

                            <!-- Final stage flow columns -->
                            <th class="compact-th text-center min-w-[45px] bg-slate-700/80">Siap Cor</th>
                            <th class="compact-th text-center min-w-[45px] bg-amber-700/80">Cor</th>

                            <!-- Statuses -->
                            <th class="compact-th text-center min-w-[70px]">Kecukupan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($rows as $row)
                            <tr class="hover:bg-slate-50/80 cursor-pointer transition-colors" 
                                data-source-type="{{ $row['source_type'] }}" 
                                data-source-id="{{ $row['source_id'] }}">
                                <td class="compact-td font-mono font-bold text-slate-800">
                                    <div class="flex items-center gap-1.5">
                                        <a href="#" class="hover:text-amber-600 et-detail-link" 
                                            data-source-type="{{ $row['source_type'] }}" 
                                            data-source-id="{{ $row['source_id'] }}">{{ $row['code'] }}</a>
                                        @if(!empty($row['has_anomaly']))
                                            <span class="inline-flex items-center text-amber-500 hover:text-amber-600 cursor-help" 
                                                  title="Peringatan Anomali: {{ $row['anomaly_message'] ?? 'Terdapat pohon dengan stage atau status tidak dikenal' }}">
                                                <i class="fas fa-exclamation-triangle text-xs text-amber-500"></i>
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="compact-td text-slate-700">
                                    <div class="prod-name-cell" title="{{ $row['product_name'] }}">{{ $row['product_name'] }}</div>
                                </td>
                                <td class="compact-td text-slate-600">{{ $row['aisi'] }}</td>
                                <td class="compact-td text-right font-mono text-slate-700">{{ $row['po_quantity'] !== null && $row['po_quantity'] > 0 ? number_format($row['po_quantity'], 0, ',', '.') : '-' }}</td>
                                <td class="compact-td text-right font-mono text-slate-700">{{ $row['planned_qty'] > 0 ? number_format($row['planned_qty'], 0, ',', '.') : '-' }}</td>
                                <td class="compact-td text-center font-mono font-bold {{ $row['total_lap']>0?'text-slate-900 bg-slate-50/70':'text-slate-400' }}">{{ $row['total_lap'] > 0 ? $row['total_lap'] : '-' }}</td>
                                <td class="compact-td text-center font-mono {{ $row['overall_defect']>0?'text-red-600 font-bold bg-red-50/30':'text-slate-400' }}">{{ $row['overall_defect'] > 0 ? $row['overall_defect'] : '-' }}</td>
                                
                                <!-- CTK & R after CTK -->
                                <td class="compact-td text-center font-mono {{ $row['ctk_display']>0?'cell-layer-active':'text-slate-400' }}">
                                    @if($row['ctk_display'] > 0)
                                        {{ $row['ctk_display'] }}
                                    @elseif(($row['initial_stage_badge'] ?? null) === 'CTK')
                                        <span class="px-1 py-0.5 rounded text-[9px] font-black bg-amber-100 text-amber-800 border border-amber-300" title="Belum ada Print Order (posisi awal CTK)">CTK</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="compact-td text-center font-mono {{ $row['r_ctk_display']>0?'font-bold text-red-600 bg-red-50/50':'text-slate-400' }}">{{ $row['r_ctk_display'] > 0 ? $row['r_ctk_display'] : '-' }}</td>
                                
                                <!-- RGKI & R after RGKI -->
                                <td class="compact-td text-center font-mono {{ $row['rgki_display']>0?'cell-layer-active':'text-slate-400' }}">{{ $row['rgki_display'] > 0 ? $row['rgki_display'] : '-' }}</td>
                                <td class="compact-td text-center font-mono {{ $row['r_rgki_display']>0?'font-bold text-red-600 bg-red-50/50':'text-slate-400' }}">{{ $row['r_rgki_display'] > 0 ? $row['r_rgki_display'] : '-' }}</td>
                                
                                <!-- L1 - L7 with R defect indicators -->
                                @foreach(['layer_1','layer_2','layer_3','layer_4','layer_5','layer_6','layer_7'] as $s)
                                    <td class="compact-td text-center font-mono {{ $row[$s]>0?'cell-layer-active':'text-slate-400' }}">{{ $row[$s] > 0 ? $row[$s] : '-' }}</td>
                                    @php $rVal = $row['r_' . $s] ?? 0; @endphp
                                    <td class="compact-td text-center font-mono {{ $rVal > 0 ? 'font-bold text-red-600 bg-red-50/50' : 'text-slate-400' }}">{{ $rVal > 0 ? $rVal : '-' }}</td>
                                @endforeach
                                
                                <td class="compact-td text-center font-mono {{ $row['oven_qty']>0?'cell-oven':'text-slate-400' }}">{{ $row['oven_qty'] > 0 ? $row['oven_qty'] : '-' }}</td>
                                @php
                                    $rOven = (int) ($row['r_oven'] ?? 0);
                                    $rOvenPre = (int) ($row['r_oven_pre_siap_cor'] ?? $rOven);
                                    $rOvenPost = (int) ($row['r_oven_post_siap_cor'] ?? 0);
                                    $rOvenTitle = $rOven > 0
                                        ? "Total Rusak Oven: {$rOven} pcs (Pra-Siap Cor: {$rOvenPre} pcs | Pasca-Siap Cor: {$rOvenPost} pcs)"
                                        : '';
                                @endphp
                                <td class="compact-td text-center font-mono {{ $rOven > 0 ? 'font-bold text-red-600 bg-red-50/50' : 'text-slate-400' }}" @if($rOvenTitle) title="{{ $rOvenTitle }}" @endif>{{ $rOven > 0 ? $rOven : '-' }}</td>
                                
                                <!-- Siap Cor & Cor -->
                                @php
                                    $siapCorActive = (int) ($row['siap_cor_qty'] ?? 0);
                                    $siapCorHist = (int) ($row['siap_cor_historical_qty'] ?? 0);
                                    $siapCorScan = $row['siap_cor_scanned_qty'] ?? null;
                                    $siapCorTitle = ($siapCorActive > 0 || $siapCorHist > 0)
                                        ? "Siap Cor Aktif: {$siapCorActive} pcs | Siap Cor Historis: {$siapCorHist} pcs" . ($siapCorScan !== null ? " | Snapshot Scan Awal: {$siapCorScan} pcs" : '')
                                        : '';
                                @endphp
                                <td class="compact-td text-center font-mono {{ $siapCorActive > 0 ? 'font-bold text-sky-800 bg-sky-50/70' : 'text-slate-400' }}" @if($siapCorTitle) title="{{ $siapCorTitle }}" @endif>
                                    <div>{{ $siapCorActive > 0 ? $siapCorActive : '-' }}</div>
                                    @if($siapCorHist > 0 && $siapCorHist !== $siapCorActive)
                                        <div class="text-[8px] font-normal text-slate-500 leading-tight">Hist: {{ $siapCorHist }}</div>
                                    @endif
                                </td>
                                <td class="compact-td text-center font-mono {{ ($row['cor_qty'] ?? 0) > 0 ? 'font-bold text-amber-900 bg-amber-100/60' : 'text-slate-400' }}">
                                    {{ ($row['cor_qty'] ?? 0) > 0 ? $row['cor_qty'] : '-' }}
                                </td>

                                <!-- Kecukupan -->
                                <td class="compact-td text-center whitespace-nowrap">
                                    @php
                                        $qStat = $row['quality_status'] ?? 'WATCH';
                                    @endphp
                                    @if($qStat === 'NORMAL')
                                        <span class="inline-block px-2 py-0.5 rounded-md font-extrabold text-[9px] bg-emerald-100 text-emerald-800 border border-emerald-300" title="Target internal (Plan) sudah terlampaui">
                                            NORMAL
                                        </span>
                                    @elseif($qStat === 'WATCH')
                                        <span class="inline-block px-2 py-0.5 rounded-md font-extrabold text-[9px] bg-amber-100 text-amber-800 border border-amber-300" title="Customer PO aman / terpenuhi, target Plan belum terlampaui">
                                            WATCH
                                        </span>
                                    @elseif($qStat === 'KURANG')
                                        <span class="inline-block px-2 py-0.5 rounded-md font-extrabold text-[9px] bg-orange-100 text-orange-800 border border-orange-300" title="Shortage! Kuantitas Net Good belum mencukupi kebutuhan PO">
                                            KURANG
                                        </span>
                                    @else
                                        <span class="inline-block px-2 py-0.5 rounded-md font-extrabold text-[9px] bg-amber-100 text-amber-800 border border-amber-300">
                                            {{ $qStat }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="30" class="px-6 py-12 text-center text-slate-500"><i class="fas fa-inbox text-3xl mb-2 block opacity-30"></i>Tidak ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-slate-500 no-print">
            <div>
                @if(!empty($paginator))
                    Menampilkan <strong>{{ $paginator->firstItem() ?? 0 }}&ndash;{{ $paginator->lastItem() ?? 0 }}</strong> dari <strong>{{ $paginator->total() }}</strong> Kode Produksi
                    (Halaman {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }})
                @else
                    {{ count($rows) }} Kode Produksi ditampilkan.
                @endif
                @if($search) &middot; Filter: <strong>"{{ $search }}"</strong> @endif
                @if(!empty($planning_groups)) &middot; Kelompok: <strong>{{ implode(', ', $planning_groups) }}</strong> @endif
                @if(!empty($codes)) &middot; Kode Produksi: <strong>{{ implode(', ', $codes) }}</strong> @endif
                @if(!empty($customers)) &middot; Customer: <strong>{{ implode(', ', $customers) }}</strong> @endif
                @if(!empty($po_numbers)) &middot; PO: <strong>{{ implode(', ', $po_numbers) }}</strong> @endif
                @if(!empty($aisis)) &middot; AISI: <strong>{{ implode(', ', $aisis) }}</strong> @endif
                &middot; Status: <strong>{{ strtoupper($filter) }}</strong>
            </div>
            @if(!empty($paginator) && $paginator->hasPages())
                <div>
                    {!! $paginator->links() !!}
                </div>
            @endif
        </div>
    </div>

    {{-- Dynamic Excel Dropdowns --}}
    @foreach(['planning_groups' => ['title' => 'Filter Kelompok Perencanaan', 'active' => $planning_groups],
              'codes' => ['title' => 'Filter Kode Produksi', 'active' => $codes], 
              'customers' => ['title' => 'Filter Customer', 'active' => $customers],
              'po_numbers' => ['title' => 'Filter PO Number', 'active' => $po_numbers],
              'aisis' => ['title' => 'Filter AISI', 'active' => $aisis]] as $type => $conf)
        <div id="{{ $type }}-filter-dropdown" class="filter-dropdown-menu fixed hidden z-50 bg-white border border-slate-300 rounded-lg shadow-xl p-3 w-60 text-slate-800 text-[11px] no-print" data-active='@json($conf['active'])'>
            <div class="flex items-center justify-between pb-1.5 mb-1.5 border-b border-slate-100">
                <span class="font-bold text-slate-700">{{ $conf['title'] }}</span>
                <button type="button" class="text-slate-400 hover:text-slate-600 font-bold text-sm leading-none" onclick="closeAllDropdowns()">&times;</button>
            </div>
            <div class="mb-2">
                <input type="text" placeholder="Cari..." class="w-full px-2 py-1 border border-slate-300 rounded text-[11px] filter-search-box focus:border-amber-500 focus:ring-amber-500" oninput="filterDropdownOptions('{{ $type }}', this.value)">
            </div>
            <div class="mb-2 flex items-center justify-between">
                <label class="flex items-center gap-1.5 cursor-pointer font-semibold text-slate-600">
                    <input type="checkbox" class="select-all-checkbox rounded border-slate-300 text-amber-600 focus:ring-amber-500" onchange="toggleSelectAll('{{ $type }}', this.checked)">
                    <span>(Select All)</span>
                </label>
                <button type="button" class="text-blue-600 hover:underline" onclick="clearAllOptions('{{ $type }}')">Clear</button>
            </div>
            <div class="max-h-40 overflow-y-auto space-y-0.5 border-t border-b border-slate-100 py-1.5 option-list-container">
                <div class="text-slate-400 text-[10px] py-2 text-center">Memuat opsi...</div>
            </div>
            <div class="flex justify-end gap-1.5 pt-2">
                <button type="button" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 rounded font-semibold text-[10px] text-slate-700" onclick="closeAllDropdowns()">Cancel</button>
                <button type="button" class="px-2.5 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded font-semibold text-[10px]" onclick="applyFilter('{{ $type }}')">Apply</button>
            </div>
        </div>
    @endforeach

    {{-- Detail Modal --}}
    <div id="etDetailModal" class="fixed inset-0 z-50 hidden no-print" style="background:rgba(0,0,0,0.5)">
        <div class="absolute right-0 top-0 h-full w-full max-w-lg bg-white shadow-2xl overflow-y-auto">
            <div class="sticky top-0 bg-slate-800 text-white px-5 py-4 flex items-center justify-between z-10">
                <div><h3 class="font-bold text-sm" id="modalTitle">Detail Kode Produksi</h3><p class="text-xs text-slate-400" id="modalSubtitle"></p></div>
                <button onclick="closeETDetail()" class="text-white hover:text-slate-300 text-xl leading-none">&times;</button>
            </div>
            <div id="etDetailContent" class="p-5"><div class="text-center py-8 text-slate-500"><i class="fas fa-spinner fa-spin text-2xl"></i></div></div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded',function(){
            document.querySelectorAll('.et-detail-link').forEach(function(l){
                l.addEventListener('click',function(e){
                    e.preventDefault();
                    openETDetail(this.dataset.sourceType, this.dataset.sourceId);
                });
            });
            document.querySelectorAll('#prodStatusTable tbody tr').forEach(function(r){
                r.addEventListener('click',function(e){
                    if(e.target.tagName !== 'A' && !e.target.closest('a') && !e.target.closest('input') && !e.target.closest('button')) {
                        openETDetail(this.dataset.sourceType, this.dataset.sourceId);
                    }
                });
            });
            document.getElementById('etDetailModal').addEventListener('click',function(e){if(e.target===this)closeETDetail()});
            document.addEventListener('keydown',function(e){if(e.key==='Escape')closeETDetail()});

            // Excel drop trigger setup
            document.querySelectorAll('.filter-dropdown-trigger').forEach(function(button){
                button.addEventListener('click', function(e){
                    e.stopPropagation();
                    const type = this.dataset.filterType;
                    showDropdown(type, this);
                });
            });

            document.addEventListener('click', function(e){
                if (!e.target.closest('.filter-dropdown-menu')) {
                    closeAllDropdowns();
                }
            });

            document.querySelectorAll('.filter-dropdown-menu').forEach(function(menu){
                menu.addEventListener('click', function(e){
                    e.stopPropagation();
                });
            });
        });

        const filterOptionsEndpoint = @json(route('lost-wax.production-status.filter-options'));
        const filterOptionsCache = {};
        const filterSelectedState = {
            planning_groups: new Set(@json($planning_groups)),
            codes: new Set(@json($codes)),
            customers: new Set(@json($customers)),
            po_numbers: new Set(@json($po_numbers)),
            aisis: new Set(@json($aisis))
        };
        const filterDebounceTimers = {};

        function showDropdown(type, button) {
            closeAllDropdowns();
            const dropdown = document.getElementById(type + '-filter-dropdown');
            if (!dropdown) return;
            dropdown.classList.remove('hidden');

            const rect = button.getBoundingClientRect();
            const dropdownWidth = 240;
            let left = rect.left;
            let top = rect.bottom + 4;

            if (left + dropdownWidth > window.innerWidth) {
                left = window.innerWidth - dropdownWidth - 10;
            }

            dropdown.style.left = left + 'px';
            dropdown.style.top = top + 'px';

            const searchBox = dropdown.querySelector('.filter-search-box');
            const currentTerm = searchBox ? searchBox.value.trim() : '';
            loadFilterOptions(type, currentTerm);
        }

        function loadFilterOptions(type, term) {
            const dropdown = document.getElementById(type + '-filter-dropdown');
            const container = dropdown ? dropdown.querySelector('.option-list-container') : null;
            if (!container) return;

            const cacheKey = type + '::' + term.toLowerCase();
            if (filterOptionsCache[cacheKey]) {
                renderFilterOptions(type, container, filterOptionsCache[cacheKey]);
                return;
            }

            container.innerHTML = '<div class="text-slate-400 text-[10px] py-2 text-center">Memuat opsi...</div>';

            const params = new URLSearchParams(window.location.search);
            params.set('type', type);
            params.set('term', term);
            params.delete('page');

            fetch(filterOptionsEndpoint + '?' + params.toString(), {
                headers: { 'Accept': 'application/json' }
            })
            .then(function(res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function(payload) {
                const opts = Array.isArray(payload.options) ? payload.options : [];
                filterOptionsCache[cacheKey] = opts;
                renderFilterOptions(type, container, opts);
            })
            .catch(function() {
                container.innerHTML = '<div class="text-red-500 text-[10px] py-2 text-center">Gagal memuat opsi.</div>';
            });
        }

        function renderFilterOptions(type, container, options) {
            const selectedSet = filterSelectedState[type] || new Set();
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
                span.className = 'option-text font-mono text-slate-700';
                span.textContent = opt;

                label.appendChild(cb);
                label.appendChild(span);
                container.appendChild(label);
            });
        }

        function closeAllDropdowns() {
            document.querySelectorAll('.filter-dropdown-menu').forEach(function(menu){
                menu.classList.add('hidden');
            });
        }

        function filterDropdownOptions(type, query) {
            if (filterDebounceTimers[type]) {
                clearTimeout(filterDebounceTimers[type]);
            }
            filterDebounceTimers[type] = setTimeout(function() {
                loadFilterOptions(type, (query || '').trim());
            }, 250);
        }

        function toggleSelectAll(type, checked) {
            const dropdown = document.getElementById(type + '-filter-dropdown');
            const selectedSet = filterSelectedState[type] || new Set();
            dropdown.querySelectorAll('.option-checkbox').forEach(function(cb){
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
            const selectedSet = filterSelectedState[type] || new Set();
            selectedSet.clear();
            dropdown.querySelectorAll('.option-checkbox').forEach(function(cb){
                cb.checked = false;
            });
            const selectAll = dropdown.querySelector('.select-all-checkbox');
            if (selectAll) selectAll.checked = false;
        }

        function applyFilter(type) {
            const selectedSet = filterSelectedState[type] || new Set();
            const checkedValues = Array.from(selectedSet);

            const urlParams = new URLSearchParams(window.location.search);
            urlParams.delete(type + '[]');
            urlParams.delete(type);
            if (type === 'planning_groups') { urlParams.delete('planning_group'); urlParams.delete('plan_titles'); urlParams.delete('plan_title'); urlParams.delete('title'); }
            urlParams.delete('page');

            checkedValues.forEach(function(val){
                urlParams.append(type + '[]', val);
            });

            window.location.href = window.location.pathname + '?' + urlParams.toString();
        }

        function removeFilterValue(type, value) {
            const urlParams = new URLSearchParams(window.location.search);
            const values = urlParams.getAll(type + '[]');
            urlParams.delete(type + '[]');
            urlParams.delete(type); // fallback check
            if (type === 'planning_groups') { urlParams.delete('planning_group'); urlParams.delete('plan_titles'); urlParams.delete('plan_title'); urlParams.delete('title'); }
            urlParams.delete('page');

            values.forEach(function(val){
                if (val !== value) {
                    urlParams.append(type + '[]', val);
                }
            });

            window.location.href = window.location.pathname + '?' + urlParams.toString();
        }

        function clearGlobalSearch() {
            const urlParams = new URLSearchParams(window.location.search);
            urlParams.delete('search');
            window.location.href = window.location.pathname + '?' + urlParams.toString();
        }

        function openETDetail(sourceType, sourceId){
            var m=document.getElementById('etDetailModal'),c=document.getElementById('etDetailContent'),t=document.getElementById('modalTitle'),s=document.getElementById('modalSubtitle');
            m.classList.remove('hidden');
            t.textContent='Detail Kode Produksi';
            s.textContent='';
            if (!sourceId) {
                s.textContent = '0 Trees';
                c.innerHTML = '<p class="text-slate-500 text-sm text-center py-8">Belum ada Print Order / Tree untuk Kode Produksi ini.</p>';
                return;
            }
            c.innerHTML='<div class="text-center py-8 text-slate-500"><i class="fas fa-spinner fa-spin text-2xl"></i></div>';
            var url = '{{ route('lost-wax.production-status.trees') }}';
            if (sourceType === 'legacy_work_order') {
                url += '?work_order_id=' + sourceId;
            } else {
                url += '?print_order_line_id=' + sourceId;
            }
            fetch(url).then(function(r){return r.json()}).then(function(d){
                t.textContent='Detail Kode Produksi: '+(d.et_code||'-');
                s.textContent=d.item_name||d.tree_count+' Trees';
                if(!d.trees||d.trees.length===0){c.innerHTML='<p class="text-slate-500 text-sm text-center py-8">Belum ada Tree untuk Kode Produksi ini.</p>';return}
                c.innerHTML = '';
                var container = document.createElement('div');
                container.className = 'space-y-3';

                var headerDiv = document.createElement('div');
                headerDiv.className = 'text-xs text-slate-500 mb-3';
                headerDiv.textContent = d.trees.length + ' Tree';
                container.appendChild(headerDiv);

                d.trees.forEach(function(x){
                    var sc = 'bg-amber-100 text-amber-800 border border-amber-200';
                    if (x.is_anomaly) {
                        sc = 'bg-rose-100 text-rose-800 border border-rose-300 font-extrabold';
                    } else if (x.is_cancelled) {
                        sc = 'bg-slate-200 text-slate-600 border border-slate-300';
                    } else if (x.is_cutoff) {
                        sc = 'bg-purple-100 text-purple-800 border border-purple-300 font-bold';
                    } else if (x.current_stage === 'cor') {
                        sc = 'bg-amber-200 text-amber-900 border border-amber-300';
                    } else if (x.current_stage === 'siap_cor') {
                        sc = 'bg-sky-100 text-sky-800 border border-sky-300';
                    } else if (x.current_stage === 'oven') {
                        sc = 'bg-teal-100 text-teal-800 border border-teal-300';
                    }

                    var card = document.createElement('div');
                    card.className = 'border ' + (x.is_anomaly ? 'border-rose-300 bg-rose-50/20' : (x.is_cutoff ? 'border-purple-200 bg-purple-50/20' : 'border-slate-200')) + ' rounded-lg p-3';

                    var topRow = document.createElement('div');
                    topRow.className = 'flex items-center justify-between mb-2';

                    var titleSpan = document.createElement('span');
                    titleSpan.className = 'font-mono font-bold text-sm';
                    titleSpan.textContent = (x.tree_number != null ? x.tree_number : '-') + ' \u2014 ' + (x.barcode || '-');
                    if (x.is_cancelled) {
                        var cancelSpan = document.createElement('span');
                        cancelSpan.className = 'text-rose-600 font-bold text-[10px] ml-1';
                        cancelSpan.textContent = '(DIBATALKAN)';
                        titleSpan.appendChild(cancelSpan);
                    }
                    topRow.appendChild(titleSpan);

                    var badge = document.createElement('span');
                    badge.className = 'inline-block px-2 py-0.5 rounded-full text-[10px] font-bold ' + sc;
                    badge.textContent = (x.is_anomaly ? '\u26A0\uFE0F ' : '') + (x.current_stage_label || '-');
                    topRow.appendChild(badge);

                    card.appendChild(topRow);

                    var grid = document.createElement('div');
                    grid.className = 'grid grid-cols-3 gap-2 text-xs text-slate-600';

                    var col1 = document.createElement('div');
                    var lbl1 = document.createElement('span');
                    lbl1.className = 'text-slate-400';
                    lbl1.textContent = 'Qty: ';
                    var val1 = document.createElement('span');
                    val1.className = 'font-bold';
                    val1.textContent = (x.quantity != null ? x.quantity : '-') + ' PCS';
                    col1.appendChild(lbl1);
                    col1.appendChild(val1);
                    grid.appendChild(col1);

                    var col2 = document.createElement('div');
                    var lbl2 = document.createElement('span');
                    lbl2.className = 'text-slate-400';
                    lbl2.textContent = 'Last Scan: ';
                    var val2 = document.createElement('span');
                    val2.textContent = x.last_scan_at || '-';
                    col2.appendChild(lbl2);
                    col2.appendChild(val2);
                    grid.appendChild(col2);

                    var col3 = document.createElement('div');
                    var lbl3 = document.createElement('span');
                    lbl3.className = 'text-slate-400';
                    lbl3.textContent = 'Aging: ';
                    var val3 = document.createElement('span');
                    var ai = x.aging_status === 'too_fast' ? ' \u26A0\uFE0F' : (x.aging_status === 'too_long' ? ' \u274C' : '');
                    val3.textContent = (x.aging_label || '-') + ai;
                    col3.appendChild(lbl3);
                    col3.appendChild(val3);
                    grid.appendChild(col3);

                    card.appendChild(grid);

                    if (x.is_cutoff && x.cutoff_info) {
                        var cutoffDiv = document.createElement('div');
                        cutoffDiv.className = 'mt-2 pt-2 border-t border-purple-100 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-purple-900 bg-purple-50/50 px-2 py-1.5 rounded';

                        var spanNum = document.createElement('span');
                        var strongNum = document.createElement('strong');
                        strongNum.className = 'text-purple-950';
                        strongNum.textContent = 'Cut-off: ';
                        spanNum.appendChild(strongNum);
                        spanNum.appendChild(document.createTextNode(x.cutoff_info.cutoff_number || '-'));
                        cutoffDiv.appendChild(spanNum);

                        var spanSC = document.createElement('span');
                        var strongSC = document.createElement('strong');
                        strongSC.className = 'text-purple-950';
                        strongSC.textContent = 'Siap Cor: ';
                        spanSC.appendChild(strongSC);
                        spanSC.appendChild(document.createTextNode(x.cutoff_info.siap_cor_milestone_date || '-'));
                        cutoffDiv.appendChild(spanSC);

                        var spanC = document.createElement('span');
                        var strongC = document.createElement('strong');
                        strongC.className = 'text-purple-950';
                        strongC.textContent = 'Cor: ';
                        spanC.appendChild(strongC);
                        spanC.appendChild(document.createTextNode(x.cutoff_info.cor_milestone_date || '-'));
                        cutoffDiv.appendChild(spanC);

                        if (x.cutoff_info.reason) {
                            var spanR = document.createElement('span');
                            var strongR = document.createElement('strong');
                            strongR.className = 'text-purple-950';
                            strongR.textContent = 'Alasan: ';
                            spanR.appendChild(strongR);
                            spanR.appendChild(document.createTextNode(x.cutoff_info.reason));
                            cutoffDiv.appendChild(spanR);
                        }

                        card.appendChild(cutoffDiv);
                    }

                    container.appendChild(card);
                });

                c.appendChild(container);
            }).catch(function(){c.innerHTML='<p class="text-red-500 text-sm text-center py-8">Gagal memuat data.</p>'});
        }
        function closeETDetail(){document.getElementById('etDetailModal').classList.add('hidden')}
    </script>
@endsection
