@extends('layouts.kecamatan')

@section('title', 'Manajemen Geospasial Wilayah')

@section('content')
    <div class="container-fluid px-4 py-4">
        <div class="content-header mb-4">
            <div class="header-title">
                <h1 class="text-slate-900 fw-bold display-6">Geospasial Wilayah</h1>
                <p class="text-slate-500 fs-5 mb-0">Kelola data pemetaan GeoJSON (WGS84), normalisasi koordinat, pratinjau peta, dan sinkronisasi luas wilayah desa.</p>
                <div class="header-accent"></div>
            </div>
        </div>

        @if($errors->any())
            <div class="alert alert-danger border-0 rounded-4 shadow-sm mb-4 p-4" role="alert">
                <div class="d-flex align-items-start gap-3">
                    <i class="fas fa-exclamation-triangle mt-1 fs-5"></i>
                    <div>
                        <h6 class="fw-bold mb-1">Pembaruan Gagal</h6>
                        <ul class="mb-0 ps-3 small">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        <div class="row g-4">
            <!-- Sidebar Upload -->
            <div class="col-xl-4">
                <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                    <div class="card-header bg-white py-4 px-4 border-bottom border-light">
                        <div class="d-flex align-items-center gap-2 text-slate-900">
                            <i class="fas fa-upload text-primary"></i>
                            <h5 class="mb-0 fw-bold">Update Layer Peta</h5>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <form action="{{ route('kecamatan.settings.geospasial.upload') }}" method="POST"
                            enctype="multipart/form-data">
                            @csrf
                            <div class="mb-3">
                                <label for="geoLayerType" class="form-label text-slate-700 fw-semibold">Tipe Layer</label>
                                <select id="geoLayerType" name="type" class="form-select bg-slate-50 border-slate-200 rounded-3" required>
                                    <option value="kecamatan" {{ old('type', 'kecamatan') === 'kecamatan' ? 'selected' : '' }}>Batas Wilayah (Master Kecamatan)</option>
                                    <option value="desa" {{ old('type') === 'desa' ? 'selected' : '' }}>Batas Desa (Sub-wilayah)</option>
                                    <option value="poi" {{ old('type') === 'poi' ? 'selected' : '' }}>Titik Penting (POI)</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="geoLayerFiles" class="form-label text-slate-700 fw-semibold">Berkas GeoJSON (.geojson / .json)</label>
                                <input id="geoLayerFiles" type="file" name="geojson_files[]"
                                    class="form-control bg-slate-50 border-slate-200 rounded-3"
                                    accept=".geojson,.json,application/geo+json,application/json" required>
                                <div id="geoUploadHelp" class="form-text small text-slate-400 mt-2">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Sistem otomatis menormalisasi koordinat 3D/4D ke 2D WGS84 (6 desimal) dan membersihkan artefak properti.
                                </div>
                            </div>
                            <div id="syncLuasWrapper" class="form-check form-switch mb-4 d-none">
                                <input class="form-check-input" type="checkbox" role="switch" id="syncLuasDesa"
                                    name="sync_luas_desa" value="1" {{ old('sync_luas_desa', '1') ? 'checked' : '' }}>
                                <label class="form-check-label small fw-semibold text-slate-700" for="syncLuasDesa">
                                    Sinkronkan luas wilayah (<code>luaskm2</code>) ke database statistik desa
                                </label>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 py-3 rounded-3 fw-bold shadow-sm"
                                style="background-color: #4f46e5; border: 0;">
                                <i class="fas fa-save me-2"></i> Simpan &amp; Normalisasi Layer
                            </button>
                        </form>
                    </div>
                </div>

                <div class="alert bg-primary bg-opacity-10 border-0 p-4 rounded-4 shadow-sm mb-0">
                    <h6 class="fw-bold text-primary mb-3">Panduan Teknis</h6>
                    <ul class="text-primary text-opacity-75 small ps-3 mb-0">
                        <li class="mb-2">Unggahan disimpan di penyimpanan publik (<code>/storage/geo/</code>) sehingga langsung aktif pada peta tanpa bentrok container.</li>
                        <li class="mb-2">Untuk layer <strong>Batas Desa</strong>, Anda dapat memilih banyak berkas sekaligus (mis. <code>DESA_*.json</code>) — poligon dengan <code>KDEPUM</code> sama otomatis digabung menjadi <code>MultiPolygon</code> beserta penjumlahan luasnya.</li>
                        <li>Properti yang didukung: <code>KDEPUM</code>/<code>kode_desa</code>, <code>NAMOBJ</code>, <code>WADMKD</code>, <code>WADMKC</code>, <code>T_KEC</code>, <code>T_DESA</code>, <code>NM_KEC</code>, <code>nm_kecamatan</code>, <code>name</code>, dan <code>luaskm2</code>.</li>
                    </ul>
                </div>
            </div>

            <!-- Layer Status + Live Map Preview -->
            <div class="col-xl-8">
                <div class="card border-0 shadow-premium rounded-4 overflow-hidden mb-4">
                    <div class="card-header bg-white py-4 px-4 border-bottom border-light">
                        <div class="d-flex align-items-center gap-2 text-slate-900">
                            <i class="fas fa-folder-open text-primary"></i>
                            <h5 class="mb-0 fw-bold">Berkas GeoJSON Aktif</h5>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th class="ps-4 text-slate-500 fw-semibold small text-uppercase py-3">Layer</th>
                                        <th class="text-slate-500 fw-semibold small text-uppercase py-3">Sumber</th>
                                        <th class="text-slate-500 fw-semibold small text-uppercase py-3">Geometri</th>
                                        <th class="text-slate-500 fw-semibold small text-uppercase py-3">Ukuran</th>
                                        <th class="text-slate-500 fw-semibold small text-uppercase py-3">Diperbarui</th>
                                        <th class="pe-4 text-end text-slate-500 fw-semibold small text-uppercase py-3">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($layers as $layer)
                                        <tr>
                                            <td class="ps-4">
                                                <div class="d-flex align-items-center gap-3">
                                                    <div class="icon-box bg-slate-100 text-slate-500 sm rounded-3">
                                                        <i class="fas fa-map-marked-alt"></i>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold text-slate-700">{{ $layer['filename'] }}</div>
                                                        <div class="small text-slate-400">{{ $layer['label'] }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                @if($layer['source'] === 'storage')
                                                    <span class="badge bg-emerald-100 text-emerald-700 rounded-pill px-3 py-2 fw-semibold">Storage Upload</span>
                                                @elseif($layer['source'] === 'default')
                                                    <span class="badge bg-slate-100 text-slate-600 rounded-pill px-3 py-2 fw-semibold">Default Bawaan</span>
                                                @else
                                                    <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill px-3 py-2 fw-semibold">Belum Ada</span>
                                                @endif
                                            </td>
                                            <td class="small text-slate-600">
                                                @if($layer['exists'])
                                                    <div class="fw-semibold text-slate-700">{{ $layer['feature_count'] }} feature</div>
                                                    @if(!empty($layer['geometry_types']))
                                                        <div class="text-slate-400">
                                                            @foreach($layer['geometry_types'] as $gType => $gCount)
                                                                {{ $gType }} ({{ $gCount }})@if(!$loop->last), @endif
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    @if($layer['type'] === 'desa' && $layer['total_desa_count'] > 0)
                                                        <div class="text-primary fw-semibold mt-1">
                                                            Cocok: {{ $layer['matched_desa_count'] }}/{{ $layer['total_desa_count'] }} desa · {{ number_format($layer['total_luas_km2'], 2) }} km²
                                                        </div>
                                                    @endif
                                                @else
                                                    <span class="text-slate-400">—</span>
                                                @endif
                                            </td>
                                            <td class="text-slate-600 small">{{ $layer['size_human'] }}</td>
                                            <td class="text-slate-600 small">{{ $layer['last_modified'] }}</td>
                                            <td class="pe-4 text-end">
                                                @if($layer['can_reset'])
                                                    <form action="{{ route('kecamatan.settings.geospasial.destroy', $layer['type']) }}"
                                                        method="POST" class="d-inline"
                                                        onsubmit="return confirm('Reset layer {{ $layer['type'] }} ke berkas bawaan sistem?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-3">
                                                            <i class="fas fa-rotate-left me-1"></i> Reset Default
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="text-slate-400 small">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Live Leaflet Preview -->
                <div class="card border-0 shadow-premium rounded-4 overflow-hidden">
                    <div class="card-header bg-white py-3 px-4 border-bottom border-light d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-2 text-slate-900">
                            <i class="fas fa-globe-asia text-primary"></i>
                            <h5 class="mb-0 fw-bold">Pratinjau Peta Aktif</h5>
                        </div>
                        <span class="small text-slate-400">OpenStreetMap + GeoJSON WGS84</span>
                    </div>
                    <div class="card-body p-0">
                        <div id="adminGeoPreviewMap" style="height: 400px; width: 100%;"></div>
                    </div>
                </div>
            </div>

            <!-- Desa Area Comparison & Sync -->
            <div class="col-12">
                <div class="card border-0 shadow-premium rounded-4 overflow-hidden">
                    <div class="card-header bg-white py-4 px-4 border-bottom border-light d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-2 text-slate-900">
                            <i class="fas fa-ruler-combined text-primary"></i>
                            <div>
                                <h5 class="mb-0 fw-bold">Matriks Poligon &amp; Luas Wilayah Desa</h5>
                                <div class="small text-slate-400">Bandingkan luas kartometrik GeoJSON (<code>luaskm2</code>) dengan kolom <code>luas_wilayah</code> di halaman Statistik.</div>
                            </div>
                        </div>
                        <form action="{{ route('kecamatan.settings.geospasial.sync-areas') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-primary rounded-3 px-4 fw-semibold"
                                style="background-color: #0f766e; border: 0;">
                                <i class="fas fa-sync-alt me-2"></i> Sinkronkan Luas Desa dari GeoJSON
                            </button>
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th class="ps-4 text-slate-500 fw-semibold small text-uppercase py-3">Kode Desa</th>
                                        <th class="text-slate-500 fw-semibold small text-uppercase py-3">Nama Desa</th>
                                        <th class="text-slate-500 fw-semibold small text-uppercase py-3 text-center">Geometri</th>
                                        <th class="text-slate-500 fw-semibold small text-uppercase py-3 text-end">Luas GeoJSON (km²)</th>
                                        <th class="text-slate-500 fw-semibold small text-uppercase py-3 text-end">Luas DB Statistik (km²)</th>
                                        <th class="pe-4 text-slate-500 fw-semibold small text-uppercase py-3 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($desaAreas as $row)
                                        <tr>
                                            <td class="ps-4 small text-slate-500 font-monospace">{{ $row['kode_desa'] }}</td>
                                            <td class="fw-semibold text-slate-700">{{ $row['nama_desa'] }}</td>
                                            <td class="text-center small">
                                                @if($row['has_polygon'])
                                                    <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-2 py-1">{{ $row['geometry_type'] }}</span>
                                                @else
                                                    <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill px-2 py-1">Belum Ada</span>
                                                @endif
                                            </td>
                                            <td class="text-end small text-slate-700 fw-semibold">
                                                {{ $row['geo_luas_km2'] !== null ? number_format($row['geo_luas_km2'], 2) : '—' }}
                                            </td>
                                            <td class="text-end small text-slate-700 fw-semibold">
                                                {{ number_format($row['db_luas_km2'], 2) }}
                                            </td>
                                            <td class="pe-4 text-center">
                                                @if($row['is_synced'])
                                                    <span class="badge bg-emerald-100 text-emerald-700 rounded-pill px-3 py-1">Sinkron</span>
                                                @elseif($row['has_polygon'])
                                                    <span class="badge bg-warning bg-opacity-25 text-dark rounded-pill px-3 py-1">Perlu Sinkron</span>
                                                @else
                                                    <span class="badge bg-slate-100 text-slate-500 rounded-pill px-3 py-1">Tanpa Poligon</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-slate-400">Belum ada data desa pada database.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                                @if(!empty($desaAreas))
                                    <tfoot class="bg-slate-50 fw-bold">
                                        <tr>
                                            <td colspan="3" class="ps-4 py-3 text-slate-700">TOTAL ({{ count($desaAreas) }} Desa)</td>
                                            <td class="text-end py-3 text-slate-900">{{ number_format($totalDesaLuasGeo, 2) }}</td>
                                            <td class="text-end py-3 text-slate-900">{{ number_format($totalDesaLuasDb, 2) }}</td>
                                            <td class="pe-4 py-3 text-center">
                                                @if(abs($totalDesaLuasGeo - $totalDesaLuasDb) < 0.01 && $totalDesaLuasGeo > 0)
                                                    <span class="badge bg-emerald-100 text-emerald-700 rounded-pill px-3 py-1">Cocok</span>
                                                @else
                                                    <span class="badge bg-warning bg-opacity-25 text-dark rounded-pill px-3 py-1">Selisih {{ number_format(abs($totalDesaLuasGeo - $totalDesaLuasDb), 2) }} km²</span>
                                                @endif
                                            </td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        .bg-slate-50 { background-color: #f8fafc; }
        .bg-slate-100 { background-color: #f1f5f9; }
        .text-slate-900 { color: #0f172a; }
        .text-slate-700 { color: #334155; }
        .text-slate-600 { color: #475569; }
        .text-slate-500 { color: #64748b; }
        .text-slate-400 { color: #94a3b8; }
        .border-slate-200 { border-color: #e2e8f0; }
        .shadow-premium { box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.05); }
        .icon-box.sm { width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; font-size: 0.9rem; }
        .bg-emerald-100 { background-color: #ecfdf5; }
        .text-emerald-700 { color: #047857; }
    </style>
@endpush

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const typeSelect = document.getElementById('geoLayerType');
            const fileInput = document.getElementById('geoLayerFiles');
            const syncWrapper = document.getElementById('syncLuasWrapper');
            const uploadHelp = document.getElementById('geoUploadHelp');

            const updateUploadMode = () => {
                const isDesa = typeSelect.value === 'desa';
                fileInput.multiple = isDesa;
                syncWrapper.classList.toggle('d-none', !isDesa);
                uploadHelp.innerHTML = isDesa
                    ? '<i class="fas fa-info-circle me-1"></i> Anda dapat memilih banyak berkas <code>.json/.geojson</code> desa sekaligus. Sistem otomatis menggabungkan poligon exclave menjadi <code>MultiPolygon</code> dan menjumlahkan luasnya.'
                    : '<i class="fas fa-info-circle me-1"></i> Sistem otomatis menormalisasi koordinat 3D/4D ke 2D WGS84 (6 desimal) dan membersihkan artefak properti.';
            };

            typeSelect.addEventListener('change', updateUploadMode);
            updateUploadMode();

            const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            }[ch]));

            const getGeoName = (props) => String(
                props.nama_desa || props.name || props.T_DESA || props.WADMKD ||
                props.T_KEC || props.WADMKC || props.NM_KEC || props.nm_kecamatan ||
                props.NAMOBJ || props.village_name || props.NAME || ''
            ).trim();

            const mapEl = document.getElementById('adminGeoPreviewMap');
            if (!mapEl || typeof L === 'undefined') return;

            const layerUrls = @json($layerUrls);
            const palette = ['#0f766e', '#0369a1', '#1d4ed8', '#4338ca', '#6d28d9', '#a21caf', '#be185d', '#c2410c', '#b45309', '#4d7c0f', '#15803d', '#115e59'];

            const map = L.map(mapEl, {
                center: [{{ appProfile()->getResolvedMapLatitude() }}, {{ appProfile()->getResolvedMapLongitude() }}],
                zoom: 12,
                scrollWheelZoom: false
            });

            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(map);

            let fitted = false;
            const fitLayerBounds = (layer) => {
                const bounds = layer.getBounds();
                if (bounds && bounds.isValid()) {
                    map.fitBounds(bounds, { padding: [24, 24] });
                    fitted = true;
                }
            };

            if (layerUrls.kecamatan) {
                fetch(layerUrls.kecamatan)
                    .then((r) => r.ok ? r.json() : null)
                    .then((data) => {
                        if (!data) return;
                        const kecLayer = L.geoJSON(data, {
                            style: { color: '#1e293b', weight: 3, opacity: 0.85, dashArray: '4, 8', fill: false, interactive: false }
                        }).addTo(map);
                        if (!fitted) fitLayerBounds(kecLayer);
                    }).catch(() => {});
            }

            if (layerUrls.desa) {
                fetch(layerUrls.desa)
                    .then((r) => r.ok ? r.json() : null)
                    .then((data) => {
                        if (!data) return;
                        const desaLayer = L.geoJSON(data, {
                            style: (f) => ({
                                fillColor: palette[data.features.indexOf(f) % palette.length],
                                color: '#ffffff',
                                weight: 1.5,
                                fillOpacity: 0.35
                            }),
                            onEachFeature: (feature, layer) => {
                                const props = feature.properties || {};
                                const nama = getGeoName(props) || 'Wilayah Desa';
                                const area = Number(props.luaskm2 || props.luas_km2 || 0);
                                const geomType = feature.geometry?.type || '';
                                const info = `<strong>${escapeHtml(nama)}</strong>` +
                                    (area > 0 ? `<br><span class="small">Luas: ${escapeHtml(area.toFixed(2))} km²</span>` : '') +
                                    (geomType ? `<br><span class="small text-muted">${escapeHtml(geomType)}</span>` : '');
                                layer.bindTooltip(info, { sticky: true });
                            }
                        }).addTo(map);
                        fitLayerBounds(desaLayer);
                    }).catch(() => {});
            }

            @php
                $profileOfficePin = [
                    'name' => 'Kantor '.(appProfile()->full_region_name ?: appProfile()->region_name ?: 'Kecamatan'),
                    'lat' => appProfile()->getResolvedMapLatitude(),
                    'lng' => appProfile()->getResolvedMapLongitude(),
                    'fromProfile' => appProfile()->hasCustomMapCoordinates(),
                ];
            @endphp
            const profileOfficePin = @json($profileOfficePin);

            if (layerUrls.poi) {
                fetch(layerUrls.poi)
                    .then((r) => r.ok ? r.json() : null)
                    .then((data) => {
                        let syncedPrimaryOffice = false;
                        const features = data && Array.isArray(data.features) ? data.features : [];

                        features.forEach((feature) => {
                            if (feature?.geometry?.type !== 'Point' || !Array.isArray(feature.geometry.coordinates) || feature.geometry.coordinates.length < 2) {
                                return;
                            }
                            const lng = Number(feature.geometry.coordinates[0]);
                            const lat = Number(feature.geometry.coordinates[1]);
                            if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

                            let latlng = L.latLng(lat, lng);
                            const props = feature.properties || {};
                            if (!syncedPrimaryOffice && props.role === 'office' && profileOfficePin.fromProfile) {
                                latlng = L.latLng(profileOfficePin.lat, profileOfficePin.lng);
                                syncedPrimaryOffice = true;
                            }
                            const nama = getGeoName(props) || 'POI';
                            L.marker(latlng).bindTooltip(escapeHtml(nama)).addTo(map);
                        });

                        if (!syncedPrimaryOffice && profileOfficePin.fromProfile) {
                            L.marker(L.latLng(profileOfficePin.lat, profileOfficePin.lng))
                                .bindTooltip(escapeHtml(profileOfficePin.name))
                                .addTo(map);
                        }
                    }).catch(() => {});
            }
        });
    </script>
@endpush
