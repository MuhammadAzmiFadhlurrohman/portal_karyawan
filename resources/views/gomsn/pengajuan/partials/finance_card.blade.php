@php
    $isApproved = in_array($item->status, ['dicairkan', 'menunggu_bukti', 'selesai']);
    $isRejected = ($item->status === 'ditolak');
    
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
        'totalFormatted' => ($item->jenis === 'STOK' ? 'Stok Gudang' : 'Rp ' . number_format((float) $item->total_nominal, 0, ',', '.')),
        'totalNominal' => (float) $item->total_nominal,
        'status' => $item->status,
        'approveUrl' => route('gomsn.pengajuan.approve-executive', $item->id),
        'rejectUrl' => route('gomsn.pengajuan.reject', $item->id),
        'disburseUrl' => route('gomsn.pengajuan.disburse', $item->id),
        'realizeUrl' => route('gomsn.pengajuan.realize', $item->id),
        'editUrl' => route('gomsn.pengajuan.edit', $item->id),
        'showUrl' => route('gomsn.pengajuan.show', $item->id),
        'deleteUrl' => route('gomsn.pengajuan.destroy', $item->id),
        'userId' => $item->user_id,
        'isOwner' => false,
        'nominalRealisasi' => (float) ($item->nominal_realisasi ?? $item->total_nominal),
        'nominalRealisasiFormatted' => $item->nominal_realisasi !== null ? ('Rp ' . number_format((float) $item->nominal_realisasi, 0, ',', '.')) : null,
        'selisihRealisasi' => $item->selisih_realisasi !== null ? (float) $item->selisih_realisasi : null,
        'selisihRealisasiFormatted' => $item->selisih_realisasi !== null ? ('Rp ' . number_format((float) abs($item->selisih_realisasi), 0, ',', '.')) : null,
        'buktiRealisasiPath' => $item->bukti_realisasi_path,
        'buktiRealisasiUrl' => $item->bukti_realisasi_url,
        'realisasiAt' => $item->realisasi_at?->format('d M Y - H:i') . ' WIB',
        'realisasiNotes' => $item->realisasi_notes,
        'details' => $item->getModalDetails(),
        'personelList' => $item->getPersonelList(),
    ];
@endphp

<div id="pengajuan-card-{{ $item->id }}" data-pengajuan-row="{{ $item->id }}" class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs hover:shadow-md hover:border-teal-300/80 transition-all duration-200 flex flex-col justify-between p-4 sm:p-5 gap-3.5 scroll-mt-28">
    <div>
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

                @if ($isApproved)
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        Disetujui
                    </span>
                @elseif ($isRejected)
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                        Ditolak
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                        Menunggu
                    </span>
                @endif
            </div>
        </div>

        <!-- Applicant & Nominal Box -->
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
                @else
                    <span class="text-sm sm:text-base font-extrabold text-slate-900 font-mono">
                        Rp {{ number_format((float) $item->total_nominal, 0, ',', '.') }}
                    </span>
                @endif
            </div>
        </div>

        @if ($item->keperluan)
            <p class="text-xs sm:text-[13px] text-slate-700 line-clamp-2 mt-3 leading-relaxed" title="{{ $item->keperluan }}">
                <span class="font-bold text-slate-500">Keperluan:</span> {{ $item->keperluan }}
            </p>
        @endif
    </div>

    <!-- Bottom Actions -->
    <div class="pt-3 border-t border-slate-200/80 flex items-center justify-end gap-2">
        <button type="button"
                @click="openModalWith({{ json_encode($modalData) }})"
                style="background: var(--gomsn-active-bg) !important; color: #ffffff !important;"
                class="w-full sm:w-auto hover:opacity-90 text-white font-bold text-xs sm:text-sm px-4 sm:px-5 py-2.5 rounded-xl shadow-2xs transition inline-flex items-center justify-center gap-1.5 cursor-pointer">
            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
            </svg>
            <span>Lihat Detail</span>
        </button>
    </div>
</div>
