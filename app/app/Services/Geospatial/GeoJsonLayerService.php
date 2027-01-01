<?php

namespace App\Services\Geospatial;

use App\Models\Desa;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class GeoJsonLayerService
{
    public const ALLOWED_TYPES = ['kecamatan', 'desa', 'poi'];

    public const STORAGE_DIR = 'geo';

    public const FALLBACK_PUBLIC_DIR = 'data/geo';

    public const COORDINATE_PRECISION = 6;

    private const ALLOWED_GEOMETRY_TYPES = [
        'Point',
        'MultiPoint',
        'LineString',
        'MultiLineString',
        'Polygon',
        'MultiPolygon',
    ];

    private const LAYER_LABELS = [
        'kecamatan' => 'Batas Wilayah (Master Kecamatan)',
        'desa' => 'Batas Desa (Sub-wilayah)',
        'poi' => 'Titik Penting (POI)',
    ];

    public function getLayerFilename(string $type): string
    {
        $this->assertAllowedType($type);

        return "layer_{$type}.geojson";
    }

    public function getStoragePath(string $type): string
    {
        return self::STORAGE_DIR.'/'.$this->getLayerFilename($type);
    }

    public function getFallbackAbsolutePath(string $type): string
    {
        return public_path(self::FALLBACK_PUBLIC_DIR.'/'.$this->getLayerFilename($type));
    }

    public function getLayerRawContent(string $type): ?string
    {
        $this->assertAllowedType($type);

        $disk = Storage::disk('public');
        $storagePath = $this->getStoragePath($type);

        if ($disk->exists($storagePath)) {
            $content = $disk->get($storagePath);

            return is_string($content) && $content !== '' ? $content : null;
        }

        $fallbackPath = $this->getFallbackAbsolutePath($type);
        if (File::exists($fallbackPath)) {
            $content = File::get($fallbackPath);

            return is_string($content) && $content !== '' ? $content : null;
        }

        return null;
    }

    public function getLayerPublicUrl(string $type): ?string
    {
        $this->assertAllowedType($type);

        $disk = Storage::disk('public');
        $storagePath = $this->getStoragePath($type);

        if ($disk->exists($storagePath)) {
            $mtime = $disk->lastModified($storagePath);

            return '/storage/'.$storagePath.'?v='.$mtime;
        }

        $fallbackPath = $this->getFallbackAbsolutePath($type);
        if (File::exists($fallbackPath)) {
            $mtime = File::lastModified($fallbackPath);

            return '/'.self::FALLBACK_PUBLIC_DIR.'/'.$this->getLayerFilename($type).'?v='.$mtime;
        }

        return null;
    }

    /**
     * @return array<string, string|null>
     */
    public function getPublicLayerUrls(): array
    {
        $urls = [];
        foreach (self::ALLOWED_TYPES as $type) {
            $urls[$type] = $this->getLayerPublicUrl($type);
        }

        return $urls;
    }

    /**
     * Normalize one or more raw GeoJSON strings into a clean RFC 7946 FeatureCollection.
     *
     * @param  array<int, string>  $rawJsonContents
     * @return array{geojson: array<string, mixed>, meta: array<string, mixed>}
     */
    public function normalizeCollection(string $type, array $rawJsonContents): array
    {
        $this->assertAllowedType($type);

        if (empty($rawJsonContents)) {
            throw new InvalidArgumentException('Minimal satu berkas GeoJSON harus diunggah.');
        }

        $allFeatures = [];
        foreach ($rawJsonContents as $index => $rawContent) {
            if (! is_string($rawContent) || trim($rawContent) === '') {
                throw new InvalidArgumentException('Berkas GeoJSON ke-'.($index + 1).' kosong.');
            }

            $decoded = json_decode($rawContent, true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                throw new InvalidArgumentException('Berkas ke-'.($index + 1).' bukan format JSON/GeoJSON yang valid.');
            }

            $extracted = $this->extractFeatures($decoded, $index + 1);
            foreach ($extracted as $feature) {
                $allFeatures[] = $this->normalizeFeature($type, $feature);
            }
        }

        if (empty($allFeatures)) {
            throw new InvalidArgumentException('Tidak ditemukan feature geospasial yang valid pada berkas GeoJSON.');
        }

        $mergedCount = 0;
        $matchedDesaCount = 0;

        if ($type === 'desa') {
            $lookup = $this->buildDesaLookup();
            [$allFeatures, $mergedCount, $matchedDesaCount] = $this->mergeAndEnrichDesaFeatures($allFeatures, $lookup);
        } elseif ($type === 'kecamatan') {
            $allFeatures = array_map(
                fn (array $feature): array => $this->normalizeKecamatanProperties($feature),
                $allFeatures
            );
        }

        $totalLuasKm2 = 0.0;
        $geometryTypes = [];
        foreach ($allFeatures as $feature) {
            $geomType = (string) ($feature['geometry']['type'] ?? '');
            if ($geomType !== '') {
                $geometryTypes[$geomType] = ($geometryTypes[$geomType] ?? 0) + 1;
            }
            $area = $this->extractAreaKm2($feature['properties'] ?? []);
            if ($area !== null) {
                $totalLuasKm2 += $area;
            }
        }

        return [
            'geojson' => [
                'type' => 'FeatureCollection',
                'features' => array_values($allFeatures),
            ],
            'meta' => [
                'type' => $type,
                'feature_count' => count($allFeatures),
                'merged_count' => $mergedCount,
                'matched_desa_count' => $matchedDesaCount,
                'total_luas_km2' => round($totalLuasKm2, 2),
                'geometry_types' => $geometryTypes,
            ],
        ];
    }

    /**
     * Validate, normalize, store a layer in public storage disk, and optionally sync desa areas.
     *
     * @param  array<int, string>  $rawJsonContents
     * @return array<string, mixed>
     */
    public function processAndStore(string $type, array $rawJsonContents, bool $syncDesaAreas = false): array
    {
        $normalized = $this->normalizeCollection($type, $rawJsonContents);
        $encoded = json_encode(
            $normalized['geojson'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $storagePath = $this->getStoragePath($type);
        $written = Storage::disk('public')->put($storagePath, $encoded);
        if (! $written) {
            throw new InvalidArgumentException('Gagal menyimpan berkas GeoJSON ke penyimpanan publik.');
        }

        $syncResult = null;
        if ($type === 'desa' && $syncDesaAreas) {
            $syncResult = $this->syncDesaAreasFromLayer();
        }

        return [
            'type' => $type,
            'path' => $storagePath,
            'url' => $this->getLayerPublicUrl($type),
            'size_bytes' => strlen($encoded),
            'feature_count' => $normalized['meta']['feature_count'],
            'merged_count' => $normalized['meta']['merged_count'],
            'matched_desa_count' => $normalized['meta']['matched_desa_count'],
            'total_luas_km2' => $normalized['meta']['total_luas_km2'],
            'geometry_types' => $normalized['meta']['geometry_types'],
            'sync_result' => $syncResult,
        ];
    }

    /**
     * Sync desa.luas_wilayah (in km²) from the active desa GeoJSON layer.
     *
     * @return array{updated: int, skipped: int, unmatched: array<int, string>, total_luas_km2: float}
     */
    public function syncDesaAreasFromLayer(): array
    {
        $rawContent = $this->getLayerRawContent('desa');
        if ($rawContent === null) {
            throw new InvalidArgumentException('Layer GeoJSON desa belum tersedia.');
        }

        $decoded = json_decode($rawContent, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            throw new InvalidArgumentException('Layer GeoJSON desa aktif tidak valid.');
        }

        $features = $this->extractFeatures($decoded, 1);
        $lookup = $this->buildDesaLookup();

        $updated = 0;
        $skipped = 0;
        $unmatched = [];
        $totalLuasKm2 = 0.0;

        DB::transaction(function () use ($features, $lookup, &$updated, &$skipped, &$unmatched, &$totalLuasKm2): void {
            if (! Schema::hasTable('desa') || ! Schema::hasColumn('desa', 'luas_wilayah')) {
                return;
            }

            foreach ($features as $feature) {
                $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
                $areaKm2 = $this->extractAreaKm2($props);
                if ($areaKm2 === null || $areaKm2 <= 0) {
                    $skipped++;

                    continue;
                }

                $desa = $this->findDesaMatch($props, $lookup);
                if (! $desa) {
                    $label = $this->extractRawDesaName($props) ?? ($this->extractDesaCode($props) ?? 'unknown');
                    $unmatched[] = $label;

                    continue;
                }

                $roundedArea = round($areaKm2, 2);
                DB::table('desa')
                    ->where('id', $desa->id)
                    ->update(['luas_wilayah' => $roundedArea]);

                $updated++;
                $totalLuasKm2 += $roundedArea;
            }
        });

        try {
            Cache::forget('landing_statistik_desas');
        } catch (\Throwable) {
            // Ignore cache errors in minimal environments.
        }

        return [
            'updated' => $updated,
            'skipped' => $skipped,
            'unmatched' => array_values(array_unique($unmatched)),
            'total_luas_km2' => round($totalLuasKm2, 2),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getLayersSummary(): array
    {
        $disk = Storage::disk('public');
        $totalDesaCount = Schema::hasTable('desa') ? Desa::count() : 0;
        $lookup = $this->buildDesaLookup();

        $summary = [];
        foreach (self::ALLOWED_TYPES as $type) {
            $storagePath = $this->getStoragePath($type);
            $fallbackPath = $this->getFallbackAbsolutePath($type);
            $source = 'missing';
            $sizeBytes = 0;
            $lastModified = null;
            $rawContent = null;

            if ($disk->exists($storagePath)) {
                $source = 'storage';
                $sizeBytes = (int) $disk->size($storagePath);
                $lastModified = date('Y-m-d H:i:s', (int) $disk->lastModified($storagePath));
                $rawContent = $disk->get($storagePath);
            } elseif (File::exists($fallbackPath)) {
                $source = 'default';
                $sizeBytes = (int) File::size($fallbackPath);
                $lastModified = date('Y-m-d H:i:s', (int) File::lastModified($fallbackPath));
                $rawContent = File::get($fallbackPath);
            }

            $featureCount = 0;
            $geometryTypes = [];
            $totalLuasKm2 = 0.0;
            $matchedDesaIds = [];

            if (is_string($rawContent) && $rawContent !== '') {
                $decoded = json_decode($rawContent, true);
                if (is_array($decoded) && isset($decoded['features']) && is_array($decoded['features'])) {
                    $featureCount = count($decoded['features']);
                    foreach ($decoded['features'] as $feature) {
                        if (! is_array($feature)) {
                            continue;
                        }
                        $geomType = (string) ($feature['geometry']['type'] ?? '');
                        if ($geomType !== '') {
                            $geometryTypes[$geomType] = ($geometryTypes[$geomType] ?? 0) + 1;
                        }
                        $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
                        $area = $this->extractAreaKm2($props);
                        if ($area !== null) {
                            $totalLuasKm2 += $area;
                        }
                        if ($type === 'desa') {
                            $match = $this->findDesaMatch($props, $lookup);
                            if ($match) {
                                $matchedDesaIds[$match->id] = true;
                            }
                        }
                    }
                }
            }

            $summary[] = [
                'type' => $type,
                'label' => self::LAYER_LABELS[$type] ?? ucfirst($type),
                'filename' => $this->getLayerFilename($type),
                'exists' => $source !== 'missing',
                'source' => $source,
                'can_reset' => $source === 'storage',
                'url' => $this->getLayerPublicUrl($type),
                'size_bytes' => $sizeBytes,
                'size_human' => $sizeBytes > 0 ? number_format($sizeBytes / 1024, 2).' KB' : '—',
                'last_modified' => $lastModified ?? '—',
                'feature_count' => $featureCount,
                'geometry_types' => $geometryTypes,
                'total_luas_km2' => round($totalLuasKm2, 2),
                'matched_desa_count' => count($matchedDesaIds),
                'total_desa_count' => $totalDesaCount,
            ];
        }

        return $summary;
    }

    /**
     * Compare database desa records against active desa GeoJSON features.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDesaAreaComparison(): array
    {
        if (! Schema::hasTable('desa')) {
            return [];
        }

        $desas = Desa::query()->orderBy('kode_desa', 'asc')->orderBy('nama_desa', 'asc')->get();
        $lookup = $this->buildDesaLookupFromCollection($desas);
        $geoByDesaId = [];

        $rawContent = $this->getLayerRawContent('desa');
        if ($rawContent !== null) {
            $decoded = json_decode($rawContent, true);
            if (is_array($decoded) && isset($decoded['features']) && is_array($decoded['features'])) {
                foreach ($decoded['features'] as $feature) {
                    if (! is_array($feature)) {
                        continue;
                    }
                    $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
                    $match = $this->findDesaMatch($props, $lookup);
                    if (! $match) {
                        continue;
                    }
                    $geoByDesaId[$match->id] = [
                        'luas_km2' => $this->extractAreaKm2($props),
                        'geometry_type' => (string) ($feature['geometry']['type'] ?? ''),
                    ];
                }
            }
        }

        $hasLuasColumn = Schema::hasColumn('desa', 'luas_wilayah');
        $rows = [];
        foreach ($desas as $desa) {
            $geo = $geoByDesaId[$desa->id] ?? null;
            $dbLuas = $hasLuasColumn ? round((float) ($desa->luas_wilayah ?? 0), 2) : 0.0;
            $geoLuas = isset($geo['luas_km2']) ? round((float) $geo['luas_km2'], 2) : null;

            $rows[] = [
                'id' => $desa->id,
                'kode_desa' => $desa->kode_desa,
                'nama_desa' => $desa->nama_desa,
                'db_luas_km2' => $dbLuas,
                'geo_luas_km2' => $geoLuas,
                'geometry_type' => $geo['geometry_type'] ?? null,
                'has_polygon' => $geo !== null,
                'is_synced' => $geoLuas !== null && $geoLuas > 0 && abs($dbLuas - $geoLuas) < 0.01,
            ];
        }

        return $rows;
    }

    public function resetLayer(string $type): bool
    {
        $this->assertAllowedType($type);

        $disk = Storage::disk('public');
        $storagePath = $this->getStoragePath($type);

        if (! $disk->exists($storagePath)) {
            return false;
        }

        return $disk->delete($storagePath);
    }

    public function normalizeName(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $cleaned = trim(strip_tags($value));
        $cleaned = preg_replace('/^(desa|kelurahan|kecamatan|kec\.?)\s+/i', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/[^a-z0-9]/i', '', $cleaned) ?? $cleaned;

        return strtolower($cleaned);
    }

    private function assertAllowedType(string $type): void
    {
        if (! in_array($type, self::ALLOWED_TYPES, true)) {
            throw new InvalidArgumentException("Tipe layer GeoJSON tidak valid: {$type}");
        }
    }

    /**
     * @param  array<string, mixed>  $decoded
     * @return array<int, array<string, mixed>>
     */
    private function extractFeatures(array $decoded, int $fileNumber): array
    {
        $rootType = $decoded['type'] ?? null;

        if ($rootType === 'FeatureCollection') {
            if (! isset($decoded['features']) || ! is_array($decoded['features'])) {
                throw new InvalidArgumentException("Berkas ke-{$fileNumber} tidak memiliki daftar 'features' yang valid.");
            }

            return array_values($decoded['features']);
        }

        if ($rootType === 'Feature') {
            return [$decoded];
        }

        throw new InvalidArgumentException("Berkas ke-{$fileNumber} harus bertipe GeoJSON FeatureCollection atau Feature.");
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeFeature(string $type, mixed $feature): array
    {
        if (! is_array($feature) || ($feature['type'] ?? null) !== 'Feature') {
            throw new InvalidArgumentException('Terdapat elemen bukan GeoJSON Feature yang valid.');
        }

        $geometry = $feature['geometry'] ?? null;
        if (! is_array($geometry)) {
            throw new InvalidArgumentException('Terdapat feature tanpa geometry yang valid.');
        }

        $geometryType = $geometry['type'] ?? null;
        if (! is_string($geometryType) || ! in_array($geometryType, self::ALLOWED_GEOMETRY_TYPES, true)) {
            throw new InvalidArgumentException('Tipe geometry GeoJSON tidak didukung: '.(is_scalar($geometryType) ? (string) $geometryType : 'unknown'));
        }

        $coordinates = $geometry['coordinates'] ?? null;
        if (! is_array($coordinates) || empty($coordinates)) {
            throw new InvalidArgumentException("Geometry {$geometryType} tidak memiliki koordinat yang valid.");
        }

        $normalizedCoords = $this->normalizeCoordinates($coordinates, $geometryType);
        $rawProps = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
        $sanitizedProps = $this->sanitizeProperties($rawProps, $type);

        return [
            'type' => 'Feature',
            'properties' => $sanitizedProps,
            'geometry' => [
                'type' => $geometryType,
                'coordinates' => $normalizedCoords,
            ],
        ];
    }

    /**
     * @param  array<mixed>  $coordinates
     * @return array<mixed>
     */
    private function normalizeCoordinates(array $coordinates, string $geometryType): array
    {
        if ($geometryType === 'Point') {
            return $this->normalizePosition($coordinates);
        }

        return $this->normalizeCoordinateList($coordinates);
    }

    /**
     * @param  array<mixed>  $list
     * @return array<mixed>
     */
    private function normalizeCoordinateList(array $list): array
    {
        if (empty($list)) {
            throw new InvalidArgumentException('Array koordinat GeoJSON tidak boleh kosong.');
        }

        if ($this->isPosition($list)) {
            return $this->normalizePosition($list);
        }

        $normalized = [];
        foreach ($list as $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException('Struktur koordinat GeoJSON tidak valid.');
            }
            $normalized[] = $this->normalizeCoordinateList($item);
        }

        return $normalized;
    }

    /**
     * @param  array<mixed>  $candidate
     */
    private function isPosition(array $candidate): bool
    {
        return isset($candidate[0], $candidate[1])
            && is_numeric($candidate[0])
            && is_numeric($candidate[1]);
    }

    /**
     * Strip 3D/4D Z/M dimensions to RFC 7946 2D [lon, lat] and validate WGS84 bounds.
     *
     * @param  array<mixed>  $position
     * @return array{0: float, 1: float}
     */
    private function normalizePosition(array $position): array
    {
        if (! $this->isPosition($position)) {
            throw new InvalidArgumentException('Titik koordinat GeoJSON harus berisi minimal [longitude, latitude] numerik.');
        }

        $lon = (float) $position[0];
        $lat = (float) $position[1];

        if (! is_finite($lon) || ! is_finite($lat) || $lon < -180.0 || $lon > 180.0 || $lat < -90.0 || $lat > 90.0) {
            throw new InvalidArgumentException("Koordinat di luar rentang WGS84 yang valid: [{$lon}, {$lat}].");
        }

        return [
            round($lon, self::COORDINATE_PRECISION),
            round($lat, self::COORDINATE_PRECISION),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function sanitizeProperties(array $properties, string $type): array
    {
        $sanitized = [];

        foreach ($properties as $key => $value) {
            $cleanKey = trim(strip_tags((string) $key));
            if ($cleanKey === '') {
                continue;
            }

            if (is_string($value)) {
                $cleanValue = trim(strip_tags($value));
                if (strtolower($cleanKey) === 'map_url') {
                    $sanitized[$cleanKey] = $this->sanitizeHttpUrl($cleanValue);
                } else {
                    $sanitized[$cleanKey] = $cleanValue;
                }
            } elseif (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $sanitized[$cleanKey] = $value;
            } elseif (is_array($value)) {
                $sanitized[$cleanKey] = $this->sanitizeProperties($value, $type);
            }
        }

        if ($type === 'poi' && array_key_exists('map_url', $sanitized) && $sanitized['map_url'] === null) {
            unset($sanitized['map_url']);
        }

        return $sanitized;
    }

    private function sanitizeHttpUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    /**
     * Fix GIS dissolve artifacts on kecamatan boundary layers.
     *
     * @param  array<string, mixed>  $feature
     * @return array<string, mixed>
     */
    private function normalizeKecamatanProperties(array $feature): array
    {
        $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
        $hasKecamatanKeys = ! empty($props['T_KEC']) || ! empty($props['WADMKC']) || ! empty($props['NM_KEC']) || ! empty($props['nm_kecamatan']) || ! empty($props['KEC']);

        $rawName = $props['T_KEC']
            ?? $props['WADMKC']
            ?? $props['NM_KEC']
            ?? $props['nm_kecamatan']
            ?? $props['KEC']
            ?? $props['NAMOBJ']
            ?? $props['name']
            ?? '';

        $canonicalName = $this->formatRegionTitle((string) $rawName);

        if ($canonicalName !== '') {
            $props['nm_kecamatan'] = $canonicalName;
            $props['NM_KEC'] = $canonicalName;
            $props['name'] = $canonicalName;
            $props['NAMOBJ'] = $canonicalName;
        }

        if (! empty($props['KDCPUM']) && empty($props['kd_kecamatan'])) {
            $props['kd_kecamatan'] = trim((string) $props['KDCPUM']);
        }

        if ($hasKecamatanKeys) {
            unset($props['WADMKD'], $props['KDEPUM'], $props['T_DESA'], $props['kode_desa'], $props['nama_desa']);
        }

        $feature['properties'] = $props;

        return $feature;
    }

    private function formatRegionTitle(string $name): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        if ($clean === '') {
            return '';
        }

        // Convert ALL-CAPS labels like "KECAMATAN BESUK" to "Kecamatan Besuk"
        if ($clean === mb_strtoupper($clean, 'UTF-8') && preg_match('/[A-Z]/', $clean)) {
            return Str::title(mb_strtolower($clean, 'UTF-8'));
        }

        return $clean;
    }

    /**
     * Merge split/exclave desa polygons (same KDEPUM or normalized name) into MultiPolygon and enrich from DB.
     *
     * @param  array<int, array<string, mixed>>  $features
     * @param  array{by_code: array<string, Desa>, by_name: array<string, Desa>}  $lookup
     * @return array{0: array<int, array<string, mixed>>, 1: int, 2: int}
     */
    private function mergeAndEnrichDesaFeatures(array $features, array $lookup): array
    {
        $groups = [];

        foreach ($features as $idx => $feature) {
            $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $code = $this->extractDesaCode($props);
            $rawName = $this->extractRawDesaName($props);
            $normName = $this->normalizeName($rawName);

            if ($code !== null) {
                $key = 'code:'.$code;
            } elseif ($normName !== '') {
                $key = 'name:'.$normName;
            } else {
                $key = 'idx:'.$idx;
            }

            $groups[$key][] = $feature;
        }

        $mergedFeatures = [];
        $mergedCount = 0;
        $matchedDesaCount = 0;

        foreach ($groups as $group) {
            if (count($group) > 1) {
                $merged = $this->mergePolygonFeatures($group);
                $mergedCount += count($group) - 1;
            } else {
                $merged = $group[0];
            }

            $props = is_array($merged['properties'] ?? null) ? $merged['properties'] : [];
            $desa = $this->findDesaMatch($props, $lookup);

            if ($desa) {
                $props['kode_desa'] = $desa->kode_desa;
                $props['nama_desa'] = $desa->nama_desa;
                $props['name'] = $desa->nama_desa;
                if (empty($props['KDEPUM'])) {
                    $props['KDEPUM'] = $desa->kode_desa;
                }
                $matchedDesaCount++;
            } else {
                $fallbackName = $this->extractRawDesaName($props);
                if ($fallbackName !== null && empty($props['name'])) {
                    $props['name'] = $fallbackName;
                }
            }

            $areaKm2 = $this->extractAreaKm2($props);
            if ($areaKm2 !== null) {
                $props['luaskm2'] = round($areaKm2, 2);
            }
            if (isset($props['Luashektar']) && is_numeric($props['Luashektar'])) {
                $props['Luashektar'] = round((float) $props['Luashektar'], 2);
            }

            $merged['properties'] = $props;
            $mergedFeatures[] = $merged;
        }

        usort($mergedFeatures, function (array $a, array $b): int {
            $propsA = is_array($a['properties'] ?? null) ? $a['properties'] : [];
            $propsB = is_array($b['properties'] ?? null) ? $b['properties'] : [];

            $codeA = (string) ($propsA['kode_desa'] ?? $propsA['KDEPUM'] ?? '');
            $codeB = (string) ($propsB['kode_desa'] ?? $propsB['KDEPUM'] ?? '');

            if ($codeA !== $codeB) {
                if ($codeA === '') {
                    return 1;
                }
                if ($codeB === '') {
                    return -1;
                }

                return strcmp($codeA, $codeB);
            }

            $nameA = (string) ($propsA['nama_desa'] ?? $propsA['name'] ?? $propsA['NAMOBJ'] ?? '');
            $nameB = (string) ($propsB['nama_desa'] ?? $propsB['name'] ?? $propsB['NAMOBJ'] ?? '');

            return strcmp($nameA, $nameB);
        });

        return [$mergedFeatures, $mergedCount, $matchedDesaCount];
    }

    /**
     * @param  array<int, array<string, mixed>>  $group
     * @return array<string, mixed>
     */
    private function mergePolygonFeatures(array $group): array
    {
        $base = $group[0];
        $polygons = [];
        $sumLuasKm2 = 0.0;
        $hasLuasKm2 = false;
        $sumLuasHektar = 0.0;
        $hasLuasHektar = false;

        foreach ($group as $feature) {
            $geomType = $feature['geometry']['type'] ?? null;
            $coords = $feature['geometry']['coordinates'] ?? [];

            if ($geomType === 'Polygon') {
                $polygons[] = $coords;
            } elseif ($geomType === 'MultiPolygon') {
                foreach ($coords as $poly) {
                    $polygons[] = $poly;
                }
            } else {
                // Keep non-polygon feature untouched if mixed geometry cannot form a MultiPolygon.
                return $base;
            }

            $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $areaKm2 = $this->extractAreaKm2($props);
            if ($areaKm2 !== null) {
                $sumLuasKm2 += $areaKm2;
                $hasLuasKm2 = true;
            }

            if (isset($props['Luashektar']) && is_numeric($props['Luashektar'])) {
                $sumLuasHektar += (float) $props['Luashektar'];
                $hasLuasHektar = true;
            }
        }

        $mergedProps = is_array($base['properties'] ?? null) ? $base['properties'] : [];
        if ($hasLuasKm2) {
            $mergedProps['luaskm2'] = round($sumLuasKm2, 2);
        }
        if ($hasLuasHektar) {
            $mergedProps['Luashektar'] = round($sumLuasHektar, 2);
        }
        $mergedProps['merged_parts'] = count($group);

        return [
            'type' => 'Feature',
            'properties' => $mergedProps,
            'geometry' => [
                'type' => count($polygons) === 1 ? 'Polygon' : 'MultiPolygon',
                'coordinates' => count($polygons) === 1 ? $polygons[0] : $polygons,
            ],
        ];
    }

    /**
     * @return array{by_code: array<string, Desa>, by_name: array<string, Desa>}
     */
    private function buildDesaLookup(): array
    {
        if (! Schema::hasTable('desa')) {
            return ['by_code' => [], 'by_name' => []];
        }

        return $this->buildDesaLookupFromCollection(Desa::all());
    }

    /**
     * @param  Collection<int, Desa>  $desas
     * @return array{by_code: array<string, Desa>, by_name: array<string, Desa>}
     */
    private function buildDesaLookupFromCollection(Collection $desas): array
    {
        $byCode = [];
        $byName = [];

        foreach ($desas as $desa) {
            $code = trim((string) ($desa->kode_desa ?? ''));
            if ($code !== '') {
                $byCode[$code] = $desa;
            }

            $normName = $this->normalizeName((string) ($desa->nama_desa ?? ''));
            if ($normName !== '') {
                $byName[$normName] = $desa;
            }
        }

        return [
            'by_code' => $byCode,
            'by_name' => $byName,
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array{by_code: array<string, Desa>, by_name: array<string, Desa>}  $lookup
     */
    private function findDesaMatch(array $props, array $lookup): ?Desa
    {
        $code = $this->extractDesaCode($props);
        if ($code !== null && isset($lookup['by_code'][$code])) {
            return $lookup['by_code'][$code];
        }

        $candidates = [
            $props['nama_desa'] ?? null,
            $props['name'] ?? null,
            $props['T_DESA'] ?? null,
            $props['WADMKD'] ?? null,
            $props['NAMOBJ'] ?? null,
            $props['village_name'] ?? null,
            $props['NAME'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }
            $norm = $this->normalizeName($candidate);
            if ($norm !== '' && isset($lookup['by_name'][$norm])) {
                return $lookup['by_name'][$norm];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function extractDesaCode(array $props): ?string
    {
        foreach (['kode_desa', 'KDEPUM'] as $key) {
            if (! empty($props[$key]) && is_scalar($props[$key])) {
                $code = trim((string) $props[$key]);
                if ($code !== '') {
                    return $code;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function extractRawDesaName(array $props): ?string
    {
        foreach (['nama_desa', 'name', 'T_DESA', 'WADMKD', 'NAMOBJ', 'village_name', 'NAME'] as $key) {
            if (! empty($props[$key]) && is_string($props[$key])) {
                $name = trim($props[$key]);
                if ($name !== '') {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function extractAreaKm2(array $props): ?float
    {
        foreach (['luaskm2', 'luas_km2', 'luas_wilayah'] as $key) {
            if (isset($props[$key]) && is_numeric($props[$key])) {
                return (float) $props[$key];
            }
        }

        if (isset($props['Luashektar']) && is_numeric($props['Luashektar'])) {
            return (float) $props['Luashektar'] / 100.0;
        }

        return null;
    }
}
