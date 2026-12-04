<x-app-layout>
    <div class="space-y-6" x-data="{ 
        detailModal: false,
        rejectModal: false, 
        employeeModal: false,
        selectedEmployee: null,
        selectedActionUrl: '', 
        selectedNomor: '',
        activeItem: null,
        showRejectReason: false,
        rejectReason: '',
        openDetail(item) {
            this.activeItem = item;
            this.showRejectReason = false;
            this.rejectReason = '';
            this.detailModal = true;
        },
        openEmployee(employee) {
            this.selectedEmployee = employee;
            this.employeeModal = true;
        },
        openReject(url, nomor) {
            this.selectedActionUrl = url;
            this.selectedNomor = nomor;
            this.rejectModal = true;
        }
    }">
        <!-- Top Page Header Banner (Sculpted Metallic Ocean Teal matching Dashboard) -->
        <div class="gomsn-themed-banner relative overflow-hidden rounded-2xl border border-cyan-400/30 shadow-[0_4px_20px_rgba(2,43,58,0.35)] p-4 sm:py-4 sm:px-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 select-none"
             style="background: var(--gomsn-header-bg) !important;">
            
            <!-- Gloss Highlights (Top & Bottom Rims) -->
            <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-[#5eead4]/70 to-transparent pointer-events-none"></div>
            <div class="absolute inset-x-4 bottom-0 h-[1px] bg-gradient-to-r from-transparent via-[#2dd4bf]/35 to-transparent pointer-events-none"></div>

            <!-- Ambient Cyan Fluid Wave Glow on Right -->
            <svg class="absolute right-0 top-0 bottom-0 h-full w-2/3 pointer-events-none opacity-40" viewBox="0 0 350 70" fill="none" preserveAspectRatio="none">
                <path d="M 0 70 C 90 20 180 60 350 10 L 350 70 Z" fill="url(#approvalsWaveGrad)"/>
                <path d="M 50 70 C 130 15 220 50 350 20" stroke="rgba(94, 234, 212, 0.4)" stroke-width="1.5" fill="none"/>
                <defs>
                    <linearGradient id="approvalsWaveGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#14b8a6" stop-opacity="0.1"/>
                        <stop offset="70%" stop-color="#2dd4bf" stop-opacity="0.25"/>
                        <stop offset="100%" stop-color="#5eead4" stop-opacity="0.35"/>
                    </linearGradient>
                </defs>
            </svg>

            <!-- Left: Glowing Check Badge Icon + Title -->
            <div class="relative z-10 flex items-center gap-3.5 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center text-cyan-300 shrink-0 shadow-inner">
                    <svg class="w-6 h-6 text-cyan-300 drop-shadow-[0_0_8px_rgba(45,212,191,0.5)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>

                <div class="min-w-0">
                    <h1 class="font-heading text-base sm:text-lg font-bold text-white tracking-tight leading-snug">
                        Persetujuan Pengajuan Karyawan
                    </h1>
                    <p class="text-[11px] sm:text-[13px] text-teal-100/85 mt-0.5 leading-relaxed">
                        Verifikasi dan setujui permohonan kasbon, pengadaan barang, atau stok tim divisi sebelum diteruskan ke Finance.
                    </p>
                </div>
            </div>
        </div>

        <!-- 4 Metric KPI Cards (2x2 Grid on Mobile, 4 Columns on Desktop) -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <!-- Card 1: Total Pengajuan -->
            <div class="p-3.5 sm:p-4 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center gap-3">
                <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-teal-50 border border-teal-100 text-teal-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="block text-[11px] sm:text-xs font-semibold text-slate-500 truncate">Total Pengajuan</span>
                    <span id="kpi-total-count" class="text-lg sm:text-2xl font-extrabold text-slate-800 leading-tight block">{{ $totalCount }}</span>
                </div>
            </div>

            <!-- Card 2: Disetujui -->
            <div class="p-3.5 sm:p-4 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center gap-3">
                <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="block text-[11px] sm:text-xs font-semibold text-slate-500 truncate">Disetujui</span>
                    <span id="kpi-approved-count" class="text-lg sm:text-2xl font-extrabold text-slate-800 leading-tight block">{{ $approvedCount }}</span>
                </div>
            </div>

            <!-- Card 3: Ditolak -->
            <div class="p-3.5 sm:p-4 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center gap-3">
                <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-rose-50 border border-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 9l-6 6m0-6l6 6"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="block text-[11px] sm:text-xs font-semibold text-slate-500 truncate">Ditolak</span>
                    <span id="kpi-rejected-count" class="text-lg sm:text-2xl font-extrabold text-slate-800 leading-tight block">{{ $rejectedCount }}</span>
                </div>
            </div>

            <!-- Card 4: Total Dana -->
            <div class="p-3.5 sm:p-4 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center gap-3">
                <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-amber-50 border border-amber-100 text-amber-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <rect x="2" y="6" width="20" height="12" rx="2"/>
                        <circle cx="12" cy="12" r="2"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12h.01M18 12h.01"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="block text-[11px] sm:text-xs font-semibold text-slate-500 truncate">Total Dana</span>
                    <span id="kpi-total-dana" class="text-sm sm:text-xl font-extrabold text-slate-800 leading-tight block truncate">Rp {{ number_format((float) $totalDana, 0, ',', '.') }}</span>
                </div>
            </div>
        </div>

        <!-- Filter & Search Card (Responsive Grid on Mobile & Desktop) -->
        @php
            $months = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
            ];
            $curSelectedMonth = isset($selectedMonth) ? $selectedMonth : (request()->has('month') ? request('month') : (request()->has('bulan') ? request('bulan') : (int) date('n')));
            $curSelectedYear = isset($selectedYear) ? $selectedYear : (request()->has('year') ? request('year') : (request()->has('tahun') ? request('tahun') : (int) date('Y')));
            $hasActiveFilter = (bool) (
                request('jenis') || 
                (request('status') && request('status') !== 'all') || 
                request('divisi') || 
                (request()->filled('month') && request('month') !== 'all' && (int)request('month') !== (int)date('n')) || 
                (request()->filled('year') && request('year') !== 'all' && (int)request('year') !== (int)date('Y'))
            );
        @endphp
        <div x-data="{ openFilter: false }" class="bg-white rounded-2xl border border-slate-200/90 p-4 sm:p-5 shadow-2xs space-y-3">
            <form method="GET" action="{{ route('gomsn.pengajuan.approvals') }}" class="flex flex-col gap-3">
                <!-- Row Dropdown Filters (Di mobile default tertutup / hidden, terbuka saat tombol filter diklik) -->
                <div :class="openFilter ? 'block' : 'hidden sm:block'" class="order-2 sm:order-1 pt-1 sm:pt-0">
                    <div class="grid grid-cols-2 sm:grid-cols-4 lg:flex lg:flex-wrap items-center gap-2.5">
                    <!-- Dropdown Jenis -->
                    <div class="col-span-1 lg:w-36">
                        <select name="jenis" class="w-full text-xs rounded-xl border border-slate-300 py-2.5 px-3 focus:ring-teal-700 focus:border-teal-700 bg-white font-medium text-slate-700">
                            <option value="">Semua Jenis</option>
                            <option value="DANA" {{ request('jenis') === 'DANA' ? 'selected' : '' }}>Kasbon Dana</option>
                            <option value="BELI" {{ request('jenis') === 'BELI' ? 'selected' : '' }}>Pengadaan (Beli)</option>
                            <option value="STOK" {{ request('jenis') === 'STOK' ? 'selected' : '' }}>Stok Gudang</option>
                            <option value="PERMINTAAN" {{ request('jenis') === 'PERMINTAAN' ? 'selected' : '' }}>Permintaan</option>
                        </select>
                    </div>

                    <!-- Dropdown Status -->
                    <div class="col-span-1 lg:w-40">
                        <select name="status" class="w-full text-xs rounded-xl border border-slate-300 py-2.5 px-3 focus:ring-teal-700 focus:border-teal-700 bg-white font-medium text-slate-700">
                            <option value="all">Semua Status</option>
                            <option value="menunggu_atasan" {{ request('status') === 'menunggu_atasan' ? 'selected' : '' }}>Menunggu Atasan</option>
                            <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Disetujui Atasan</option>
                            <option value="menunggu_finance" {{ request('status') === 'menunggu_finance' ? 'selected' : '' }}>Menunggu Finance</option>
                            <option value="selesai" {{ request('status') === 'selesai' ? 'selected' : '' }}>Selesai</option>
                            <option value="ditolak" {{ request('status') === 'ditolak' ? 'selected' : '' }}>Ditolak</option>
                        </select>
                    </div>

                    <!-- Dropdown Divisi -->
                    <div class="col-span-1 lg:w-36">
                        <select name="divisi" class="w-full text-xs rounded-xl border border-slate-300 py-2.5 px-3 focus:ring-teal-700 focus:border-teal-700 bg-white font-medium text-slate-700">
                            <option value="">Semua Divisi</option>
                            @foreach (($divisions ?? collect()) as $div)
                                <option value="{{ $div }}" {{ request('divisi') === $div ? 'selected' : '' }}>{{ $div }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Dropdown Bulan -->
                    <div class="col-span-1 lg:w-36">
                        <select name="month" class="w-full text-xs rounded-xl border border-slate-300 py-2.5 px-3 focus:ring-teal-700 focus:border-teal-700 bg-white font-medium text-slate-700">
                            <option value="all" {{ (string) $curSelectedMonth === 'all' || (string) $curSelectedMonth === '' ? 'selected' : '' }}>Semua Bulan</option>
                            @foreach ($months as $num => $mName)
                            <option value="{{ $num }}" {{ (string) $curSelectedMonth === (string) $num ? 'selected' : '' }}>
                                {{ $mName }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Dropdown Tahun -->
                    <div class="col-span-1 lg:w-32">
                        <select name="year" class="w-full text-xs rounded-xl border border-slate-300 py-2.5 px-3 focus:ring-teal-700 focus:border-teal-700 bg-white font-medium text-slate-700">
                            <option value="all" {{ (string) $curSelectedYear === 'all' || (string) $curSelectedYear === '' ? 'selected' : '' }}>Semua Tahun</option>
                            @for ($y = date('Y') + 1; $y >= 2024; $y--)
                            <option value="{{ $y }}" {{ (string) $curSelectedYear === (string) $y ? 'selected' : '' }}>
                                {{ $y }}
                            </option>
                            @endfor
                        </select>
                    </div>

                    <!-- Action Buttons (Filter, Refresh & Export Excel) -->
                    <div class="col-span-2 sm:col-span-4 lg:w-auto flex flex-wrap items-center gap-2">
                        <button type="submit" 
                                style="background-color: #2563EB !important; color: #ffffff !important;"
                                class="flex-1 lg:flex-initial justify-center hover:opacity-90 text-white font-bold text-xs px-4 py-2.5 rounded-xl inline-flex items-center gap-1.5 shadow-2xs transition cursor-pointer">
                            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                            </svg>
                            <span>Filter</span>
                        </button>

                        <a href="{{ route('gomsn.pengajuan.approvals') }}" 
                           style="background-color: #475569 !important; color: #ffffff !important;"
                           class="flex-1 lg:flex-initial justify-center hover:opacity-90 text-white font-bold text-xs px-4 py-2.5 rounded-xl inline-flex items-center gap-1.5 shadow-2xs transition cursor-pointer">
                            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span>Refresh</span>
                        </a>

                        <button type="submit"
                                name="export"
                                value="excel"
                                title="Export Excel"
                                class="flex-initial justify-center bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs p-2.5 sm:px-4 sm:py-2.5 rounded-xl inline-flex items-center gap-1.5 shadow-2xs transition cursor-pointer">
                            <svg class="w-4 h-4 sm:w-3.5 sm:h-3.5 text-white shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            <span class="hidden sm:inline">Export Excel</span>
                        </button>
                    </div>
                </div>
            </div>

                <!-- Row Search Bar (Di mobile tampil paling atas dengan tombol toggle Filter) -->
                <div class="order-1 sm:order-2 flex items-center gap-2">
                    <div class="relative flex-1">
                        <input type="text" name="search" value="{{ request('search') }}" 
                               placeholder="Cari ID / Username / Jenis..."
                               class="w-full text-xs rounded-xl border border-slate-300 py-2.5 px-3.5 focus:ring-teal-700 focus:border-teal-700 placeholder-slate-400 bg-white">
                    </div>

                    <!-- Mobile-only Filter Dropdown Toggle Button (Default Tertutup) -->
                    <button type="button" @click="openFilter = !openFilter"
                            class="sm:hidden px-3 py-2.5 rounded-xl font-bold text-xs border border-slate-300 hover:bg-slate-50 text-slate-700 transition inline-flex items-center gap-1.5 shrink-0 cursor-pointer shadow-2xs"
                            :class="openFilter ? 'bg-teal-50 text-teal-700 border-teal-300' : 'bg-white'"
                            title="Tampilkan / Sembunyikan Filter">
                        <svg class="w-3.5 h-3.5 text-teal-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                        </svg>
                        <span>Filter</span>
                        @if($hasActiveFilter)
                            <span class="w-2 h-2 rounded-full bg-teal-500 animate-pulse"></span>
                        @endif
                        <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="openFilter ? 'rotate-180 text-teal-600' : 'text-slate-400'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <button type="submit" 
                            style="background: var(--gomsn-active-bg) !important; color: #ffffff !important;"
                            class="hover:opacity-90 text-white font-bold text-xs px-4 sm:px-5 py-2.5 rounded-xl inline-flex items-center gap-1.5 shadow-2xs transition shrink-0 cursor-pointer">
                        <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <span>Cari</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Daftar Pengajuan (Responsive Card Grid) -->
        <div class="bg-white rounded-3xl border border-slate-200/90 shadow-2xs overflow-hidden">
            <!-- Header Banner -->
            <div class="gomsn-themed-banner px-5 py-4 text-white flex items-center justify-between font-bold text-sm tracking-wide"
                 style="background: var(--gomsn-header-bg) !important; color: #ffffff !important;">
                <div class="flex items-center gap-2.5 text-white">
                    <span class="w-7 h-7 rounded-lg bg-white/15 flex items-center justify-center font-mono text-sm font-bold">#</span>
                    <span>Daftar Pengajuan</span>
                </div>
                <span class="px-3 py-1 rounded-full bg-white/15 text-xs text-white font-semibold">
                    Total: <span id="approvals-total-count">{{ $pengajuanList->total() }}</span> data
                </span>
            </div>

            <div id="approvals-empty-state" class="p-6 bg-slate-50/50 {{ $pengajuanList->isEmpty() ? '' : 'hidden' }}">
                <div class="py-12 px-4 text-center bg-white rounded-2xl border border-slate-200/70">
                    <div class="max-w-xs mx-auto space-y-2">
                        <div class="w-12 h-12 rounded-full bg-slate-100 mx-auto flex items-center justify-center text-slate-400 text-xl font-bold">
                            ✓
                        </div>
                        <p class="font-bold text-slate-700 text-sm">Tidak ada data pengajuan karyawan</p>
                        <p class="text-xs text-slate-400 leading-relaxed">Semua permohonan dari karyawan telah diproses atau filter pencarian tidak menemukan hasil.</p>
                    </div>
                </div>
            </div>
                <!-- DESKTOP VIEW: Table List (hidden md:table / visible on desktop) -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-700 font-extrabold uppercase tracking-wider text-[11px]">
                                <th class="py-3.5 px-4 font-extrabold whitespace-nowrap">No. Pengajuan</th>
                                <th class="py-3.5 px-4 font-extrabold whitespace-nowrap">Tanggal</th>
                                <th class="py-3.5 px-4 font-extrabold whitespace-nowrap">Pengaju</th>
                                <th class="py-3.5 px-3 font-extrabold text-center whitespace-nowrap">Jenis</th>
                                <th class="py-3.5 px-3 font-extrabold text-center whitespace-nowrap">Detail Pengajuan</th>
                                <th class="py-3.5 px-3 font-extrabold text-center whitespace-nowrap">Status</th>
                                <th class="py-3.5 px-4 font-extrabold text-center whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="approvals-table-tbody" class="divide-y divide-slate-100 bg-white">
                            @foreach ($pengajuanList as $item)
                                @include('gomsn.pengajuan.partials.approval_row', ['item' => $item])
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- MOBILE VIEW: Cards Container (md:hidden) -->
                <div id="approvals-mobile-container" class="md:hidden p-3.5 sm:p-4 space-y-3.5 {{ $pengajuanList->isEmpty() ? 'hidden' : '' }}">
                    @foreach ($pengajuanList as $item)
                        @include('gomsn.pengajuan.partials.approval_card', ['item' => $item])
                    @endforeach
                </div>

            @if ($pengajuanList->hasPages())
            <div class="p-4 border-t border-slate-200 bg-white">
                {{ $pengajuanList->withQueryString()->links() }}
            </div>
            @endif
        </div>


        <!-- Modal Tolak Cepat -->
        <div x-show="rejectModal" 
             x-cloak 
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-xl border border-slate-200" 
                 @click.outside="rejectModal = false">
                <div class="flex items-center gap-3 text-rose-600">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 border border-rose-100 flex items-center justify-center font-bold text-lg shrink-0">
                        ✕
                    </div>
                    <div>
                        <h3 class="font-heading font-bold text-base text-slate-800">Tolak Pengajuan Karyawan</h3>
                        <p class="text-xs text-slate-500 font-mono" x-text="selectedNomor"></p>
                    </div>
                </div>

                <form :action="selectedActionUrl" method="POST" class="space-y-4">
                    @csrf
                    <input type="hidden" name="stage" value="atasan">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Penolakan <span class="text-rose-500">*</span></label>
                        <textarea name="reason" rows="3" required placeholder="Jelaskan alasan penolakan agar karyawan dapat memahami atau merevisi pengajuan..." class="w-full text-xs rounded-xl border border-slate-300 p-2.5 focus:ring-2 focus:ring-rose-200 focus:border-rose-500"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="rejectModal = false" class="btn-secondary !px-4 !py-2 text-xs">
                            Batal
                        </button>
                        <button type="submit" class="btn-primary !px-5 !py-2 text-xs bg-rose-600 hover:bg-rose-700">
                            Tolak Pengajuan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- MODAL DETAIL PENGAJUAN LENGKAP UNTUK ATASAN   -->
        <!-- ============================================== -->
        <div x-show="detailModal" 
             x-cloak 
             class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-2.5 sm:p-4 bg-slate-900/60 backdrop-blur-xs transition-opacity"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0">

            <div class="relative bg-white rounded-2xl max-w-4xl lg:max-w-5xl w-full shadow-2xl overflow-hidden border border-slate-200 transform transition-all my-auto sm:my-8 max-h-[94vh] sm:max-h-[90vh] flex flex-col"
                 @click.away="detailModal = false">

                <!-- Header Modal Sesuai Tema (#155E63 -> #1F2937) -->
                <div class="px-4 py-3 sm:px-6 sm:py-4 text-white flex items-center justify-between shrink-0" style="background: var(--gomsn-header-bg) !important; color: #ffffff !important;">
                    <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                        <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-white/15 flex items-center justify-center shrink-0 shadow-inner">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-bold text-sm sm:text-base tracking-wide text-white leading-tight truncate">Detail Pengajuan Karyawan</h3>
                            <div class="flex items-center gap-1.5 sm:gap-2 mt-0.5 flex-wrap">
                                <span class="text-[11px] sm:text-xs text-white/80 font-mono" x-text="activeItem?.nomor"></span>
                                <span class="text-white/40 text-[10px] sm:text-xs">•</span>
                                <span class="text-[11px] sm:text-xs text-white/80" x-text="activeItem?.created_at"></span>
                            </div>
                        </div>
                    </div>
                    <button type="button" @click="detailModal = false" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center font-bold text-lg leading-none transition cursor-pointer shrink-0 ml-2">
                        &times;
                    </button>
                </div>

                <!-- Body Modal -->
                <div class="p-3.5 sm:p-6 space-y-4 sm:space-y-5 flex-1 overflow-y-auto" x-show="activeItem">
                    <!-- Top Two Cards: Informasi Pengaju & Informasi Keuangan -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5 sm:gap-4">
                        <!-- Card 1: Informasi Pengaju -->
                        <div class="border border-slate-200/90 rounded-2xl p-3.5 sm:p-4 bg-slate-50/70 space-y-3 shadow-xs">
                            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">Informasi Pengaju</span>
                            <div class="space-y-2.5 text-xs">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-xl bg-teal-50 border border-teal-200 text-teal-700 flex items-center justify-center shrink-0 font-bold">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-[11px] block leading-none">Nama Karyawan</span>
                                        <strong class="text-slate-900 font-bold text-xs" x-text="activeItem?.userName"></strong>
                                        <span class="text-[10px] text-slate-400 font-mono ml-1" x-text="activeItem?.userEmployeeCode ? '(' + activeItem.userEmployeeCode + ')' : ''"></span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center shrink-0">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M6 6V5a3 3 0 013-3h2a3 3 0 013 3v1h2a2 2 0 012 2v3.57A22.952 22.952 0 0110 13a22.95 22.95 0 01-8-1.43V8a2 2 0 012-2h2zm2-1a1 1 0 011-1h2a1 1 0 011 1v1H8V5zm1 5a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1z" clip-rule="evenodd"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-[11px] block leading-none">Divisi / Bagian</span>
                                        <strong class="text-slate-800 text-xs" x-text="activeItem?.userDivision"></strong>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-700 flex items-center justify-center shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-[11px] block leading-none">Jenis Pengajuan</span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold uppercase tracking-wide"
                                              :class="activeItem?.jenis === 'stok' ? 'bg-amber-100 text-amber-800' : (activeItem?.jenis === 'beli' ? 'bg-blue-100 text-blue-800' : (activeItem?.jenis === 'permintaan' ? 'bg-cyan-100 text-cyan-800' : 'bg-emerald-100 text-emerald-800'))"
                                              x-text="activeItem?.jenis"></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card 2: Informasi Keuangan -->
                        <div class="border border-slate-200/90 rounded-2xl p-4 bg-slate-50/70 space-y-3">
                            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">Informasi Keuangan</span>
                            <div class="space-y-2.5 text-xs">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center shrink-0 font-bold">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/><path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9zM4 13a1 1 0 011-1h1a1 1 0 110 2H5a1 1 0 01-1-1zm5-1a1 1 0 100 2h1a1 1 0 100-2H9z" clip-rule="evenodd"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-[11px] block leading-none">Total Estimasi</span>
                                        <strong class="text-slate-900 font-extrabold text-sm" x-text="activeItem?.totalFormatted"></strong>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-xl bg-amber-50 border border-amber-200 text-amber-700 flex items-center justify-center shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-[11px] block leading-none">Waktu Diajukan</span>
                                        <span class="text-slate-800 font-medium text-xs" x-text="activeItem?.created_at"></span>
                                    </div>
                                </div>
                                <div class="flex items-start gap-3">
                                    <div class="w-8 h-8 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center shrink-0 mt-0.5">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10c0 3.866-3.582 7-8 7a8.841 8.841 0 01-4.083-.98L2 17l1.338-3.123C2.493 12.767 2 11.434 2 10c0-3.866 3.582-7 8-7s8 3.134 8 7zM7 9H5v2h2V9zm8 0h-2v2h2V9zm-4 0H9v2h2V9z" clip-rule="evenodd"/></svg>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <span class="text-slate-500 text-[11px] block leading-none">Keterangan / Keperluan</span>
                                        <span class="text-slate-800 font-medium text-xs block mt-1" x-text="activeItem?.keperluan || '-'"></span>

                                        <!-- Personel di bawah Keterangan / Keperluan -->
                                        <template x-if="activeItem?.personelList && activeItem.personelList.length">
                                            <div class="mt-2.5 pt-2 border-t border-slate-200/80">
                                                <span class="text-[10px] font-bold uppercase tracking-wider text-teal-700 block mb-1">
                                                    Personel:
                                                </span>
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <template x-for="person in activeItem.personelList" :key="person">
                                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-xs font-bold bg-teal-50 text-teal-800 border border-teal-200">
                                                            <span>👤</span>
                                                            <span x-text="person"></span>
                                                        </span>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Detail Barang Table Sesuai Mockup (Responsive Table & Mobile Cards) -->
                    <div class="border border-slate-200/90 rounded-2xl overflow-hidden shadow-2xs">
                        <div class="px-4 py-2.5 sm:px-5 sm:py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2 font-bold text-xs text-slate-700">
                            <div class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                </svg>
                                <span>Rincian Item Pengajuan</span>
                            </div>
                            <span class="text-[11px] font-normal text-slate-400 font-mono" x-show="activeItem?.details?.length">
                                (<span x-text="activeItem?.details?.length || 0"></span> item)
                            </span>
                        </div>

                        <!-- 1. Tampilan Desktop Table (hidden on mobile) -->
                        <div class="hidden sm:block overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="border-b border-slate-200 bg-white font-bold text-slate-700">
                                        <th class="py-3 px-4 w-10 text-center">#</th>
                                        <th class="py-3 px-4">Nama Barang / Keperluan</th>
                                        <th class="py-3 px-4 text-center">Jumlah</th>
                                        <th class="py-3 px-4 text-right">Harga Satuan</th>
                                        <th class="py-3 px-4 text-right">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <template x-for="(detail, idx) in (activeItem?.details || [])" :key="idx">
                                        <tr class="hover:bg-slate-50/50">
                                            <td class="py-3 px-4 text-center text-slate-400 font-mono" x-text="idx + 1"></td>
                                            <td class="py-3 px-4 font-semibold text-slate-800" x-text="detail.name"></td>
                                            <td class="py-3 px-4 text-center font-bold text-slate-800">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 font-mono text-xs">
                                                    <span x-text="detail.qty"></span>
                                                    <span class="text-slate-500 font-normal ml-1" x-text="detail.satuan"></span>
                                                </span>
                                            </td>
                                            <td class="py-3 px-4 text-right text-slate-600 font-mono" x-text="detail.unitPrice"></td>
                                            <td class="py-3 px-4 text-right font-bold text-slate-900 font-mono" x-text="detail.subtotal"></td>
                                        </tr>
                                    </template>
                                    <template x-if="!activeItem?.details?.length">
                                        <tr>
                                            <td colspan="5" class="py-6 text-center text-slate-400">
                                                Tidak ada rincian item barang/dana.
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot>
                                    <tr class="bg-emerald-50/80 border-t-2 border-emerald-300 text-slate-900 font-extrabold text-xs">
                                        <td colspan="4" class="py-3 px-4 text-center uppercase tracking-wider text-slate-800">TOTAL</td>
                                        <td class="py-3 px-4 text-right font-bold text-slate-900 text-sm font-mono" x-text="activeItem?.totalFormatted"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <!-- 2. Tampilan Mobile Cards (visible on mobile only, rapi & leluasa) -->
                        <div class="block sm:hidden divide-y divide-slate-100 bg-white">
                            <template x-for="(detail, idx) in (activeItem?.details || [])" :key="idx">
                                <div class="p-3.5 space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-start gap-2 min-w-0">
                                            <span class="text-[11px] font-bold font-mono text-slate-400 bg-slate-100 rounded-md w-5 h-5 flex items-center justify-center shrink-0 mt-0.5" x-text="idx + 1"></span>
                                            <span class="font-bold text-slate-800 text-xs leading-snug break-words" x-text="detail.name"></span>
                                        </div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-teal-50 text-teal-800 border border-teal-200 font-mono text-xs font-bold shrink-0">
                                            <span x-text="detail.qty"></span>
                                            <span class="text-teal-600 font-normal ml-1" x-text="detail.satuan"></span>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between text-xs pt-1.5 border-t border-slate-50 pl-7">
                                        <div class="text-[11px] text-slate-500">
                                            <span>Harga: </span>
                                            <span class="font-mono text-slate-700 font-semibold" x-text="detail.unitPrice"></span>
                                        </div>
                                        <div class="text-right">
                                            <span class="text-[10px] text-slate-400 mr-1">Subtotal:</span>
                                            <span class="font-bold text-slate-900 font-mono text-xs" x-text="detail.subtotal"></span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <template x-if="!activeItem?.details?.length">
                                <div class="py-6 text-center text-slate-400 text-xs">
                                    Tidak ada rincian item barang/dana.
                                </div>
                            </template>
                            <!-- Mobile Total Footer -->
                            <div class="p-3.5 bg-emerald-50/80 border-t-2 border-emerald-300 flex items-center justify-between">
                                <span class="text-xs uppercase tracking-wider font-extrabold text-slate-800">TOTAL ESTIMASI</span>
                                <span class="font-extrabold text-slate-900 text-sm font-mono" x-text="activeItem?.totalFormatted"></span>
                            </div>
                        </div>
                    </div>

                    <!-- TINDAKAN PERSETUJUAN ATASAN DI DALAM MODAL -->
                    <template x-if="activeItem?.status === 'menunggu_atasan'">
                        <div class="pt-3 border-t border-slate-100">
                            <!-- TOMBOL BERSEBELAHAN: SETUJUI & TOLAK -->
                            <div x-show="!showRejectReason" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <!-- FORM SETUJUI -->
                                <form :action="activeItem?.approveUrl" method="POST" :data-id="activeItem?.id" class="ajax-approve-modal-form m-0">
                                    @csrf
                                    <button type="submit" 
                                            style="background-color: #059669 !important; color: #ffffff !important;"
                                            class="w-full hover:opacity-90 active:scale-95 text-white font-bold py-3 px-4 rounded-xl text-xs flex items-center justify-center gap-2 shadow-sm transition cursor-pointer">
                                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        <span>Setujui &amp; Teruskan ke Finance</span>
                                    </button>
                                </form>

                                <!-- TOMBOL TOLAK -->
                                <button type="button" 
                                        @click="showRejectReason = true"
                                        class="w-full bg-[#EF4444] hover:bg-red-600 active:scale-95 text-white font-bold py-3 px-4 rounded-xl text-xs flex items-center justify-center gap-2 shadow-sm transition cursor-pointer">
                                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                    <span>Tolak Pengajuan</span>
                                </button>
                            </div>

                            <!-- TOMBOL TOLAK & FORM PENOLAKAN -->
                            <div>
                                <form x-show="showRejectReason" :action="activeItem?.rejectUrl" method="POST" class="p-4 bg-rose-50 border border-rose-200 rounded-2xl space-y-2.5">
                                    @csrf
                                    <input type="hidden" name="stage" value="atasan">
                                    <label class="block text-xs font-bold text-rose-800">Alasan Penolakan Atasan: <span class="text-rose-500">*</span></label>
                                    <textarea name="reason" x-model="rejectReason" required rows="2" 
                                              placeholder="Tuliskan alasan penolakan permohonan ini..."
                                              class="w-full text-xs rounded-lg border-rose-300 p-2.5 focus:ring-rose-500 focus:border-rose-500 bg-white"></textarea>
                                    <div class="flex items-center gap-2">
                                        <button type="submit" class="bg-rose-700 hover:bg-rose-800 text-white text-xs font-bold px-4 py-2 rounded-xl shadow-2xs cursor-pointer">
                                            Konfirmasi Tolak Pengajuan
                                        </button>
                                        <button type="button" @click="showRejectReason = false" class="text-xs text-slate-600 hover:underline cursor-pointer">
                                            Batal
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </template>

                    <!-- STATUS DISPLAY UNTUK YANG SUDAH TIDAK MENUNGGU ATASAN -->
                    <template x-if="activeItem?.status !== 'menunggu_atasan'">
                        <div class="p-4 rounded-2xl border flex items-center gap-3"
                             :class="{
                                 'bg-blue-50/80 border-blue-200 text-blue-900': activeItem?.status === 'menunggu_finance',
                                 'bg-purple-50/80 border-purple-200 text-purple-900': activeItem?.status === 'menunggu_executive',
                                 'bg-emerald-50/80 border-emerald-200 text-emerald-900': activeItem?.status === 'dicairkan' || activeItem?.status === 'selesai' || activeItem?.status === 'menunggu_bukti',
                                 'bg-rose-50/80 border-rose-200 text-rose-900': activeItem?.status === 'ditolak',
                                 'bg-slate-50 border-slate-200 text-slate-700': !['menunggu_finance','menunggu_executive','dicairkan','selesai','menunggu_bukti','ditolak'].includes(activeItem?.status)
                             }">
                            <div class="w-8 h-8 rounded-xl flex items-center justify-center font-bold text-sm shrink-0"
                                 :class="{
                                     'bg-blue-100 text-blue-700': activeItem?.status === 'menunggu_finance',
                                     'bg-purple-100 text-purple-700': activeItem?.status === 'menunggu_executive',
                                     'bg-emerald-100 text-emerald-700': activeItem?.status === 'dicairkan' || activeItem?.status === 'selesai' || activeItem?.status === 'menunggu_bukti',
                                     'bg-rose-100 text-rose-700': activeItem?.status === 'ditolak',
                                     'bg-slate-200 text-slate-700': !['menunggu_finance','menunggu_executive','dicairkan','selesai','menunggu_bukti','ditolak'].includes(activeItem?.status)
                                 }">
                                <template x-if="activeItem?.status === 'menunggu_finance'"><span>🏦</span></template>
                                <template x-if="activeItem?.status === 'menunggu_executive'"><span>👑</span></template>
                                <template x-if="activeItem?.status === 'dicairkan' || activeItem?.status === 'selesai' || activeItem?.status === 'menunggu_bukti'"><span>✓</span></template>
                                <template x-if="activeItem?.status === 'ditolak'"><span>✕</span></template>
                                <template x-if="!['menunggu_finance','menunggu_executive','dicairkan','selesai','menunggu_bukti','ditolak'].includes(activeItem?.status)"><span>ℹ</span></template>
                            </div>
                            <div class="text-xs">
                                <span class="font-bold block"
                                      x-text="activeItem?.status === 'menunggu_finance' ? 'Status: Telah Disetujui Atasan · Menunggu Finance' : (activeItem?.status === 'menunggu_executive' ? 'Status: Menunggu Otorisasi Direksi' : (activeItem?.status === 'ditolak' ? 'Status: Ditolak' : 'Status: Telah Diproses / Selesai'))"></span>
                                <span class="text-slate-600"
                                      x-text="activeItem?.status === 'menunggu_finance' ? 'Permohonan telah Anda setujui dan saat ini diteruskan ke Bagian Finance untuk pencairan dana / pengeluaran stok.' : (activeItem?.status === 'ditolak' ? 'Pengajuan ini telah ditolak.' : 'Pengajuan telah selesai diproses oleh finance.')"></span>
                            </div>
                        </div>
                    </template>

                    <!-- JIKA SUDAH SELESAI / SUDAH ADA BUKTI FOTO REALISASI DARI KARYAWAN -->
                    <template x-if="(activeItem?.jenis === 'dana' || activeItem?.jenis === 'beli') && (activeItem?.buktiRealisasiPath || activeItem?.status === 'selesai')">
                        <div class="mt-4 border border-emerald-200 bg-emerald-50/70 rounded-2xl p-5 shadow-xs space-y-3.5">
                            <div class="flex items-center justify-between border-b border-emerald-200/80 pb-2.5">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold text-sm shadow-xs shrink-0">
                                        ✓
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-sm text-emerald-900 leading-tight">Bukti Foto Realisasi Pembelian Telah Diunggah</h4>
                                        <p class="text-[11px] text-emerald-700 mt-0.5" x-text="activeItem?.realisasiAt ? 'Diunggah pada: ' + activeItem.realisasiAt : 'Pengajuan telah selesai direalisasikan'"></p>
                                    </div>
                                </div>
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0">
                                    Realisasi Selesai
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs pt-1">
                                <div class="bg-white/90 border border-emerald-100 rounded-xl p-3 shadow-2xs">
                                    <span class="text-[11px] text-slate-500 block">Total Realisasi Pengeluaran Riil:</span>
                                    <span class="text-sm font-bold text-emerald-800" x-text="activeItem?.nominalRealisasiFormatted || activeItem?.totalFormatted"></span>
                                </div>
                                <div class="bg-white/90 border border-emerald-100 rounded-xl p-3 shadow-2xs" x-show="activeItem?.selisihRealisasi !== null && activeItem?.selisihRealisasi !== undefined">
                                    <span class="text-[11px] text-slate-500 block">Status Selisih Anggaran:</span>
                                    <span class="text-xs font-bold"
                                          :class="activeItem?.selisihRealisasi > 0 ? 'text-teal-700' : (activeItem?.selisihRealisasi < 0 ? 'text-rose-700' : 'text-slate-700')"
                                          x-text="activeItem?.selisihRealisasi > 0 ? ('Sisa Dikembalikan: ' + activeItem?.selisihRealisasiFormatted) : (activeItem?.selisihRealisasi < 0 ? ('Kekurangan: ' + activeItem?.selisihRealisasiFormatted) : 'Sesuai Estimasi Awal (Pas)')">
                                    </span>
                                </div>
                            </div>

                            <template x-if="activeItem?.realisasiNotes">
                                <div class="bg-white/90 border border-emerald-100 rounded-xl p-3 text-xs shadow-2xs">
                                    <span class="text-[11px] text-slate-500 block font-semibold mb-0.5">Catatan Pembelian:</span>
                                    <p class="text-slate-700" x-text="activeItem?.realisasiNotes"></p>
                                </div>
                            </template>

                            <template x-if="activeItem?.buktiRealisasiPath">
                                <div class="mt-3 bg-white p-3.5 rounded-xl border border-emerald-200/90 shadow-2xs space-y-2.5">
                                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                                        <div class="flex items-center gap-2 text-xs font-bold text-slate-800">
                                            <svg class="w-4 h-4 text-emerald-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                            </svg>
                                            <span>Foto Bukti Realisasi / Kwitansi Pembelian</span>
                                        </div>
                                        <a :href="activeItem?.buktiRealisasiUrl" target="_blank" class="text-xs text-teal-700 hover:text-teal-900 hover:underline font-bold inline-flex items-center gap-1">
                                            <span>Buka Ukuran Penuh</span>
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                        </a>
                                    </div>

                                    <!-- Foto Visual Inline -->
                                    <template x-if="!activeItem?.buktiRealisasiPath.toLowerCase().endsWith('.pdf')">
                                        <div class="relative group rounded-xl overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center max-h-80">
                                            <img :src="activeItem?.buktiRealisasiUrl" 
                                                 alt="Bukti Foto Realisasi Pembelian" 
                                                 class="max-h-80 w-auto object-contain rounded-lg shadow-inner group-hover:scale-[1.02] transition duration-200">
                                            <a :href="activeItem?.buktiRealisasiUrl" target="_blank" class="absolute inset-0 bg-slate-900/35 opacity-0 group-hover:opacity-100 flex items-center justify-center transition text-white text-xs font-bold gap-1.5 backdrop-blur-2xs">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <span>Klik untuk Memperbesar Gambar</span>
                                            </a>
                                        </div>
                                    </template>

                                    <!-- Tautan Dokumen PDF -->
                                    <template x-if="activeItem?.buktiRealisasiPath.toLowerCase().endsWith('.pdf')">
                                        <div class="p-4 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between">
                                            <div class="flex items-center gap-2.5">
                                                <span class="text-2xl">📄</span>
                                                <div>
                                                    <span class="text-xs font-bold text-slate-800 block">Dokumen Lampiran Bukti PDF</span>
                                                    <span class="text-[11px] text-slate-500 font-mono" x-text="activeItem?.buktiRealisasiPath.split('/').pop()"></span>
                                                </div>
                                            </div>
                                            <a :href="activeItem?.buktiRealisasiUrl" target="_blank" class="px-3.5 py-1.5 bg-[#155E63] text-white rounded-lg text-xs font-bold hover:bg-[#114b4f] transition shadow-2xs">
                                                Buka Dokumen PDF
                                            </a>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <!-- Modal Footer: Tombol Tutup Sebelah Kanan Bawah -->
                <div class="px-4 py-3 sm:px-6 sm:py-3.5 bg-slate-50 border-t border-slate-200/80 flex items-center justify-end shrink-0">
                    <button type="button" 
                            @click="detailModal = false" 
                            class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-xs transition cursor-pointer flex items-center justify-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                        <span>Tutup</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- MODAL DATA PROFIL KARYAWAN (PENGAJU)                           -->
        <!-- ============================================================== -->
        <div x-show="employeeModal" 
             x-cloak 
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-lg w-full overflow-hidden shadow-2xl border border-slate-200" 
                 @click.outside="employeeModal = false">
                
                <!-- Modal Header -->
                <div class="relative overflow-hidden p-5 text-white select-none"
                     style="background: var(--gomsn-active-bg) !important;">
                    <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-[#5eead4]/70 to-transparent pointer-events-none"></div>
                    <div class="relative z-10 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center text-cyan-200 shadow-inner">
                                <svg class="w-5 h-5 text-cyan-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-heading text-base font-bold text-white tracking-tight leading-snug">Profil Karyawan</h3>
                                <p class="text-xs text-teal-100/80 font-mono" x-text="selectedEmployee?.employee_code"></p>
                            </div>
                        </div>
                        <button type="button" 
                                @click="employeeModal = false" 
                                class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Modal Body -->
                <div class="p-6 space-y-5 max-h-[calc(90vh-140px)] overflow-y-auto">
                    <!-- Avatar & Primary Info -->
                    <div class="flex items-center gap-4 pb-4 border-b border-slate-100">
                        <template x-if="selectedEmployee?.avatar_url">
                            <img :src="selectedEmployee?.avatar_url" alt="" class="w-16 h-16 rounded-2xl object-cover border-2 border-teal-500 shadow-sm shrink-0">
                        </template>
                        <template x-if="!selectedEmployee?.avatar_url">
                            <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-[#155E63] to-slate-800 text-white font-extrabold text-xl flex items-center justify-center shrink-0 shadow-sm" x-text="selectedEmployee?.initials"></div>
                        </template>
                        <div class="min-w-0 flex-1">
                            <h4 class="font-heading font-extrabold text-base text-slate-900 leading-snug truncate" x-text="selectedEmployee?.name"></h4>
                            <div class="flex flex-wrap items-center gap-2 mt-1">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-teal-50 text-teal-700 border border-teal-200" x-text="selectedEmployee?.division"></span>
                                <span class="text-xs text-slate-500 font-medium" x-text="selectedEmployee?.position"></span>
                            </div>
                            <span class="inline-block text-[11px] text-slate-400 font-mono mt-0.5" x-text="'@' + selectedEmployee?.username"></span>
                        </div>
                    </div>

                    <!-- Detail Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Kode Karyawan</span>
                            <span class="font-mono font-bold text-slate-800" x-text="selectedEmployee?.employee_code"></span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">NIK (KTP / Identitas)</span>
                            <span class="font-mono font-semibold text-slate-800" x-text="selectedEmployee?.nik || '-'"></span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Email Kantor</span>
                            <span class="font-semibold text-slate-800 break-all" x-text="selectedEmployee?.email || '-'"></span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Nomor Telepon / WA</span>
                            <span class="font-mono font-semibold text-slate-800" x-text="selectedEmployee?.phone || '-'"></span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Tanggal Bergabung</span>
                            <span class="font-semibold text-slate-800" x-text="selectedEmployee?.join_date || '-'"></span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-0.5">Divisi &amp; Jabatan</span>
                            <span class="font-semibold text-slate-800" x-text="(selectedEmployee?.division || '-') + ' / ' + (selectedEmployee?.position || '-')"></span>
                        </div>
                    </div>

                    <!-- Rekening Bank (Finance / Pengajuan info) -->
                    <div class="p-3.5 rounded-xl bg-emerald-50/60 border border-emerald-100 text-xs">
                        <div class="flex items-center gap-2 mb-2 text-emerald-800 font-bold">
                            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <rect x="2" y="6" width="20" height="12" rx="2"/>
                                <circle cx="12" cy="12" r="2"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 12h.01M18 12h.01"/>
                            </svg>
                            <span>Informasi Rekening Pengaju</span>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-[11px]">
                            <div>
                                <span class="text-slate-500 block">Bank:</span>
                                <span class="font-bold text-slate-800" x-text="selectedEmployee?.bank || '-'"></span>
                            </div>
                            <div>
                                <span class="text-slate-500 block">No. Rekening:</span>
                                <span class="font-mono font-bold text-slate-800" x-text="selectedEmployee?.no_rekening || '-'"></span>
                            </div>
                            <div class="col-span-2 pt-1 border-t border-emerald-100/70">
                                <span class="text-slate-500">Atas Nama: </span>
                                <span class="font-bold text-slate-800" x-text="selectedEmployee?.atas_nama || '-'"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200/80 flex items-center justify-end">
                    <button type="button" 
                            @click="employeeModal = false" 
                            class="px-5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-xs transition cursor-pointer flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                        <span>Tutup</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    @push('styles')
    <style>
        @keyframes approvedRowGlow {
            0% {
                background-color: rgba(16, 185, 129, 0.28) !important;
                box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.55), 0 8px 24px rgba(16, 185, 129, 0.2) !important;
            }
            50% {
                background-color: rgba(16, 185, 129, 0.15) !important;
                box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.35) !important;
            }
            100% {
                background-color: transparent !important;
                box-shadow: none !important;
            }
        }
        .highlight-approved-row {
            animation: approvedRowGlow 3.5s cubic-bezier(0.4, 0, 0.2, 1) forwards !important;
            position: relative;
            z-index: 20;
        }
    </style>
    @endpush

    @push('scripts')
    <script>
        // AJAX Approve Handlers (Zero Page Refresh, Zero Scroll Jump)
        document.addEventListener('submit', async function (e) {
            const form = e.target.closest('.ajax-approve-form, .ajax-approve-modal-form');
            if (!form) return;

            e.preventDefault();
            e.stopImmediatePropagation();

            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) {
                if (submitBtn.disabled) return;
                submitBtn.disabled = true;
                submitBtn.dataset.originalHtml = submitBtn.innerHTML;
                submitBtn.innerHTML = `
                    <svg class="animate-spin w-3.5 h-3.5 text-white inline-block" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Memproses...</span>
                `;
            }

            const pengajuanId = form.dataset.id;

            try {
                const formData = new FormData(form);
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    const id = data.pengajuan_id || pengajuanId;

                    const isAdminRole = @json(auth()->user()?->hasRole(['admin', 'super_admin']) ?? false);
                    // 1. Update Desktop Table Status Cell
                    const statusCell = document.querySelector(`[data-status-cell="${id}"]`);
                    if (statusCell) {
                        statusCell.innerHTML = isAdminRole
                            ? `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200"><span class="w-1.5 h-1.5 rounded-full bg-sky-500 animate-pulse"></span><span>Menunggu Finance</span></span>`
                            : `<span class="inline-flex items-center gap-1 px-3.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"><span>✓</span><span>Disetujui</span></span>`;
                    }

                    // 2. Update Mobile Card Status Cell
                    const statusCellMobile = document.querySelector(`[data-status-cell-mobile="${id}"]`);
                    if (statusCellMobile) {
                        statusCellMobile.innerHTML = isAdminRole
                            ? `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200"><span class="w-1.5 h-1.5 rounded-full bg-sky-500 animate-pulse"></span><span>Menunggu Finance</span></span>`
                            : `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"><span>✓</span><span>Disetujui</span></span>`;
                    }

                    // 3. Update Desktop Table Actions Cell
                    const actionsCell = document.querySelector(`[data-actions-cell="${id}"]`);
                    if (actionsCell) {
                        actionsCell.innerHTML = `
                            <span class="inline-flex items-center gap-1.5 text-xs text-slate-400 font-semibold px-3.5 py-1.5 rounded-xl bg-slate-50 border border-slate-100">
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Sudah diproses</span>
                            </span>
                        `;
                    }

                    // 4. Update Mobile Card Actions Cell
                    const actionsCellMobile = document.querySelector(`[data-actions-cell-mobile="${id}"]`);
                    if (actionsCellMobile) {
                        actionsCellMobile.innerHTML = `
                            <span class="inline-flex items-center gap-1 text-[11px] text-slate-400 font-medium px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-100">
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Sudah diproses</span>
                            </span>
                        `;
                    }

                    // 5. Highlight Row & Card (without scrolling away!)
                    const rowEl = document.getElementById('pengajuan-' + id);
                    const cardEl = document.getElementById('pengajuan-card-' + id);
                    if (rowEl) {
                        rowEl.classList.add('highlight-approved-row');
                        setTimeout(() => rowEl.classList.remove('highlight-approved-row'), 4000);
                    }
                    if (cardEl) {
                        cardEl.classList.add('highlight-approved-row');
                        setTimeout(() => cardEl.classList.remove('highlight-approved-row'), 4000);
                    }

                    // 6. Update KPI Counter
                    const kpiApproved = document.getElementById('kpi-approved-count');
                    if (kpiApproved) {
                        const currentVal = parseInt(kpiApproved.innerText.trim(), 10) || 0;
                        kpiApproved.innerText = currentVal + 1;
                    }

                    // 7. If form was in detail modal, close modal
                    if (form.classList.contains('ajax-approve-modal-form')) {
                        const alpineRoot = document.querySelector('[x-data]');
                        if (alpineRoot && alpineRoot._x_dataStack && alpineRoot._x_dataStack[0]) {
                            alpineRoot._x_dataStack[0].detailModal = false;
                        }
                    }

                    // 8. Trigger Success Alert Toast
                    const msg = data.message || 'Pengajuan berhasil disetujui.';
                    if (typeof window.showToast === 'function') {
                        window.showToast('success', msg);
                    } else if (typeof window.Toast !== 'undefined' && window.Toast.fire) {
                        window.Toast.fire({ icon: 'success', title: msg });
                    } else if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 4500,
                            timerProgressBar: true,
                            icon: 'success',
                            title: msg
                        });
                    }
                } else {
                    throw new Error(data.message || 'Gagal memproses persetujuan.');
                }
            } catch (err) {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = submitBtn.dataset.originalHtml || '<span>✓</span><span>Setujui</span>';
                }
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Menyetujui',
                        text: err.message || 'Terjadi kesalahan sistem.'
                    });
                } else {
                    alert(err.message || 'Gagal memproses persetujuan.');
                }
            }
        }, true);

        document.addEventListener('DOMContentLoaded', function () {
            const urlParams = new URLSearchParams(window.location.search);
            const openId = urlParams.get('open');
            const targetId = openId ? ('pengajuan-' + openId) : ('{{ session('target_pengajuan_id') }}' || (window.location.hash ? window.location.hash.replace('#', '') : null));
            if (targetId) {
                const cleanNum = targetId.toString().replace(/^(pengajuan-card-|pengajuan-)/, '');
                const el = document.getElementById('pengajuan-' + cleanNum) 
                        || document.getElementById('pengajuan-card-' + cleanNum)
                        || document.getElementById(targetId);
                if (el) {
                    el.scrollIntoView({ behavior: 'auto', block: 'center' });
                    el.classList.add('highlight-approved-row');
                    setTimeout(function () {
                        el.classList.remove('highlight-approved-row');
                    }, 4000);
                    if (openId) {
                        const detailBtn = el.querySelector('button');
                        if (detailBtn) {
                            setTimeout(function () { detailBtn.click(); }, 180);
                        }
                    }
                }
            }
        });

        // Realtime SSE Listener for Atasan Approvals
        window.addEventListener('live-pengajuan-atasan', function(e) {
            const data = e.detail;
            if (!data) return;

            const rowId = 'pengajuan-' + data.id;
            const cardId = 'pengajuan-card-' + data.id;
            const existingRow = document.getElementById(rowId);
            const existingCard = document.getElementById(cardId);

            // Update or Prepend Desktop Table Row
            if (existingRow && data.row_html) {
                existingRow.outerHTML = data.row_html;
                const updated = document.getElementById(rowId);
                if (updated) {
                    updated.classList.add('highlight-approved-row');
                    setTimeout(() => updated.classList.remove('highlight-approved-row'), 4000);
                }
            } else if (!existingRow && data.status === 'menunggu_atasan' && data.row_html) {
                const emptyState = document.getElementById('approvals-empty-state');
                if (emptyState) emptyState.classList.add('hidden');

                const tbody = document.getElementById('approvals-table-tbody');
                if (tbody) {
                    tbody.insertAdjacentHTML('afterbegin', data.row_html);
                    const newRow = document.getElementById(rowId);
                    if (newRow) {
                        newRow.classList.add('highlight-approved-row');
                        setTimeout(() => newRow.classList.remove('highlight-approved-row'), 4000);
                    }
                }
            }

            // Update or Prepend Mobile Card
            if (existingCard && data.card_html) {
                existingCard.outerHTML = data.card_html;
                const updatedCard = document.getElementById(cardId);
                if (updatedCard) {
                    updatedCard.classList.add('highlight-approved-row');
                    setTimeout(() => updatedCard.classList.remove('highlight-approved-row'), 4000);
                }
            } else if (!existingCard && data.status === 'menunggu_atasan' && data.card_html) {
                const mobileContainer = document.getElementById('approvals-mobile-container');
                if (mobileContainer) {
                    mobileContainer.classList.remove('hidden');
                    mobileContainer.insertAdjacentHTML('afterbegin', data.card_html);
                    const newCard = document.getElementById(cardId);
                    if (newCard) {
                        newCard.classList.add('highlight-approved-row');
                        setTimeout(() => newCard.classList.remove('highlight-approved-row'), 4000);
                    }
                }
            }

            // Update Total Count in header
            const totalEl = document.getElementById('approvals-total-count');
            if (totalEl && data.kpi && data.kpi.total !== undefined) {
                totalEl.innerText = data.kpi.total;
            }

            // Update KPI metric counters
            if (data.kpi) {
                const kpiTotal = document.getElementById('kpi-total-count');
                if (kpiTotal && data.kpi.total !== undefined) kpiTotal.innerText = data.kpi.total;
                const kpiApproved = document.getElementById('kpi-approved-count');
                if (kpiApproved && data.kpi.approved !== undefined) kpiApproved.innerText = data.kpi.approved;
                const kpiRejected = document.getElementById('kpi-rejected-count');
                if (kpiRejected && data.kpi.rejected !== undefined) kpiRejected.innerText = data.kpi.rejected;
                const kpiDana = document.getElementById('kpi-total-dana');
                if (kpiDana && data.kpi.total_dana_formatted !== undefined) kpiDana.innerText = data.kpi.total_dana_formatted;
            }

            // Play sound or show toast for new submission
            if (data.notification && data.status === 'menunggu_atasan') {
                if (typeof window.showToast === 'function') {
                    window.showToast('info', data.notification.message, data.notification.title);
                } else if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'info',
                        title: data.notification.message,
                        timer: 4500,
                        showConfirmButton: false
                    });
                }
            }
        });
    </script>
    @endpush
</x-app-layout>

