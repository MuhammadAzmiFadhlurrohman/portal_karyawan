@php
    $isApproved = in_array($item->status, ['dicairkan', 'menunggu_bukti', 'selesai']);
    $isRejected = ($item->status === 'ditolak');
    $isMyOwnView = $isMyOwnView ?? false;
    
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
<tr id="pengajuan-{{ $item->id }}" data-pengajuan-row="{{ $item->id }}" class="hover:bg-teal-50/30 transition-colors scroll-mt-28">
    <!-- No. Pengajuan -->
    <td class="py-4 px-5 whitespace-nowrap">
        <button type="button" @click="openModalWith({{ json_encode($modalData) }})" class="inline-flex items-center text-xs lg:text-sm font-extrabold text-teal-700 hover:text-white bg-teal-50 hover:bg-teal-700 border border-teal-200/70 px-3 py-1.5 rounded-xl transition cursor-pointer shadow-2xs">
            #{{ $item->id }}
        </button>
    </td>

    <!-- Tanggal -->
    <td class="py-4 px-5 whitespace-nowrap text-slate-700">
        <div class="text-xs lg:text-sm font-semibold text-slate-800">{{ $item->created_at->format('d M Y') }}</div>
        <div class="text-[11px] lg:text-xs text-slate-500 font-sans mt-0.5">{{ $item->created_at->format('H:i') }} WIB</div>
    </td>

    @if (! $isMyOwnView)
    <!-- Pemohon -->
    <td class="py-4 px-5 whitespace-nowrap">
        <div class="flex items-center gap-3">
            @if ($item->user?->avatar_url)
                <img src="{{ $item->user->avatar_url }}" alt="" class="w-9 h-9 lg:w-10 lg:h-10 rounded-xl object-cover border border-slate-200 shadow-2xs shrink-0" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
            @endif
            <div class="w-9 h-9 lg:w-10 lg:h-10 rounded-xl bg-teal-600/10 text-teal-700 font-bold text-xs lg:text-sm flex items-center justify-center shrink-0 border border-teal-500/20" style="{{ $item->user?->avatar_url ? 'display:none;' : '' }}">
                {{ $item->user?->initials ?? strtoupper(substr($item->user?->name ?? 'K', 0, 2)) }}
            </div>
            <div class="min-w-0">
                <span class="text-xs lg:text-sm font-bold text-slate-800 block truncate leading-tight">{{ $item->user?->name ?? 'Karyawan MSN' }}</span>
                <span class="text-[11px] lg:text-xs text-slate-500 block leading-tight mt-0.5">{{ $item->user?->employee_code ?: 'KR'.$item->user_id }} &bull; {{ $item->user?->division ?: '-' }}</span>
            </div>
        </div>
    </td>
    @endif

    <!-- Jenis -->
    <td class="py-4 px-5 text-center whitespace-nowrap">
        @if ($item->jenis === 'STOK')
            <span class="inline-flex items-center px-3.5 py-1 rounded-full text-xs lg:text-[13px] font-bold bg-amber-500 text-white shadow-2xs">Stok</span>
        @elseif ($item->jenis === 'DANA')
            <span class="inline-flex items-center px-3.5 py-1 rounded-full text-xs lg:text-[13px] font-bold bg-emerald-500 text-white shadow-2xs">Dana</span>
        @elseif ($item->jenis === 'BELI')
            <span class="inline-flex items-center px-3.5 py-1 rounded-full text-xs lg:text-[13px] font-bold bg-blue-600 text-white shadow-2xs">Beli</span>
        @else
            <span class="inline-flex items-center px-3.5 py-1 rounded-full text-xs lg:text-[13px] font-bold bg-cyan-600 text-white shadow-2xs">Permintaan</span>
        @endif
    </td>

    <!-- Status -->
    <td class="py-4 px-5 text-center whitespace-nowrap" data-status-cell="{{ $item->id }}">
        @if ($isApproved)
            <span class="inline-flex items-center gap-1.5 px-3.5 py-1 rounded-full text-xs lg:text-[13px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                Disetujui
            </span>
        @elseif ($isRejected)
            <span class="inline-flex items-center gap-1.5 px-3.5 py-1 rounded-full text-xs lg:text-[13px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                Ditolak
            </span>
        @else
            <span class="inline-flex items-center gap-1.5 px-3.5 py-1 rounded-full text-xs lg:text-[13px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                Menunggu
            </span>
        @endif
    </td>

    <!-- Aksi -->
    <td class="py-4 px-5 text-center whitespace-nowrap">
        <button type="button"
                @click="openModalWith({{ json_encode($modalData) }})"
                style="background: var(--gomsn-active-bg) !important; color: #ffffff !important;"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl hover:opacity-90 active:scale-[0.98] text-white text-xs lg:text-sm font-bold transition shadow-2xs cursor-pointer group">
            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
            </svg>
            <span>Detail</span>
        </button>
    </td>
</tr>
