@extends('layouts.app', ['title' => 'Tiketing Gangguan Jaringan (NOC & Lapangan)'])

@section('content')
<div class="space-y-6">
    <!-- Header Banner: Compact Ocean Teal Corporate Theme -->
    <div class="gomsn-themed-banner relative overflow-hidden rounded-2xl px-5 py-3.5 sm:px-6 sm:py-4 text-white shadow-md border border-teal-500/20"
         style="background: var(--gomsn-header-bg) !important;">
        <!-- Ambient decorative glows (subtle) -->
        <div class="absolute -right-10 -top-10 w-48 h-48 rounded-full bg-[#18C4C4]/15 blur-2xl pointer-events-none"></div>

        <div class="relative z-10 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5">
            <div class="flex items-center gap-3 min-w-0 flex-1">
                <div class="w-10 h-10 rounded-xl bg-white/10 backdrop-blur-md border border-white/20 flex items-center justify-center text-[#5eead4] shadow-inner shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h1 class="text-base sm:text-lg font-heading font-extrabold text-white tracking-tight truncate">
                            Tiketing Gangguan Jaringan
                        </h1>
                        <span class="hidden md:inline-flex px-2 py-0.2 rounded-full text-[9px] font-bold tracking-wider uppercase bg-[#18C4C4]/20 text-[#5eead4] border border-[#18C4C4]/30 shrink-0">
                            v3.2 Live SLA
                        </span>
                    </div>
                    <p class="text-[11px] sm:text-xs text-teal-100/75 mt-0.5 truncate">
                        Manajemen gangguan Backbone FO (<span class="font-mono text-[#5eead4] font-semibold">BDG-</span>) &amp; Broadband (<span class="font-mono text-[#5eead4] font-semibold">BRD-</span>) &bull; SLA MTTR &amp; Penugasan
                    </p>
                </div>
            </div>

            <!-- Action Buttons: Buat Tiket -->
            @can('ticket.create')
            <div class="flex items-center gap-2 w-full sm:w-auto shrink-0 pt-2.5 sm:pt-0 border-t border-white/10 sm:border-t-0">
                <a href="{{ route('tickets.create') }}"
                   class="w-full sm:w-auto sm:min-w-[145px] inline-flex items-center justify-center gap-1.5 px-6 py-2 rounded-xl font-bold text-xs text-white shadow-sm shadow-teal-950/30 border border-white/20 hover:scale-[1.02] active:scale-[0.98] transition cursor-pointer whitespace-nowrap"
                   style="background: var(--gomsn-active-bg) !important;">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    <span>Buat Tiket</span>
                </a>
            </div>
            @endcan
        </div>
    </div>

    <!-- Feedback Alerts -->
    @if(session('success'))
        <div class="p-3.5 bg-emerald-50/90 border border-emerald-200 text-emerald-800 rounded-2xl text-xs sm:text-sm font-semibold flex items-center justify-between shadow-xs">
            <div class="flex items-center gap-2">
                <div class="w-5 h-5 rounded-full bg-emerald-200 flex items-center justify-center text-emerald-800 font-bold text-xs shrink-0">✓</div>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900 font-bold ml-4">&times;</button>
        </div>
    @endif
    @if($errors->any())
        <div class="p-3.5 bg-rose-50/90 border border-rose-200 text-rose-800 rounded-2xl text-xs space-y-1 shadow-xs">
            <div class="flex items-center gap-2 font-bold text-rose-900">
                <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Terjadi Kendala Validasi:</span>
            </div>
            <ul class="list-disc list-inside pl-4 text-xs">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- KPI Metric Stats Cards: 1 Row 4 Columns (Mobile & Desktop) -->
    <style>
        .kpi-ticket-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.375rem;
        }
        @media (min-width: 640px) {
            .kpi-ticket-grid {
                gap: 0.625rem;
            }
        }
    </style>
    <div class="kpi-ticket-grid w-full">
        <!-- 1. TOTAL -->
        <div class="relative bg-white rounded-xl sm:rounded-2xl border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 overflow-hidden group p-2 sm:p-4 text-center sm:text-left">
            <div class="absolute top-0 left-0 right-0 h-[3px]" style="background-color: #2563eb;"></div>
            <div class="flex items-center justify-center sm:justify-between gap-2">
                <span class="text-[9px] sm:text-[11px] font-extrabold tracking-wider text-slate-500 uppercase truncate">TOTAL</span>
                <div class="hidden sm:flex w-9 h-9 rounded-xl bg-blue-50 border border-blue-200/70 text-blue-600 items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                    </svg>
                </div>
            </div>
            <div class="mt-1 sm:mt-2">
                <div class="flex items-baseline justify-center sm:justify-start gap-0.5 sm:gap-1">
                    <span class="text-lg sm:text-2xl font-black text-slate-900 tracking-tight leading-none">
                        {{ number_format($stats['total'] ?? 0) }}
                    </span>
                    <span class="hidden sm:inline text-xs font-semibold text-slate-400">tiket</span>
                </div>
                <p class="hidden sm:block text-[11px] font-medium text-slate-400 mt-1 truncate">Keseluruhan</p>
            </div>
        </div>

        <!-- 2. OPEN -->
        <div class="relative bg-white rounded-xl sm:rounded-2xl border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 overflow-hidden group p-2 sm:p-4 text-center sm:text-left">
            <div class="absolute top-0 left-0 right-0 h-[3px]" style="background-color: #ef4444;"></div>
            <div class="flex items-center justify-center sm:justify-between gap-2">
                <span class="text-[9px] sm:text-[11px] font-extrabold tracking-wider text-rose-600 uppercase truncate">OPEN</span>
                <div class="hidden sm:flex w-9 h-9 rounded-xl bg-rose-50 border border-rose-200/70 text-rose-600 items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9"/>
                        <path stroke-linecap="round" d="M12 8v4m0 4h.01"/>
                    </svg>
                </div>
            </div>
            <div class="mt-1 sm:mt-2">
                <div class="flex items-baseline justify-center sm:justify-start gap-0.5 sm:gap-1">
                    <span class="text-lg sm:text-2xl font-black text-rose-600 tracking-tight leading-none">
                        {{ number_format($stats['open'] ?? 0) }}
                    </span>
                    <span class="hidden sm:inline text-xs font-semibold text-rose-400">tiket</span>
                </div>
                <p class="hidden sm:block text-[11px] font-medium text-rose-600/75 mt-1 truncate">Belum ditangani</p>
            </div>
        </div>

        <!-- 3. PROSES -->
        <div class="relative bg-white rounded-xl sm:rounded-2xl border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 overflow-hidden group p-2 sm:p-4 text-center sm:text-left">
            <div class="absolute top-0 left-0 right-0 h-[3px]" style="background-color: #f59e0b;"></div>
            <div class="flex items-center justify-center sm:justify-between gap-2">
                <span class="text-[9px] sm:text-[11px] font-extrabold tracking-wider text-amber-600 uppercase truncate">PROSES</span>
                <div class="hidden sm:flex w-9 h-9 rounded-xl bg-amber-50 border border-amber-200/70 text-amber-600 items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                </div>
            </div>
            <div class="mt-1 sm:mt-2">
                <div class="flex items-baseline justify-center sm:justify-start gap-0.5 sm:gap-1">
                    <span class="text-lg sm:text-2xl font-black text-amber-600 tracking-tight leading-none">
                        {{ number_format($stats['proses'] ?? 0) }}
                    </span>
                    <span class="hidden sm:inline text-xs font-semibold text-amber-500/80">tiket</span>
                </div>
                <p class="hidden sm:block text-[11px] font-medium text-amber-700/75 mt-1 truncate">Sedang perbaikan</p>
            </div>
        </div>

        <!-- 4. CLOSE -->
        <div class="relative bg-white rounded-xl sm:rounded-2xl border border-slate-200/90 shadow-xs hover:shadow-md transition-all duration-200 overflow-hidden group p-2 sm:p-4 text-center sm:text-left">
            <div class="absolute top-0 left-0 right-0 h-[3px]" style="background-color: #10b981;"></div>
            <div class="flex items-center justify-center sm:justify-between gap-2">
                <span class="text-[9px] sm:text-[11px] font-extrabold tracking-wider text-emerald-600 uppercase truncate">CLOSE</span>
                <div class="hidden sm:flex w-9 h-9 rounded-xl bg-emerald-50 border border-emerald-200/70 text-emerald-600 items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
            <div class="mt-1 sm:mt-2">
                <div class="flex items-baseline justify-center sm:justify-start gap-0.5 sm:gap-1">
                    <span class="text-lg sm:text-2xl font-black text-emerald-600 tracking-tight leading-none">
                        {{ number_format($stats['close'] ?? ($stats['selesai'] ?? 0)) }}
                    </span>
                    <span class="hidden sm:inline text-xs font-semibold text-emerald-500/80">tiket</span>
                </div>
                <p class="hidden sm:block text-[11px] font-medium text-emerald-700/75 mt-1 truncate">Selesai &amp; normal</p>
            </div>
        </div>
    </div>

    <!-- Filter & Search Toolbar (Collapsible Accordion / Dropdown) -->
    @php
        $isQuickStatusFilter = in_array(strtoupper((string) request('status', '')), ['ACTIVE', 'CLOSE'], true);
        $hasActiveFilter = request()->hasAny(['kategori', 'priority', 'assigned'])
            || (request()->filled('status') && ! $isQuickStatusFilter);
    @endphp
    <div x-data="{ openFilter: {{ $hasActiveFilter ? 'true' : 'false' }} }" class="bg-white rounded-2xl border border-slate-200/90 p-3.5 sm:p-4 shadow-xs space-y-3">
        <!-- Search Input Bar & Filter Toggle Button -->
        <form method="GET" action="{{ route('tickets.index') }}" class="space-y-3">
            <div class="flex items-center gap-2 sm:gap-3 w-full">
                <!-- Search Input Bar (Full Width) -->
                <div class="relative flex-1 min-w-0">
                    <input type="text" name="q" value="{{ request('q') }}" 
                           placeholder="Cari No Tiket / Pelanggan / CID / Segmen Backbone..."
                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-slate-50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 pl-9 pr-8 py-2.5 text-slate-700 transition">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    @if(request('q'))
                        <a href="{{ route('tickets.index', request()->except('q')) }}" 
                           class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-rose-500 transition cursor-pointer" 
                           title="Hapus pencarian">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </a>
                    @endif
                </div>
                
                <!-- Tombol Filter (Sedikit lebih panjang & proporsional) -->
                <button type="button" @click="openFilter = !openFilter"
                        class="px-4 sm:px-5 py-2.5 rounded-xl font-bold text-xs sm:text-sm border border-slate-200 hover:bg-slate-50 text-slate-700 transition inline-flex items-center justify-center gap-2 shrink-0 cursor-pointer min-w-[90px] sm:min-w-[110px]"
                        :class="openFilter ? 'bg-teal-50 text-teal-700 border-teal-200 shadow-2xs' : 'bg-white'">
                    <svg class="w-4 h-4 text-teal-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                    <span>Filter</span>
                    @if($hasActiveFilter)
                        <span class="w-2 h-2 rounded-full bg-teal-500"></span>
                    @endif
                    <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="openFilter ? 'rotate-180 text-teal-600' : 'text-slate-400'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <!-- Tombol Cari (Sedikit lebih panjang & proporsional) -->
                <button type="submit" 
                        class="px-5 sm:px-6 py-2.5 rounded-xl font-bold text-xs sm:text-sm text-white shadow-xs cursor-pointer transition inline-flex items-center justify-center gap-2 shrink-0 min-w-[95px] sm:min-w-[115px]"
                        style="background: var(--gomsn-active-bg) !important;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <span>Cari</span>
                </button>
            </div>

            <!-- Collapsible Dropdown Content: Filter Selects + Full Width Action Buttons -->
            <div x-show="openFilter" x-cloak class="space-y-3 pt-2 border-t border-slate-100">
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-2.5">
                    <!-- Select Kategori -->
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1 block">Kategori</label>
                        <select name="kategori" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 py-2 px-3 font-semibold text-slate-700 transition">
                            <option value="">Semua Kategori</option>
                            <option value="BACKBONE" {{ request('kategori') === 'BACKBONE' ? 'selected' : '' }}>Backbone (BDG-)</option>
                            <option value="BROADBAND" {{ request('kategori') === 'BROADBAND' ? 'selected' : '' }}>Broadband (BRD-)</option>
                            <option value="PSB" {{ request('kategori') === 'PSB' ? 'selected' : '' }}>Pasang Baru (PSB-)</option>
                        </select>
                    </div>

                    <!-- Select Status -->
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1 block">Status</label>
                        <select name="status" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 py-2 px-3 font-semibold text-slate-700 transition">
                            <option value="">Semua Status</option>
                            <option value="OPEN" {{ request('status') === 'OPEN' ? 'selected' : '' }}>OPEN</option>
                            <option value="PROSES" {{ request('status') === 'PROSES' ? 'selected' : '' }}>PROSES</option>
                            <option value="PENDING_VERIFIKASI" {{ request('status') === 'PENDING_VERIFIKASI' ? 'selected' : '' }}>PENDING VERIFIKASI</option>
                            <option value="CLOSE" {{ request('status') === 'CLOSE' ? 'selected' : '' }}>CLOSE</option>
                            <option value="REOPENED" {{ request('status') === 'REOPENED' ? 'selected' : '' }}>REOPENED</option>
                            <option value="CANCELLED" {{ request('status') === 'CANCELLED' ? 'selected' : '' }}>CANCELLED</option>
                        </select>
                    </div>

                    <!-- Select Prioritas -->
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1 block">Prioritas</label>
                        <select name="priority" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 py-2 px-3 font-semibold text-slate-700 transition">
                            <option value="">Semua Prioritas</option>
                            <option value="P1" {{ request('priority') === 'P1' ? 'selected' : '' }}>P1 (Kritis)</option>
                            <option value="P2" {{ request('priority') === 'P2' ? 'selected' : '' }}>P2 (Mayor)</option>
                            <option value="P3" {{ request('priority') === 'P3' ? 'selected' : '' }}>P3 (Minor)</option>
                            <option value="P4" {{ request('priority') === 'P4' ? 'selected' : '' }}>P4 (Terencana)</option>
                        </select>
                    </div>

                    <!-- Select Penugasan (Ditugaskan ke Saya) -->
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1 block">Penugasan</label>
                        <select name="assigned" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 py-2 px-3 font-semibold text-slate-700 transition">
                            <option value="">Semua Penugasan</option>
                            <option value="me" {{ request('assigned') === 'me' ? 'selected' : '' }}>Ditugaskan ke Saya</option>
                        </select>
                    </div>
                </div>

                <!-- Filter Actions: Full Width Buttons Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                    <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs sm:text-sm rounded-xl shadow-xs transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                        <span>Filter</span>
                    </button>

                    @if(request()->hasAny(['kategori', 'status', 'priority', 'assigned', 'q']))
                        <a href="{{ route('tickets.index') }}" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-xs sm:text-sm rounded-xl transition cursor-pointer" title="Hapus Filter">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            <span>Reset Filter</span>
                        </a>
                    @else
                        <a href="{{ route('tickets.index') }}" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs sm:text-sm rounded-xl transition cursor-pointer" title="Refresh">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span>Refresh</span>
                        </a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    <!-- Quick Filter Buttons Above Cards: Semua / Belum Selesai / Sudah Selesai -->
    @php
        $currentQuickStatus = strtoupper((string) request('status', ''));
        $activeTicketCount = ($stats['open'] ?? 0) + ($stats['proses'] ?? 0);
        $closedTicketCount = ($stats['close'] ?? 0);
    @endphp
    <div class="grid grid-cols-3 sm:flex sm:flex-wrap items-center gap-1.5 sm:gap-2">
        <a href="{{ route('tickets.index', request()->except(['status', 'page'])) }}"
           class="inline-flex items-center justify-center gap-1 sm:gap-2 px-2 sm:px-4 py-2 rounded-xl text-[11px] sm:text-xs font-extrabold border transition shadow-2xs whitespace-nowrap {{ $currentQuickStatus === '' ? 'bg-[#0D9488] text-white border-[#0D9488]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
            <span class="truncate">Semua</span>
            <span class="hidden sm:inline">Tiket</span>
            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] sm:text-[10px] shrink-0 {{ $currentQuickStatus === '' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $stats['total'] ?? 0 }}</span>
        </a>
        <a href="{{ route('tickets.index', array_merge(request()->except('page'), ['status' => 'ACTIVE'])) }}"
           class="inline-flex items-center justify-center gap-1 sm:gap-2 px-2 sm:px-4 py-2 rounded-xl text-[11px] sm:text-xs font-extrabold border transition shadow-2xs whitespace-nowrap {{ $currentQuickStatus === 'ACTIVE' ? 'bg-amber-500 text-white border-amber-500' : 'bg-white text-amber-800 border-amber-200 hover:bg-amber-50' }}">
            <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 rounded-full shrink-0 {{ $currentQuickStatus === 'ACTIVE' ? 'bg-white animate-pulse' : 'bg-amber-500 animate-pulse' }}"></span>
            <span class="truncate">Aktif</span>
            <span class="hidden sm:inline">/ Belum Selesai</span>
            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] sm:text-[10px] shrink-0 {{ $currentQuickStatus === 'ACTIVE' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-900' }}">{{ $activeTicketCount }}</span>
        </a>
        <a href="{{ route('tickets.index', array_merge(request()->except('page'), ['status' => 'CLOSE'])) }}"
           class="inline-flex items-center justify-center gap-1 sm:gap-2 px-2 sm:px-4 py-2 rounded-xl text-[11px] sm:text-xs font-extrabold border transition shadow-2xs whitespace-nowrap {{ $currentQuickStatus === 'CLOSE' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-emerald-800 border-emerald-200 hover:bg-emerald-50' }}">
            <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 rounded-full shrink-0 {{ $currentQuickStatus === 'CLOSE' ? 'bg-white' : 'bg-emerald-500' }}"></span>
            <span class="truncate">Selesai</span>
            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] sm:text-[10px] shrink-0 {{ $currentQuickStatus === 'CLOSE' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-800' }}">{{ $closedTicketCount }}</span>
        </a>
    </div>

    <style>
        .cinema-ticket-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 14px;
        }
        @media (min-width: 768px) {
            .cinema-ticket-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 14px;
            }
        }
        @media (min-width: 1024px) {
            .cinema-ticket-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 16px;
            }
        }
        .cinema-ticket {
            display: flex;
            align-items: stretch;
            position: relative;
            transition: transform 0.24s cubic-bezier(0.22, 1, 0.36, 1), filter 0.24s ease;
            filter: drop-shadow(0 6px 12px rgba(15, 23, 42, 0.09)) drop-shadow(0 2px 3px rgba(15, 23, 42, 0.07));
        }
        .cinema-ticket:hover {
            transform: translateY(-3px);
            filter: drop-shadow(0 16px 28px rgba(15, 23, 42, 0.15)) drop-shadow(0 4px 8px rgba(15, 23, 42, 0.08));
        }
        .cinema-ticket-main {
            position: relative;
            flex: 1 1 0%;
            min-width: 0;
            background: linear-gradient(160deg, #ffffff 0%, #fcfdfd 62%, #f8fafc 100%);
            border: 1px solid var(--tk-border, #cbd5e1);
            border-right: 0;
            border-radius: 6px 0 0 6px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95), inset 0 -2px 5px rgba(15, 23, 42, 0.035), inset -6px 0 10px -6px rgba(15, 23, 42, 0.06);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            -webkit-mask-image: radial-gradient(circle 11px at 0% 50%, transparent 10.5px, #000 11px);
            mask-image: radial-gradient(circle 11px at 0% 50%, transparent 10.5px, #000 11px);
        }
        .cinema-ticket-main::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image:
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140' viewBox='0 0 140 140'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix type='saturate' values='0'/%3E%3C/filter%3E%3Crect width='140' height='140' filter='url(%23n)' opacity='0.11'/%3E%3C/svg%3E"),
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='60' viewBox='0 0 120 60'%3E%3Cpath d='M0 30 Q 30 5, 60 30 T 120 30' fill='none' stroke='%230f766e' stroke-opacity='0.055' stroke-width='1'/%3E%3Cpath d='M0 40 Q 30 15, 60 40 T 120 40' fill='none' stroke='%230f766e' stroke-opacity='0.04' stroke-width='0.9'/%3E%3Cpath d='M0 20 Q 30 -5, 60 20 T 120 20' fill='none' stroke='%230f766e' stroke-opacity='0.04' stroke-width='0.9'/%3E%3C/svg%3E"),
                repeating-linear-gradient(-45deg, rgba(15, 23, 42, 0.022) 0px, rgba(15, 23, 42, 0.022) 1px, transparent 1px, transparent 8px);
            background-size: 140px 140px, 120px 60px, 12px 12px;
            pointer-events: none;
            z-index: 1;
        }
        .cinema-ticket-main::after {
            content: "";
            position: absolute;
            left: -12px;
            top: 50%;
            width: 24px;
            height: 24px;
            transform: translateY(-50%);
            border-radius: 9999px;
            border: 1.5px solid var(--tk-border, #cbd5e1);
            pointer-events: none;
            z-index: 6;
        }
        .cinema-ticket-stripe {
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 4.5px;
            background: var(--tk-accent, #14b8a6);
            box-shadow: inset -1px 0 0 rgba(0, 0, 0, 0.08);
            z-index: 2;
        }
        .cinema-ticket-body {
            position: relative;
            z-index: 2;
            padding: 12px 12px 11px 19px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 8px;
            flex: 1 1 auto;
        }
        .cinema-ticket-perf {
            position: relative;
            width: 0;
            flex-shrink: 0;
            border-left: 2px dashed var(--tk-dash, #cbd5e1);
            z-index: 4;
        }
        .cinema-ticket-stub {
            position: relative;
            width: 100px;
            flex-shrink: 0;
            background: var(--tk-stub-bg, #f8fafc);
            border-top: 1px solid var(--tk-border, #cbd5e1);
            border-bottom: 1px solid var(--tk-border, #cbd5e1);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9), inset 0 -2px 5px rgba(15, 23, 42, 0.035), inset 8px 0 12px -8px rgba(15, 23, 42, 0.12);
            padding: 12px 13px 11px 9px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            text-align: center;
            -webkit-mask-image: radial-gradient(circle 4px at 100% 5.5px, transparent 3.5px, #000 4px);
            -webkit-mask-size: 100% 11px;
            -webkit-mask-repeat: repeat-y;
            mask-image: radial-gradient(circle 4px at 100% 5.5px, transparent 3.5px, #000 4px);
            mask-size: 100% 11px;
            mask-repeat: repeat-y;
        }
        .cinema-ticket-stub::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image:
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140' viewBox='0 0 140 140'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix type='saturate' values='0'/%3E%3C/filter%3E%3Crect width='140' height='140' filter='url(%23n)' opacity='0.12'/%3E%3C/svg%3E"),
                repeating-linear-gradient(45deg, rgba(15, 118, 110, 0.035) 0px, rgba(15, 118, 110, 0.035) 1px, transparent 1px, transparent 7px),
                radial-gradient(rgba(15, 23, 42, 0.06) 0.8px, transparent 0.8px);
            background-size: 140px 140px, 10px 10px, 7px 7px;
            pointer-events: none;
            z-index: 0;
        }
        .cinema-ticket-stub > * {
            position: relative;
            z-index: 1;
        }
        /* Dark Mode Overrides for Cinema Ticket */
        html.dark .cinema-ticket {
            filter: drop-shadow(0 8px 16px rgba(0, 0, 0, 0.48)) drop-shadow(0 2px 4px rgba(0, 0, 0, 0.32));
        }
        html.dark .cinema-ticket:hover {
            filter: drop-shadow(0 18px 32px rgba(0, 0, 0, 0.65)) drop-shadow(0 4px 10px rgba(0, 0, 0, 0.40));
        }
        html.dark .cinema-ticket-main {
            background: linear-gradient(160deg, #162238 0%, #131d31 65%, #0f172a 100%);
            border-color: var(--tk-border-dark, rgba(148, 163, 184, 0.24));
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.06), inset 0 -2px 6px rgba(0, 0, 0, 0.28), inset -8px 0 12px -8px rgba(0, 0, 0, 0.45);
        }
        html.dark .cinema-ticket-main::before {
            background-image:
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140' viewBox='0 0 140 140'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix type='saturate' values='0'/%3E%3C/filter%3E%3Crect width='140' height='140' filter='url(%23n)' opacity='0.09'/%3E%3C/svg%3E"),
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='60' viewBox='0 0 120 60'%3E%3Cpath d='M0 30 Q 30 5, 60 30 T 120 30' fill='none' stroke='%235eead4' stroke-opacity='0.065' stroke-width='1'/%3E%3Cpath d='M0 40 Q 30 15, 60 40 T 120 40' fill='none' stroke='%235eead4' stroke-opacity='0.045' stroke-width='0.9'/%3E%3C/svg%3E"),
                repeating-linear-gradient(-45deg, rgba(255, 255, 255, 0.02) 0px, rgba(255, 255, 255, 0.02) 1px, transparent 1px, transparent 8px);
            background-size: 140px 140px, 120px 60px, 12px 12px;
        }
        html.dark .cinema-ticket-main::after {
            border-color: var(--tk-border-dark, rgba(148, 163, 184, 0.24));
        }
        html.dark .cinema-ticket-perf {
            border-left-color: var(--tk-dash-dark, rgba(148, 163, 184, 0.32));
        }
        html.dark .cinema-ticket-stub {
            background: var(--tk-stub-bg-dark, #0f172a);
            border-top-color: var(--tk-border-dark, rgba(148, 163, 184, 0.24));
            border-bottom-color: var(--tk-border-dark, rgba(148, 163, 184, 0.24));
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05), inset 0 -2px 6px rgba(0, 0, 0, 0.28), inset 10px 0 14px -8px rgba(0, 0, 0, 0.52);
        }
        html.dark .cinema-ticket-stub::before {
            background-image:
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140' viewBox='0 0 140 140'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix type='saturate' values='0'/%3E%3C/filter%3E%3Crect width='140' height='140' filter='url(%23n)' opacity='0.10'/%3E%3C/svg%3E"),
                repeating-linear-gradient(45deg, rgba(94, 234, 212, 0.04) 0px, rgba(94, 234, 212, 0.04) 1px, transparent 1px, transparent 7px),
                radial-gradient(rgba(255, 255, 255, 0.045) 0.8px, transparent 0.8px);
            background-size: 140px 140px, 10px 10px, 7px 7px;
        }
        html.dark .cinema-ticket-strip {
            background: rgba(10, 16, 30, 0.65) !important;
            border-color: rgba(148, 163, 184, 0.14) !important;
        }
        html.dark .cinema-ticket-barcode {
            opacity: 0.55 !important;
        }
        html.dark .cinema-ticket-barcode rect {
            fill: #cbd5e1;
        }
        html.dark .cinema-ticket .bg-emerald-50 {
            background-color: rgba(16, 185, 129, 0.14) !important;
            border-color: rgba(52, 211, 153, 0.30) !important;
            color: #6ee7b7 !important;
        }
        html.dark .cinema-ticket .bg-cyan-50 {
            background-color: rgba(6, 182, 212, 0.14) !important;
            border-color: rgba(34, 211, 238, 0.30) !important;
            color: #67e8f9 !important;
        }
        html.dark .cinema-ticket .bg-amber-50 {
            background-color: rgba(245, 158, 11, 0.14) !important;
            border-color: rgba(251, 191, 36, 0.30) !important;
            color: #fcd34d !important;
        }
        html.dark .cinema-ticket .bg-sky-50 {
            background-color: rgba(14, 165, 233, 0.14) !important;
            border-color: rgba(56, 189, 248, 0.30) !important;
            color: #7dd3fc !important;
        }
        html.dark .cinema-ticket .bg-rose-50 {
            background-color: rgba(244, 63, 94, 0.15) !important;
            border-color: rgba(251, 113, 133, 0.32) !important;
            color: #fda4af !important;
        }
        html.dark .cinema-ticket .bg-purple-50 {
            background-color: rgba(168, 85, 247, 0.15) !important;
            border-color: rgba(192, 132, 252, 0.32) !important;
            color: #d8b4fe !important;
        }
        html.dark .cinema-ticket .bg-teal-50 {
            background-color: rgba(20, 184, 166, 0.14) !important;
            border-color: rgba(45, 212, 191, 0.30) !important;
            color: #5eead4 !important;
        }
        html.dark .cinema-ticket .bg-slate-100 {
            background-color: rgba(148, 163, 184, 0.14) !important;
            border-color: rgba(148, 163, 184, 0.25) !important;
            color: #cbd5e1 !important;
        }
        html.dark .cinema-ticket .border-slate-200 {
            border-color: rgba(148, 163, 184, 0.18) !important;
        }
    </style>

    <!-- Ticket Cards Grid: Horizontal Cinema Ticket Layout -->
    <div class="cinema-ticket-grid">
        @forelse($tickets as $ticket)
            @php
                // Status Theme Tokens for Cinema Ticket (Light & Dark Mode)
                $ticketTheme = match($ticket->status) {
                    'CLOSE' => [
                        'accent' => '#10b981',
                        'border' => '#a7f3d0',
                        'dash' => '#6ee7b7',
                        'stub_bg' => 'linear-gradient(180deg, #f4fdf9 0%, #ecfdf5 100%)',
                        'border_dark' => 'rgba(16, 185, 129, 0.32)',
                        'dash_dark' => 'rgba(52, 211, 153, 0.35)',
                        'stub_bg_dark' => 'linear-gradient(180deg, #10242d 0%, #0d1d26 100%)',
                        'badge' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                        'dot' => 'bg-emerald-500',
                    ],
                    'PROSES' => [
                        'accent' => '#f59e0b',
                        'border' => '#fde68a',
                        'dash' => '#fcd34d',
                        'stub_bg' => 'linear-gradient(180deg, #fffdf5 0%, #fef3c7 100%)',
                        'border_dark' => 'rgba(245, 158, 11, 0.34)',
                        'dash_dark' => 'rgba(251, 191, 36, 0.36)',
                        'stub_bg_dark' => 'linear-gradient(180deg, #25201a 0%, #1c1816 100%)',
                        'badge' => 'bg-amber-50 text-amber-800 border-amber-200',
                        'dot' => 'bg-amber-500',
                    ],
                    'PENDING_VERIFIKASI' => [
                        'accent' => '#a855f7',
                        'border' => '#e9d5ff',
                        'dash' => '#d8b4fe',
                        'stub_bg' => 'linear-gradient(180deg, #fcfaff 0%, #f3e8ff 100%)',
                        'border_dark' => 'rgba(168, 85, 247, 0.34)',
                        'dash_dark' => 'rgba(192, 132, 252, 0.36)',
                        'stub_bg_dark' => 'linear-gradient(180deg, #1f1933 0%, #161326 100%)',
                        'badge' => 'bg-purple-50 text-purple-800 border-purple-200',
                        'dot' => 'bg-purple-500',
                    ],
                    'REOPENED' => [
                        'accent' => '#f43f5e',
                        'border' => '#fecdd3',
                        'dash' => '#fda4af',
                        'stub_bg' => 'linear-gradient(180deg, #fff5f6 0%, #ffe4e6 100%)',
                        'border_dark' => 'rgba(244, 63, 94, 0.36)',
                        'dash_dark' => 'rgba(251, 113, 133, 0.38)',
                        'stub_bg_dark' => 'linear-gradient(180deg, #281724 0%, #1d121d 100%)',
                        'badge' => 'bg-rose-50 text-rose-800 border-rose-200',
                        'dot' => 'bg-rose-500',
                    ],
                    'CANCELLED' => [
                        'accent' => '#94a3b8',
                        'border' => '#e2e8f0',
                        'dash' => '#cbd5e1',
                        'stub_bg' => 'linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%)',
                        'border_dark' => 'rgba(148, 163, 184, 0.25)',
                        'dash_dark' => 'rgba(148, 163, 184, 0.32)',
                        'stub_bg_dark' => 'linear-gradient(180deg, #161f32 0%, #0f172a 100%)',
                        'badge' => 'bg-slate-100 text-slate-700 border-slate-200',
                        'dot' => 'bg-slate-400',
                    ],
                    'OPEN' => [
                        'accent' => '#ef4444',
                        'border' => '#fecaca',
                        'dash' => '#fca5a5',
                        'stub_bg' => 'linear-gradient(180deg, #fff5f5 0%, #fee2e2 100%)',
                        'border_dark' => 'rgba(239, 68, 68, 0.36)',
                        'dash_dark' => 'rgba(248, 113, 113, 0.38)',
                        'stub_bg_dark' => 'linear-gradient(180deg, #2a161b 0%, #1e1116 100%)',
                        'badge' => 'bg-rose-50 text-rose-700 border-rose-200',
                        'dot' => 'bg-rose-500',
                    ],
                    default => [
                        'accent' => '#14b8a6',
                        'border' => '#99f6e4',
                        'dash' => '#5eead4',
                        'stub_bg' => 'linear-gradient(180deg, #f2fdfa 0%, #e6faf6 100%)',
                        'border_dark' => 'rgba(20, 184, 166, 0.34)',
                        'dash_dark' => 'rgba(45, 212, 191, 0.36)',
                        'stub_bg_dark' => 'linear-gradient(180deg, #0f252e 0%, #0c1d27 100%)',
                        'badge' => 'bg-teal-50 text-teal-800 border-teal-200',
                        'dot' => 'bg-teal-500',
                    ],
                };

                $lead = $ticket->assignees->firstWhere('pivot.role_in_team', 'lead');
                $slaHours = round($ticket->sla_target_minutes / 60, 1);
            @endphp
            <div class="cinema-ticket group"
                 style="--tk-accent: {{ $ticketTheme['accent'] }}; --tk-border: {{ $ticketTheme['border'] }}; --tk-dash: {{ $ticketTheme['dash'] }}; --tk-stub-bg: {{ $ticketTheme['stub_bg'] }}; --tk-border-dark: {{ $ticketTheme['border_dark'] }}; --tk-dash-dark: {{ $ticketTheme['dash_dark'] }}; --tk-stub-bg-dark: {{ $ticketTheme['stub_bg_dark'] }};">
                <!-- Left Main Ticket Body (With Center-Left Semicircular Notch) -->
                <div class="cinema-ticket-main">
                    <div class="cinema-ticket-stripe"></div>

                    <div class="cinema-ticket-body">
                        <!-- Row 1: Category, Priority & Chronology Count -->
                        <div class="flex items-center justify-between gap-1.5">
                            <div class="flex items-center gap-1 min-w-0">
                                @if($ticket->kategori_tiket === 'BACKBONE')
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[9.5px] font-bold font-mono tracking-wider uppercase bg-cyan-50 text-cyan-800 border border-cyan-200">
                                        <svg class="w-2.5 h-2.5 text-cyan-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                        <span>BACKBONE</span>
                                    </span>
                                @elseif($ticket->kategori_tiket === 'PSB')
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[9.5px] font-bold font-mono tracking-wider uppercase bg-indigo-50 text-indigo-800 border border-indigo-200">
                                        <svg class="w-2.5 h-2.5 text-indigo-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                                        <span>PASANG BARU</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[9.5px] font-bold font-mono tracking-wider uppercase bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        <svg class="w-2.5 h-2.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                                        <span>BROADBAND</span>
                                    </span>
                                @endif

                                <span class="px-1.5 py-0.5 rounded-md text-[9.5px] font-bold
                                    {{ $ticket->priority === 'P1' ? 'bg-rose-50 text-rose-700 border border-rose-200' : ($ticket->priority === 'P2' ? 'bg-amber-50 text-amber-800 border border-amber-200' : ($ticket->priority === 'P3' ? 'bg-sky-50 text-sky-800 border border-sky-200' : 'bg-slate-100 text-slate-700 border border-slate-200')) }}">
                                    {{ $ticket->priority }}
                                </span>
                            </div>

                            <div class="flex items-center gap-1 shrink-0">
                                @if(($ticket->unread_chronologies_count ?? 0) > 0)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-extrabold bg-rose-500 text-white shadow-xs" title="Ada update kronologis baru yang belum dibaca">
                                        <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                                        <span>{{ $ticket->unread_chronologies_count }} Baru</span>
                                    </span>
                                @elseif(($ticket->chronologies_count ?? 0) > 0)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-sky-50 text-sky-700 border border-sky-200" title="Total {{ $ticket->chronologies_count }} update kronologis">
                                        <svg class="w-2.5 h-2.5 text-sky-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                                        <span>{{ $ticket->chronologies_count }}</span>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <!-- Row 2: Ticket Number & Customer / Segment -->
                        <div>
                            <a href="{{ route('tickets.show', $ticket) }}" class="font-heading font-black text-sm text-slate-900 group-hover:text-teal-700 transition tracking-tight block truncate">
                                {{ $ticket->no_tiket }}
                            </a>
                            <p class="text-[11px] text-slate-600 truncate mt-0.5">
                                @if($ticket->kategori_tiket === 'BACKBONE')
                                    <span class="text-slate-400">Segmen:</span> <span class="text-slate-800 font-semibold">{{ $ticket->backbone_segment ?? '-' }}</span>
                                @else
                                    <span class="text-slate-400">Pelanggan:</span> <span class="text-slate-800 font-semibold">{{ $ticket->customer_name ?? '-' }}</span>
                                @endif
                            </p>
                        </div>

                        <!-- Row 3: Refined Data Strip (CID / ODP + Waktu Buka) -->
                        <div class="cinema-ticket-strip bg-slate-50 rounded-lg px-2.5 py-1.5 border border-slate-100 flex items-center justify-between gap-2 text-[10px]">
                            @if($ticket->kategori_tiket === 'BACKBONE')
                                <div class="min-w-0">
                                    <span class="text-[8.5px] uppercase font-bold tracking-wider text-slate-400 block leading-tight">Dampak &amp; Area</span>
                                    <div class="flex items-center gap-1 mt-0.5 truncate">
                                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $ticket->status_link_impact === 'TOTAL_DOWN' ? 'bg-rose-500 animate-pulse' : 'bg-amber-500' }}"></span>
                                        <span class="font-bold truncate {{ $ticket->status_link_impact === 'TOTAL_DOWN' ? 'text-rose-600' : 'text-amber-600' }}">
                                            {{ str_replace('_', ' ', $ticket->status_link_impact ?? '-') }}
                                        </span>
                                    </div>
                                </div>
                            @else
                                <div class="min-w-0">
                                    <span class="text-[8.5px] uppercase font-bold tracking-wider text-slate-400 block leading-tight">CID / ODP</span>
                                    <div class="font-mono font-semibold text-slate-700 truncate mt-0.5">
                                        {{ $ticket->customer_id ?? 'Non-CID' }} <span class="text-slate-300">&bull;</span> {{ $ticket->customer_odp ?? '-' }}
                                    </div>
                                </div>
                            @endif

                            <div class="text-right shrink-0">
                                <span class="text-[8.5px] uppercase font-bold tracking-wider text-slate-400 block leading-tight">Waktu Buka</span>
                                <span class="font-mono text-slate-600 text-[10px] block mt-0.5">
                                    {{ $ticket->tanggal_open ? $ticket->tanggal_open->timezone('Asia/Jakarta')->format('d M, H:i') : '-' }}
                                </span>
                            </div>
                        </div>

                        <!-- Row 4: SLA & PIC Teknisi -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-1.5 text-[10.5px]">
                                <span class="text-slate-500 font-medium truncate">
                                    SLA: <strong class="text-slate-800 font-mono font-bold">{{ $ticket->sla_target_minutes }}m</strong> <span class="text-slate-400 text-[9.5px]">({{ $slaHours }}j)</span>
                                </span>

                                @if($ticket->activeStopClock)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-800 text-[9.5px] font-bold truncate max-w-[120px]" title="Jeda: {{ $ticket->activeStopClock->reason }}">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-ping shrink-0"></span>
                                        <span class="truncate">Jeda</span>
                                    </span>
                                @elseif($ticket->isOverdue() && $ticket->status !== 'CLOSE')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-[9.5px] font-bold shrink-0">
                                        <span>Overdue</span>
                                    </span>
                                @elseif($ticket->sla_status)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9.5px] font-bold shrink-0 {{ $ticket->sla_status === 'TEPAT' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                        <span>{{ $ticket->sla_status === 'TEPAT' ? '✓' : '✕' }} {{ $ticket->sla_status }} ({{ $ticket->net_mttr_minutes }}m)</span>
                                    </span>
                                @elseif($ticket->assignees->isEmpty())
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200 text-[9.5px] font-semibold shrink-0">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400 shrink-0"></span>
                                        <span>Menunggu Teknisi</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-teal-50 text-teal-700 border border-teal-200 text-[9.5px] font-semibold shrink-0">
                                        <span class="w-1.5 h-1.5 rounded-full bg-teal-500 shrink-0"></span>
                                        <span>On-Track</span>
                                    </span>
                                @endif
                            </div>

                            <div class="flex items-center gap-1.5 pt-1.5 border-t border-dashed border-slate-200 text-[10.5px]">
                                <svg class="w-3 h-3 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                <span class="font-semibold text-slate-700 truncate">
                                    {{ $lead ? $lead->name : 'Belum ditugaskan' }}
                                </span>
                                @if($ticket->assignees->count() > 1)
                                    <span class="px-1.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[9px] font-bold shrink-0" title="{{ $ticket->assignees->count() }} Anggota Tim">
                                        +{{ $ticket->assignees->count() - 1 }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Vertical Perforated Tear-Line -->
                <div class="cinema-ticket-perf" aria-hidden="true"></div>

                <!-- Right Ticket Stub (With Serrated / Scalloped Edge) -->
                <div class="cinema-ticket-stub">
                    <!-- Top: Live Status Pill -->
                    <span class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-extrabold uppercase tracking-wider border w-full shadow-2xs {{ $ticketTheme['badge'] }}">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $ticketTheme['dot'] }} {{ $ticket->status === 'PROSES' || $ticket->status === 'OPEN' ? 'animate-pulse' : '' }}"></span>
                        <span class="truncate">{{ str_replace('_', ' ', $ticket->status) }}</span>
                    </span>

                    <!-- Middle: Crisp SVG Ticket Barcode & Serial # -->
                    <div class="flex flex-col items-center gap-1 my-auto">
                        <svg class="cinema-ticket-barcode" width="56" height="22" viewBox="0 0 66 26" fill="none" style="width: 56px; height: 22px; opacity: 0.42;" aria-hidden="true">
                            <rect x="0" y="0" width="2.5" height="26" rx="0.5" fill="#1e293b"/>
                            <rect x="4.5" y="0" width="1.2" height="26" fill="#1e293b"/>
                            <rect x="7.5" y="0" width="3.5" height="26" rx="0.5" fill="#1e293b"/>
                            <rect x="13" y="2" width="1.2" height="22" fill="#1e293b"/>
                            <rect x="16" y="0" width="2" height="26" rx="0.5" fill="#1e293b"/>
                            <rect x="20" y="0" width="1.2" height="26" fill="#1e293b"/>
                            <rect x="23" y="0" width="4" height="26" rx="0.5" fill="#1e293b"/>
                            <rect x="29" y="3" width="1.2" height="20" fill="#1e293b"/>
                            <rect x="32" y="0" width="2" height="26" rx="0.5" fill="#1e293b"/>
                            <rect x="36" y="0" width="3" height="26" rx="0.5" fill="#1e293b"/>
                            <rect x="41" y="0" width="1.2" height="26" fill="#1e293b"/>
                            <rect x="44" y="2" width="2.5" height="22" rx="0.5" fill="#1e293b"/>
                            <rect x="48.5" y="0" width="1.2" height="26" fill="#1e293b"/>
                            <rect x="51.5" y="0" width="3.5" height="26" rx="0.5" fill="#1e293b"/>
                            <rect x="57" y="0" width="1.2" height="26" fill="#1e293b"/>
                            <rect x="60" y="0" width="2" height="26" rx="0.5" fill="#1e293b"/>
                            <rect x="63.5" y="0" width="2.5" height="26" rx="0.5" fill="#1e293b"/>
                        </svg>
                        <span class="text-[9.5px] font-mono font-bold tracking-wider text-slate-500">#{{ str_pad($ticket->id, 4, '0', STR_PAD_LEFT) }}</span>
                    </div>

                    <!-- Bottom: Detail CTA -->
                    <a href="{{ route('tickets.show', $ticket) }}"
                       class="w-full inline-flex items-center justify-center gap-1 px-2 py-1.5 rounded-lg font-extrabold text-[11px] text-white shadow-sm hover:brightness-105 active:scale-95 transition-all cursor-pointer"
                       style="background: var(--gomsn-active-bg) !important;">
                        <span>Detail</span>
                        <svg class="w-3 h-3 transform group-hover:translate-x-0.5 transition-transform" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                </div>
            </div>
        @empty
            <div class="col-span-full bg-white rounded-3xl border border-dashed border-slate-300 p-12 text-center text-slate-500">
                <div class="w-16 h-16 rounded-2xl bg-teal-50 text-[#0D9488] mx-auto flex items-center justify-center mb-3">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                </div>
                <h4 class="font-heading font-bold text-base text-slate-800">Tidak ada tiket gangguan ditemukan</h4>
                <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">
                    Kriteria pencarian atau filter yang dipilih tidak memiliki data tiket yang cocok.
                </p>
                <div class="mt-4 flex items-center justify-center gap-3">
                    <a href="{{ route('tickets.index') }}" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-xl transition">
                        Reset Filter
                    </a>
                </div>
            </div>
        @endforelse
    </div>

    <!-- Pagination -->
    <div class="mt-4">
        {{ $tickets->links() }}
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL BUKA TIKET BACKBONE (BDG-) -->
<!-- ========================================================================= -->
<div id="modal-backbone" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl border border-slate-200/80 overflow-hidden transform transition-all animate-in fade-in zoom-in-95 duration-200">
        <!-- Modal Header Banner -->
        <div class="px-6 py-5 text-white flex items-center justify-between"
             style="background: var(--gomsn-header-bg) !important;">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center text-[#5eead4]">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </div>
                <div>
                    <h3 class="font-heading font-extrabold text-base sm:text-lg text-white">Buka Tiket Backbone FO</h3>
                    <p class="text-xs text-teal-200/80">Format nomor otomatis: <span class="font-mono text-[#5eead4] font-bold">BDG-YYYYMMDD-XXX</span></p>
                </div>
            </div>
            <button type="button" onclick="closeBackboneModal()" class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 active:scale-95 text-white flex items-center justify-center transition cursor-pointer shrink-0" aria-label="Tutup Modal">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form method="POST" action="{{ route('tickets.backbone.store') }}" class="p-6 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Segmen Backbone *</label>
                <input type="text" name="backbone_segment" required placeholder="Contoh: BDG-SRE-01 / Jalur Transmisi Selatan"
                       list="segment-list"
                       class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                <datalist id="segment-list">
                    @foreach($slaMatrix->where('kategori_tiket', 'BACKBONE') as $s)
                        <option value="{{ $s->backbone_segment }}">{{ $s->backbone_segment }} (SLA: {{ $s->sla_minutes }}m)</option>
                    @endforeach
                </datalist>
                <p class="text-[11px] text-slate-400 mt-1">SLA otomatis ditentukan berdasarkan segmen dan tingkat prioritas.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Status Dampak Link *</label>
                    <select name="status_link_impact" required class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                        <option value="TOTAL_DOWN">TOTAL DOWN (Layanan Padam Penuh)</option>
                        <option value="DEGRADED">DEGRADED (Kualitas Turun / Redaman Tinggi)</option>
                        <option value="NO_IMPACT">NO IMPACT (Proteksi / Kabel Cadangan)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Prioritas Penanganan *</label>
                    <select name="priority" required class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                        <option value="P1">P1 - Kritis (SLA Standar 180m)</option>
                        <option value="P2" selected>P2 - Mayor (SLA Standar 360m)</option>
                        <option value="P3">P3 - Minor (SLA Standar 480m)</option>
                        <option value="P4">P4 - Terencana (SLA Standar 720m)</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Wilayah / Area *</label>
                    <input type="text" name="wilayah" required placeholder="Contoh: Soreang / Bandung Selatan"
                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Tipe Penanganan Teknis *</label>
                    <input type="text" name="tipe_penanganan" required placeholder="Contoh: Splicing / Cut FO / Bending"
                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Indikasi Masalah / Problem Awal</label>
                <textarea name="notes" rows="2" placeholder="Catatan indikasi alarm NMS, hasil OTDR awal, atau keterangan tim..."
                          class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2 text-slate-800 transition"></textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button type="button" onclick="closeBackboneModal()"
                        class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs sm:text-sm rounded-xl transition cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="px-5 py-2.5 rounded-xl font-bold text-xs sm:text-sm text-white shadow-md shadow-teal-950/20 cursor-pointer transition"
                        style="background: var(--gomsn-active-bg) !important;">
                    Simpan &amp; Terbitkan Tiket
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL BUKA TIKET BROADBAND (BRD-) DENGAN LIVE IMS SEARCH -->
<!-- ========================================================================= -->
<div id="modal-broadband" class="hidden fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl border border-slate-200/80 overflow-hidden transform transition-all animate-in fade-in zoom-in-95 duration-200">
        <!-- Modal Header Banner -->
        <div class="px-6 py-5 text-white flex items-center justify-between"
             style="background: var(--gomsn-header-bg) !important;">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center text-emerald-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.393 9.929c5.857-5.858 15.355-5.858 21.213 0"/></svg>
                </div>
                <div>
                    <h3 class="font-heading font-extrabold text-base sm:text-lg text-white">Buka Tiket Broadband Maintenance</h3>
                    <p class="text-xs text-teal-200/80">Format nomor otomatis: <span class="font-mono text-emerald-300 font-bold">BRD-YYYYMMDD-XXX</span></p>
                </div>
            </div>
            <button type="button" onclick="closeBroadbandModal()" class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 active:scale-95 text-white flex items-center justify-center transition cursor-pointer shrink-0" aria-label="Tutup Modal">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form method="POST" action="{{ route('tickets.broadband.store') }}" class="p-6 space-y-4">
            @csrf
            <!-- Live IMS Search Card -->
            <div class="bg-teal-50/60 rounded-2xl p-3.5 border border-teal-200/60 space-y-2">
                <label class="block text-xs font-bold text-teal-900 uppercase tracking-wider">Cari Data Pelanggan di IMS (Opsional)</label>
                <div class="flex gap-2">
                    <input type="text" id="input_cid" name="customer_id" placeholder="Masukkan Nomor Internet (contoh: 1010222) / Nama Pelanggan"
                           class="w-full text-xs sm:text-sm rounded-xl border border-teal-300 bg-white focus:border-teal-600 focus:ring-teal-600 px-3.5 py-2 text-slate-800 transition">
                    <button type="button" onclick="lookupImsCustomer()"
                            class="px-4 py-2 bg-[#0D9488] hover:bg-[#0b7a70] text-white text-xs font-bold rounded-xl shrink-0 transition cursor-pointer">
                        Cari IMS
                    </button>
                </div>
                <div id="ims_lookup_status" class="text-[11px] text-teal-800 font-medium hidden"></div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Nama Pelanggan *</label>
                    <input type="text" id="input_cust_name" name="customer_name" required placeholder="Nama lengkap pelanggan"
                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">No. WhatsApp / Telp *</label>
                    <input type="text" id="input_cust_phone" name="customer_phone" required placeholder="Contoh: 08123456789"
                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">ODP</label>
                    <input type="text" id="input_cust_odp" name="customer_odp" placeholder="ODP-SRE-01"
                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3 py-2 text-slate-800 transition">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">OLT / POP</label>
                    <input type="text" id="input_cust_olt" name="customer_olt" placeholder="OLT-SRE-HUA"
                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3 py-2 text-slate-800 transition">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Prioritas *</label>
                    <select name="priority" required class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3 py-2 text-slate-800 transition">
                        <option value="P1">P1 (Kritis - 180m)</option>
                        <option value="P2" selected>P2 (Standar - 240m)</option>
                        <option value="P3">P3 (Minor - 360m)</option>
                        <option value="P4">P4 (Rendah - 480m)</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Alamat Pelanggan</label>
                <textarea id="input_cust_address" name="customer_address" rows="2" placeholder="Alamat lengkap lokasi gangguan..."
                          class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2 text-slate-800 transition"></textarea>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Uraian Kendala / Keluhan Masalah</label>
                <textarea name="notes" rows="2" placeholder="LOS merah / Modem restart terus / Redaman tinggi..."
                          class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2 text-slate-800 transition"></textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button type="button" onclick="closeBroadbandModal()"
                        class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs sm:text-sm rounded-xl transition cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="px-5 py-2.5 rounded-xl font-bold text-xs sm:text-sm text-white shadow-md shadow-emerald-950/20 bg-emerald-600 hover:bg-emerald-700 cursor-pointer transition">
                    Simpan &amp; Terbitkan Tiket
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openBackboneModal() {
    document.getElementById('modal-backbone').classList.remove('hidden');
}
function closeBackboneModal() {
    document.getElementById('modal-backbone').classList.add('hidden');
}
function openBroadbandModal() {
    document.getElementById('modal-broadband').classList.remove('hidden');
}
function closeBroadbandModal() {
    document.getElementById('modal-broadband').classList.add('hidden');
}

// Live lookup ke IMS (§7.1, AC-11)
function lookupImsCustomer() {
    const cidInput = document.getElementById('input_cid');
    const statusDiv = document.getElementById('ims_lookup_status');
    const term = cidInput.value.trim();

    if (!term) {
        statusDiv.classList.remove('hidden');
        statusDiv.className = 'text-[11px] text-amber-600 font-medium';
        statusDiv.innerText = 'Silakan masukkan nomor internet atau nama pelanggan.';
        return;
    }

    statusDiv.classList.remove('hidden');
    statusDiv.className = 'text-[11px] text-teal-700 font-medium';
    statusDiv.innerText = 'Mencari di database IMS (view_batchjob)...';

    fetch(`{{ route('tickets.ims.search') }}?q=${encodeURIComponent(term)}`)
        .then(res => res.json())
        .then(data => {
            if (data.available && data.customers && data.customers.length > 0) {
                const c = data.customers[0];
                document.getElementById('input_cid').value = c.nomor_internet || c.cid || '';
                document.getElementById('input_cust_name').value = c.name || c.nama || '';
                document.getElementById('input_cust_phone').value = c.phone || c.telepon || '';
                document.getElementById('input_cust_odp').value = c.odp || '';
                document.getElementById('input_cust_olt').value = c.olt || c.pop || '';
                document.getElementById('input_cust_address').value = c.address || c.alamat || '';

                statusDiv.className = 'text-[11px] text-emerald-700 font-bold';
                statusDiv.innerText = `✓ Ditemukan di IMS: ${c.name || c.nama} (No. Internet: ${c.nomor_internet || c.id_pelanggan}) ${c.odp ? '• ODP: ' + c.odp : ''}`;
            } else {
                statusDiv.className = 'text-[11px] text-amber-700 font-bold';
                statusDiv.innerText = `⚠️ Data tidak ditemukan di IMS atau server IMS offline. Anda tetap dapat melanjutkan secara manual (AC-11).`;
            }
        })
        .catch(err => {
            statusDiv.className = 'text-[11px] text-amber-700 font-bold';
            statusDiv.innerText = `⚠️ Tidak dapat menghubungi server IMS. Mode pengisian manual aktif (AC-11).`;
        });
}
</script>
@endsection
