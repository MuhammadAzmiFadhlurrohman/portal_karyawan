@extends('layouts.app')

@section('title', 'Open Tiket Gangguan Baru - GoMSN')

@section('content')
<div class="space-y-6 max-w-7xl mx-auto pb-12" x-data="openTicketForm({
    initialCategory: '{{ $initialCategory ?? 'backbone' }}',
    backbonePreview: '{{ $backbonePreview }}',
    broadbandPreview: '{{ $broadbandPreview }}',
    psbPreview: '{{ $psbPreview ?? 'PSB-' . date('Ymd') . '-XXX' }}',
    creatorName: '{{ addslashes(auth()->user()->name) }}',
    backboneStoreUrl: '{{ route('tickets.backbone.store') }}',
    broadbandStoreUrl: '{{ route('tickets.broadband.store') }}',
    imsSearchUrl: '{{ route('tickets.ims.search') }}'
})">

    <!-- Top Header Banner (Corporate Ocean Teal Gradient - Compact Sleek) -->
    <div class="gomsn-themed-banner rounded-2xl px-5 py-4 sm:px-6 sm:py-4.5 text-white shadow-lg relative overflow-hidden"
         style="background: var(--gomsn-header-bg) !important;">
        <div class="absolute -right-12 -top-12 w-48 h-48 rounded-full bg-[#18C4C4]/10 blur-2xl pointer-events-none"></div>

        <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-3.5">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-white/10 backdrop-blur-md border border-white/20 flex items-center justify-center text-[#5eead4] shadow-inner shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-base sm:text-lg font-heading font-extrabold tracking-tight text-white">
                            Open Tiket Gangguan Baru
                        </h1>
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-500/20 text-rose-300 border border-rose-500/40">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-pulse"></span>
                            STATUS: OPEN
                        </span>
                    </div>
                    <p class="text-[11px] sm:text-xs text-teal-100/75 mt-0.5 max-w-xl font-normal">
                        Input tiket gangguan Backbone FO atau Maintenance Pelanggan Broadband FTTH
                    </p>
                </div>
            </div>

            <div>
                <a href="{{ route('tickets.index') }}"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl font-semibold text-xs sm:text-sm text-white/90 bg-white/10 hover:bg-white/20 border border-white/20 hover:scale-[1.02] active:scale-[0.98] transition cursor-pointer shadow-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    <span>Kembali ke Daftar</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Error / Validation Alert -->
    @if($errors->any())
        <div class="p-4 sm:p-5 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs sm:text-sm space-y-1.5 shadow-xs">
            <div class="flex items-center gap-2 font-bold text-rose-900">
                <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <span>Mohon lengkapi formulir sesuai ketentuan berikut:</span>
            </div>
            <ul class="list-disc list-inside pl-4 space-y-0.5 text-xs">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Main Grid: Left Form (2 cols) & Right Sidebar Preview/Guide (1 col) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

        <!-- ================================================================= -->
        <!-- LEFT: FORMULIR TIKET GANGGUAN -->
        <!-- ================================================================= -->
        <div class="lg:col-span-2 bg-white rounded-3xl border border-slate-200/80 shadow-xs p-6 sm:p-8 space-y-6">

            <!-- Card Header -->
            <div class="flex items-center justify-between border-b border-slate-100 pb-5">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-teal-50 border border-teal-100 flex items-center justify-center text-[#0D9488]">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                    </div>
                    <div>
                        <h2 class="font-heading font-extrabold text-base sm:text-lg text-slate-800">
                            Formulir Tiket Gangguan
                        </h2>
                        <p class="text-xs text-slate-400">Pilih kategori tiket &amp; lengkapi rincian kendala</p>
                    </div>
                </div>

                <!-- Preview Number Badge -->
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-mono font-bold bg-teal-50 border border-teal-200 text-[#0D9488]">
                    <span x-text="category === 'backbone' ? backbonePreview : (category === 'psb' ? psbPreview : broadbandPreview)"></span>
                </div>
            </div>

            <!-- Form starts -->
            <form :action="category === 'backbone' ? backboneStoreUrl : broadbandStoreUrl"
                  method="POST"
                  enctype="multipart/form-data"
                  class="space-y-6">
                @csrf
                <input type="hidden" name="kategori_tiket" :value="category === 'psb' ? 'PSB' : 'BROADBAND'">

                <!-- 1. Kategori Tiket Gangguan (Selector Tiles) -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2.5">
                        Kategori Tiket Gangguan
                    </label>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <!-- Backbone FO Selector Card -->
                        <button type="button"
                                @click="selectCategory('backbone')"
                                :class="category === 'backbone' ? 'border-[#0D9488] bg-teal-50/50 shadow-xs ring-2 ring-teal-500/20' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/50'"
                                class="p-3.5 rounded-2xl border-2 transition text-left cursor-pointer flex items-center justify-between gap-2.5 group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div :class="category === 'backbone' ? 'bg-[#0D9488] text-white shadow-sm' : 'bg-slate-100 text-slate-500 group-hover:bg-teal-50 group-hover:text-[#0D9488]'"
                                     class="w-10 h-10 rounded-xl flex items-center justify-center transition shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="font-heading font-extrabold text-[13px] text-slate-800 truncate">Backbone FO</h3>
                                    <p class="text-[11px] text-slate-400 mt-0.5 truncate">Transmisi Optik Utama</p>
                                </div>
                            </div>
                            <!-- Radio indicator -->
                            <div :class="category === 'backbone' ? 'border-[#0D9488] bg-[#0D9488] text-white' : 'border-slate-300 bg-white text-transparent'"
                                 class="w-5 h-5 rounded-full border-2 flex items-center justify-center transition shrink-0">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </div>
                        </button>

                        <!-- Maintenance Broadband Selector Card -->
                        <button type="button"
                                @click="selectCategory('broadband')"
                                :class="category === 'broadband' ? 'border-[#0D9488] bg-teal-50/50 shadow-xs ring-2 ring-teal-500/20' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/50'"
                                class="p-3.5 rounded-2xl border-2 transition text-left cursor-pointer flex items-center justify-between gap-2.5 group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div :class="category === 'broadband' ? 'bg-[#0D9488] text-white shadow-sm' : 'bg-slate-100 text-slate-500 group-hover:bg-teal-50 group-hover:text-[#0D9488]'"
                                     class="w-10 h-10 rounded-xl flex items-center justify-center transition shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.393 9.929c5.857-5.858 15.355-5.858 21.213 0"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="font-heading font-extrabold text-[13px] text-slate-800 truncate">Maintenance Broadband</h3>
                                    <p class="text-[11px] text-slate-400 mt-0.5 truncate">User FTTH / Home</p>
                                </div>
                            </div>
                            <!-- Radio indicator -->
                            <div :class="category === 'broadband' ? 'border-[#0D9488] bg-[#0D9488] text-white' : 'border-slate-300 bg-white text-transparent'"
                                 class="w-5 h-5 rounded-full border-2 flex items-center justify-center transition shrink-0">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </div>
                        </button>

                        <!-- Pasang Baru (User Baru) Selector Card -->
                        <button type="button"
                                @click="selectCategory('psb')"
                                :class="category === 'psb' ? 'border-[#0D9488] bg-teal-50/50 shadow-xs ring-2 ring-teal-500/20' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/50'"
                                class="p-3.5 rounded-2xl border-2 transition text-left cursor-pointer flex items-center justify-between gap-2.5 group">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div :class="category === 'psb' ? 'bg-[#0D9488] text-white shadow-sm' : 'bg-slate-100 text-slate-500 group-hover:bg-teal-50 group-hover:text-[#0D9488]'"
                                     class="w-10 h-10 rounded-xl flex items-center justify-center transition shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="font-heading font-extrabold text-[13px] text-slate-800 truncate">Pasang Baru (PSB)</h3>
                                    <p class="text-[11px] text-slate-400 mt-0.5 truncate">Instalasi User Baru</p>
                                </div>
                            </div>
                            <!-- Radio indicator -->
                            <div :class="category === 'psb' ? 'border-[#0D9488] bg-[#0D9488] text-white' : 'border-slate-300 bg-white text-transparent'"
                                 class="w-5 h-5 rounded-full border-2 flex items-center justify-center transition shrink-0">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- SECTION: FIELDS FOR BACKBONE FO -->
                <!-- ========================================================= -->
                <div x-show="category === 'backbone'" class="space-y-4">
                    <!-- Status Link Impact -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Status Link Impact
                        </label>
                        <input type="text"
                               name="status_link_impact"
                               x-model="statusLinkImpact"
                               :required="category === 'backbone'"
                               placeholder="Contoh: Backbone : SW BBLU - SW Reog Down"
                               class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                        <p class="text-[11px] text-slate-400 mt-1 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="2"/><path stroke-width="2" d="M12 16v-4m0-4h.01"/></svg>
                            <span>Tuliskan nama link switch / perangkat dan status gangguan dengan jelas.</span>
                        </p>
                    </div>

                    <!-- Segment / Backbone -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Segment / Backbone
                        </label>
                        <select name="backbone_segment"
                                x-model="segment"
                                @change="onSegmentChange($event)"
                                :required="category === 'backbone'"
                                class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                            <option value="">-- Pilih Segment Backbone --</option>
                            @foreach($segments as $seg)
                                <option value="{{ $seg }}">{{ $seg }}</option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-teal-600 font-medium mt-1 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-amber-500 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"/></svg>
                            <span>Pilih jalur link untuk menghitung SLA otomatis.</span>
                        </p>
                    </div>

                    <!-- Wilayah & Tipe Penanganan (Optional / Pre-filled) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                Wilayah / Area Operasional
                            </label>
                            <input type="text"
                                   name="wilayah"
                                   x-model="wilayah"
                                   placeholder="Contoh: Bandung Selatan / Soreang"
                                   class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                Tipe Penanganan
                            </label>
                            <input type="text"
                                   name="tipe_penanganan"
                                   x-model="tipePenanganan"
                                   placeholder="Contoh: Splicing / Cut FO / Bending Core"
                                   class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                        </div>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- SECTION: FIELDS FOR MAINTENANCE BROADBAND -->
                <!-- ========================================================= -->
                <div x-show="category === 'broadband' || category === 'psb'" class="space-y-4" style="display: none;">
                    <!-- Hidden primary fields for backward compatibility -->
                    <input type="hidden" name="customer_id" :value="customers[0]?.cid || ''">
                    <input type="hidden" name="customer_name" :value="customers[0]?.name || ''">
                    <input type="hidden" name="customer_phone" :value="customers[0]?.phone || ''">
                    <input type="hidden" name="customer_odp" :value="customers[0]?.odp || ''">
                    <input type="hidden" name="customer_olt" :value="customers[0]?.olt || ''">
                    <input type="hidden" name="customer_address" :value="customers[0]?.address || ''">

                    <datalist id="available-odp-list">
                        @foreach($availableOdps ?? [] as $odpItem)
                            <option value="{{ $odpItem }}"></option>
                        @endforeach
                    </datalist>
                    <datalist id="available-olt-list">
                        @foreach($availableOlts ?? [] as $oltItem)
                            <option value="{{ $oltItem }}"></option>
                        @endforeach
                    </datalist>

                    <template x-for="(cust, idx) in customers" :key="idx">
                        <div class="p-4 rounded-2xl border border-slate-200/90 bg-slate-50/40 space-y-4 relative">
                            <!-- Card Header when > 1 customer or always clean -->
                            <div class="flex items-center justify-between border-b border-slate-200/70 pb-2.5">
                                <div class="flex items-center gap-2">
                                    <span class="w-6 h-6 rounded-lg bg-[#0D9488] text-white text-xs font-extrabold flex items-center justify-center" x-text="idx + 1"></span>
                                    <span class="text-xs font-extrabold text-slate-700 uppercase tracking-wider" x-text="'Pelanggan #' + (idx + 1)"></span>
                                    <span x-show="idx === 0 && customers.length > 1" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-teal-100 text-teal-800">Utama</span>
                                </div>
                                <button type="button"
                                        x-show="customers.length > 1"
                                        @click="removeCustomer(idx)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    <span>Hapus</span>
                                </button>
                            </div>

                            <!-- IMS Live Search Field -->
                            <div class="p-3.5 rounded-2xl bg-teal-50/60 border border-teal-200/80 space-y-2 relative">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <label class="text-xs font-extrabold text-[#0D9488] uppercase tracking-wider flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-[#0D9488]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                        <span>Pencarian Data Pelanggan IMS (Otomatis)</span>
                                    </label>
                                    <span class="text-[10px] text-teal-700 font-semibold bg-teal-100/80 px-2 py-0.5 rounded-full">Auto-fill No. Internet / WhatsApp / ODP</span>
                                </div>
                                <div class="relative">
                                    <input type="text"
                                           x-model="cust.imsQuery"
                                           @input.debounce.350ms="searchIms(idx)"
                                           placeholder="Ketik Nomor Internet (contoh: 1010222), Nama Pelanggan, atau No WhatsApp..."
                                           class="w-full text-xs sm:text-sm rounded-xl border border-teal-300 bg-white focus:border-[#0D9488] focus:ring-[#0D9488] px-3.5 py-2.5 text-slate-800 transition pr-10 shadow-xs">
                                    <div class="absolute right-3 top-3 text-slate-400" x-show="cust.isSearching">
                                        <svg class="animate-spin w-4 h-4 text-teal-600" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    </div>
                                </div>

                                <!-- Dropdown Search Results -->
                                <div x-show="cust.imsResults.length > 0"
                                     @click.outside="cust.imsResults = []"
                                     class="absolute left-0 right-0 top-full mt-1 bg-white rounded-2xl border border-slate-200 shadow-xl z-30 max-h-56 overflow-y-auto divide-y divide-slate-100">
                                    <template x-for="item in cust.imsResults" :key="item.nomor_internet || item.cid || item.id">
                                        <button type="button"
                                                @click="selectCustomer(idx, item)"
                                                class="w-full px-4 py-2.5 text-left hover:bg-teal-50/80 transition flex items-center justify-between group">
                                            <div>
                                                <div class="flex items-center gap-2">
                                                    <span class="font-bold text-xs sm:text-sm text-slate-800" x-text="item.name"></span>
                                                    <span class="font-mono text-[11px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 group-hover:bg-teal-100 group-hover:text-teal-800" x-text="'No. Internet: ' + (item.nomor_internet || item.cid)"></span>
                                                </div>
                                                <p class="text-[11px] text-slate-400 mt-0.5" x-text="(item.phone ? 'WA: ' + item.phone : '') + (item.odp ? ' • ODP: ' + item.odp : '') + (item.olt ? ' • OLT: ' + item.olt : '') + (item.address ? ' • ' + item.address : '')"></p>
                                            </div>
                                            <span class="text-xs font-bold text-teal-600 opacity-0 group-hover:opacity-100 transition">Pilih &rarr;</span>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <!-- Nomor Internet & Nama Pelanggan -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                        Nomor Internet
                                    </label>
                                    <input type="text"
                                           :name="'customers[' + idx + '][customer_id]'"
                                           x-model="cust.cid"
                                           placeholder="Contoh: 1010222 (Nomor Internet Pelanggan)"
                                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                        Nama Pelanggan
                                    </label>
                                    <input type="text"
                                           :name="'customers[' + idx + '][customer_name]'"
                                           x-model="cust.name"
                                           :required="category === 'broadband' || category === 'psb'"
                                           placeholder="Nama lengkap pelanggan"
                                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                                </div>
                            </div>

                            <!-- No WhatsApp & ODP -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                        No WhatsApp / Telepon
                                    </label>
                                    <input type="text"
                                           :name="'customers[' + idx + '][customer_phone]'"
                                           x-model="cust.phone"
                                           :required="category === 'broadband' || category === 'psb'"
                                           placeholder="08123456789"
                                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                        ODP / Lokasi FAT
                                    </label>
                                    <input type="text"
                                           :name="'customers[' + idx + '][customer_odp]'"
                                           x-model="cust.odp"
                                           list="available-odp-list"
                                           placeholder="Contoh: ODP-SRE-04/12"
                                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                                </div>
                            </div>

                            <!-- POP / OLT & Alamat Pelanggan -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                        POP / OLT / Hub
                                    </label>
                                    <input type="text"
                                           :name="'customers[' + idx + '][customer_olt]'"
                                           x-model="cust.olt"
                                           list="available-olt-list"
                                           placeholder="Contoh: OLT-ZTE-SOREANG-01"
                                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                                        Alamat Pelanggan
                                    </label>
                                    <input type="text"
                                           :name="'customers[' + idx + '][customer_address]'"
                                           x-model="cust.address"
                                           placeholder="Jalan, No Rumah, RT/RW, Kelurahan"
                                           class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Tombol Tambah Pelanggan -->
                    <div class="flex justify-end">
                        <button type="button"
                                @click="addCustomer()"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-extrabold text-[#0D9488] bg-teal-50 hover:bg-teal-100 border border-teal-300/80 shadow-2xs transition cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                            <span>Tambah Pelanggan</span>
                        </button>
                    </div>
                </div>

                <!-- ========================================================= -->
                <!-- COMMON FIELDS: SLA TARGET & TANGGAL JAM GANGGUAN -->
                <!-- ========================================================= -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 pt-1">
                    <!-- Target SLA (Jam) -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Target SLA (Jam)
                        </label>
                        <div class="relative flex items-center">
                            <input type="number"
                                   name="sla_target_hours"
                                   x-model="slaHours"
                                   required
                                   step="0.5"
                                   min="0.5"
                                   max="168"
                                   placeholder="Contoh: 4"
                                   class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 pr-16 text-slate-800 transition font-semibold">
                            <input type="hidden"
                                   name="sla_target_minutes"
                                   :value="Math.round((parseFloat(slaHours || 0)) * 60)">
                            <div class="absolute right-2.5 px-2.5 py-1 rounded-lg bg-teal-50 border border-teal-200 text-[#0D9488] font-bold text-xs">
                                Jam
                            </div>
                        </div>
                    </div>

                    <!-- Tanggal & Jam Gangguan (WIB) -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                            Tanggal &amp; Jam Gangguan (WIB)
                        </label>
                        <input type="datetime-local"
                               name="tanggal_open"
                               x-model="tanggalOpen"
                               required
                               class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition">
                    </div>
                </div>

                <!-- Deskripsi Gangguan & Informasi Awal -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Deskripsi Gangguan &amp; Informasi Awal
                    </label>
                    <textarea name="notes"
                              rows="3"
                              x-model="notes"
                              placeholder="Catatan tambahan kondisi gangguan lapangan atau informasi awal..."
                              class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-slate-50/50 focus:bg-white focus:border-teal-500 focus:ring-teal-500 px-3.5 py-2.5 text-slate-800 transition"></textarea>
                </div>

                <!-- Foto / Video / Dokumen PDF Bukti Gangguan / Masalah (Drag & Drop Zone) -->
                <div x-show="category !== 'psb'">
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span>Foto / Video / Dokumen PDF Bukti Gangguan</span>
                        </label>
                        <span class="text-[11px] text-slate-400 font-medium">Bisa pilih &gt; 1 file (Foto / Video / PDF) &bull; Maks 50MB/file</span>
                    </div>

                    <!-- Dropzone -->
                    <div @dragover.prevent="isDragging = true"
                         @dragleave.prevent="isDragging = false"
                         @drop.prevent="handleDrop($event)"
                         @click="$refs.photoInput.click()"
                         :class="isDragging ? 'border-teal-500 bg-teal-50/60 ring-2 ring-teal-500/20' : 'border-slate-300 bg-slate-50/40 hover:bg-slate-50 hover:border-slate-400'"
                         class="border-2 border-dashed rounded-2xl p-6 sm:p-8 text-center transition cursor-pointer group">
                        
                        <input type="file"
                               x-ref="photoInput"
                               name="photos[]"
                               multiple
                               accept=".pdf,application/pdf,image/jpeg,image/png,image/jpg,image/webp,image/*,video/mp4,video/quicktime,video/webm,video/x-msvideo,video/x-matroska,video/3gpp,video/*"
                               class="hidden"
                               @change="handleFileSelect($event)">

                        <div class="w-12 h-12 rounded-full bg-rose-50 text-rose-500 border border-rose-100 flex items-center justify-center mx-auto mb-3 group-hover:scale-110 transition shadow-xs">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                            </svg>
                        </div>
                        <h4 class="font-extrabold text-sm text-slate-700 group-hover:text-teal-700 transition">
                            Klik atau Tarik Foto, Video, atau Dokumen PDF ke Sini
                        </h4>
                        <p class="text-xs text-slate-400 mt-1 max-w-md mx-auto">
                            Format JPG, PNG, WEBP, MP4, MOV, WEBM, atau PDF (indikator LOS, layar NMS, kabel putus, video kondisi lapangan, atau dokumen laporan)
                        </p>
                    </div>

                    <!-- Selected Files Preview List -->
                    <template x-if="selectedFiles.length > 0">
                        <div class="mt-3 space-y-2">
                            <template x-for="(file, idx) in selectedFiles" :key="idx">
                                <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                                    <div class="flex items-center gap-2.5 truncate">
                                        <template x-if="file.isPdf">
                                            <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 font-bold text-[10px] shrink-0 uppercase tracking-wider">PDF</span>
                                        </template>
                                        <template x-if="file.isVideo">
                                            <span class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-700 font-bold text-[10px] shrink-0 uppercase tracking-wider">VIDEO</span>
                                        </template>
                                        <template x-if="!file.isPdf && !file.isVideo">
                                            <svg class="w-4 h-4 text-teal-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        </template>
                                        <span class="font-semibold text-slate-700 truncate" x-text="file.name"></span>
                                        <span class="text-[11px] text-slate-400 shrink-0" x-text="'(' + (file.size / 1024 / 1024).toFixed(2) + ' MB)'"></span>
                                    </div>
                                    <button type="button" @click="removeFile(idx)" class="text-rose-500 hover:text-rose-700 font-bold px-2 py-0.5 text-sm">&times;</button>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <!-- ========================================================= -->
                <!-- SECTION: PENUGASAN TEKNISI LAPANGAN -->
                <!-- ========================================================= -->
                <div class="space-y-4 pt-4 border-t border-slate-100">
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-[#0D9488]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            <span>Pilihan Penugasan Teknisi Lapangan</span>
                        </label>
                        <span class="text-[11px] text-slate-400 font-medium">Tentukan siapa yang memilih teknisi</span>
                    </div>

                    <!-- Radio Card Selector: Atasan vs NOC -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <!-- Opsi 1: Oleh Atasan Teknik -->
                        <button type="button"
                                @click="dispatchMode = 'atasan'"
                                :class="dispatchMode === 'atasan' ? 'border-[#0D9488] bg-teal-50/50 shadow-xs ring-2 ring-teal-500/20' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/50'"
                                class="p-4 rounded-2xl border-2 transition text-left cursor-pointer flex items-center justify-between group">
                            <div class="flex items-center gap-3">
                                <div :class="dispatchMode === 'atasan' ? 'bg-[#0D9488] text-white shadow-sm' : 'bg-slate-100 text-slate-500 group-hover:bg-teal-50 group-hover:text-[#0D9488]'"
                                     class="w-11 h-11 rounded-xl flex items-center justify-center transition">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="font-heading font-extrabold text-sm text-slate-800">Oleh Atasan Teknik</h4>
                                    <p class="text-xs text-slate-400 mt-0.5">Didelegasikan ke Atasan Teknik</p>
                                </div>
                            </div>
                            <!-- Radio indicator -->
                            <div :class="dispatchMode === 'atasan' ? 'border-[#0D9488] bg-[#0D9488] text-white' : 'border-slate-300 bg-white text-transparent'"
                                 class="w-6 h-6 rounded-full border-2 flex items-center justify-center transition shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </div>
                        </button>

                        <!-- Opsi 2: Oleh NOC (Pembuat Tiket Sendiri) -->
                        <button type="button"
                                @click="dispatchMode = 'noc'"
                                :class="dispatchMode === 'noc' ? 'border-[#0D9488] bg-teal-50/50 shadow-xs ring-2 ring-teal-500/20' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/50'"
                                class="p-4 rounded-2xl border-2 transition text-left cursor-pointer flex items-center justify-between group">
                            <div class="flex items-center gap-3">
                                <div :class="dispatchMode === 'noc' ? 'bg-[#0D9488] text-white shadow-sm' : 'bg-slate-100 text-slate-500 group-hover:bg-teal-50 group-hover:text-[#0D9488]'"
                                     class="w-11 h-11 rounded-xl flex items-center justify-center transition">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="font-heading font-extrabold text-sm text-slate-800">Oleh NOC (Pilih Langsung)</h4>
                                    <p class="text-xs text-slate-400 mt-0.5">Pembuat tiket menentukan teknisi</p>
                                </div>
                            </div>
                            <!-- Radio indicator -->
                            <div :class="dispatchMode === 'noc' ? 'border-[#0D9488] bg-[#0D9488] text-white' : 'border-slate-300 bg-white text-transparent'"
                                 class="w-6 h-6 rounded-full border-2 flex items-center justify-center transition shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </div>
                        </button>
                    </div>

                    <!-- Hidden input for dispatch_mode -->
                    <input type="hidden" name="dispatch_mode" :value="dispatchMode">

                    <!-- Info Box saat Mode Atasan -->
                    <div x-show="dispatchMode === 'atasan'" class="p-4 rounded-2xl bg-slate-50 border border-slate-200 text-slate-600 text-xs flex items-center gap-3">
                        <div class="w-8 h-8 rounded-xl bg-teal-50 text-[#0D9488] flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <p class="leading-relaxed">
                            Tiket akan berstatus <strong class="text-slate-800">OPEN</strong> dan notifikasi penugasan akan dikirimkan kepada <strong>Atasan Teknik</strong> untuk menentukan tim teknisi yang berangkat ke lokasi.
                        </p>
                    </div>

                    <!-- Form Pemilihan Teknisi (Muncul jika dispatchMode === 'noc') -->
                    <div x-show="dispatchMode === 'noc'"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 -translate-y-2"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         class="p-4 sm:p-5 rounded-2xl bg-gradient-to-b from-teal-50/60 to-slate-50/50 border border-teal-200/90 space-y-4 shadow-xs"
                         style="display: none;">
                        
                        <!-- Header Formasi -->
                        <div class="flex items-center justify-between border-b border-teal-100/90 pb-3">
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-2.5 w-2.5 relative">
                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-teal-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-teal-600"></span>
                                </span>
                                <div>
                                    <h4 class="font-heading font-extrabold text-xs sm:text-sm text-teal-950 leading-tight">
                                        Formasi Tim Teknisi Lapangan
                                    </h4>
                                    <p class="text-[11px] text-teal-700/80 mt-0.5">
                                        Tentukan teknisi utama dan anggota pendukung untuk penanganan gangguan
                                    </p>
                                </div>
                            </div>
                            <span class="text-[11px] text-teal-800 font-bold bg-white border border-teal-200/90 px-3 py-1 rounded-full shadow-2xs shrink-0">
                                1 PIC + Crew
                            </span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4.5 items-stretch">
                            <!-- 1. Leader PIC Utama (Wajib) -->
                            <div class="flex flex-col justify-between space-y-3 bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs">
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between">
                                        <label class="block text-xs font-bold text-slate-800">
                                            Leader Teknisi (PIC Utama) <span class="text-rose-500">*</span>
                                        </label>
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-teal-700 bg-teal-50 border border-teal-200/70 px-2 py-0.5 rounded-md">
                                            Wajib
                                        </span>
                                    </div>
                                    <div class="relative">
                                        <select name="lead_id"
                                                x-model="leadId"
                                                @change="onLeadChange($event)"
                                                :required="dispatchMode === 'noc'"
                                                class="w-full text-xs sm:text-sm rounded-xl border border-slate-300 bg-white focus:border-teal-500 focus:ring-teal-500 px-3 py-2.5 text-slate-800 transition font-medium shadow-2xs">
                                            <option value="">-- Pilih Leader Teknisi --</option>
                                            @foreach($technicians as $tech)
                                                <option value="{{ $tech->id }}">{{ $tech->name }} ({{ $tech->position ?? 'Teknisi Lapangan' }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <p class="text-[11px] text-slate-500 leading-snug">
                                        Penanggung jawab utama di lapangan yang memimpin perbaikan dan submit closing tiket.
                                    </p>
                                </div>

                                <!-- PIC Status / Preview Card (Fills vertical height) -->
                                <div class="pt-2">
                                    <template x-if="selectedLead">
                                        <div class="p-3.5 rounded-xl bg-gradient-to-br from-teal-50/70 via-emerald-50/40 to-teal-50/30 border border-teal-200/80 flex items-start gap-3 transition">
                                            <div class="w-10 h-10 rounded-xl bg-teal-600 text-white font-extrabold flex items-center justify-center shrink-0 shadow-xs text-xs tracking-wider"
                                                 x-text="getInitials(selectedLead.name)">
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <h5 class="font-bold text-slate-900 text-xs sm:text-sm truncate" x-text="selectedLead.name"></h5>
                                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-100/80 px-2 py-0.5 rounded-full">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                        PIC Terpilih
                                                    </span>
                                                </div>
                                                <p class="text-[11px] text-slate-500 mt-0.5" x-text="selectedLead.position || 'Teknisi Lapangan'"></p>
                                            </div>
                                        </div>
                                    </template>
                                    <template x-if="!selectedLead">
                                        <div class="p-3.5 rounded-xl border border-dashed border-slate-300 bg-slate-50/60 text-center space-y-1">
                                            <div class="w-8 h-8 rounded-full bg-slate-200/70 text-slate-500 flex items-center justify-center mx-auto text-xs">
                                                👤
                                            </div>
                                            <p class="text-xs font-semibold text-slate-600">Belum Ada Leader Terpilih</p>
                                            <p class="text-[11px] text-slate-400">Pilih teknisi di dropdown atas sebagai penanggung jawab utama.</p>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- 2. Anggota Tim Pendukung (Crew) -->
                            <div class="flex flex-col justify-between space-y-3 bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs">
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between">
                                        <label class="block text-xs font-bold text-slate-800">
                                            Anggota Pendukung (Crew Lapangan) <span class="text-slate-400 font-normal">(Opsional)</span>
                                        </label>
                                        <span class="text-[10px] font-bold text-teal-800 bg-teal-100/80 px-2.5 py-0.5 rounded-full border border-teal-200/60"
                                              x-text="memberIds.length + ' Crew Terpilih'"></span>
                                    </div>

                                    <!-- Unified Integrated Picker Card -->
                                    <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-2xs">
                                        <!-- Integrated Search Header -->
                                        <div class="relative bg-slate-50/80 border-b border-slate-200/80 px-2.5 py-1.5 flex items-center gap-2">
                                            <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                            </svg>
                                            <input type="text"
                                                   x-model="searchMember"
                                                   placeholder="Cari nama teknisi pendukung..."
                                                   class="w-full text-xs bg-transparent border-0 focus:ring-0 p-0 text-slate-700 placeholder-slate-400">
                                            <button type="button" 
                                                    x-show="searchMember" 
                                                    @click="searchMember = ''" 
                                                    class="text-slate-400 hover:text-slate-600 text-xs px-1 font-bold cursor-pointer">&times;</button>
                                        </div>

                                        <!-- Scrollable Checklist -->
                                        <div class="max-h-36 overflow-y-auto p-1 divide-y divide-slate-100">
                                            <template x-for="tech in filteredMembers" :key="'tech_mem_'+tech.id">
                                                <div @click="toggleMember(tech.id)"
                                                     class="flex items-center justify-between px-2.5 py-1.5 rounded-lg cursor-pointer transition select-none text-xs"
                                                     :class="isMember(tech.id) ? 'bg-teal-50/80 font-semibold text-teal-900' : 'hover:bg-slate-50 text-slate-700'">
                                                    <div class="flex items-center gap-2.5 truncate">
                                                        <div class="w-4 h-4 rounded-md border flex items-center justify-center shrink-0 transition"
                                                             :class="isMember(tech.id) ? 'bg-teal-600 border-teal-600 text-white' : 'border-slate-300 bg-white'">
                                                            <svg x-show="isMember(tech.id)" class="w-2.5 h-2.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                        </div>
                                                        <span class="truncate" x-text="tech.name"></span>
                                                    </div>
                                                    <span class="text-[10px] text-slate-400 shrink-0 ml-2" x-text="tech.position || 'Teknisi'"></span>
                                                </div>
                                            </template>
                                            <div x-show="filteredMembers.length === 0" class="py-3 text-center text-slate-400 text-xs italic">
                                                Tidak ada teknisi lain yang tersedia.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Hidden inputs for form submit -->
                                <template x-for="mid in memberIds" :key="'input_mid_'+mid">
                                    <input type="hidden" name="member_ids[]" :value="mid">
                                </template>

                                <!-- Selected Crew Chips Tray (Bottom) -->
                                <div class="pt-1">
                                    <div x-show="memberIds.length > 0" class="p-2 bg-slate-50/80 rounded-xl border border-slate-200/80 flex flex-wrap gap-1.5 items-center max-h-24 overflow-y-auto">
                                        <template x-for="mid in memberIds" :key="'chip_'+mid">
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-white text-teal-900 border border-teal-200 shadow-2xs">
                                                <span class="w-1.5 h-1.5 rounded-full bg-teal-500"></span>
                                                <span x-text="getTechName(mid)"></span>
                                                <button type="button" 
                                                        @click="removeMember(mid)" 
                                                        class="text-slate-400 hover:text-rose-600 font-bold ml-0.5 text-xs transition cursor-pointer">&times;</button>
                                            </span>
                                        </template>
                                    </div>
                                    <div x-show="memberIds.length === 0" class="text-[11px] text-slate-400 italic text-center py-1">
                                        Belum ada crew pendukung yang dipilih.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Action Buttons -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                    <a href="{{ route('tickets.index') }}"
                       class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl font-semibold text-xs sm:text-sm text-slate-600 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span>Batal</span>
                    </a>

                    <button type="submit"
                            class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl font-bold text-xs sm:text-sm text-white shadow-lg shadow-teal-950/20 hover:scale-[1.02] active:scale-[0.98] transition cursor-pointer"
                            style="background: var(--gomsn-active-bg) !important;">
                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                        <span>Simpan &amp; Open Tiket</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- ================================================================= -->
        <!-- RIGHT: SIDEBAR WIDGETS (PREVIEW TIKET + PANDUAN OPEN TIKET) -->
        <!-- ================================================================= -->
        <div class="space-y-6">

            <!-- WIDGET 1: LIVE PREVIEW TIKET CARD (Seamless Cinema Ticket Style) -->
            <style>
                .preview-ticket-wrap {
                    position: relative;
                    filter: drop-shadow(0 12px 24px rgba(2, 40, 54, 0.34)) drop-shadow(0 3px 6px rgba(2, 40, 54, 0.22));
                }
                html.dark .preview-ticket-wrap {
                    filter: drop-shadow(0 14px 28px rgba(0, 0, 0, 0.58)) drop-shadow(0 4px 10px rgba(0, 0, 0, 0.36));
                }
                .preview-ticket-shell {
                    position: relative;
                    -webkit-mask-image:
                        radial-gradient(circle 11px at 0% calc(100% - 88px), transparent 10.5px, #000 11px),
                        radial-gradient(circle 11px at 100% calc(100% - 88px), transparent 10.5px, #000 11px);
                    -webkit-mask-composite: source-in;
                    mask-image:
                        radial-gradient(circle 11px at 0% calc(100% - 88px), transparent 10.5px, #000 11px),
                        radial-gradient(circle 11px at 100% calc(100% - 88px), transparent 10.5px, #000 11px);
                    mask-composite: intersect;
                }
                .preview-ticket-surface {
                    position: relative;
                    border: 1px solid rgba(94, 234, 212, 0.24);
                    border-bottom: 0;
                    border-radius: 14px 14px 0 0;
                    box-shadow: inset 0 1px 0 rgba(94, 234, 212, 0.35);
                    overflow: hidden;
                    -webkit-mask-image: radial-gradient(circle 4.5px at 6px 100%, transparent 4px, #000 4.5px);
                    -webkit-mask-size: 12px 100%;
                    -webkit-mask-repeat: repeat-x;
                    mask-image: radial-gradient(circle 4.5px at 6px 100%, transparent 4px, #000 4.5px);
                    mask-size: 12px 100%;
                    mask-repeat: repeat-x;
                }
                .preview-ticket-surface::before {
                    content: "";
                    position: absolute;
                    inset: 0;
                    background-image:
                        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140' viewBox='0 0 140 140'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix type='saturate' values='0'/%3E%3C/filter%3E%3Crect width='140' height='140' filter='url(%23n)' opacity='0.11'/%3E%3C/svg%3E"),
                        url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='70' viewBox='0 0 140 70'%3E%3Cpath d='M0 35 Q 35 6, 70 35 T 140 35' fill='none' stroke='%235eead4' stroke-opacity='0.085' stroke-width='1'/%3E%3Cpath d='M0 47 Q 35 18, 70 47 T 140 47' fill='none' stroke='%235eead4' stroke-opacity='0.055' stroke-width='0.9'/%3E%3C/svg%3E"),
                        repeating-linear-gradient(-45deg, rgba(255, 255, 255, 0.022) 0px, rgba(255, 255, 255, 0.022) 1px, transparent 1px, transparent 9px);
                    background-size: 140px 140px, 140px 70px, 13px 13px;
                    pointer-events: none;
                    z-index: 1;
                }
                .preview-ticket-stub-area {
                    position: relative;
                    height: 88px;
                    padding: 14px 24px 26px 28px;
                    background: linear-gradient(180deg, rgba(2, 24, 34, 0.22) 0%, rgba(2, 24, 34, 0.34) 100%);
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 12px;
                    z-index: 2;
                }
            </style>

            <div class="preview-ticket-wrap text-white select-none">
                <div class="preview-ticket-shell">
                    <div class="preview-ticket-surface" style="background: var(--gomsn-header-bg) !important;">
                        <!-- Continuous Left Accent Stripe -->
                        <div class="absolute top-0 bottom-0 left-0 w-1.5 bg-[#18C4C4] z-10"></div>

                        <!-- Ambient Glow -->
                        <div class="absolute -right-10 -bottom-10 w-40 h-40 rounded-full bg-[#18C4C4]/20 blur-2xl pointer-events-none"></div>

                        <!-- Top Main Ticket Body -->
                        <div class="relative z-10 p-6 pb-5 pl-7 space-y-4">
                            <!-- Top Bar: Title & Status -->
                            <div class="flex items-center justify-between border-b border-white/10 pb-3.5">
                                <div class="flex items-center gap-2">
                                    <svg class="w-4 h-4 text-[#5eead4]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                                    </svg>
                                    <span class="text-xs font-bold uppercase tracking-widest text-slate-300">Preview Tiket</span>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-500/20 text-rose-300 border border-rose-500/40">
                                    STATUS: OPEN
                                </span>
                            </div>

                            <!-- Kategori Row -->
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-slate-300 font-medium">Kategori:</span>
                                <span class="px-2.5 py-0.5 rounded-md font-extrabold text-[11px] tracking-wider uppercase bg-[#18C4C4] text-slate-900"
                                      x-text="category === 'backbone' ? 'BACKBONE' : (category === 'psb' ? 'PASANG BARU' : 'BROADBAND')">
                                </span>
                            </div>

                            <!-- Center Inset Box: Auto Ticket Number -->
                            <div class="rounded-2xl p-4 text-center border border-white/10 shadow-inner"
                                 style="background: rgba(2, 40, 54, 0.7);">
                                <p class="text-[10px] uppercase font-bold tracking-widest text-slate-400 mb-1">
                                    Nomor Tiket Otomatis:
                                </p>
                                <p class="font-mono text-xl sm:text-2xl font-black text-[#5eead4] tracking-wider"
                                   x-text="category === 'backbone' ? backbonePreview : (category === 'psb' ? psbPreview : broadbandPreview)">
                                </p>
                            </div>

                            <!-- Detail Rows -->
                            <div class="space-y-2.5 pt-1 text-xs">
                                <div class="flex items-center justify-between border-b border-white/5 pb-2">
                                    <span class="text-slate-400 font-medium">PIC Pembuat:</span>
                                    <span class="font-bold text-white" x-text="creatorName"></span>
                                </div>
                                <div class="flex items-center justify-between border-b border-white/5 pb-2">
                                    <span class="text-slate-400 font-medium">Penugasan Teknisi:</span>
                                    <span class="font-semibold text-white truncate max-w-[160px] text-right text-[11px]"
                                          x-text="dispatchMode === 'noc' ? (selectedLead ? selectedLead.name + (memberIds.length ? ' (+' + memberIds.length + ' Crew)' : '') : 'Pilih PIC...') : 'Oleh Atasan Teknik'">
                                    </span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-slate-400 font-medium">Segment / Target:</span>
                                    <span class="font-semibold text-[#5eead4] truncate max-w-[160px] text-right"
                                          x-text="category === 'backbone' ? (segment || '-') : broadbandTargetPreview">
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Perforated Horizontal Tear-Line (Aligned Exactly With Side Notches) -->
                        <div class="relative z-10 flex items-center px-4" style="height: 0;">
                            <div class="w-full" style="height: 2px; background: repeating-linear-gradient(to right, rgba(94, 234, 212, 0.55) 0px, rgba(94, 234, 212, 0.55) 5px, transparent 5px, transparent 10px);"></div>
                        </div>

                        <!-- Bottom Ticket Stub (Fixed 88px Height, Generous Bottom Clearance) -->
                        <div class="preview-ticket-stub-area">
                            <div>
                                <span class="text-[9.5px] uppercase font-bold tracking-wider text-teal-200/75 block">Target SLA</span>
                                <span class="inline-flex items-center mt-1 px-2.5 py-0.5 rounded-md bg-teal-400/20 border border-teal-400/30 text-[#5eead4] font-bold text-xs"
                                      x-text="(slaHours || 0) + ' Jam'">
                                </span>
                            </div>
                            <div class="flex flex-col items-end gap-1 opacity-85" aria-hidden="true">
                                <svg width="88" height="20" viewBox="0 0 88 22" fill="none" style="width: 88px; height: 20px;">
                                    <rect x="0" y="0" width="2.5" height="22" fill="#99f6e4"/>
                                    <rect x="4.5" y="0" width="1.2" height="22" fill="#99f6e4"/>
                                    <rect x="8" y="0" width="3.5" height="22" fill="#99f6e4"/>
                                    <rect x="13.5" y="2" width="1.2" height="18" fill="#99f6e4"/>
                                    <rect x="17" y="0" width="2.2" height="22" fill="#99f6e4"/>
                                    <rect x="21.5" y="0" width="1.2" height="22" fill="#99f6e4"/>
                                    <rect x="25" y="0" width="4" height="22" fill="#99f6e4"/>
                                    <rect x="31" y="2" width="1.2" height="18" fill="#99f6e4"/>
                                    <rect x="34.5" y="0" width="2.5" height="22" fill="#99f6e4"/>
                                    <rect x="39" y="0" width="3" height="22" fill="#99f6e4"/>
                                    <rect x="44" y="0" width="1.2" height="22" fill="#99f6e4"/>
                                    <rect x="47.5" y="1" width="2.5" height="20" fill="#99f6e4"/>
                                    <rect x="52" y="0" width="1.2" height="22" fill="#99f6e4"/>
                                    <rect x="55.5" y="0" width="3.5" height="22" fill="#99f6e4"/>
                                    <rect x="61" y="0" width="1.2" height="22" fill="#99f6e4"/>
                                    <rect x="64.5" y="0" width="2" height="22" fill="#99f6e4"/>
                                    <rect x="68.5" y="0" width="3.5" height="22" fill="#99f6e4"/>
                                    <rect x="74" y="0" width="1.2" height="22" fill="#99f6e4"/>
                                    <rect x="77.5" y="0" width="2.5" height="22" fill="#99f6e4"/>
                                    <rect x="82" y="0" width="1.2" height="22" fill="#99f6e4"/>
                                    <rect x="85" y="0" width="3" height="22" fill="#99f6e4"/>
                                </svg>
                                <span class="text-[8.5px] font-mono tracking-widest uppercase text-teal-200/80">LIVE PREVIEW</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- WIDGET 2: PANDUAN OPEN TIKET -->
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs p-6 space-y-4">
                <div class="flex items-center gap-2.5 border-b border-slate-100 pb-3.5">
                    <div class="w-8 h-8 rounded-xl bg-teal-50 text-[#0D9488] flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    </div>
                    <h3 class="font-heading font-extrabold text-sm text-slate-800">
                        Panduan Open Tiket
                    </h3>
                </div>

                <div class="space-y-4 text-xs">
                    <!-- Step 1 -->
                    <div class="flex items-start gap-3">
                        <div class="w-6 h-6 rounded-full bg-teal-50 border border-teal-200 text-[#0D9488] font-black flex items-center justify-center shrink-0 text-xs">
                            1
                        </div>
                        <div class="space-y-0.5">
                            <h4 class="font-bold text-slate-800">Pilihan Kategori Tiket</h4>
                            <p class="text-slate-500 leading-relaxed">
                                Gunakan <strong class="text-slate-700">Backbone</strong> untuk transmisi FO utama (<span class="font-mono text-rose-500 font-bold">BDG-</span>) dan <strong class="text-slate-700">Broadband</strong> untuk pelanggan FTTH (<span class="font-mono text-teal-600 font-bold">BRD-</span>).
                            </p>
                        </div>
                    </div>

                    <!-- Step 2 -->
                    <div class="flex items-start gap-3">
                        <div class="w-6 h-6 rounded-full bg-teal-50 border border-teal-200 text-[#0D9488] font-black flex items-center justify-center shrink-0 text-xs">
                            2
                        </div>
                        <div class="space-y-0.5">
                            <h4 class="font-bold text-slate-800">Integrasi IMS Customer</h4>
                            <p class="text-slate-500 leading-relaxed">
                                Ketik CID atau nama di kolom pencarian untuk mengisi otomatis data nomor HP, ODP, POP, dan GPS.
                            </p>
                        </div>
                    </div>

                    <!-- Step 3 -->
                    <div class="flex items-start gap-3">
                        <div class="w-6 h-6 rounded-full bg-teal-50 border border-teal-200 text-[#0D9488] font-black flex items-center justify-center shrink-0 text-xs">
                            3
                        </div>
                        <div class="space-y-0.5">
                            <h4 class="font-bold text-slate-800">Dispatch Atasan Teknik &amp; Atasan Umum</h4>
                            <p class="text-slate-500 leading-relaxed">
                                Setelah tiket dibuat, Atasan Teknik atau Atasan Umum akan menugaskan tim teknisi lapangan sebelum tiket ditangani.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

@push('scripts')
@php
    $techniciansData = $techniciansData ?? ($technicians ?? collect())->map(function($t) {
        return [
            'id' => (int) $t->id,
            'name' => (string) $t->name,
            'position' => (string) ($t->position ?? 'Teknisi Lapangan'),
        ];
    })->values();
@endphp
<script>
window.availableTechnicians = @json($techniciansData);

function openTicketForm(config) {
    // Current WIB datetime helper in YYYY-MM-DDTHH:mm format
    const getWibLocalStr = () => {
        try {
            const parts = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Jakarta',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false
            }).formatToParts(new Date());
            const m = {};
            parts.forEach(p => m[p.type] = p.value);
            return `${m.year}-${m.month}-${m.day}T${m.hour}:${m.minute}`;
        } catch (e) {
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            return `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
        }
    };
    const localWibStr = getWibLocalStr();

    return {
        category: config.initialCategory || 'backbone',
        backbonePreview: config.backbonePreview,
        broadbandPreview: config.broadbandPreview,
        psbPreview: config.psbPreview,
        creatorName: config.creatorName,
        backboneStoreUrl: config.backboneStoreUrl,
        broadbandStoreUrl: config.broadbandStoreUrl,
        imsSearchUrl: config.imsSearchUrl,

        // Form state
        statusLinkImpact: '',
        segment: '',
        wilayah: 'Area Bandung & Sekitarnya',
        tipePenanganan: 'Corrective Maintenance FO',
        slaHours: config.initialCategory === 'backbone' ? 6 : 4,
        tanggalOpen: localWibStr,
        notes: '',

        // Broadband specific (multi-pelanggan)
        customers: [
            { cid: '', name: '', phone: '', odp: '', olt: '', address: '', imsQuery: '', imsResults: [], isSearching: false }
        ],

        get broadbandTargetPreview() {
            const first = (this.customers[0]?.name || '').trim();
            if (!first) return '-';
            return this.customers.length > 1 ? `${first} (+${this.customers.length - 1} lainnya)` : first;
        },

        addCustomer() {
            this.customers.push({ cid: '', name: '', phone: '', odp: '', olt: '', address: '', imsQuery: '', imsResults: [], isSearching: false });
        },

        removeCustomer(idx) {
            if (this.customers.length > 1) {
                this.customers.splice(idx, 1);
            }
        },

        // File uploads
        isDragging: false,
        selectedFiles: [],
        rawFiles: [],

        // Technician dispatch state
        dispatchMode: 'atasan',
        technicians: window.availableTechnicians || config.technicians || [],
        leadId: '',
        memberIds: [],
        searchMember: '',

        get selectedLead() {
            if (!this.leadId) return null;
            return this.technicians.find(t => Number(t.id) === Number(this.leadId)) || null;
        },

        get filteredMembers() {
            const curLead = this.leadId ? Number(this.leadId) : null;
            const list = this.technicians.filter(t => !curLead || Number(t.id) !== curLead);
            if (!this.searchMember) return list;
            const q = this.searchMember.toLowerCase();
            return list.filter(t => t.name.toLowerCase().includes(q) || (t.position && t.position.toLowerCase().includes(q)));
        },

        isMember(id) {
            return this.memberIds.includes(Number(id));
        },

        toggleMember(id) {
            id = Number(id);
            if (!id) return;
            if (this.isMember(id)) {
                this.removeMember(id);
            } else {
                this.memberIds.push(id);
            }
        },

        removeMember(id) {
            id = Number(id);
            this.memberIds = this.memberIds.filter(m => Number(m) !== id);
        },

        getTechName(id) {
            const found = this.technicians.find(t => Number(t.id) === Number(id));
            return found ? found.name : ('ID: ' + id);
        },

        getInitials(name) {
            if (!name) return 'PIC';
            const parts = name.trim().split(/\s+/);
            if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
            return (parts[0][0] + parts[1][0]).toUpperCase();
        },

        onLeadChange(e) {
            const val = Number(e.target.value);
            if (val) {
                this.removeMember(val);
            }
        },

        selectCategory(cat) {
            this.category = cat;
            if (cat === 'backbone') {
                this.slaHours = 6;
            } else {
                this.slaHours = 4;
            }
        },

        onSegmentChange(e) {
            this.segment = e.target.value;
            if (this.segment) {
                // If segment has SLA suffix or defaults
                this.slaHours = 6;
            }
        },

        async searchIms(idx = 0) {
            const cust = this.customers[idx];
            if (!cust) return;
            const q = (cust.imsQuery || '').trim();
            if (q.length < 2) {
                cust.imsResults = [];
                return;
            }
            cust.isSearching = true;
            try {
                const res = await fetch(`${this.imsSearchUrl}?q=${encodeURIComponent(q)}`);
                const data = await res.json();
                if (data && data.customers) {
                    cust.imsResults = data.customers;
                } else {
                    cust.imsResults = [];
                }
            } catch (err) {
                console.warn('IMS search error:', err);
                cust.imsResults = [];
            } finally {
                cust.isSearching = false;
            }
        },

        selectCustomer(idx, item) {
            const cust = this.customers[idx];
            if (!cust) return;
            cust.cid = item.nomor_internet || item.cid || '';
            cust.name = item.name || '';
            cust.phone = item.phone || '';
            cust.odp = item.odp || '';
            cust.olt = item.olt || '';
            cust.address = item.address || '';
            cust.imsResults = [];
            cust.imsQuery = item.name ? `${item.name} (${item.nomor_internet || item.cid || ''})` : (item.nomor_internet || item.cid || '');
        },

        handleFileSelect(e) {
            if (e.target.files && e.target.files.length > 0) {
                this.addFiles(Array.from(e.target.files));
            }
        },

        handleDrop(e) {
            this.isDragging = false;
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                this.addFiles(Array.from(e.dataTransfer.files));
            }
        },

        addFiles(files) {
            for (const file of files) {
                // Hindari duplikasi file dengan nama dan ukuran yang sama
                const exists = this.selectedFiles.some(f => f.name === file.name && f.size === file.size);
                if (!exists) {
                    this.rawFiles.push(file);
                    this.selectedFiles.push({
                        name: file.name,
                        size: file.size,
                        isPdf: file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'),
                        isVideo: file.type.startsWith('video/') || /\.(mp4|mov|webm|avi|mkv|3gp)$/i.test(file.name)
                    });
                }
            }
            this.syncInputFiles();
        },

        removeFile(idx) {
            this.selectedFiles.splice(idx, 1);
            this.rawFiles.splice(idx, 1);
            this.syncInputFiles();
        },

        syncInputFiles() {
            try {
                if (window.DataTransfer && this.$refs.photoInput) {
                    const dt = new DataTransfer();
                    for (const f of this.rawFiles) {
                        dt.items.add(f);
                    }
                    this.$refs.photoInput.files = dt.files;
                }
            } catch (err) {
                console.warn('Sync input files error:', err);
            }
        }
    };
}
window.openTicketForm = openTicketForm;
</script>
@endpush
@endsection
