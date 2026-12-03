<x-app-layout>
    @php
        $hasOverdue = $hasOverdue ?? false;
        $pengajuanList = $pengajuanList ?? collect();
        $isAtasan = $isAtasan ?? false;
        $isFinance = $isFinance ?? false;
        $isSuperAdmin = $isSuperAdmin ?? false;
        $tab = $tab ?? 'my';
        $pendingApprovalsCount = $pendingApprovalsCount ?? 0;
        $financeMetrics = $financeMetrics ?? [
            'total' => 0,
            'approved' => 0,
            'rejected' => 0,
            'pending' => 0,
            'total_dana' => 0,
        ];
        $divisions = $divisions ?? collect();
        $isFinanceView = ($isFinance && ! $isSuperAdmin);
        $isAdminActor = auth()->user() && auth()->user()->hasRole(['super_admin', 'admin']);
        // Cek apakah halaman ini menampilkan pengajuan milik sendiri
        $isMyOwnView = (! $isSuperAdmin && ! $isFinance) || ($tab === 'my');

        $curSelectedMonth = isset($selectedMonth) ? $selectedMonth : (request()->has('bulan') ? request('bulan') : (request()->has('month') ? request('month') : (int) date('n')));
        $curSelectedYear = isset($selectedYear) ? $selectedYear : (request()->has('tahun') ? request('tahun') : (request()->has('year') ? request('year') : (int) date('Y')));
        $monthsList = [
            '1' => 'Januari', '2' => 'Februari', '3' => 'Maret', '4' => 'April',
            '5' => 'Mei', '6' => 'Juni', '7' => 'Juli', '8' => 'Agustus',
            '9' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
        ];
    @endphp

    <div x-data="{
        showModal: false,
        activeItem: null,
        showRejectReason: false,
        rejectReason: '',
        disburseMethod: '',
        timeString: '',
        previewRealizationUrl: null,
        previewRealizationName: '',
        openModalWith(item) {
            this.activeItem = item;
            this.showRejectReason = false;
            this.rejectReason = '';
            this.disburseMethod = '';
            this.previewRealizationUrl = null;
            this.previewRealizationName = '';
            this.showModal = true;
        },
        updateTime() {
            const d = new Date();
            const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            const day = days[d.getDay()];
            const date = d.getDate();
            const month = months[d.getMonth()];
            const year = d.getFullYear();
            const h = String(d.getHours()).padStart(2, '0');
            const m = String(d.getMinutes()).padStart(2, '0');
            const s = String(d.getSeconds()).padStart(2, '0');
            this.timeString = `${day}, ${date} ${month} ${year} pukul ${h}.${m}.${s} WIB`;
        },
        init() {
            this.updateTime();
            setInterval(() => this.updateTime(), 1000);
        }
    }" class="w-full space-y-5">

        <!-- Top Page Header Banner (Sculpted Metallic Ocean Teal matching Dashboard) -->
        <div class="gomsn-themed-banner relative overflow-hidden rounded-2xl border border-cyan-400/30 shadow-[0_4px_20px_rgba(2,43,58,0.35)] p-4 sm:py-4 sm:px-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 select-none"
             style="background: var(--gomsn-header-bg) !important;">
            
            <!-- Gloss Highlights (Top & Bottom Rims) -->
            <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-[#5eead4]/70 to-transparent pointer-events-none"></div>
            <div class="absolute inset-x-4 bottom-0 h-[1px] bg-gradient-to-r from-transparent via-[#2dd4bf]/35 to-transparent pointer-events-none"></div>

            <!-- Ambient Cyan Fluid Wave Glow on Right -->
            <svg class="absolute right-0 top-0 bottom-0 h-full w-2/3 pointer-events-none opacity-40" viewBox="0 0 350 70" fill="none" preserveAspectRatio="none">
                <path d="M 0 70 C 90 20 180 60 350 10 L 350 70 Z" fill="url(#pengajuanWaveGrad)"/>
                <path d="M 50 70 C 130 15 220 50 350 20" stroke="rgba(94, 234, 212, 0.4)" stroke-width="1.5" fill="none"/>
                <defs>
                    <linearGradient id="pengajuanWaveGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#14b8a6" stop-opacity="0.1"/>
                        <stop offset="70%" stop-color="#2dd4bf" stop-opacity="0.25"/>
                        <stop offset="100%" stop-color="#5eead4" stop-opacity="0.35"/>
                    </linearGradient>
                </defs>
            </svg>

            <!-- Left: Glowing Document Icon + Title -->
            <div class="relative z-10 flex items-center gap-3.5 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center text-cyan-300 shrink-0 shadow-inner">
                    <svg class="w-6 h-6 text-cyan-300 drop-shadow-[0_0_8px_rgba(45,212,191,0.5)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>

                @php
                    $isCeoUser = auth()->user() && auth()->user()->hasRole('ceo');
                @endphp
                <div class="min-w-0">
                    <h1 class="font-heading text-base sm:text-lg font-bold text-white tracking-tight flex items-center gap-1.5 leading-snug">
                        @if ($isCeoUser)
                            <span>Monitoring Pengajuan Perusahaan</span>
                        @elseif ($isFinanceView)
                            <span>Pengajuan &amp; Pencairan Dana</span>
                        @elseif ($isAtasan)
                            <span>Pengajuan Saya &amp; Persetujuan</span>
                        @else
                            <span>Pengajuan Dana &amp; Barang Operasional</span>
                        @endif
                    </h1>
                    <p class="text-xs sm:text-[13px] text-teal-100/80 mt-0.5 leading-snug truncate">
                        @if ($isCeoUser)
                            Pantau seluruh data permohonan kasbon, pengadaan, dan stok barang divisi secara real-time.
                        @elseif ($isFinanceView)
                            Berikut adalah ringkasan seluruh pengajuan dan aktivitas pencairan keuangan secara real-time.
                        @elseif ($isAtasan)
                            Kelola permohonan mandiri divisi dan pantau status persetujuan pengajuan karyawan secara real-time.
                        @else
                            Kelola permohonan dana operasional tim lapangan, pengadaan barang kerja, dan klaim reimbursement.
                        @endif
                    </p>
                </div>
            </div>

            @if (! $isFinanceView && ! $isCeoUser)
            <!-- Right: Action Buttons inside Page Header -->
            <div class="relative z-10 flex flex-wrap items-center gap-2 shrink-0 w-full sm:w-auto">
                @if (! $hasOverdue)
                <a href="{{ route('gomsn.pengajuan.create') }}"
                   style="background: var(--gomsn-active-bg);"
                   class="flex-1 sm:flex-initial min-h-[40px] px-4 py-2.5 rounded-xl border border-white/25 text-white font-bold text-xs inline-flex items-center justify-center gap-2 shadow-md hover:opacity-95 active:scale-[0.99] transition cursor-pointer">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span>Buat Pengajuan Baru</span>
                </a>
                @endif
            </div>
            @endif
        </div>

        <!-- Flash Alerts (Success toast handled globally at top-right) -->
        @if (session('error'))
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm font-medium flex items-center justify-between shadow-2xs">
            <div class="flex items-center gap-2">
                <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>{{ session('error') }}</span>
            </div>
        </div>
        @endif

        @if ($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm space-y-1 shadow-2xs">
            <div class="font-bold flex items-center gap-2">
                <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Terdapat kesalahan proses data:</span>
            </div>
            <ul class="list-disc list-inside text-rose-700 pl-2">
                @foreach ($errors->all() as $err)
                <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <!-- Overdue Realization Blocking Banner (§8.1) -->
        @if ($hasOverdue)
        <div class="p-4 rounded-2xl bg-amber-50 border border-amber-300 text-amber-900 flex items-start gap-3 shadow-sm">
            <svg class="w-6 h-6 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <div>
                <h3 class="font-bold text-sm">Pembuatan Pengajuan Baru Diblokir Sementara</h3>
                <p class="text-xs text-amber-800 mt-0.5">
                    Anda memiliki pengajuan yang telah dicairkan namun belum mengunggah bukti nota/struk realisasi melewati batas waktu 7 hari kalender. Harap selesaikan pengunggahan bukti sebelum membuat permohonan baru.
                </p>
            </div>
        </div>
        @endif

        @if ($isFinanceView)
            <!-- ========================================== -->
            <!-- TAMPILAN KHUSUS ROLE FINANCE SESUAI MOCKUP -->
            <!-- ========================================== -->

            <!-- 1. 4 KPI Summary Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <!-- Card 1: Total Pengajuan -->
                <div class="bg-white rounded-2xl p-3.5 sm:p-5 border border-slate-200/80 shadow-xs flex items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <span class="text-[11px] sm:text-xs font-semibold text-slate-500 block mb-0.5 truncate">Total Pengajuan</span>
                        <span class="text-xl sm:text-2xl font-heading font-extrabold text-slate-900">{{ $financeMetrics['total'] }}</span>
                    </div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/>
                        </svg>
                    </div>
                </div>

                <!-- Card 2: Total Disetujui -->
                <div class="bg-white rounded-2xl p-3.5 sm:p-5 border border-slate-200/80 shadow-xs flex items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <span class="text-[11px] sm:text-xs font-semibold text-slate-500 block mb-0.5 truncate">Total Disetujui</span>
                        <span class="text-xl sm:text-2xl font-heading font-extrabold text-slate-900">{{ $financeMetrics['approved'] }}</span>
                    </div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </div>

                <!-- Card 3: Total Ditolak -->
                <div class="bg-white rounded-2xl p-3.5 sm:p-5 border border-slate-200/80 shadow-xs flex items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <span class="text-[11px] sm:text-xs font-semibold text-slate-500 block mb-0.5 truncate">Total Ditolak</span>
                        <span class="text-xl sm:text-2xl font-heading font-extrabold text-slate-900">{{ $financeMetrics['rejected'] }}</span>
                    </div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </div>

                <!-- Card 4: Total Dana -->
                <div class="bg-white rounded-2xl p-3.5 sm:p-5 border border-slate-200/80 shadow-xs flex items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <span class="text-[11px] sm:text-xs font-semibold text-slate-500 block mb-0.5 truncate">Total Dana</span>
                        <span class="text-sm sm:text-xl font-heading font-extrabold text-slate-900 block truncate">
                            Rp {{ number_format($financeMetrics['total_dana'], 0, ',', '.') }}
                        </span>
                    </div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/>
                            <path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9zM4 13a1 1 0 011-1h1a1 1 0 110 2H5a1 1 0 01-1-1zm5-1a1 1 0 100 2h1a1 1 0 100-2H9z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </div>
            </div>

            <!-- 2. Filter Bar Toolbar & Search Combined (Modern & Terpadu) -->
            @php
                $hasActiveFilter = (bool) (request('jenis') || request('divisi') || request('status') || (request()->filled('bulan') && request('bulan') !== 'all' && (int)request('bulan') !== (int)date('n')) || (request()->filled('tahun') && request('tahun') !== 'all' && (int)request('tahun') !== (int)date('Y')));
            @endphp
            <div x-data="{ openFilter: false }" class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/90 shadow-xs space-y-3.5">
                <form method="GET" action="{{ route('gomsn.pengajuan.index') }}" class="space-y-3.5">
                    @if(request('tab'))
                        <input type="hidden" name="tab" value="{{ request('tab') }}">
                    @endif

                    <!-- Row 1: Search & Actions Header Toolbar -->
                    <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
                        <!-- Search Input Bar -->
                        <div class="flex items-center gap-2 flex-1">
                            <div class="relative flex-1">
                                <input type="text" name="search" value="{{ request('search', request('q')) }}" 
                                       placeholder="Cari ID, pengajuan, nama karyawan, atau keperluan..."
                                       class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-slate-50 focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 pl-10 pr-4 py-2.5 sm:py-3 text-slate-800 transition outline-none">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                </div>
                            </div>

                            <!-- Mobile-only Filter Toggle Button (Matching Gambar 2) -->
                            <button type="button" @click="openFilter = !openFilter"
                                    class="sm:hidden px-3 py-2.5 rounded-xl font-bold text-xs border border-slate-200 hover:bg-slate-50 text-slate-700 transition inline-flex items-center gap-1.5 shrink-0 cursor-pointer"
                                    :class="openFilter ? 'bg-teal-50 text-teal-700 border-teal-200 shadow-2xs' : 'bg-white'"
                                    title="Tampilkan / Sembunyikan Filter">
                                <svg class="w-4 h-4 text-teal-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                                </svg>
                                @if($hasActiveFilter)
                                    <span class="w-2 h-2 rounded-full bg-teal-500"></span>
                                @endif
                                <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="openFilter ? 'rotate-180 text-teal-600' : 'text-slate-400'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>

                            <button type="submit"
                                    class="inline-flex items-center gap-1.5 px-4 sm:px-5 py-2.5 sm:py-3 rounded-xl text-xs sm:text-sm font-bold text-white shadow-2xs hover:opacity-95 transition cursor-pointer shrink-0"
                                    style="background: var(--gomsn-active-bg) !important;">
                                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                                <span>Cari</span>
                            </button>
                        </div>

                        <!-- Right side: Total counter & Export Excel -->
                        <div class="hidden sm:flex items-center justify-between md:justify-end gap-2 shrink-0">
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200/80 text-xs sm:text-sm font-semibold text-slate-600 shadow-2xs">
                                <span class="w-2 h-2 rounded-full bg-teal-500 animate-pulse"></span>
                                <span>Total <strong id="pengajuan-total-count" class="text-slate-800 font-extrabold">{{ $pengajuanList->total() }}</strong> data</span>
                            </span>

                            @if ($isSuperAdmin || $isFinance || $isAtasan)
                            <button type="submit" name="export" value="excel" title="Export Excel" 
                                    class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold py-2 sm:py-2.5 px-3.5 sm:px-4 rounded-xl inline-flex items-center gap-1.5 shadow-2xs hover:shadow-xs transition cursor-pointer shrink-0">
                                <svg class="w-4 h-4 text-white shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <span>Export Excel</span>
                            </button>
                            @endif
                        </div>
                    </div>

                    <!-- Row 2: Filters Dropdown Grid & Reset (Hidden on mobile by default, toggled via button) -->
                    <div :class="openFilter ? 'block' : 'hidden sm:block'" class="pt-3 border-t border-slate-100">
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:flex lg:flex-wrap items-center gap-2.5">
                            <!-- Dropdown Semua Jenis -->
                            <div class="col-span-1 lg:w-44">
                                <select name="jenis" onchange="this.form.submit()" class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="">Semua Jenis</option>
                                    <option value="STOK" {{ request('jenis') === 'STOK' ? 'selected' : '' }}>Stok</option>
                                    <option value="DANA" {{ request('jenis') === 'DANA' ? 'selected' : '' }}>Dana</option>
                                    <option value="BELI" {{ request('jenis') === 'BELI' ? 'selected' : '' }}>Beli</option>
                                    <option value="PERMINTAAN" {{ request('jenis') === 'PERMINTAAN' ? 'selected' : '' }}>Permintaan</option>
                                </select>
                            </div>

                            <!-- Dropdown Semua Divisi -->
                            <div class="col-span-1 lg:w-40">
                                <select name="divisi" onchange="this.form.submit()" class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="">Semua Divisi</option>
                                    @foreach ($divisions as $div)
                                        <option value="{{ $div }}" {{ request('divisi') === $div ? 'selected' : '' }}>{{ $div }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Filter Status -->
                            <div class="col-span-1 lg:w-48">
                                <select name="status" onchange="this.form.submit()" class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="">Semua Status</option>
                                    <option value="menunggu_finance" {{ request('status') === 'menunggu_finance' ? 'selected' : '' }}>Menunggu Finance</option>
                                    <option value="menunggu_executive" {{ request('status') === 'menunggu_executive' ? 'selected' : '' }}>Menunggu Executive</option>
                                    <option value="dicairkan" {{ request('status') === 'dicairkan' ? 'selected' : '' }}>Dicairkan</option>
                                    <option value="menunggu_bukti" {{ request('status') === 'menunggu_bukti' ? 'selected' : '' }}>Verifikasi Nota</option>
                                    <option value="selesai" {{ request('status') === 'selesai' ? 'selected' : '' }}>Selesai</option>
                                    <option value="ditolak" {{ request('status') === 'ditolak' ? 'selected' : '' }}>Ditolak</option>
                                </select>
                            </div>

                            <!-- Dropdown Bulan -->
                            <div class="col-span-1 lg:w-40">
                                <select name="bulan" onchange="this.form.submit()" class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="all" {{ (string) $curSelectedMonth === 'all' || (string) $curSelectedMonth === '' ? 'selected' : '' }}>Semua Bulan</option>
                                    @foreach ($monthsList as $mNum => $mLabel)
                                        <option value="{{ $mNum }}" {{ (string) $curSelectedMonth === (string) $mNum ? 'selected' : '' }}>{{ $mLabel }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Dropdown Tahun -->
                            <div class="col-span-1 lg:w-36">
                                <select name="tahun" onchange="this.form.submit()" class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="all" {{ (string) $curSelectedYear === 'all' || (string) $curSelectedYear === '' ? 'selected' : '' }}>Semua Tahun</option>
                                    @for ($y = date('Y') + 1; $y >= 2024; $y--)
                                        <option value="{{ $y }}" {{ (string) $curSelectedYear === (string) $y ? 'selected' : '' }}>{{ $y }}</option>
                                    @endfor
                                </select>
                            </div>

                            <!-- Reset Button -->
                            @if(request('search') || request('jenis') || request('divisi') || request('status') || (request('bulan') && request('bulan') !== 'all' && request('bulan') !== (string)date('n')) || (request('tahun') && request('tahun') !== 'all' && request('tahun') !== (string)date('Y')))
                            <div class="col-span-2 sm:col-span-1 lg:w-auto">
                                <a href="{{ route('gomsn.pengajuan.index', request('tab') ? ['tab' => request('tab')] : []) }}"
                                   class="w-full inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 transition shadow-2xs cursor-pointer"
                                   title="Reset Semua Filter">
                                    <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                    <span>Reset</span>
                                </a>
                            </div>
                            @endif
                        </div>
                    </div>
                </form>
            </div>

            <!-- 3. Daftar Pengajuan (Finance) -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div style="background: var(--gomsn-header-bg) !important;" class="gomsn-themed-banner px-4 sm:px-6 py-4 flex items-center justify-between text-white">
                    <div class="flex items-center gap-2 font-bold text-sm lg:text-base">
                        <span class="text-[#18C4C4] font-extrabold">#</span>
                        <span>Daftar Pengajuan Karyawan</span>
                    </div>
                    <span class="text-xs lg:text-sm font-semibold text-white/90 bg-white/10 px-3 py-1 rounded-full">
                        Total: <span id="pengajuan-header-total">{{ $pengajuanList->total() }}</span> data
                    </span>
                </div>

                <div id="pengajuan-empty-state" class="p-6 bg-slate-50/50 {{ $pengajuanList->isEmpty() ? '' : 'hidden' }}">
                    <div class="bg-white rounded-2xl border border-dashed border-slate-200 py-12 px-4 text-center">
                        <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                        <p class="text-sm font-bold text-slate-700">Tidak Ada Data Pengajuan</p>
                        <p class="text-xs text-slate-400 mt-0.5">Belum ada data pengajuan karyawan yang sesuai dengan filter.</p>
                    </div>
                </div>

                <!-- DESKTOP VIEW: Table List (hidden md:table / visible on desktop) -->
                <div id="pengajuan-desktop-table-wrapper" class="hidden md:block overflow-x-auto {{ $pengajuanList->isEmpty() ? 'hidden' : '' }}">
                    <table class="w-full text-left border-collapse text-xs lg:text-sm min-w-[700px]">
                        <thead>
                            <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-700 font-bold uppercase tracking-wider text-xs lg:text-[13px]">
                                <th class="py-4 px-5 font-bold">No. Pengajuan</th>
                                <th class="py-4 px-5 font-bold">Tanggal</th>
                                @if (! $isMyOwnView)
                                <th class="py-4 px-5 font-bold">Pemohon</th>
                                @endif
                                <th class="py-4 px-5 font-bold text-center">Jenis</th>
                                <th class="py-4 px-5 font-bold text-center">Status</th>
                                <th class="py-4 px-5 font-bold text-center w-36">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="pengajuan-table-tbody" class="divide-y divide-slate-100 bg-white">
                            @foreach ($pengajuanList as $item)
                                @include('gomsn.pengajuan.partials.finance_row', ['item' => $item, 'isMyOwnView' => $isMyOwnView])
                            @endforeach
                        </tbody>
                        </table>
                    </div>

                    <!-- MOBILE VIEW: Card Grid (md:hidden) -->
                    <div id="pengajuan-mobile-wrapper" class="md:hidden p-4 sm:p-5 bg-slate-50/50 {{ $pengajuanList->isEmpty() ? 'hidden' : '' }}">
                        <div id="pengajuan-mobile-container" class="space-y-4">
                            @foreach ($pengajuanList as $item)
                                @include('gomsn.pengajuan.partials.finance_card', ['item' => $item])
                            @endforeach
                        </div>
                    </div>

                @if ($pengajuanList->hasPages())
                <div class="p-4 border-t border-slate-200 bg-white">
                    {{ $pengajuanList->links() }}
                </div>
                @endif
            </div>

        @else
            <!-- ============================================== -->
            <!-- TAMPILAN STANDAR (KARYAWAN / ATASAN / ADMIN)   -->
            <!-- ============================================== -->

            <!-- 4 KPI Stats Summary Cards (Total Pengajuan, Total Disetujui, Total Ditolak, Total Dana) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <!-- Card 1: Total Pengajuan -->
                <div class="bg-white rounded-2xl p-3.5 sm:p-5 border border-slate-200/80 shadow-xs flex items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <span class="text-[11px] sm:text-xs font-semibold text-slate-500 block mb-0.5 truncate">Total Pengajuan</span>
                        <span class="text-xl sm:text-2xl font-heading font-extrabold text-slate-900">{{ $financeMetrics['total'] }}</span>
                    </div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/>
                        </svg>
                    </div>
                </div>

                <!-- Card 2: Total Disetujui -->
                <div class="bg-white rounded-2xl p-3.5 sm:p-5 border border-slate-200/80 shadow-xs flex items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <span class="text-[11px] sm:text-xs font-semibold text-slate-500 block mb-0.5 truncate">Total Disetujui</span>
                        <span class="text-xl sm:text-2xl font-heading font-extrabold text-slate-900">{{ $financeMetrics['approved'] }}</span>
                    </div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </div>

                <!-- Card 3: Total Ditolak -->
                <div class="bg-white rounded-2xl p-3.5 sm:p-5 border border-slate-200/80 shadow-xs flex items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <span class="text-[11px] sm:text-xs font-semibold text-slate-500 block mb-0.5 truncate">Total Ditolak</span>
                        <span class="text-xl sm:text-2xl font-heading font-extrabold text-slate-900">{{ $financeMetrics['rejected'] }}</span>
                    </div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </div>

                <!-- Card 4: Total Dana -->
                <div class="bg-white rounded-2xl p-3.5 sm:p-5 border border-slate-200/80 shadow-xs flex items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <span class="text-[11px] sm:text-xs font-semibold text-slate-500 block mb-0.5 truncate">Total Dana</span>
                        <span class="text-sm sm:text-xl font-heading font-extrabold text-slate-900 block truncate">
                            Rp {{ number_format($financeMetrics['total_dana'], 0, ',', '.') }}
                        </span>
                    </div>
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/>
                            <path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9zM4 13a1 1 0 011-1h1a1 1 0 110 2H5a1 1 0 01-1-1zm5-1a1 1 0 100 2h1a1 1 0 100-2H9z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                </div>
            </div>

            <!-- Navigation Tabs (Untuk Super Admin) -->
            @if ($isSuperAdmin && ! $isCeoUser)
            <div class="flex items-center gap-2 border-b border-slate-200 pb-2 text-xs font-semibold overflow-x-auto">
                <a href="{{ route('gomsn.pengajuan.index', ['tab' => 'my']) }}" 
                   class="px-3.5 py-2 rounded-xl transition-all flex items-center gap-2 shrink-0 {{ $tab === 'my' ? 'bg-[#18C4C4] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    <span>Pengajuan Saya</span>
                </a>

                <a href="{{ route('gomsn.pengajuan.index', ['tab' => 'all']) }}" 
                   class="px-3.5 py-2 rounded-xl transition-all flex items-center gap-2 shrink-0 {{ $tab === 'all' ? 'bg-[#18C4C4] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span>Semua Pengajuan</span>
                </a>
            </div>
            @endif

            <!-- Filter Bar Standar (Modern, Rapi & Lengkap) -->
            @php
                $hasActiveFilterStd = (bool) (request('jenis') || request('divisi') || request('status') || (request()->filled('bulan') && request('bulan') !== 'all' && (int)request('bulan') !== (int)date('n')) || (request()->filled('tahun') && request('tahun') !== 'all' && (int)request('tahun') !== (int)date('Y')));
            @endphp
            <div x-data="{ openFilter: false }" class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200/90 shadow-xs space-y-3.5">
                <form method="GET" action="{{ route('gomsn.pengajuan.index') }}" class="space-y-3.5">
                    @if(request('tab'))
                        <input type="hidden" name="tab" value="{{ request('tab') }}">
                    @endif

                    <!-- Row 1: Search & Actions Header Toolbar -->
                    <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
                        <!-- Search Input Bar -->
                        <div class="flex items-center gap-2 flex-1">
                            <div class="relative flex-1">
                                <input type="text" name="search" value="{{ request('search', request('q')) }}" 
                                       placeholder="Cari ID, pengajuan, nama karyawan, atau keperluan..."
                                       class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-slate-50 focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 pl-10 pr-4 py-2.5 sm:py-3 text-slate-800 transition outline-none">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                    <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                </div>
                            </div>

                            <!-- Mobile-only Filter Toggle Button (Matching Gambar 2) -->
                            <button type="button" @click="openFilter = !openFilter"
                                    class="sm:hidden px-3 py-2.5 rounded-xl font-bold text-xs border border-slate-200 hover:bg-slate-50 text-slate-700 transition inline-flex items-center gap-1.5 shrink-0 cursor-pointer"
                                    :class="openFilter ? 'bg-teal-50 text-teal-700 border-teal-200 shadow-2xs' : 'bg-white'"
                                    title="Tampilkan / Sembunyikan Filter">
                                <svg class="w-4 h-4 text-teal-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                                </svg>
                                @if($hasActiveFilterStd)
                                    <span class="w-2 h-2 rounded-full bg-teal-500"></span>
                                @endif
                                <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="openFilter ? 'rotate-180 text-teal-600' : 'text-slate-400'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>

                            <button type="submit"
                                    class="inline-flex items-center gap-1.5 px-4 sm:px-5 py-2.5 sm:py-3 rounded-xl text-xs sm:text-sm font-bold text-white shadow-2xs hover:opacity-95 transition cursor-pointer shrink-0"
                                    style="background: var(--gomsn-active-bg) !important;">
                                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                                <span>Cari</span>
                            </button>
                        </div>

                        <!-- Right side: Total counter & Export -->
                        <div class="hidden sm:flex items-center justify-between md:justify-end gap-2 shrink-0">
                            <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200/80 text-xs sm:text-sm font-semibold text-slate-600 shadow-2xs">
                                <span class="w-2 h-2 rounded-full bg-teal-500 animate-pulse"></span>
                                <span>Total <strong class="text-slate-800 font-extrabold">{{ $pengajuanList->total() }}</strong> pengajuan</span>
                            </span>

                            @if ($isSuperAdmin || $isFinance || $isAtasan)
                            <button type="submit" name="export" value="excel" title="Export Excel" 
                                    class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-bold py-2 sm:py-2.5 px-3.5 sm:px-4 rounded-xl inline-flex items-center gap-1.5 shadow-2xs hover:shadow-xs transition cursor-pointer shrink-0">
                                <svg class="w-4 h-4 text-white shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <span>Export Excel</span>
                            </button>
                            @endif
                        </div>
                    </div>

                    <!-- Row 2: Filters Dropdown Grid & Reset (Hidden on mobile by default, toggled via button) -->
                    <div :class="openFilter ? 'block' : 'hidden sm:block'" class="pt-3 border-t border-slate-100">
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:flex lg:flex-wrap items-center gap-2.5">
                            <!-- Filter Jenis -->
                            <div class="col-span-1 lg:w-44">
                                <select name="jenis" onchange="this.form.submit()" 
                                        class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="">Semua Jenis</option>
                                    <option value="DANA" {{ request('jenis') === 'DANA' ? 'selected' : '' }}>Kasbon Dana</option>
                                    <option value="BELI" {{ request('jenis') === 'BELI' ? 'selected' : '' }}>Pengadaan (Beli)</option>
                                    <option value="STOK" {{ request('jenis') === 'STOK' ? 'selected' : '' }}>Stok Gudang</option>
                                    <option value="PERMINTAAN" {{ request('jenis') === 'PERMINTAAN' ? 'selected' : '' }}>Permintaan</option>
                                </select>
                            </div>

                            <!-- Filter Status -->
                            <div class="col-span-1 lg:w-48">
                                <select name="status" onchange="this.form.submit()" 
                                        class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="">Semua Status</option>
                                    <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Draft</option>
                                    <option value="menunggu_atasan" {{ request('status') === 'menunggu_atasan' ? 'selected' : '' }}>Menunggu Atasan</option>
                                    <option value="menunggu_finance" {{ request('status') === 'menunggu_finance' ? 'selected' : '' }}>Menunggu Finance</option>
                                    <option value="menunggu_executive" {{ request('status') === 'menunggu_executive' ? 'selected' : '' }}>Menunggu Executive</option>
                                    <option value="dicairkan" {{ request('status') === 'dicairkan' ? 'selected' : '' }}>Dicairkan</option>
                                    <option value="menunggu_bukti" {{ request('status') === 'menunggu_bukti' ? 'selected' : '' }}>Verifikasi Nota</option>
                                    <option value="selesai" {{ request('status') === 'selesai' ? 'selected' : '' }}>Selesai</option>
                                    <option value="ditolak" {{ request('status') === 'ditolak' ? 'selected' : '' }}>Ditolak</option>
                                </select>
                            </div>

                            @if ($isSuperAdmin || $isFinance || $isCeoUser)
                            <!-- Filter Divisi -->
                            <div class="col-span-1 lg:w-40">
                                <select name="divisi" onchange="this.form.submit()" 
                                        class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="">Semua Divisi</option>
                                    @foreach (($divisions ?? collect()) as $div)
                                        <option value="{{ $div }}" {{ request('divisi') === $div ? 'selected' : '' }}>{{ $div }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @endif

                            <!-- Filter Bulan -->
                            <div class="col-span-1 lg:w-40">
                                <select name="bulan" onchange="this.form.submit()" 
                                        class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="all" {{ (string) $curSelectedMonth === 'all' || (string) $curSelectedMonth === '' ? 'selected' : '' }}>Semua Bulan</option>
                                    @foreach ($monthsList as $mNum => $mLabel)
                                        <option value="{{ $mNum }}" {{ (string) $curSelectedMonth === (string) $mNum ? 'selected' : '' }}>{{ $mLabel }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Filter Tahun -->
                            <div class="col-span-1 lg:w-36">
                                <select name="tahun" onchange="this.form.submit()" 
                                        class="w-full text-xs sm:text-sm rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white focus:bg-white focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 py-2.5 px-3 font-semibold text-slate-700 shadow-2xs cursor-pointer transition">
                                    <option value="all" {{ (string) $curSelectedYear === 'all' || (string) $curSelectedYear === '' ? 'selected' : '' }}>Semua Tahun</option>
                                    @for ($y = date('Y') + 1; $y >= 2024; $y--)
                                        <option value="{{ $y }}" {{ (string) $curSelectedYear === (string) $y ? 'selected' : '' }}>{{ $y }}</option>
                                    @endfor
                                </select>
                            </div>

                            <!-- Reset Filter Button (if filtered) -->
                            @if(request('search') || request('jenis') || request('status') || request('divisi') || (request('bulan') && request('bulan') !== 'all' && request('bulan') !== (string)date('n')) || (request('tahun') && request('tahun') !== 'all' && request('tahun') !== (string)date('Y')))
                            <div class="col-span-2 sm:col-span-1 lg:w-auto">
                                <a href="{{ route('gomsn.pengajuan.index', request('tab') ? ['tab' => request('tab')] : []) }}"
                                   class="w-full inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl text-xs sm:text-sm font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 transition shadow-2xs cursor-pointer"
                                   title="Reset Semua Filter">
                                    <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                    <span>Reset</span>
                                </a>
                            </div>
                            @endif
                        </div>
                    </div>
                </form>
            </div>

            @if ($isCeoUser)
            <!-- KHUSUS CEO: STATISTIK PENGAJUAN PER KARYAWAN (BENTUK CARD SESUAI PERMINTAAN) -->
            <div class="space-y-4">
                <style>
                    /* Kartu Karyawan Modern Style (CEO Monitoring View) */
                    .emp-overtime-card {
                        background: #ffffff !important;
                        border: 1px solid #e2e8f0 !important;
                        border-radius: 24px !important;
                        padding: 12px 14px !important;
                        box-shadow: 0 4px 18px rgba(0, 0, 0, 0.04) !important;
                        display: flex !important;
                        flex-direction: row !important;
                        align-items: stretch !important;
                        position: relative !important;
                        overflow: hidden !important;
                        gap: 12px !important;
                    }
                    html.dark .emp-overtime-card {
                        background: #131c2e !important;
                        border-color: rgba(51, 65, 85, 0.85) !important;
                        box-shadow: 0 12px 28px rgba(0, 0, 0, 0.4) !important;
                    }
                    .emp-overtime-photo-panel {
                        width: 108px !important;
                        min-width: 108px !important;
                        max-width: 108px !important;
                        height: 165px !important;
                        min-height: 165px !important;
                        max-height: 165px !important;
                        border-radius: 18px 18px 45px 18px !important;
                        flex-shrink: 0 !important;
                        position: relative !important;
                        overflow: hidden !important;
                        display: flex !important;
                        align-items: flex-end !important;
                        justify-content: center !important;
                        background: linear-gradient(145deg, #029990 0%, #038078 45%, #015c57 100%) !important;
                    }
                    .emp-overtime-photo-img {
                        width: 100% !important;
                        height: 165px !important;
                        max-height: 165px !important;
                        object-fit: contain !important;
                        object-position: center bottom !important;
                        display: block !important;
                        pointer-events: none !important;
                        filter: drop-shadow(0 8px 14px rgba(0,0,0,0.32)) !important;
                    }
                    @media (max-width: 640px) {
                        .emp-overtime-card {
                            flex-direction: row !important;
                            padding: 10px !important;
                            gap: 10px !important;
                            border-radius: 20px !important;
                        }
                        .emp-overtime-photo-panel {
                            width: 100px !important;
                            min-width: 100px !important;
                            max-width: 100px !important;
                            height: 155px !important;
                            min-height: 155px !important;
                            max-height: 155px !important;
                            border-radius: 16px 16px 38px 16px !important;
                        }
                        .emp-overtime-photo-img {
                            height: 155px !important;
                            max-height: 155px !important;
                        }
                    }
                    /* 4 Kolom di Layar Monitor Besar / TV / Komputer Laptop Besar (>= 1400px) */
                    @media (min-width: 1400px) {
                        .emp-overtime-grid {
                            grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
                        }
                    }
                </style>

                <div style="background: var(--gomsn-header-bg) !important;" class="gomsn-themed-banner px-4 sm:px-5 py-3.5 rounded-2xl flex items-center justify-between text-white shadow-xs">
                    <div class="flex items-center gap-2 font-bold text-sm">
                        <span class="text-[#18C4C4] font-extrabold">#</span>
                        <span>Ringkasan Pengajuan Per Karyawan</span>
                    </div>
                    <span class="text-xs font-semibold text-white/90 bg-white/10 px-2.5 py-1 rounded-full">
                        Total: {{ count($employeeStats ?? []) }} Karyawan Terdata
                    </span>
                </div>

                <div class="emp-overtime-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-3 min-[1400px]:grid-cols-4 2xl:grid-cols-4 gap-4 sm:gap-5">
                    @forelse (($employeeStats ?? []) as $stat)
                        @php
                            $cardUser = $stat['user'];
                            $cardAvatar = $cardUser->avatar_url ?? null;
                            $cardInitials = $cardUser->initials ?? strtoupper(substr($cardUser->name ?? 'K', 0, 2));
                        @endphp
                        <div class="emp-overtime-card {{ $stat['pending_count'] > 0 ? 'border-amber-300 ring-2 ring-amber-400/25 shadow-[0_8px_24px_rgba(245,158,11,0.12)]' : '' }} hover:shadow-[0_14px_32px_rgba(0,0,0,0.08)] hover:-translate-y-0.5 transition-all duration-300 group"
                             style="position: relative; overflow: hidden; display: flex; flex-direction: row; align-items: stretch;">
                            <!-- Background Soft Ambient Wave Kanan -->
                            <svg class="absolute right-0 bottom-0 h-full w-2/5 pointer-events-none opacity-20" viewBox="0 0 200 200" fill="none" preserveAspectRatio="none">
                                <circle cx="170" cy="170" r="130" fill="#2dd4bf" filter="blur(50px)"/>
                                <path d="M 40 200 C 110 130, 150 170, 200 110" stroke="#0d9488" stroke-width="1.5" stroke-opacity="0.25"/>
                            </svg>

                            <!-- KIRI: Panel Foto Profil Modern dengan Kurva Organik -->
                            <div class="emp-overtime-photo-panel select-none"
                                 style="position: relative; overflow: hidden; width: 108px; min-width: 108px; max-width: 108px; height: 165px; min-height: 165px; max-height: 165px; border-radius: 18px 18px 45px 18px; flex-shrink: 0; display: flex; align-items: flex-end; justify-content: center; background: linear-gradient(145deg, #029990 0%, #038078 45%, #015c57 100%);">
                                <div class="absolute inset-0 pointer-events-none" style="position: absolute; inset: 0;">
                                    <div class="absolute -top-6 -left-6 w-24 h-24 rounded-full bg-teal-300/20 blur-xl"></div>
                                    <svg class="w-full h-full opacity-35" viewBox="0 0 200 240" fill="none" preserveAspectRatio="none">
                                        <circle cx="40" cy="190" r="110" stroke="rgba(255,255,255,0.25)" stroke-width="2"/>
                                        <circle cx="40" cy="190" r="140" stroke="rgba(94,234,212,0.3)" stroke-width="1.5"/>
                                        <circle cx="40" cy="190" r="80" fill="rgba(20,184,166,0.35)"/>
                                    </svg>
                                </div>

                                <!-- Pill Badges di Kiri Atas Panel Foto -->
                                <div class="absolute top-2 left-2 z-10 flex flex-col gap-1 items-start">
                                    <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold text-white shadow-xs"
                                         style="background: rgba(3, 62, 57, 0.85); backdrop-filter: blur(8px); border: 1px solid rgba(94, 234, 212, 0.45);">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 shadow-[0_0_6px_#34d399]"></span>
                                        <span>{{ $stat['total_count'] }} Pengajuan</span>
                                    </div>
                                </div>

                                <!-- Foto Profil Karyawan / Fallback Icon Profile User -->
                                @if ($cardAvatar)
                                    <img src="{{ $cardAvatar }}" alt="{{ $cardUser->name }}"
                                         class="emp-overtime-photo-img transition-transform duration-500 group-hover:scale-105"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                    <div class="flex-col items-center justify-center text-white" style="display:none; width:100%; height:100%; align-items:center; justify-content:center;">
                                        <div class="flex items-center justify-center text-white shadow-md" style="width:52px; height:52px; border-radius:50%; background:rgba(255,255,255,0.18); border:2px solid rgba(255,255,255,0.45); margin-bottom:14px;">
                                            <svg class="w-7 h-7 text-white drop-shadow-xs" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                            </svg>
                                        </div>
                                    </div>
                                @else
                                    <div class="flex flex-col items-center justify-center text-white w-full h-full" style="align-items:center; justify-content:center;">
                                        <div class="flex items-center justify-center text-white shadow-md" style="width:52px; height:52px; border-radius:50%; background:rgba(255,255,255,0.18); border:2px solid rgba(255,255,255,0.45); margin-bottom:14px;">
                                            <svg class="w-7 h-7 text-white drop-shadow-xs" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                            </svg>
                                        </div>
                                    </div>
                                @endif
                            </div>

                            <!-- KANAN: Data Lengkap Karyawan -->
                            <div class="flex-1 min-w-0 flex flex-col justify-between h-full gap-2 relative z-10 py-0.5">
                                <div class="min-w-0">
                                    <!-- Status Indikator -->
                                    <div class="flex items-center justify-between gap-1 text-[10px] font-semibold text-teal-800">
                                        <span class="inline-flex items-center gap-1 text-teal-700 shrink-0">
                                            <svg class="w-3 h-3 text-teal-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2" stroke-linecap="round" stroke-linejoin="round"/>
                                                <line x1="16" y1="2" x2="16" y2="6" stroke-linecap="round" stroke-linejoin="round"/>
                                                <line x1="8" y1="2" x2="8" y2="6" stroke-linecap="round" stroke-linejoin="round"/>
                                                <line x1="3" y1="10" x2="21" y2="10" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                            {{ (string) $curSelectedMonth !== 'all' && (string) $curSelectedMonth !== '' ? ($monthsList[(int) $curSelectedMonth] ?? 'Periode') . ' ' . ((string) $curSelectedYear !== 'all' && (string) $curSelectedYear !== '' ? $curSelectedYear : date('Y')) : 'Semua Periode' }}
                                        </span>

                                        @if ($stat['pending_count'] > 0)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-black text-amber-900 bg-amber-100 border border-amber-300 shadow-2xs shrink-0 animate-pulse">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                                {{ $stat['pending_count'] }} Menunggu
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200/80 shrink-0">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                Tuntas
                                            </span>
                                        @endif
                                    </div>

                                    <!-- Nama Karyawan -->
                                    <h3 class="font-black text-slate-900 text-sm uppercase tracking-tight truncate leading-snug mt-0.5" title="{{ $cardUser->name }}">
                                        {{ $cardUser->name }}
                                    </h3>

                                    <!-- Kode Karyawan & Divisi -->
                                    <div class="flex items-center gap-1.5 mt-1">
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-bold font-mono text-teal-800 bg-[#e0f4f2] border border-teal-200">
                                            {{ $cardUser->employee_code ?: 'KR' . $cardUser->id }}
                                        </span>
                                        <span class="text-slate-300 text-[10px]">•</span>
                                        <span class="text-[10.5px] font-semibold text-slate-500 truncate">
                                            {{ $cardUser->division ?: 'Divisi Umum' }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Baris 2: Breakdown Status (Disetujui, Menunggu, Ditolak) -->
                                <div class="grid grid-cols-3 gap-1 py-1.5 px-2 rounded-xl bg-slate-50/90 border border-slate-100 text-center">
                                    <div>
                                        <div class="text-[8.5px] font-semibold text-emerald-600">Disetujui</div>
                                        <div class="text-[11.5px] font-black text-emerald-700 leading-tight mt-0.5">{{ $stat['approved_count'] }}</div>
                                    </div>
                                    <div class="border-x border-slate-200">
                                        <div class="text-[8.5px] font-semibold text-amber-600">Menunggu</div>
                                        <div class="text-[11.5px] font-black text-amber-700 leading-tight mt-0.5">{{ $stat['pending_count'] }}</div>
                                    </div>
                                    <div>
                                        <div class="text-[8.5px] font-semibold text-rose-600">Ditolak</div>
                                        <div class="text-[11.5px] font-black text-rose-700 leading-tight mt-0.5">{{ $stat['rejected_count'] }}</div>
                                    </div>
                                </div>

                                <!-- Breakdown Jenis: Dana, Beli, Stok -->
                                <div class="flex items-center justify-between text-[10px] text-slate-500 px-1 font-medium">
                                    <span class="inline-flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                        Dana: <strong class="text-slate-700">{{ $stat['dana_count'] }}</strong>
                                    </span>
                                    <span class="inline-flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                        Beli: <strong class="text-slate-700">{{ $stat['beli_count'] }}</strong>
                                    </span>
                                    <span class="inline-flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Stok: <strong class="text-slate-700">{{ $stat['stok_count'] }}</strong>
                                    </span>
                                </div>

                                <!-- Baris 3: Total Nominal & Indikator Status (Tanpa Tombol Detail untuk CEO) -->
                                <div class="rounded-xl p-2 px-2.5 flex items-center justify-between gap-1.5"
                                     style="background-color: #eaf6f4; border: 1px solid #d1ede8;">
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[8px] font-bold text-teal-800 uppercase tracking-wider leading-none">TOTAL PENGAJUAN</div>
                                        <div class="text-[12.5px] font-black text-teal-950 truncate leading-tight mt-0.5">
                                            Rp {{ number_format($stat['total_nominal'], 0, ',', '.') }}
                                        </div>
                                    </div>

                                    <span class="inline-flex items-center px-2 py-1 rounded-full text-[10px] font-bold text-teal-800 bg-white/90 border border-teal-200/80 shadow-2xs shrink-0">
                                        {{ $stat['total_count'] }} Data
                                    </span>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="col-span-full p-10 text-center bg-white rounded-2xl border border-slate-200/80 text-slate-400 text-xs">
                            Tidak ada riwayat pengajuan karyawan untuk filter dan periode yang dipilih.
                        </div>
                    @endforelse
                </div>
            </div>
            @else
            <!-- Daftar Pengajuan Standar -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div style="background: var(--gomsn-header-bg) !important;" class="gomsn-themed-banner px-4 sm:px-5 py-3.5 flex items-center justify-between text-white">
                    <div class="flex items-center gap-2 font-bold text-sm">
                        <span class="text-[#18C4C4] font-extrabold">#</span>
                        <span>Daftar Pengajuan</span>
                    </div>
                    <span class="text-xs font-semibold text-white/90 bg-white/10 px-2.5 py-1 rounded-full">
                        Total: {{ $pengajuanList->total() }} data
                    </span>
                </div>

                @if ($pengajuanList->isEmpty())
                    <div class="p-6 bg-slate-50/50">
                        <div class="bg-white rounded-2xl border border-dashed border-slate-200 py-12 px-4 text-center">
                            <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            </div>
                            <p class="text-sm font-bold text-slate-700">Belum Ada Riwayat Pengajuan</p>
                            <p class="text-xs text-slate-400 mt-0.5">Silakan klik tombol "Buat Pengajuan Baru" untuk mengajukan kasbon atau barang.</p>
                        </div>
                    </div>
                @else
                    <!-- DESKTOP VIEW: Table List (hidden md:table / visible on desktop) -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs min-w-[750px]">
                            <thead>
                                <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-700 font-bold uppercase tracking-wider text-[11px]">
                                    <th class="py-3.5 px-4 font-bold">No. Pengajuan</th>
                                    <th class="py-3.5 px-4 font-bold">Tanggal</th>
                                    @if (! $isMyOwnView)
                                    <th class="py-3.5 px-4 font-bold">Pemohon</th>
                                    @endif
                                    <th class="py-3.5 px-4 font-bold text-center">Jenis</th>
                                    <th class="py-3.5 px-4 font-bold text-right">Total Pengajuan</th>
                                    <th class="py-3.5 px-4 font-bold text-center">Status</th>
                                    <th class="py-3.5 px-4 font-bold text-center w-28">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach ($pengajuanList as $item)
                                    @php
                                        $modalData = [
                                            'id' => $item->id,
                                            'nomor' => $item->nomor_pengajuan,
                                            'created_at' => $item->created_at->format('d M Y - H:i') . ' WIB',
                                            'userName' => $item->user?->name ?? 'Karyawan MSN',
                                            'userEmployeeCode' => $item->user?->employee_code ?? '',
                                            'userDivision' => $item->user?->division ?? '-',
                                            'atasanName' => $item->atasan?->name ?? ($item->user?->hasRole(['atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum']) ? 'Pengajuan Mandiri' : 'Atasan Langsung'),
                                            'jenis' => strtolower($item->jenis),
                                            'keperluan' => $item->keperluan ?? '-',
                                            'totalFormatted' => ($item->jenis === 'STOK' ? 'Stok Gudang' : 'Rp' . number_format((float) $item->total_nominal, 0, ',', '.')),
                                            'totalNominal' => (float) $item->total_nominal,
                                            'status' => $item->status,
                                            'buktiTransferPath' => $item->bukti_transfer_path,
                                            'buktiTransferUrl' => $item->bukti_transfer_url,
                                            'rejectUrl' => route('gomsn.pengajuan.reject', $item->id),
                                            'disburseUrl' => route('gomsn.pengajuan.disburse', $item->id),
                                            'realizeUrl' => route('gomsn.pengajuan.realize', $item->id),
                                            'editUrl' => route('gomsn.pengajuan.edit', $item->id),
                                            'showUrl' => route('gomsn.pengajuan.show', $item->id),
                                            'deleteUrl' => route('gomsn.pengajuan.destroy', $item->id),
                                            'userId' => $item->user_id,
                                            'isOwner' => ($item->user_id === auth()->id()),
                                            'nominalRealisasi' => (float) ($item->nominal_realisasi ?? $item->total_nominal),
                                            'nominalRealisasiFormatted' => $item->nominal_realisasi !== null ? ('Rp' . number_format((float) $item->nominal_realisasi, 0, ',', '.')) : null,
                                            'selisihRealisasi' => $item->selisih_realisasi !== null ? (float) $item->selisih_realisasi : null,
                                            'selisihRealisasiFormatted' => $item->selisih_realisasi !== null ? ('Rp' . number_format((float) abs($item->selisih_realisasi), 0, ',', '.')) : null,
                                            'buktiRealisasiPath' => $item->bukti_realisasi_path,
                                            'buktiRealisasiUrl' => $item->bukti_realisasi_url,
                                            'realisasiAt' => $item->realisasi_at?->format('d M Y - H:i') . ' WIB',
                                            'realisasiNotes' => $item->realisasi_notes,
                                            'details' => $item->getModalDetails(),
                                        'personelList' => $item->getPersonelList(),
                                        'personelList' => $item->getPersonelList(),
                                        ];

                                        $badge = match($item->status) {
                                            'draft' => 'bg-slate-100 text-slate-700 border-slate-200',
                                            'menunggu_atasan' => 'bg-amber-50 text-amber-800 border-amber-200',
                                            'menunggu_finance' => 'bg-blue-50 text-blue-800 border-blue-200',
                                            'menunggu_executive' => 'bg-purple-50 text-purple-800 border-purple-200',
                                            'dicairkan' => 'bg-cyan-50 text-cyan-800 border-cyan-200',
                                            'menunggu_bukti' => 'bg-orange-50 text-orange-800 border-orange-200',
                                            'selesai' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                            'ditolak' => 'bg-rose-50 text-rose-800 border-rose-200',
                                            default => 'bg-slate-100 text-slate-700 border-slate-200'
                                        };
                                    @endphp
                                    <tr id="pengajuan-{{ $item->id }}" data-pengajuan-row="{{ $item->id }}" class="hover:bg-teal-50/30 transition-colors scroll-mt-28">
                                        <!-- No. Pengajuan -->
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <button type="button" @click="openModalWith({{ json_encode($modalData) }})" class="inline-flex items-center text-xs font-extrabold text-teal-700 hover:text-white bg-teal-50 hover:bg-teal-700 border border-teal-200/70 px-2.5 py-1 rounded-lg transition cursor-pointer shadow-2xs">
                                                #{{ $item->id }}
                                            </button>
                                        </td>

                                        <!-- Tanggal -->
                                        <td class="py-3.5 px-4 whitespace-nowrap text-slate-700">
                                            <div class="font-medium text-slate-800">{{ $item->created_at->format('d M Y') }}</div>
                                            <div class="text-[10px] text-slate-400 font-sans mt-0.5">{{ $item->created_at->format('H:i') }} WIB</div>
                                        </td>

                                        @if (! $isMyOwnView)
                                        <!-- Pemohon -->
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <div class="flex items-center gap-2.5">
                                                @if ($item->user?->avatar_url)
                                                    <img src="{{ $item->user->avatar_url }}" alt="" class="w-8 h-8 rounded-xl object-cover border border-slate-200 shadow-2xs shrink-0" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                                                @endif
                                                <div class="w-8 h-8 rounded-xl bg-teal-600/10 text-teal-700 font-bold text-xs flex items-center justify-center shrink-0 border border-teal-500/20" style="{{ $item->user?->avatar_url ? 'display:none;' : '' }}">
                                                    {{ $item->user?->initials ?? strtoupper(substr($item->user?->name ?? 'K', 0, 2)) }}
                                                </div>
                                                <div class="min-w-0">
                                                    <span class="font-bold text-slate-800 block truncate leading-tight">{{ $item->user?->name ?? 'Karyawan MSN' }}</span>
                                                    <span class="text-[10px] text-slate-400 block leading-tight mt-0.5">{{ $item->user?->employee_code ?: 'KR'.$item->user_id }} &bull; {{ $item->user?->division ?: '-' }}</span>
                                                </div>
                                            </div>
                                        </td>
                                        @endif

                                        <!-- Jenis -->
                                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                            @if ($item->jenis === 'STOK')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white shadow-2xs">Stok</span>
                                            @elseif ($item->jenis === 'DANA')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500 text-white shadow-2xs">Dana</span>
                                            @elseif ($item->jenis === 'BELI')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-600 text-white shadow-2xs">Beli</span>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-cyan-600 text-white shadow-2xs">Permintaan</span>
                                            @endif
                                        </td>

                                        <!-- Total Pengajuan -->
                                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                            @if ($item->jenis === 'STOK')
                                                <span class="text-amber-700 font-semibold font-sans text-xs">Stok Gudang</span>
                                            @elseif ($item->jenis === 'PERMINTAAN' || $item->jenis === 'BARANG')
                                                <span class="text-cyan-700 font-semibold font-sans text-xs">Permintaan Barang</span>
                                            @else
                                                <span class="font-mono font-bold text-slate-900 text-xs">Rp {{ number_format((float) $item->total_nominal, 0, ',', '.') }}</span>
                                            @endif
                                        </td>

                                        <!-- Status -->
                                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $badge }}">
                                                {{ strtoupper(str_replace('_', ' ', $item->status)) }}
                                            </span>
                                        </td>

                                        <!-- Aksi -->
                                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                            <div class="flex items-center justify-center gap-1.5">
                                                <button type="button"
                                                        @click="openModalWith({{ json_encode($modalData) }})"
                                                        style="background: var(--gomsn-active-bg) !important; color: #ffffff !important;"
                                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl hover:opacity-90 text-white text-xs font-bold transition shadow-2xs cursor-pointer group">
                                                    <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                    </svg>
                                                    <span>Detail</span>
                                                </button>
                                                @if ($isAdminActor || ($item->user_id === auth()->id() && in_array($item->status, ['draft', 'menunggu_atasan']) && ! $item->approvals()->where('action', 'approved')->exists()))
                                                    <a href="{{ route('gomsn.pengajuan.edit', $item->id) }}" 
                                                       class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-500 hover:text-white transition shadow-2xs" 
                                                       title="Edit Pengajuan">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                                        <span>Edit</span>
                                                    </a>
                                                @endif
                                                @if ($isAdminActor)
                                                    <form method="POST" action="{{ route('gomsn.pengajuan.destroy', $item->id) }}"
                                                          onsubmit="return confirm('Yakin ingin menghapus pengajuan {{ $item->nomor_pengajuan }}?');"
                                                          class="inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition shadow-2xs cursor-pointer"
                                                                title="Hapus Pengajuan">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                            <span>Hapus</span>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <!-- MOBILE VIEW: Card Grid (md:hidden) -->
                    <div class="md:hidden p-4 sm:p-5 bg-slate-50/50">
                        <div class="space-y-4">
                            @foreach ($pengajuanList as $item)
                                @php
                                    $modalData = [
                                        'id' => $item->id,
                                        'nomor' => $item->nomor_pengajuan,
                                        'created_at' => $item->created_at->format('d M Y - H:i') . ' WIB',
                                        'userName' => $item->user?->name ?? 'Karyawan MSN',
                                        'userEmployeeCode' => $item->user?->employee_code ?? '',
                                        'userDivision' => $item->user?->division ?? '-',
                                        'atasanName' => $item->atasan?->name ?? ($item->user?->hasRole(['atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum']) ? 'Pengajuan Mandiri' : 'Atasan Langsung'),
                                        'jenis' => strtolower($item->jenis),
                                        'keperluan' => $item->keperluan ?? '-',
                                        'totalFormatted' => ($item->jenis === 'STOK' ? 'Stok Gudang' : 'Rp' . number_format((float) $item->total_nominal, 0, ',', '.')),
                                        'totalNominal' => (float) $item->total_nominal,
                                        'status' => $item->status,
                                        'buktiTransferPath' => $item->bukti_transfer_path,
                                        'buktiTransferUrl' => $item->bukti_transfer_url,
                                        'rejectUrl' => route('gomsn.pengajuan.reject', $item->id),
                                        'disburseUrl' => route('gomsn.pengajuan.disburse', $item->id),
                                        'realizeUrl' => route('gomsn.pengajuan.realize', $item->id),
                                        'editUrl' => route('gomsn.pengajuan.edit', $item->id),
                                        'showUrl' => route('gomsn.pengajuan.show', $item->id),
                                        'deleteUrl' => route('gomsn.pengajuan.destroy', $item->id),
                                        'userId' => $item->user_id,
                                        'isOwner' => ($item->user_id === auth()->id()),
                                        'nominalRealisasi' => (float) ($item->nominal_realisasi ?? $item->total_nominal),
                                        'nominalRealisasiFormatted' => $item->nominal_realisasi !== null ? ('Rp' . number_format((float) $item->nominal_realisasi, 0, ',', '.')) : null,
                                        'selisihRealisasi' => $item->selisih_realisasi !== null ? (float) $item->selisih_realisasi : null,
                                        'selisihRealisasiFormatted' => $item->selisih_realisasi !== null ? ('Rp' . number_format((float) abs($item->selisih_realisasi), 0, ',', '.')) : null,
                                        'buktiRealisasiPath' => $item->bukti_realisasi_path,
                                        'buktiRealisasiUrl' => $item->bukti_realisasi_url,
                                        'realisasiAt' => $item->realisasi_at?->format('d M Y - H:i') . ' WIB',
                                        'realisasiNotes' => $item->realisasi_notes,
                                        'details' => $item->getModalDetails(),
                                        'personelList' => $item->getPersonelList(),
                                        'personelList' => $item->getPersonelList(),
                                    ];

                                    $badge = match($item->status) {
                                        'draft' => 'bg-slate-100 text-slate-700 border-slate-200',
                                        'menunggu_atasan' => 'bg-amber-50 text-amber-800 border-amber-200',
                                        'menunggu_finance' => 'bg-blue-50 text-blue-800 border-blue-200',
                                        'menunggu_executive' => 'bg-purple-50 text-purple-800 border-purple-200',
                                        'dicairkan' => 'bg-cyan-50 text-cyan-800 border-cyan-200',
                                        'menunggu_bukti' => 'bg-orange-50 text-orange-800 border-orange-200',
                                        'selesai' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                        'ditolak' => 'bg-rose-50 text-rose-800 border-rose-200',
                                        default => 'bg-slate-100 text-slate-700 border-slate-200'
                                    };
                                @endphp

                                <div id="pengajuan-card-{{ $item->id }}" data-pengajuan-row="{{ $item->id }}" class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs hover:shadow-md hover:border-teal-300/80 transition-all duration-200 flex flex-col justify-between p-4 sm:p-5 gap-3.5 scroll-mt-28">
                                    <div>
                                        <!-- Top Row: Nomor & Badges -->
                                        <div class="flex items-start justify-between gap-2.5 mb-3.5">
                                            <div class="min-w-0">
                                                <button type="button" @click="openModalWith({{ json_encode($modalData) }})" class="inline-flex items-center gap-1.5 text-left group cursor-pointer">
                                                    <span class="text-sm font-extrabold text-teal-700 group-hover:text-white bg-teal-50 group-hover:bg-teal-700 border border-teal-200/80 px-2.5 py-1 rounded-xl transition">#{{ $item->id }}</span>
                                                </button>
                                                <div class="flex items-center gap-1.5 text-xs text-slate-500 mt-1.5 font-medium">
                                                    <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                        <circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2"/>
                                                    </svg>
                                                    <span>{{ $item->created_at->format('d M Y, H:i') }} WIB</span>
                                                </div>
                                            </div>

                                            <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0">
                                                @if ($item->jenis === 'STOK')
                                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-amber-500 text-white shadow-2xs">Stok</span>
                                                @elseif ($item->jenis === 'DANA')
                                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-500 text-white shadow-2xs">Dana</span>
                                                @elseif ($item->jenis === 'BELI')
                                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-blue-600 text-white shadow-2xs">Beli</span>
                                                @else
                                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-cyan-600 text-white shadow-2xs">Permintaan</span>
                                                @endif

                                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border {{ $badge }}">
                                                    {{ strtoupper(str_replace('_', ' ', $item->status)) }}
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Status Atasan & Status Finance (Tampilan Saya di Mobile) -->
                                        @if ($isMyOwnView)
                                        @php
                                            $atasanApp = $item->approvals->firstWhere('stage', 'atasan');
                                            $financeApp = $item->approvals->firstWhere('stage', 'finance');

                                            if ($atasanApp) {
                                                $stAtasan = $atasanApp->action === 'rejected'
                                                    ? ['label' => 'Ditolak', 'cls' => 'bg-rose-50 text-rose-700 border-rose-200', 'dot' => 'bg-rose-500']
                                                    : ['label' => 'Disetujui', 'cls' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500'];
                                            } elseif (in_array($item->status, ['menunggu_finance', 'menunggu_executive', 'dicairkan', 'menunggu_bukti', 'selesai'], true)) {
                                                $stAtasan = ['label' => 'Disetujui', 'cls' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500'];
                                            } elseif ($item->status === 'ditolak') {
                                                $stAtasan = ['label' => 'Ditolak', 'cls' => 'bg-rose-50 text-rose-700 border-rose-200', 'dot' => 'bg-rose-500'];
                                            } else {
                                                $stAtasan = ['label' => 'Menunggu', 'cls' => 'bg-amber-50 text-amber-700 border-amber-200', 'dot' => 'bg-amber-500 animate-pulse'];
                                            }

                                            if ($financeApp) {
                                                $stFinance = $financeApp->action === 'rejected'
                                                    ? ['label' => 'Ditolak', 'cls' => 'bg-rose-50 text-rose-700 border-rose-200', 'dot' => 'bg-rose-500']
                                                    : ['label' => 'Disetujui', 'cls' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500'];
                                            } elseif (in_array($item->status, ['dicairkan', 'menunggu_bukti', 'selesai'], true)) {
                                                $stFinance = ['label' => 'Disetujui', 'cls' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'dot' => 'bg-emerald-500'];
                                            } elseif ($item->status === 'menunggu_finance') {
                                                $stFinance = ['label' => 'Menunggu', 'cls' => 'bg-blue-50 text-blue-700 border-blue-200', 'dot' => 'bg-blue-500 animate-pulse'];
                                            } elseif ($item->status === 'ditolak') {
                                                $stFinance = ['label' => 'Dibatalkan', 'cls' => 'bg-slate-100 text-slate-500 border-slate-200', 'dot' => 'bg-slate-400'];
                                            } else {
                                                $stFinance = ['label' => 'Menunggu', 'cls' => 'bg-slate-100 text-slate-500 border-slate-200', 'dot' => 'bg-slate-400'];
                                            }
                                        @endphp
                                        <div class="bg-slate-50/90 rounded-xl p-3.5 border border-slate-200/80 grid grid-cols-2 gap-3 shadow-2xs">
                                            <div class="min-w-0">
                                                <span class="text-[11px] uppercase tracking-wider font-bold text-slate-500 block">Status Atasan</span>
                                                <span class="mt-1 inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $stAtasan['cls'] }}">
                                                    <span class="w-1.5 h-1.5 rounded-full {{ $stAtasan['dot'] }}"></span>
                                                    <span>{{ $stAtasan['label'] }}</span>
                                                </span>
                                            </div>
                                            <div class="min-w-0 text-right">
                                                <span class="text-[11px] uppercase tracking-wider font-bold text-slate-500 block">Status Finance</span>
                                                <span class="mt-1 inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $stFinance['cls'] }}">
                                                    <span class="w-1.5 h-1.5 rounded-full {{ $stFinance['dot'] }}"></span>
                                                    <span>{{ $stFinance['label'] }}</span>
                                                </span>
                                            </div>
                                        </div>
                                        @else
                                        <div class="bg-slate-50/90 rounded-xl p-3.5 border border-slate-200/80 flex items-center justify-between gap-3 shadow-2xs">
                                            <div class="flex items-center gap-3 min-w-0">
                                                @if ($item->user?->avatar_url)
                                                    <img src="{{ $item->user->avatar_url }}" alt="" class="w-10 h-10 rounded-xl object-cover border border-slate-200 shadow-2xs shrink-0" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                                                @endif
                                                <div class="w-10 h-10 rounded-xl bg-teal-600/10 text-teal-700 font-bold text-sm flex items-center justify-center shrink-0 border border-teal-500/20" style="{{ $item->user?->avatar_url ? 'display:none;' : '' }}">
                                                    {{ $item->user?->initials ?? strtoupper(substr($item->user?->name ?? 'K', 0, 2)) }}
                                                </div>
                                                <div class="min-w-0">
                                                    <button type="button" @click="openModalWith({{ json_encode($modalData) }})" class="text-sm font-bold text-slate-800 hover:text-teal-700 truncate block text-left cursor-pointer">
                                                        {{ $item->user?->name ?? 'Karyawan MSN' }}
                                                    </button>
                                                    <span class="text-xs text-slate-500 block truncate mt-0.5">
                                                        {{ $item->user?->employee_code ?? '-' }} &bull; {{ $item->user?->division ?? 'Umum' }}
                                                    </span>
                                                </div>
                                            </div>

                                            <div class="text-right shrink-0">
                                                <span class="text-[11px] uppercase tracking-wider font-bold text-slate-500 block">Nilai</span>
                                                @if ($item->jenis === 'STOK')
                                                    <span class="text-sm font-extrabold text-amber-600">Stok Gudang</span>
                                                @elseif ($item->jenis === 'PERMINTAAN' || $item->jenis === 'BARANG')
                                                    <span class="text-sm font-extrabold text-cyan-700">Permintaan Barang</span>
                                                @else
                                                    <span class="text-sm sm:text-base font-extrabold text-slate-900 font-mono">
                                                        Rp {{ number_format((float) $item->total_nominal, 0, ',', '.') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                        @endif

                                        @if ($item->keperluan)
                                            <p class="text-xs sm:text-[13px] text-slate-700 line-clamp-2 mt-3 leading-relaxed" title="{{ $item->keperluan }}">
                                                <span class="font-bold text-slate-500">Keperluan:</span> {{ $item->keperluan }}
                                            </p>
                                        @endif
                                    </div>

                                    <!-- Bottom Actions -->
                                    <div class="pt-3 border-t border-slate-200/80 flex items-center justify-end gap-2 flex-wrap">
                                        @if ($isAdminActor || ($item->user_id === auth()->id() && in_array($item->status, ['draft', 'menunggu_atasan']) && ! $item->approvals()->where('action', 'approved')->exists()))
                                            <a href="{{ route('gomsn.pengajuan.edit', $item->id) }}" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-amber-500 hover:bg-amber-600 text-white shadow-2xs transition" title="Edit Pengajuan">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                                <span>Edit</span>
                                            </a>
                                        @endif
                                        @if ($isAdminActor)
                                            <form method="POST" action="{{ route('gomsn.pengajuan.destroy', $item->id) }}"
                                                  onsubmit="return confirm('Yakin ingin menghapus pengajuan {{ $item->nomor_pengajuan }}?');"
                                                  class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl text-xs sm:text-sm font-bold bg-rose-600 hover:bg-rose-700 text-white shadow-2xs transition cursor-pointer" title="Hapus Pengajuan">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    <span>Hapus</span>
                                                </button>
                                            </form>
                                        @endif

                                        <button type="button" 
                                                @click="openModalWith({{ json_encode($modalData) }})"
                                                style="background: var(--gomsn-active-bg) !important;"
                                                class="flex-1 sm:flex-initial hover:opacity-90 text-white font-bold text-xs sm:text-sm px-4 sm:px-5 py-2.5 sm:py-2.5 rounded-xl shadow-2xs transition inline-flex items-center justify-center gap-1.5 cursor-pointer">
                                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                            <span>Detail</span>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($pengajuanList->hasPages())
                <div class="p-4 border-t border-slate-200 bg-white">
                    {{ $pengajuanList->links() }}
                </div>
                @endif
            </div>
            @endif
        @endif

        <!-- ============================================== -->
        <!-- MODAL POPUP: DETAIL PENGAJUAN (SESUAI MOCKUP)  -->
        <!-- ============================================== -->
        <div x-show="showModal" 
             x-cloak 
             class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-2.5 sm:p-4 bg-slate-900/60 backdrop-blur-xs transition-opacity"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0">

            <div class="relative bg-white rounded-2xl max-w-4xl lg:max-w-5xl w-full shadow-2xl overflow-hidden border border-slate-200 transform transition-all my-auto sm:my-8 max-h-[94vh] sm:max-h-[90vh] flex flex-col"
                 @click.away="showModal = false">

                <!-- Header Modal Sesuai Tema -->
                <div class="gomsn-themed-banner px-4 py-3.5 sm:px-6 sm:py-4 text-white flex items-center justify-between shrink-0" style="background: var(--gomsn-header-bg) !important; color: #ffffff !important;">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white/15 flex items-center justify-center shrink-0 shadow-inner">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-bold text-base sm:text-lg tracking-wide text-white leading-tight truncate">Detail Pengajuan</h3>
                            <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                                <span class="text-xs sm:text-sm text-white/85 font-mono" x-text="activeItem?.nomor"></span>
                                <span class="text-white/40 text-xs">•</span>
                                <span class="text-xs sm:text-sm text-white/85" x-text="activeItem?.created_at"></span>
                            </div>
                        </div>
                    </div>
                    <button type="button" @click="showModal = false" class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 active:scale-95 text-white flex items-center justify-center transition cursor-pointer shrink-0 ml-2" aria-label="Tutup Modal">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Body Modal -->
                <div class="p-4 sm:p-6 space-y-5 flex-1 overflow-y-auto" x-show="activeItem">
                    <!-- Top Two Cards: Informasi Pengaju & Informasi Keuangan -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5">
                        <!-- Card 1: Informasi Pengaju -->
                        <div class="border border-slate-200/90 rounded-2xl p-4 sm:p-5 bg-slate-50/70 space-y-3.5 shadow-xs">
                            <div class="flex items-center justify-between border-b border-slate-200/80 pb-2.5">
                                <span class="text-xs sm:text-[13px] font-bold text-slate-500 uppercase tracking-wider">Informasi Pengaju</span>
                                <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-bold uppercase tracking-wide"
                                      :class="activeItem?.jenis === 'stok' ? 'bg-amber-100 text-amber-800 border border-amber-200' : (activeItem?.jenis === 'beli' ? 'bg-blue-100 text-blue-800 border border-blue-200' : (activeItem?.jenis === 'permintaan' ? 'bg-cyan-100 text-cyan-800 border border-cyan-200' : 'bg-emerald-100 text-emerald-800 border border-emerald-200'))"
                                      x-text="activeItem?.jenis"></span>
                            </div>
                            <div class="space-y-3.5 text-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-teal-50 border border-teal-200 text-teal-700 flex items-center justify-center shrink-0 font-bold">
                                        <svg class="w-4.5 h-4.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-xs block leading-snug">Nama Karyawan</span>
                                        <strong class="text-slate-900 font-bold text-sm" x-text="activeItem?.userName"></strong>
                                        <span class="text-xs text-slate-400 font-mono ml-1" x-text="activeItem?.userEmployeeCode ? '(' + activeItem.userEmployeeCode + ')' : ''"></span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center shrink-0">
                                        <svg class="w-4.5 h-4.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M6 6V5a3 3 0 013-3h2a3 3 0 013 3v1h2a2 2 0 012 2v3.57A22.952 22.952 0 0110 13a22.95 22.95 0 01-8-1.43V8a2 2 0 012-2h2zm2-1a1 1 0 011-1h2a1 1 0 011 1v1H8V5zm1 5a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1z" clip-rule="evenodd"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-xs block leading-snug">Divisi / Bagian</span>
                                        <strong class="text-slate-800 text-sm" x-text="activeItem?.userDivision || '-'"></strong>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-amber-50 border border-amber-200 text-amber-700 flex items-center justify-center shrink-0">
                                        <svg class="w-4.5 h-4.5" fill="currentColor" viewBox="0 0 20 20"><path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3zM6 8a2 2 0 11-4 0 2 2 0 014 0zM16 18v-3a5.972 5.972 0 00-.75-2.906A3.005 3.005 0 0119 15v3h-3zM4.75 12.094A5.973 5.973 0 004 15v3H1v-3a3 3 0 013.75-2.906z"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-xs block leading-snug">Atasan Langsung</span>
                                        <strong class="text-slate-900 text-sm" x-text="activeItem?.atasanName || '-'"></strong>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Card 2: Informasi Keuangan & Keperluan -->
                        <div class="border border-slate-200/90 rounded-2xl p-4 sm:p-5 bg-slate-50/70 space-y-3.5 shadow-xs">
                            <div class="flex items-center justify-between border-b border-slate-200/80 pb-2.5">
                                <span class="text-xs sm:text-[13px] font-bold text-slate-500 uppercase tracking-wider">Informasi Keuangan</span>
                                <span class="text-xs font-medium text-slate-500" x-text="activeItem?.created_at"></span>
                            </div>
                            <div class="space-y-3.5 text-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center shrink-0 font-bold">
                                        <svg class="w-4.5 h-4.5" fill="currentColor" viewBox="0 0 20 20"><path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/><path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9zM4 13a1 1 0 011-1h1a1 1 0 110 2H5a1 1 0 01-1-1zm5-1a1 1 0 100 2h1a1 1 0 100-2H9z" clip-rule="evenodd"/></svg>
                                    </div>
                                    <div>
                                        <span class="text-slate-500 text-xs block leading-snug">Total Estimasi</span>
                                        <strong class="text-slate-900 font-extrabold text-base sm:text-lg" x-text="activeItem?.totalFormatted"></strong>
                                    </div>
                                </div>
                                <div class="flex items-start gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center shrink-0 mt-0.5">
                                        <svg class="w-4.5 h-4.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10c0 3.866-3.582 7-8 7a8.841 8.841 0 01-4.083-.98L2 17l1.338-3.123C2.493 12.767 2 11.434 2 10c0-3.866 3.582-7 8-7s8 3.134 8 7zM7 9H5v2h2V9zm8 0h-2v2h2V9zm-4 0H9v2h2V9z" clip-rule="evenodd"/></svg>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <span class="text-slate-500 text-xs block leading-snug">Keterangan / Keperluan</span>
                                        <p class="text-slate-800 font-medium text-sm mt-0.5 leading-relaxed" x-text="activeItem?.keperluan || '-'"></p>

                                        <!-- Personel di bawah Keterangan / Keperluan -->
                                        <template x-if="activeItem?.personelList && activeItem.personelList.length">
                                            <div class="mt-2.5 pt-2.5 border-t border-slate-200/80">
                                                <span class="text-xs font-bold uppercase tracking-wider text-teal-700 block mb-1.5">
                                                    Personel:
                                                </span>
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <template x-for="person in activeItem.personelList" :key="person">
                                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs sm:text-[13px] font-bold bg-teal-50 text-teal-800 border border-teal-200">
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
                        <div class="px-4 py-3 sm:px-5 sm:py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2 font-bold text-sm text-slate-700">
                            <div class="flex items-center gap-2">
                                <svg class="w-4.5 h-4.5 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                </svg>
                                <span>Rincian Item Pengajuan</span>
                            </div>
                            <span class="text-xs font-normal text-slate-500 font-mono" x-show="activeItem?.details?.length">
                                (<span x-text="activeItem?.details?.length || 0"></span> item)
                            </span>
                        </div>

                        <!-- 1. Tampilan Desktop Table (hidden on mobile) -->
                        <div class="hidden sm:block overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 bg-white font-bold text-slate-700 text-xs sm:text-[13px]">
                                        <th class="py-3.5 px-4 w-12 text-center">#</th>
                                        <th class="py-3.5 px-4">Nama Barang / Keperluan</th>
                                        <th class="py-3.5 px-4 text-center">Jumlah</th>
                                        <th class="py-3.5 px-4 text-right">Harga Satuan</th>
                                        <th class="py-3.5 px-4 text-right">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    <template x-for="(detail, idx) in (activeItem?.details || [])" :key="idx">
                                        <tr class="hover:bg-slate-50/50">
                                            <td class="py-3.5 px-4 text-center text-slate-400 font-mono" x-text="idx + 1"></td>
                                            <td class="py-3.5 px-4 font-semibold text-slate-800" x-text="detail.name"></td>
                                            <td class="py-3.5 px-4 text-center font-bold text-slate-800">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-slate-100 font-mono text-xs sm:text-sm">
                                                    <span x-text="detail.qty"></span>
                                                    <span class="text-slate-500 font-normal ml-1" x-text="detail.satuan"></span>
                                                </span>
                                            </td>
                                            <td class="py-3.5 px-4 text-right text-slate-600 font-mono" x-text="detail.unitPrice"></td>
                                            <td class="py-3.5 px-4 text-right font-bold text-slate-900 font-mono" x-text="detail.subtotal"></td>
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
                                    <tr class="bg-emerald-50/80 border-t-2 border-emerald-300 text-slate-900 font-extrabold text-sm">
                                        <td colspan="4" class="py-3.5 px-4 text-center uppercase tracking-wider text-slate-800">TOTAL</td>
                                        <td class="py-3.5 px-4 text-right font-bold text-slate-900 text-base font-mono" x-text="activeItem?.totalFormatted"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <!-- 2. Tampilan Mobile Cards (visible on mobile only, rapi & leluasa) -->
                        <div class="block sm:hidden divide-y divide-slate-100 bg-white">
                            <template x-for="(detail, idx) in (activeItem?.details || [])" :key="idx">
                                <div class="p-4 space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-start gap-2 min-w-0">
                                            <span class="text-xs font-bold font-mono text-slate-400 bg-slate-100 rounded-md w-5 h-5 flex items-center justify-center shrink-0 mt-0.5" x-text="idx + 1"></span>
                                            <span class="font-bold text-slate-800 text-sm leading-snug break-words" x-text="detail.name"></span>
                                        </div>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-teal-50 text-teal-800 border border-teal-200 font-mono text-xs font-bold shrink-0">
                                            <span x-text="detail.qty"></span>
                                            <span class="text-teal-600 font-normal ml-1" x-text="detail.satuan"></span>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between text-xs pt-1.5 border-t border-slate-50 pl-7">
                                        <div class="text-xs text-slate-500">
                                            <span>Harga: </span>
                                            <span class="font-mono text-slate-700 font-semibold" x-text="detail.unitPrice"></span>
                                        </div>
                                        <div class="text-right">
                                            <span class="text-[11px] text-slate-400 mr-1">Subtotal:</span>
                                            <span class="font-bold text-slate-900 font-mono text-sm" x-text="detail.subtotal"></span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <template x-if="!activeItem?.details?.length">
                                <div class="py-6 text-center text-slate-400 text-sm">
                                    Tidak ada rincian item barang/dana.
                                </div>
                            </template>
                            <!-- Mobile Total Footer -->
                            <div class="p-4 bg-emerald-50/80 border-t-2 border-emerald-300 flex items-center justify-between">
                                <span class="text-sm uppercase tracking-wider font-extrabold text-slate-800">TOTAL ESTIMASI</span>
                                <span class="font-extrabold text-slate-900 text-base font-mono" x-text="activeItem?.totalFormatted"></span>
                            </div>
                        </div>
                    </div>

                    @if ($isFinance)
                    <!-- JIKA JENIS DANA / BELI: DROPDOWN METODE PENCAIRAN -->
                    <template x-if="activeItem?.status === 'menunggu_finance' && activeItem?.jenis !== 'stok'">
                        <div class="space-y-4 pt-2 border-t border-slate-100">
                            <div>
                                <label class="block text-sm font-bold text-slate-800 mb-1.5">
                                    Metode Pencairan: <span class="text-rose-500">*</span>
                                </label>
                                <select x-model="disburseMethod" class="w-full text-sm rounded-xl border border-slate-300 py-3 px-3.5 focus:ring-teal-700 focus:border-teal-700 bg-white font-medium text-slate-700 shadow-2xs" style="border: 1px solid #cbd5e1 !important;">
                                    <option value="">-- Pilih Metode --</option>
                                    <option value="Transfer">Transfer</option>
                                    <option value="Cash">Cash</option>
                                </select>
                            </div>

                            <!-- NOTIFIKASI KETIKA METODE PENCAIRAN BELUM DIPILIH -->
                            <template x-if="!disburseMethod">
                                <div class="p-4 bg-amber-50 border border-amber-200 rounded-2xl text-amber-900 text-sm flex items-center gap-3">
                                    <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span>Silakan pilih <strong>Metode Pencairan</strong> di atas terlebih dahulu untuk menampilkan formulir Terima atau Tolak.</span>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- AKSI FINANCE UNTUK JENIS STOK (LANGSUNG MUNCUL TERIMA ATAU TOLAK TANPA METODE PENCAIRAN) -->
                    <template x-if="activeItem?.status === 'menunggu_finance' && activeItem?.jenis === 'stok'">
                        <div class="space-y-3.5 pt-2 border-t border-slate-100">
                            <!-- FORM TERIMA / SERAHKAN STOK -->
                            <form :action="activeItem?.disburseUrl" method="POST" class="space-y-3.5">
                                @csrf
                                <input type="hidden" name="metode_pencairan" value="Penyerahan Stok Gudang">
                                <div class="p-4 bg-emerald-50/70 border border-emerald-200 rounded-2xl">
                                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Catatan Penyerahan Barang (Opsional):</label>
                                    <input type="text" name="notes" placeholder="Catatan penyerahan barang di gudang..." class="w-full text-sm rounded-xl border border-slate-300 py-2.5 px-3.5 bg-white" style="border: 1px solid #cbd5e1 !important;">
                                </div>

                                <!-- TOMBOL AKSI BERSEBELAHAN (TERIMA & TOLAK) -->
                                <div x-show="!showRejectReason" class="grid grid-cols-2 gap-2.5 sm:gap-3">
                                    <button type="submit" class="w-full bg-[#10B981] hover:bg-emerald-700 active:scale-95 text-white font-bold py-3 px-3 sm:px-4 rounded-xl text-xs sm:text-sm flex items-center justify-center gap-1.5 sm:gap-2 shadow-sm transition cursor-pointer">
                                        <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        <span class="truncate sm:whitespace-normal">✓ Terima &amp; Serahkan</span>
                                    </button>

                                    <button type="button" 
                                            @click="showRejectReason = true"
                                            class="w-full bg-[#EF4444] hover:bg-red-600 active:scale-95 text-white font-bold py-3 px-3 sm:px-4 rounded-xl text-xs sm:text-sm flex items-center justify-center gap-1.5 sm:gap-2 shadow-sm transition cursor-pointer">
                                        <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                        <span class="truncate sm:whitespace-normal">Tolak Pengajuan</span>
                                    </button>
                                </div>
                            </form>

                            <!-- TOMBOL TOLAK & FORM PENOLAKAN -->
                            <div>
                                <form x-show="showRejectReason" :action="activeItem?.rejectUrl" method="POST" class="p-4 bg-rose-50 border border-rose-200 rounded-2xl space-y-3">
                                    @csrf
                                    <input type="hidden" name="stage" value="finance">
                                    <input type="hidden" name="metode_pencairan" value="Penyerahan Stok Gudang">
                                    <label class="block text-sm font-bold text-rose-800">Alasan Penolakan Finance: <span class="text-rose-500">*</span></label>
                                    <textarea name="reason" x-model="rejectReason" required rows="2" 
                                              placeholder="Tuliskan alasan penolakan permohonan ini..."
                                              class="w-full text-sm rounded-xl border border-rose-300 p-3 focus:ring-rose-500 focus:border-rose-500 bg-white" style="border: 1px solid #fda4af !important;"></textarea>
                                    <div class="flex items-center gap-2.5">
                                        <button type="submit" class="bg-rose-700 hover:bg-rose-800 text-white text-sm font-bold px-4 py-2.5 rounded-xl shadow-2xs cursor-pointer">
                                            Konfirmasi Tolak Pengajuan
                                        </button>
                                        <button type="button" @click="showRejectReason = false" class="text-sm font-medium text-slate-600 hover:underline cursor-pointer px-2">
                                            Batal
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </template>

                    <!-- AKSI FINANCE UNTUK JENIS DANA / BELI (MUNCUL JIKA SUDAH PILIH METODE PENCAIRAN) -->
                    <template x-if="activeItem?.status === 'menunggu_finance' && activeItem?.jenis !== 'stok' && disburseMethod">
                        <div class="space-y-3.5 pt-2 border-t border-slate-100">
                            <!-- FORM TERIMA / CAIRKAN DANA -->
                            <form :action="activeItem?.disburseUrl" method="POST" enctype="multipart/form-data" class="space-y-3.5">
                                @csrf
                                <input type="hidden" name="metode_pencairan" :value="disburseMethod">

                                <!-- UPLOAD BUKTI TRANSFER (HANYA MUNCUL JIKA METODE TRANSFER, DAN BERSIFAT OPSIONAL) -->
                                <template x-if="disburseMethod === 'Transfer'">
                                    <div class="p-4 bg-teal-50/70 border border-teal-200 rounded-2xl">
                                        <label class="block text-sm font-bold text-slate-800 mb-1.5">
                                            Unggah Bukti Transfer <span class="text-slate-400 font-normal">(Opsional)</span>
                                        </label>
                                        <input type="file" name="bukti_transfer" accept="image/*,application/pdf"
                                               class="w-full text-sm file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs sm:file:text-sm file:font-semibold file:bg-teal-600 file:text-white hover:file:bg-teal-700 border border-slate-300 rounded-xl bg-white p-1.5">
                                        <p class="text-xs text-slate-500 mt-1.5">Format dokumen: JPG, PNG, atau PDF (Maks. 4MB). Tidak wajib diunggah.</p>
                                    </div>
                                </template>

                                <!-- TOMBOL AKSI BERSEBELAHAN (TERIMA & TOLAK) -->
                                <div x-show="!showRejectReason" class="grid grid-cols-2 gap-2.5 sm:gap-3">
                                    <button type="submit" 
                                            style="background: var(--gomsn-active-bg) !important;"
                                            class="w-full hover:opacity-90 active:scale-95 text-white font-bold py-3 px-3 sm:px-4 rounded-xl text-xs sm:text-sm flex items-center justify-center gap-1.5 sm:gap-2 shadow-sm transition cursor-pointer">
                                        <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        <span class="truncate sm:whitespace-normal" x-text="disburseMethod === 'Cash' ? 'Terima &amp; Cairkan Cash' : 'Terima &amp; Cairkan Dana Transfer'"></span>
                                    </button>

                                    <button type="button" 
                                            @click="showRejectReason = true"
                                            class="w-full bg-[#EF4444] hover:bg-red-600 active:scale-95 text-white font-bold py-3 px-3 sm:px-4 rounded-xl text-xs sm:text-sm flex items-center justify-center gap-1.5 sm:gap-2 shadow-sm transition cursor-pointer">
                                        <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                        <span class="truncate sm:whitespace-normal">Tolak Pengajuan</span>
                                    </button>
                                </div>
                            </form>

                            <!-- TOMBOL TOLAK & FORM PENOLAKAN -->
                            <div>
                                <form x-show="showRejectReason" :action="activeItem?.rejectUrl" method="POST" class="p-4 bg-rose-50 border border-rose-200 rounded-2xl space-y-3">
                                    @csrf
                                    <input type="hidden" name="stage" value="finance">
                                    <input type="hidden" name="metode_pencairan" :value="disburseMethod">
                                    <label class="block text-sm font-bold text-rose-800">Alasan Penolakan Finance: <span class="text-rose-500">*</span></label>
                                    <textarea name="reason" x-model="rejectReason" required rows="2" 
                                              placeholder="Tuliskan alasan penolakan permohonan ini..."
                                              class="w-full text-sm rounded-xl border border-rose-300 p-3 focus:ring-rose-500 focus:border-rose-500 bg-white" style="border: 1px solid #fda4af !important;"></textarea>
                                    <div class="flex items-center gap-2.5">
                                        <button type="submit" class="bg-rose-700 hover:bg-rose-800 text-white text-sm font-bold px-4 py-2.5 rounded-xl shadow-2xs cursor-pointer">
                                            Konfirmasi Tolak Pengajuan
                                        </button>
                                        <button type="button" @click="showRejectReason = false" class="text-sm font-medium text-slate-600 hover:underline cursor-pointer px-2">
                                            Batal
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </template>
                    @else
                    <!-- STATUS UNTUK PEMOHON (KARYAWAN / ATASAN MANDIRI) -->
                    <template x-if="activeItem?.status === 'menunggu_atasan'">
                        <div class="p-4 bg-amber-50 border border-amber-200 rounded-2xl text-amber-900 text-sm flex items-center gap-3">
                            <span class="text-xl">⏳</span>
                            <div>
                                <span class="font-bold block">Status: Menunggu Persetujuan Atasan</span>
                                <span class="text-amber-800">Permohonan ini sedang dalam antrean verifikasi oleh Atasan Langsung Anda.</span>
                            </div>
                        </div>
                    </template>

                    <template x-if="activeItem?.status === 'menunggu_finance'">
                        <div class="p-4 bg-blue-50 border border-blue-200 rounded-2xl text-blue-900 text-sm flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-lg shrink-0">
                                🏦
                            </div>
                            <div>
                                <span class="font-bold block">Status: Menunggu Finance</span>
                                <span class="text-blue-800">Permohonan telah disetujui atasan dan sedang menunggu verifikasi serta penyerahan/pencairan oleh Bagian Finance.</span>
                            </div>
                        </div>
                    </template>

                    <template x-if="activeItem?.status === 'menunggu_executive'">
                        <div class="p-4 bg-purple-50 border border-purple-200 rounded-2xl text-purple-900 text-sm flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center font-bold text-lg shrink-0">
                                👑
                            </div>
                            <div>
                                <span class="font-bold block">Status: Menunggu Otorisasi Direksi</span>
                                <span class="text-purple-800">Permohonan melebihi batas nominal operasional standar sehingga memerlukan otorisasi Direksi sebelum dicairkan.</span>
                            </div>
                        </div>
                    </template>
                    @endif

                    <!-- STATUS DISPLAY UNTUK YANG SUDAH DISETUJUI / DICAIRKAN -->
                    <template x-if="activeItem?.status === 'dicairkan' || activeItem?.status === 'selesai' || activeItem?.status === 'menunggu_bukti'">
                        <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-2xl text-emerald-900 text-sm space-y-2">
                            <div class="flex items-center gap-2.5 font-bold text-emerald-800">
                                <div class="w-8 h-8 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                                    <svg class="w-4.5 h-4.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                </div>
                                <span class="text-sm sm:text-base">Pengajuan ini telah Disetujui &amp; Diproses oleh Finance</span>
                            </div>
                            <template x-if="activeItem?.buktiTransferUrl">
                                <div class="pt-1 pl-10">
                                    <a :href="activeItem?.buktiTransferUrl" target="_blank" class="inline-flex items-center gap-1.5 text-sm text-teal-700 hover:text-teal-900 hover:underline font-semibold bg-white border border-emerald-200 px-3.5 py-2 rounded-lg shadow-2xs">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        <span>Lihat Bukti Transfer / Penyerahan</span>
                                    </a>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- ============================================== -->
                    <!-- UPLOAD BUKTI REALISASI / BELI & DANA (ROLE KARYAWAN) -->
                    <!-- ============================================== -->
                    <template x-if="(activeItem?.jenis === 'dana' || activeItem?.jenis === 'beli') && (activeItem?.status === 'dicairkan' || activeItem?.status === 'menunggu_bukti' || activeItem?.status === 'selesai') && !activeItem?.buktiRealisasiPath">
                        <div class="mt-4 border border-teal-300/80 bg-gradient-to-br from-teal-50/80 via-emerald-50/50 to-slate-50/70 rounded-2xl p-5 shadow-xs space-y-4">
                            <div class="flex items-center justify-between border-b border-teal-200/80 pb-3">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-[#155E63] text-white flex items-center justify-center font-bold text-sm shadow-xs shrink-0">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-base text-slate-800 leading-tight">Bukti Foto Struk / Nota Pembelian</h4>
                                        <p class="text-xs text-slate-500 mt-0.5">Pengajuan dana &amp; beli telah disetujui Finance. Anda dapat mengunggah foto bukti nota/struk belanja riil.</p>
                                    </div>
                                </div>
                            </div>

                            <template x-if="activeItem?.isOwner || {{ auth()->user()->hasRole(['super_admin', 'admin']) ? 'true' : 'false' }}">
                                <form :action="activeItem?.realizeUrl" method="POST" enctype="multipart/form-data" class="space-y-4">
                                    @csrf
                                    <input type="hidden" name="nominal_realisasi" :value="activeItem?.totalNominal">
                                    <div>
                                        <label class="block text-sm font-bold text-slate-700 mb-1.5">
                                            Foto Bukti Struk / Nota / Kwitansi
                                        </label>
                                        <input type="file" 
                                               name="bukti_realisasi" 
                                               accept="image/*,application/pdf"
                                               @change="
                                                   window.gomsnCompressImageInput && window.gomsnCompressImageInput($event.target);
                                                   const file = $event.target.files[0];
                                                   if (file) {
                                                       previewRealizationName = file.name;
                                                       if (file.type.startsWith('image/')) {
                                                           previewRealizationUrl = URL.createObjectURL(file);
                                                       } else {
                                                           previewRealizationUrl = null;
                                                       }
                                                   } else {
                                                       previewRealizationName = '';
                                                       previewRealizationUrl = null;
                                                   }
                                               "
                                               class="w-full text-sm file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs sm:file:text-sm file:font-bold file:bg-[#155E63] file:text-white hover:file:bg-[#114b4f] border border-slate-300 rounded-xl bg-white p-1.5 text-slate-600 shadow-2xs cursor-pointer">
                                        <p class="text-xs text-slate-500 mt-1">Format gambar JPG, PNG, atau file PDF (Maksimal 4MB)</p>
                                    </div>

                                    <!-- Image Preview Thumbnail (Jika user memilih foto) -->
                                    <div x-show="previewRealizationUrl" class="p-3 bg-white border border-teal-200 rounded-xl flex items-center gap-3">
                                        <img :src="previewRealizationUrl" alt="Preview Bukti" class="w-16 h-16 object-cover rounded-lg border border-slate-200 shrink-0">
                                        <div class="text-sm">
                                            <span class="font-bold text-slate-800 block">Preview Foto Terpilih:</span>
                                            <span class="text-slate-500 font-mono text-xs" x-text="previewRealizationName"></span>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-bold text-slate-700 mb-1.5">
                                            Catatan / Rincian Pengeluaran (Opsional)
                                        </label>
                                        <input type="text" 
                                               name="realisasi_notes" 
                                               placeholder="Contoh: Pembelian operasional di toko ABC, nota terlampir..." 
                                               class="w-full text-sm py-2.5 px-3.5 bg-white border border-slate-300 rounded-xl focus:ring-2 focus:ring-teal-500 focus:border-teal-500 text-slate-800 shadow-2xs">
                                    </div>

                                    <div class="pt-1">
                                        <button type="submit" 
                                                style="background: var(--gomsn-header-bg) !important;"
                                                class="w-full text-white font-bold py-3 px-4 rounded-xl text-sm flex items-center justify-center gap-2 shadow-md hover:opacity-95 transition cursor-pointer">
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                            </svg>
                                            <span>Simpan Bukti Foto Nota</span>
                                        </button>
                                    </div>
                                </form>
                            </template>

                            <template x-if="!activeItem?.isOwner && !{{ auth()->user()->hasRole(['super_admin', 'admin']) ? 'true' : 'false' }}">
                                <div class="p-3.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 text-sm flex items-center gap-2.5">
                                    <span>⏳</span>
                                    <span>Menunggu pemohon (<strong x-text="activeItem?.userName"></strong>) mengunggah foto bukti nota/struk realisasi pembelian.</span>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- JIKA SUDAH SELESAI / SUDAH ADA BUKTI FOTO REALISASI -->
                    <template x-if="(activeItem?.jenis === 'dana' || activeItem?.jenis === 'beli') && (activeItem?.buktiRealisasiPath || activeItem?.status === 'selesai')">
                        <div class="mt-4 border border-emerald-200 bg-emerald-50/70 rounded-2xl p-5 shadow-xs space-y-3.5">
                            <div class="flex items-center justify-between border-b border-emerald-200/80 pb-2.5">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold text-base shadow-xs shrink-0">
                                        ✓
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-base text-emerald-900 leading-tight">Bukti Foto Realisasi Pembelian Telah Diunggah</h4>
                                        <p class="text-xs text-emerald-700 mt-0.5" x-text="activeItem?.realisasiAt ? 'Diunggah pada: ' + activeItem.realisasiAt : 'Pengajuan telah selesai direalisasikan'"></p>
                                    </div>
                                </div>
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0">
                                    Realisasi Selesai
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm pt-1">
                                <div class="bg-white/90 border border-emerald-100 rounded-xl p-3.5 shadow-2xs">
                                    <span class="text-xs text-slate-500 block">Total Realisasi Pengeluaran Riil:</span>
                                    <span class="text-base font-bold text-emerald-800" x-text="activeItem?.nominalRealisasiFormatted || activeItem?.totalFormatted"></span>
                                </div>
                                <div class="bg-white/90 border border-emerald-100 rounded-xl p-3.5 shadow-2xs" x-show="activeItem?.selisihRealisasi !== null && activeItem?.selisihRealisasi !== undefined">
                                    <span class="text-xs text-slate-500 block">Status Selisih Anggaran:</span>
                                    <span class="text-sm font-bold"
                                          :class="activeItem?.selisihRealisasi > 0 ? 'text-teal-700' : (activeItem?.selisihRealisasi < 0 ? 'text-rose-700' : 'text-slate-700')"
                                          x-text="activeItem?.selisihRealisasi > 0 ? ('Sisa Dikembalikan: ' + activeItem?.selisihRealisasiFormatted) : (activeItem?.selisihRealisasi < 0 ? ('Kekurangan: ' + activeItem?.selisihRealisasiFormatted) : 'Sesuai Estimasi Awal (Pas)')">
                                    </span>
                                </div>
                            </div>

                            <template x-if="activeItem?.realisasiNotes">
                                <div class="bg-white/90 border border-emerald-100 rounded-xl p-3.5 text-sm shadow-2xs">
                                    <span class="text-xs text-slate-500 block font-semibold mb-0.5">Catatan Pembelian:</span>
                                    <p class="text-slate-700" x-text="activeItem?.realisasiNotes"></p>
                                </div>
                            </template>

                            <template x-if="activeItem?.buktiRealisasiPath">
                                <div class="mt-3 bg-white p-3.5 rounded-xl border border-emerald-200/90 shadow-2xs space-y-2.5">
                                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                                        <div class="flex items-center gap-2 text-sm font-bold text-slate-800">
                                            <svg class="w-4.5 h-4.5 text-emerald-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                            </svg>
                                            <span>Foto Bukti Realisasi / Kwitansi Pembelian</span>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <a :href="activeItem?.buktiRealisasiUrl" target="_blank" class="text-xs sm:text-sm text-teal-700 hover:text-teal-900 hover:underline font-bold inline-flex items-center gap-1">
                                                <span>Buka Ukuran Penuh</span>
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                            </a>
                                        </div>
                                    </div>

                                    <!-- Foto Visual Inline (Jika Gambar) -->
                                    <template x-if="!activeItem?.buktiRealisasiPath.toLowerCase().endsWith('.pdf')">
                                        <div class="relative group rounded-xl overflow-hidden border border-slate-200 bg-slate-50 flex items-center justify-center max-h-80">
                                            <img :src="activeItem?.buktiRealisasiUrl" 
                                                 alt="Bukti Foto Realisasi Pembelian" 
                                                 class="max-h-80 w-auto object-contain rounded-lg shadow-inner group-hover:scale-[1.02] transition duration-200">
                                            <a :href="activeItem?.buktiRealisasiUrl" target="_blank" class="absolute inset-0 bg-slate-900/35 opacity-0 group-hover:opacity-100 flex items-center justify-center transition text-white text-sm font-bold gap-1.5 backdrop-blur-2xs">
                                                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <span>Klik untuk Memperbesar Gambar</span>
                                            </a>
                                        </div>
                                    </template>

                                    <!-- Tautan Dokumen (Jika PDF) -->
                                    <template x-if="activeItem?.buktiRealisasiPath.toLowerCase().endsWith('.pdf')">
                                        <div class="p-4 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between">
                                            <div class="flex items-center gap-2.5">
                                                <span class="text-2xl">📄</span>
                                                <div>
                                                    <span class="text-sm font-bold text-slate-800 block">Dokumen Lampiran Bukti PDF</span>
                                                    <span class="text-xs text-slate-500 font-mono" x-text="activeItem?.buktiRealisasiPath.split('/').pop()"></span>
                                                </div>
                                            </div>
                                            <a :href="activeItem?.buktiRealisasiUrl" target="_blank" class="px-4 py-2 bg-[#155E63] text-white rounded-lg text-sm font-bold hover:bg-[#114b4f] transition shadow-2xs">
                                                Buka Dokumen PDF
                                            </a>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- STATUS DISPLAY UNTUK YANG DITOLAK -->
                    <template x-if="activeItem?.status === 'ditolak'">
                        <div class="p-4 bg-rose-50 border border-rose-200 rounded-2xl text-rose-900 text-sm flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center font-bold text-lg shrink-0">
                                ✕
                            </div>
                            <div>
                                <span class="font-bold block text-rose-900">Status: Ditolak</span>
                                <span class="text-rose-700">Pengajuan ini telah ditolak.</span>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Modal Footer: Aksi Admin & Tombol Tutup -->
                <div class="px-4 py-3.5 sm:px-6 sm:py-4 bg-slate-50 border-t border-slate-200/80 flex flex-wrap items-center justify-between gap-2 shrink-0">
                    @if ($isAdminActor)
                        <div class="flex flex-wrap items-center gap-2">
                            <a :href="activeItem?.editUrl"
                               class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs sm:text-sm shadow-xs transition inline-flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                <span>Edit &amp; Status</span>
                            </a>
                            <a :href="activeItem?.showUrl"
                               class="px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs sm:text-sm shadow-xs transition inline-flex items-center gap-1.5">
                                <span>Kelola Lengkap</span>
                            </a>
                            <form :action="activeItem?.deleteUrl" method="POST"
                                  onsubmit="return confirm('Yakin ingin menghapus pengajuan ini?');"
                                  class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs sm:text-sm shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    <span>Hapus</span>
                                </button>
                            </form>
                        </div>
                    @else
                        <div></div>
                    @endif

                    <button type="button" 
                            @click="showModal = false" 
                            class="w-full sm:w-auto px-6 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-sm shadow-xs transition cursor-pointer flex items-center justify-center gap-2">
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

        /* Kartu Karyawan Modern Style (CEO Monitoring View) */
        .emp-overtime-card {
            background: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 24px !important;
            padding: 12px 14px !important;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.04) !important;
            display: flex !important;
            align-items: center !important;
            position: relative !important;
            overflow: hidden !important;
            gap: 12px !important;
        }
        html.dark .emp-overtime-card {
            background: #131c2e !important;
            border-color: rgba(51, 65, 85, 0.85) !important;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.4) !important;
        }
        .emp-overtime-photo-panel {
            width: 108px !important;
            min-width: 108px !important;
            max-width: 108px !important;
            height: 165px !important;
            min-height: 165px !important;
            max-height: 165px !important;
            border-radius: 18px 18px 45px 18px !important;
            flex-shrink: 0 !important;
            position: relative !important;
            overflow: hidden !important;
            display: flex !important;
            align-items: flex-end !important;
            justify-content: center !important;
            background: linear-gradient(145deg, #029990 0%, #038078 45%, #015c57 100%) !important;
        }
        .emp-overtime-photo-img {
            width: 100% !important;
            height: 165px !important;
            max-height: 165px !important;
            object-fit: contain !important;
            object-position: center bottom !important;
            display: block !important;
            pointer-events: none !important;
            filter: drop-shadow(0 8px 14px rgba(0,0,0,0.32)) !important;
        }
        @media (max-width: 640px) {
            .emp-overtime-card {
                flex-direction: row !important;
                padding: 10px !important;
                gap: 10px !important;
                border-radius: 20px !important;
            }
            .emp-overtime-photo-panel {
                width: 100px !important;
                min-width: 100px !important;
                max-width: 100px !important;
                height: 155px !important;
                min-height: 155px !important;
                max-height: 155px !important;
                border-radius: 16px 16px 38px 16px !important;
            }
            .emp-overtime-photo-img {
                height: 155px !important;
                max-height: 155px !important;
            }
        }
        /* 4 Kolom di Layar Monitor Besar / TV / Komputer Laptop Besar (>= 1400px) */
        @media (min-width: 1400px) {
            .emp-overtime-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
            }
        }
    </style>
    @endpush

    @push('scripts')
    <script>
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
                    setTimeout(function () {
                        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        el.classList.add('highlight-approved-row');
                        setTimeout(function () {
                            el.classList.remove('highlight-approved-row');
                        }, 4000);
                        if (openId) {
                            const detailBtn = el.querySelector('button');
                            if (detailBtn) detailBtn.click();
                        }
                    }, 150);
                }
            }

            // Simpan scroll saat submit aksi approval atau disburse
            document.querySelectorAll('form').forEach(function (form) {
                if (form.action && (form.action.includes('approve') || form.action.includes('disburse') || form.action.includes('reject'))) {
                    form.addEventListener('submit', function () {
                        sessionStorage.setItem('last_approval_scroll_y', window.scrollY);
                    });
                }
            });
        });

        // Realtime SSE Listener for Finance Submissions
        window.addEventListener('live-pengajuan-finance', function(e) {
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
            } else if (!existingRow && data.status === 'menunggu_finance' && data.row_html) {
                const emptyState = document.getElementById('pengajuan-empty-state');
                if (emptyState) emptyState.classList.add('hidden');

                const desktopWrapper = document.getElementById('pengajuan-desktop-table-wrapper');
                if (desktopWrapper) desktopWrapper.classList.remove('hidden');

                const tbody = document.getElementById('pengajuan-table-tbody');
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
            } else if (!existingCard && data.status === 'menunggu_finance' && data.card_html) {
                const mobileWrapper = document.getElementById('pengajuan-mobile-wrapper');
                if (mobileWrapper) mobileWrapper.classList.remove('hidden');

                const mobileContainer = document.getElementById('pengajuan-mobile-container');
                if (mobileContainer) {
                    mobileContainer.insertAdjacentHTML('afterbegin', data.card_html);
                    const newCard = document.getElementById(cardId);
                    if (newCard) {
                        newCard.classList.add('highlight-approved-row');
                        setTimeout(() => newCard.classList.remove('highlight-approved-row'), 4000);
                    }
                }
            }

            // Update Total Count
            if (data.status === 'menunggu_finance' && !existingRow) {
                const totalCountEl = document.getElementById('pengajuan-total-count');
                if (totalCountEl) {
                    const currentTotal = parseInt(totalCountEl.innerText.trim(), 10) || 0;
                    totalCountEl.innerText = currentTotal + 1;
                }
                const headerTotalEl = document.getElementById('pengajuan-header-total');
                if (headerTotalEl) {
                    const currentHeaderTotal = parseInt(headerTotalEl.innerText.trim(), 10) || 0;
                    headerTotalEl.innerText = currentHeaderTotal + 1;
                }
            }

            // Toast Alert for new finance submission
            if (data.notification && data.status === 'menunggu_finance' && !existingRow) {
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
