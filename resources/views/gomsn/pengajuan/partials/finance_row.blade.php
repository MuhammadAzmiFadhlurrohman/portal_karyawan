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
                <img src="{{ $item->user->avatar_url }}" alt="" class="w-8 h-8 rounded-xl object-cover border border-slate-200 shadow-2xs shrink-0" style="width: 32px; height: 32px; min-width: 32px; min-height: 32px; object-fit: cover;" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
            @endif
            <div class="w-8 h-8 rounded-xl bg-teal-600/10 text-teal-700 font-bold text-xs flex items-center justify-center shrink-0 border border-teal-500/20" style="width: 32px; height: 32px; min-width: 32px; min-height: 32px; {{ $item->user?->avatar_url ? 'display:none;' : '' }}">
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
        @else
            <span class="font-mono font-bold text-slate-900 text-xs">Rp {{ number_format((float) $item->total_nominal, 0, ',', '.') }}</span>
        @endif
    </td>

    <!-- Status -->
    <td class="py-3.5 px-4 text-center whitespace-nowrap" data-status-cell="{{ $item->id }}">
        @if ($isApproved)
            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                Disetujui
            </span>
        @elseif ($isRejected)
            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                Ditolak
            </span>
        @else
            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                Menunggu
            </span>
        @endif
    </td>

    <!-- Aksi -->
    <td class="py-3.5 px-4 text-center whitespace-nowrap">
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
    </td>
</tr>
