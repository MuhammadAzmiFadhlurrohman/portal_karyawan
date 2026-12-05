@extends('layouts.app')

@section('title', 'Jadwal Piket')

@section('content')
<div class="space-y-4">
    {{-- Header --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 sm:p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight">Jadwal Piket</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                    Periode {{ $monthNames[$month] ?? $month }} {{ $year }} &mdash; Tampilan seluruh karyawan
                </p>
            </div>
        </div>

        {{-- Filter Bar --}}
        <form method="GET" action="{{ route('attendance.piket') }}" class="mt-4 grid grid-cols-2 sm:flex sm:flex-wrap items-end gap-2.5">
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

    {{-- Legend --}}
    @if ($shifts->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs px-4 py-3 flex flex-wrap items-center gap-2 text-xs">
            <span class="font-semibold text-slate-600 mr-1">Keterangan Shift:</span>
            @foreach ($shifts as $shift)
                @php
                    $code = strtoupper($shift->code ?? $shift->name);
                    $badgeClass = match (true) {
                        str_contains($code, 'PK') => 'bg-indigo-100 text-indigo-700 border-indigo-200',
                        str_contains($code, 'PA') => 'bg-amber-100 text-amber-800 border-amber-200',
                        $shift->is_off ?? false => 'bg-rose-100 text-rose-700 border-rose-200',
                        default => 'bg-teal-50 text-teal-700 border-teal-200',
                    };
                @endphp
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border font-medium {{ $badgeClass }}">
                    <span class="font-bold">{{ $shift->code ?? $shift->name }}</span>
                    <span class="text-[11px] opacity-80">{{ $shift->name }}</span>
                </span>
            @endforeach
        </div>
    @endif

    {{-- Matrix Table --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200">
                        <th class="sticky left-0 z-20 bg-slate-50 px-3 py-2.5 text-left font-bold text-slate-700 min-w-[170px] border-r border-slate-200">
                            Karyawan
                        </th>
                        @for ($d = 1; $d <= $daysInMonth; $d++)
                            @php
                                $dateObj = \Carbon\Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
                                $isWeekend = $dateObj->isWeekend();
                                $isHoliday = $holidays->has($d);
                                $isToday = $dateObj->isSameDay($today);
                            @endphp
                            <th class="px-1.5 py-2 text-center font-semibold min-w-[38px] border-r border-slate-100 {{ $isToday ? 'bg-teal-600 text-white' : ($isHoliday ? 'bg-rose-50 text-rose-700' : ($isWeekend ? 'bg-slate-100 text-slate-500' : 'text-slate-600')) }}"
                                @if($isHoliday) title="{{ $holidays[$d]->name ?? 'Hari Libur' }}" @endif>
                                <div class="text-[11px] font-bold leading-tight">{{ $d }}</div>
                                <div class="text-[9px] uppercase opacity-75">{{ $dateObj->translatedFormat('D') }}</div>
                            </th>
                        @endfor
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $emp)
                        @php
                            $empSchedules = $schedulesByUser->get($emp->id, collect());
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="sticky left-0 z-10 bg-white px-3 py-2 border-r border-slate-200">
                                <div class="font-semibold text-slate-800 truncate max-w-[160px]" title="{{ $emp->name }}">{{ $emp->name }}</div>
                                @if ($emp->division)
                                    <div class="text-[10px] text-slate-400 truncate max-w-[160px]">{{ $emp->division }}</div>
                                @endif
                            </td>
                            @for ($d = 1; $d <= $daysInMonth; $d++)
                                @php
                                    $sched = $empSchedules->get($d);
                                    $dateObj = \Carbon\Carbon::createFromDate($year, $month, $d, 'Asia/Jakarta');
                                    $isWeekend = $dateObj->isWeekend();
                                    $isHoliday = $holidays->has($d);
                                    $isToday = $dateObj->isSameDay($today);
                                    $cellBg = $isToday ? 'bg-teal-50/40' : ($isHoliday ? 'bg-rose-50/40' : ($isWeekend ? 'bg-slate-50/70' : ''));
                                @endphp
                                <td class="px-1 py-1.5 text-center border-r border-slate-100 {{ $cellBg }}">
                                    @if ($sched && $sched->shift)
                                        @php
                                            $sCode = strtoupper($sched->shift->code ?? $sched->shift->name);
                                            $pillClass = match (true) {
                                                str_contains($sCode, 'PK') => 'bg-indigo-100 text-indigo-700',
                                                str_contains($sCode, 'PA') => 'bg-amber-100 text-amber-800',
                                                $sched->shift->is_off ?? false => 'bg-rose-100 text-rose-700',
                                                default => 'bg-teal-100 text-teal-800',
                                            };
                                        @endphp
                                        <span class="inline-block px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $pillClass }}"
                                              title="{{ $sched->shift->name }}">
                                            {{ $sched->shift->code ?? \Illuminate\Support\Str::limit($sched->shift->name, 4, '') }}
                                        </span>
                                    @else
                                        <span class="text-slate-300">-</span>
                                    @endif
                                </td>
                            @endfor
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $daysInMonth + 1 }}" class="px-4 py-8 text-center text-slate-400">
                                Tidak ada data karyawan yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
