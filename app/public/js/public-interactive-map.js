/* =====================================================================
 * BesukSAE Public Interactive Choropleth Map (P0–P2)
 * White-label, zero-PII client-side GIS module.
 * ===================================================================== */
(function () {
    'use strict';

    const NUM_ID = new Intl.NumberFormat('id-ID');
    const DEC1_ID = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    const DEC2_ID = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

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

    const BASEMAPS = {
        light: {
            url: 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png',
            options: { maxZoom: 19, subdomains: 'abcd', attribution: '&copy; OpenStreetMap &copy; CARTO' },
        },
        satellite: {
            url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{x}/{y}',
            options: { maxZoom: 19, attribution: 'Tiles &copy; Esri' },
        },
        osm: {
            url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            options: { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' },
        },
    };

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
        try {
            const parsed = new URL(url, window.location.origin);
            return parsed.protocol === 'http:' || parsed.protocol === 'https:';
        } catch (_) {
            return false;
        }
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
        const safe = /^[=+\-@\t\r]/.test(s) ? `'${s}` : s;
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

        // DOM references inside rootEl
        const canvasEl = rootEl.querySelector('[data-role="canvas"]');
        const panelEl = rootEl.querySelector('[data-role="panel-content"]');
        const searchInput = rootEl.querySelector('[data-role="search-input"]');
        const searchResults = rootEl.querySelector('[data-role="search-results"]');
        const chipsContainer = rootEl.querySelector('[data-role="chips"]');
        const legendEl = rootEl.querySelector('[data-role="legend"]');
        const scrollHintEl = rootEl.querySelector('[data-role="scroll-hint"]');
        const gpsBannerEl = rootEl.querySelector('[data-role="gps-banner"]');
        const layerMenuBtn = rootEl.querySelector('[data-role="layer-menu-btn"]');
        const layerMenuEl = rootEl.querySelector('[data-role="layer-menu"]');
        const compareToggleBtn = rootEl.querySelector('[data-role="compare-toggle"]');
        const gpsBtn = rootEl.querySelector('[data-role="gps-btn"]');
        const csvBtn = rootEl.querySelector('[data-role="csv-btn"]');
        const fullscreenBtn = rootEl.querySelector('[data-role="fullscreen-btn"]');

        if (!canvasEl || !panelEl) return null;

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
            : [-7.78, 113.47];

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
                btn.setAttribute('aria-label', 'Reset Zoom dan Posisi Peta');
                btn.innerHTML = '<i class="fas fa-crosshairs"></i>';
                L.DomEvent.on(btn, 'click', (e) => {
                    L.DomEvent.stopPropagation(e);
                    if (state.initialBounds && state.initialBounds.isValid()) {
                        map.flyToBounds(state.initialBounds, { padding: [36, 36], duration: 0.8 });
                    } else {
                        map.flyTo(center, 13, { duration: 0.8 });
                    }
                });
                return btn;
            },
        });
        map.addControl(new ResetControl());

        // Basemap layers
        const basemapLayers = {};
        Object.keys(BASEMAPS).forEach((key) => {
            basemapLayers[key] = L.tileLayer(BASEMAPS[key].url, BASEMAPS[key].options);
        });
        basemapLayers.light.addTo(map);

        // Feature layers
        const kecamatanGroup = L.layerGroup().addTo(map);
        const desaGroup = L.layerGroup().addTo(map);
        const poiOfficeGroup = L.layerGroup().addTo(map);
        const poiVillageGroup = L.layerGroup().addTo(map);
        const gpsGroup = L.layerGroup().addTo(map);

        const setBasemap = (key) => {
            if (!BASEMAPS[key] || state.basemap === key) return;
            map.removeLayer(basemapLayers[state.basemap]);
            basemapLayers[key].addTo(map);
            state.basemap = key;
            rootEl.classList.toggle('bs-basemap-satellite', key === 'satellite');
            rootEl.querySelectorAll('[data-basemap]').forEach((btn) => {
                btn.classList.toggle('is-active', btn.getAttribute('data-basemap') === key);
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

        // Compute fill color for a village polygon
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
                    fillOpacity: state.metric === 'batas' ? (isSat ? 0.38 : 0.42) : (isSat ? 0.58 : 0.68),
                    color: isSat ? 'rgba(255,255,255,0.75)' : '#ffffff',
                    weight: 1.5,
                    opacity: 1,
                    dashArray: null,
                };

                if (isSelected) {
                    style = {
                        ...style,
                        fillOpacity: 0.85,
                        color: '#0f172a',
                        weight: 3.5,
                    };
                    if (layer.bringToFront) layer.bringToFront();
                } else if (isCompareA) {
                    style = {
                        ...style,
                        fillOpacity: 0.82,
                        color: '#0f766e',
                        weight: 4,
                        dashArray: null,
                    };
                    if (layer.bringToFront) layer.bringToFront();
                } else if (isCompareB) {
                    style = {
                        ...style,
                        fillOpacity: 0.82,
                        color: '#d97706',
                        weight: 4,
                        dashArray: '8 6',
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
                    <div class="text-[10px] font-black uppercase tracking-wider text-slate-700 mb-1">Batas Wilayah Administrasi</div>
                    <p class="text-[10px] text-slate-500 leading-snug">Warna membedakan batas ${NUM_ID.format(summary.total_villages || villages.length)} desa di ${escapeHtml(config.region_name || '')}.</p>
                `;
                return;
            }
            const stats = state.metricStats[state.metric] || { min: 0, mid: 0, max: 0 };
            const gradient = `linear-gradient(90deg, ${def.ramp.join(', ')})`;
            legendEl.innerHTML = `
                <div class="flex items-center justify-between gap-3 mb-1.5">
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-700">${escapeHtml(def.label)}</span>
                    <span class="text-[9px] font-bold text-slate-400 uppercase">${escapeHtml(def.unit)}</span>
                </div>
                <div class="h-2.5 w-full rounded-full mb-1.5" style="background: ${gradient};"></div>
                <div class="flex items-center justify-between text-[9px] font-bold text-slate-500">
                    <span>${escapeHtml(def.format(stats.min))}</span>
                    <span>${escapeHtml(def.format(stats.mid))}</span>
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
                return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold"><i class="fas fa-shapes"></i> MultiPolygon &middot; ${blocks} blok</span>`;
            }
            return `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-semibold">Polygon</span>`;
        };

        const renderOverviewPanel = () => {
            const def = METRIC_DEFS[state.metric];
            const sortMetric = state.metric === 'batas' ? 'penduduk' : state.metric;
            const sortDef = METRIC_DEFS[sortMetric];
            const top3 = [...villages]
                .sort((a, b) => Number(b[sortMetric] ?? 0) - Number(a[sortMetric] ?? 0))
                .slice(0, 3);

            const rowsHtml = top3.map((v, idx) => `
                <button type="button" data-panel-select-kode="${escapeHtml(v.kode_desa)}"
                    class="w-full flex items-center justify-between gap-2 px-3 py-2.5 rounded-xl bg-slate-50 hover:bg-teal-50 border border-slate-100 hover:border-teal-200 transition-colors text-left">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-6 h-6 rounded-lg bg-teal-600 text-white text-[10px] font-black flex items-center justify-center shrink-0">#${idx + 1}</span>
                        <span class="text-xs font-bold text-slate-800 truncate">${escapeHtml(v.nama_desa)}</span>
                    </div>
                    <span class="text-[11px] font-black text-teal-700 whitespace-nowrap">${escapeHtml(sortDef.formatFull(v[sortMetric]))}</span>
                </button>
            `).join('');

            panelEl.innerHTML = `
                <div class="p-5 space-y-5">
                    <div>
                        <span class="inline-flex items-center gap-1.5 text-[10px] font-black uppercase tracking-widest text-teal-700 bg-teal-50 px-2.5 py-1 rounded-full mb-2">
                            <i class="fas fa-compass"></i> Ringkasan Wilayah
                        </span>
                        <h3 class="text-lg font-black text-slate-900 leading-tight">${escapeHtml(config.full_region_name || config.region_name || 'Wilayah')}</h3>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">Klik area desa di peta untuk melihat profil lengkap, peringkat kecamatan, dan tautan portal resmi.</p>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold uppercase text-slate-400">Total Desa</div>
                            <div class="text-lg font-black text-slate-800">${NUM_ID.format(summary.total_villages || 0)}</div>
                        </div>
                        <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold uppercase text-slate-400">Luas Wilayah</div>
                            <div class="text-lg font-black text-slate-800">${DEC2_ID.format(summary.total_luas_km2 || 0)} <span class="text-[10px] font-bold text-slate-400">km²</span></div>
                        </div>
                        <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold uppercase text-slate-400">Penduduk</div>
                            <div class="text-lg font-black text-slate-800">${NUM_ID.format(summary.total_penduduk || 0)}</div>
                        </div>
                        <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold uppercase text-slate-400">Kepadatan</div>
                            <div class="text-lg font-black text-teal-700">${NUM_ID.format(summary.avg_kepadatan || 0)} <span class="text-[9px] font-bold text-slate-400">/km²</span></div>
                        </div>
                        <div class="rounded-2xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold uppercase text-slate-400">Total KK</div>
                            <div class="text-base font-black text-slate-800">${NUM_ID.format(summary.total_kk || 0)}</div>
                        </div>
                        <div class="rounded-2xl bg-rose-50/70 border border-rose-100 p-3">
                            <div class="text-[10px] font-bold uppercase text-rose-500">Desil 1</div>
                            <div class="text-base font-black text-rose-700">${NUM_ID.format(summary.total_desil1 || 0)} <span class="text-[10px] font-bold">(${DEC1_ID.format(summary.avg_rasio_desil1 || 0)}%)</span></div>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2.5">
                            <span class="text-[11px] font-black uppercase tracking-wider text-slate-600">Top 3 &middot; ${escapeHtml(sortDef.label)}</span>
                            <span class="text-[10px] font-semibold text-slate-400">${escapeHtml(def.label)}</span>
                        </div>
                        <div class="space-y-2">${rowsHtml || '<p class="text-xs text-slate-400">Belum ada data desa.</p>'}</div>
                    </div>
                </div>
            `;

            panelEl.querySelectorAll('[data-panel-select-kode]').forEach((btn) => {
                btn.addEventListener('click', () => selectVillage(btn.getAttribute('data-panel-select-kode'), true));
            });
        };

        const renderInspectorPanel = (village, feature) => {
            const totalDesa = summary.total_villages || villages.length;
            const activeMetric = state.metric === 'batas' ? 'kepadatan' : state.metric;
            const activeDef = METRIC_DEFS[activeMetric];
            const activeRank = village.ranks?.[activeMetric] || '-';
            const activeValText = activeDef.formatFull(village[activeMetric]);

            const genderTotal = (village.laki + village.perempuan) || 1;
            const lakiPct = Math.round((village.laki / genderTotal) * 1000) / 10;
            const perempuanPct = Math.round((village.perempuan / genderTotal) * 1000) / 10;

            const hasTableRow = enableTableSync && Boolean(document.querySelector(`tr[data-map-desa-row][data-desa-kode="${CSS.escape(village.kode_desa)}"]`));

            const portalBtn = isSafeHttpUrl(village.website)
                ? `<a href="${escapeHtml(village.website)}" target="_blank" rel="noopener noreferrer"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-black transition-colors shadow-sm">
                    <i class="fas fa-arrow-up-right-from-square"></i> Buka Portal Desa
                   </a>`
                : '';

            const tableJumpBtn = hasTableRow
                ? `<button type="button" data-action="jump-table"
                    class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition-colors">
                    <i class="fas fa-table-list"></i> Lihat di Tabel
                   </button>`
                : '';

            panelEl.innerHTML = `
                <div class="p-5 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5 mb-1.5">
                                <span class="text-[10px] font-bold font-mono text-slate-400">${escapeHtml(village.kode_desa || '-')}</span>
                                ${getGeometryBadge(feature)}
                            </div>
                            <h3 class="text-xl font-black text-slate-900 leading-tight break-words">${escapeHtml(village.nama_desa)}</h3>
                        </div>
                        <button type="button" data-action="close-inspector" title="Kembali ke ringkasan"
                            class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center shrink-0 transition-colors">
                            <i class="fas fa-times text-xs"></i>
                        </button>
                    </div>

                    <div class="rounded-2xl bg-gradient-to-br from-teal-700 to-emerald-800 text-white p-4 shadow-sm">
                        <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-teal-100 mb-1">
                            <span>${escapeHtml(activeDef.label)}</span>
                            <span class="px-2 py-0.5 rounded-full bg-white/15">Peringkat #${escapeHtml(activeRank)}/${totalDesa}</span>
                        </div>
                        <div class="text-2xl font-black leading-none">${escapeHtml(activeValText)}</div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5 text-xs">
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold text-slate-400 uppercase">Penduduk</div>
                            <div class="font-black text-slate-800 text-sm mt-0.5">${NUM_ID.format(village.penduduk)}</div>
                            <div class="text-[9px] text-slate-400 font-semibold">Rank #${escapeHtml(village.ranks?.penduduk || '-')}</div>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold text-slate-400 uppercase">Luas Wilayah</div>
                            <div class="font-black text-slate-800 text-sm mt-0.5">${DEC2_ID.format(village.luas_wilayah)} km²</div>
                            <div class="text-[9px] text-slate-400 font-semibold">Rank #${escapeHtml(village.ranks?.luas_wilayah || '-')}</div>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold text-slate-400 uppercase">Kepadatan</div>
                            <div class="font-black text-teal-700 text-sm mt-0.5">${NUM_ID.format(village.kepadatan)}/km²</div>
                            <div class="text-[9px] text-slate-400 font-semibold">Rank #${escapeHtml(village.ranks?.kepadatan || '-')}</div>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-3">
                            <div class="text-[10px] font-bold text-slate-400 uppercase">Jumlah KK</div>
                            <div class="font-black text-slate-800 text-sm mt-0.5">${NUM_ID.format(village.kk)}</div>
                            <div class="text-[9px] text-slate-400 font-semibold">${village.kk > 0 ? DEC1_ID.format(village.penduduk / village.kk) : '0'} jiwa/KK</div>
                        </div>
                        <div class="rounded-xl bg-rose-50/70 border border-rose-100 p-3">
                            <div class="text-[10px] font-bold text-rose-500 uppercase">Desil 1 ${village.desil_year ? `(${escapeHtml(village.desil_year)})` : ''}</div>
                            <div class="font-black text-rose-700 text-sm mt-0.5">${NUM_ID.format(village.desil1)} KK</div>
                            <div class="text-[9px] text-rose-500 font-semibold">Rank #${escapeHtml(village.ranks?.desil1 || '-')}</div>
                        </div>
                        <div class="rounded-xl bg-fuchsia-50/70 border border-fuchsia-100 p-3">
                            <div class="text-[10px] font-bold text-fuchsia-600 uppercase">Rasio D1 / KK</div>
                            <div class="font-black text-fuchsia-800 text-sm mt-0.5">${DEC1_ID.format(village.rasio_desil1)}%</div>
                            <div class="text-[9px] text-fuchsia-600 font-semibold">Rank #${escapeHtml(village.ranks?.rasio_desil1 || '-')}</div>
                        </div>
                    </div>

                    ${village.stunting > 0 ? `
                    <div class="flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-red-50 border border-red-100 text-xs">
                        <span class="font-bold text-red-700"><i class="fas fa-heart-pulse mr-1.5"></i>Kasus Stunting</span>
                        <span class="font-black text-red-800">${NUM_ID.format(village.stunting)} kasus</span>
                    </div>` : ''}

                    <div class="rounded-xl bg-slate-50 border border-slate-100 p-3">
                        <div class="flex items-center justify-between text-[10px] font-bold text-slate-500 mb-1.5">
                            <span class="text-blue-600"><i class="fas fa-mars mr-1"></i>L: ${NUM_ID.format(village.laki)} (${DEC1_ID.format(lakiPct)}%)</span>
                            <span class="text-pink-600">P: ${NUM_ID.format(village.perempuan)} (${DEC1_ID.format(perempuanPct)}%) <i class="fas fa-venus ml-1"></i></span>
                        </div>
                        <div class="w-full h-2.5 rounded-full overflow-hidden flex bg-slate-200">
                            <div class="bg-blue-500 h-full" style="width:${lakiPct}%"></div>
                            <div class="bg-pink-500 h-full" style="width:${perempuanPct}%"></div>
                        </div>
                    </div>

                    <div class="space-y-2 pt-1">
                        ${portalBtn}
                        <div class="flex items-center gap-2">
                            <button type="button" data-action="start-compare"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-800 text-[11px] font-bold transition-colors">
                                <i class="fas fa-code-compare"></i> Bandingkan
                            </button>
                            ${tableJumpBtn}
                        </div>
                    </div>
                </div>
            `;

            panelEl.querySelector('[data-action="close-inspector"]')?.addEventListener('click', () => {
                state.selectedCode = null;
                refreshPolygonStyles();
                syncTableRows(null);
                renderOverviewPanel();
                window.dispatchEvent(new CustomEvent('besuk:map-select', { detail: { kode_desa: null, nama_desa: null } }));
            });

            panelEl.querySelector('[data-action="start-compare"]')?.addEventListener('click', () => {
                state.compareMode = true;
                state.compareA = village.kode_desa;
                state.compareB = null;
                updateCompareToggleUi();
                refreshPolygonStyles();
                renderComparePanel();
            });

            panelEl.querySelector('[data-action="jump-table"]')?.addEventListener('click', () => {
                const row = document.querySelector(`tr[data-map-desa-row][data-desa-kode="${CSS.escape(village.kode_desa)}"]`);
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
                comparisonHtml = `<div class="space-y-3 mt-2">` + compareMetrics.map((m) => {
                    const aVal = Number(vA[m.key] ?? 0);
                    const bVal = Number(vB[m.key] ?? 0);
                    const max = Math.max(aVal, bVal, 1);
                    const aPct = Math.round((aVal / max) * 100);
                    const bPct = Math.round((bVal / max) * 100);
                    const diff = aVal - bVal;
                    const diffLabel = diff === 0
                        ? 'Sama'
                        : `${diff > 0 ? '+' : ''}${m.key === 'luas_wilayah' ? DEC2_ID.format(diff) : (m.key === 'rasio_desil1' ? `${DEC1_ID.format(diff)}%` : NUM_ID.format(Math.round(diff)))}`;
                    return `
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-3">
                            <div class="flex items-center justify-between text-[10px] font-bold mb-1.5">
                                <span class="text-slate-600 uppercase">${escapeHtml(m.label)}</span>
                                <span class="text-slate-400">Selisih A−B: ${escapeHtml(diffLabel)}</span>
                            </div>
                            <div class="space-y-1.5">
                                <div>
                                    <div class="flex justify-between text-[10px] font-bold text-teal-700 mb-0.5">
                                        <span>A: ${escapeHtml(vA.nama_desa)}</span>
                                        <span>${escapeHtml(m.fmt(aVal))} ${escapeHtml(m.unit)}</span>
                                    </div>
                                    <div class="h-1.5 w-full bg-slate-200 rounded-full overflow-hidden">
                                        <div class="h-full bg-teal-600 rounded-full" style="width:${aPct}%"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-[10px] font-bold text-amber-700 mb-0.5">
                                        <span>B: ${escapeHtml(vB.nama_desa)}</span>
                                        <span>${escapeHtml(m.fmt(bVal))} ${escapeHtml(m.unit)}</span>
                                    </div>
                                    <div class="h-1.5 w-full bg-slate-200 rounded-full overflow-hidden">
                                        <div class="h-full bg-amber-500 rounded-full" style="width:${bPct}%"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('') + `</div>`;
            } else {
                comparisonHtml = `
                    <div class="rounded-2xl bg-slate-50 border border-dashed border-slate-300 p-4 text-center text-xs text-slate-500">
                        <i class="fas fa-hand-pointer text-teal-600 text-base mb-1.5 block"></i>
                        Klik 2 area desa pada peta atau pilih melalui dropdown di atas untuk membandingkan data secara berdampingan.
                    </div>
                `;
            }

            panelEl.innerHTML = `
                <div class="p-5 space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <span class="inline-flex items-center gap-1 text-[10px] font-black uppercase tracking-widest text-amber-700 bg-amber-50 px-2.5 py-0.5 rounded-full">
                                <i class="fas fa-code-compare"></i> Mode Bandingkan
                            </span>
                            <h3 class="text-base font-black text-slate-900 mt-1">Perbandingan 2 Desa</h3>
                        </div>
                        <button type="button" data-action="exit-compare"
                            class="text-[11px] font-bold px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600">
                            Tutup
                        </button>
                    </div>

                    <div class="space-y-2">
                        <label class="block">
                            <span class="text-[10px] font-black text-teal-700 uppercase flex items-center gap-1.5 mb-1">
                                <span class="w-3 h-0.5 bg-teal-600 inline-block"></span> Desa A (garis solid)
                            </span>
                            <select data-role="compare-select-a" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 focus:border-teal-500 focus:outline-none">
                                ${buildOptions(state.compareA)}
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-[10px] font-black text-amber-700 uppercase flex items-center gap-1.5 mb-1">
                                <span class="w-3 h-0.5 border-t-2 border-dashed border-amber-500 inline-block"></span> Desa B (garis putus)
                            </span>
                            <select data-role="compare-select-b" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 focus:border-amber-500 focus:outline-none">
                                ${buildOptions(state.compareB)}
                            </select>
                        </label>
                        <button type="button" data-action="swap-compare"
                            class="w-full py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-[11px] font-bold text-slate-600 transition-colors">
                            <i class="fas fa-arrow-right-arrow-left mr-1"></i> Tukar Posisi A &harr; B
                        </button>
                    </div>

                    ${comparisonHtml}
                </div>
            `;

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
                if (combined.isValid()) {
                    map.flyToBounds(combined, { padding: [48, 48], maxZoom: 14.25, duration: 0.8 });
                }
            } else if (boundsList.length === 1 && boundsList[0].isValid()) {
                map.flyToBounds(boundsList[0], { padding: [56, 56], maxZoom: 14.25, duration: 0.8 });
            }
        };

        const updateCompareToggleUi = () => {
            if (!compareToggleBtn) return;
            compareToggleBtn.classList.toggle('is-active', state.compareMode);
        };

        const selectVillage = (kodeDesa, shouldFly = true) => {
            if (!kodeDesa) return;
            const code = String(kodeDesa);
            const village = byCode.get(code);
            if (!village) return;

            if (state.compareMode) {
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

            state.selectedCode = code;
            refreshPolygonStyles();
            renderInspectorPanel(village, state.featuresByCode.get(code));
            syncTableRows(code);

            if (shouldFly && state.layersByCode.has(code)) {
                const bounds = state.layersByCode.get(code).layer.getBounds();
                if (bounds && bounds.isValid()) {
                    map.flyToBounds(bounds, { padding: [56, 56], maxZoom: 14.5, duration: 0.85 });
                }
            }

            window.dispatchEvent(new CustomEvent('besuk:map-select', {
                detail: { kode_desa: village.kode_desa, nama_desa: village.nama_desa },
            }));
        };

        const setMetric = (metricKey) => {
            if (!METRIC_DEFS[metricKey]) return;
            state.metric = metricKey;
            rootEl.querySelectorAll('[data-metric]').forEach((btn) => {
                btn.classList.toggle('is-active', btn.getAttribute('data-metric') === metricKey);
            });
            refreshPolygonStyles();
            renderLegend();
            if (!state.compareMode) {
                if (state.selectedCode && byCode.has(state.selectedCode)) {
                    renderInspectorPanel(byCode.get(state.selectedCode), state.featuresByCode.get(state.selectedCode));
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
                    class="bs-chip-btn inline-flex items-center gap-1.5 px-3 py-1 rounded-full border border-slate-200 bg-white hover:bg-teal-50 hover:border-teal-300 text-[11px] font-bold text-slate-700 transition-all whitespace-nowrap">
                    <span class="text-teal-600"><i class="fas fa-bolt text-[9px]"></i></span>
                    <span>${escapeHtml(chip.label)}:</span>
                    <span class="text-slate-900 font-black">${escapeHtml(chip.nama_desa)}</span>
                    ${chip.value_label && chip.value_label !== chip.nama_desa ? `<span class="text-slate-400 font-semibold">(${escapeHtml(chip.value_label)})</span>` : ''}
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
            btn.classList.toggle('is-active', btn.getAttribute('data-metric') === state.metric);
            btn.addEventListener('click', () => setMetric(btn.getAttribute('data-metric')));
        });

        rootEl.querySelectorAll('[data-basemap]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.getAttribute('data-basemap') === state.basemap);
            btn.addEventListener('click', () => setBasemap(btn.getAttribute('data-basemap')));
        });

        compareToggleBtn?.addEventListener('click', () => {
            state.compareMode = !state.compareMode;
            updateCompareToggleUi();
            if (state.compareMode) {
                state.compareA = state.selectedCode || null;
                state.compareB = null;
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

        // Search input + dropdown
        if (searchInput && searchResults) {
            const renderSearch = () => {
                const q = searchInput.value.trim().toLowerCase();
                if (!q) {
                    searchResults.classList.add('hidden');
                    searchResults.innerHTML = '';
                    return;
                }
                const matches = villages.filter((v) =>
                    v.nama_desa.toLowerCase().includes(q) || v.kode_desa.toLowerCase().includes(q)
                ).slice(0, 8);

                if (matches.length === 0) {
                    searchResults.innerHTML = `<div class="px-3.5 py-2.5 text-xs text-slate-400">Desa tidak ditemukan.</div>`;
                    searchResults.classList.remove('hidden');
                    return;
                }

                searchResults.innerHTML = matches.map((v) => `
                    <button type="button" data-search-kode="${escapeHtml(v.kode_desa)}"
                        class="w-full px-3.5 py-2.5 text-left hover:bg-teal-50 flex items-center justify-between gap-2 border-b border-slate-50 last:border-b-0">
                        <span class="text-xs font-bold text-slate-800">${escapeHtml(v.nama_desa)}</span>
                        <span class="text-[10px] font-mono text-slate-400">${escapeHtml(v.kode_desa)}</span>
                    </button>
                `).join('');
                searchResults.classList.remove('hidden');

                searchResults.querySelectorAll('[data-search-kode]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const kode = btn.getAttribute('data-search-kode');
                        const v = byCode.get(kode);
                        searchInput.value = v ? v.nama_desa : '';
                        searchResults.classList.add('hidden');
                        selectVillage(kode, true);
                    });
                });
            };

            searchInput.addEventListener('input', renderSearch);
            searchInput.addEventListener('focus', () => {
                if (searchInput.value.trim()) renderSearch();
            });
            searchInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    const first = searchResults.querySelector('[data-search-kode]');
                    if (first) {
                        e.preventDefault();
                        first.click();
                    }
                } else if (e.key === 'Escape') {
                    searchResults.classList.add('hidden');
                }
            });
            document.addEventListener('click', (e) => {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                    searchResults.classList.add('hidden');
                }
            });
        }

        // Layer dropdown toggles
        if (layerMenuBtn && layerMenuEl) {
            layerMenuBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                layerMenuEl.classList.toggle('hidden');
            });
            document.addEventListener('click', (e) => {
                if (!layerMenuEl.contains(e.target) && !layerMenuBtn.contains(e.target)) {
                    layerMenuEl.classList.add('hidden');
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

        // Fullscreen toggle
        if (fullscreenBtn) {
            const updateFsIcon = () => {
                const isFs = document.fullscreenElement === rootEl;
                fullscreenBtn.innerHTML = isFs
                    ? '<i class="fas fa-compress"></i>'
                    : '<i class="fas fa-expand"></i>';
                fullscreenBtn.title = isFs ? 'Keluar Layar Penuh' : 'Layar Penuh';
                setTimeout(() => map.invalidateSize(), 180);
            };
            fullscreenBtn.addEventListener('click', () => {
                if (document.fullscreenElement === rootEl) {
                    document.exitFullscreen?.();
                } else {
                    rootEl.requestFullscreen?.();
                }
            });
            document.addEventListener('fullscreenchange', updateFsIcon);
        }

        // GPS Banner helper
        const showGpsBanner = (tone, html) => {
            if (!gpsBannerEl) return;
            const classes = {
                info: 'bg-blue-50 text-blue-800 border-blue-200',
                success: 'bg-emerald-50 text-emerald-800 border-emerald-200',
                warning: 'bg-amber-50 text-amber-800 border-amber-200',
                error: 'bg-rose-50 text-rose-800 border-rose-200',
            };
            gpsBannerEl.className = `px-4 py-2.5 text-xs font-semibold border-b flex items-center justify-between gap-3 ${classes[tone] || classes.info}`;
            gpsBannerEl.innerHTML = `<div>${html}</div><button type="button" data-close-gps class="text-current opacity-60 hover:opacity-100"><i class="fas fa-times"></i></button>`;
            gpsBannerEl.classList.remove('hidden');
            gpsBannerEl.querySelector('[data-close-gps]')?.addEventListener('click', () => {
                gpsBannerEl.classList.add('hidden');
            });
        };

        // P2: "Cek Desa Saya" (100% Client-Side GPS Point-in-Polygon)
        gpsBtn?.addEventListener('click', () => {
            if (!navigator.geolocation) {
                showGpsBanner('error', '<i class="fas fa-circle-exclamation mr-1.5"></i>Browser Anda tidak mendukung fitur geolokasi.');
                return;
            }
            if (state.rawDesaFeatures.length === 0) {
                showGpsBanner('warning', '<i class="fas fa-hourglass-half mr-1.5"></i>Batas desa masih dimuat, coba sesaat lagi.');
                return;
            }

            gpsBtn.disabled = true;
            showGpsBanner('info', '<i class="fas fa-spinner fa-spin mr-1.5"></i>Mencari koordinat GPS perangkat Anda secara lokal (tidak dikirim ke server)...');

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
                            iconSize: [16, 16],
                            iconAnchor: [8, 8],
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
                            `<i class="fas fa-location-crosshairs mr-1.5"></i>Lokasi Anda terdeteksi di <strong>Desa ${escapeHtml(displayName)}</strong> (diproses lokal di browser).`
                        );
                        if (matchedVillage) {
                            if (state.compareMode) {
                                state.compareMode = false;
                                updateCompareToggleUi();
                            }
                            selectVillage(matchedVillage.kode_desa, true);
                        } else {
                            map.flyTo([lat, lon], 15, { duration: 0.8 });
                        }
                    } else {
                        showGpsBanner(
                            'warning',
                            `<i class="fas fa-map-pin mr-1.5"></i>Lokasi Anda berada di luar batas wilayah <strong>${escapeHtml(config.region_name || 'kecamatan')}</strong>.`
                        );
                        map.flyTo([lat, lon], 13, { duration: 0.8 });
                    }
                },
                (err) => {
                    gpsBtn.disabled = false;
                    const msg = err && err.code === 1
                        ? 'Izin lokasi ditolak. Aktifkan izin lokasi di browser untuk menggunakan fitur ini.'
                        : 'Tidak dapat memperoleh lokasi perangkat saat ini.';
                    showGpsBanner('error', `<i class="fas fa-circle-exclamation mr-1.5"></i>${escapeHtml(msg)}`);
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
            );
        });

        // P2: Client-side CSV Export
        csvBtn?.addEventListener('click', () => {
            if (villages.length === 0) return;
            const headers = ['Kode Desa', 'Nama Desa', 'Penduduk', 'KK', 'Laki-Laki', 'Perempuan', 'Luas (km2)', 'Kepadatan (jiwa/km2)', 'Desil 1', 'Tahun Desil', 'Rasio Desil 1 (%)', 'Stunting'];
            const lines = [headers.map(sanitizeCsvCell).join(',')];
            villages.forEach((v) => {
                lines.push([
                    v.kode_desa, v.nama_desa, v.penduduk, v.kk, v.laki, v.perempuan,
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
            document.querySelectorAll('tr[data-map-desa-row]').forEach((tr) => {
                tr.addEventListener('click', (e) => {
                    const target = e.target;
                    if (target && target.closest && target.closest('a, button:not([data-map-jump-kode])')) {
                        return;
                    }
                    const kode = tr.getAttribute('data-desa-kode');
                    if (!kode) return;
                    if (state.compareMode) {
                        state.compareMode = false;
                        updateCompareToggleUi();
                    }
                    rootEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    selectVillage(kode, true);
                });
            });

            document.querySelectorAll('[data-map-jump-kode]').forEach((btn) => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const kode = btn.getAttribute('data-map-jump-kode');
                    if (!kode) return;
                    if (state.compareMode) {
                        state.compareMode = false;
                        updateCompareToggleUi();
                    }
                    rootEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    selectVillage(kode, true);
                });
            });
        }

        // Initial render of legend, chips, and overview panel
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
                            weight: 3,
                            opacity: 0.72,
                            dashArray: '4 8',
                            fill: false,
                            interactive: false,
                        },
                    });
                    kecLayer.addTo(kecamatanGroup);
                    const b = kecLayer.getBounds();
                    if (b && b.isValid()) {
                        state.initialBounds = b;
                        map.fitBounds(b, { padding: [36, 36] });
                    }
                })
                .catch(() => {});
        }

        // 2. Village polygons
        if (layerUrls.desa) {
            fetch(layerUrls.desa)
                .then((res) => (res.ok ? res.json() : null))
                .then((data) => {
                    if (!data || !Array.isArray(data.features)) return;
                    state.rawDesaFeatures = data.features;

                    const geoLayer = L.geoJSON(data, {
                        style: (feature) => {
                            const idx = data.features.indexOf(feature);
                            const v = findVillage(feature.properties || {});
                            return {
                                fillColor: getFillColor(v, idx),
                                fillOpacity: state.metric === 'batas' ? 0.42 : 0.68,
                                color: '#ffffff',
                                weight: 1.5,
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
                                        selectVillage(village.kode_desa, true);
                                    } else {
                                        map.flyToBounds(layer.getBounds(), { padding: [48, 48], duration: 0.8 });
                                    }
                                },
                                mouseover: () => {
                                    const isPinned = (!state.compareMode && state.selectedCode === code)
                                        || (state.compareMode && (state.compareA === code || state.compareB === code));
                                    if (!isPinned) {
                                        layer.setStyle({ weight: 2.8, fillOpacity: 0.85, color: '#0f172a' });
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

                    if (!state.initialBounds && geoLayer.getBounds().isValid()) {
                        state.initialBounds = geoLayer.getBounds();
                        map.fitBounds(state.initialBounds, { padding: [36, 36] });
                    }

                    renderChips();
                    refreshPolygonStyles();
                    updateZoomClass();
                })
                .catch(() => {});
        }

        // 3. POI Layer (offices & facilities)
        if (layerUrls.poi) {
            fetch(layerUrls.poi)
                .then((res) => (res.ok ? res.json() : null))
                .then((data) => {
                    if (!data || !Array.isArray(data.features)) return;
                    L.geoJSON(data, {
                        pointToLayer: (feature, latlng) => {
                            const name = escapeHtml(feature.properties?.name || 'Lokasi');
                            return L.marker(latlng, {
                                icon: L.divIcon({
                                    className: 'poi-pulse-wrapper',
                                    html: `<div class="pulse-ring"></div><div class="pulse-core shadow-lg"><i class="fas fa-university"></i></div><div class="poi-label">${name}</div>`,
                                    iconSize: [40, 40],
                                    iconAnchor: [20, 20],
                                }),
                            });
                        },
                        onEachFeature: (feature, layer) => {
                            const props = feature.properties || {};
                            const name = escapeHtml(props.name || 'Lokasi');
                            const role = escapeHtml(props.role === 'office' ? 'Kantor Pemerintahan' : (props.role || 'Fasilitas Publik'));
                            const mapUrl = props.map_url || '';
                            const linkHtml = isSafeHttpUrl(mapUrl)
                                ? `<a href="${escapeHtml(mapUrl)}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex items-center justify-center gap-1.5 w-full px-3 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-[11px] font-bold">
                                    <i class="fas fa-diamond-turn-right"></i> Buka Google Maps
                                   </a>`
                                : '';
                            layer.bindPopup(`
                                <div class="p-3.5">
                                    <div class="text-[9px] font-black uppercase tracking-wider text-teal-600 mb-0.5">${role}</div>
                                    <div class="text-xs font-black text-slate-900">${name}</div>
                                    ${linkHtml}
                                </div>
                            `);
                        },
                    }).addTo(poiOfficeGroup);
                })
                .catch(() => {});
        }

        // 4. Village office coordinates from database
        villages.forEach((v) => {
            if (typeof v.latitude === 'number' && typeof v.longitude === 'number') {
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
                    selectVillage(v.kode_desa, true);
                });
                marker.addTo(poiVillageGroup);
            }
        });

        setTimeout(() => map.invalidateSize(), 350);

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
