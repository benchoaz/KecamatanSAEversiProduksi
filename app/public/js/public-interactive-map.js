/* =====================================================================
 * Public Interactive Choropleth Map (White-Label, Zero-PII)
 * Authoritative civic cartographic UI + client-side GIS utilities.
 * ===================================================================== */
(function () {
    'use strict';

    const NUM_ID = new Intl.NumberFormat('id-ID');
    const DEC1_ID = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    const DEC2_ID = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const FIT_OPTIONS = {
        paddingTopLeft: [28, 56],
        paddingBottomRight: [28, 56],
    };

    const CATEGORICAL_COLORS = [
        '#0f766e', '#0369a1', '#1d4ed8', '#4338ca', '#6d28d9',
        '#7e22ce', '#a21caf', '#be185d', '#b91c1c', '#c2410c',
        '#b45309', '#a16207', '#4d7c0f', '#15803d', '#166534',
        '#3f6212', '#115e59',
    ];

    const METRIC_DEFS = {
        kepadatan: {
            label: 'Kepadatan',
            unit: 'jiwa/km²',
            ramp: ['#ccfbf1', '#5eead4', '#14b8a6', '#0f766e', '#115e59'],
            format: (v) => NUM_ID.format(Math.round(Number(v || 0))),
            formatFull: (v) => `${NUM_ID.format(Math.round(Number(v || 0)))} jiwa/km²`,
            shortLabel: (v) => `${NUM_ID.format(Math.round(Number(v || 0)))}/km²`,
        },
        penduduk: {
            label: 'Penduduk',
            unit: 'jiwa',
            ramp: ['#dbeafe', '#93c5fd', '#3b82f6', '#1d4ed8', '#1e3a8a'],
            format: (v) => NUM_ID.format(Math.round(Number(v || 0))),
            formatFull: (v) => `${NUM_ID.format(Math.round(Number(v || 0)))} jiwa`,
            shortLabel: (v) => `${NUM_ID.format(Math.round(Number(v || 0)))}`,
        },
        luas_wilayah: {
            label: 'Luas Wilayah',
            unit: 'km²',
            ramp: ['#fef3c7', '#fcd34d', '#f59e0b', '#d97706', '#92400e'],
            format: (v) => DEC2_ID.format(Number(v || 0)),
            formatFull: (v) => `${DEC2_ID.format(Number(v || 0))} km²`,
            shortLabel: (v) => `${DEC2_ID.format(Number(v || 0))} km²`,
        },
        desil1: {
            label: 'Desil 1',
            unit: 'KK',
            ramp: ['#ffe4e6', '#fda4af', '#fb7185', '#e11d48', '#881337'],
            format: (v) => NUM_ID.format(Math.round(Number(v || 0))),
            formatFull: (v) => `${NUM_ID.format(Math.round(Number(v || 0)))} KK`,
            shortLabel: (v) => `${NUM_ID.format(Math.round(Number(v || 0)))} KK`,
        },
        rasio_desil1: {
            label: 'Rasio D1/KK',
            unit: '%',
            ramp: ['#fae8ff', '#e879f9', '#c026d3', '#a21caf', '#581c87'],
            format: (v) => `${DEC1_ID.format(Number(v || 0))}%`,
            formatFull: (v) => `${DEC1_ID.format(Number(v || 0))}% KK`,
            shortLabel: (v) => `${DEC1_ID.format(Number(v || 0))}%`,
        },
        batas: {
            label: 'Batas Wilayah',
            unit: '',
            ramp: CATEGORICAL_COLORS,
            format: () => '',
            formatFull: () => 'Batas Administrasi',
            shortLabel: () => '',
        },
    };

    function createBasemapLayers() {
        // Esri ArcGIS REST tile servers use {z}/{y}/{x} coordinate ordering.
        return {
            light: L.layerGroup([
                L.tileLayer(
                    'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Base/MapServer/tile/{z}/{y}/{x}',
                    { maxNativeZoom: 16, maxZoom: 19, attribution: 'Tiles &copy; Esri' }
                ),
                L.tileLayer(
                    'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Reference/MapServer/tile/{z}/{y}/{x}',
                    { maxNativeZoom: 16, maxZoom: 19, opacity: 0.85 }
                ),
            ]),
            satellite: L.tileLayer(
                'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                { maxNativeZoom: 18, maxZoom: 19, attribution: 'Tiles &copy; Esri' }
            ),
            osm: L.tileLayer(
                'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                { maxNativeZoom: 19, maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }
            ),
        };
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[ch]));
    }

    function isSafeHttpUrl(url) {
        if (!url || typeof url !== 'string') return false;
        const trimmed = url.trim();
        if (!trimmed || trimmed.startsWith('//')) return false;
        try {
            const parsed = new URL(trimmed);
            return (parsed.protocol === 'http:' || parsed.protocol === 'https:')
                && Boolean(parsed.hostname)
                && parsed.hostname.includes('.');
        } catch (_) {
            return false;
        }
    }

    function formatDisplayHost(url) {
        try {
            return new URL(url.trim()).hostname.replace(/^www\./i, '');
        } catch (_) {
            return url;
        }
    }

    function cssEscape(value) {
        const s = String(value ?? '');
        if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
            return CSS.escape(s);
        }
        return s.replace(/["\\#.:[\]]/g, '\\$&');
    }

    function clampPct(value) {
        const n = Number(value);
        if (!Number.isFinite(n)) return 0;
        return Math.max(0, Math.min(100, n));
    }

    function normalizeGeoKey(val) {
        return String(val ?? '')
            .replace(/^(desa|kelurahan|kecamatan|kec\.?)\s+/i, '')
            .replace(/[^a-z0-9]/gi, '')
            .toLowerCase();
    }

    function getGeoName(props) {
        return String(
            props?.nama_desa || props?.name || props?.T_DESA || props?.WADMKD ||
            props?.T_KEC || props?.WADMKC || props?.NM_KEC || props?.nm_kecamatan ||
            props?.NAMOBJ || props?.village_name || props?.NAME || ''
        ).trim();
    }

    function getGeoCode(props) {
        return String(props?.kode_desa || props?.KDEPUM || '').trim();
    }

    function hexToRgb(hex) {
        const clean = hex.replace('#', '');
        const num = parseInt(clean, 16);
        return [(num >> 16) & 255, (num >> 8) & 255, num & 255];
    }

    function interpolateColor(ramp, t) {
        const clamped = Math.max(0, Math.min(1, t));
        if (ramp.length === 1) return ramp[0];
        const scaled = clamped * (ramp.length - 1);
        const low = Math.floor(scaled);
        const high = Math.min(ramp.length - 1, low + 1);
        const frac = scaled - low;
        const c1 = hexToRgb(ramp[low]);
        const c2 = hexToRgb(ramp[high]);
        const r = Math.round(c1[0] + (c2[0] - c1[0]) * frac);
        const g = Math.round(c1[1] + (c2[1] - c1[1]) * frac);
        const b = Math.round(c1[2] + (c2[2] - c1[2]) * frac);
        return `rgb(${r}, ${g}, ${b})`;
    }

    // Pure-JS Ray-Casting Point-in-Polygon (100% client-side, zero PII transmitted)
    function pointInRing(lon, lat, ring) {
        let inside = false;
        for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
            const xi = Number(ring[i][0]);
            const yi = Number(ring[i][1]);
            const xj = Number(ring[j][0]);
            const yj = Number(ring[j][1]);
            const intersect = ((yi > lat) !== (yj > lat))
                && (lon < ((xj - xi) * (lat - yi)) / ((yj - yi) || 1e-12) + xi);
            if (intersect) inside = !inside;
        }
        return inside;
    }

    function pointInPolygonCoords(lon, lat, polygonCoords) {
        if (!Array.isArray(polygonCoords) || polygonCoords.length === 0) return false;
        if (!pointInRing(lon, lat, polygonCoords[0])) return false;
        for (let h = 1; h < polygonCoords.length; h++) {
            if (pointInRing(lon, lat, polygonCoords[h])) return false;
        }
        return true;
    }

    function pointInGeometry(lon, lat, geometry) {
        if (!geometry || !geometry.type || !Array.isArray(geometry.coordinates)) return false;
        if (geometry.type === 'Polygon') {
            return pointInPolygonCoords(lon, lat, geometry.coordinates);
        }
        if (geometry.type === 'MultiPolygon') {
            return geometry.coordinates.some((poly) => pointInPolygonCoords(lon, lat, poly));
        }
        return false;
    }

    function sanitizeCsvCell(val) {
        const s = String(val ?? '');
        const safe = /^[\s]*[=+\-@\t\r\n]/.test(s) ? `'${s}` : s;
        return `"${safe.replace(/"/g, '""')}"`;
    }

    function slugify(text) {
        return String(text || 'wilayah')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '') || 'wilayah';
    }

    function initMapInstance(rootEl) {
        if (typeof L === 'undefined') return null;

        const mapId = rootEl.getAttribute('data-map-id');
        const dataScript = mapId ? document.getElementById(`${mapId}-data`) : null;
        if (!dataScript) return null;

        let payload;
        try {
            payload = JSON.parse(dataScript.textContent || '{}');
        } catch (_) {
            return null;
        }

        const config = payload.config || {};
        const summary = payload.summary || {};
        const villages = Array.isArray(payload.villages) ? payload.villages : [];
        const enableTableSync = rootEl.getAttribute('data-enable-table-sync') === 'true';

        const byCode = new Map();
        const byName = new Map();
        villages.forEach((v) => {
            if (v.kode_desa) byCode.set(String(v.kode_desa), v);
            byName.set(normalizeGeoKey(v.nama_desa), v);
        });

        const findVillage = (props) => {
            const code = getGeoCode(props);
            if (code && byCode.has(code)) return byCode.get(code);
            return byName.get(normalizeGeoKey(getGeoName(props))) || null;
        };

        // DOM references
        const canvasEl = rootEl.querySelector('[data-role="canvas"]');
        const panelContainer = rootEl.querySelector('.bs-map-panel');
        const panelEl = rootEl.querySelector('[data-role="panel-content"]');
        const searchInput = rootEl.querySelector('[data-role="search-input"]');
        const searchClearBtn = rootEl.querySelector('[data-role="search-clear"]');
        const searchResults = rootEl.querySelector('[data-role="search-results"]');
        const chipsContainer = rootEl.querySelector('[data-role="chips"]');
        const legendEl = rootEl.querySelector('[data-role="legend"]');
        const statusEl = rootEl.querySelector('[data-role="map-status"]');
        const scrollHintEl = rootEl.querySelector('[data-role="scroll-hint"]');
        const gpsBannerEl = rootEl.querySelector('[data-role="gps-banner"]');
        const layerMenuBtn = rootEl.querySelector('[data-role="layer-menu-btn"]');
        const layerMenuEl = rootEl.querySelector('[data-role="layer-menu"]');
        const compareToggleBtn = rootEl.querySelector('[data-role="compare-toggle"]');
        const gpsBtn = rootEl.querySelector('[data-role="gps-btn"]');
        const csvBtn = rootEl.querySelector('[data-role="csv-btn"]');
        const fullscreenBtn = rootEl.querySelector('[data-role="fullscreen-btn"]');

        if (!canvasEl || !panelEl) return null;

        const setMapStatus = (mode, text) => {
            if (!statusEl) return;
            if (mode === 'hidden') {
                statusEl.classList.add('hidden');
                return;
            }
            statusEl.classList.remove('hidden', 'is-error');
            if (mode === 'error') {
                statusEl.classList.add('is-error');
                statusEl.innerHTML = `<i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>${escapeHtml(text)}</span>`;
            } else {
                statusEl.innerHTML = `<i class="fas fa-spinner fa-spin" aria-hidden="true"></i><span>${escapeHtml(text)}</span>`;
            }
        };

        // Mutable UI state
        const state = {
            metric: METRIC_DEFS[config.default_metric] ? config.default_metric : 'kepadatan',
            basemap: 'light',
            selectedCode: null,
            compareMode: false,
            compareA: null,
            compareB: null,
            showLabels: true,
            showKecamatan: true,
            showPoiOffice: true,
            showPoiVillage: true,
            initialBounds: null,
            metricStats: {},
            featuresByCode: new Map(),
            layersByCode: new Map(),
            rawDesaFeatures: [],
        };

        const computeMetricStats = () => {
            Object.keys(METRIC_DEFS).forEach((key) => {
                if (key === 'batas') return;
                const vals = villages
                    .map((v) => Number(v[key] ?? 0))
                    .filter((n) => Number.isFinite(n) && n > 0)
                    .sort((a, b) => a - b);
                if (vals.length === 0) {
                    state.metricStats[key] = { min: 0, mid: 0, max: 0 };
                    return;
                }
                const midIdx = Math.floor(vals.length / 2);
                const mid = vals.length % 2 === 1 ? vals[midIdx] : (vals[midIdx - 1] + vals[midIdx]) / 2;
                state.metricStats[key] = { min: vals[0], mid, max: vals[vals.length - 1] };
            });
        };
        computeMetricStats();

        // Initialize Leaflet Map
        const center = Array.isArray(config.center) && config.center.length === 2
            ? [Number(config.center[0]), Number(config.center[1])]
            : [-7.7806106, 113.4765029];

        const officePin = config.office_pin
            && Number.isFinite(Number(config.office_pin.lat))
            && Number.isFinite(Number(config.office_pin.lng))
            ? {
                name: String(config.office_pin.name || 'Kantor Pemerintahan'),
                lat: Number(config.office_pin.lat),
                lng: Number(config.office_pin.lng),
                fromProfile: Boolean(config.office_pin.from_profile),
                mapUrl: String(config.office_pin.map_url || ''),
            }
            : null;

        const map = L.map(canvasEl, {
            center,
            zoom: 13,
            zoomSnap: 0.25,
            zoomDelta: 0.5,
            scrollWheelZoom: false,
            doubleClickZoom: false,
            attributionControl: true,
            zoomControl: false,
        });

        L.control.zoom({ position: 'topright' }).addTo(map);

        const ResetControl = L.Control.extend({
            options: { position: 'topright' },
            onAdd: function () {
                const btn = L.DomUtil.create('div', 'leaflet-control-reset');
                btn.title = 'Reset Zoom & Posisi';
                btn.setAttribute('role', 'button');
                btn.setAttribute('tabindex', '0');
                btn.setAttribute('aria-label', 'Reset Zoom dan Posisi Peta');
                btn.innerHTML = '<i class="fas fa-crosshairs" aria-hidden="true"></i>';
                const doReset = (e) => {
                    L.DomEvent.stopPropagation(e);
                    closeVillagePopup();
                    if (state.initialBounds && state.initialBounds.isValid()) {
                        map.fitBounds(state.initialBounds, { ...FIT_OPTIONS, animate: true, duration: 0.35 });
                    } else {
                        map.flyTo(center, 13, { duration: 0.35 });
                    }
                };
                L.DomEvent.on(btn, 'click', doReset);
                L.DomEvent.on(btn, 'keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        doReset(e);
                    }
                });
                return btn;
            },
        });
        map.addControl(new ResetControl());

        // Basemaps
        const basemapLayers = createBasemapLayers();
        basemapLayers.light.addTo(map);

        // Feature layers
        const kecamatanGroup = L.layerGroup().addTo(map);
        const desaGroup = L.layerGroup().addTo(map);
        const poiOfficeGroup = L.layerGroup().addTo(map);
        const poiVillageGroup = L.layerGroup().addTo(map);
        const gpsGroup = L.layerGroup().addTo(map);

        const villagePopup = L.popup({
            className: 'bs-village-popup',
            maxWidth: 260,
            minWidth: 210,
            closeButton: true,
            autoPan: true,
            autoPanPaddingTopLeft: [24, 64],
            autoPanPaddingBottomRight: [24, 64],
            offset: [0, -6],
        });

        const focusBounds = (bounds, maxZoom = 14.25) => {
            if (!bounds || !bounds.isValid()) return;
            map.fitBounds(bounds, {
                padding: [56, 56],
                maxZoom,
                animate: true,
                duration: 0.35,
            });
        };

        const closeVillagePopup = () => {
            if (map.hasLayer(villagePopup)) {
                map.closePopup(villagePopup);
            }
        };

        const openVillagePopup = (village, layer, anchorLatLng = null) => {
            if (!village || !layer) return;
            const anchor = anchorLatLng || layer.getBounds().getCenter();
            const isChoropleth = state.metric !== 'batas';
            const metricLine = isChoropleth
                ? `${METRIC_DEFS[state.metric].label}: ${METRIC_DEFS[state.metric].formatFull(village[state.metric])}`
                : `${NUM_ID.format(village.penduduk)} jiwa · ${DEC2_ID.format(village.luas_wilayah)} km²`;

            const ctaHtml = isSafeHttpUrl(village.website)
                ? `<a href="${escapeHtml(village.website)}" target="_blank" rel="noopener noreferrer" class="bs-map-popup-cta">
                        <span class="min-w-0">
                            <span class="bs-map-popup-cta-label">Buka Portal Desa</span>
                            <span class="bs-map-popup-cta-host">${escapeHtml(formatDisplayHost(village.website))}</span>
                        </span>
                        <i class="fas fa-arrow-up-right-from-square text-[11px] shrink-0" aria-hidden="true"></i>
                   </a>`
                : `<div class="bs-map-popup-empty">Portal desa belum terdaftar</div>`;

            const html = `
                <div class="bs-village-popup-card">
                    <div>
                        <div class="bs-village-popup-eyebrow">Desa</div>
                        <div class="bs-village-popup-title">${escapeHtml(village.nama_desa)}</div>
                        <div class="bs-village-popup-metric">${escapeHtml(metricLine)}</div>
                    </div>
                    ${ctaHtml}
                    <button type="button" data-popup-scroll-inspector class="bs-map-popup-detail-btn">
                        <i class="fas fa-chart-simple text-[10px]" aria-hidden="true"></i>
                        <span>Lihat Detail Statistik</span>
                    </button>
                </div>
            `;

            villagePopup.setLatLng(anchor).setContent(html).openOn(map);
            const detailBtn = villagePopup.getElement()?.querySelector('[data-popup-scroll-inspector]');
            if (detailBtn) {
                detailBtn.addEventListener('click', (ev) => {
                    ev.preventDefault();
                    ev.stopPropagation();
                    panelContainer?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            }
        };

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && map.hasLayer(villagePopup)) {
                closeVillagePopup();
            }
        });

        const setBasemap = (key) => {
            if (!basemapLayers[key] || state.basemap === key) return;
            map.removeLayer(basemapLayers[state.basemap]);
            basemapLayers[key].addTo(map);
            state.basemap = key;
            rootEl.classList.toggle('bs-basemap-satellite', key === 'satellite');
            rootEl.querySelectorAll('[data-basemap]').forEach((btn) => {
                const active = btn.getAttribute('data-basemap') === key;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            refreshPolygonStyles();
        };

        const updateZoomClass = () => {
            const z = map.getZoom();
            rootEl.classList.toggle('bs-zoom-low', z < 12.25);
            rootEl.classList.toggle('bs-zoom-mid', z >= 12.25 && z < 13.75);
            rootEl.classList.toggle('bs-zoom-high', z >= 13.75);
        };
        map.on('zoomend', updateZoomClass);
        updateZoomClass();

        // Scroll guard: Ctrl/Cmd + wheel zooms map; normal wheel scrolls page
        let scrollHintTimer = null;
        canvasEl.addEventListener('wheel', (e) => {
            if (e.ctrlKey || e.metaKey) {
                e.preventDefault();
                e.stopPropagation();
                const delta = e.deltaY < 0 ? 0.5 : -0.5;
                map.setZoom(map.getZoom() + delta);
            } else if (scrollHintEl) {
                scrollHintEl.classList.add('is-visible');
                clearTimeout(scrollHintTimer);
                scrollHintTimer = setTimeout(() => scrollHintEl.classList.remove('is-visible'), 1100);
            }
        }, { passive: false });

        const getFillColor = (village, idx) => {
            const def = METRIC_DEFS[state.metric];
            if (state.metric === 'batas') {
                return CATEGORICAL_COLORS[idx % CATEGORICAL_COLORS.length];
            }
            const stats = state.metricStats[state.metric] || { min: 0, max: 0 };
            const val = Number(village?.[state.metric] ?? 0);
            if (!Number.isFinite(val) || val <= 0) return '#e2e8f0';
            if (stats.max <= stats.min) return def.ramp[2];
            const t = (val - stats.min) / (stats.max - stats.min);
            return interpolateColor(def.ramp, t);
        };

        const buildTooltipHtml = (village, fallbackName) => {
            const labelName = village?.nama_desa || fallbackName || 'Desa';
            const def = METRIC_DEFS[state.metric];
            let metricHtml = '';
            if (state.metric !== 'batas' && village) {
                const rawVal = Number(village[state.metric] ?? 0);
                if (rawVal > 0) {
                    metricHtml = `<span class="bs-village-label-metric">${escapeHtml(def.shortLabel(rawVal))}</span>`;
                }
            }
            return `<span class="bs-village-label-name">${escapeHtml(labelName)}</span>${metricHtml}`;
        };

        const refreshPolygonStyles = () => {
            const isSat = state.basemap === 'satellite';
            state.layersByCode.forEach((entry, code) => {
                const { layer, village, index } = entry;
                const fillColor = getFillColor(village, index);
                const isSelected = !state.compareMode && state.selectedCode === code;
                const isCompareA = state.compareMode && state.compareA === code;
                const isCompareB = state.compareMode && state.compareB === code;

                let style = {
                    fillColor,
                    fillOpacity: state.metric === 'batas' ? (isSat ? 0.36 : 0.44) : (isSat ? 0.56 : 0.72),
                    color: isSat ? 'rgba(255,255,255,0.78)' : '#ffffff',
                    weight: 1.4,
                    opacity: 1,
                    dashArray: null,
                };

                if (isSelected) {
                    style = {
                        ...style,
                        fillOpacity: 0.88,
                        color: '#0f172a',
                        weight: 3,
                    };
                    if (layer.bringToFront) layer.bringToFront();
                } else if (isCompareA) {
                    style = {
                        ...style,
                        fillOpacity: 0.84,
                        color: '#0f766e',
                        weight: 3.5,
                        dashArray: null,
                    };
                    if (layer.bringToFront) layer.bringToFront();
                } else if (isCompareB) {
                    style = {
                        ...style,
                        fillOpacity: 0.84,
                        color: '#b45309',
                        weight: 3.5,
                        dashArray: '7 5',
                    };
                    if (layer.bringToFront) layer.bringToFront();
                }

                layer.setStyle(style);
                if (layer.getTooltip()) {
                    layer.setTooltipContent(buildTooltipHtml(village, entry.fallbackName));
                }
            });
        };

        const renderLegend = () => {
            if (!legendEl) return;
            const def = METRIC_DEFS[state.metric];
            if (state.metric === 'batas') {
                legendEl.innerHTML = `
                    <div class="bs-legend-title" style="margin-bottom:3px;">Batas Wilayah</div>
                    <p style="font-size:11px;color:#475569;line-height:1.35;margin:0;">
                        ${NUM_ID.format(summary.total_villages || villages.length)} desa di ${escapeHtml(config.region_name || 'kecamatan')}.
                    </p>
                `;
                return;
            }
            const stats = state.metricStats[state.metric] || { min: 0, mid: 0, max: 0 };
            const gradient = `linear-gradient(90deg, ${def.ramp.join(', ')})`;
            legendEl.innerHTML = `
                <div class="bs-legend-head">
                    <span class="bs-legend-title">${escapeHtml(def.label)}</span>
                    <span class="bs-legend-unit">${escapeHtml(def.unit)}</span>
                </div>
                <div class="bs-legend-bar" style="background:${gradient};"></div>
                <div class="bs-legend-ticks">
                    <span>${escapeHtml(def.format(stats.min))}</span>
                    <span style="color:#64748b;">${escapeHtml(def.format(stats.mid))}</span>
                    <span>${escapeHtml(def.format(stats.max))}</span>
                </div>
            `;
        };

        const syncTableRows = (kodeDesa) => {
            if (!enableTableSync) return;
            document.querySelectorAll('tr[data-map-desa-row]').forEach((tr) => {
                const match = Boolean(kodeDesa) && tr.getAttribute('data-desa-kode') === String(kodeDesa);
                tr.classList.toggle('bs-table-row-active', match);
            });
        };

        const getGeometryBadge = (feature) => {
            const geom = feature?.geometry;
            if (!geom) return '';
            if (geom.type === 'MultiPolygon') {
                const blocks = Array.isArray(geom.coordinates) ? geom.coordinates.length : 1;
                return `<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-[10px] font-bold">Exclave &middot; ${blocks} blok</span>`;
            }
            return '';
        };

        const renderOverviewPanel = () => {
            const sortMetric = state.metric === 'batas' ? 'penduduk' : state.metric;
            const sortDef = METRIC_DEFS[sortMetric];
            const top5 = [...villages]
                .sort((a, b) => Number(b[sortMetric] ?? 0) - Number(a[sortMetric] ?? 0))
                .slice(0, 5);
            const maxVal = top5.length > 0 ? Math.max(Number(top5[0][sortMetric] ?? 0), 1) : 1;

            const rowsHtml = top5.map((v, idx) => {
                const val = Number(v[sortMetric] ?? 0);
                const pct = clampPct((val / maxVal) * 100);
                return `
                    <button type="button" data-panel-select-kode="${escapeHtml(v.kode_desa)}"
                        class="w-full text-left py-2 px-2 rounded-md hover:bg-slate-50 transition-colors border-b border-slate-100 last:border-b-0">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <span class="flex items-center gap-2 min-w-0">
                                <span class="text-[10px] font-extrabold text-slate-400 w-4 bs-num">#${idx + 1}</span>
                                <span class="text-xs font-bold text-slate-800 truncate">${escapeHtml(v.nama_desa)}</span>
                            </span>
                            <span class="text-xs font-extrabold text-teal-800 whitespace-nowrap bs-num">${escapeHtml(sortDef.formatFull(val))}</span>
                        </div>
                        <div class="h-1 w-full bg-slate-100 rounded-full overflow-hidden ml-6" style="width:calc(100% - 1.5rem);">
                            <div class="h-full bg-teal-600/80 rounded-full" style="width:${pct}%;"></div>
                        </div>
                    </button>
                `;
            }).join('');

            panelEl.innerHTML = `
                <div class="bs-inspector-head">
                    <div class="min-w-0">
                        <div class="text-[10px] font-extrabold uppercase tracking-[0.07em] text-teal-700 mb-0.5">Ringkasan Wilayah</div>
                        <h3 class="text-base font-extrabold text-slate-900 leading-tight tracking-tight">${escapeHtml(config.full_region_name || config.region_name || 'Wilayah')}</h3>
                    </div>
                </div>
                <div class="bs-inspector-body">
                    <p class="text-xs text-slate-500 leading-relaxed m-0">Pilih area desa pada peta untuk melihat profil lengkap, peringkat, dan tautan portal resmi desa.</p>

                    <div class="bs-summary-grid">
                        <div class="bs-summary-cell">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Desa</div>
                            <div class="text-lg font-extrabold text-slate-900 bs-num mt-0.5">${NUM_ID.format(summary.total_villages || 0)}</div>
                        </div>
                        <div class="bs-summary-cell">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Luas Wilayah</div>
                            <div class="text-lg font-extrabold text-slate-900 bs-num mt-0.5">${DEC2_ID.format(summary.total_luas_km2 || 0)} <span class="text-[11px] font-semibold text-slate-400">km²</span></div>
                        </div>
                        <div class="bs-summary-cell">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Penduduk</div>
                            <div class="text-lg font-extrabold text-slate-900 bs-num mt-0.5">${NUM_ID.format(summary.total_penduduk || 0)}</div>
                        </div>
                        <div class="bs-summary-cell">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Kepadatan</div>
                            <div class="text-lg font-extrabold text-teal-700 bs-num mt-0.5">${NUM_ID.format(summary.avg_kepadatan || 0)} <span class="text-[10px] font-semibold text-slate-400">/km²</span></div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-600 px-2.5 py-2 rounded-md bg-slate-50 border border-slate-200/80 bs-num">
                        <span>Total KK: <strong class="text-slate-900">${NUM_ID.format(summary.total_kk || 0)}</strong></span>
                        <span>Desil 1: <strong class="text-slate-900">${NUM_ID.format(summary.total_desil1 || 0)}</strong> (${DEC1_ID.format(summary.avg_rasio_desil1 || 0)}%)</span>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5 px-1">
                            <span class="text-[10px] font-extrabold uppercase tracking-[0.07em] text-slate-600">Top 5 &middot; ${escapeHtml(sortDef.label)}</span>
                            <span class="text-[10px] font-medium text-slate-400">Klik untuk fokus</span>
                        </div>
                        <div>${rowsHtml || '<p class="text-xs text-slate-400 px-2 py-3">Belum ada data desa.</p>'}</div>
                    </div>
                </div>
            `;

            panelEl.scrollTop = 0;
            panelEl.querySelectorAll('[data-panel-select-kode]').forEach((btn) => {
                btn.addEventListener('click', () => selectVillage(btn.getAttribute('data-panel-select-kode'), true));
            });
        };

        const buildMetricContext = (village, metricKey) => {
            const val = Number(village[metricKey] ?? 0);
            if (metricKey === 'kepadatan') {
                const avg = Number(summary.avg_kepadatan || 0);
                if (avg <= 0) return '';
                const pctDiff = Math.round(((val - avg) / avg) * 100);
                return pctDiff === 0 ? 'Sama dgn rata-rata' : `${pctDiff > 0 ? '+' : ''}${pctDiff}% vs rata-rata`;
            }
            if (metricKey === 'rasio_desil1') {
                const avg = Number(summary.avg_rasio_desil1 || 0);
                const diff = val - avg;
                return Math.abs(diff) < 0.05 ? 'Sama dgn rata-rata' : `${diff > 0 ? '+' : ''}${DEC1_ID.format(diff)} pp vs rata-rata`;
            }
            const totalMap = {
                penduduk: Number(summary.total_penduduk || 0),
                luas_wilayah: Number(summary.total_luas_km2 || 0),
                desil1: Number(summary.total_desil1 || 0),
            };
            const total = totalMap[metricKey] || 0;
            if (total <= 0) return '';
            return `${DEC1_ID.format((val / total) * 100)}% dari total`;
        };

        const renderInspectorPanel = (village, feature) => {
            const totalDesa = summary.total_villages || villages.length;
            const isChoropleth = state.metric !== 'batas';
            const activeDef = isChoropleth ? METRIC_DEFS[state.metric] : null;
            const activeRank = isChoropleth ? (village.ranks?.[state.metric] || '-') : null;
            const activeValText = isChoropleth ? activeDef.formatFull(village[state.metric]) : '';
            const activeContext = isChoropleth ? buildMetricContext(village, state.metric) : '';

            const genderTotal = (village.laki + village.perempuan) || 0;
            const lakiPct = genderTotal > 0 ? clampPct(Math.round((village.laki / genderTotal) * 1000) / 10) : 0;
            const perempuanPct = genderTotal > 0 ? clampPct(Math.round((100 - lakiPct) * 10) / 10) : 0;

            const hasTableRow = enableTableSync && Boolean(document.querySelector(`tr[data-map-desa-row][data-desa-kode="${cssEscape(village.kode_desa)}"]`));

            const portalBlock = isSafeHttpUrl(village.website)
                ? `<a href="${escapeHtml(village.website)}" target="_blank" rel="noopener noreferrer" class="bs-portal-cta">
                        <div class="min-w-0">
                            <div class="bs-portal-cta-label">Buka Portal Desa</div>
                            <div class="bs-portal-cta-host">${escapeHtml(formatDisplayHost(village.website))}</div>
                        </div>
                        <i class="fas fa-arrow-up-right-from-square text-xs shrink-0" aria-hidden="true"></i>
                   </a>`
                : `<div class="bs-portal-empty">
                        <i class="fas fa-globe text-slate-400" aria-hidden="true"></i>
                        <span>Portal desa belum terdaftar</span>
                   </div>`;

            const calloutBlock = isChoropleth
                ? `<div class="bs-metric-callout">
                        <div class="min-w-0">
                            <div class="bs-metric-callout-label">${escapeHtml(activeDef.label)}</div>
                            <div class="bs-metric-callout-value bs-num">${escapeHtml(activeValText)}</div>
                        </div>
                        <div class="bs-metric-callout-meta bs-num">
                            <div>Rank #${escapeHtml(activeRank)}/${totalDesa}</div>
                            ${activeContext ? `<div style="color:#0f766e;">${escapeHtml(activeContext)}</div>` : ''}
                        </div>
                   </div>`
                : '';

            const kvRows = [
                {
                    key: 'penduduk',
                    label: 'Penduduk',
                    val: `${NUM_ID.format(village.penduduk)} jiwa`,
                    rank: village.ranks?.penduduk,
                },
                {
                    key: 'luas_wilayah',
                    label: 'Luas Wilayah',
                    val: `${DEC2_ID.format(village.luas_wilayah)} km²`,
                    rank: village.ranks?.luas_wilayah,
                },
                {
                    key: 'kepadatan',
                    label: 'Kepadatan',
                    val: `${NUM_ID.format(village.kepadatan)} /km²`,
                    rank: village.ranks?.kepadatan,
                },
                {
                    key: 'kk',
                    label: 'Jumlah KK',
                    sub: village.kk > 0 ? `${DEC1_ID.format(village.penduduk / village.kk)} jiwa/KK` : '',
                    val: `${NUM_ID.format(village.kk)} KK`,
                    rank: null,
                },
                {
                    key: 'desil1',
                    label: village.desil_year ? `Desil 1 (${village.desil_year})` : 'Desil 1',
                    val: `${NUM_ID.format(village.desil1)} KK`,
                    rank: village.ranks?.desil1,
                },
                {
                    key: 'rasio_desil1',
                    label: 'Rasio D1 / KK',
                    val: `${DEC1_ID.format(village.rasio_desil1)}%`,
                    rank: village.ranks?.rasio_desil1,
                },
            ];

            if (village.stunting > 0) {
                kvRows.push({
                    key: 'stunting',
                    label: 'Kasus Stunting',
                    val: `${NUM_ID.format(village.stunting)} kasus`,
                    rank: village.ranks?.stunting,
                });
            }

            const kvHtml = kvRows.map((row) => `
                <div class="bs-kv-row ${isChoropleth && state.metric === row.key ? 'is-active' : ''}">
                    <span class="bs-kv-label">
                        <span>${escapeHtml(row.label)}</span>
                        ${row.sub ? `<span class="text-[10px] font-medium text-slate-400">(${escapeHtml(row.sub)})</span>` : ''}
                    </span>
                    <span class="bs-kv-right bs-num">
                        <span class="bs-kv-val">${escapeHtml(row.val)}</span>
                        ${row.rank ? `<span class="bs-kv-rank">#${escapeHtml(row.rank)}</span>` : '<span style="min-width:28px;"></span>'}
                    </span>
                </div>
            `).join('');

            const tableJumpBtn = hasTableRow
                ? `<button type="button" data-action="jump-table" class="bs-tool-btn flex-1">
                        <i class="fas fa-table-list" aria-hidden="true"></i>
                        <span>Lihat di Tabel</span>
                   </button>`
                : '';

            panelEl.innerHTML = `
                <div class="bs-inspector-head">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5 mb-1">
                            <span class="text-[11px] font-bold font-mono text-slate-500">${escapeHtml(village.kode_desa || '-')}</span>
                            ${getGeometryBadge(feature)}
                        </div>
                        <h3 class="text-lg font-extrabold text-slate-900 leading-tight tracking-tight break-words">${escapeHtml(village.nama_desa)}</h3>
                    </div>
                    <button type="button" data-action="close-inspector" class="bs-close-btn" title="Kembali ke ringkasan" aria-label="Kembali ke ringkasan">
                        <i class="fas fa-times text-xs" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="bs-inspector-body">
                    ${portalBlock}
                    ${calloutBlock}

                    <div class="bs-kv-list">${kvHtml}</div>

                    <div class="pt-1">
                        <div class="flex items-center justify-between text-[11px] font-bold mb-1.5 bs-num">
                            <span class="text-slate-700"><span class="inline-block w-2 h-2 rounded-sm bg-blue-600 mr-1.5 align-middle"></span>L: ${NUM_ID.format(village.laki)} <span class="text-slate-400 font-semibold">(${DEC1_ID.format(lakiPct)}%)</span></span>
                            <span class="text-slate-700">P: ${NUM_ID.format(village.perempuan)} <span class="text-slate-400 font-semibold">(${DEC1_ID.format(perempuanPct)}%)</span><span class="inline-block w-2 h-2 rounded-sm bg-rose-500 ml-1.5 align-middle"></span></span>
                        </div>
                        <div class="w-full h-1.5 rounded-full overflow-hidden flex bg-slate-200">
                            <div class="bg-blue-600 h-full" style="width:${lakiPct}%;"></div>
                            <div class="bg-rose-500 h-full" style="width:${perempuanPct}%;"></div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-1">
                        <button type="button" data-action="start-compare" class="bs-tool-btn flex-1">
                            <i class="fas fa-code-compare" aria-hidden="true"></i>
                            <span>Bandingkan</span>
                        </button>
                        ${tableJumpBtn}
                    </div>
                </div>
            `;

            panelEl.scrollTop = 0;
            panelEl.querySelector('[data-action="close-inspector"]')?.addEventListener('click', () => {
                state.selectedCode = null;
                closeVillagePopup();
                refreshPolygonStyles();
                syncTableRows(null);
                renderOverviewPanel();
                window.dispatchEvent(new CustomEvent('besuk:map-select', { detail: { kode_desa: null, nama_desa: null } }));
            });

            panelEl.querySelector('[data-action="start-compare"]')?.addEventListener('click', () => {
                state.compareMode = true;
                state.compareA = village.kode_desa;
                state.compareB = null;
                closeVillagePopup();
                updateCompareToggleUi();
                refreshPolygonStyles();
                renderComparePanel();
            });

            panelEl.querySelector('[data-action="jump-table"]')?.addEventListener('click', () => {
                const row = document.querySelector(`tr[data-map-desa-row][data-desa-kode="${cssEscape(village.kode_desa)}"]`);
                if (row) {
                    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    syncTableRows(village.kode_desa);
                }
            });
        };

        const renderComparePanel = () => {
            const vA = state.compareA ? byCode.get(state.compareA) : null;
            const vB = state.compareB ? byCode.get(state.compareB) : null;

            const buildOptions = (selectedCode) => {
                let html = '<option value="">— Pilih Desa —</option>';
                villages.forEach((v) => {
                    const sel = v.kode_desa === selectedCode ? ' selected' : '';
                    html += `<option value="${escapeHtml(v.kode_desa)}"${sel}>${escapeHtml(v.nama_desa)}</option>`;
                });
                return html;
            };

            const compareMetrics = [
                { key: 'penduduk', label: 'Penduduk', fmt: (n) => NUM_ID.format(Math.round(n)), unit: 'jiwa' },
                { key: 'luas_wilayah', label: 'Luas Wilayah', fmt: (n) => DEC2_ID.format(n), unit: 'km²' },
                { key: 'kepadatan', label: 'Kepadatan', fmt: (n) => NUM_ID.format(Math.round(n)), unit: '/km²' },
                { key: 'kk', label: 'Jumlah KK', fmt: (n) => NUM_ID.format(Math.round(n)), unit: 'KK' },
                { key: 'desil1', label: 'Desil 1', fmt: (n) => NUM_ID.format(Math.round(n)), unit: 'KK' },
                { key: 'rasio_desil1', label: 'Rasio D1/KK', fmt: (n) => `${DEC1_ID.format(n)}%`, unit: '' },
            ];

            let comparisonHtml = '';
            if (vA && vB) {
                const portalLinks = [];
                if (isSafeHttpUrl(vA.website)) {
                    portalLinks.push(`<a href="${escapeHtml(vA.website)}" target="_blank" rel="noopener noreferrer" class="text-[11px] font-bold text-teal-700 hover:underline truncate"><i class="fas fa-arrow-up-right-from-square mr-1 text-[9px]" aria-hidden="true"></i>${escapeHtml(vA.nama_desa)}</a>`);
                }
                if (isSafeHttpUrl(vB.website)) {
                    portalLinks.push(`<a href="${escapeHtml(vB.website)}" target="_blank" rel="noopener noreferrer" class="text-[11px] font-bold text-amber-700 hover:underline truncate"><i class="fas fa-arrow-up-right-from-square mr-1 text-[9px]" aria-hidden="true"></i>${escapeHtml(vB.nama_desa)}</a>`);
                }

                comparisonHtml = `<div class="bs-kv-list">` + compareMetrics.map((m) => {
                    const aVal = Number(vA[m.key] ?? 0);
                    const bVal = Number(vB[m.key] ?? 0);
                    const max = Math.max(aVal, bVal, 1);
                    const aPct = clampPct(Math.round((aVal / max) * 100));
                    const bPct = clampPct(Math.round((bVal / max) * 100));
                    const diff = aVal - bVal;
                    const diffLabel = diff === 0
                        ? 'Sama'
                        : `${diff > 0 ? '+' : ''}${m.key === 'luas_wilayah' ? DEC2_ID.format(diff) : (m.key === 'rasio_desil1' ? `${DEC1_ID.format(diff)} pp` : NUM_ID.format(Math.round(diff)))}`;
                    return `
                        <div class="py-2.5 border-b border-slate-100 last:border-b-0 bs-num">
                            <div class="flex items-center justify-between text-[11px] mb-1.5">
                                <span class="font-bold text-slate-700">${escapeHtml(m.label)}</span>
                                <span class="text-[10px] font-bold text-slate-500">A−B: ${escapeHtml(diffLabel)}</span>
                            </div>
                            <div class="space-y-1.5">
                                <div>
                                    <div class="flex justify-between text-[11px] font-bold text-teal-800 mb-0.5">
                                        <span class="truncate mr-2">A &middot; ${escapeHtml(vA.nama_desa)}</span>
                                        <span class="whitespace-nowrap">${escapeHtml(m.fmt(aVal))} ${escapeHtml(m.unit)}</span>
                                    </div>
                                    <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full bg-teal-600 rounded-full" style="width:${aPct}%;"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-[11px] font-bold text-amber-800 mb-0.5">
                                        <span class="truncate mr-2">B &middot; ${escapeHtml(vB.nama_desa)}</span>
                                        <span class="whitespace-nowrap">${escapeHtml(m.fmt(bVal))} ${escapeHtml(m.unit)}</span>
                                    </div>
                                    <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full bg-amber-600 rounded-full" style="width:${bPct}%;"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('') + `</div>` + (portalLinks.length > 0
                    ? `<div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-3"><span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 shrink-0">Portal</span><div class="flex items-center gap-3 min-w-0">${portalLinks.join('')}</div></div>`
                    : '');
            } else {
                const promptText = vA
                    ? `Desa A dipilih (${vA.nama_desa}). Pilih 1 desa lagi di peta atau daftar B.`
                    : 'Klik 2 area desa pada peta atau pilih melalui daftar di atas.';
                comparisonHtml = `
                    <div class="rounded-md bg-slate-50 border border-dashed border-slate-300 p-4 text-center text-xs font-medium text-slate-600">
                        ${escapeHtml(promptText)}
                    </div>
                `;
            }

            panelEl.innerHTML = `
                <div class="bs-inspector-head">
                    <div>
                        <div class="text-[10px] font-extrabold uppercase tracking-[0.07em] text-amber-700 mb-0.5">Perbandingan</div>
                        <h3 class="text-base font-extrabold text-slate-900 leading-tight">2 Desa Berdampingan</h3>
                    </div>
                    <button type="button" data-action="exit-compare" class="bs-close-btn" title="Tutup mode bandingkan" aria-label="Tutup mode bandingkan">
                        <i class="fas fa-times text-xs" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="bs-inspector-body">
                    <div class="space-y-2.5">
                        <label class="block">
                            <span class="text-[10px] font-extrabold text-teal-700 uppercase tracking-wider flex items-center gap-1.5 mb-1">
                                <span class="w-3 h-0.5 bg-teal-600 inline-block"></span> Desa A (garis solid)
                            </span>
                            <select data-role="compare-select-a" class="w-full h-9 rounded-md border border-slate-300 bg-white px-2.5 text-xs font-bold text-slate-800">
                                ${buildOptions(state.compareA)}
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-[10px] font-extrabold text-amber-700 uppercase tracking-wider flex items-center gap-1.5 mb-1">
                                <span class="w-3 h-0.5 border-t-2 border-dashed border-amber-600 inline-block"></span> Desa B (garis putus)
                            </span>
                            <select data-role="compare-select-b" class="w-full h-9 rounded-md border border-slate-300 bg-white px-2.5 text-xs font-bold text-slate-800">
                                ${buildOptions(state.compareB)}
                            </select>
                        </label>
                        <button type="button" data-action="swap-compare" class="bs-tool-btn w-full">
                            <i class="fas fa-arrow-right-arrow-left" aria-hidden="true"></i>
                            <span>Tukar A &harr; B</span>
                        </button>
                    </div>

                    ${comparisonHtml}
                </div>
            `;

            panelEl.scrollTop = 0;
            const selA = panelEl.querySelector('[data-role="compare-select-a"]');
            const selB = panelEl.querySelector('[data-role="compare-select-b"]');

            selA?.addEventListener('change', () => {
                state.compareA = selA.value || null;
                refreshPolygonStyles();
                fitCompareBounds();
                renderComparePanel();
            });
            selB?.addEventListener('change', () => {
                state.compareB = selB.value || null;
                refreshPolygonStyles();
                fitCompareBounds();
                renderComparePanel();
            });
            panelEl.querySelector('[data-action="swap-compare"]')?.addEventListener('click', () => {
                const tmp = state.compareA;
                state.compareA = state.compareB;
                state.compareB = tmp;
                refreshPolygonStyles();
                renderComparePanel();
            });
            panelEl.querySelector('[data-action="exit-compare"]')?.addEventListener('click', () => {
                state.compareMode = false;
                updateCompareToggleUi();
                refreshPolygonStyles();
                if (state.selectedCode && byCode.has(state.selectedCode)) {
                    renderInspectorPanel(byCode.get(state.selectedCode), state.featuresByCode.get(state.selectedCode));
                } else {
                    renderOverviewPanel();
                }
            });
        };

        const fitCompareBounds = () => {
            const boundsList = [];
            if (state.compareA && state.layersByCode.has(state.compareA)) {
                boundsList.push(state.layersByCode.get(state.compareA).layer.getBounds());
            }
            if (state.compareB && state.layersByCode.has(state.compareB)) {
                boundsList.push(state.layersByCode.get(state.compareB).layer.getBounds());
            }
            if (boundsList.length === 2) {
                const combined = L.latLngBounds(boundsList[0]).extend(boundsList[1]);
                focusBounds(combined, 14.25);
            } else if (boundsList.length === 1) {
                focusBounds(boundsList[0], 14.25);
            }
        };

        const updateCompareToggleUi = () => {
            if (!compareToggleBtn) return;
            compareToggleBtn.classList.toggle('is-active', state.compareMode);
            compareToggleBtn.setAttribute('aria-pressed', state.compareMode ? 'true' : 'false');
        };

        const selectVillage = (kodeDesa, shouldPan = true, anchorLatLng = null) => {
            if (!kodeDesa) return;
            const code = String(kodeDesa);
            const village = byCode.get(code);
            if (!village) return;

            if (state.compareMode) {
                closeVillagePopup();
                if (!state.compareA || (state.compareA && state.compareB)) {
                    state.compareA = code;
                    state.compareB = null;
                } else if (state.compareA !== code) {
                    state.compareB = code;
                }
                refreshPolygonStyles();
                fitCompareBounds();
                renderComparePanel();
                return;
            }

            const alreadySelected = state.selectedCode === code;
            state.selectedCode = code;
            refreshPolygonStyles();
            renderInspectorPanel(village, state.featuresByCode.get(code));
            syncTableRows(code);

            if (state.layersByCode.has(code)) {
                const entry = state.layersByCode.get(code);
                const bounds = entry.layer.getBounds();
                if (shouldPan && !alreadySelected && bounds && bounds.isValid()) {
                    if (anchorLatLng) {
                        if (!map.getBounds().pad(-0.08).contains(bounds) || map.getZoom() < 12.25) {
                            focusBounds(bounds, 14.25);
                        }
                    } else {
                        focusBounds(bounds, 14.25);
                    }
                }
                openVillagePopup(village, entry.layer, anchorLatLng);
            }

            window.dispatchEvent(new CustomEvent('besuk:map-select', {
                detail: { kode_desa: village.kode_desa, nama_desa: village.nama_desa },
            }));
        };

        const setMetric = (metricKey) => {
            if (!METRIC_DEFS[metricKey]) return;
            state.metric = metricKey;
            rootEl.querySelectorAll('[data-metric]').forEach((btn) => {
                const active = btn.getAttribute('data-metric') === metricKey;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            refreshPolygonStyles();
            renderLegend();
            if (!state.compareMode) {
                if (state.selectedCode && byCode.has(state.selectedCode)) {
                    renderInspectorPanel(byCode.get(state.selectedCode), state.featuresByCode.get(state.selectedCode));
                    if (map.hasLayer(villagePopup) && state.layersByCode.has(state.selectedCode)) {
                        openVillagePopup(
                            byCode.get(state.selectedCode),
                            state.layersByCode.get(state.selectedCode).layer,
                            villagePopup.getLatLng()
                        );
                    }
                } else {
                    renderOverviewPanel();
                }
            }
        };

        // Render dynamic highlight chips (including auto-detected MultiPolygon exclaves)
        const renderChips = () => {
            if (!chipsContainer) return;
            const chips = Array.isArray(payload.highlights) ? [...payload.highlights] : [];

            state.rawDesaFeatures.forEach((f) => {
                if (f?.geometry?.type === 'MultiPolygon') {
                    const v = findVillage(f.properties || {});
                    if (v && !chips.some((c) => c.key === `exclave-${v.kode_desa}`)) {
                        const blocks = Array.isArray(f.geometry.coordinates) ? f.geometry.coordinates.length : 2;
                        chips.push({
                            key: `exclave-${v.kode_desa}`,
                            label: `Exclave (${blocks} blok)`,
                            kode_desa: v.kode_desa,
                            nama_desa: v.nama_desa,
                            metric: 'batas',
                            value_label: v.nama_desa,
                        });
                    }
                }
            });

            chipsContainer.innerHTML = chips.map((chip) => `
                <button type="button"
                    data-chip-kode="${escapeHtml(chip.kode_desa)}"
                    data-chip-metric="${escapeHtml(chip.metric)}"
                    class="bs-chip-btn">
                    <span>${escapeHtml(chip.label)}:</span>
                    <span class="bs-chip-name">${escapeHtml(chip.nama_desa)}</span>
                    ${chip.value_label && chip.value_label !== chip.nama_desa ? `<span class="bs-chip-val">${escapeHtml(chip.value_label)}</span>` : ''}
                </button>
            `).join('');

            chipsContainer.querySelectorAll('[data-chip-kode]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const kode = btn.getAttribute('data-chip-kode');
                    const metric = btn.getAttribute('data-chip-metric');
                    if (state.compareMode) {
                        state.compareMode = false;
                        updateCompareToggleUi();
                    }
                    if (metric && METRIC_DEFS[metric]) {
                        setMetric(metric);
                    }
                    selectVillage(kode, true);
                });
            });
        };

        // Wire toolbar controls
        rootEl.querySelectorAll('[data-metric]').forEach((btn) => {
            const active = btn.getAttribute('data-metric') === state.metric;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.addEventListener('click', () => setMetric(btn.getAttribute('data-metric')));
        });

        rootEl.querySelectorAll('[data-basemap]').forEach((btn) => {
            const active = btn.getAttribute('data-basemap') === state.basemap;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.addEventListener('click', () => setBasemap(btn.getAttribute('data-basemap')));
        });

        compareToggleBtn?.addEventListener('click', () => {
            state.compareMode = !state.compareMode;
            updateCompareToggleUi();
            if (state.compareMode) {
                state.compareA = state.selectedCode || null;
                state.compareB = null;
                closeVillagePopup();
                refreshPolygonStyles();
                renderComparePanel();
            } else {
                refreshPolygonStyles();
                if (state.selectedCode && byCode.has(state.selectedCode)) {
                    renderInspectorPanel(byCode.get(state.selectedCode), state.featuresByCode.get(state.selectedCode));
                } else {
                    renderOverviewPanel();
                }
            }
        });

        // Search input + clear button + keyboard navigation
        if (searchInput && searchResults) {
            let activeSearchIdx = -1;

            const setSearchOpen = (open) => {
                searchResults.classList.toggle('hidden', !open);
                searchInput.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (!open) activeSearchIdx = -1;
            };

            const syncClearBtn = () => {
                searchClearBtn?.classList.toggle('hidden', !searchInput.value);
            };

            const updateHighlighted = () => {
                const options = searchResults.querySelectorAll('[data-search-kode]');
                options.forEach((opt, i) => {
                    const isHi = i === activeSearchIdx;
                    opt.classList.toggle('is-highlighted', isHi);
                    opt.setAttribute('aria-selected', isHi ? 'true' : 'false');
                    if (isHi && opt.scrollIntoView) {
                        opt.scrollIntoView({ block: 'nearest' });
                    }
                });
            };

            const renderSearch = () => {
                syncClearBtn();
                const q = searchInput.value.trim().toLowerCase();
                if (!q) {
                    searchResults.innerHTML = '';
                    setSearchOpen(false);
                    return;
                }
                const matches = villages.filter((v) =>
                    v.nama_desa.toLowerCase().includes(q) || v.kode_desa.toLowerCase().includes(q)
                ).slice(0, 8);

                if (matches.length === 0) {
                    searchResults.innerHTML = `<div class="px-3 py-2.5 text-xs text-slate-500">Desa tidak ditemukan.</div>`;
                    setSearchOpen(true);
                    return;
                }

                activeSearchIdx = -1;
                searchResults.innerHTML = matches.map((v) => `
                    <button type="button" role="option" aria-selected="false" data-search-kode="${escapeHtml(v.kode_desa)}" class="bs-search-option">
                        <span class="text-xs font-bold text-slate-800">${escapeHtml(v.nama_desa)}</span>
                        <span class="text-[10px] font-mono text-slate-400">${escapeHtml(v.kode_desa)}</span>
                    </button>
                `).join('');
                setSearchOpen(true);

                searchResults.querySelectorAll('[data-search-kode]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const kode = btn.getAttribute('data-search-kode');
                        const v = byCode.get(kode);
                        searchInput.value = v ? v.nama_desa : '';
                        syncClearBtn();
                        setSearchOpen(false);
                        selectVillage(kode, true);
                    });
                });
            };

            searchInput.addEventListener('input', renderSearch);
            searchInput.addEventListener('focus', () => {
                if (searchInput.value.trim()) renderSearch();
            });
            searchInput.addEventListener('keydown', (e) => {
                const options = searchResults.querySelectorAll('[data-search-kode]');
                if (e.key === 'ArrowDown' && options.length > 0) {
                    e.preventDefault();
                    activeSearchIdx = (activeSearchIdx + 1) % options.length;
                    updateHighlighted();
                } else if (e.key === 'ArrowUp' && options.length > 0) {
                    e.preventDefault();
                    activeSearchIdx = activeSearchIdx <= 0 ? options.length - 1 : activeSearchIdx - 1;
                    updateHighlighted();
                } else if (e.key === 'Enter' && options.length > 0) {
                    e.preventDefault();
                    const pick = activeSearchIdx >= 0 ? options[activeSearchIdx] : options[0];
                    pick?.click();
                } else if (e.key === 'Escape') {
                    setSearchOpen(false);
                }
            });

            searchClearBtn?.addEventListener('click', () => {
                searchInput.value = '';
                searchResults.innerHTML = '';
                syncClearBtn();
                setSearchOpen(false);
                searchInput.focus();
            });

            document.addEventListener('click', (e) => {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target) && !searchClearBtn?.contains(e.target)) {
                    setSearchOpen(false);
                }
            });
        }

        // Layer dropdown toggles + Escape support
        if (layerMenuBtn && layerMenuEl) {
            const setLayerOpen = (open) => {
                layerMenuEl.classList.toggle('hidden', !open);
                layerMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            };
            layerMenuBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                setLayerOpen(layerMenuEl.classList.contains('hidden'));
            });
            document.addEventListener('click', (e) => {
                if (!layerMenuEl.contains(e.target) && !layerMenuBtn.contains(e.target)) {
                    setLayerOpen(false);
                }
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !layerMenuEl.classList.contains('hidden')) {
                    setLayerOpen(false);
                    layerMenuBtn.focus();
                }
            });
        }

        rootEl.querySelectorAll('[data-layer-toggle]').forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                const key = checkbox.getAttribute('data-layer-toggle');
                const checked = checkbox.checked;
                if (key === 'labels') {
                    state.showLabels = checked;
                    rootEl.classList.toggle('bs-hide-labels', !checked);
                } else if (key === 'kecamatan') {
                    state.showKecamatan = checked;
                    if (checked) map.addLayer(kecamatanGroup);
                    else map.removeLayer(kecamatanGroup);
                } else if (key === 'poi_office') {
                    state.showPoiOffice = checked;
                    if (checked) map.addLayer(poiOfficeGroup);
                    else map.removeLayer(poiOfficeGroup);
                } else if (key === 'poi_village') {
                    state.showPoiVillage = checked;
                    if (checked) map.addLayer(poiVillageGroup);
                    else map.removeLayer(poiVillageGroup);
                }
            });
        });

        // Fullscreen toggle (with WebKit fallback)
        if (fullscreenBtn) {
            const canFullscreen = Boolean(rootEl.requestFullscreen || rootEl.webkitRequestFullscreen);
            if (!canFullscreen) {
                fullscreenBtn.classList.add('hidden');
            } else {
                const getFsEl = () => document.fullscreenElement || document.webkitFullscreenElement;
                const updateFsIcon = () => {
                    const isFs = getFsEl() === rootEl;
                    fullscreenBtn.innerHTML = isFs
                        ? '<i class="fas fa-compress" aria-hidden="true"></i>'
                        : '<i class="fas fa-expand" aria-hidden="true"></i>';
                    fullscreenBtn.title = isFs ? 'Keluar Layar Penuh' : 'Layar Penuh';
                    fullscreenBtn.setAttribute('aria-label', fullscreenBtn.title);
                    setTimeout(() => map.invalidateSize(), 180);
                };
                fullscreenBtn.addEventListener('click', () => {
                    if (getFsEl() === rootEl) {
                        (document.exitFullscreen || document.webkitExitFullscreen)?.call(document);
                    } else {
                        (rootEl.requestFullscreen || rootEl.webkitRequestFullscreen)?.call(rootEl);
                    }
                });
                document.addEventListener('fullscreenchange', updateFsIcon);
                document.addEventListener('webkitfullscreenchange', updateFsIcon);
            }
        }

        // GPS Banner helper
        const showGpsBanner = (tone, html) => {
            if (!gpsBannerEl) return;
            const classes = {
                info: 'bg-blue-50 text-blue-900 border-blue-200',
                success: 'bg-emerald-50 text-emerald-900 border-emerald-200',
                warning: 'bg-amber-50 text-amber-900 border-amber-200',
                error: 'bg-rose-50 text-rose-900 border-rose-200',
            };
            gpsBannerEl.className = `px-3.5 py-2 text-xs font-semibold border-b flex items-center justify-between gap-3 ${classes[tone] || classes.info}`;
            gpsBannerEl.innerHTML = `<div>${html}</div><button type="button" data-close-gps aria-label="Tutup pemberitahuan" class="text-current opacity-60 hover:opacity-100"><i class="fas fa-times" aria-hidden="true"></i></button>`;
            gpsBannerEl.classList.remove('hidden');
            gpsBannerEl.querySelector('[data-close-gps]')?.addEventListener('click', () => {
                gpsBannerEl.classList.add('hidden');
            });
        };

        // 100% Client-Side GPS Point-in-Polygon
        gpsBtn?.addEventListener('click', () => {
            if (!navigator.geolocation) {
                showGpsBanner('error', '<i class="fas fa-circle-exclamation mr-1.5" aria-hidden="true"></i>Browser Anda tidak mendukung fitur geolokasi.');
                return;
            }
            if (state.rawDesaFeatures.length === 0) {
                showGpsBanner('warning', '<i class="fas fa-hourglass-half mr-1.5" aria-hidden="true"></i>Batas desa masih dimuat, coba sesaat lagi.');
                return;
            }

            gpsBtn.disabled = true;
            showGpsBanner('info', '<i class="fas fa-spinner fa-spin mr-1.5" aria-hidden="true"></i>Mencari koordinat perangkat secara lokal (tidak dikirim ke server)...');

            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    gpsBtn.disabled = false;
                    const lat = pos.coords.latitude;
                    const lon = pos.coords.longitude;
                    const acc = Math.min(Number(pos.coords.accuracy || 50), 1500);

                    gpsGroup.clearLayers();
                    L.circle([lat, lon], {
                        radius: acc,
                        color: '#2563eb',
                        fillColor: '#3b82f6',
                        fillOpacity: 0.14,
                        weight: 1.5,
                    }).addTo(gpsGroup);
                    L.marker([lat, lon], {
                        icon: L.divIcon({
                            className: 'bs-user-gps-icon',
                            html: '<div class="bs-user-gps-dot"></div>',
                            iconSize: [14, 14],
                            iconAnchor: [7, 7],
                        }),
                    }).addTo(gpsGroup).bindPopup('<div class="p-3 text-xs font-bold text-slate-800">Lokasi Perangkat Anda</div>');

                    let matchedFeature = null;
                    for (const feat of state.rawDesaFeatures) {
                        if (pointInGeometry(lon, lat, feat.geometry)) {
                            matchedFeature = feat;
                            break;
                        }
                    }

                    if (matchedFeature) {
                        const matchedVillage = findVillage(matchedFeature.properties || {});
                        const displayName = matchedVillage?.nama_desa || getGeoName(matchedFeature.properties || {}) || 'Desa';
                        showGpsBanner(
                            'success',
                            `<i class="fas fa-location-crosshairs mr-1.5" aria-hidden="true"></i>Lokasi Anda berada di <strong>Desa ${escapeHtml(displayName)}</strong> (diproses lokal di browser).`
                        );
                        if (matchedVillage) {
                            if (state.compareMode) {
                                state.compareMode = false;
                                updateCompareToggleUi();
                            }
                            selectVillage(matchedVillage.kode_desa, true);
                        } else {
                            map.flyTo([lat, lon], 15, { duration: 0.7 });
                        }
                    } else {
                        showGpsBanner(
                            'warning',
                            `<i class="fas fa-map-pin mr-1.5" aria-hidden="true"></i>Lokasi Anda berada di luar batas wilayah <strong>${escapeHtml(config.region_name || 'kecamatan')}</strong>.`
                        );
                        map.flyTo([lat, lon], 13, { duration: 0.7 });
                    }
                },
                (err) => {
                    gpsBtn.disabled = false;
                    const msg = err && err.code === 1
                        ? 'Izin lokasi ditolak. Aktifkan izin lokasi di browser untuk menggunakan fitur ini.'
                        : 'Tidak dapat memperoleh lokasi perangkat saat ini.';
                    showGpsBanner('error', `<i class="fas fa-circle-exclamation mr-1.5" aria-hidden="true"></i>${escapeHtml(msg)}`);
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
            );
        });

        // Client-side CSV Export (with formula-injection guard + website URL)
        csvBtn?.addEventListener('click', () => {
            if (villages.length === 0) return;
            const headers = [
                'Kode Desa', 'Nama Desa', 'Website Desa', 'Penduduk', 'KK', 'Laki-Laki',
                'Perempuan', 'Luas (km2)', 'Kepadatan (jiwa/km2)', 'Desil 1', 'Tahun Desil',
                'Rasio Desil 1 (%)', 'Stunting',
            ];
            const lines = [headers.map(sanitizeCsvCell).join(',')];
            villages.forEach((v) => {
                lines.push([
                    v.kode_desa, v.nama_desa, isSafeHttpUrl(v.website) ? v.website : '',
                    v.penduduk, v.kk, v.laki, v.perempuan,
                    v.luas_wilayah, v.kepadatan, v.desil1, v.desil_year ?? '', v.rasio_desil1, v.stunting,
                ].map(sanitizeCsvCell).join(','));
            });
            const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `ringkasan-spasial-${slugify(config.region_name)}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        });

        // Two-way sync: table rows & jump buttons -> map
        if (enableTableSync) {
            const jumpToMap = (kode) => {
                if (!kode) return;
                if (state.compareMode) {
                    state.compareMode = false;
                    updateCompareToggleUi();
                }
                rootEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                selectVillage(kode, true);
            };

            document.querySelectorAll('tr[data-map-desa-row]').forEach((tr) => {
                tr.addEventListener('click', (e) => {
                    const target = e.target;
                    if (target && target.closest && target.closest('a, button:not([data-map-jump-kode])')) {
                        return;
                    }
                    jumpToMap(tr.getAttribute('data-desa-kode'));
                });
            });

            document.querySelectorAll('[data-map-jump-kode]').forEach((btn) => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    jumpToMap(btn.getAttribute('data-map-jump-kode'));
                });
            });
        }

        // Initial render
        renderLegend();
        renderChips();
        renderOverviewPanel();

        // Load GeoJSON layers
        const layerUrls = config.layer_urls || {};
        const activeRegionUpper = String(config.region_name || '').toUpperCase();

        // 1. Kecamatan boundary
        if (layerUrls.kecamatan) {
            fetch(layerUrls.kecamatan)
                .then((res) => (res.ok ? res.json() : null))
                .then((data) => {
                    if (!data || !Array.isArray(data.features)) return;
                    const filtered = data.features.filter((f) => {
                        const n = getGeoName(f.properties).toUpperCase();
                        return Boolean(n && activeRegionUpper && (n.includes(activeRegionUpper) || activeRegionUpper.includes(n)));
                    });
                    const renderData = filtered.length > 0 ? { ...data, features: filtered } : data;
                    const kecLayer = L.geoJSON(renderData, {
                        style: {
                            color: '#0f172a',
                            weight: 2.6,
                            opacity: 0.72,
                            dashArray: '5 7',
                            fill: false,
                            interactive: false,
                        },
                    });
                    kecLayer.addTo(kecamatanGroup);
                    const b = kecLayer.getBounds();
                    if (!state.initialBounds && b && b.isValid()) {
                        state.initialBounds = b;
                        map.fitBounds(b, FIT_OPTIONS);
                    }
                })
                .catch(() => {});
        }

        // 2. Village polygons
        if (layerUrls.desa) {
            setMapStatus('loading', 'Memuat peta wilayah...');
            fetch(layerUrls.desa)
                .then((res) => {
                    if (!res.ok) throw new Error(`HTTP ${res.status}`);
                    return res.json();
                })
                .then((data) => {
                    if (!data || !Array.isArray(data.features) || data.features.length === 0) {
                        setMapStatus('error', 'Data batas desa belum tersedia.');
                        return;
                    }
                    state.rawDesaFeatures = data.features;

                    const geoLayer = L.geoJSON(data, {
                        style: (feature) => {
                            const idx = data.features.indexOf(feature);
                            const v = findVillage(feature.properties || {});
                            return {
                                fillColor: getFillColor(v, idx),
                                fillOpacity: state.metric === 'batas' ? 0.44 : 0.72,
                                color: '#ffffff',
                                weight: 1.4,
                                opacity: 1,
                            };
                        },
                        onEachFeature: (feature, layer) => {
                            const props = feature.properties || {};
                            const idx = data.features.indexOf(feature);
                            const village = findVillage(props);
                            const fallbackName = getGeoName(props) || 'Desa';
                            const code = village?.kode_desa || getGeoCode(props) || `geo_${idx}`;

                            state.featuresByCode.set(code, feature);
                            state.layersByCode.set(code, { layer, village, index: idx, fallbackName });

                            layer.bindTooltip(buildTooltipHtml(village, fallbackName), {
                                permanent: true,
                                direction: 'center',
                                className: 'bs-village-label',
                            });

                            layer.on({
                                click: (e) => {
                                    L.DomEvent.stopPropagation(e);
                                    if (village) {
                                        selectVillage(village.kode_desa, true, e.latlng);
                                    } else {
                                        focusBounds(layer.getBounds(), 14.25);
                                    }
                                },
                                dblclick: (e) => {
                                    L.DomEvent.stopPropagation(e);
                                    if (!state.compareMode && village && isSafeHttpUrl(village.website)) {
                                        window.open(village.website, '_blank', 'noopener,noreferrer');
                                    }
                                },
                                mouseover: () => {
                                    const isPinned = (!state.compareMode && state.selectedCode === code)
                                        || (state.compareMode && (state.compareA === code || state.compareB === code));
                                    if (!isPinned) {
                                        layer.setStyle({ weight: 2.5, fillOpacity: 0.88, color: '#0f172a' });
                                        if (layer.bringToFront) layer.bringToFront();
                                    }
                                },
                                mouseout: () => {
                                    refreshPolygonStyles();
                                },
                            });
                        },
                    });

                    geoLayer.addTo(desaGroup);

                    const desaBounds = geoLayer.getBounds();
                    if (desaBounds && desaBounds.isValid()) {
                        state.initialBounds = desaBounds;
                        map.fitBounds(desaBounds, FIT_OPTIONS);
                    }

                    renderChips();
                    refreshPolygonStyles();
                    updateZoomClass();
                    setMapStatus('hidden');
                })
                .catch(() => {
                    setMapStatus('error', 'Gagal memuat batas desa. Silakan muat ulang halaman.');
                });
        } else {
            setMapStatus('hidden');
        }

        // 3. Compact POI Layer (offices & facilities — hover tooltip, no blocking banner)
        const renderPoiMarker = (latlng, props = {}) => {
            const name = String(props.name || 'Lokasi');
            const role = props.role === 'office' ? 'Kantor Pemerintahan' : String(props.role || 'Fasilitas Publik');
            const mapUrl = props.map_url || '';
            const linkHtml = isSafeHttpUrl(mapUrl)
                ? `<a href="${escapeHtml(mapUrl)}" target="_blank" rel="noopener noreferrer" class="mt-2.5 inline-flex items-center justify-center gap-1.5 w-full px-3 py-1.5 rounded-md bg-teal-700 hover:bg-teal-800 text-white text-[11px] font-bold">
                    <i class="fas fa-diamond-turn-right" aria-hidden="true"></i> Buka Google Maps
                   </a>`
                : '';

            const marker = L.marker(latlng, {
                icon: L.divIcon({
                    className: 'bs-poi-pin-wrap',
                    html: '<div class="bs-poi-pin"><i class="fas fa-landmark" aria-hidden="true"></i></div>',
                    iconSize: [24, 24],
                    iconAnchor: [12, 12],
                }),
                zIndexOffset: 200,
            });

            marker.bindTooltip(escapeHtml(name), {
                permanent: false,
                direction: 'top',
                offset: [0, -14],
                className: 'bs-poi-tooltip',
            });
            marker.bindPopup(`
                <div class="p-3">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-teal-700 mb-0.5">${escapeHtml(role)}</div>
                    <div class="text-xs font-extrabold text-slate-900">${escapeHtml(name)}</div>
                    ${linkHtml}
                </div>
            `);
            marker.addTo(poiOfficeGroup);
        };

        if (layerUrls.poi) {
            fetch(layerUrls.poi)
                .then((res) => (res.ok ? res.json() : null))
                .then((data) => {
                    let syncedPrimaryOffice = false;
                    const features = data && Array.isArray(data.features) ? data.features : [];

                    features.forEach((feature) => {
                        if (feature?.geometry?.type !== 'Point' || !Array.isArray(feature.geometry.coordinates) || feature.geometry.coordinates.length < 2) {
                            return;
                        }
                        const coords = feature.geometry.coordinates;
                        const lng = Number(coords[0]);
                        const lat = Number(coords[1]);
                        if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

                        let latlng = L.latLng(lat, lng);
                        const props = { ...(feature.properties || {}) };

                        if (!syncedPrimaryOffice && props.role === 'office' && officePin && officePin.fromProfile) {
                            latlng = L.latLng(officePin.lat, officePin.lng);
                            props.map_url = officePin.mapUrl || props.map_url;
                            syncedPrimaryOffice = true;
                        }

                        renderPoiMarker(latlng, props);
                    });

                    if (!syncedPrimaryOffice && officePin && officePin.fromProfile) {
                        renderPoiMarker(L.latLng(officePin.lat, officePin.lng), {
                            name: officePin.name,
                            role: 'office',
                            map_url: officePin.mapUrl,
                        });
                    }
                })
                .catch(() => {
                    if (officePin && officePin.fromProfile) {
                        renderPoiMarker(L.latLng(officePin.lat, officePin.lng), {
                            name: officePin.name,
                            role: 'office',
                            map_url: officePin.mapUrl,
                        });
                    }
                });
        } else if (officePin) {
            renderPoiMarker(L.latLng(officePin.lat, officePin.lng), {
                name: officePin.name,
                role: 'office',
                map_url: officePin.mapUrl,
            });
        }

        // 4. Village office coordinates from database (hide toggle if none present)
        let villagePinCount = 0;
        villages.forEach((v) => {
            if (typeof v.latitude === 'number' && typeof v.longitude === 'number') {
                villagePinCount++;
                const marker = L.marker([v.latitude, v.longitude], {
                    icon: L.divIcon({
                        className: 'bs-village-dot-icon',
                        html: '<div class="bs-village-dot"></div>',
                        iconSize: [10, 10],
                        iconAnchor: [5, 5],
                    }),
                    title: v.nama_desa,
                });
                marker.on('click', (e) => {
                    L.DomEvent.stopPropagation(e);
                    selectVillage(v.kode_desa, true, e.latlng);
                });
                marker.addTo(poiVillageGroup);
            }
        });

        if (villagePinCount === 0) {
            rootEl.querySelector('[data-layer-row="poi_village"]')?.classList.add('hidden');
        }

        setTimeout(() => map.invalidateSize(), 300);

        return { map, selectVillage, setMetric, setBasemap };
    }

    window.BesukInteractiveMap = {
        instances: {},
        initAll() {
            document.querySelectorAll('[data-interactive-map-root]').forEach((el) => {
                if (el.getAttribute('data-map-initialized') === 'true') return;
                el.setAttribute('data-map-initialized', 'true');
                const instance = initMapInstance(el);
                const id = el.getAttribute('data-map-id');
                if (instance && id) {
                    window.BesukInteractiveMap.instances[id] = instance;
                }
            });
        },
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => window.BesukInteractiveMap.initAll());
    } else {
        window.BesukInteractiveMap.initAll();
    }
})();
