@props([
    'payload',
    'mapId' => 'publicInteractiveMap',
    'enableTableSync' => false,
])

@php
    $metricButtons = [
        ['key' => 'kepadatan', 'label' => 'Kepadatan'],
        ['key' => 'penduduk', 'label' => 'Penduduk'],
        ['key' => 'luas_wilayah', 'label' => 'Luas'],
        ['key' => 'desil1', 'label' => 'Desil 1'],
        ['key' => 'rasio_desil1', 'label' => 'Rasio D1%'],
        ['key' => 'batas', 'label' => 'Batas'],
    ];
    $defaultMetric = $payload['config']['default_metric'] ?? 'kepadatan';
    $searchListId = $mapId.'-search-results';
@endphp

<div class="bs-map-shell scroll-mt-24"
     data-interactive-map-root
     data-map-id="{{ $mapId }}"
     data-enable-table-sync="{{ $enableTableSync ? 'true' : 'false' }}">

    {{-- Tier 1: Compact Command Bar --}}
    <div class="bs-toolbar">
        <div class="bs-toolbar-row">
            {{-- Village Search --}}
            <div class="bs-search-wrap">
                <i class="fas fa-magnifying-glass bs-search-icon" aria-hidden="true"></i>
                <input type="text"
                       data-role="search-input"
                       autocomplete="off"
                       role="combobox"
                       aria-autocomplete="list"
                       aria-expanded="false"
                       aria-controls="{{ $searchListId }}"
                       placeholder="Cari desa atau kode..."
                       aria-label="Cari nama atau kode desa"
                       class="bs-search-input">
                <button type="button"
                        data-role="search-clear"
                        aria-label="Hapus pencarian"
                        title="Hapus pencarian"
                        class="bs-search-clear hidden">
                    <i class="fas fa-times" aria-hidden="true"></i>
                </button>
                <div id="{{ $searchListId }}"
                     data-role="search-results"
                     role="listbox"
                     class="bs-search-results hidden"></div>
            </div>

            {{-- Choropleth Segmented Control --}}
            <div class="bs-metric-track" role="group" aria-label="Mode peta tematik">
                @foreach($metricButtons as $mb)
                    <button type="button"
                            data-metric="{{ $mb['key'] }}"
                            aria-pressed="{{ $defaultMetric === $mb['key'] ? 'true' : 'false' }}"
                            class="bs-metric-btn {{ $defaultMetric === $mb['key'] ? 'is-active' : '' }}">
                        {{ $mb['label'] }}
                    </button>
                @endforeach
            </div>

            {{-- Utility Actions --}}
            <div class="bs-toolbar-actions">
                <button type="button"
                        data-role="compare-toggle"
                        aria-pressed="false"
                        class="bs-tool-btn bs-action-toggle">
                    <i class="fas fa-code-compare" aria-hidden="true"></i>
                    <span>Bandingkan</span>
                </button>

                <button type="button"
                        data-role="gps-btn"
                        class="bs-tool-btn bs-tool-btn-accent">
                    <i class="fas fa-location-crosshairs" aria-hidden="true"></i>
                    <span>Cek Desa</span>
                </button>

                <button type="button"
                        data-role="csv-btn"
                        title="Unduh ringkasan spasial (CSV)"
                        aria-label="Unduh ringkasan spasial CSV"
                        class="bs-tool-btn">
                    <i class="fas fa-download" aria-hidden="true"></i>
                    <span class="hidden sm:inline">CSV</span>
                </button>

                <button type="button"
                        data-role="fullscreen-btn"
                        title="Layar Penuh"
                        aria-label="Layar Penuh"
                        class="bs-tool-btn bs-tool-btn-icon">
                    <i class="fas fa-expand" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        {{-- Tier 2: Compact Quick Insights Strip --}}
        <div class="bs-insights-strip">
            <span class="bs-insights-label">Sorotan</span>
            <div data-role="chips" class="bs-chips-scroll"></div>
        </div>
    </div>

    {{-- Optional GPS Status Banner --}}
    <div data-role="gps-banner" class="hidden" role="status"></div>

    {{-- Main Split Body: Canvas + Inspector / Compare Panel --}}
    <div class="bs-map-body flex flex-col lg:flex-row">
        <div class="bs-map-canvas-wrap">
            <div data-role="canvas" class="bs-map-canvas" tabindex="0" aria-label="Peta interaktif wilayah desa"></div>

            {{-- GeoJSON Loading / Error Status Pill --}}
            <div data-role="map-status" class="bs-map-status" role="status">
                <i class="fas fa-spinner fa-spin" aria-hidden="true"></i>
                <span>Memuat peta wilayah...</span>
            </div>

            {{-- Scroll Guard Hint --}}
            <div data-role="scroll-hint" class="bs-scroll-hint" aria-hidden="true">
                <div class="bs-scroll-hint-pill">
                    Tahan <kbd>Ctrl</kbd> + Scroll untuk zoom peta
                </div>
            </div>

            {{-- Floating Top-Left: Basemap Switcher + Layer Menu --}}
            <div class="bs-map-controls-tl">
                <div class="bs-map-floating bs-basemap-track" role="group" aria-label="Pilihan peta dasar">
                    <button type="button" data-basemap="light" aria-pressed="true" class="bs-basemap-btn is-active">
                        Terang
                    </button>
                    <button type="button" data-basemap="satellite" aria-pressed="false" class="bs-basemap-btn">
                        Satelit
                    </button>
                    <button type="button" data-basemap="osm" aria-pressed="false" class="bs-basemap-btn">
                        Jalan
                    </button>
                </div>

                <div class="relative">
                    <button type="button"
                            data-role="layer-menu-btn"
                            aria-expanded="false"
                            aria-controls="{{ $mapId }}-layer-menu"
                            class="bs-map-floating bs-layer-trigger">
                        <i class="fas fa-layer-group" aria-hidden="true"></i>
                        <span>Layer</span>
                    </button>
                    <div id="{{ $mapId }}-layer-menu"
                         data-role="layer-menu"
                         class="hidden bs-map-floating bs-layer-menu">
                        <label class="bs-layer-option">
                            <input type="checkbox" data-layer-toggle="labels" checked>
                            <span>Label Nama Desa</span>
                        </label>
                        <label class="bs-layer-option">
                            <input type="checkbox" data-layer-toggle="kecamatan" checked>
                            <span>Batas Kecamatan</span>
                        </label>
                        <div class="bs-layer-divider">Titik Lokasi (POI)</div>
                        <label class="bs-layer-option">
                            <input type="checkbox" data-layer-toggle="poi_office" checked>
                            <span>Kantor &amp; Fasilitas</span>
                        </label>
                        <label class="bs-layer-option" data-layer-row="poi_village">
                            <input type="checkbox" data-layer-toggle="poi_village" checked>
                            <span>Titik Kantor Desa</span>
                        </label>
                    </div>
                </div>
            </div>

            {{-- Floating Bottom-Left: Dynamic Choropleth Legend --}}
            <div data-role="legend" class="bs-map-floating bs-map-legend"></div>
        </div>

        {{-- Right (Desktop) / Bottom (Mobile): Editorial Inspector & Compare Panel --}}
        <aside class="bs-map-panel" aria-live="polite">
            <div data-role="panel-content" class="bs-map-panel-scroll"></div>
        </aside>
    </div>

    {{-- Safe single-variable JSON payload --}}
    <script type="application/json" id="{{ $mapId }}-data">@json($payload)</script>
</div>
