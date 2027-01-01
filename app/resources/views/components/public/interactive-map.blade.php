@props([
    'payload',
    'mapId' => 'publicInteractiveMap',
    'enableTableSync' => false,
])

@php
    $metricButtons = [
        ['key' => 'kepadatan', 'label' => 'Kepadatan', 'icon' => 'fa-users-viewfinder'],
        ['key' => 'penduduk', 'label' => 'Penduduk', 'icon' => 'fa-users'],
        ['key' => 'luas_wilayah', 'label' => 'Luas', 'icon' => 'fa-ruler-combined'],
        ['key' => 'desil1', 'label' => 'Desil 1', 'icon' => 'fa-hand-holding-heart'],
        ['key' => 'rasio_desil1', 'label' => 'Rasio D1%', 'icon' => 'fa-percent'],
        ['key' => 'batas', 'label' => 'Batas', 'icon' => 'fa-draw-polygon'],
    ];
    $defaultMetric = $payload['config']['default_metric'] ?? 'kepadatan';
@endphp

<div class="bs-map-shell"
     data-interactive-map-root
     data-map-id="{{ $mapId }}"
     data-enable-table-sync="{{ $enableTableSync ? 'true' : 'false' }}">

    {{-- Top Toolbar: Search + Action Buttons --}}
    <div class="p-3 sm:p-4 bg-white border-b border-slate-100 space-y-3">
        <div class="flex flex-col lg:flex-row lg:items-center gap-2.5">
            {{-- Village Search --}}
            <div class="relative flex-1 max-w-md">
                <i class="fas fa-magnifying-glass text-slate-400 text-xs absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input type="text"
                       data-role="search-input"
                       autocomplete="off"
                       placeholder="Cari nama atau kode desa..."
                       aria-label="Cari nama atau kode desa"
                       class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-teal-500 focus:outline-none text-xs font-semibold text-slate-800 placeholder:text-slate-400 transition-colors">
                <div data-role="search-results" class="bs-search-results hidden"></div>
            </div>

            {{-- Utility Actions --}}
            <div class="flex flex-wrap items-center gap-1.5 lg:ml-auto">
                <button type="button"
                        data-role="compare-toggle"
                        class="bs-action-toggle inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-bold text-slate-700 transition-colors">
                    <i class="fas fa-code-compare text-amber-600"></i>
                    <span>Bandingkan</span>
                </button>

                <button type="button"
                        data-role="gps-btn"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-teal-200 bg-teal-50 hover:bg-teal-100 text-[11px] font-bold text-teal-800 transition-colors">
                    <i class="fas fa-location-crosshairs"></i>
                    <span>Cek Desa Saya</span>
                </button>

                <button type="button"
                        data-role="csv-btn"
                        title="Unduh ringkasan spasial (CSV)"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-bold text-slate-700 transition-colors">
                    <i class="fas fa-file-csv text-emerald-600"></i>
                    <span class="hidden sm:inline">CSV</span>
                </button>

                <button type="button"
                        data-role="fullscreen-btn"
                        title="Layar Penuh"
                        aria-label="Layar Penuh"
                        class="inline-flex items-center justify-center w-9 h-9 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs transition-colors">
                    <i class="fas fa-expand"></i>
                </button>
            </div>
        </div>

        {{-- Choropleth Metric Switcher --}}
        <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
            @foreach($metricButtons as $mb)
                <button type="button"
                        data-metric="{{ $mb['key'] }}"
                        class="bs-metric-btn {{ $defaultMetric === $mb['key'] ? 'is-active' : '' }} inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-slate-200 bg-slate-50 hover:bg-teal-50 hover:border-teal-300 text-[11px] font-bold text-slate-700 transition-all whitespace-nowrap shrink-0">
                    <i class="fas {{ $mb['icon'] }} text-[10px]"></i>
                    <span>{{ $mb['label'] }}</span>
                </button>
            @endforeach
        </div>

        {{-- Dynamic Quick Highlight Chips --}}
        <div data-role="chips" class="flex items-center gap-1.5 overflow-x-auto pb-0.5"></div>
    </div>

    {{-- Optional GPS Status Banner --}}
    <div data-role="gps-banner" class="hidden"></div>

    {{-- Main Split Body: Canvas + Inspector/Compare Panel --}}
    <div class="bs-map-body flex flex-col lg:flex-row">
        <div class="bs-map-canvas-wrap">
            <div data-role="canvas" class="bs-map-canvas" tabindex="0" aria-label="Peta interaktif wilayah desa"></div>

            {{-- Scroll Guard Hint --}}
            <div data-role="scroll-hint" class="bs-scroll-hint">
                <div class="bs-scroll-hint-pill">
                    <i class="fas fa-computer-mouse mr-1.5 text-teal-400"></i>
                    Tahan <kbd class="px-1.5 py-0.5 rounded bg-white/20 text-[10px]">Ctrl</kbd> + Scroll untuk zoom peta
                </div>
            </div>

            {{-- Floating Top-Left: Basemap Switcher + Layer Menu --}}
            <div class="absolute top-3 left-3 z-[500] flex flex-wrap items-center gap-2">
                <div class="bs-map-glass rounded-xl p-1 flex items-center gap-0.5">
                    <button type="button" data-basemap="light"
                            class="bs-basemap-btn is-active px-2.5 py-1 rounded-lg text-[10px] font-black text-slate-700 transition-colors">
                        Terang
                    </button>
                    <button type="button" data-basemap="satellite"
                            class="bs-basemap-btn px-2.5 py-1 rounded-lg text-[10px] font-black text-slate-700 transition-colors">
                        Satelit
                    </button>
                    <button type="button" data-basemap="osm"
                            class="bs-basemap-btn px-2.5 py-1 rounded-lg text-[10px] font-black text-slate-700 transition-colors">
                        Jalan
                    </button>
                </div>

                <div class="relative">
                    <button type="button"
                            data-role="layer-menu-btn"
                            class="bs-map-glass px-3 py-1.5 rounded-xl text-[10px] font-black text-slate-700 hover:text-teal-700 flex items-center gap-1.5">
                        <i class="fas fa-layer-group"></i>
                        <span>Layer</span>
                    </button>
                    <div data-role="layer-menu"
                         class="hidden absolute left-0 top-full mt-1.5 w-52 bs-map-glass rounded-2xl p-3 space-y-2 text-[11px] font-bold text-slate-700">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" data-layer-toggle="labels" checked class="rounded text-teal-600 focus:ring-teal-500">
                            <span>Label Nama Desa</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" data-layer-toggle="kecamatan" checked class="rounded text-teal-600 focus:ring-teal-500">
                            <span>Batas Kecamatan</span>
                        </label>
                        <div class="border-t border-slate-200/80 pt-2 text-[9px] font-black uppercase tracking-wider text-slate-400">
                            Kategori Titik (POI)
                        </div>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" data-layer-toggle="poi_office" checked class="rounded text-teal-600 focus:ring-teal-500">
                            <span>Kantor &amp; Fasilitas</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" data-layer-toggle="poi_village" checked class="rounded text-teal-600 focus:ring-teal-500">
                            <span>Titik Kantor Desa</span>
                        </label>
                    </div>
                </div>
            </div>

            {{-- Floating Bottom-Left: Dynamic Choropleth Legend --}}
            <div data-role="legend"
                 class="absolute bottom-3 left-3 z-[500] bs-map-glass rounded-2xl px-3.5 py-2.5 min-w-[180px] max-w-[230px]">
            </div>
        </div>

        {{-- Right (Desktop) / Bottom (Mobile): Village Inspector & Compare Panel --}}
        <aside class="bs-map-panel" aria-live="polite">
            <div data-role="panel-content" class="bs-map-panel-scroll"></div>
        </aside>
    </div>

    {{-- Safe single-variable JSON payload --}}
    <script type="application/json" id="{{ $mapId }}-data">@json($payload)</script>
</div>
