@extends('layouts.app')

@section('title', 'Jadwal Piket')

@section('content')
<div class="space-y-4">
    {{-- Header --}}
    <div style="background: linear-gradient(135deg, #04393b 0%, #064e52 55%, #0b686b 100%);" class="rounded-2xl p-5 sm:p-6 text-white shadow-sm">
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
                <button type="submit" class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 rounded-xl bg-teal-600 hover:bg-teal-700 px-4 py-2 text-xs sm:text-sm font-semibold text-white shadow-xs transition">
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
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
        @foreach ($weekendDates as $dateObj)
            @php
                $dateKey = $dateObj->format('Y-m-d');
                $items = $piketSchedules->get($dateKey, collect());
                $isToday = $dateObj->isSameDay($today);
                $dayName = $dateObj->isSaturday() ? 'Sabtu' : 'Minggu';
                $formattedDate = $dateObj->day . ' ' . ($monthNames[$month] ?? $dateObj->translatedFormat('F')) . ' ' . $year;
            @endphp
            <div class="bg-white rounded-2xl border {{ $isToday ? 'border-teal-500 ring-2 ring-teal-500/15' : 'border-slate-200/80' }} shadow-xs overflow-hidden flex flex-col">
                {{-- Card Header: Hari & Tanggal --}}
                <div class="px-4 py-3 border-b {{ $isToday ? 'bg-teal-600 text-white border-teal-600' : 'bg-slate-50/80 text-slate-800 border-slate-200/70' }} flex items-center justify-between gap-2">
                    <div>
                        <div class="text-xs font-bold uppercase tracking-wider {{ $isToday ? 'text-teal-100' : ($dateObj->isSunday() ? 'text-rose-600' : 'text-teal-700') }}">
                            {{ $dayName }}
                        </div>
                        <div class="text-sm sm:text-base font-bold leading-snug">
                            {{ $formattedDate }}
                        </div>
                    </div>
                    @if ($isToday)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white/20 text-white">Hari Ini</span>
                    @endif
                </div>

                {{-- Card Body: Users yang piket --}}
                <div class="p-4 flex-1">
                    @if ($items->isEmpty())
                        <p class="text-xs text-slate-400 italic py-2">Belum ada jadwal piket.</p>
                    @else
                        <ul class="space-y-2">
                            @foreach ($items as $sched)
                                @php
                                    $emp = $sched->user;
                                    $shift = $sched->shift;
                                    $sCode = strtoupper($shift->code ?? '');
                                    $badgeClass = str_contains($sCode, 'PA')
                                        ? 'bg-amber-100 text-amber-800'
                                        : 'bg-indigo-100 text-indigo-700';
                                    $startTime = $sched->custom_start_time ?? $shift->start_time ?? null;
                                    $jamMasuk = $startTime ? substr((string) $startTime, 0, 5) : null;
                                @endphp
                                <li class="flex items-center justify-between gap-2 rounded-xl bg-slate-50/80 border border-slate-100 px-3 py-2">
                                    <div class="min-w-0">
                                        <div class="text-xs sm:text-sm font-semibold text-slate-800 truncate">
                                            {{ $emp->name ?? '-' }}
                                        </div>
                                        <div class="text-[11px] text-slate-400 truncate">
                                            {{ $emp->division ?? '-' }}@if($jamMasuk) &middot; Masuk {{ $jamMasuk }}@endif
                                        </div>
                                    </div>
                                    @if ($shift)
                                        <span class="shrink-0 px-2 py-0.5 rounded-lg text-[10px] font-bold {{ $badgeClass }}" title="{{ $shift->name }}">
                                            {{ $shift->code ?? $shift->name }}
                                        </span>
                                    @endif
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
