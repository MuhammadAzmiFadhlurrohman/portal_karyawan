@php
    $employeeData = [
        'id' => $item->user?->id,
        'name' => $item->user?->name ?? 'Karyawan MSN',
        'username' => $item->user?->username ?? '-',
        'employee_code' => $item->user?->employee_code ?: ('KR' . $item->user_id),
        'nik' => $item->user?->nik ?: '-',
        'division' => $item->user?->division ?: '-',
        'position' => $item->user?->position ?: 'Staf',
        'email' => $item->user?->email ?: '-',
        'phone' => $item->user?->phone ?: '-',
        'join_date' => $item->user?->join_date ? $item->user->join_date->format('d M Y') : '-',
        'avatar_url' => $item->user?->avatar_url,
        'initials' => $item->user?->initials ?? strtoupper(substr($item->user?->name ?? 'U', 0, 1)),
        'bank' => $item->user?->bank ?: '-',
        'no_rekening' => $item->user?->no_rekening ?: '-',
        'atas_nama' => $item->user?->atas_nama ?: '-',
    ];
    $modalData = [
        'id' => $item->id,
        'nomor' => $item->nomor_pengajuan,
        'created_at' => $item->created_at->format('d M Y - H:i') . ' WIB',
        'userName' => $item->user?->name ?? 'Karyawan MSN',
        'userEmployeeCode' => $item->user?->employee_code ?? '',
        'userDivision' => $item->user?->division ?? '-',
        'atasanName' => $item->atasan?->name ?? 'Atasan Langsung',
        'jenis' => strtolower($item->jenis),
        'keperluan' => $item->keperluan ?? '-',
        'totalFormatted' => ($item->jenis === 'STOK' ? 'Stok Gudang' : 'Rp ' . number_format((float) $item->total_nominal, 0, ',', '.')),
        'totalNominal' => (float) $item->total_nominal,
        'status' => $item->status,
        'approveUrl' => route('gomsn.pengajuan.approve-atasan', $item->id),
        'rejectUrl' => route('gomsn.pengajuan.reject', $item->id),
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
        'employee' => $employeeData,
    ];
    $isApprovedStatus = in_array($item->status, ['menunggu_finance', 'menunggu_executive', 'dicairkan', 'menunggu_bukti', 'selesai']);
    $isAdminRole = auth()->user()?->hasRole(['admin', 'super_admin']);
@endphp

<div id="pengajuan-card-{{ $item->id }}" data-pengajuan-row="{{ $item->id }}" class="bg-white rounded-2xl border border-slate-200/90 hover:border-teal-400/80 shadow-2xs hover:shadow-md transition-all duration-200 p-4 flex flex-col justify-between gap-3.5 scroll-mt-28">
    <div class="space-y-3">
        <!-- Top Row: ID + Date & Badges -->
        <div class="flex items-start justify-between gap-2 pb-2.5 border-b border-slate-100">
            <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <button type="button" @click="openDetail({{ json_encode($modalData) }})" class="font-mono font-extrabold text-xs text-[#155E63] hover:text-white bg-teal-50 hover:bg-[#155E63] border border-teal-200/70 px-2 py-0.5 rounded-lg transition cursor-pointer">
                        #{{ $item->id }}
                    </button>
                </div>
                <span class="block text-[11px] text-slate-400 mt-1">
                    {{ $item->created_at->format('d M Y • H:i') }} WIB
                </span>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <!-- Jenis Badge -->
                @if ($item->jenis === 'STOK')
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white shadow-2xs">Stok</span>
                @elseif ($item->jenis === 'DANA')
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500 text-white shadow-2xs">Dana</span>
                @elseif ($item->jenis === 'BELI')
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-600 text-white shadow-2xs">Beli</span>
                @elseif ($item->jenis === 'PERMINTAAN')
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-cyan-600 text-white shadow-2xs">Permintaan</span>
                @else
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white shadow-2xs">Stok</span>
                @endif

                <!-- Status Badge -->
                <div data-status-cell-mobile="{{ $item->id }}">
                    @if ($isAdminRole)
                        @if ($item->status === 'menunggu_atasan')
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                <span>Menunggu Atasan</span>
                            </span>
                        @elseif (in_array($item->status, ['menunggu_finance', 'menunggu_executive'], true))
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-sky-500 animate-pulse"></span>
                                <span>Menunggu Finance</span>
                            </span>
                        @elseif ($item->status === 'ditolak')
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                <span>✕</span>
                                <span>Ditolak</span>
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <span>✓</span>
                                <span>Disetujui</span>
                            </span>
                        @endif
                    @elseif ($isApprovedStatus)
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span>✓</span>
                            <span>Disetujui</span>
                        </span>
                    @elseif ($item->status === 'ditolak')
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            <span>✕</span>
                            <span>Ditolak</span>
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                            <span>Menunggu</span>
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <!-- Applicant Row -->
        <div class="flex items-center justify-between gap-3">
            <button type="button" 
                    @click="openEmployee({{ json_encode($employeeData) }})"
                    class="flex items-center gap-2.5 min-w-0 text-left group cursor-pointer focus:outline-none">
                @if ($item->user?->avatar_url)
                    <img src="{{ $item->user->avatar_url }}" alt="" class="w-9 h-9 rounded-xl object-cover border border-slate-200 shadow-2xs shrink-0 group-hover:ring-2 group-hover:ring-teal-500 transition" onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                @endif
                <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#155E63] to-slate-800 text-white font-bold text-xs flex items-center justify-center shrink-0 shadow-2xs group-hover:ring-2 group-hover:ring-teal-500 transition" style="{{ $item->user?->avatar_url ? 'display:none;' : '' }}">
                    {{ $item->user?->initials ?? substr($item->user?->name ?? 'U', 0, 1) }}
                </div>
                <div class="min-w-0">
                    <p class="font-bold text-slate-900 text-xs truncate group-hover:text-teal-700 transition">{{ $item->user?->name ?? 'Karyawan MSN' }}</p>
                    <p class="text-[11px] text-slate-400 font-mono truncate group-hover:text-slate-500 transition">
                        {{ $item->user?->employee_code ?: '-' }}
                        @if ($item->user?->division)
                            &bull; {{ $item->user->division }}
                        @endif
                    </p>
                </div>
            </button>

            <div class="text-right shrink-0">
                <span class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 block">Nilai</span>
                <span class="text-xs sm:text-sm font-extrabold text-slate-900 font-mono">
                    {{ $item->jenis === 'STOK' ? 'Stok Gudang' : 'Rp ' . number_format((float) $item->total_nominal, 0, ',', '.') }}
                </span>
            </div>
        </div>

        <!-- Keperluan Box -->
        @if ($item->keperluan && $item->keperluan !== '-')
            <div class="rounded-xl bg-slate-50 border border-slate-100 px-3 py-2 text-xs text-slate-600 line-clamp-2">
                {{ $item->keperluan }}
            </div>
        @endif
    </div>

    <!-- Card Action Footer -->
    <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
        <button type="button" 
                @click="openDetail({{ json_encode($modalData) }})"
                style="background: linear-gradient(135deg, #0284C7 0%, #2563EB 100%) !important; color: #ffffff !important;"
                class="hover:opacity-90 text-white font-bold text-xs px-3.5 py-2 rounded-xl shadow-2xs transition inline-flex items-center justify-center gap-1.5 cursor-pointer">
            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
            </svg>
            <span>Detail</span>
        </button>

        <div data-actions-cell-mobile="{{ $item->id }}" class="inline-flex items-center gap-1.5">
            @if ($isAdminRole)
                <a href="{{ route('gomsn.pengajuan.edit', $item->id) }}"
                   class="px-3 py-2 rounded-xl text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-500 hover:text-white transition">
                    Edit
                </a>
                <form method="POST" action="{{ route('gomsn.pengajuan.destroy', $item->id) }}"
                      onsubmit="return confirm('Yakin ingin menghapus pengajuan {{ $item->nomor_pengajuan }}?');"
                      class="inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="px-3 py-2 rounded-xl text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-600 hover:text-white transition cursor-pointer">
                        Hapus
                    </button>
                </form>
            @else
                @if ($item->status === 'menunggu_atasan')
                    <form method="POST" action="{{ route('gomsn.pengajuan.approve-atasan', $item->id) }}" class="inline ajax-approve-form" data-id="{{ $item->id }}">
                        @csrf
                        <button type="submit" 
                                style="background-color: #059669 !important; color: #ffffff !important;"
                                class="hover:opacity-90 text-white font-bold text-xs px-3 py-2 rounded-xl shadow-2xs transition inline-flex items-center gap-1 cursor-pointer">
                            <span>✓</span>
                            <span>Setujui</span>
                        </button>
                    </form>
                    <button type="button" 
                            @click="openReject('{{ route('gomsn.pengajuan.reject', $item->id) }}', '{{ $item->nomor_pengajuan }}')"
                            class="hover:bg-rose-100 text-rose-700 font-bold text-xs px-3 py-2 rounded-xl border border-rose-200 bg-rose-50 transition inline-flex items-center gap-1 cursor-pointer">
                        <span>✕</span>
                        <span>Tolak</span>
                    </button>
                @else
                    <span class="inline-flex items-center gap-1 text-[11px] text-slate-400 font-medium px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-100">
                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        <span>Sudah diproses</span>
                    </span>
                @endif
            @endif
        </div>
    </div>
</div>
