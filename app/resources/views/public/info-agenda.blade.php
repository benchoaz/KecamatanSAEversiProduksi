@extends('layouts.public')

@section('title', 'Info & Agenda Resmi — ' . appProfile()->full_region_name)

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 pt-6 sm:pt-10 pb-24 lg:pb-12">
    {{-- Header Editorial --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-8">
        <div class="h-1 w-full bg-teal-700"></div>
        <div class="p-6 sm:p-8 flex flex-col lg:flex-row lg:items-end justify-between gap-6">
            <div>
                <div class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-teal-800 bg-teal-50 border border-teal-200 px-3 py-1 rounded-full mb-3">
                    <i class="fas fa-calendar-check" aria-hidden="true"></i>
                    <span>Update Resmi · {{ $todayLabel }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    Info Layanan & Agenda {{ appProfile()->full_region_name }}
                </h1>
                <p class="text-sm text-slate-600 mt-2 max-w-2xl">
                    Pengumuman resmi layanan publik dan jadwal kegiatan terverifikasi yang dapat diakses langsung oleh masyarakat.
                </p>
            </div>

            <form method="GET" action="{{ route('public.info-agenda') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 w-full lg:w-auto">
                <input type="hidden" name="periode" value="{{ $period }}">
                <input type="search" name="q" value="{{ $search }}" placeholder="Cari info atau agenda..."
                    class="w-full sm:w-64 text-sm bg-slate-50 border border-slate-300 rounded-xl px-3.5 py-2.5 focus:bg-white focus:border-teal-700 focus:outline-none">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-sm font-bold transition-colors">
                    Cari
                </button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Kolom Kiri: Pengumuman Aktif --}}
        <section class="lg:col-span-5 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                    <i class="fas fa-bullhorn text-teal-700" aria-hidden="true"></i>
                    <span>Pengumuman Aktif ({{ $announcements->count() }})</span>
                </h2>
            </div>

            @forelse($announcements as $ann)
                @php
                    $p = strtolower((string) ($ann->priority ?? 'normal'));
                    $isUrgent = $p === 'urgent';
                    $isImportant = $p === 'important' || $p === 'high';
                    $badgeCls = $isUrgent
                        ? 'bg-rose-50 text-rose-800 border-rose-200'
                        : ($isImportant ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-teal-50 text-teal-800 border-teal-200');
                    $badgeText = $isUrgent ? 'Darurat' : ($isImportant ? 'Penting' : ($ann->target_type === 'service' ? 'Layanan' : 'Info'));
                    $bullets = $scheduleService->formatAnnouncementBullets((string) $ann->content);
                @endphp
                <article class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-2 mb-2.5">
                        <span class="{{ $badgeCls }} border text-[10px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-md">
                            {{ $badgeText }}
                        </span>
                        @if($ann->end_date)
                            <span class="text-[11px] font-semibold text-slate-500">
                                Berlaku s.d. {{ $ann->end_date->translatedFormat('d M Y') }}
                            </span>
                        @endif
                    </div>
                    <h3 class="text-base font-bold text-slate-900 leading-snug mb-2.5">{{ $ann->title }}</h3>
                    @if(count($bullets) > 1)
                        <ul class="space-y-1.5 text-xs sm:text-sm text-slate-600 list-disc ps-4">
                            @foreach($bullets as $b)
                                <li>{{ $b }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ $bullets[0] ?? $ann->content }}</p>
                    @endif
                </article>
            @empty
                <div class="bg-emerald-50/70 border border-emerald-200 rounded-2xl p-6 text-center">
                    <p class="text-sm font-bold text-emerald-900">Seluruh Layanan Berjalan Normal</p>
                    <p class="text-xs text-emerald-700 mt-1">Tidak ada pengumuman gangguan layanan yang aktif saat ini.</p>
                </div>
            @endforelse

            @if(!empty($facilitySummary))
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h3 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Status Fasilitas Hari Ini</h3>
                        @if(\Illuminate\Support\Facades\Route::has('public.fasilitas.index'))
                            <a href="{{ route('public.fasilitas.index') }}" class="text-xs font-bold text-teal-700 hover:text-teal-900">
                                Cek & Pinjam &rarr;
                            </a>
                        @endif
                    </div>
                    <div class="space-y-2">
                        @foreach($facilitySummary as $fac)
                            <div class="flex items-center justify-between gap-2 text-xs bg-slate-50 border border-slate-200/80 rounded-xl px-3 py-2">
                                <span class="font-bold text-slate-800">{{ $fac['name'] }}</span>
                                <span class="font-bold {{ ($fac['is_busy_now'] ?? false) ? 'text-amber-700' : 'text-emerald-700' }}">
                                    {{ $fac['status_label'] }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>

        {{-- Kolom Kanan: Agenda Kegiatan --}}
        <section class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5 pb-4 border-b border-slate-100">
                <h2 class="text-base font-extrabold text-slate-900 uppercase tracking-wide flex items-center gap-2">
                    <i class="fas fa-calendar-day text-teal-700" aria-hidden="true"></i>
                    <span>Agenda Kegiatan ({{ $agendas->count() }})</span>
                </h2>
                <div class="grid grid-cols-3 sm:inline-flex bg-slate-100 p-1 rounded-xl gap-1 w-full sm:w-auto text-center">
                    @foreach(['hari_ini' => 'Hari Ini', 'minggu' => '7 Hari', 'bulan' => '30 Hari'] as $pKey => $pLbl)
                        <a href="{{ route('public.info-agenda', ['periode' => $pKey, 'q' => $search]) }}"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-colors whitespace-nowrap {{ $period === $pKey ? 'bg-white text-teal-800 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                            {{ $pLbl }}
                        </a>
                    @endforeach
                </div>
            </div>

            @forelse($agendas as $ag)
                <article class="flex flex-col sm:flex-row sm:items-start gap-3 py-3.5 border-b border-slate-100 last:border-b-0">
                    <div class="sm:w-36 shrink-0">
                        <div class="text-xs font-extrabold text-teal-800">{{ $ag->relative_day_label }}</div>
                        <div class="text-xs font-semibold text-slate-600 mt-0.5" style="font-variant-numeric: tabular-nums;">
                            {{ $ag->time_range_label }}
                        </div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5 mb-1">
                            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                {{ $ag->category_label }}
                            </span>
                            @if($ag->is_currently_ongoing)
                                <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">
                                    Berlangsung
                                </span>
                            @endif
                            @if($ag->facility_badge_label)
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-teal-50 text-teal-800 border border-teal-200">
                                    <i class="fas fa-building mr-1" aria-hidden="true"></i>{{ $ag->facility_badge_label }}
                                </span>
                            @endif
                        </div>
                        <h3 class="text-sm sm:text-base font-bold text-slate-900">{{ $ag->title }}</h3>
                        <p class="text-xs text-slate-600 mt-1">
                            <i class="fas fa-map-marker-alt text-teal-700 mr-1" aria-hidden="true"></i>{{ $ag->location }}
                            @if($ag->organizer)
                                <span class="mx-1.5 text-slate-300">·</span>{{ $ag->organizer }}
                            @endif
                        </p>
                        @if($ag->description)
                            <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">{{ $ag->description }}</p>
                        @endif
                    </div>
                </article>
            @empty
                <div class="py-10 text-center">
                    <i class="fas fa-calendar-times text-3xl text-slate-300 mb-2" aria-hidden="true"></i>
                    <p class="text-sm font-semibold text-slate-600">Belum ada agenda kegiatan publik pada periode ini.</p>
                </div>
            @endforelse
        </section>
    </div>
</div>
@endsection
