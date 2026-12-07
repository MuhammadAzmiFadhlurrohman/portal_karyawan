@extends('layouts.app')

@section('title', 'Jadwal Piket')

@section('content')
<div class="space-y-4">
    {{-- Header --}}
    <div style="background: var(--gomsn-header-bg) !important;" class="gomsn-themed-banner rounded-2xl p-5 sm:p-6 text-white shadow-sm">
        <div class="flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/></svg>
            </div>
            <div>
                <h1 class="text-lg sm:text-xl font-bold tracking-tight text-white">Jadwal Piket</h1>
                <p class="text-xs sm:text-sm text-white/80 mt-0.5">
                    Periode {{ $monthNames[$month] ?? $month }} {{ $year }} &mdash; Khusus hari Sabtu &amp; Minggu
                </p>
            </div>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 sm:p-5">
        <form method="GET" action="{{ route('attendance.piket') }}" class="grid grid-cols-2 sm:flex sm:flex-wrap items-end gap-2.5">
            <div class="col-span-1 sm:w-36">
                <label for="piket-month" class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Bulan</label>
                <select id="piket-month" name="month" class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs sm:text-sm font-medium text-slate-700 focus:border-teal-500 focus:bg-white focus:outline-none">
                    @foreach ($monthNames as $mNum => $mName)
                        <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mName }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-span-1 sm:w-28">
                <label for="piket-year" class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Tahun</label>
                <select id="piket-year" name="year" class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs sm:text-sm font-medium text-slate-700 focus:border-teal-500 focus:bg-white focus:outline-none">
                    @for ($y = now('Asia/Jakarta')->year - 1; $y <= now('Asia/Jakarta')->year + 1; $y++)
                        <option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>
                    @endfor
                </select>
            </div>

            <div class="col-span-2 sm:w-44">
                <label for="piket-division" class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Divisi</label>
                <select id="piket-division" name="division" class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs sm:text-sm font-medium text-slate-700 focus:border-teal-500 focus:bg-white focus:outline-none">
                    <option value="">Semua Divisi</option>
                    @foreach ($allDivisions as $div)
                        <option value="{{ $div }}" @selected($division === $div)>{{ $div }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-span-2 sm:flex-1 sm:min-w-[180px]">
                <label for="piket-search" class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1">Cari Karyawan</label>
                <input id="piket-search" type="text" name="search" value="{{ $search }}" placeholder="Nama atau divisi..."
                       class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs sm:text-sm text-slate-700 placeholder:text-slate-400 focus:border-teal-500 focus:bg-white focus:outline-none">
            </div>

            <div class="col-span-2 sm:w-auto flex items-center gap-2">
                <button type="submit" style="background: var(--gomsn-active-bg) !important;" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 rounded-xl px-4 py-2 text-xs sm:text-sm font-semibold text-white shadow-xs hover:opacity-95 transition cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                    Filter
                </button>
                @if ($division || $search || $month !== now('Asia/Jakarta')->month || $year !== now('Asia/Jakarta')->year)
                    <a href="{{ route('attendance.piket') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-3 py-2 text-xs sm:text-sm font-medium text-slate-600 transition">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- Weekend Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        @foreach ($weekendDates as $dateObj)
            @php
                $dateKey = $dateObj->format('Y-m-d');
                $items = $piketSchedules->get($dateKey, collect());
                $isToday = $dateObj->isSameDay($today);
                $isSunday = $dateObj->isSunday();
                $dayName = $dateObj->isSaturday() ? 'Sabtu' : 'Minggu';
                $monthLabel = $monthNames[$month] ?? $dateObj->translatedFormat('F');
            @endphp
            <div class="bg-white rounded-2xl border {{ $isToday ? 'border-slate-300 shadow-md ring-2 ring-teal-500/20' : 'border-slate-200/80 shadow-xs hover:shadow-sm' }} overflow-hidden flex flex-col transition-shadow">
                {{-- Top Accent Strip --}}
                @if ($isToday)
                    <div class="h-1.5 w-full" style="background: var(--gomsn-active-bg) !important;"></div>
                @else
                    <div class="h-1.5 w-full {{ $isSunday ? 'bg-rose-500' : 'bg-indigo-500' }}"></div>
                @endif

                {{-- Card Header: Tanggal Badge + Hari & Bulan + Jumlah Petugas --}}
                <div class="px-4 py-3 border-b border-slate-100 {{ $isToday ? 'bg-slate-50' : 'bg-white' }} flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-xl flex flex-col items-center justify-center shrink-0 font-bold leading-none {{ $isToday ? 'text-white shadow-xs' : ($isSunday ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'bg-indigo-50 text-indigo-600 border border-indigo-100') }}"
                             @if($isToday) style="background: var(--gomsn-active-bg) !important;" @endif>
                            <span class="text-sm">{{ $dateObj->day }}</span>
                            <span class="text-[9px] uppercase mt-0.5 opacity-80">{{ substr($dayName, 0, 3) }}</span>
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="text-[11px] font-bold uppercase tracking-wider {{ $isSunday ? 'text-rose-600' : 'text-indigo-600' }}">
                                    {{ $dayName }}
                                </span>
                                @if ($isToday)
                                    <span class="px-1.5 py-0.5 rounded-md text-[9px] font-extrabold uppercase tracking-wider text-white" style="background: var(--gomsn-active-bg) !important;">Hari Ini</span>
                                @endif
                            </div>
                            <div class="text-sm font-bold text-slate-800 truncate">
                                {{ $dateObj->day }} {{ $monthLabel }} {{ $year }}
                            </div>
                        </div>
                    </div>

                    <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold {{ $items->isNotEmpty() ? 'bg-slate-100 text-slate-700' : 'bg-slate-50 text-slate-400' }}">
                        {{ $items->count() }} Orang
                    </span>
                </div>

                {{-- Card Body: Daftar Petugas Piket --}}
                <div class="p-3.5 flex-1">
                    @if ($items->isEmpty())
                        <div class="flex flex-col items-center justify-center py-6 text-center">
                            <svg class="w-7 h-7 text-slate-200 mb-1.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <p class="text-xs text-slate-400">Belum ada jadwal piket</p>
                        </div>
                    @else
                        <ul class="divide-y divide-slate-100">
                            @foreach ($items as $sched)
                                @php
                                    $emp = $sched->user;
                                    $shift = $sched->shift;
                                    $empName = $emp->name ?? '-';
                                    $initials = collect(explode(' ', trim($empName)))->filter()->take(2)->map(fn($w) => strtoupper(substr($w, 0, 1)))->implode('');
                                    $sCode = strtoupper($shift->code ?? '');
                                    $badgeClass = match (true) {
                                        str_contains($sCode, 'PA') => 'bg-amber-50 text-amber-700 border-amber-200',
                                        str_contains($sCode, 'PK') => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                        str_contains($sCode, 'CUST') => 'bg-sky-50 text-sky-700 border-sky-200',
                                        default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    };
                                    $startTime = $sched->custom_start_time ?? $shift->start_time ?? null;
                                    $jamMasuk = $startTime ? substr((string) $startTime, 0, 5) : null;
                                @endphp
                                <li class="py-2.5 first:pt-0.5 last:pb-0.5 flex items-center justify-between gap-2.5">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-8 h-8 rounded-lg bg-slate-100 border border-slate-200/70 flex items-center justify-center text-[11px] font-bold text-slate-600 shrink-0">
                                            {{ $initials ?: '?' }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs sm:text-[13px] font-semibold text-slate-800 truncate" title="{{ $empName }}">
                                                {{ $empName }}
                                            </div>
                                            <div class="text-[11px] text-slate-400 truncate">
                                                {{ $emp->division ?? '-' }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        @if ($jamMasuk)
                                            <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600 font-mono text-[10px] font-semibold">
                                                {{ $jamMasuk }}
                                            </span>
                                        @endif
                                        @if ($shift)
                                            <span class="px-2 py-0.5 rounded-md border text-[10px] font-bold {{ $badgeClass }}" title="{{ $shift->name }}">
                                                {{ $shift->code ?? $shift->name }}
                                            </span>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
