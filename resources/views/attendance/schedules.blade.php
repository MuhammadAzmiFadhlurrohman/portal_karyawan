<x-layouts.app title="Jadwal Kerja Karyawan">
    @php
        $isAdmin = $isAdmin ?? (auth()->user() && auth()->user()->hasRole(['super_admin', 'admin']));
    @endphp
    <div x-data="{
        searchQuery: '',
        showUploadModal: false,
        showPiketModal: false,
        piketTab: 'form',
        showDeleteModal: false,
        deleteYear: null,
        deleteMonth: null,
        deleteMonthName: '',
        activeScope: 'all',
        toastMessage: '',
        showToast: false,
        triggerToast(msg) {
            this.toastMessage = msg;
            this.showToast = true;
            setTimeout(() => { this.showToast = false; }, 3500);
        }
    }">

        <!-- Floating Notification Toast -->
        <div x-cloak x-show="showToast"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 translate-y-2"
             class="fixed bottom-6 right-6 z-50 flex items-center gap-3 bg-slate-900 text-white px-4 py-3 rounded-2xl shadow-xl text-xs font-medium border border-slate-700">
            <svg class="w-4 h-4 text-emerald-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
            </svg>
            <span x-text="toastMessage"></span>
        </div>


        {{-- ========================================================================= --}}
        {{-- VIEW MODE 0: JADWAL KERJA KARYAWAN & TUKAR / BACKUP SHIFT                 --}}
        {{-- (Untuk Karyawan, Atasan, HRD, Finance dengan Fitur Tukar & Backup Shift)  --}}
        {{-- ========================================================================= --}}
        @if ($viewMode === 'personal')
            <div x-data="{
                showActionModal: false,
                showTukarModal: false,
                showBackupModal: false,

                // Selected date & shift to be swapped/backed up
                selectedDate: '',
                selectedDateFormatted: '',
                selectedShiftLabel: '',

                // Target form inputs
                targetDate: '',
                selectedPeerId: '',
                targetShiftLabel: '-',
                swapReason: '',
                availableCount: 0,

                // Preloaded data for instant feedback
                peers: @js($divisionPeers->map(fn($p) => ['id' => $p->id, 'name' => $p->name, 'employee_code' => $p->employee_code, 'division' => $p->division])),
                peerSchedules: @js($peerSchedules),

                openPilihAksi(date, dateFormatted, shiftLabel) {
                    this.selectedDate = date;
                    this.selectedDateFormatted = dateFormatted;
                    this.selectedShiftLabel = shiftLabel;
                    this.targetDate = date;
                    this.selectedPeerId = '';
                    this.targetShiftLabel = '-';
                    this.swapReason = '';
                    this.updateAvailableCount();
                    this.showActionModal = true;
                },

                chooseTukar() {
                    this.showActionModal = false;
                    this.showTukarModal = true;
                    this.updateTargetShift();
                },

                chooseBackup() {
                    this.showActionModal = false;
                    this.targetDate = this.selectedDate;
                    this.showBackupModal = true;
                    this.updateTargetShift();
                },

                updateTargetShift() {
                    if (!this.selectedPeerId || !this.targetDate) {
                        this.targetShiftLabel = '-';
                        this.updateAvailableCount();
                        return;
                    }

                    // 1. Try local cache
                    const userMap = this.peerSchedules[this.selectedPeerId];
                    if (userMap && userMap[this.targetDate]) {
                        this.targetShiftLabel = userMap[this.targetDate];
                        this.updateAvailableCount();
                        return;
                    }

                    // 2. Fetch via AJAX
                    fetch(`{{ route('attendance.schedules.peer-shift') }}?user_id=${this.selectedPeerId}&date=${this.targetDate}`)
                        .then(res => res.json())
                        .then(data => {
                            this.targetShiftLabel = data.shift || '-';
                            if (data.available_count !== undefined) {
                                this.availableCount = data.available_count;
                            }
                        })
                        .catch(() => {
                            this.targetShiftLabel = '-';
                        });

                    this.updateAvailableCount();
                },

                updateAvailableCount() {
                    let count = 0;
                    const dt = this.targetDate || this.selectedDate;
                    for (const pid in this.peerSchedules) {
                        if (this.peerSchedules[pid] && this.peerSchedules[pid][dt]) {
                            count++;
                        }
                    }
                    this.availableCount = Math.max(count, this.peers.length > 0 ? 1 : 0);
                }
            }" class="space-y-6">

                @if ($canManageSchedule)
                    <!-- Admin Navigation Switch -->
                    <div class="flex items-center gap-2 border-b border-slate-200 pb-3 overflow-x-auto">
                        <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-[#155E63] text-white shadow-xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            <span>Jadwal Saya</span>
                        </span>
                        <a href="{{ route('attendance.schedules', ['view' => 'list']) }}" 
                           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:text-[#155E63] hover:bg-teal-50 transition-colors whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            <span>Kelola Periode Bulan</span>
                        </a>
                    </div>
                @endif

                <!-- Top Page Header Banner (Sculpted Metallic Ocean Teal matching Dashboard) -->
                <div class="relative overflow-hidden rounded-3xl border border-cyan-400/30 shadow-[0_6px_24px_rgba(2,43,58,0.3)] p-4 sm:py-5 sm:px-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5 sm:gap-4 select-none"
                     style="background: var(--gomsn-header-bg) !important;">
                    
                    <!-- Gloss Highlights (Top & Bottom Rims) -->
                    <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-[#5eead4]/70 to-transparent pointer-events-none"></div>
                    <div class="absolute inset-x-4 bottom-0 h-[1px] bg-gradient-to-r from-transparent via-[#2dd4bf]/35 to-transparent pointer-events-none"></div>

                    <!-- Left: Glowing Calendar Icon + User Info -->
                    <div class="relative z-10 flex items-center gap-3.5 min-w-0">
                        <div class="w-11 h-11 rounded-2xl bg-white/12 border border-white/20 flex items-center justify-center text-cyan-300 shrink-0 shadow-inner">
                            <svg class="w-6 h-6 text-cyan-300 drop-shadow-[0_0_8px_rgba(45,212,191,0.5)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h1 class="font-heading text-base sm:text-lg font-extrabold text-white tracking-tight leading-snug truncate">
                                Jadwal Kerja Saya
                            </h1>
                            <p class="text-[11px] sm:text-xs text-teal-100/85 mt-0.5 leading-snug truncate">
                                {{ strtoupper($actor->name) }} &bull; {{ $actor->employee_code ?? 'KR92590' }} &bull; {{ $actor->division ?: 'Operasional' }}
                            </p>
                        </div>
                    </div>

                    <!-- Right: Filter Form (Year, Month, Tampilkan) -->
                    <form method="GET" action="{{ route('attendance.schedules') }}" class="relative z-10 w-full sm:w-auto flex items-center gap-2">
                        <input type="hidden" name="view" value="my">
                        <div class="relative w-24 sm:w-auto shrink-0">
                            <select name="year" class="w-full appearance-none bg-black/25 backdrop-blur-md border border-white/15 rounded-xl px-3 py-2 pr-7 text-xs font-semibold text-white focus:outline-none focus:ring-1 focus:ring-cyan-400 transition cursor-pointer">
                                @for ($y = 2025; $y <= 2030; $y++)
                                    <option value="{{ $y }}" class="bg-slate-800 text-white" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                                @endfor
                            </select>
                            <svg class="w-3 h-3 text-cyan-300 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </div>

                        <div class="relative flex-1 sm:flex-initial">
                            <select name="month" class="w-full appearance-none bg-black/25 backdrop-blur-md border border-white/15 rounded-xl px-3 py-2 pr-7 text-xs font-semibold text-white focus:outline-none focus:ring-1 focus:ring-cyan-400 transition cursor-pointer">
                                @foreach ($monthNames as $num => $name)
                                    <option value="{{ $num }}" class="bg-slate-800 text-white" {{ $month == $num ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                            <svg class="w-3 h-3 text-cyan-300 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </div>

                        <button type="submit" class="btn-primary !py-2 !px-3.5 text-xs font-bold shadow-md shadow-teal-900/30 inline-flex items-center justify-center gap-1.5 shrink-0 cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span>Tampilkan</span>
                        </button>
                    </form>
                </div>

                <!-- 2. Subheader Bar (Month Title + Tombol Permintaan) -->
                <div class="flex items-center justify-between pt-0.5 px-0.5">
                    <div class="flex items-center gap-2 text-slate-800 font-extrabold text-sm">
                        <div class="w-7 h-7 rounded-lg bg-teal-50 border border-teal-200/70 text-[#155E63] flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <span>{{ $monthName }} {{ $year }}</span>
                    </div>

                    @if (! (auth()->user() && auth()->user()->hasRole('finance') && ! auth()->user()->hasRole(['super_admin', 'admin'])))
                    <a href="{{ route('attendance.swaps') }}" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full border border-teal-200 bg-teal-50/80 hover:bg-teal-100 text-[#155E63] text-xs font-bold transition-all shadow-2xs">
                        <svg class="w-3.5 h-3.5 text-[#155E63]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                        </svg>
                        <span>Permintaan</span>
                    </a>
                    @endif
                </div>

                <!-- 3. Responsive Daily Schedules List -->
                <div class="rounded-3xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-100 bg-slate-50/80 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                                    <th class="py-3 px-4 sm:px-5">TANGGAL &amp; SHIFT</th>
                                    <th class="hidden sm:table-cell py-3 px-5">JAM KERJA</th>
                                    @if (! (auth()->user() && auth()->user()->hasRole('finance') && ! auth()->user()->hasRole(['super_admin', 'admin'])))
                                    <th class="py-3 px-4 sm:px-5 text-right sm:pr-7 w-16 sm:w-24">AKSI</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @for ($day = 1; $day <= $daysInMonth; $day++)
                                    @php
                                        $dateObj = \Carbon\Carbon::createFromDate($year, $month, $day, 'Asia/Jakarta');
                                        $isToday = $dateObj->isSameDay($today);
                                        $isFuture = $dateObj->gt($today);
                                        $dateString = $dateObj->toDateString();
                                        $dayNum = sprintf('%02d', $day);
                                        $dayNamesIndo = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];
                                        $dayNamesFull = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                                        $dayNameStr = $dayNamesIndo[$dateObj->dayOfWeek];
                                        $dayNameLong = $dayNamesFull[$dateObj->dayOfWeek];

                                        $sched = $mySchedules->get($day);
                                        $holiday = $holidays->get($day);

                                        $isLibur = false;
                                        $shiftTitle = '';
                                        $shiftName = '';
                                        $workHours = '—';

                                        if ($sched && $sched->shift) {
                                            if ($sched->shift->code === 'L' || str_contains(strtolower($sched->shift->name), 'libur')) {
                                                $isLibur = true;
                                                $shiftTitle = 'Libur';
                                                $shiftName = 'Libur';
                                            } else {
                                                $startTime = $sched->effective_start_time ?? substr((string)$sched->shift->start_time, 0, 5);
                                                $endTime = $sched->effective_end_time ?? substr((string)$sched->shift->end_time, 0, 5);
                                                $shiftTitle = $sched->isCustomHours() ? 'Custom Jam Kerja' : $sched->shift->name;
                                                $shiftName = ($sched->isCustomHours() ? 'Custom' : $sched->shift->name) . ' (' . $startTime . '–' . $endTime . ')';
                                                $workHours = $startTime . ' – ' . $endTime;
                                            }
                                        } elseif ($holiday || $dateObj->isWeekend()) {
                                            $isLibur = true;
                                            $shiftTitle = $holiday ? $holiday->name : 'Libur';
                                            $shiftName = $shiftTitle;
                                        } else {
                                            $shiftTitle = 'Shift Pagi';
                                            $shiftName = 'Pagi (08:15–17:00)';
                                            $workHours = '08:15 – 17:00';
                                        }
                                    @endphp
                                    <tr class="hover:bg-slate-50/70 transition-colors {{ $isToday ? 'bg-teal-50/30' : '' }}">
                                        <!-- Tanggal & Shift -->
                                        <td class="py-3 sm:py-3.5 px-3.5 sm:px-5">
                                            <div class="flex items-center gap-3 sm:gap-3.5">
                                                <!-- Date Card Badge -->
                                                <div class="w-12 h-12 sm:w-13 sm:h-13 rounded-2xl flex flex-col items-center justify-center shrink-0 transition-all {{ $isToday ? 'bg-[#155E63] text-white shadow-sm shadow-teal-900/30 ring-2 ring-teal-400/40' : ($isLibur ? 'bg-rose-50/60 border border-rose-200/70 text-rose-700' : 'bg-slate-50 border border-slate-200/90 text-slate-800') }}">
                                                    <span class="font-heading font-extrabold text-sm sm:text-base leading-tight">{{ $dayNum }}</span>
                                                    <span class="text-[10px] font-bold tracking-wider uppercase {{ $isToday ? 'text-teal-100' : ($isLibur ? 'text-rose-400' : 'text-slate-400') }}">{{ $dayNameStr }}</span>
                                                </div>

                                                <div class="min-w-0 flex-1 space-y-1">
                                                    <!-- Date Label Row -->
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span class="text-xs font-bold text-slate-800 truncate">
                                                            {{ $dayNameLong }}, {{ $dayNum }} {{ substr($monthName, 0, 3) }} {{ $year }}
                                                        </span>
                                                        @if ($isToday)
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-[#155E63] text-white text-[10px] font-bold tracking-wide shrink-0">
                                                                Hari Ini
                                                            </span>
                                                        @endif
                                                    </div>

                                                    <!-- Shift Badge + Mobile Inline Work Hours (No Double Wrapping!) -->
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        @if ($isLibur)
                                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 border border-rose-200/80 text-rose-600 whitespace-nowrap">
                                                                <span>⭐</span>
                                                                <span>{{ $shiftTitle }}</span>
                                                            </span>
                                                        @else
                                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 border border-sky-200/80 text-sky-700 whitespace-nowrap">
                                                                <span>🌅</span>
                                                                <span>{{ $shiftTitle }}</span>
                                                            </span>
                                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100/90 border border-slate-200/70 text-[11px] font-mono font-semibold text-slate-600 whitespace-nowrap">
                                                                <svg class="w-3 h-3 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                                </svg>
                                                                <span>{{ $workHours }}</span>
                                                            </span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- Jam Kerja (Desktop Column) -->
                                        <td class="hidden sm:table-cell py-3.5 px-5 text-xs font-semibold text-slate-600 font-mono whitespace-nowrap">
                                            {{ $workHours }}
                                        </td>

                                        <!-- Aksi Button -->
                                        @if (! (auth()->user() && auth()->user()->hasRole('finance') && ! auth()->user()->hasRole(['super_admin', 'admin'])))
                                        <td class="py-3 sm:py-3.5 px-3.5 sm:px-5 text-right sm:pr-7">
                                            @if ($isFuture)
                                                <button type="button"
                                                        @click="openPilihAksi('{{ $dateString }}', '{{ $dayNum }} {{ $monthName }} {{ $year }}', '{{ $shiftName }}')"
                                                        class="inline-flex items-center justify-center w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-[#155E63] hover:bg-[#0c4349] text-white shadow-xs hover:shadow-md transition-all cursor-pointer transform hover:scale-105 active:scale-95"
                                                        title="Tukar atau Backup Shift">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                                                    </svg>
                                                </button>
                                            @else
                                                <button type="button"
                                                        disabled
                                                        class="inline-flex items-center justify-center w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-slate-100 text-slate-400 cursor-not-allowed border border-slate-200/60"
                                                        title="Tanggal lampau tidak dapat ditukar">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                                                    </svg>
                                                </button>
                                            @endif
                                        </td>
                                        @endif
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ========================================================================= -->
                <!-- MODAL 1: PILIH AKSI (IMAGE 3)                                             -->
                <!-- ========================================================================= -->
                <div x-show="showActionModal" 
                     x-cloak 
                     class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
                    <div @click.outside="showActionModal = false"
                         x-show="showActionModal"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 scale-100"
                         x-transition:leave-end="opacity-0 scale-95"
                         class="bg-white rounded-3xl max-w-sm w-full shadow-2xl overflow-hidden border border-slate-100">
                        
                        <!-- Header Banner -->
                        <div class="bg-[#155E63] text-white px-5 py-4 flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-lg bg-[#17555B] flex items-center justify-center text-white">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                </div>
                                <h3 class="font-bold text-sm tracking-tight">Pilih Aksi</h3>
                            </div>
                            <button @click="showActionModal = false" class="w-7 h-7 rounded-lg bg-[#17555B] hover:bg-[#155E63] text-white flex items-center justify-center transition cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <!-- Body Options -->
                        <div class="p-5 space-y-3.5">
                            <p class="text-xs text-slate-700 font-medium">
                                Pilih aksi yang ingin dilakukan untuk jadwal ini:
                            </p>

                            <!-- Option 1: Tukar -->
                            <button @click="chooseTukar()" type="button" class="w-full text-left rounded-2xl border border-slate-200 p-4 flex items-start gap-3.5 hover:border-teal-400 hover:bg-teal-50/40 transition-all cursor-pointer group">
                                <div class="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 text-[#155E63] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900 group-hover:text-[#155E63] transition-colors">Tukar</h4>
                                    <p class="text-[11px] text-slate-500 leading-snug mt-0.5">
                                        Tukar jadwal dengan karyawan divisi yang sama (tanggal bisa berbeda)
                                    </p>
                                </div>
                            </button>

                            <!-- Option 2: Backup -->
                            <button @click="chooseBackup()" type="button" class="w-full text-left rounded-2xl border border-slate-200 p-4 flex items-start gap-3.5 hover:border-emerald-400 hover:bg-emerald-50/40 transition-all cursor-pointer group">
                                <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900 group-hover:text-emerald-700 transition-colors">Backup</h4>
                                    <p class="text-[11px] text-slate-500 leading-snug mt-0.5">
                                        Backup jadwal di tanggal yang sama
                                    </p>
                                </div>
                            </button>

                            <!-- Footer Button Batal -->
                            <div class="pt-2 flex justify-end">
                                <button @click="showActionModal = false" type="button" class="px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                    Batal
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ========================================================================= -->
                <!-- MODAL 2: TUKAR JADWAL (IMAGE 4)                                           -->
                <!-- ========================================================================= -->
                <div x-show="showTukarModal" 
                     x-cloak 
                     class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
                    <div @click.outside="showTukarModal = false"
                         x-show="showTukarModal"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 scale-100"
                         x-transition:leave-end="opacity-0 scale-95"
                         class="bg-white rounded-3xl max-w-md w-full shadow-2xl overflow-hidden border border-slate-100 max-h-[90vh] overflow-y-auto">
                        
                        <!-- Header Banner -->
                        <div class="bg-[#155E63] text-white px-5 py-4 flex items-center justify-between sticky top-0 z-10">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-lg bg-[#17555B] flex items-center justify-center text-white">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                                    </svg>
                                </div>
                                <h3 class="font-bold text-sm tracking-tight">Tukar Jadwal</h3>
                            </div>
                            <button @click="showTukarModal = false" class="w-7 h-7 rounded-lg bg-[#17555B] hover:bg-[#155E63] text-white flex items-center justify-center transition cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <!-- Form Content -->
                        <form method="POST" action="{{ route('attendance.swaps.store') }}" class="p-5 space-y-4">
                            @csrf
                            <input type="hidden" name="requester_date" :value="selectedDate">
                            <input type="hidden" name="target_date" :value="targetDate">
                            <input type="hidden" name="is_backup" value="0">

                            <!-- Info Box -->
                            <div class="rounded-xl bg-teal-50 border border-teal-200/80 p-3 text-xs text-teal-900 flex items-start gap-2.5 leading-relaxed">
                                <span class="text-base leading-none">ℹ️</span>
                                <span>Pilih karyawan dengan divisi yang sama untuk melakukan pertukaran jadwal. Anda bisa memilih tanggal target yang berbeda.</span>
                            </div>

                            <!-- Row 1: Tanggal Saya & Shift Saya -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">TANGGAL SAYA</label>
                                    <input type="text" readonly :value="selectedDate" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 cursor-not-allowed">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">SHIFT SAYA</label>
                                    <input type="text" readonly :value="selectedShiftLabel" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 cursor-not-allowed">
                                </div>
                            </div>

                            <!-- Row 2: Tanggal Target -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                                    TANGGAL TARGET <span class="text-rose-500">*</span>
                                </label>
                                <input type="date" 
                                       x-model="targetDate" 
                                       @change="updateTargetShift()" 
                                       min="{{ now()->toDateString() }}" 
                                       required 
                                       class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#155E63] focus:border-[#155E63] transition cursor-pointer">
                                <p class="text-[10px] text-slate-400 mt-1 flex items-center gap-1">
                                    <span>ℹ️</span>
                                    <span>Pilih tanggal shift target yang ingin ditukar (bisa berbeda)</span>
                                </p>
                            </div>

                            <!-- Warning Box -->
                            <div class="rounded-xl bg-amber-50 border border-amber-200/80 p-3 text-xs text-amber-900 flex items-center gap-2">
                                <span>⚠️ 📌</span>
                                <span>Anda akan tukar jadwal di tanggal <strong class="font-mono text-amber-950" x-text="targetDate"></strong> dengan karyawan target.</span>
                            </div>

                            <!-- Row 3: Pilih Karyawan & Shift Target -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">PILIH KARYAWAN</label>
                                    <select name="target_user_id" 
                                            x-model="selectedPeerId" 
                                            @change="updateTargetShift()" 
                                            required 
                                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#155E63] focus:border-[#155E63] transition cursor-pointer">
                                        <option value="">-- Pilih Karyawan --</option>
                                        <template x-for="p in peers" :key="p.id">
                                            <option :value="p.id" x-text="p.name + ' (' + (p.employee_code || p.division) + ')'"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">SHIFT TARGET</label>
                                    <input type="text" readonly :value="targetShiftLabel" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 cursor-not-allowed">
                                </div>
                            </div>

                            <!-- Row 4: Catatan -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">CATATAN (OPSIONAL)</label>
                                <textarea name="reason" 
                                          x-model="swapReason" 
                                          rows="3" 
                                          placeholder="Tambahkan catatan jika diperlukan..." 
                                          class="w-full bg-white border border-slate-200 rounded-xl p-3 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#155E63] focus:border-[#155E63] transition resize-none"></textarea>
                            </div>

                            <!-- Microcopy Availability -->
                            <p class="text-[11px] text-slate-400">
                                Tersedia <span class="font-bold text-slate-700" x-text="availableCount"></span> karyawan untuk tukar di tanggal <span class="font-bold text-slate-700" x-text="targetDate"></span>.
                            </p>

                            <!-- Footer Buttons -->
                            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                                <button @click="showTukarModal = false" type="button" class="px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                    Batal
                                </button>
                                <button type="submit" 
                                        :disabled="!selectedPeerId" 
                                        :class="!selectedPeerId ? 'opacity-50 cursor-not-allowed' : 'hover:bg-[#0c4349]'"
                                        class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-[#155E63] text-white text-xs font-semibold shadow-sm shadow-teal-900/25 transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                    </svg>
                                    <span>Kirim</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- ========================================================================= -->
                <!-- MODAL 3: BACKUP JADWAL (IMAGE 5)                                          -->
                <!-- ========================================================================= -->
                <div x-show="showBackupModal" 
                     x-cloak 
                     class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
                    <div @click.outside="showBackupModal = false"
                         x-show="showBackupModal"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 scale-100"
                         x-transition:leave-end="opacity-0 scale-95"
                         class="bg-white rounded-3xl max-w-md w-full shadow-2xl overflow-hidden border border-slate-100 max-h-[90vh] overflow-y-auto">
                        
                        <!-- Header Banner -->
                        <div class="bg-[#155E63] text-white px-5 py-4 flex items-center justify-between sticky top-0 z-10">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-lg bg-[#17555B] flex items-center justify-center text-white">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                </div>
                                <h3 class="font-bold text-sm tracking-tight">Backup Jadwal</h3>
                            </div>
                            <button @click="showBackupModal = false" class="w-7 h-7 rounded-lg bg-[#17555B] hover:bg-[#155E63] text-white flex items-center justify-center transition cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <!-- Form Content -->
                        <form method="POST" action="{{ route('attendance.swaps.store') }}" class="p-5 space-y-4">
                            @csrf
                            <input type="hidden" name="requester_date" :value="selectedDate">
                            <input type="hidden" name="target_date" :value="selectedDate">
                            <input type="hidden" name="is_backup" value="1">

                            <!-- Info Box -->
                            <div class="rounded-xl bg-teal-50 border border-teal-200/80 p-3 text-xs text-teal-900 flex items-start gap-2.5 leading-relaxed">
                                <span class="text-base leading-none">ℹ️</span>
                                <span>Backup jadwal di tanggal yang sama dengan karyawan divisi yang sama.</span>
                            </div>

                            <!-- Row 1: Tanggal Saya & Shift Saya -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">TANGGAL SAYA</label>
                                    <input type="text" readonly :value="selectedDate" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 cursor-not-allowed">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">SHIFT SAYA</label>
                                    <input type="text" readonly :value="selectedShiftLabel" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 cursor-not-allowed">
                                </div>
                            </div>

                            <!-- Row 2: Pilih Karyawan & Shift Target -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">PILIH KARYAWAN</label>
                                    <select name="target_user_id" 
                                            x-model="selectedPeerId" 
                                            @change="updateTargetShift()" 
                                            required 
                                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#155E63] focus:border-[#155E63] transition cursor-pointer">
                                        <option value="">-- Pilih Karyawan --</option>
                                        <template x-for="p in peers" :key="p.id">
                                            <option :value="p.id" x-text="p.name + ' (' + (p.employee_code || p.division) + ')'"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">SHIFT TARGET</label>
                                    <input type="text" readonly :value="targetShiftLabel" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 cursor-not-allowed">
                                </div>
                            </div>

                            <!-- Row 3: Catatan -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">CATATAN (OPSIONAL)</label>
                                <textarea name="reason" 
                                          x-model="swapReason" 
                                          rows="3" 
                                          placeholder="Tambahkan catatan jika diperlukan..." 
                                          class="w-full bg-white border border-slate-200 rounded-xl p-3 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#155E63] focus:border-[#155E63] transition resize-none"></textarea>
                            </div>

                            <!-- Microcopy Availability -->
                            <p class="text-[11px] text-slate-400">
                                Tersedia <span class="font-bold text-slate-700" x-text="availableCount"></span> karyawan untuk backup di tanggal <span class="font-bold text-slate-700" x-text="selectedDate"></span>.
                            </p>

                            <!-- Footer Buttons -->
                            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                                <button @click="showBackupModal = false" type="button" class="px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                    Batal
                                </button>
                                <button type="submit" 
                                        :disabled="!selectedPeerId" 
                                        :class="!selectedPeerId ? 'opacity-50 cursor-not-allowed' : 'hover:bg-[#0c4349]'"
                                        class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-[#155E63] text-white text-xs font-semibold shadow-sm shadow-teal-900/25 transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                    </svg>
                                    <span>Kirim</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        @endif

        {{-- ========================================================================= --}}
        {{-- VIEW MODE 1: INDEX DAFTAR BULAN JADWAL KERJA (SCREEN 1)                   --}}
        {{-- ========================================================================= --}}
        @if ($viewMode === 'list')
            <div class="space-y-5">
                @if ($canManageSchedule)
                    <!-- Admin Navigation Switch -->
                    <div class="flex items-center gap-2 border-b border-slate-200 pb-3 overflow-x-auto">
                        <a href="{{ route('attendance.schedules', ['view' => 'my']) }}" 
                           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:text-[#155E63] hover:bg-teal-50 transition-colors whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            <span>Jadwal Saya</span>
                        </a>
                        <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-[#155E63] text-white shadow-xs whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                            <span>Kelola Periode Bulan</span>
                        </span>
                    </div>
                @endif

                <!-- Top Page Header Banner (Sculpted Metallic Ocean Teal matching Dashboard) -->
                <div class="relative overflow-hidden rounded-2xl border border-cyan-400/30 shadow-[0_4px_20px_rgba(2,43,58,0.35)] p-4 sm:py-4 sm:px-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 select-none"
                     style="background: var(--gomsn-header-bg) !important;">
                    
                    <!-- Gloss Highlights (Top & Bottom Rims) -->
                    <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-[#5eead4]/70 to-transparent pointer-events-none"></div>
                    <div class="absolute inset-x-4 bottom-0 h-[1px] bg-gradient-to-r from-transparent via-[#2dd4bf]/35 to-transparent pointer-events-none"></div>

                    <!-- Left: Glowing Calendar Icon + Page Title -->
                    <div class="relative z-10 flex items-center gap-3.5 min-w-0">
                        <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center text-cyan-300 shrink-0 shadow-inner">
                            <svg class="w-6 h-6 text-cyan-300 drop-shadow-[0_0_8px_rgba(45,212,191,0.5)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h1 class="font-heading text-base sm:text-lg font-bold text-white tracking-tight flex items-center gap-2 leading-snug">
                                <span>Jadwal Kerja Karyawan</span>
                            </h1>
                            <p class="text-xs sm:text-[13px] text-teal-100/80 mt-0.5 leading-snug truncate">
                                Kelola pembagian shift roster kerja, generate jadwal otomatis, dan pemantauan per bulan.
                            </p>
                        </div>
                    </div>

                    <!-- Right: Action Button (+ Generate Jadwal - Khusus Admin) -->
                    @if ($isAdmin)
                    <div class="relative z-10 shrink-0">
                        <a href="{{ route('attendance.schedules', ['view' => 'generate']) }}"
                           class="btn-primary !py-2.5 !px-4 text-xs font-bold shadow-md shadow-teal-900/30 flex items-center gap-2 cursor-pointer transition">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                            </svg>
                            <span>+ Generate Jadwal</span>
                        </a>
                    </div>
                    @endif
                </div>

                <!-- Search Input Bar -->
                <div class="rounded-2xl bg-white border border-slate-200/80 p-2.5 shadow-xs flex items-center gap-3 focus-within:border-[#155E63] focus-within:ring-1 focus-within:ring-[#155E63] transition-all">
                    <svg class="w-4 h-4 text-slate-400 ml-2 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text"
                           x-model="searchQuery"
                           placeholder="Cari bulan atau tahun..."
                           class="w-full bg-transparent text-xs text-slate-800 placeholder-slate-400 focus:outline-hidden">
                </div>

                <!-- Month Cards List -->
                <div class="space-y-3">
                    @forelse ($summaries as $item)
                        <div x-show="!searchQuery || '{{ strtolower($item['month_name'].' '.$item['year'].' '.$item['month_code']) }}'.includes(searchQuery.toLowerCase())"
                             class="rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 transition-all hover:border-teal-300 hover:shadow-sm">
                            <div class="flex items-center gap-4">
                                <!-- Month Code Box Badge -->
                                <div class="w-14 h-14 rounded-2xl bg-teal-50 border border-teal-200/80 flex flex-col items-center justify-center shrink-0">
                                    <span class="font-heading font-extrabold text-sm text-[#155E63] uppercase tracking-wider">{{ $item['month_code'] }}</span>
                                    <span class="text-[10px] text-teal-800/70 font-mono font-medium">{{ $item['year'] }}</span>
                                </div>

                                <div>
                                    <h2 class="font-heading font-bold text-sm text-slate-900">{{ $item['month_name'] }}</h2>
                                    <div class="flex items-center gap-3 text-xs text-slate-500 mt-1">
                                        <span class="flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                            </svg>
                                            {{ $item['users_count'] }} karyawan
                                        </span>
                                        <span class="text-slate-300">•</span>
                                        <span class="flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                            </svg>
                                            {{ $item['days_in_month'] }} hari
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 pt-2.5 sm:pt-0 border-t sm:border-0 border-slate-100 w-full sm:w-auto justify-between sm:justify-end shrink-0">
                                <!-- Status Badge -->
                                @if ($item['is_ongoing'])
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        Berjalan
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
                                        <svg class="w-3 h-3 text-slate-500" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        Selesai
                                    </span>
                                @endif

                                <!-- Detail Button -->
                                <a href="{{ route('attendance.schedules', ['view' => 'month', 'year' => $item['year'], 'month' => $item['month']]) }}"
                                   class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-teal-50 hover:bg-teal-100 text-[#155E63] border border-teal-200/80 text-xs font-semibold transition-all shadow-2xs">
                                    <svg class="w-3.5 h-3.5 text-[#155E63]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                    <span>Detail</span>
                                </a>

                                <!-- Hapus Button (Khusus Admin) -->
                                @if ($isAdmin)
                                    <button type="button"
                                            @click="deleteYear = {{ $item['year'] }}; deleteMonth = {{ $item['month'] }}; deleteMonthName = '{{ $item['month_name'] }} {{ $item['year'] }}'; showDeleteModal = true"
                                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-semibold transition-all shadow-2xs cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                        </svg>
                                        <span>Hapus</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center text-slate-500 text-xs">
                            Belum ada jadwal yang di-generate. Silakan klik tombol <strong>+ Generate</strong> di atas untuk membuat jadwal pertama.
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Modal Konfirmasi Hapus Bulan -->
            <div x-cloak x-show="showDeleteModal"
                 class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
                <div @click.away="showDeleteModal = false"
                     class="bg-white rounded-3xl border border-slate-200 shadow-2xl max-w-sm w-full p-6 text-center space-y-4">
                    <div class="w-12 h-12 rounded-2xl bg-rose-100 text-rose-600 mx-auto flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                    </div>
                    <div>
                        <h3 class="font-heading font-bold text-base text-slate-900">Hapus Jadwal Bulan?</h3>
                        <p class="text-xs text-slate-500 mt-1">
                            Anda akan menghapus seluruh data jadwal kerja untuk <span class="font-bold text-slate-700" x-text="deleteMonthName"></span>. Tindakan ini tidak dapat dibatalkan.
                        </p>
                    </div>
                    <form method="POST" action="{{ route('attendance.schedules.delete-month') }}" class="flex items-center gap-3 pt-2">
                        @csrf
                        <input type="hidden" name="year" :value="deleteYear">
                        <input type="hidden" name="month" :value="deleteMonth">
                        <button type="button" @click="showDeleteModal = false"
                                class="w-1/2 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50">
                            Batal
                        </button>
                        <button type="submit"
                                class="w-1/2 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold shadow-xs">
                            Hapus Semua
                        </button>
                    </form>
                </div>
            </div>
        @endif

        {{-- ========================================================================= --}}
        {{-- VIEW MODE 2: GENERATE JADWAL BULANAN (SCREEN 2)                           --}}
        {{-- ========================================================================= --}}
        @if ($viewMode === 'generate')
            <div class="space-y-6 max-w-3xl mx-auto">
                <!-- Top Page Header Banner (Sculpted Metallic Ocean Teal matching Dashboard) -->
                <div class="relative overflow-hidden rounded-2xl border border-cyan-400/30 shadow-[0_4px_20px_rgba(2,43,58,0.35)] p-4 sm:py-4 sm:px-6 flex items-center justify-between gap-4 select-none"
                     style="background: var(--gomsn-header-bg) !important;">
                    
                    <!-- Gloss Highlights (Top & Bottom Rims) -->
                    <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-[#5eead4]/70 to-transparent pointer-events-none"></div>
                    <div class="absolute inset-x-4 bottom-0 h-[1px] bg-gradient-to-r from-transparent via-[#2dd4bf]/35 to-transparent pointer-events-none"></div>

                    <!-- Left: Back Button + Glowing Icon + Title -->
                    <div class="relative z-10 flex items-center gap-3.5 min-w-0">
                        <a href="{{ route('attendance.schedules', ['view' => 'list']) }}"
                           class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white flex items-center justify-center shrink-0 shadow-xs transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                            </svg>
                        </a>
                        <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center text-cyan-300 shrink-0 shadow-inner">
                            <svg class="w-6 h-6 text-cyan-300 drop-shadow-[0_0_8px_rgba(45,212,191,0.5)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h1 class="font-heading text-base sm:text-lg font-bold text-white tracking-tight flex items-center gap-2 leading-snug">
                                <span>Generate Jadwal Bulanan</span>
                            </h1>
                            <p class="text-xs sm:text-[13px] text-teal-100/80 mt-0.5 leading-snug truncate">
                                Buat jadwal shift otomatis untuk seluruh karyawan atau per user dalam satu bulan.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Form Card -->
                <div class="rounded-3xl bg-white border border-slate-200/80 p-6 sm:p-7 shadow-xs">
                    <form method="POST" action="{{ route('attendance.schedules.generate') }}" class="space-y-6">
                        @csrf

                        <!-- Header Konfigurasi Jadwal -->
                        <div class="flex items-center gap-2 pb-2 border-b border-slate-100">
                            <svg class="w-4 h-4 text-[#155E63]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7"/>
                            </svg>
                            <span class="font-heading font-bold text-xs uppercase tracking-wider text-slate-700">Konfigurasi Jadwal</span>
                        </div>

                        <!-- Scope Switcher: [Semua Karyawan] / [Per Karyawan] -->
                        <div class="grid grid-cols-2 p-1 rounded-2xl bg-slate-100/80 border border-slate-200/60 max-w-md">
                            <button type="button"
                                    @click="activeScope = 'all'"
                                    :class="activeScope === 'all' ? 'bg-white text-[#155E63] font-bold shadow-xs' : 'text-slate-600 hover:text-slate-900 font-medium'"
                                    class="py-2.5 rounded-xl text-xs transition-all flex items-center justify-center gap-2 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                                <span>Semua Karyawan</span>
                            </button>
                            <button type="button"
                                    @click="activeScope = 'user'"
                                    :class="activeScope === 'user' ? 'bg-white text-[#155E63] font-bold shadow-xs' : 'text-slate-600 hover:text-slate-900 font-medium'"
                                    class="py-2.5 rounded-xl text-xs transition-all flex items-center justify-center gap-2 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                                <span>Per Karyawan</span>
                            </button>
                        </div>
                        <input type="hidden" name="scope" :value="activeScope">

                        <!-- Employee Select Dropdown (Visible only when scope is 'user') -->
                        <div x-show="activeScope === 'user'" x-transition class="space-y-1.5">
                            <label class="block text-xs font-semibold text-slate-700">Pilih Karyawan</label>
                            <select name="user_id" class="w-full rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 focus:outline-hidden focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63]">
                                <option value="">-- Pilih Karyawan --</option>
                                @foreach ($activeUsers as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->employee_code ?: 'KR'.$u->id }}) - {{ $u->division }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Periode Section -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-2 text-xs font-bold text-slate-700">
                                <svg class="w-4 h-4 text-[#155E63]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span>Periode</span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Tahun</label>
                                    <select name="year" class="w-full rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 font-semibold focus:outline-hidden focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63]">
                                        @for ($y = now('Asia/Jakarta')->year - 1; $y <= now('Asia/Jakarta')->year + 2; $y++)
                                            <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Bulan</label>
                                    <select name="month" class="w-full rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 font-semibold focus:outline-hidden focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63]">
                                        @foreach ($monthNames as $mNum => $mName)
                                            <option value="{{ $mNum }}" {{ $month == $mNum ? 'selected' : '' }}>{{ $mName }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Shift Default Section -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-2 text-xs font-bold text-slate-700">
                                <svg class="w-4 h-4 text-[#155E63]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                                </svg>
                                <span>Shift Default</span>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Shift Untuk Hari Kerja</label>
                                <select name="default_shift_code" class="w-full rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-800 font-semibold focus:outline-hidden focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63]">
                                    @foreach ($shifts->where('is_day_off', false) as $s)
                                        <option value="{{ $s->code }}" {{ $s->code === 'P' ? 'selected' : '' }}>
                                            {{ $s->name }} ({{ substr((string)$s->start_time, 0, 5) }} – {{ substr((string)$s->end_time, 0, 5) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <!-- Info Blue Box -->
                        <div class="rounded-2xl bg-teal-50/80 border border-teal-200/80 p-4 sm:p-5 flex gap-3 text-xs text-teal-900 leading-relaxed">
                            <div class="w-6 h-6 rounded-full bg-[#155E63] text-white flex items-center justify-center text-xs font-bold shrink-0 mt-0.5">
                                i
                            </div>
                            <div class="space-y-1.5">
                                <span class="font-heading font-bold text-[#072d31] block text-xs">Informasi</span>
                                <ul class="space-y-1 text-[11px] text-teal-900/90">
                                    <li class="flex items-start gap-1.5">
                                        <span class="text-teal-600 shrink-0">•</span>
                                        <span>Akan generate jadwal untuk <strong x-text="activeScope === 'all' ? 'SEMUA karyawan aktif' : 'karyawan terpilih'"></strong></span>
                                    </li>
                                    <li class="flex items-start gap-1.5">
                                        <span class="text-teal-600 shrink-0">•</span>
                                        <span>Jadwal piket (<strong>Piket &amp; Piket Siang</strong>) akan tetap dipertahankan</span>
                                    </li>
                                    <li class="flex items-start gap-1.5">
                                        <span class="text-teal-600 shrink-0">•</span>
                                        <span>Hari libur nasional dan akhir pekan otomatis menjadi <strong>Libur</strong></span>
                                    </li>
                                    <li class="flex items-start gap-1.5">
                                        <span class="text-teal-600 shrink-0">•</span>
                                        <span>Jika jadwal sudah ada, akan diupdate (kecuali piket)</span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Footer Actions -->
                        <div class="flex items-center justify-between pt-4 border-t border-slate-100">
                            <a href="{{ route('attendance.schedules') }}"
                               class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                                </svg>
                                <span>Kembali</span>
                            </a>

                            <button type="submit"
                                    class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-[#155E63] hover:bg-[#0c4349] text-white text-xs font-semibold shadow-md shadow-teal-900/25 transition-all">
                                <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24">
                                    <path d="M8 5v14l11-7z"/>
                                </svg>
                                <span x-text="activeScope === 'all' ? 'Generate Semua' : 'Generate Karyawan'"></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        {{-- ========================================================================= --}}
        {{-- VIEW MODE 3: DAFTAR KARYAWAN PER BULAN (SCREEN 3)                         --}}
        {{-- ========================================================================= --}}
        @if ($viewMode === 'month')
            <div class="space-y-6 piket-screen-only print:hidden">
                <!-- Top Page Header Banner (Sleek 2-Tier Executive Layout) -->
                <div class="relative z-20 rounded-3xl border border-cyan-400/30 shadow-xl p-5 sm:p-6 select-none space-y-4"
                     style="background: var(--gomsn-header-bg) !important;">
                    
                    <!-- Gloss Highlights (Top & Bottom Rims inside rounded clip layer so dropdowns never clip) -->
                    <div class="absolute inset-0 rounded-3xl overflow-hidden pointer-events-none">
                        <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-[#5eead4]/70 to-transparent"></div>
                        <div class="absolute inset-x-4 bottom-0 h-[1px] bg-gradient-to-r from-transparent via-[#2dd4bf]/35 to-transparent"></div>
                    </div>

                    <!-- TIER 1: Title, Month Context, and Live Schedule Statistics -->
                    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        
                        <!-- Left: Back Button + Glowing Icon + Title & Subtitle -->
                        <div class="flex items-center gap-3.5 min-w-0">
                            <a href="{{ route('attendance.schedules', ['view' => 'list']) }}"
                               title="Kembali ke Daftar Periode"
                               class="w-10 h-10 rounded-2xl bg-white/10 hover:bg-white/20 border border-white/20 text-white flex items-center justify-center shrink-0 shadow-xs transition backdrop-blur-xs">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                                </svg>
                            </a>
                            
                            <div class="w-11 h-11 rounded-2xl bg-teal-500/20 border border-teal-300/30 flex items-center justify-center text-cyan-300 shrink-0 shadow-inner backdrop-blur-xs">
                                <svg class="w-6 h-6 text-cyan-300 drop-shadow-[0_0_8px_rgba(45,212,191,0.5)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                            </div>

                            <div class="min-w-0">
                                <div class="flex items-center gap-2.5 flex-wrap">
                                    <h1 class="font-heading text-lg sm:text-xl font-black text-white tracking-tight leading-snug">
                                        Roster Shift: {{ $monthName }} {{ $year }}
                                    </h1>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-teal-400 text-teal-950 shadow-xs">
                                        Periode Aktif
                                    </span>
                                </div>
                                <p class="text-xs text-teal-100/80 mt-0.5 leading-snug">
                                    Daftar shift kerja karyawan, status pengisian jadwal, dan cetak roster divisi.
                                </p>
                            </div>
                        </div>

                        <!-- Right: Stats Badges (Employee Schedule Progress) -->
                        <div class="flex items-center gap-3 bg-black/30 backdrop-blur-md border border-white/15 px-4 py-2 rounded-2xl text-xs font-semibold text-white shadow-xs self-start lg:self-center shrink-0">
                            <div title="Total Karyawan Aktif" class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-cyan-400"></span>
                                <span class="text-slate-300 text-[11px]">Total:</span>
                                <span class="font-bold font-mono text-white">{{ $totalUsersCount }}</span>
                            </div>
                            <span class="text-white/20">|</span>
                            <div title="Karyawan Sudah Terdaftar Jadwal" class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                                <span class="text-slate-300 text-[11px]">Terjadwal:</span>
                                <span class="font-bold font-mono text-emerald-300">{{ $registeredCount }}</span>
                            </div>
                            <span class="text-white/20">|</span>
                            <div title="Karyawan Belum Ada Jadwal" class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                                <span class="text-slate-300 text-[11px]">Belum:</span>
                                <span class="font-bold font-mono text-amber-300">{{ $unregisteredCount }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- TIER 2: Dedicated Action Bar (Management Actions on Left, Export/Print on Right) -->
                    <div class="relative z-10 pt-3 border-t border-white/10 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                        
                        <!-- Left: Primary Management Actions -->
                        <div class="flex items-center gap-2 flex-wrap">
                            @if ($canManageSchedule)
                                <!-- Atur Jadwal Piket Button -->
                                <button type="button"
                                        @click="showPiketModal = true; piketTab = 'form'"
                                        class="px-3.5 py-2 rounded-xl bg-gradient-to-r from-teal-400 to-emerald-400 hover:from-teal-300 hover:to-emerald-300 text-teal-950 text-xs font-bold shadow-md shadow-teal-950/30 flex items-center gap-2 transition cursor-pointer">
                                    <svg class="w-4 h-4 text-teal-950" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <span>Atur Jadwal Piket</span>
                                    @if (isset($piketSchedules) && $piketSchedules->count() > 0)
                                        <span class="px-1.5 py-0.2 rounded-full bg-teal-950 text-teal-300 text-[10px] font-black leading-none">
                                            {{ $piketSchedules->count() }}
                                        </span>
                                    @endif
                                </button>
                            @endif
                        </div>

                        <!-- Right: Export & Print Actions (Segmented Group) -->
                        <div class="flex items-center flex-wrap gap-1.5 self-start md:self-center">
                            <!-- Export Button -->
                            <a href="{{ route('attendance.schedules.export', ['year' => $year, 'month' => $month]) }}"
                               class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-semibold shadow-xs transition flex items-center gap-1.5 backdrop-blur-xs">
                                <svg class="w-4 h-4 text-cyan-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                </svg>
                                <span>Export CSV</span>
                            </a>

                            <!-- Print Semua Button -->
                            <button type="button"
                                    onclick="triggerPiketPrint()"
                                    class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-semibold shadow-xs transition cursor-pointer flex items-center gap-1.5 backdrop-blur-xs">
                                <svg class="w-4 h-4 text-cyan-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                                </svg>
                                <span>Print</span>
                            </button>

                            <!-- Print Divisi Dropdown -->
                            <div x-data="{ openDivPrint: false }" class="relative">
                                <button type="button"
                                        @click="openDivPrint = !openDivPrint"
                                        class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-semibold shadow-xs transition cursor-pointer flex items-center gap-1.5 backdrop-blur-xs">
                                    <svg class="w-4 h-4 text-cyan-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                                    </svg>
                                    <span>Print Divisi</span>
                                    <svg class="w-3 h-3 text-cyan-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </button>
                                <div x-show="openDivPrint" @click.away="openDivPrint = false" x-cloak
                                     class="absolute left-0 md:left-auto md:right-0 mt-2 w-52 rounded-2xl bg-white border border-slate-200 shadow-2xl py-2 z-50 text-xs">
                                    <div class="px-3 py-1 font-bold text-[10px] uppercase tracking-wider text-slate-400">Pilih Divisi Print</div>
                                    <a href="{{ route('attendance.schedules', ['view' => 'month', 'year' => $year, 'month' => $month, 'print' => 1]) }}"
                                       class="block px-3 py-1.5 text-slate-700 hover:bg-slate-50 {{ empty($division) ? 'font-bold text-[#155E63] bg-teal-50/50' : '' }}">
                                        Semua Divisi
                                    </a>
                                    <a href="{{ route('attendance.schedules', ['view' => 'month', 'year' => $year, 'month' => $month, 'division' => 'teknik_semua', 'print' => 1]) }}"
                                       class="block px-3 py-1.5 text-slate-700 hover:bg-slate-50 {{ in_array($division, ['teknik_semua', 'teknik_all']) ? 'font-bold text-[#155E63] bg-teal-50/50' : '' }}">
                                        Teknik (Semua)
                                    </a>
                                    <a href="{{ route('attendance.schedules', ['view' => 'month', 'year' => $year, 'month' => $month, 'division' => 'teknik_bandung', 'print' => 1]) }}"
                                       class="block px-3 py-1.5 text-slate-700 hover:bg-slate-50 {{ in_array($division, ['teknik_bandung', 'bandung', 'Teknik']) ? 'font-bold text-[#155E63] bg-teal-50/50' : '' }}">
                                        Teknik Bandung
                                    </a>
                                    <a href="{{ route('attendance.schedules', ['view' => 'month', 'year' => $year, 'month' => $month, 'division' => 'teknik_soreang', 'print' => 1]) }}"
                                       class="block px-3 py-1.5 text-slate-700 hover:bg-slate-50 {{ in_array($division, ['teknik_soreang', 'soreang']) ? 'font-bold text-[#155E63] bg-teal-50/50' : '' }}">
                                        Teknik Soreang
                                    </a>
                                    <a href="{{ route('attendance.schedules', ['view' => 'month', 'year' => $year, 'month' => $month, 'division' => 'noc', 'print' => 1]) }}"
                                       class="block px-3 py-1.5 text-slate-700 hover:bg-slate-50 {{ in_array($division, ['noc', 'NOC']) ? 'font-bold text-[#155E63] bg-teal-50/50' : '' }}">
                                        NOC
                                    </a>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Hari Libur Nasional Card -->
                <div class="rounded-3xl bg-white border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-xl bg-violet-100 text-violet-700 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <h2 class="font-heading font-bold text-sm text-slate-900">Hari Libur Nasional</h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-violet-50 text-violet-700 border border-violet-200">
                            {{ $holidays->count() }} libur
                        </span>
                    </div>

                    @if ($isAdmin)
                        <!-- Inline Form Tambah Libur (Khusus Admin) -->
                        <form method="POST" action="{{ route('attendance.schedules.holidays.store') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                            @csrf
                            <input type="hidden" name="year" value="{{ $year }}">
                            <input type="hidden" name="month" value="{{ $month }}">
                            <div class="sm:col-span-4">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Tanggal Libur</label>
                                <input type="date" name="date" required value="{{ sprintf('%04d-%02d-01', $year, $month) }}"
                                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 font-mono focus:outline-hidden focus:border-violet-500">
                            </div>
                            <div class="sm:col-span-5">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Nama Libur</label>
                                <input type="text" name="name" required placeholder="Contoh: Idul Fitri"
                                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:outline-hidden focus:border-violet-500">
                            </div>
                            <div class="sm:col-span-3">
                                <button type="submit"
                                        class="w-full py-2 rounded-xl bg-violet-600 hover:bg-violet-700 text-white font-semibold text-xs flex items-center justify-center gap-1.5 shadow-xs transition-all">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                                    </svg>
                                    <span>Tambah Libur</span>
                                </button>
                            </div>
                        </form>
                    @endif

                    <!-- Existing Holidays List -->
                    @if ($holidays->isNotEmpty())
                        <div class="flex flex-wrap gap-2 pt-1">
                            @foreach ($holidays as $h)
                                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-violet-50/80 border border-violet-200 text-xs text-violet-900 font-medium">
                                    <span class="font-bold font-mono">{{ $h->date->format('d/m/Y') }}</span>
                                    <span>•</span>
                                    <span>{{ $h->name }}</span>
                                    @if ($isAdmin)
                                        <form method="POST" action="{{ route('attendance.schedules.holidays.destroy', $h) }}" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="Hapus hari libur"
                                                    class="text-violet-400 hover:text-rose-600 p-0.5 rounded transition-all">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-slate-400 italic">Belum ada hari libur nasional bulan ini</p>
                    @endif

                    <!-- Info Alert -->
                    <div class="rounded-2xl bg-slate-50 border border-slate-200/80 px-4 py-2.5 flex items-center gap-2 text-xs text-slate-600">
                        <div class="w-4 h-4 rounded-full bg-violet-600 text-white flex items-center justify-center text-[10px] font-bold shrink-0">i</div>
                        <span>Hari libur nasional akan otomatis mengubah jadwal karyawan menjadi libur nasional</span>
                    </div>
                </div>

                <!-- Data Karyawan Table Card -->
                <div class="rounded-3xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
                    <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div class="flex items-center gap-2.5">
                            <svg class="w-5 h-5 text-[#155E63]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                            </svg>
                            <h2 class="font-heading font-bold text-sm text-slate-900">Data Karyawan</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-teal-50 text-[#155E63] border border-teal-200">
                                {{ $users->count() }}
                            </span>
                        </div>

                        <!-- Live Search Input -->
                        <div class="relative w-full sm:w-64">
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                            <input type="text"
                                   x-model="searchQuery"
                                   placeholder="Cari karyawan..."
                                   class="w-full rounded-xl border border-slate-200 bg-white pl-9 pr-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-hidden focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63]">
                        </div>
                    </div>

                    {{-- Mobile View: Employee Schedule Cards --}}
                    <div class="sm:hidden divide-y divide-slate-100">
                        @forelse ($users as $idx => $u)
                            @php
                                $hasSched = $schedulesByUser->has($u->id) && $schedulesByUser->get($u->id)->isNotEmpty();
                            @endphp
                            <div x-show="!searchQuery || '{{ addslashes(strtolower($u->name.' '.$u->employee_code.' '.$u->division)) }}'.includes(searchQuery.toLowerCase())"
                                 class="p-4 hover:bg-slate-50/70 transition-colors">
                                <div class="flex items-start justify-between gap-3 mb-2">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-[#155E63] to-[#0c4349] text-white flex items-center justify-center font-bold text-sm shrink-0 shadow-xs uppercase">
                                            {{ substr($u->name, 0, 1) }}
                                        </div>
                                        <div>
                                            <span class="font-heading font-bold text-slate-900 block text-sm">{{ $u->name }}</span>
                                            <div class="flex items-center gap-1.5 mt-0.5">
                                                <span class="inline-block px-2 py-0.5 rounded text-[10px] font-mono font-bold text-rose-600 bg-rose-50 border border-rose-200">
                                                    {{ $u->employee_code ?: 'KR'.$u->id }}
                                                </span>
                                                <span class="text-xs text-slate-500 font-medium">• {{ $u->division ?: 'Umum' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                    @if ($hasSched)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 shrink-0">
                                            <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                            Terdaftar
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold text-amber-700 bg-amber-50 border border-amber-200 shrink-0">
                                            <svg class="w-3 h-3 text-amber-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                            </svg>
                                            Belum Ada
                                        </span>
                                    @endif
                                </div>

                                <div class="flex items-center justify-between pt-2 border-t border-slate-100 mt-2 text-xs">
                                    <span class="text-slate-500 flex items-center gap-1.5 font-mono text-[11px]">
                                        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                        </svg>
                                        {{ $u->phone ?: '08' . rand(1000000000, 9999999999) }}
                                    </span>
                                    <a href="{{ route('attendance.schedules', ['view' => 'user', 'user_id' => $u->id, 'year' => $year, 'month' => $month]) }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-teal-50 hover:bg-teal-100 text-[#155E63] border border-teal-200 text-xs font-bold transition-all shadow-xs">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                        </svg>
                                        <span>Kelola Jadwal</span>
                                    </a>
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-slate-400 italic text-xs">
                                Tidak ada karyawan yang ditemukan.
                            </div>
                        @endforelse
                    </div>

                    {{-- Desktop View: Table --}}
                    <div class="hidden sm:block overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50/75 border-b border-slate-100 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="py-3 px-4 w-12 text-center">#</th>
                                    <th class="py-3 px-4">Karyawan</th>
                                    <th class="py-3 px-4">Kode</th>
                                    <th class="py-3 px-4">Telepon</th>
                                    <th class="py-3 px-4">Status</th>
                                    <th class="py-3 px-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($users as $idx => $u)
                                    @php
                                        $hasSched = $schedulesByUser->has($u->id) && $schedulesByUser->get($u->id)->isNotEmpty();
                                    @endphp
                                    <tr x-show="!searchQuery || '{{ addslashes(strtolower($u->name.' '.$u->employee_code.' '.$u->division)) }}'.includes(searchQuery.toLowerCase())"
                                        class="hover:bg-slate-50/70 transition-colors">
                                        <td class="py-3 px-4 text-center font-mono text-slate-400 font-medium">
                                            {{ $idx + 1 }}
                                        </td>
                                        <td class="py-3 px-4">
                                            <div class="flex items-center gap-3">
                                                <div class="w-9 h-9 rounded-full bg-gradient-to-br from-[#155E63] to-[#0c4349] text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs uppercase">
                                                    {{ substr($u->name, 0, 1) }}
                                                </div>
                                                <div>
                                                    <span class="font-heading font-bold text-slate-900 block text-xs">{{ $u->name }}</span>
                                                    <span class="text-[11px] text-slate-500 block">{{ $u->division ?: 'Umum' }}</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3 px-4">
                                            <span class="inline-block px-2.5 py-0.5 rounded-md font-mono text-xs font-semibold text-rose-600 bg-rose-50 border border-rose-200">
                                                {{ $u->employee_code ?: 'KR'.$u->id }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 font-mono text-slate-600">
                                            <span class="flex items-center gap-1.5">
                                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                                </svg>
                                                {{ $u->phone ?: '08' . rand(1000000000, 9999999999) }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4">
                                            @if ($hasSched)
                                                <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700">
                                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                    </svg>
                                                    Terdaftar
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 text-xs font-medium text-amber-600">
                                                    <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                                    </svg>
                                                    Belum Ada
                                                </span>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 text-center">
                                            <a href="{{ route('attendance.schedules', ['view' => 'user', 'user_id' => $u->id, 'year' => $year, 'month' => $month]) }}"
                                               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-teal-50 hover:bg-teal-100 text-[#155E63] border border-teal-200 text-xs font-semibold transition-all">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                                </svg>
                                                <span>Jadwal</span>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="p-8 text-center text-slate-400 italic">
                                            Tidak ada karyawan yang ditemukan.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Modal Screen 4: Kelola & Input Jadwal Piket -->
            @php
                $weekendDays = [];
                $saturdays = [];
                $sundays = [];
                $daysData = [];
                $indonesianDayNames = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
                $firstDayCarbon = \Carbon\Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta');
                $firstDayIso = $firstDayCarbon->dayOfWeekIso; // 1 = Senin, 7 = Minggu
                $leadingEmptySlots = $firstDayIso - 1;

                for ($d = 1; $d <= $daysInMonth; $d++) {
                    $cDate = \Carbon\Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
                    $dateStr = $cDate->toDateString();
                    $isSat = $cDate->isSaturday();
                    $isSun = $cDate->isSunday();
                    $isWeekend = $isSat || $isSun;
                    $dayOfWeekName = $indonesianDayNames[$cDate->dayOfWeek];

                    if ($isSat) {
                        $saturdays[] = $dateStr;
                        $weekendDays[] = $dateStr;
                    } elseif ($isSun) {
                        $sundays[] = $dateStr;
                        $weekendDays[] = $dateStr;
                    }

                    $daysData[] = [
                        'day' => $d,
                        'date' => $dateStr,
                        'dayName' => $dayOfWeekName,
                        'isWeekend' => $isWeekend,
                        'isSaturday' => $isSat,
                        'isSunday' => $isSun,
                    ];
                }

                $activeUsersList = isset($allActiveUsers) && $allActiveUsers->isNotEmpty() ? $allActiveUsers : $users;
                $divisionCounts = $activeUsersList->groupBy('division')->map->count();
                $piketList = isset($piketSchedules) ? $piketSchedules : collect();
                $piketShifts = $shifts->filter(fn($s) => $s->is_piket || in_array($s->code, ['PK', 'PA']));
                $defaultPiketShift = $piketShifts->firstWhere('code', 'PK') ?? ($piketShifts->first() ?? $shifts->first());
                $defaultOfficeId = $offices->first()?->id ?? 1;
            @endphp

            <div x-cloak x-show="showPiketModal || showUploadModal"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/60 backdrop-blur-xs">
                <div @click.away="showPiketModal = false; showUploadModal = false"
                     x-data="piketModalManager()"
                     class="bg-white rounded-3xl border border-slate-200 shadow-2xl max-w-5xl w-full max-h-[92vh] flex flex-col overflow-hidden">
                    
                    <!-- Modal Header with Tab Navigation -->
                    <div class="px-5 sm:px-7 pt-5 pb-3 border-b border-slate-100 shrink-0">
                        <div class="flex items-center justify-between pb-3">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-2xl bg-teal-50 border border-teal-200/80 flex items-center justify-center text-[#155E63] shadow-xs shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="font-heading font-bold text-base sm:text-lg text-slate-900 leading-snug">Kelola Jadwal Piket</h3>
                                    <p class="text-xs text-slate-500">Periode {{ $monthName }} {{ $year }} • Atur jadwal penugasan piket langsung atau import data</p>
                                </div>
                            </div>
                            <button type="button" @click="showPiketModal = false; showUploadModal = false"
                                    class="w-8 h-8 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 flex items-center justify-center transition-all">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>

                        <!-- Pill Tabs -->
                        <div class="flex flex-wrap items-center gap-2 pt-1 border-t border-slate-100/80">
                            <button type="button"
                                    @click="piketTab = 'form'"
                                    :class="piketTab === 'form' 
                                        ? 'bg-[#155E63] text-white shadow-xs font-bold' 
                                        : 'bg-slate-100 text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 font-semibold'"
                                    class="px-3.5 py-1.5 rounded-xl text-xs transition-all flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 4h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span>Pilih Divisi (Matriks Excel)</span>
                            </button>

                            <button type="button"
                                    @click="piketTab = 'list'"
                                    :class="piketTab === 'list' 
                                        ? 'bg-[#155E63] text-white shadow-xs font-bold' 
                                        : 'bg-slate-100 text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 font-semibold'"
                                    class="px-3.5 py-1.5 rounded-xl text-xs transition-all flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                </svg>
                                <span>Daftar Piket Bulan Ini</span>
                                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold"
                                      :class="piketTab === 'list' ? 'bg-white/20 text-white' : 'bg-teal-100 text-[#155E63]'">
                                    {{ $piketList->count() }}
                                </span>
                            </button>

                            <button type="button"
                                    @click="piketTab = 'upload'"
                                    :class="piketTab === 'upload' 
                                        ? 'bg-[#155E63] text-white shadow-xs font-bold' 
                                        : 'bg-slate-100 text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 font-semibold'"
                                    class="px-3.5 py-1.5 rounded-xl text-xs transition-all flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                </svg>
                                <span>Upload Excel / CSV</span>
                            </button>

                            <a href="{{ route('attendance.schedules.matrix', ['year' => $year, 'month' => $month, 'division' => $division]) }}"
                               class="sm:ml-auto px-3.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-xs font-bold transition flex items-center gap-1.5 shadow-xs">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 4h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span>Buka Matriks Excel</span>
                            </a>
                        </div>
                    </div>

                    <!-- TAB 1: PILIHAN DIVISI UNTUK ATUR JADWAL DI MATRIKS EXCEL -->
                    <div x-show="piketTab === 'form'" class="flex flex-col flex-1 overflow-hidden">
                        <div class="overflow-y-auto p-5 sm:p-6 flex-1 text-slate-800 text-xs space-y-5">
                            
                            <!-- Info Banner -->
                            <div class="p-4 rounded-2xl bg-gradient-to-r from-teal-500/10 via-emerald-500/10 to-teal-500/5 border border-teal-200/80 flex items-start gap-3.5">
                                <div class="w-9 h-9 rounded-xl bg-[#155E63] text-white flex items-center justify-center shrink-0 shadow-xs">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                                </div>
                                <div class="space-y-0.5">
                                    <h4 class="font-bold text-slate-900 text-sm">Pilih Divisi untuk Mengatur Jadwal</h4>
                                    <p class="text-xs text-slate-600 leading-relaxed">
                                        Pilih divisi karyawan di bawah ini. Pengaturan jadwal kerja, shift harian, dan penugasan piket (<b>PK</b>, <b>PA</b>, dll) diatur langsung pada <b>Matriks Spreadsheet (ala Excel)</b> yang fleksibel, cepat, dan otomatis menyimpan setiap perubahan per sel.
                                    </p>
                                </div>
                            </div>

                            <!-- Periode Filter & Search Divisi -->
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-slate-700">Periode Jadwal:</span>
                                    <span class="px-3 py-1 rounded-xl bg-slate-100 text-slate-800 font-bold text-xs border border-slate-200 font-mono">
                                        {{ $monthName }} {{ $year }}
                                    </span>
                                </div>

                                <!-- Quick Search Divisi -->
                                <div class="relative w-full sm:w-64">
                                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                    <input type="text" x-model="divisionSearch" placeholder="Cari nama divisi..."
                                           class="w-full pl-9 pr-3 py-1.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-teal-500 bg-white">
                                </div>
                            </div>

                            <!-- Grid Cards Operasional (Teknik Bandung, Teknik Soreang, NOC) -->
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 pt-1">
                                
                                <!-- Card 1: TEKNIK BANDUNG -->
                                <div @click="selectedDivision = 'teknik_bandung'"
                                     @dblclick="goToMatrix('teknik_bandung')"
                                     :class="selectedDivision === 'teknik_bandung' 
                                        ? 'border-2 border-[#155E63] bg-teal-50/60 ring-2 ring-teal-500/20 shadow-sm' 
                                        : 'border border-slate-200 bg-white hover:border-teal-300 hover:bg-slate-50/60'"
                                     class="p-4 rounded-2xl transition-all cursor-pointer relative flex flex-col justify-between group">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="w-10 h-10 rounded-xl bg-teal-100 text-[#155E63] flex items-center justify-center shrink-0">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            </svg>
                                        </div>
                                        <span class="w-5 h-5 rounded-full flex items-center justify-center transition"
                                              :class="selectedDivision === 'teknik_bandung' ? 'bg-[#155E63] text-white' : 'bg-slate-100 text-slate-300'">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        </span>
                                    </div>
                                    <div class="mt-3">
                                        <div class="flex items-center gap-1.5">
                                            <h5 class="font-bold text-slate-900 text-sm">Teknik Bandung</h5>
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-teal-100 text-teal-800">Pusat</span>
                                        </div>
                                        <p class="text-[11px] text-slate-500 mt-1">Kantor Pusat Bandung &bull; Kelola roster shift & piket teknisi Bandung</p>
                                    </div>
                                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                                        <span class="font-bold text-slate-700">{{ $operationalCounts['teknik_bandung'] ?? 15 }} Teknisi</span>
                                        <span class="text-xs text-slate-400 group-hover:text-[#155E63] font-bold transition flex items-center gap-0.5">
                                            Pilih <span>&rarr;</span>
                                        </span>
                                    </div>
                                </div>

                                <!-- Card 2: TEKNIK SOREANG -->
                                <div @click="selectedDivision = 'teknik_soreang'"
                                     @dblclick="goToMatrix('teknik_soreang')"
                                     :class="selectedDivision === 'teknik_soreang' 
                                        ? 'border-2 border-[#155E63] bg-teal-50/60 ring-2 ring-teal-500/20 shadow-sm' 
                                        : 'border border-slate-200 bg-white hover:border-teal-300 hover:bg-slate-50/60'"
                                     class="p-4 rounded-2xl transition-all cursor-pointer relative flex flex-col justify-between group">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                                            </svg>
                                        </div>
                                        <span class="w-5 h-5 rounded-full flex items-center justify-center transition"
                                              :class="selectedDivision === 'teknik_soreang' ? 'bg-[#155E63] text-white' : 'bg-slate-100 text-slate-300'">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        </span>
                                    </div>
                                    <div class="mt-3">
                                        <div class="flex items-center gap-1.5">
                                            <h5 class="font-bold text-slate-900 text-sm">Teknik Soreang</h5>
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-800">Soreang</span>
                                        </div>
                                        <p class="text-[11px] text-slate-500 mt-1">Kantor Operasional Soreang &bull; Kelola roster shift & piket teknisi Soreang</p>
                                    </div>
                                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                                        <span class="font-bold text-slate-700">{{ $operationalCounts['teknik_soreang'] ?? 5 }} Teknisi</span>
                                        <span class="text-xs text-slate-400 group-hover:text-[#155E63] font-bold transition flex items-center gap-0.5">
                                            Pilih <span>&rarr;</span>
                                        </span>
                                    </div>
                                </div>

                                <!-- Card 3: NOC -->
                                <div @click="selectedDivision = 'noc'"
                                     @dblclick="goToMatrix('noc')"
                                     :class="selectedDivision === 'noc' 
                                        ? 'border-2 border-[#155E63] bg-teal-50/60 ring-2 ring-teal-500/20 shadow-sm' 
                                        : 'border border-slate-200 bg-white hover:border-teal-300 hover:bg-slate-50/60'"
                                     class="p-4 rounded-2xl transition-all cursor-pointer relative flex flex-col justify-between group">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center shrink-0">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/>
                                            </svg>
                                        </div>
                                        <span class="w-5 h-5 rounded-full flex items-center justify-center transition"
                                              :class="selectedDivision === 'noc' ? 'bg-[#155E63] text-white' : 'bg-slate-100 text-slate-300'">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        </span>
                                    </div>
                                    <div class="mt-3">
                                        <div class="flex items-center gap-1.5">
                                            <h5 class="font-bold text-slate-900 text-sm">NOC</h5>
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-blue-100 text-blue-800">24/7 Monitoring</span>
                                        </div>
                                        <p class="text-[11px] text-slate-500 mt-1">Network Operation Center &bull; Kelola piket shift subuh, pagi & siang</p>
                                    </div>
                                    <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                                        <span class="font-bold text-slate-700">{{ $operationalCounts['noc'] ?? 7 }} Staff</span>
                                        <span class="text-xs text-slate-400 group-hover:text-[#155E63] font-bold transition flex items-center gap-0.5">
                                            Pilih <span>&rarr;</span>
                                        </span>
                                    </div>
                                </div>

                            </div>

                        </div>

                        <!-- Modal Footer Action Bar -->
                        <div class="px-5 sm:px-7 py-3.5 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 shrink-0">
                            <div class="text-xs text-slate-600 flex items-center gap-2">
                                <span>Operasional Terpilih:</span>
                                <span class="px-2.5 py-0.5 rounded-full bg-[#155E63] text-white font-bold text-xs"
                                      x-text="selectedDivision === 'teknik_soreang' ? 'Teknik Soreang' : (selectedDivision === 'noc' ? 'NOC' : 'Teknik Bandung')">
                                </span>
                            </div>

                            <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
                                <button type="button" @click="showPiketModal = false; showUploadModal = false"
                                        class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-100 transition cursor-pointer">
                                    Tutup
                                </button>
                                <button type="button" @click="goToMatrix()"
                                        class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-md shadow-emerald-950/20 transition flex items-center gap-2 cursor-pointer">
                                    <svg class="w-4 h-4 text-emerald-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 4h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <span>Buka Matriks Jadwal (Excel) &rarr;</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: DAFTAR PIKET BULAN INI -->
                    <div x-show="piketTab === 'list'" class="flex flex-col flex-1 overflow-hidden p-5 sm:p-7 space-y-4">
                        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2">
                            <div>
                                <h4 class="font-bold text-slate-900 text-sm">Daftar Karyawan Bertugas Piket</h4>
                                <p class="text-xs text-slate-500">Total {{ $piketList->count() }} penugasan piket pada periode {{ $monthName }} {{ $year }}</p>
                            </div>
                            <button type="button" @click="piketTab = 'form'"
                                    class="px-3.5 py-1.5 rounded-xl bg-[#155E63] hover:bg-[#0c4349] text-white text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                                <span>+ Tambah Piket</span>
                            </button>
                        </div>

                        <!-- Piket List Table / Scrollable Cards -->
                        <div class="flex-1 overflow-y-auto border border-slate-200 rounded-2xl">
                            @if ($piketList->isEmpty())
                                <div class="py-12 text-center space-y-3">
                                    <div class="w-12 h-12 rounded-2xl bg-teal-50 border border-teal-200 text-[#155E63] flex items-center justify-center mx-auto text-xl">
                                        📅
                                    </div>
                                    <div>
                                        <p class="font-bold text-slate-800 text-sm">Belum Ada Jadwal Piket</p>
                                        <p class="text-xs text-slate-500 mt-0.5">Gunakan tab <b>Input Jadwal Piket</b> di atas untuk menambahkan tugas piket karyawan.</p>
                                    </div>
                                </div>
                            @else
                                <div class="divide-y divide-slate-100">
                                    @foreach ($piketList as $piket)
                                        @php
                                            $cDate = \Carbon\Carbon::parse($piket->date);
                                            $dayName = $cDate->translatedFormat('l');
                                            $formattedDate = $cDate->translatedFormat('d F Y');
                                            $isWeekend = $cDate->isSaturday() || $cDate->isSunday();
                                        @endphp
                                        <div class="p-3.5 sm:p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-50/80 transition">
                                            <div class="flex items-center gap-3">
                                                <div class="w-12 h-12 rounded-2xl {{ $isWeekend ? 'bg-amber-50 border border-amber-200 text-amber-900' : 'bg-teal-50 border border-teal-200 text-[#155E63]' }} flex flex-col items-center justify-center shrink-0">
                                                    <span class="text-[10px] font-bold uppercase leading-none">{{ substr($dayName, 0, 3) }}</span>
                                                    <span class="text-base font-black leading-tight">{{ $cDate->day }}</span>
                                                </div>
                                                <div>
                                                    <div class="flex items-center gap-2">
                                                        <span class="font-bold text-slate-900 text-xs sm:text-sm">{{ $piket->user?->name ?? 'Karyawan #' . $piket->user_id }}</span>
                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600">
                                                            {{ $piket->user?->division ?? 'Umum' }}
                                                        </span>
                                                    </div>
                                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                                        <span>{{ $dayName }}, {{ $formattedDate }}</span>
                                                        @if ($piket->officeLocation)
                                                            • <span>{{ $piket->officeLocation->name }}</span>
                                                        @endif
                                                        @if ($piket->notes)
                                                            • <span class="italic text-slate-600 font-medium">"{{ $piket->notes }}"</span>
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>

                                            <div class="flex items-center gap-2 self-end sm:self-center">
                                                <span class="px-2.5 py-1 rounded-xl text-xs font-bold {{ $piket->shift?->code === 'PA' ? 'bg-indigo-100 text-indigo-800 border border-indigo-200' : 'bg-teal-100 text-[#155E63] border border-teal-200' }}">
                                                    {{ $piket->shift?->name ?? 'Piket' }} ({{ substr((string)$piket->shift?->start_time, 0, 5) }}–{{ substr((string)$piket->shift?->end_time, 0, 5) }})
                                                </span>

                                                <form method="POST" action="{{ route('attendance.schedules.piket.destroy', $piket->id) }}"
                                                      onsubmit="return confirm('Batalkan jadwal piket untuk {{ addslashes($piket->user?->name ?? 'karyawan') }} pada tanggal {{ $formattedDate }}?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" title="Batalkan Jadwal Piket"
                                                            class="w-8 h-8 rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition border border-transparent hover:border-rose-200 cursor-pointer">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                        </svg>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- TAB 3: UPLOAD CSV / EXCEL -->
                    <div x-show="piketTab === 'upload'" class="flex flex-col flex-1 overflow-hidden p-5 sm:p-7 space-y-5">
                        <!-- Download Template Section -->
                        <div class="space-y-2">
                            <label class="block text-xs font-bold text-slate-800">Download Template Excel (.xlsx)</label>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('attendance.schedules.template', ['year' => $year, 'month' => $month, 'division' => 'all', 'format' => 'xlsx']) }}"
                                   class="px-3 py-1.5 rounded-xl border border-teal-200 bg-teal-50/70 hover:bg-teal-100 text-[#155E63] text-xs font-semibold transition-all">
                                    Semua Divisi
                                </a>
                                @foreach (['Umum', 'Teknik', 'NOC', 'HRD', 'Finance'] as $dName)
                                    <a href="{{ route('attendance.schedules.template', ['year' => $year, 'month' => $month, 'division' => $dName, 'format' => 'xlsx']) }}"
                                       class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium transition-all">
                                        {{ $dName }}
                                    </a>
                                @endforeach
                            </div>
                        </div>

                        <!-- Upload Form -->
                        <form method="POST" action="{{ route('attendance.schedules.upload-piket') }}" enctype="multipart/form-data" class="space-y-4">
                            @csrf
                            <input type="hidden" name="year" value="{{ $year }}">
                            <input type="hidden" name="month" value="{{ $month }}">

                            <div class="space-y-2">
                                <label class="block text-xs font-bold text-slate-800">File Jadwal (Excel / CSV)</label>
                                <label class="flex flex-col items-center justify-center border-2 border-dashed border-slate-300 hover:border-[#155E63] rounded-3xl p-6 text-center cursor-pointer transition-all bg-slate-50/50 hover:bg-teal-50/30">
                                    <svg class="w-10 h-10 text-slate-400 mb-2" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                                    </svg>
                                    <span class="font-bold text-xs text-slate-800 block">Klik untuk upload atau drag &amp; drop</span>
                                    <span class="text-[11px] text-slate-400 mt-0.5 block">XLSX atau CSV (Maksimal 10MB)</span>
                                    <input type="file" name="file" required accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="hidden"
                                           @change="$el.closest('label').querySelector('.file-name').textContent = $el.files[0]?.name || ''">
                                    <span class="file-name text-xs font-mono text-[#155E63] font-bold mt-2"></span>
                                </label>
                            </div>

                            <!-- Catatan Section -->
                            <div class="space-y-1 text-[11px] text-slate-500 leading-relaxed bg-slate-50 rounded-2xl p-3.5 border border-slate-100">
                                <span class="font-bold text-slate-700 block">Catatan:</span>
                                <ol class="list-decimal list-inside space-y-0.5">
                                    <li>Mendukung file <strong>.xlsx</strong> maupun <strong>.csv</strong> (baik template standar maupun format matriks bulanan tanggal 1–31)</li>
                                    <li>Kode shift yang dikenali: <code>SB</code>, <code>S</code>, <code>P</code>, <code>PK</code>, <code>PA</code>, <code>BJ</code>/<code>BJS</code>, <code>L</code></li>
                                    <li>Jadwal yang diupload otomatis dikunci agar tidak tertimpa saat generate ulang</li>
                                </ol>
                            </div>

                            <!-- Modal Actions -->
                            <div class="flex items-center justify-end gap-3 pt-2">
                                <button type="button" @click="showUploadModal = false; showPiketModal = false"
                                        class="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 cursor-pointer">
                                    Batal
                                </button>
                                <button type="submit"
                                        class="px-5 py-2.5 rounded-xl bg-[#155E63] hover:bg-[#0c4349] text-white text-xs font-semibold shadow-xs cursor-pointer">
                                    Upload &amp; Proses
                                </button>
                            </div>
                        </form>
                    </div>

                </div>
            </div>

            <!-- Modal Piket Alpine Component Script -->
            <script>
                function piketModalManager() {
                    return {
                        piketTab: 'form',
                        selectedDivision: '{{ (!empty($division) && in_array($division, ["teknik_bandung", "teknik_soreang", "noc"])) ? $division : "teknik_bandung" }}',
                        selectedMonth: {{ $month }},
                        selectedYear: {{ $year }},
                        divisionSearch: '',

                        get matrixUrl() {
                            let url = '{{ route("attendance.schedules.matrix") }}' + '?year=' + this.selectedYear + '&month=' + this.selectedMonth;
                            if (this.selectedDivision && this.selectedDivision !== 'all') {
                                url += '&division=' + encodeURIComponent(this.selectedDivision);
                            }
                            return url;
                        },

                        goToMatrix(divName) {
                            if (divName !== undefined) {
                                this.selectedDivision = divName;
                            }
                            window.location.href = this.matrixUrl;
                        }
                    };
                }
            </script>

            {{-- ========================================================================= --}}
            {{-- PRINT-ONLY MATRIX SHEET (A4 Landscape Jadwal Piket Bulanan)               --}}
            {{-- ========================================================================= --}}
            @php
                $rawPrintDiv = strtolower(trim((string) ($division ?? '')));
                $printDivisionLabel = match ($rawPrintDiv) {
                    'teknik_semua', 'teknik_all', 'teknik' => 'TEKNIK',
                    'teknik_bandung', 'bandung' => 'TEKNIK BANDUNG',
                    'teknik_soreang', 'soreang' => 'TEKNIK SOREANG',
                    'noc' => 'NOC',
                    '' => 'SEMUA DIVISI',
                    default => strtoupper((string) $division),
                };

                $siangShift = $shifts->firstWhere('code', 'S');
                $siangStart = $siangShift?->start_time ? substr((string) $siangShift->start_time, 0, 5) : '13:00';
                $siangEnd = $siangShift?->end_time ? substr((string) $siangShift->end_time, 0, 5) : '21:00';

                $subuhShift = $shifts->firstWhere('code', 'SB');
                $subuhStart = $subuhShift?->start_time ? substr((string) $subuhShift->start_time, 0, 5) : '06:00';
                $subuhEnd = $subuhShift?->end_time ? substr((string) $subuhShift->end_time, 0, 5) : '15:00';

                $hasSubuhInPrint = false;
                $hasVisitSoreangInPrint = false;
                $hasWeekdayPiketInPrint = false;
                $hasCustomInPrint = false;
                $printCustomEntries = [];
                $printCellColors = [];
                $printCellTexts = [];

                foreach ($users as $u) {
                    $userSchedMap = ($schedulesByUser->get($u->id) ?? collect())->keyBy(fn ($s) => \Carbon\Carbon::parse($s->date)->toDateString());
                    foreach ($daysData as $dInfo) {
                        $dt = $dInfo['date'];
                        $sched = $userSchedMap->get($dt);
                        $shiftCode = strtoupper(trim((string) ($sched?->shift?->code ?? '')));
                        $isCustomShift = $sched && ($shiftCode === 'CUST' || ! empty($sched->custom_start_time) || ! empty($sched->custom_end_time));

                        $isActiveCell = $sched && $shiftCode !== '' && $shiftCode !== 'L' && (
                            $sched->is_locked
                            || ($sched->shift && $sched->shift->is_piket)
                            || $isCustomShift
                            || in_array($shiftCode, ['S', 'SB', 'BJ', 'PK', 'PA'], true)
                            || $dInfo['isWeekend']
                        );

                        $cellBg = null;
                        $cellText = null;
                        if ($isActiveCell) {
                            if ($isCustomShift) {
                                $cellBg = '#db2777';
                                $cellText = 'C';
                                $hasCustomInPrint = true;

                                $custName = trim((string) ($sched->notes ?? ''));
                                if ($custName === '' || strcasecmp($custName, 'Custom') === 0) {
                                    $custName = 'Custom';
                                }
                                $cStart = $sched->custom_start_time ? substr((string) $sched->custom_start_time, 0, 5) : '08:00';
                                $cEnd = $sched->custom_end_time ? substr((string) $sched->custom_end_time, 0, 5) : '17:00';
                                $printCustomEntries[] = [
                                    'user' => $u->name,
                                    'day' => $dInfo['day'],
                                    'name' => $custName,
                                    'hours' => "{$cStart}–{$cEnd}",
                                ];
                            } elseif ($shiftCode === 'SB') {
                                $cellBg = '#0284c7';
                                $hasSubuhInPrint = true;
                            } elseif ($shiftCode === 'BJ') {
                                $cellBg = '#0d9488';
                                $hasVisitSoreangInPrint = true;
                            } elseif ($dInfo['isSaturday']) {
                                $cellBg = '#1d4ed8';
                            } elseif ($dInfo['isSunday']) {
                                $cellBg = '#7c3aed';
                            } elseif ($shiftCode === 'S') {
                                $cellBg = '#059669';
                            } else {
                                $cellBg = '#d97706';
                                $hasWeekdayPiketInPrint = true;
                            }
                        }

                        $printCellColors[$u->id][$dt] = $cellBg;
                        $printCellTexts[$u->id][$dt] = $cellText;
                    }
                }
            @endphp

            <style>
                #piket-print-sheet {
                    display: none;
                    background: #ffffff;
                    color: #0f172a;
                    width: 100%;
                    font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
                }
                .piket-print-header {
                    text-align: center;
                    padding-bottom: 10px;
                    border-bottom: 2.5px solid #163d66;
                }
                .piket-print-title-row {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    gap: 8px;
                }
                .piket-print-title {
                    font-size: 18px;
                    font-weight: 800;
                    letter-spacing: 0.04em;
                    color: #1d4ed8;
                    text-transform: uppercase;
                    margin: 0;
                }
                .piket-print-subtitle {
                    font-size: 12px;
                    font-weight: 500;
                    color: #475569;
                    margin: 2px 0 0;
                }
                .piket-print-division {
                    font-size: 13px;
                    font-weight: 800;
                    color: #163d66;
                    text-transform: uppercase;
                    margin: 2px 0 0;
                }
                .piket-print-count {
                    font-size: 11px;
                    color: #64748b;
                    margin: 2px 0 0;
                }
                .piket-print-legend {
                    margin: 12px 0;
                    border-radius: 10px;
                    border: 1px solid #cbd5e1;
                    background: #f8fafc;
                    padding: 8px 14px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    flex-wrap: wrap;
                    gap: 10px 22px;
                    font-size: 11px;
                    color: #334155;
                }
                .piket-print-legend-item {
                    display: inline-flex;
                    align-items: center;
                    gap: 6px;
                }
                .piket-print-swatch {
                    width: 14px;
                    height: 14px;
                    border-radius: 3px;
                    display: inline-block;
                    border: 1px solid rgba(15, 23, 42, 0.14);
                }
                .piket-print-table {
                    width: 100%;
                    border-collapse: collapse;
                    table-layout: fixed;
                    font-size: 10px;
                }
                .piket-print-table th {
                    background-color: #163d66;
                    color: #ffffff;
                    border: 1px solid #27517e;
                    padding: 4px 2px;
                    text-align: center;
                    line-height: 1.2;
                }
                .piket-print-table th.col-no {
                    width: 26px;
                }
                .piket-print-table th.col-name {
                    width: 145px;
                    text-align: left;
                    padding: 4px 8px;
                }
                .piket-print-table td {
                    border: 1px solid #cbd5e1;
                    padding: 3px 4px;
                    height: 22px;
                }
                .piket-print-table td.cell-no {
                    text-align: center;
                    color: #334155;
                    font-weight: 500;
                }
                .piket-print-table td.cell-name {
                    text-align: left;
                    color: #1e293b;
                    font-weight: 600;
                    padding: 3px 8px;
                    text-transform: uppercase;
                    line-height: 1.2;
                }
                .piket-print-footer {
                    margin-top: 14px;
                    padding-top: 8px;
                    border-top: 1px solid #e2e8f0;
                    display: flex;
                    align-items: flex-start;
                    justify-content: space-between;
                    font-size: 10px;
                    color: #475569;
                }
                .piket-print-sigs {
                    display: flex;
                    align-items: flex-start;
                    gap: 48px;
                    padding-top: 28px;
                    padding-right: 8px;
                    text-align: center;
                }
                .piket-print-sig-box {
                    width: 128px;
                    border-top: 1px solid #334155;
                    padding-top: 4px;
                }
                @media print {
                    @page {
                        size: A4 landscape;
                        margin: 8mm 10mm;
                    }
                    * {
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                    body {
                        background: #ffffff !important;
                    }
                    #desktop-sidebar,
                    header,
                    nav,
                    .fixed,
                    .piket-screen-only,
                    [x-data*="chatbot"],
                    .chatbot-wrapper {
                        display: none !important;
                    }
                    #main-content {
                        padding: 0 !important;
                        margin: 0 !important;
                    }
                    #piket-print-sheet {
                        display: block !important;
                        width: 100% !important;
                    }
                }
            </style>

            <div id="piket-print-sheet">
                <!-- Centered Title Header -->
                <div class="piket-print-header">
                    <div class="piket-print-title-row">
                        <svg style="width: 20px; height: 20px; color: #1d4ed8;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                        </svg>
                        <h1 class="piket-print-title">JADWAL PIKET BULANAN</h1>
                    </div>
                    <p class="piket-print-subtitle">{{ $monthName }} {{ $year }}</p>
                    <p class="piket-print-division">DIVISI: {{ $printDivisionLabel }}</p>
                    <p class="piket-print-count">Total Karyawan: {{ $users->count() }} orang</p>
                </div>

                <!-- Legend Strip -->
                <div class="piket-print-legend">
                    <div class="piket-print-legend-item">
                        <span class="piket-print-swatch" style="background-color: #059669;"></span>
                        <span>Siang ({{ $siangStart }}–{{ $siangEnd }})</span>
                    </div>
                    @if ($hasSubuhInPrint)
                        <div class="piket-print-legend-item">
                            <span class="piket-print-swatch" style="background-color: #0284c7;"></span>
                            <span>Subuh ({{ $subuhStart }}–{{ $subuhEnd }})</span>
                        </div>
                    @endif
                    @if ($hasVisitSoreangInPrint)
                        <div class="piket-print-legend-item">
                            <span class="piket-print-swatch" style="background-color: #0d9488;"></span>
                            <span>Visit Soreang</span>
                        </div>
                    @endif
                    @if ($hasWeekdayPiketInPrint)
                        <div class="piket-print-legend-item">
                            <span class="piket-print-swatch" style="background-color: #d97706;"></span>
                            <span>Piket Hari Kerja</span>
                        </div>
                    @endif
                    @if ($hasCustomInPrint)
                        <div class="piket-print-legend-item">
                            <span class="piket-print-swatch" style="background-color: #db2777;"></span>
                            <span>Custom (CUST)</span>
                        </div>
                    @endif
                    <div class="piket-print-legend-item">
                        <span class="piket-print-swatch" style="background-color: #1d4ed8;"></span>
                        <span>Piket Sabtu</span>
                    </div>
                    <div class="piket-print-legend-item">
                        <span class="piket-print-swatch" style="background-color: #7c3aed;"></span>
                        <span>Piket Minggu</span>
                    </div>
                    <div class="piket-print-legend-item">
                        <span class="piket-print-swatch" style="background-color: #ffffff; border-color: #cbd5e1;"></span>
                        <span>Tidak Ada Jadwal Piket</span>
                    </div>
                </div>

                <!-- Matrix Table -->
                <table class="piket-print-table">
                    <thead>
                        <tr>
                            <th class="col-no">No</th>
                            <th class="col-name">Nama Karyawan</th>
                            @foreach ($daysData as $dInfo)
                                <th>
                                    <span style="display: block; font-weight: 700; font-size: 10px;">{{ $dInfo['day'] }}</span>
                                    <span style="display: block; font-weight: 400; font-size: 8px; opacity: 0.9;">{{ $dInfo['dayName'] }}</span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $idx => $u)
                            <tr style="break-inside: avoid;">
                                <td class="cell-no">{{ $idx + 1 }}</td>
                                <td class="cell-name">{{ $u->name }}</td>
                                @foreach ($daysData as $dInfo)
                                    @php
                                        $cellBg = $printCellColors[$u->id][$dInfo['date']] ?? null;
                                        $cellTxt = $printCellTexts[$u->id][$dInfo['date']] ?? null;
                                    @endphp
                                    <td style="padding: 0; background-color: {{ $cellBg ?? '#ffffff' }}; text-align: center; vertical-align: middle; font-size: 8px; font-weight: 800; color: #ffffff;">{{ $cellTxt ?? '' }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ 2 + count($daysData) }}" style="text-align: center; padding: 18px; color: #94a3b8; font-style: italic;">
                                    Tidak ada data karyawan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>

                @if (! empty($printCustomEntries))
                    <div style="margin-top: 8px; padding: 6px 10px; border: 1px solid #fbcfe8; background-color: #fdf2f8; border-radius: 6px; font-size: 9.5px; color: #831843; line-height: 1.45;">
                        <strong style="color: #9d174d; margin-right: 6px;">Detail Shift Custom (CUST):</strong>
                        @foreach ($printCustomEntries as $cIdx => $cItem)
                            <span>
                                <strong>{{ $cItem['user'] }}</strong> (Tgl {{ $cItem['day'] }}: {{ $cItem['name'] }}, {{ $cItem['hours'] }})@if ($cIdx < count($printCustomEntries) - 1) &bull; @endif
                            </span>
                        @endforeach
                    </div>
                @endif

                <!-- Footer Metadata & Signatures -->
                <div class="piket-print-footer">
                    <div>
                        Dicetak: {{ now('Asia/Jakarta')->format('d F Y H:i') }}
                    </div>

                    <div class="piket-print-sigs">
                        <div class="piket-print-sig-box">
                            <span style="display: block; color: #475569;">Mengetahui,</span>
                            <strong style="display: block; color: #1e293b; font-weight: 700;">Manager HRD</strong>
                        </div>
                        <div class="piket-print-sig-box">
                            <span style="display: block; color: #475569;">Menyetujui,</span>
                            <strong style="display: block; color: #1e293b; font-weight: 700;">Direktur</strong>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                function triggerPiketPrint() {
                    const originalTitle = document.title;
                    const printTitle = @json("Jadwal - {$monthName} {$year} - {$printDivisionLabel}");
                    document.title = printTitle;
                    const restore = () => {
                        document.title = originalTitle;
                        window.removeEventListener('afterprint', restore);
                    };
                    window.addEventListener('afterprint', restore);
                    window.print();
                }

                @if (request()->boolean('print'))
                    window.addEventListener('DOMContentLoaded', () => {
                        setTimeout(() => triggerPiketPrint(), 250);
                    });
                @endif
            </script>
        @endif

        {{-- ========================================================================= --}}
        {{-- VIEW MODE 4: KALENDER JADWAL KARYAWAN DETAIL (SCREEN 5)                   --}}
        {{-- ========================================================================= --}}
        @if ($viewMode === 'user')
            <script>
                function userScheduleManager(targetUserId) {
                    return {
                        showCustomModal: false,
                        customDay: null,
                        customDateStr: '',
                        customDateFull: '',
                        customStartTime: '08:00',
                        customEndTime: '17:00',
                        isSavingCustom: false,

                        openCustomModal(day, dateStr, defaultStart, defaultEnd, dateFull) {
                            this.customDay = day;
                            this.customDateStr = dateStr;
                            this.customDateFull = dateFull || '';

                            // Read dynamic attributes if already updated by previous save
                            const cBtn = document.getElementById('custom-btn-day-' + day) || document.getElementById('mobile-custom-btn-day-' + day);
                            let start = (cBtn && cBtn.getAttribute('data-start')) ? cBtn.getAttribute('data-start') : defaultStart;
                            let end = (cBtn && cBtn.getAttribute('data-end')) ? cBtn.getAttribute('data-end') : defaultEnd;

                            start = (start && start !== '-') ? start.substring(0, 5) : '08:00';
                            end = (end && end !== '-') ? end.substring(0, 5) : '17:00';

                            this.customStartTime = start;
                            this.customEndTime = end;
                            this.showCustomModal = true;
                        },

                        saveCustomHours() {
                            if (!this.customStartTime || !this.customEndTime) {
                                alert('Jam masuk dan jam pulang wajib diisi');
                                return;
                            }
                            this.isSavingCustom = true;
                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

                            fetch('{{ route('attendance.schedules.cell') }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({
                                    user_id: targetUserId,
                                    date: this.customDateStr,
                                    shift_id: 'custom',
                                    custom_start_time: this.customStartTime,
                                    custom_end_time: this.customEndTime
                                })
                            })
                            .then(res => res.json())
                            .then(data => {
                                this.isSavingCustom = false;
                                if (data.success) {
                                    this.showCustomModal = false;
                                    const day = this.customDay;
                                    const dayFormatted = (day < 10 ? '0' + day : day);
                                    const toastMsg = 'Jadwal tgl ' + dayFormatted + ' diatur ke jam: ' + data.start_time + ' – ' + data.end_time;

                                    if (window.showToast) {
                                        window.showToast('success', toastMsg);
                                    } else if (window.Swal) {
                                        Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: toastMsg, timer: 3000, showConfirmButton: false });
                                    }

                                    // Sync desktop & mobile selects to custom
                                    const dSelect = document.getElementById('desktop-select-day-' + day);
                                    if (dSelect) dSelect.value = 'custom';
                                    const mSelect = document.getElementById('mobile-select-day-' + day);
                                    if (mSelect) mSelect.value = 'custom';

                                    // Update hours display in desktop & mobile
                                    const hoursEl = document.getElementById('hours-day-' + day);
                                    if (hoursEl) {
                                        hoursEl.innerHTML = '<span class="text-teal-700 font-bold flex items-center gap-1.5"><span>' + data.start_time + ' – ' + data.end_time + '</span><span class="text-[10px] px-1.5 py-0.5 rounded bg-teal-100 text-teal-800 font-sans font-bold">Custom</span></span>';
                                    }
                                    const mHoursEl = document.getElementById('mobile-hours-day-' + day);
                                    if (mHoursEl) {
                                        mHoursEl.innerHTML = '<span class="text-teal-700 font-bold">' + data.start_time + ' – ' + data.end_time + ' (Custom)</span>';
                                    }

                                    // Update mobile badge
                                    const mBadge = document.getElementById('mobile-badge-day-' + day);
                                    if (mBadge) {
                                        mBadge.textContent = 'CUST';
                                        mBadge.className = 'px-2 py-0.5 rounded-lg text-[10px] font-extrabold uppercase shrink-0 bg-teal-100 text-teal-800 border border-teal-200';
                                    }

                                    // Update mobile description text
                                    const mDesc = document.getElementById('mobile-desc-day-' + day);
                                    if (mDesc) {
                                        mDesc.textContent = 'Custom: ' + data.start_time + '–' + data.end_time;
                                        mDesc.className = 'text-[11px] font-semibold text-teal-700 block truncate';
                                    }

                                    // Update custom button stored attributes
                                    const cBtn = document.getElementById('custom-btn-day-' + day);
                                    if (cBtn) {
                                        cBtn.setAttribute('data-start', data.start_time);
                                        cBtn.setAttribute('data-end', data.end_time);
                                    }
                                    const mcBtn = document.getElementById('mobile-custom-btn-day-' + day);
                                    if (mcBtn) {
                                        mcBtn.setAttribute('data-start', data.start_time);
                                        mcBtn.setAttribute('data-end', data.end_time);
                                    }
                                } else {
                                    alert(data.message || 'Gagal menyimpan jam custom');
                                }
                            })
                            .catch(err => {
                                this.isSavingCustom = false;
                                alert('Terjadi kesalahan saat menyimpan jam custom');
                            });
                        },

                        saveShift(day, dateStr, shiftId) {
                            if (shiftId === 'custom') {
                                const cBtn = document.getElementById('custom-btn-day-' + day);
                                const curStart = cBtn ? cBtn.getAttribute('data-start') : '08:00';
                                const curEnd = cBtn ? cBtn.getAttribute('data-end') : '17:00';
                                this.openCustomModal(day, dateStr, curStart, curEnd);
                                return;
                            }

                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

                            fetch('{{ route('attendance.schedules.cell') }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({
                                    user_id: targetUserId,
                                    date: dateStr,
                                    shift_id: shiftId,
                                    custom_start_time: null,
                                    custom_end_time: null
                                })
                            })
                            .then(res => res.json())
                            .then(data => {
                                if (data.success) {
                                    const dayFormatted = (day < 10 ? '0' + day : day);
                                    const toastMsg = 'Jadwal tgl ' + dayFormatted + ' diubah ke ' + data.shift.name + ' (' + data.shift.code + ')';

                                    if (window.showToast) {
                                        window.showToast('success', toastMsg);
                                    } else if (window.Swal) {
                                        Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: toastMsg, timer: 3000, showConfirmButton: false });
                                    }

                                    // Sync desktop & mobile selects
                                    const dSelect = document.getElementById('desktop-select-day-' + day);
                                    if (dSelect && dSelect.value != shiftId) dSelect.value = shiftId;
                                    const mSelect = document.getElementById('mobile-select-day-' + day);
                                    if (mSelect && mSelect.value != shiftId) mSelect.value = shiftId;

                                    // Update hours display
                                    const hoursText = data.shift.is_day_off ? '-' : (data.shift.start_time.substring(0, 5) + ' – ' + data.shift.end_time.substring(0, 5));
                                    const mobileHoursText = data.shift.is_day_off ? '— Libur' : (data.shift.start_time.substring(0, 5) + ' – ' + data.shift.end_time.substring(0, 5));

                                    const hoursEl = document.getElementById('hours-day-' + day);
                                    if (hoursEl) hoursEl.textContent = hoursText;
                                    const mHoursEl = document.getElementById('mobile-hours-day-' + day);
                                    if (mHoursEl) mHoursEl.textContent = mobileHoursText;

                                    // Update mobile badge
                                    const mBadge = document.getElementById('mobile-badge-day-' + day);
                                    if (mBadge) {
                                        mBadge.textContent = data.shift.code;
                                        mBadge.className = data.shift.is_day_off ? 'px-2 py-0.5 rounded-lg text-[10px] font-extrabold uppercase shrink-0 bg-rose-100 text-rose-700 border border-rose-200' : 'px-2 py-0.5 rounded-lg text-[10px] font-extrabold uppercase shrink-0 bg-sky-100 text-sky-700 border border-sky-200';
                                    }
                                } else {
                                    alert(data.message || 'Gagal menyimpan perubahan shift');
                                }
                            })
                            .catch(err => {
                                alert('Terjadi kesalahan saat menyimpan perubahan shift');
                            });
                        }
                    };
                }
                window.userScheduleManager = userScheduleManager;
            </script>
            <div class="space-y-6" x-data="userScheduleManager({{ $targetUser->id }})">
                @if ($canManageSchedule)
                    <!-- Admin Navigation Switch -->
                    <div class="flex items-center gap-2 border-b border-slate-200 pb-3 overflow-x-auto">
                        <a href="{{ route('attendance.schedules', ['view' => 'my']) }}" 
                           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:text-[#155E63] hover:bg-teal-50 transition-colors whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            <span>Jadwal Saya</span>
                        </a>
                        <a href="{{ route('attendance.schedules', ['view' => 'list']) }}" 
                           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold bg-[#155E63] text-white shadow-xs hover:opacity-95 transition whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            <span>Kelola Periode Bulan</span>
                        </a>
                    </div>
                @endif

                <!-- Top Page Header Banner (Sculpted Metallic Ocean Teal) -->
                <div class="relative overflow-hidden rounded-3xl border border-cyan-400/30 shadow-[0_6px_24px_rgba(2,43,58,0.3)] p-4 sm:py-5 sm:px-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4 select-none"
                     style="background: var(--gomsn-header-bg) !important;">
                    
                    <!-- Gloss Highlights (Top & Bottom Rims) -->
                    <div class="absolute inset-x-0 top-0 h-[1.5px] bg-gradient-to-r from-transparent via-[#5eead4]/70 to-transparent pointer-events-none"></div>
                    <div class="absolute inset-x-4 bottom-0 h-[1px] bg-gradient-to-r from-transparent via-[#2dd4bf]/35 to-transparent pointer-events-none"></div>

                    <!-- Left: Back Button + Glowing Icon + User Info -->
                    <div class="relative z-10 flex items-center gap-3.5 min-w-0">
                        <a href="{{ route('attendance.schedules', ['view' => 'month', 'year' => $year, 'month' => $month]) }}"
                           title="Kembali ke Roster Bulan"
                           class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white flex items-center justify-center shrink-0 shadow-xs transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                            </svg>
                        </a>
                        <div class="w-11 h-11 rounded-2xl bg-white/12 border border-white/20 flex items-center justify-center text-cyan-300 shrink-0 shadow-inner">
                            <svg class="w-6 h-6 text-cyan-300 drop-shadow-[0_0_8px_rgba(45,212,191,0.5)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h1 class="font-heading text-base sm:text-lg font-extrabold text-white tracking-tight leading-snug flex items-center gap-2">
                                <span>Custom Jadwal Kerja</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $isAdmin ? 'bg-teal-400/20 text-teal-200 border border-teal-300/30' : 'bg-white/15 text-slate-200 border border-white/20' }}">
                                    {{ $isAdmin ? 'Admin Mode' : 'Mode Lihat' }}
                                </span>
                            </h1>
                            <p class="text-[11px] sm:text-xs text-teal-100/85 mt-0.5 leading-snug truncate">
                                {{ strtoupper($targetUser->name) }} &bull; {{ $targetUser->employee_code ?: 'KR'.$targetUser->id }} &bull; Divisi: {{ $targetUser->division ?: 'Operasional' }}
                            </p>
                        </div>
                    </div>

                    <!-- Right: Quick Selector Form (Employee, Month, Year) -->
                    <form method="GET" action="{{ route('attendance.schedules') }}" class="relative z-10 w-full md:w-auto flex flex-wrap items-center gap-2">
                        <input type="hidden" name="view" value="user">
                        
                        <!-- Employee Selector -->
                        @if (isset($activeUsers) && $activeUsers->isNotEmpty())
                            <div class="relative flex-1 sm:flex-initial min-w-[160px]">
                                <select name="user_id" onchange="this.form.submit()" class="w-full appearance-none bg-black/25 backdrop-blur-md border border-white/15 rounded-xl px-3 py-2 pr-7 text-xs font-semibold text-white focus:outline-none focus:ring-1 focus:ring-cyan-400 transition cursor-pointer">
                                    @foreach ($activeUsers as $u)
                                        <option value="{{ $u->id }}" class="bg-slate-800 text-white" {{ $targetUser->id == $u->id ? 'selected' : '' }}>
                                            {{ $u->name }} ({{ $u->employee_code ?: 'KR'.$u->id }})
                                        </option>
                                    @endforeach
                                </select>
                                <svg class="w-3 h-3 text-cyan-300 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        @endif

                        <!-- Month Selector -->
                        <div class="relative w-32 shrink-0">
                            <select name="month" onchange="this.form.submit()" class="w-full appearance-none bg-black/25 backdrop-blur-md border border-white/15 rounded-xl px-3 py-2 pr-7 text-xs font-semibold text-white focus:outline-none focus:ring-1 focus:ring-cyan-400 transition cursor-pointer">
                                @foreach ($monthNames as $num => $name)
                                    <option value="{{ $num }}" class="bg-slate-800 text-white" {{ $month == $num ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                            <svg class="w-3 h-3 text-cyan-300 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </div>

                        <!-- Year Selector -->
                        <div class="relative w-24 shrink-0">
                            <select name="year" onchange="this.form.submit()" class="w-full appearance-none bg-black/25 backdrop-blur-md border border-white/15 rounded-xl px-3 py-2 pr-7 text-xs font-semibold text-white focus:outline-none focus:ring-1 focus:ring-cyan-400 transition cursor-pointer">
                                @for ($y = 2025; $y <= 2030; $y++)
                                    <option value="{{ $y }}" class="bg-slate-800 text-white" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                                @endfor
                            </select>
                            <svg class="w-3 h-3 text-cyan-300 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </div>

                        <button type="submit" class="btn-primary !py-2 !px-3.5 text-xs font-bold shadow-md shadow-teal-900/30 inline-flex items-center justify-center gap-1.5 shrink-0 cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span>Tampilkan</span>
                        </button>
                    </form>
                </div>

                <!-- Shift Legend Pills Bar -->
                <div class="rounded-2xl bg-white border border-slate-200/80 p-3.5 shadow-xs flex flex-wrap items-center gap-2.5">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider mr-1">Shift Tersedia:</span>
                    @foreach ($shifts as $s)
                        <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $s->color ?: '#3B82F6' }}"></span>
                            <span class="font-bold font-mono text-slate-800">{{ $s->code }}</span>
                            <span class="text-slate-500 font-medium">({{ $s->name }})</span>
                        </div>
                    @endforeach
                </div>

                @php
                    $dayNamesIndoShort = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];
                    $dayNamesIndoFull = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                    $offShiftModel = $shifts->firstWhere('code', 'L') ?? $shifts->firstWhere('is_day_off', true);
                    $pagiShiftModel = $shifts->firstWhere('code', 'P');
                @endphp

                <!-- 1. MOBILE VIEW: Daily Touch-Friendly Cards (sm:hidden) -->
                <div class="sm:hidden space-y-3">
                    @for ($d = 1; $d <= $daysInMonth; $d++)
                        @php
                            $currentDate = \Carbon\Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
                            $isWeekend = $currentDate->isWeekend();
                            $holiday = $holidays->get($d);
                            $isDayOffByDefault = $isWeekend || $holiday !== null;

                            $schedule = $userSchedules->get($d);
                            $assignedShift = $schedule?->shift;
                            $hasCustomHours = $schedule && $schedule->isCustomHours();

                            if (!$assignedShift) {
                                $assignedShift = $isDayOffByDefault ? $offShiftModel : $pagiShiftModel;
                            }

                            $isRowRed = ! $hasCustomHours && ($isDayOffByDefault || ($assignedShift && $assignedShift->is_day_off));
                            
                            $keteranganText = 'Hari Kerja Reguler';
                            if ($hasCustomHours) {
                                $keteranganText = 'Custom: ' . $schedule->effective_start_time . '–' . $schedule->effective_end_time;
                            } elseif ($holiday) {
                                $keteranganText = 'Libur Nasional: ' . $holiday->name;
                            } elseif ($isWeekend) {
                                $keteranganText = 'Libur Akhir Pekan';
                            } elseif ($assignedShift && $assignedShift->is_piket) {
                                $keteranganText = 'Piket Operasional';
                            } elseif ($assignedShift && $assignedShift->is_day_off) {
                                $keteranganText = 'Libur';
                            }
                        @endphp
                        <div class="rounded-2xl border p-3.5 transition-all shadow-2xs {{ $isRowRed ? 'bg-rose-50/40 border-rose-200/80' : ($hasCustomHours ? 'bg-teal-50/30 border-teal-200/90' : 'bg-white border-slate-200/80') }}"
                             id="mobile-card-day-{{ $d }}">
                            <!-- Top row: Date badge + Day Name + Keterangan Pill -->
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-10 h-10 rounded-xl flex flex-col items-center justify-center shrink-0 {{ $isRowRed ? 'bg-rose-100/90 text-rose-700 border border-rose-200' : 'bg-teal-50 text-[#155E63] border border-teal-200/70' }}">
                                        <span class="font-extrabold text-sm leading-none">{{ sprintf('%02d', $d) }}</span>
                                        <span class="text-[9px] font-bold uppercase tracking-wider mt-0.5 {{ $isRowRed ? 'text-rose-500' : 'text-teal-600' }}">{{ $dayNamesIndoShort[$currentDate->dayOfWeek] }}</span>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="text-xs font-bold {{ $isRowRed ? 'text-rose-700' : 'text-slate-800' }}">
                                                {{ $dayNamesIndoFull[$currentDate->dayOfWeek] }}, {{ sprintf('%02d', $d) }} {{ substr($monthName, 0, 3) }}
                                            </span>
                                            @if ($isRowRed)
                                                <span class="text-amber-500 text-xs">⭐</span>
                                            @endif
                                        </div>
                                        <span class="text-[11px] font-medium {{ $isRowRed ? 'text-rose-600/90' : ($hasCustomHours ? 'text-teal-700 font-semibold' : 'text-slate-500') }} block truncate" id="mobile-desc-day-{{ $d }}">
                                            {{ $keteranganText }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Shift Short Badge -->
                                <span class="px-2 py-0.5 rounded-lg text-[10px] font-extrabold uppercase shrink-0 {{ $isRowRed ? 'bg-rose-100 text-rose-700 border border-rose-200' : ($hasCustomHours ? 'bg-teal-100 text-teal-800 border border-teal-200' : 'bg-sky-100 text-sky-700 border border-sky-200') }}" id="mobile-badge-day-{{ $d }}">
                                    {{ $hasCustomHours ? 'CUST' : ($assignedShift?->code ?? '-') }}
                                </span>
                            </div>

                            <!-- Middle: Shift Select Dropdown & Quick Custom Button (Touch-friendly) -->
                            <div class="pt-2">
                                @if ($isAdmin)
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider">Shift Kerja:</label>
                                        <button type="button"
                                                id="mobile-custom-btn-day-{{ $d }}"
                                                data-start="{{ $schedule?->effective_start_time ?? '08:00' }}"
                                                data-end="{{ $schedule?->effective_end_time ?? '17:00' }}"
                                                @click="openCustomModal({{ $d }}, '{{ $currentDate->toDateString() }}', $el.getAttribute('data-start'), $el.getAttribute('data-end'), '{{ sprintf('%02d', $d) }} {{ $monthName }} {{ $year }}')"
                                                class="inline-flex items-center gap-1 text-[11px] font-bold text-[#155E63] hover:underline cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <span>⚙️ Atur Jam Sendiri</span>
                                        </button>
                                    </div>
                                    <div class="relative">
                                        <select id="mobile-select-day-{{ $d }}"
                                                @change="saveShift({{ $d }}, '{{ $currentDate->toDateString() }}', $event.target.value)"
                                                class="w-full appearance-none rounded-xl border border-slate-200 bg-white px-3 py-2 pr-8 text-xs font-semibold text-slate-800 shadow-2xs focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63] cursor-pointer">
                                            <optgroup label="Shift Terdaftar">
                                                @foreach ($shifts->where('code', '!=', 'CUST') as $s)
                                                    <option value="{{ $s->id }}" {{ (! $hasCustomHours && $assignedShift && $assignedShift->id === $s->id) ? 'selected' : '' }}>
                                                        {{ $s->name }} ({{ $s->code }}) {{ $s->is_day_off ? '— Libur' : '• ' . substr((string)$s->start_time, 0, 5) . '–' . substr((string)$s->end_time, 0, 5) }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                            <optgroup label="Pengaturan Khusus Admin">
                                                <option value="custom" {{ $hasCustomHours ? 'selected' : '' }}>
                                                    ⏱️ Atur Jam Sendiri (Custom Jam)
                                                </option>
                                            </optgroup>
                                        </select>
                                        <svg class="w-4 h-4 text-slate-400 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </div>
                                @else
                                    <div class="flex items-center justify-between py-1">
                                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Shift Kerja:</span>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold {{ $isRowRed ? 'bg-rose-100 text-rose-800' : ($hasCustomHours ? 'bg-teal-100 text-teal-900' : 'bg-slate-100 text-slate-800') }}">
                                            <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $assignedShift?->color ?: '#3B82F6' }}"></span>
                                            <span>{{ $hasCustomHours ? 'Custom Jam' : ($assignedShift?->name ?? 'Shift Pagi') }} ({{ $hasCustomHours ? 'CUST' : ($assignedShift?->code ?? 'P') }})</span>
                                        </span>
                                    </div>
                                @endif
                            </div>

                            <!-- Bottom row: Working hours indicator -->
                            <div class="flex items-center justify-between text-xs pt-1.5 border-t border-slate-100/80">
                                <span class="text-slate-400 text-[11px] font-medium flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span>Jam Kerja:</span>
                                </span>
                                <span class="font-mono font-bold text-slate-700 text-xs" id="mobile-hours-day-{{ $d }}">
                                    @if ($hasCustomHours)
                                        <span class="text-teal-700 font-bold">{{ $schedule->effective_start_time }} – {{ $schedule->effective_end_time }} (Custom)</span>
                                    @elseif ($assignedShift && ! $assignedShift->is_day_off && $assignedShift->start_time && $assignedShift->end_time)
                                        {{ substr((string)$assignedShift->start_time, 0, 5) }} – {{ substr((string)$assignedShift->end_time, 0, 5) }}
                                    @else
                                        — Libur
                                    @endif
                                </span>
                            </div>
                        </div>
                    @endfor
                </div>

                <!-- 2. DESKTOP VIEW: Clean 5-Column Table (hidden sm:block) -->
                <div class="hidden sm:block rounded-3xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50/75 border-b border-slate-100 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="py-3 px-5 w-36">Tanggal</th>
                                    <th class="py-3 px-4 w-28">Hari</th>
                                    <th class="py-3 px-4 min-w-[200px]">Shift</th>
                                    <th class="py-3 px-4 w-36">Jam Kerja</th>
                                    <th class="py-3 px-5">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @for ($d = 1; $d <= $daysInMonth; $d++)
                                    @php
                                        $currentDate = \Carbon\Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
                                        $isWeekend = $currentDate->isWeekend();
                                        $holiday = $holidays->get($d);
                                        $isDayOffByDefault = $isWeekend || $holiday !== null;

                                        $schedule = $userSchedules->get($d);
                                        $assignedShift = $schedule?->shift;
                                        $hasCustomHours = $schedule && $schedule->isCustomHours();

                                        if (!$assignedShift) {
                                            $assignedShift = $isDayOffByDefault ? $offShiftModel : $pagiShiftModel;
                                        }

                                        $isRowRed = ! $hasCustomHours && ($isDayOffByDefault || ($assignedShift && $assignedShift->is_day_off));
                                    @endphp
                                    <tr class="transition-colors {{ $isRowRed ? 'bg-rose-50/40 hover:bg-rose-50/70' : ($hasCustomHours ? 'bg-teal-50/30 hover:bg-teal-50/60' : 'hover:bg-slate-50/70') }}"
                                        id="desktop-row-day-{{ $d }}">
                                        <!-- Tanggal -->
                                        <td class="py-3 px-5 font-mono font-medium text-slate-700 whitespace-nowrap">
                                            <div class="flex items-center gap-1.5">
                                                <span>{{ sprintf('%02d', $d) }} {{ substr($monthName, 0, 3) }} {{ $year }}</span>
                                                @if ($isRowRed)
                                                    <span class="text-amber-500 text-xs" title="Hari Libur">⭐</span>
                                                @endif
                                            </div>
                                        </td>

                                        <!-- Hari -->
                                        <td class="py-3 px-4 font-semibold {{ $isWeekend ? 'text-rose-600' : 'text-slate-800' }}">
                                            {{ $dayNamesIndoFull[$currentDate->dayOfWeek] }}
                                        </td>

                                        <!-- Shift Dropdown & Atur Jam Button (AJAX Auto Save) -->
                                        <td class="py-2.5 px-4">
                                            @if ($isAdmin)
                                                <div class="flex items-center gap-2 max-w-sm">
                                                    <div class="relative flex-1">
                                                        <select id="desktop-select-day-{{ $d }}"
                                                                @change="saveShift({{ $d }}, '{{ $currentDate->toDateString() }}', $event.target.value)"
                                                                class="w-full appearance-none rounded-xl border border-slate-200 bg-white px-3 py-1.5 pr-8 text-xs text-slate-800 font-semibold focus:outline-hidden focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63] shadow-2xs cursor-pointer">
                                                            <optgroup label="Shift Terdaftar">
                                                                @foreach ($shifts->where('code', '!=', 'CUST') as $s)
                                                                    <option value="{{ $s->id }}" {{ (! $hasCustomHours && $assignedShift && $assignedShift->id === $s->id) ? 'selected' : '' }}>
                                                                        {{ $s->name }} ({{ $s->code }})
                                                                    </option>
                                                                @endforeach
                                                            </optgroup>
                                                            <optgroup label="Pengaturan Khusus Admin">
                                                                <option value="custom" {{ $hasCustomHours ? 'selected' : '' }}>
                                                                    ⏱️ Atur Jam Sendiri (Custom)
                                                                </option>
                                                            </optgroup>
                                                        </select>
                                                        <svg class="w-3.5 h-3.5 text-slate-400 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                                    </div>

                                                    <button type="button"
                                                            id="custom-btn-day-{{ $d }}"
                                                            data-start="{{ $schedule?->effective_start_time ?? '08:00' }}"
                                                            data-end="{{ $schedule?->effective_end_time ?? '17:00' }}"
                                                            @click="openCustomModal({{ $d }}, '{{ $currentDate->toDateString() }}', $el.getAttribute('data-start'), $el.getAttribute('data-end'), '{{ sprintf('%02d', $d) }} {{ $monthName }} {{ $year }}')"
                                                            title="Atur jam masuk &amp; pulang custom khusus admin"
                                                            class="px-2.5 py-1.5 rounded-xl border border-teal-200 bg-teal-50 hover:bg-teal-100 text-[#155E63] text-xs font-bold transition flex items-center gap-1 shrink-0 shadow-2xs cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                        <span>Atur Jam</span>
                                                    </button>
                                                </div>
                                            @else
                                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold {{ $isRowRed ? 'bg-rose-100 text-rose-800 border border-rose-200' : ($hasCustomHours ? 'bg-teal-100 text-teal-900 border border-teal-200' : 'bg-slate-100 text-slate-800 border border-slate-200') }}">
                                                    <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $assignedShift?->color ?: '#3B82F6' }}"></span>
                                                    <span>{{ $hasCustomHours ? 'Custom Jam' : ($assignedShift?->name ?? 'Shift Pagi') }} ({{ $hasCustomHours ? 'CUST' : ($assignedShift?->code ?? 'P') }})</span>
                                                </div>
                                            @endif
                                        </td>

                                        <!-- Jam Kerja -->
                                        <td class="py-3 px-4 font-mono text-slate-600" id="hours-day-{{ $d }}">
                                            @if ($hasCustomHours)
                                                <span class="text-teal-700 font-bold flex items-center gap-1.5">
                                                    <span>{{ $schedule->effective_start_time }} – {{ $schedule->effective_end_time }}</span>
                                                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-teal-100 text-teal-800 font-sans font-bold">Custom</span>
                                                </span>
                                            @elseif ($assignedShift && ! $assignedShift->is_day_off && $assignedShift->start_time && $assignedShift->end_time)
                                                {{ substr((string)$assignedShift->start_time, 0, 5) }} – {{ substr((string)$assignedShift->end_time, 0, 5) }}
                                            @else
                                                -
                                            @endif
                                        </td>

                                        <!-- Keterangan -->
                                        <td class="py-3 px-5 text-xs">
                                            @if ($hasCustomHours)
                                                <span class="inline-flex items-center gap-1 font-semibold text-teal-800 bg-teal-50 border border-teal-200 px-2.5 py-0.5 rounded-lg">
                                                    <svg class="w-3.5 h-3.5 text-teal-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    <span>Custom Jam Kerja</span>
                                                </span>
                                            @elseif ($holiday)
                                                <span class="inline-flex items-center gap-1 font-semibold text-rose-700">
                                                    <span>Libur Nasional:</span>
                                                    <span>{{ $holiday->name }}</span>
                                                </span>
                                            @elseif ($isWeekend)
                                                <span class="text-rose-600 font-medium">Libur Akhir Pekan</span>
                                            @elseif ($assignedShift && $assignedShift->is_piket)
                                                <span class="text-amber-700 font-semibold">Piket Operasional</span>
                                            @elseif ($assignedShift && $assignedShift->is_day_off)
                                                <span class="text-rose-600 font-medium">Libur</span>
                                            @else
                                                <span class="text-slate-500">Hari Kerja Reguler</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Modal Custom Jam Kerja (Khusus Admin) -->
                <div x-cloak x-show="showCustomModal"
                     @keydown.escape.window="showCustomModal = false"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0"
                     x-transition:enter-end="opacity-100"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100"
                     x-transition:leave-end="opacity-0"
                     class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
                    
                    <div @click.away="showCustomModal = false"
                         class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl border border-slate-100 space-y-5 animate-in fade-in zoom-in-95 duration-200">
                        
                        <!-- Header -->
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-2xl bg-teal-50 border border-teal-200 flex items-center justify-center text-[#155E63] shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="font-heading font-extrabold text-slate-900 text-base leading-tight">
                                        Atur Jam Kerja Custom
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        <span x-text="customDateFull ? customDateFull + ' • {{ $targetUser->name }}' : 'Tanggal ' + (customDay < 10 ? '0' + customDay : customDay) + ' • {{ $targetUser->name }}'"></span>
                                    </p>
                                </div>
                            </div>
                            <button type="button" @click="showCustomModal = false" class="p-1.5 rounded-xl hover:bg-slate-100 text-slate-400 hover:text-slate-700 transition cursor-pointer">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <!-- Banner Info -->
                        <div class="rounded-2xl bg-teal-50/70 border border-teal-200/80 p-3 text-[11px] text-[#155E63] flex items-center gap-2">
                            <svg class="w-4 h-4 shrink-0 text-[#155E63]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Atur jam masuk &amp; pulang bebas di luar pilihan shift standar (Khusus Admin).</span>
                        </div>

                        <!-- Inputs: Jam Masuk & Jam Pulang -->
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Jam Masuk</label>
                                <input type="time"
                                       x-model="customStartTime"
                                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-sm font-mono font-bold text-slate-800 focus:bg-white focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63] transition shadow-2xs">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Jam Pulang</label>
                                <input type="time"
                                       x-model="customEndTime"
                                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-sm font-mono font-bold text-slate-800 focus:bg-white focus:border-[#155E63] focus:ring-1 focus:ring-[#155E63] transition shadow-2xs">
                            </div>
                        </div>

                        <!-- Quick Preset Pills -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Preset Jam Cepat:</label>
                            <div class="flex flex-wrap gap-1.5">
                                <button type="button" @click="customStartTime = '08:00'; customEndTime = '17:00'" class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-teal-100 text-slate-700 hover:text-[#155E63] transition cursor-pointer">08:00 – 17:00</button>
                                <button type="button" @click="customStartTime = '08:30'; customEndTime = '17:30'" class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-teal-100 text-slate-700 hover:text-[#155E63] transition cursor-pointer">08:30 – 17:30</button>
                                <button type="button" @click="customStartTime = '09:00'; customEndTime = '18:00'" class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-teal-100 text-slate-700 hover:text-[#155E63] transition cursor-pointer">09:00 – 18:00</button>
                                <button type="button" @click="customStartTime = '07:30'; customEndTime = '16:30'" class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-teal-100 text-slate-700 hover:text-[#155E63] transition cursor-pointer">07:30 – 16:30</button>
                                <button type="button" @click="customStartTime = '10:00'; customEndTime = '19:00'" class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-teal-100 text-slate-700 hover:text-[#155E63] transition cursor-pointer">10:00 – 19:00</button>
                            </div>
                        </div>

                        <!-- Footer Actions -->
                        <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100">
                            <button type="button"
                                    @click="showCustomModal = false"
                                    class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                                Batal
                            </button>
                            <button type="button"
                                    @click="saveCustomHours()"
                                    :disabled="isSavingCustom"
                                    class="btn-primary !py-2 !px-4 text-xs font-bold shadow-md shadow-teal-900/20 inline-flex items-center gap-1.5 cursor-pointer">
                                <svg x-show="!isSavingCustom" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span x-text="isSavingCustom ? 'Menyimpan...' : 'Simpan Jam Custom'"></span>
                            </button>
                        </div>

                    </div>
                </div>
            </div>
        @endif

    </div>
</x-layouts.app>
