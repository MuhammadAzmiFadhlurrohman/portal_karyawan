<x-app-layout>
    <div class="w-full space-y-5 pb-10">

        <!-- Top Page Header Banner (Mengikuti Tema Warna Aplikasi) -->
        <div class="gomsn-themed-banner relative overflow-hidden rounded-2xl border border-white/15 shadow-[0_4px_20px_rgba(15,23,42,0.22)] p-4 sm:py-5 sm:px-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5 select-none"
             style="background: var(--gomsn-header-bg);">

            <!-- Gloss Highlights (Top & Bottom Rims) -->
            <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-white/50 to-transparent pointer-events-none"></div>
            <div class="absolute inset-x-4 bottom-0 h-[1px] bg-gradient-to-r from-transparent via-white/25 to-transparent pointer-events-none"></div>

            <!-- Ambient Fluid Wave Glow on Right -->
            <svg class="absolute right-0 top-0 bottom-0 h-full w-2/3 pointer-events-none opacity-35" viewBox="0 0 350 70" fill="none" preserveAspectRatio="none">
                <path d="M 0 70 C 90 20 180 60 350 10 L 350 70 Z" fill="url(#editPengajuanWaveGrad)"/>
                <path d="M 50 70 C 130 15 220 50 350 20" stroke="rgba(255, 255, 255, 0.35)" stroke-width="1.5" fill="none"/>
                <defs>
                    <linearGradient id="editPengajuanWaveGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#ffffff" stop-opacity="0.04"/>
                        <stop offset="70%" stop-color="#ffffff" stop-opacity="0.14"/>
                        <stop offset="100%" stop-color="#ffffff" stop-opacity="0.24"/>
                    </linearGradient>
                </defs>
            </svg>

            <!-- Left: Glowing Icon + Title + Nomor Pengajuan -->
            <div class="relative z-10 flex items-center gap-3.5 min-w-0">
                <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center text-white shrink-0 shadow-inner">
                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-white drop-shadow-xs" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="font-heading text-base sm:text-lg font-bold text-white tracking-tight leading-snug">
                            Edit Formulir Pengajuan
                        </h1>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-mono font-bold bg-amber-400/20 text-amber-200 border border-amber-300/40 backdrop-blur-xs">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-300"></span>
                            {{ $pengajuan->nomor_pengajuan }}
                        </span>
                        @if (! empty($isAdminActor) && $pengajuan->user)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-white/15 text-cyan-100 border border-white/25 backdrop-blur-xs">
                                Pemohon: {{ $pengajuan->user->name }}
                            </span>
                        @endif
                    </div>
                    <p class="text-[11px] sm:text-xs text-white/80 mt-0.5 leading-snug">
                        @if (! empty($isAdminActor))
                            Mode Admin: Edit rincian pengajuan serta ubah status persetujuan Atasan &amp; Finance kapan saja
                        @else
                            SOP §8.1: Perbarui data pengajuan sebelum disetujui oleh Atasan atau Finance
                        @endif
                    </p>
                </div>
            </div>

            <!-- Right: Back & Detail Buttons -->
            <div class="relative z-10 shrink-0 flex items-center gap-2 self-start sm:self-auto">
                <a href="{{ route('gomsn.pengajuan.show', $pengajuan->id) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-semibold backdrop-blur-xs transition shadow-2xs">
                    <svg class="w-3.5 h-3.5 text-white/90" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                    </svg>
                    <span>Detail</span>
                </a>
                <a href="{{ route('gomsn.pengajuan.index') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/15 hover:bg-white/25 border border-white/25 text-white text-xs font-semibold backdrop-blur-xs transition shadow-2xs">
                    <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    <span>Kembali ke Daftar</span>
                </a>
            </div>
        </div>

        @if ($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 text-xs shadow-2xs space-y-1">
            <div class="font-bold flex items-center gap-2 text-rose-900">
                <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Mohon periksa kembali input formulir Anda:</span>
            </div>
            <ul class="list-disc list-inside space-y-0.5 pl-5 text-rose-700">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <!-- Alpine Component Definition Script -->
        <script>
            window.pengajuanEditForm = function() {
                return {
                    jenis: @json($pengajuan->jenis),
                    hasOverdue: {{ $hasOverdue ? 'true' : 'false' }},
                    isSubmitting: false,
                    items: @json($initialItems),
                    selectJenis(val) {
                        this.jenis = val;
                    },
                    onMaterialChange(item, evt) {
                        const sel = evt.target;
                        const opt = sel.options[sel.selectedIndex];
                        if (opt) {
                            item.satuan = opt.getAttribute('data-satuan') || '';
                        }
                    },
                    addItem() {
                        this.items.push({
                            nama_barang: '',
                            jumlah: 1,
                            harga_satuan: 0,
                            master_material_id: '',
                            satuan: '',
                            keperluan_dana: 'Bensin Motor',
                            keperluan_lainnya: '',
                            jumlah_dana: 0,
                            personel: [],
                            _isNew: true
                        });
                    },
                    removeItem(idx) {
                        if (this.items.length > 1) {
                            this.items.splice(idx, 1);
                        }
                    },
                    calculateTotal() {
                        let total = 0;
                        if (this.jenis === 'BELI') {
                            this.items.forEach(it => {
                                total += (Number(it.jumlah) || 0) * (Number(it.harga_satuan) || 0);
                            });
                        } else if (this.jenis === 'DANA') {
                            this.items.forEach(it => {
                                total += Number(it.jumlah_dana) || 0;
                            });
                        }
                        return total;
                    },
                    formatRupiah(num) {
                        return 'Rp ' + new Intl.NumberFormat('id-ID').format(num || 0);
                    }
                };
            };

            if (window.Alpine) {
                window.Alpine.data('pengajuanEditForm', window.pengajuanEditForm);
            } else {
                document.addEventListener('alpine:init', () => {
                    window.Alpine.data('pengajuanEditForm', window.pengajuanEditForm);
                });
            }
        </script>

        <!-- Main Form Container -->
        <div x-data="pengajuanEditForm()" x-cloak class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
            <form method="POST" action="{{ route('gomsn.pengajuan.update', $pengajuan->id) }}" @submit="if (isSubmitting) { $event.preventDefault(); return; } isSubmitting = true;" class="p-4 sm:p-7 space-y-6">
                @csrf
                @method('PUT')

                <!-- ========================================== -->
                <!-- SECTION 1: PILIH JENIS PENGAJUAN           -->
                <!-- ========================================== -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <label class="text-[13px] sm:text-sm font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg bg-teal-50 border border-teal-100 text-teal-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                            </span>
                            <span>1. Pilih Jenis Pengajuan <span class="text-rose-500">*</span></span>
                        </label>
                        <span class="text-xs font-bold text-teal-700 bg-teal-50 px-3 py-1 rounded-full border border-teal-200/60 uppercase tracking-wide" x-text="jenis"></span>
                    </div>

                    <input type="hidden" name="jenis" :value="jenis">

                    <!-- 4 Sleek Selection Cards (Always 1 Single Row, 4 Columns across all screen sizes) -->
                    <div class="grid grid-cols-4 gap-2 sm:gap-3.5">
                        <!-- Card 1: Stok -->
                        <button type="button" @click="selectJenis('STOK')"
                                :class="jenis === 'STOK'
                                    ? 'border-2 border-teal-600 bg-teal-50/60 ring-2 ring-[#0D9488]/15 shadow-xs'
                                    : 'border border-slate-200/90 bg-white hover:border-slate-300 hover:bg-slate-50/60 shadow-2xs'"
                                class="relative py-3 px-1.5 sm:py-4 sm:px-3 rounded-xl sm:rounded-2xl flex flex-col items-center justify-center text-center transition-all duration-150 cursor-pointer group active:scale-[0.98] select-none min-h-[78px] sm:min-h-[88px]">
                            <div :class="jenis === 'STOK' ? 'text-teal-600 scale-110' : 'text-slate-400 group-hover:text-teal-700'"
                                 class="transition-all duration-150 mb-1.5 sm:mb-2 flex items-center justify-center">
                                <svg class="w-6 h-6 sm:w-7 sm:h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                </svg>
                            </div>
                            <span :class="jenis === 'STOK' ? 'text-teal-950 font-extrabold' : 'text-slate-700 font-bold'"
                                  class="text-[11px] sm:text-xs md:text-sm block tracking-tight leading-tight whitespace-nowrap truncate w-full px-0.5">
                                Stok
                            </span>
                            <span class="sr-only">Stok Gudang</span>
                            <div x-show="jenis === 'STOK'" class="absolute bottom-0 inset-x-3 sm:inset-x-5 h-1 bg-teal-600 rounded-t-full"></div>
                        </button>

                        <!-- Card 2: Beli -->
                        <button type="button" @click="selectJenis('BELI')"
                                :class="jenis === 'BELI'
                                    ? 'border-2 border-teal-600 bg-teal-50/60 ring-2 ring-[#0D9488]/15 shadow-xs'
                                    : 'border border-slate-200/90 bg-white hover:border-slate-300 hover:bg-slate-50/60 shadow-2xs'"
                                class="relative py-3 px-1.5 sm:py-4 sm:px-3 rounded-xl sm:rounded-2xl flex flex-col items-center justify-center text-center transition-all duration-150 cursor-pointer group active:scale-[0.98] select-none min-h-[78px] sm:min-h-[88px]">
                            <div :class="jenis === 'BELI' ? 'text-teal-600 scale-110' : 'text-slate-400 group-hover:text-teal-700'"
                                 class="transition-all duration-150 mb-1.5 sm:mb-2 flex items-center justify-center">
                                <svg class="w-6 h-6 sm:w-7 sm:h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                            </div>
                            <span :class="jenis === 'BELI' ? 'text-teal-950 font-extrabold' : 'text-slate-700 font-bold'"
                                  class="text-[11px] sm:text-xs md:text-sm block tracking-tight leading-tight whitespace-nowrap truncate w-full px-0.5">
                                Beli
                            </span>
                            <div x-show="jenis === 'BELI'" class="absolute bottom-0 inset-x-3 sm:inset-x-5 h-1 bg-teal-600 rounded-t-full"></div>
                        </button>

                        <!-- Card 3: Permintaan -->
                        <button type="button" @click="selectJenis('PERMINTAAN')"
                                :class="jenis === 'PERMINTAAN'
                                    ? 'border-2 border-teal-600 bg-teal-50/60 ring-2 ring-[#0D9488]/15 shadow-xs'
                                    : 'border border-slate-200/90 bg-white hover:border-slate-300 hover:bg-slate-50/60 shadow-2xs'"
                                class="relative py-3 px-1.5 sm:py-4 sm:px-3 rounded-xl sm:rounded-2xl flex flex-col items-center justify-center text-center transition-all duration-150 cursor-pointer group active:scale-[0.98] select-none min-h-[78px] sm:min-h-[88px]">
                            <div :class="jenis === 'PERMINTAAN' ? 'text-teal-600 scale-110' : 'text-slate-400 group-hover:text-teal-700'"
                                 class="transition-all duration-150 mb-1.5 sm:mb-2 flex items-center justify-center">
                                <svg class="w-6 h-6 sm:w-7 sm:h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2"/>
                                </svg>
                            </div>
                            <span :class="jenis === 'PERMINTAAN' ? 'text-teal-950 font-extrabold' : 'text-slate-800 font-bold'"
                                  class="text-[11px] sm:text-xs md:text-sm block tracking-tight leading-tight whitespace-nowrap truncate w-full px-0.5">
                                Permintaan
                            </span>
                            <div x-show="jenis === 'PERMINTAAN'" class="absolute bottom-0 inset-x-3 sm:inset-x-5 h-1 bg-teal-600 rounded-t-full"></div>
                        </button>

                        <!-- Card 4: Dana -->
                        <button type="button" @click="selectJenis('DANA')"
                                :class="jenis === 'DANA'
                                    ? 'border-2 border-teal-600 bg-teal-50/60 ring-2 ring-[#0D9488]/15 shadow-xs'
                                    : 'border border-slate-200/90 bg-white hover:border-slate-300 hover:bg-slate-50/60 shadow-2xs'"
                                class="relative py-3 px-1.5 sm:py-4 sm:px-3 rounded-xl sm:rounded-2xl flex flex-col items-center justify-center text-center transition-all duration-150 cursor-pointer group active:scale-[0.98] select-none min-h-[78px] sm:min-h-[88px]">
                            <div :class="jenis === 'DANA' ? 'text-teal-600 scale-110' : 'text-slate-400 group-hover:text-teal-700'"
                                 class="transition-all duration-150 mb-1.5 sm:mb-2 flex items-center justify-center">
                                <svg class="w-6 h-6 sm:w-7 sm:h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                            </div>
                            <span :class="jenis === 'DANA' ? 'text-teal-950 font-extrabold' : 'text-slate-700 font-bold'"
                                  class="text-[11px] sm:text-xs md:text-sm block tracking-tight leading-tight whitespace-nowrap truncate w-full px-0.5">
                                Dana
                            </span>
                            <span class="sr-only">Dana Kasbon</span>
                            <div x-show="jenis === 'DANA'" class="absolute bottom-0 inset-x-3 sm:inset-x-5 h-1 bg-teal-600 rounded-t-full"></div>
                        </button>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- SECTION 2: DAFTAR ITEM PENGAJUAN           -->
                <!-- ========================================== -->
                <div class="space-y-4 pt-3 border-t border-slate-100">
                    <div class="flex items-center justify-between gap-2">
                        <label class="text-[13px] sm:text-sm font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg bg-teal-50 border border-teal-100 text-teal-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                            </span>
                            <span>2. Rincian Item Pengajuan</span>
                        </label>
                        <span class="text-xs font-bold text-teal-700 bg-teal-50 border border-teal-200/60 px-2.5 py-1 rounded-full shrink-0" x-text="`${items.length} Item`"></span>
                    </div>

                    <div class="space-y-4">
                        <template x-for="(item, idx) in items" :key="idx">
                            <div :class="item._isNew ? 'pengajuan-item-enter' : ''"
                                 class="rounded-2xl border border-slate-200/90 bg-slate-50/40 overflow-hidden shadow-xs transition hover:border-teal-300/80">
                                <!-- Item Card Header -->
                                <div class="px-4 py-3 bg-white border-b border-slate-200/70 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        <span class="w-7 h-7 rounded-lg bg-teal-600 text-white font-bold text-xs flex items-center justify-center shadow-2xs shrink-0"
                                              x-text="idx + 1"></span>
                                        <span class="font-bold text-slate-800 text-sm sm:text-base" x-text="`Item Pengajuan #${idx + 1}`"></span>
                                    </div>

                                    <div class="flex items-center gap-2">
                                        <!-- Live Subtotal Badge for BELI -->
                                        <template x-if="jenis === 'BELI'">
                                            <span class="text-xs sm:text-sm font-bold text-teal-800 bg-teal-50 border border-teal-200/70 px-3 py-1 rounded-full font-mono"
                                                  x-text="formatRupiah((Number(item.jumlah) || 0) * (Number(item.harga_satuan) || 0))"></span>
                                        </template>

                                        <button type="button" @click="removeItem(idx)" x-show="items.length > 1"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200/70 transition cursor-pointer text-xs font-bold"
                                                title="Hapus item ini">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            <span class="hidden sm:inline">Hapus</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Item Card Body -->
                                <div class="p-4 sm:p-5 bg-white/90">
                                    <!-- VARIANT 1: BELI -->
                                    <template x-if="jenis === 'BELI'">
                                        <div class="grid grid-cols-12 gap-3.5 items-start">
                                            <!-- Nama Barang -->
                                            <div class="col-span-12 sm:col-span-6 space-y-1.5">
                                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                    Nama Barang / Material <span class="text-rose-500">*</span>
                                                </label>
                                                <input type="text" :name="`items[${idx}][nama_barang]`" x-model="item.nama_barang" required placeholder="Contoh: Router Mikrotik / Kabel Patchcord"
                                                       class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-medium text-slate-800 placeholder-slate-400 transition" />
                                            </div>
                                            <!-- Qty -->
                                            <div class="col-span-4 sm:col-span-2 space-y-1.5">
                                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                    Qty <span class="text-rose-500">*</span>
                                                </label>
                                                <input type="number" :name="`items[${idx}][jumlah]`" x-model.number="item.jumlah" min="1" required placeholder="0"
                                                       class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-bold text-center text-slate-800 transition" />
                                            </div>
                                            <!-- Harga Satuan -->
                                            <div class="col-span-8 sm:col-span-4 space-y-1.5">
                                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                    Harga Satuan <span class="text-rose-500">*</span>
                                                </label>
                                                <div class="relative flex items-center">
                                                    <span class="absolute left-3.5 text-sm font-bold text-slate-400 select-none pointer-events-none">Rp</span>
                                                    <input type="number" :name="`items[${idx}][harga_satuan]`" x-model.number="item.harga_satuan" min="0" required placeholder="0"
                                                           class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 pl-10 pr-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-bold text-right text-slate-800 font-mono transition" />
                                                </div>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- VARIANT 2: STOK -->
                                    <template x-if="jenis === 'STOK'">
                                        <div class="grid grid-cols-12 gap-3.5 items-start">
                                            <!-- Pilih Barang dari Stok -->
                                            <div class="col-span-12 sm:col-span-8 space-y-1.5">
                                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                    Pilih Barang dari Stok Gudang <span class="text-rose-500">*</span>
                                                </label>
                                                <select :name="`items[${idx}][master_material_id]`" x-model="item.master_material_id" @change="onMaterialChange(item, $event)" required
                                                        class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-medium text-slate-800 transition">
                                                    <option value="">-- Pilih Barang Gudang --</option>
                                                    @foreach ($materials as $mat)
                                                    <option value="{{ $mat->id }}" data-satuan="{{ $mat->satuan }}" data-stok="{{ $mat->stok_tersedia }}">
                                                        {{ $mat->nama }} (Tersedia: {{ $mat->stok_tersedia }} {{ $mat->satuan }})
                                                    </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <!-- Jumlah -->
                                            <div class="col-span-12 sm:col-span-4 space-y-1.5">
                                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                    Jumlah Ambil <span class="text-rose-500">*</span>
                                                </label>
                                                <div class="flex items-center gap-2">
                                                    <input type="number" :name="`items[${idx}][jumlah]`" x-model.number="item.jumlah" min="1" required placeholder="0"
                                                           class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-bold text-center text-slate-800 transition" />
                                                    <span x-show="item.satuan" class="px-3.5 py-3 rounded-xl bg-teal-50 border border-teal-200/70 text-xs sm:text-sm text-teal-800 font-bold whitespace-nowrap" x-text="item.satuan"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- VARIANT 3: PERMINTAAN -->
                                    <template x-if="jenis === 'PERMINTAAN'">
                                        <div class="grid grid-cols-12 gap-3.5 items-start">
                                            <!-- Nama Barang -->
                                            <div class="col-span-12 sm:col-span-8 space-y-1.5">
                                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                    Nama Barang yang Diminta <span class="text-rose-500">*</span>
                                                </label>
                                                <input type="text" :name="`items[${idx}][nama_barang]`" x-model="item.nama_barang" required placeholder="Ketik nama alat / barang yang dibutuhkan..."
                                                       class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-medium text-slate-800 placeholder-slate-400 transition" />
                                                <p class="text-xs text-slate-500 flex items-start gap-1.5 pt-1 leading-relaxed">
                                                    <svg class="w-4 h-4 text-teal-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    <span>Pastikan barang belum tersedia di daftar Stok Gudang sebelum mengajukan permintaan.</span>
                                                </p>
                                            </div>
                                            <!-- Jumlah -->
                                            <div class="col-span-12 sm:col-span-4 space-y-1.5">
                                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                    Jumlah (Qty) <span class="text-rose-500">*</span>
                                                </label>
                                                <input type="number" :name="`items[${idx}][jumlah]`" x-model.number="item.jumlah" min="1" required placeholder="0"
                                                       class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-bold text-center text-slate-800 transition" />
                                            </div>
                                        </div>
                                    </template>

                                    <!-- VARIANT 4: DANA -->
                                    <template x-if="jenis === 'DANA'">
                                        <div class="space-y-4">
                                            <div class="grid grid-cols-12 gap-3.5 items-start">
                                                <!-- Keperluan Dana -->
                                                <div class="col-span-12 sm:col-span-7 space-y-1.5">
                                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                        Kategori Keperluan Dana <span class="text-rose-500">*</span>
                                                    </label>
                                                    <select :name="`items[${idx}][keperluan_dana]`" x-model="item.keperluan_dana" required
                                                            class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-medium text-slate-800 transition">
                                                        <option value="Bensin Motor">Bensin Motor</option>
                                                        <option value="Bensin Mobil">Bensin Mobil</option>
                                                        <option value="Tol &amp; Parkir">Tol &amp; Parkir</option>
                                                        <option value="Konsumsi Lapangan">Konsumsi Lapangan</option>
                                                        <option value="Penginapan / Hotel Dinas">Penginapan / Hotel Dinas</option>
                                                        <option value="Transportasi Umum / Tiket">Transportasi Umum / Tiket</option>
                                                        <option value="Pembelian Material Cito">Pembelian Material Cito</option>
                                                        <option value="Lainnya">Lainnya</option>
                                                    </select>
                                                    <div x-show="item.keperluan_dana === 'Lainnya'" class="pt-1.5">
                                                        <input type="text" :name="`items[${idx}][keperluan_lainnya]`" x-model="item.keperluan_lainnya" placeholder="Tuliskan detail keperluan dana lainnya..."
                                                               class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600" />
                                                    </div>
                                                </div>
                                                <!-- Jumlah Dana (Rp) -->
                                                <div class="col-span-12 sm:col-span-5 space-y-1.5">
                                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                        Nominal Dana <span class="text-rose-500">*</span>
                                                    </label>
                                                    <div class="relative flex items-center">
                                                        <span class="absolute left-3.5 text-sm font-bold text-slate-400 select-none pointer-events-none">Rp</span>
                                                        <input type="number" :name="`items[${idx}][jumlah_dana]`" x-model.number="item.jumlah_dana" min="0" required placeholder="0"
                                                               class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 pl-10 pr-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-bold text-right text-slate-800 font-mono transition" />
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Pilih Tim / Personel (Khusus Bensin Motor / Mobil) -->
                                            <div x-show="item.keperluan_dana === 'Bensin Motor' || item.keperluan_dana === 'Bensin Mobil'"
                                                 x-transition
                                                 class="space-y-2 pt-3 border-t border-slate-100">
                                                <div class="flex items-center justify-between">
                                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                                        Pilih Tim / Personel Lapangan <span class="text-rose-500">*</span>
                                                    </label>
                                                    <span class="text-xs font-bold text-teal-700" x-text="`${item.personel.length} dipilih`"></span>
                                                </div>
                                                <div class="border border-slate-200/90 rounded-xl p-3 bg-slate-50/50 max-h-48 overflow-y-auto">
                                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
                                                        @foreach ($employees as $emp)
                                                        <label class="flex items-center gap-2.5 text-xs text-slate-700 hover:bg-white p-2 rounded-lg border border-transparent hover:border-slate-200/80 cursor-pointer transition">
                                                            <input type="checkbox" :name="`items[${idx}][personel][]`" value="{{ $emp->name }}" x-model="item.personel" class="w-4 h-4 rounded text-teal-600 focus:ring-teal-600 border-slate-300">
                                                            <span class="truncate font-semibold text-xs uppercase">{{ $emp->name }}</span>
                                                        </label>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Add Item Button & Total Estimasi Bar -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                        <button type="button" @click="addItem()"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl border border-dashed border-teal-500/70 bg-teal-50/50 hover:bg-teal-50 text-teal-800 text-sm font-bold transition active:scale-[0.98] cursor-pointer">
                            <svg class="w-4.5 h-4.5 text-teal-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                            <span>Tambah Baris Item</span>
                        </button>

                        <!-- Total Dana Banner (Visible for BELI & DANA) -->
                        <div x-show="jenis === 'BELI' || jenis === 'DANA'"
                             class="gomsn-themed-banner rounded-2xl text-white px-4 py-3.5 flex items-center justify-between sm:justify-end gap-4 shadow-xs"
                             style="background: var(--gomsn-header-bg);">
                            <span class="text-xs sm:text-sm font-medium text-white/85">Total Estimasi Pengajuan:</span>
                            <span x-text="formatRupiah(calculateTotal())" class="text-base sm:text-lg font-extrabold text-white font-mono tracking-tight"></span>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- SECTION 3: KETERANGAN & ATASAN PENYETUJU   -->
                <!-- ========================================== -->
                <div class="space-y-4 pt-4 border-t border-slate-100">
                    <label class="text-[13px] sm:text-sm font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                        <span class="w-7 h-7 rounded-lg bg-teal-50 border border-teal-100 text-teal-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </span>
                        <span>3. Keterangan &amp; Tujuan Persetujuan</span>
                    </label>

                    <div class="grid grid-cols-1 gap-4">
                        <!-- Keterangan -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                Keterangan / Keperluan Operasional <span class="text-rose-500">*</span>
                            </label>
                            <textarea name="keterangan" rows="3" required placeholder="Jelaskan secara singkat tujuan pengajuan ini..."
                                      class="w-full text-sm rounded-2xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3.5 focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 text-slate-800 placeholder-slate-400 transition">{{ old('keterangan', $pengajuan->keperluan) }}</textarea>
                        </div>

                        <!-- Pilih Atasan / Info Pengajuan Langsung ke Finance -->
                        @if (! empty($directToFinance) || ! empty($isAtasan))
                        <div class="p-4 rounded-2xl bg-teal-50/70 border border-teal-200/80 flex items-start gap-3">
                            <div class="w-9 h-9 rounded-xl bg-teal-600 text-white flex items-center justify-center shrink-0 shadow-2xs">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <div>
                                <span class="text-sm font-bold text-teal-950 block">Langsung Diteruskan ke Finance</span>
                                <p class="text-xs text-teal-800 mt-0.5 leading-relaxed">
                                    Sebagai {{ ! empty($isAtasan) ? 'Atasan' : 'HRD' }}, permohonan ini otomatis langsung diteruskan ke <strong>Bagian Finance</strong> tanpa melalui persetujuan atasan lain.
                                </p>
                            </div>
                        </div>
                        @else
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                Pilih Atasan Penyetuju @if (empty($isAdminActor))<span class="text-rose-500">*</span>@endif
                            </label>
                            <select name="atasan_id" {{ empty($isAdminActor) ? 'required' : '' }} class="w-full text-sm rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white py-3 px-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-medium text-slate-800 transition">
                                <option value="">-- Pilih Atasan Langsung --</option>
                                @foreach ($atasans as $atasan)
                                <option value="{{ $atasan->id }}" {{ (int) old('atasan_id', $pengajuan->atasan_id) === (int) $atasan->id ? 'selected' : '' }}>
                                    {{ $atasan->name }} ({{ $atasan->position ?: ($atasan->division ? 'Atasan ' . $atasan->division : 'Atasan') }})
                                </option>
                                @endforeach
                            </select>
                        </div>
                        @endif
                    </div>
                </div>

                @if (! empty($isAdminActor))
                <!-- ========================================== -->
                <!-- SECTION 3B: KONTROL ADMIN STATUS ATASAN & FINANCE -->
                <!-- ========================================== -->
                @php
                    $curAtasanSt = old('admin_atasan_status', $stageStates['atasan_status'] ?? 'pending');
                    $curFinanceSt = old('admin_finance_status', $stageStates['finance_status'] ?? 'pending');
                    $curAtasanNotes = old('admin_atasan_notes', $stageStates['atasan_notes'] ?? '');
                    $curFinanceNotes = old('admin_finance_notes', $stageStates['finance_notes'] ?? '');
                @endphp
                <div class="space-y-4 pt-4 border-t border-slate-100">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <label class="text-[13px] sm:text-sm font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            </span>
                            <span>4. Kontrol Status Atasan &amp; Finance (Admin)</span>
                        </label>
                        <span class="text-[11px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1 rounded-full">
                            Hak Akses Admin Penuh
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80">
                        <div class="space-y-2.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                Status Persetujuan Atasan
                            </label>
                            <select name="admin_atasan_status" class="w-full text-sm rounded-xl border border-slate-200 bg-white py-3 px-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-semibold text-slate-800 transition">
                                <option value="pending" @selected($curAtasanSt === 'pending')>Menunggu Atasan</option>
                                <option value="approved" @selected($curAtasanSt === 'approved')>Disetujui Atasan</option>
                                <option value="rejected" @selected($curAtasanSt === 'rejected')>Ditolak Atasan</option>
                            </select>
                            <input type="text" name="admin_atasan_notes" value="{{ $curAtasanNotes }}"
                                   placeholder="Catatan Atasan (opsional)..."
                                   class="w-full text-xs rounded-xl border border-slate-200 bg-white py-2.5 px-3.5 text-slate-700">
                        </div>

                        <div class="space-y-2.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                                Status Persetujuan Finance
                            </label>
                            <select name="admin_finance_status" class="w-full text-sm rounded-xl border border-slate-200 bg-white py-3 px-3.5 min-h-[46px] focus:ring-2 focus:ring-teal-500/20 focus:border-teal-600 font-semibold text-slate-800 transition">
                                <option value="pending" @selected($curFinanceSt === 'pending')>Menunggu Finance</option>
                                <option value="approved" @selected($curFinanceSt === 'approved')>Disetujui / Dicairkan Finance</option>
                                <option value="rejected" @selected($curFinanceSt === 'rejected')>Ditolak Finance</option>
                            </select>
                            <input type="text" name="admin_finance_notes" value="{{ $curFinanceNotes }}"
                                   placeholder="Catatan Finance (opsional)..."
                                   class="w-full text-xs rounded-xl border border-slate-200 bg-white py-2.5 px-3.5 text-slate-700">
                        </div>
                    </div>
                </div>
                @endif

                <!-- ========================================== -->
                <!-- SECTION 4: SUBMIT FOOTER                   -->
                <!-- ========================================== -->
                <div class="pt-4 border-t border-slate-100 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
                    <div>
                        @if (! empty($isAdminActor))
                            <button type="button"
                                    onclick="if (confirm('Yakin ingin menghapus pengajuan {{ $pengajuan->nomor_pengajuan }} secara permanen dari daftar?')) { document.getElementById('admin-delete-pengajuan-form').submit(); }"
                                    class="w-full sm:w-auto py-3 px-4 rounded-xl bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-xs sm:text-sm font-bold inline-flex items-center justify-center gap-1.5 transition cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                <span>Hapus Pengajuan</span>
                            </button>
                        @endif
                    </div>
                    <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center gap-2.5">
                        <a href="{{ route('gomsn.pengajuan.index', ! empty($isAdminActor) ? ['tab' => 'all'] : []) }}"
                           class="py-3.5 px-5 rounded-xl bg-slate-100 hover:bg-slate-200/80 text-slate-700 text-sm font-bold text-center transition">
                            Batal
                        </a>
                        <button type="submit" :disabled="isSubmitting"
                                data-custom-loading="true"
                                style="background: var(--gomsn-active-bg); color: #ffffff;"
                                class="py-3.5 px-6 rounded-xl hover:opacity-95 active:scale-[0.99] text-white font-bold text-sm inline-flex items-center justify-center gap-2 shadow-sm transition disabled:opacity-65 disabled:cursor-not-allowed cursor-pointer">
                            <svg x-show="!isSubmitting" class="w-4.5 h-4.5 text-white shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <svg x-show="isSubmitting" x-cloak class="w-4.5 h-4.5 text-white animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3.5"></circle>
                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span x-text="isSubmitting ? 'Menyimpan Perubahan...' : 'Simpan Perubahan Pengajuan'">Simpan Perubahan Pengajuan</span>
                        </button>
                    </div>
                </div>
            </form>
            @if (! empty($isAdminActor))
                <form id="admin-delete-pengajuan-form" method="POST" action="{{ route('gomsn.pengajuan.destroy', $pengajuan->id) }}" class="hidden">
                    @csrf
                    @method('DELETE')
                </form>
            @endif
        </div>
    </div>
    <style>
        @keyframes pengajuanItemEnter {
            0% {
                opacity: 0;
                transform: translateY(-8px) scale(0.985);
            }
            60% {
                opacity: 1;
                transform: translateY(0) scale(1);
                box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.22);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
                box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            }
        }
        .pengajuan-item-enter {
            animation: pengajuanItemEnter 0.34s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
    </style>
</x-app-layout>
