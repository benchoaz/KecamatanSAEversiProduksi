@extends('layouts.public')

@section('title')
    @yield('stat_title', 'Data Statistik') | {{ appProfile()->full_region_name }}
@endsection

@section('content')
    <!-- Announcements Integration -->
    @include('layouts.partials.public.announcements')

    <!-- Hero Section -->
    <section class="relative pt-32 pb-20 overflow-hidden">
        <div class="absolute inset-0 bg-slate-900">
            @if($isHeroActive && $heroImage)
                <img src="{{ $heroImage }}" alt="{{ $heroImageAlt }}"
                    class="w-full h-full object-cover opacity-30">
            @else
                <div class="absolute inset-0 bg-gradient-to-br from-slate-900 via-slate-800 to-teal-900"></div>
            @endif
            <div class="absolute inset-0 bg-gradient-to-t from-slate-900 via-slate-900/50 to-transparent"></div>
        </div>

        <div class="container mx-auto px-6 relative z-10 text-center">
            <div
                class="inline-flex items-center gap-2 bg-rose-500/10 border border-rose-500/20 rounded-full px-4 py-1.5 mb-6 backdrop-blur-sm">
                <span class="w-2 h-2 rounded-full bg-rose-400 animate-pulse"></span>
                <span class="text-rose-300 text-[10px] font-bold uppercase tracking-widest">Pusat Data & Statistik</span>
            </div>

            <h1 class="text-4xl md:text-5xl lg:text-6xl font-black text-white mb-6 tracking-tight">
                Laporan Demografi <br>
                <span class="text-transparent bg-clip-text bg-gradient-to-r from-teal-400 to-emerald-400">
                    {{ appProfile()->region_name }}
                </span>
            </h1>

            <p class="text-slate-300 max-w-2xl mx-auto text-lg font-medium leading-relaxed">
                Data kependudukan, rincian statistik, dan profil pembangunan seluruh desa di wilayah {{ appProfile()->full_region_name }}.
            </p>
        </div>
    </section>

    <!-- Map Section (Common to Wilayah) -->
    <section id="jelajah" class="py-10 md:py-14 bg-slate-50 relative scroll-mt-24 border-b border-slate-200/80">
        <div class="container mx-auto px-4 sm:px-6 relative z-10">
            <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3 mb-5">
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-[0.08em] text-teal-700 mb-1">
                        Peta Interaktif &middot; {{ appProfile()->region_name }}
                    </div>
                    <h2 class="text-2xl md:text-3xl font-extrabold text-slate-900 tracking-tight leading-tight">
                        Peta Sebaran {{ count($desas) }} Desa
                    </h2>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-600 tabular-nums">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md bg-white border border-slate-200">
                        <i class="fas fa-draw-polygon text-teal-700 text-[11px]" aria-hidden="true"></i>
                        <span>{{ count($desas) }} Desa &middot; {{ number_format((float) ($demografiStats['total_luas'] ?? 0), 2, ',', '.') }} km²</span>
                    </span>
                </div>
            </div>

            @if(! empty($mapPayload))
                <x-public.interactive-map
                    :payload="$mapPayload"
                    map-id="statistikInteractiveMap"
                    :enable-table-sync="request()->routeIs('landing.statistik.index', 'landing.statistik.kesehatan', 'landing.statistik.kesejahteraan')"
                />
            @endif
        </div>
    </section>

    <!-- Main Statistics Section -->
    <div id="demografi" class="py-20 bg-white relative overflow-hidden scroll-mt-20">
        <div class="container mx-auto px-6">
            <!-- Navigation Tabs (Server Side) -->
            <div class="flex flex-wrap justify-center gap-2 mb-12">
                <a href="{{ route('landing.statistik.index') }}" 
                   class="px-5 py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-2 {{ request()->routeIs('landing.statistik.index') ? 'bg-teal-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <i class="fas fa-globe"></i> Umum
                </a>
                <a href="{{ route('landing.statistik.pendidikan') }}" 
                   class="px-5 py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-2 {{ request()->routeIs('landing.statistik.pendidikan') ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <i class="fas fa-graduation-cap"></i> Pendidikan
                </a>
                <a href="{{ route('landing.statistik.pekerjaan') }}" 
                   class="px-5 py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-2 {{ request()->routeIs('landing.statistik.pekerjaan') ? 'bg-orange-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <i class="fas fa-briefcase"></i> Pekerjaan
                </a>
                <a href="{{ route('landing.statistik.agama') }}" 
                   class="px-5 py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-2 {{ request()->routeIs('landing.statistik.agama') ? 'bg-fuchsia-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <i class="fas fa-book-quran"></i> Agama
                </a>
                <a href="{{ route('landing.statistik.kesehatan') }}" 
                   class="px-5 py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-2 {{ request()->routeIs('landing.statistik.kesehatan') ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <i class="fas fa-heart-pulse"></i> Kesehatan
                </a>
                <a href="{{ route('landing.statistik.kesejahteraan') }}" 
                   class="px-5 py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-2 {{ request()->routeIs('landing.statistik.kesejahteraan') ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    <i class="fas fa-chart-pie"></i> DTSEN
                </a>
            </div>

            <!-- Header and Content Slot -->
            <div class="text-center mb-10">
                <div class="inline-flex items-center gap-2 bg-slate-50 text-slate-700 px-4 py-2 rounded-full mb-4 text-[10px] font-black uppercase tracking-widest">
                    <i class="fas fa-table"></i> <span>@yield('stat_badge')</span>
                </div>
                <h2 class="text-3xl md:text-5xl font-black text-slate-800 mb-4">@yield('stat_header')</h2>
                <div class="max-w-3xl mx-auto">
                    @yield('stat_description')
                </div>
            </div>

            @yield('stat_content')
        </div>
    </div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<link rel="stylesheet" href="{{ asset('css/min/common-map.min.css?v=2.1') }}">
<link rel="stylesheet" href="{{ asset('css/public-interactive-map.css?v=20270101.3') }}">
<style>
    .scroll-mt-20 { scroll-margin-top: 5rem; }
</style>
@endpush

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="{{ asset('js/public-interactive-map.js?v=20270101.3') }}" defer></script>
@endpush
