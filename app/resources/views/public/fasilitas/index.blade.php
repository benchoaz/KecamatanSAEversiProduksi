@extends('layouts.public')

@section('title', 'Peminjaman Fasilitas Publik — ' . appProfile()->full_region_name)

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 pt-6 sm:pt-10 pb-24 lg:pb-12">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-8">
        <div class="h-1 w-full bg-teal-700"></div>
        <div class="p-6 sm:p-8 flex flex-col lg:flex-row lg:items-end justify-between gap-6">
            <div>
                <div class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-teal-800 bg-teal-50 border border-teal-200 px-3 py-1 rounded-full mb-3">
                    <i class="fas fa-building-columns" aria-hidden="true"></i>
                    <span>Layanan Aset Publik · {{ appProfile()->full_region_name }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    Cek Jadwal &amp; Peminjaman Fasilitas
                </h1>
                <p class="text-sm text-slate-600 mt-2 max-w-2xl">
                    Cek ketersediaan <strong>Aula / Pendopo Kantor</strong> dan <strong>Lapangan Kecamatan</strong> secara transparan dan ajukan pemakaian tanpa perlu datang ke loket.
                </p>
            </div>

            <a href="{{ route('public.fasilitas.track') }}"
                class="w-full lg:w-auto inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-bold transition-colors shrink-0">
                <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                <span>Lacak Kode Booking (PJM-...)</span>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        @forelse($facilities as $fac)
            @php
                $todayInfo = $todaySummary->get($fac->slug);
                $isMaintenance = $fac->status === \App\Models\Facility::STATUS_MAINTENANCE;
            @endphp
            <article class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col justify-between">
                <div>
                    <div class="h-44 bg-gradient-to-br from-teal-900 via-teal-800 to-slate-900 relative flex items-end p-5">
                        @if($fac->cover_image_path)
                            <img src="{{ asset('storage/' . $fac->cover_image_path) }}" alt="{{ $fac->name }}"
                                class="absolute inset-0 w-full h-full object-cover opacity-55">
                        @endif
                        <div class="relative z-10 flex items-center justify-between w-full gap-2">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider px-2.5 py-1 rounded-md bg-white/95 text-teal-900">
                                {{ $fac->category_label }}
                            </span>
                            <span class="text-[11px] font-bold px-2.5 py-1 rounded-md {{ $isMaintenance ? 'bg-amber-200 text-amber-950' : (($todayInfo['is_busy_now'] ?? false) ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-900') }}">
                                {{ $isMaintenance ? 'Sedang Perawatan' : ($todayInfo['status_label'] ?? 'Tersedia Hari Ini') }}
                            </span>
                        </div>
                    </div>

                    <div class="p-5 sm:p-6">
                        <h2 class="text-lg font-extrabold text-slate-900">{{ $fac->name }}</h2>
                        <p class="text-xs text-slate-500 mt-1">
                            <i class="fas fa-map-marker-alt text-teal-700 mr-1" aria-hidden="true"></i>{{ $fac->location_detail ?: appProfile()->full_region_name }}
                        </p>
                        @if($fac->description)
                            <p class="text-xs sm:text-sm text-slate-600 mt-3 leading-relaxed">{{ $fac->description }}</p>
                        @endif

                        <div class="grid grid-cols-2 gap-2.5 mt-4 text-xs">
                            <div class="bg-slate-50 border border-slate-200/80 rounded-xl p-2.5">
                                <div class="text-[10px] font-bold uppercase text-slate-400">Jam Operasional</div>
                                <div class="font-bold text-slate-800 mt-0.5">{{ $fac->operating_hours_label }}</div>
                            </div>
                            <div class="bg-slate-50 border border-slate-200/80 rounded-xl p-2.5">
                                <div class="text-[10px] font-bold uppercase text-slate-400">Kapasitas &amp; Batas</div>
                                <div class="font-bold text-slate-800 mt-0.5">{{ $fac->capacity ? number_format($fac->capacity, 0, ',', '.') . ' org' : 'Area Terbuka' }} · Min H-{{ $fac->min_lead_days }}</div>
                            </div>
                        </div>

                        @if(!empty($fac->amenities))
                            <div class="flex flex-wrap gap-1.5 mt-4">
                                @foreach(array_slice($fac->amenities, 0, 6) as $am)
                                    <span class="text-[11px] font-medium bg-teal-50/70 text-teal-900 border border-teal-200/70 px-2 py-0.5 rounded-md">{{ $am }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <div class="px-5 py-4 sm:px-6 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5 sm:gap-3">
                    <a href="{{ route('public.fasilitas.show', $fac->slug) }}"
                        class="flex-1 inline-flex items-center justify-center gap-1.5 py-2.5 px-4 rounded-xl border border-slate-300 bg-white hover:border-teal-700 hover:text-teal-800 text-xs sm:text-sm font-bold text-slate-800 transition-colors">
                        <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                        <span>Cek Jadwal</span>
                    </a>
                    @if(! $isMaintenance)
                        <a href="{{ route('public.fasilitas.apply', $fac->slug) }}"
                            class="flex-1 inline-flex items-center justify-center gap-1.5 py-2.5 px-4 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-xs sm:text-sm font-bold transition-colors">
                            <i class="fas fa-calendar-plus" aria-hidden="true"></i>
                            <span>Ajukan Pemakaian</span>
                        </a>
                    @else
                        <span class="flex-1 text-center py-2.5 px-4 rounded-xl bg-slate-200 text-slate-500 text-xs sm:text-sm font-bold cursor-not-allowed">
                            Sementara Ditutup
                        </span>
                    @endif
                </div>
            </article>
        @empty
            <div class="md:col-span-2 bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-500">
                Belum ada data fasilitas publik yang aktif.
            </div>
        @endforelse
    </div>
</div>
@endsection
