<?php

namespace App\Services;

use App\Models\AppProfile;
use App\Models\BmkgAlertLog;
use App\Models\Desa;
use App\Models\WahaN8nSetting;
use App\Services\Weather\CapPolygonVerifier;
use App\Services\Weather\OpenMeteoClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WeatherService
{
    /**
     * Resolve default ADM4 BMKG code dynamically from AppProfile or Desa master table.
     */
    protected function resolveDefaultAdm4(): string
    {
        $configured = trim((string) (appProfile()->bmkg_adm4_code ?? ''));
        if ($configured !== '') {
            return $configured;
        }

        try {
            $firstKode = trim((string) (Desa::whereNotNull('kode_desa')
                ->where('kode_desa', '!=', '')
                ->orderBy('kode_desa')
                ->value('kode_desa') ?? ''));
            if ($firstKode !== '') {
                return $firstKode;
            }
        } catch (\Throwable) {
            // Fallback when DB table is unavailable during early boot/test
        }

        return '';
    }

    public const SOURCE_ATTRIBUTION = 'BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)';

    protected const SEVERITY_RANK = [
        'minor' => 1,
        'moderate' => 2,
        'severe' => 3,
        'extreme' => 4,
    ];

    public function __construct(
        protected ?CapPolygonVerifier $polygonVerifier = null,
        protected ?OpenMeteoClient $openMeteo = null,
    ) {
        $this->polygonVerifier ??= new CapPolygonVerifier;
        $this->openMeteo ??= new OpenMeteoClient;
    }

    /**
     * Base HTTP client configured for BMKG endpoints (IPv4 only to avoid WSL IPv6 timeouts).
     */
    protected function bmkgClient(int $timeout = 10)
    {
        return Http::timeout($timeout)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->withHeaders(['User-Agent' => 'BesukSAE-BMKG-Client/1.0']);
    }

    /**
     * Get weather forecast for a specific ADM4 code.
     */
    public function getForecast(?string $adm4 = null, bool $forceRefresh = false): array
    {
        $adm4 = trim((string) ($adm4 ?: $this->resolveDefaultAdm4()));
        if ($adm4 === '') {
            $coords = $this->getTargetCoordinates();
            $fallback = $this->openMeteo->getForecast($coords['lat'], $coords['lon'], $forceRefresh);
            if ($fallback['success'] ?? false) {
                return $this->formatOpenMeteoFallback($fallback, '');
            }

            return ['success' => false, 'message' => 'Kode wilayah BMKG (ADM4) belum dikonfigurasi'];
        }
        $cacheKey = "weather_forecast_{$adm4}";

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 1800, function () use ($adm4, $forceRefresh) {
            try {
                $response = $this->bmkgClient(10)->get('https://api.bmkg.go.id/publik/prakiraan-cuaca', [
                    'adm4' => $adm4,
                ]);

                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json)) {
                        return $this->parseBmkgData($json, $adm4);
                    }
                }

                Log::warning("BMKG API returned error for ADM4: {$adm4}", [
                    'status' => $response->status(),
                ]);
            } catch (\Throwable $e) {
                Log::error('Failed to fetch weather from BMKG: '.$e->getMessage());
            }

            $coords = $this->getTargetCoordinates();
            $fallback = $this->openMeteo->getForecast($coords['lat'], $coords['lon'], $forceRefresh);
            if ($fallback['success'] ?? false) {
                return $this->formatOpenMeteoFallback($fallback, $adm4);
            }

            return ['success' => false, 'message' => 'Gagal mengambil data prakiraan cuaca BMKG'];
        });
    }

    /**
     * Fetch GPS-based Open-Meteo forecast for cross-checking BMKG data.
     */
    public function getCrossCheckForecast(?float $lat = null, ?float $lon = null, bool $forceRefresh = false): array
    {
        $coords = ($lat !== null && $lon !== null)
            ? ['lat' => $lat, 'lon' => $lon]
            : $this->getTargetCoordinates();

        return $this->openMeteo->getForecast($coords['lat'], $coords['lon'], $forceRefresh);
    }

    /**
     * Resolve target coordinates without calling getForecast() to avoid recursion.
     *
     * @return array{lat: float, lon: float}
     */
    public function getTargetCoordinates(?array $forecastMeta = null): array
    {
        $profile = appProfile();
        if ($profile->hasCustomMapCoordinates()) {
            return [
                'lat' => $profile->getResolvedMapLatitude(),
                'lon' => $profile->getResolvedMapLongitude(),
            ];
        }

        if (is_numeric($forecastMeta['lat'] ?? null) && is_numeric($forecastMeta['lon'] ?? null)) {
            return [
                'lat' => (float) $forecastMeta['lat'],
                'lon' => (float) $forecastMeta['lon'],
            ];
        }

        return [
            'lat' => AppProfile::DEFAULT_MAP_LATITUDE,
            'lon' => AppProfile::DEFAULT_MAP_LONGITUDE,
        ];
    }

    /**
     * Clear cached forecast and active alert summary.
     */
    public function clearCache(?string $adm4 = null): void
    {
        $adm4 = trim((string) ($adm4 ?: $this->resolveDefaultAdm4()));
        if ($adm4 !== '') {
            Cache::forget("weather_forecast_{$adm4}");
        }
        Cache::forget('bmkg_active_alert_summary');

        $coords = $this->getTargetCoordinates();
        $this->openMeteo->clearCache($coords['lat'], $coords['lon']);
    }

    /**
     * Convert Open-Meteo forecast into BMKG-compatible fallback payload.
     */
    protected function formatOpenMeteoFallback(array $fallback, string $adm4): array
    {
        $profile = appProfile();
        $kecamatan = $profile->short_region_name;
        $kotkab = $profile->short_parent_region_name;
        $provinsi = (string) config('services.bapanas.default_province_name', 'Jawa Timur');
        $location = "Kec. {$kecamatan} (Koordinat GPS)";
        $sourceAttribution = OpenMeteoClient::SOURCE_ATTRIBUTION.' (cadangan saat BMKG tidak merespons)';

        $text = "Prakiraan Cuaca di {$location} (Sumber: {$sourceAttribution}):\n";
        foreach ($fallback['today_summary'] ?? [] as $entry) {
            $text .= "- {$entry}\n";
        }

        return [
            'success' => true,
            'is_fallback' => true,
            'adm4' => $adm4,
            'provinsi' => $provinsi,
            'kotkab' => $kotkab,
            'kecamatan' => $kecamatan,
            'desa' => null,
            'lat' => $fallback['lat'] ?? null,
            'lon' => $fallback['lon'] ?? null,
            'location' => $location,
            'current' => $fallback['current'] ?? null,
            'current_temp' => $fallback['current_temp'] ?? null,
            'current_humidity' => $fallback['current_humidity'] ?? null,
            'current_wind_speed' => $fallback['current_wind_speed'] ?? null,
            'current_time' => $fallback['current_time'] ?? null,
            'today_summary' => $fallback['today_summary'] ?? [],
            'raw_text' => $text,
            'source_attribution' => $sourceAttribution,
        ];
    }

    /**
     * Return dynamic target region context based on admin profile + BMKG ADM4 metadata.
     *
     * @return array{kecamatan: string, kabupaten: string, provinsi: string, desa: string|null, adm4: string}
     */
    public function getTargetRegionContext(): array
    {
        $profile = appProfile();
        $adm4 = $this->resolveDefaultAdm4();
        $rawRegion = trim((string) ($profile->region_name ?? ''));
        $adminKecamatan = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion));

        $forecast = $adm4 !== '' ? $this->getForecast($adm4) : [];
        $meta = ($forecast['success'] ?? false) ? $forecast : [];

        $kecamatan = $adminKecamatan !== '' ? $adminKecamatan : (string) ($meta['kecamatan'] ?? $profile->short_region_name);
        $kabupaten = trim((string) preg_replace('/^(kabupaten|kab\.?|kota)\s+/iu', '', (string) ($meta['kotkab'] ?? $profile->short_parent_region_name)));
        $provinsi = trim((string) ($meta['provinsi'] ?? config('services.bapanas.default_province_name', 'Jawa Timur')));
        $desa = $meta['desa'] ?? null;

        return [
            'kecamatan' => $kecamatan !== '' ? $kecamatan : $profile->short_region_name,
            'kabupaten' => $kabupaten !== '' ? $kabupaten : $profile->short_parent_region_name,
            'provinsi' => $provinsi !== '' ? $provinsi : 'Indonesia',
            'desa' => $desa,
            'adm4' => $adm4,
        ];
    }

    /**
     * Parse raw BMKG JSON into a structured format with location metadata.
     */
    protected function parseBmkgData(array $data, string $requestedAdm4): array
    {
        $profile = appProfile();
        $lokasi = $data['lokasi'] ?? ($data['data'][0]['lokasi'] ?? []);
        $kecamatan = $lokasi['kecamatan'] ?? ($lokasi['nama'] ?? $profile->short_region_name);
        $kotkab = $lokasi['kotkab'] ?? $profile->short_parent_region_name;
        $provinsi = $lokasi['provinsi'] ?? (string) config('services.bapanas.default_province_name', 'Jawa Timur');
        $desa = $lokasi['desa'] ?? null;
        $adm4 = $lokasi['adm4'] ?? $requestedAdm4;

        $rawCuaca = $data['data'][0]['cuaca'] ?? [];
        $forecasts = [];

        foreach ($rawCuaca as $item) {
            if (! is_array($item)) {
                continue;
            }
            if (isset($item['datetime']) || isset($item['local_datetime'])) {
                $forecasts[] = $item;
            } else {
                foreach ($item as $subItem) {
                    if (is_array($subItem) && (isset($subItem['datetime']) || isset($subItem['local_datetime']))) {
                        $forecasts[] = $subItem;
                    }
                }
            }
        }

        if (empty($forecasts)) {
            return ['success' => false, 'message' => 'Data ramalan cuaca BMKG tidak tersedia'];
        }

        $formatted = [
            'success' => true,
            'is_fallback' => false,
            'adm4' => $adm4,
            'provinsi' => $provinsi,
            'kotkab' => $kotkab,
            'kecamatan' => $kecamatan,
            'desa' => $desa,
            'lat' => isset($lokasi['lat']) && is_numeric($lokasi['lat']) ? (float) $lokasi['lat'] : null,
            'lon' => isset($lokasi['lon']) && is_numeric($lokasi['lon']) ? (float) $lokasi['lon'] : null,
            'location' => $desa ? "{$desa}, Kec. {$kecamatan}, {$kotkab}" : "Kec. {$kecamatan}, {$kotkab}",
            'current' => null,
            'current_temp' => null,
            'current_humidity' => null,
            'current_wind_speed' => null,
            'current_time' => null,
            'today_summary' => [],
            'raw_text' => '',
            'source_attribution' => self::SOURCE_ATTRIBUTION,
        ];

        $now = now('Asia/Jakarta');
        $text = "Prakiraan Cuaca di {$formatted['location']} (Sumber: ".self::SOURCE_ATTRIBUTION."):\n";
        $closestPast = null;
        $closestFuture = null;

        foreach ($forecasts as $f) {
            try {
                $time = isset($f['local_datetime'])
                    ? Carbon::parse($f['local_datetime'], 'Asia/Jakarta')
                    : (isset($f['datetime']) ? Carbon::parse($f['datetime'])->setTimezone('Asia/Jakarta') : null);
            } catch (\Throwable $e) {
                continue;
            }

            if (! $time || abs($time->diffInDays($now, true)) > 1) {
                continue;
            }

            $condition = $f['weather_desc'] ?? ($f['condition_name'] ?? 'Berawan');
            $temp = $f['t'] ?? ($f['temp'] ?? '??');
            $humidity = $f['hu'] ?? '??';
            $windSpeed = $f['ws'] ?? null;

            $timeStr = $time->format('H:i');
            $dayStr = $time->isSameDay($now) ? 'Hari ini' : ($time->isTomorrow() ? 'Besok' : $time->format('d/m'));

            $windPart = $windSpeed !== null ? ", Angin: {$windSpeed} km/jam" : '';
            $entry = "[{$dayStr} {$timeStr} WIB] {$condition}, Suhu: {$temp}°C, Lembab: {$humidity}%{$windPart}";
            $formatted['today_summary'][] = $entry;
            $text .= "- {$entry}\n";

            $slot = [
                'time' => $time,
                'condition' => $condition,
                'temp' => $temp,
                'humidity' => $humidity,
                'wind_speed' => $windSpeed,
            ];

            if ($time->lte($now) && ($closestPast === null || $time->gt($closestPast['time']))) {
                $closestPast = $slot;
            } elseif ($time->gt($now) && ($closestFuture === null || $time->lt($closestFuture['time']))) {
                $closestFuture = $slot;
            }
        }

        $chosen = $closestPast ?? $closestFuture;
        if ($chosen) {
            $formatted['current'] = $chosen['condition'];
            $formatted['current_temp'] = $chosen['temp'];
            $formatted['current_humidity'] = $chosen['humidity'];
            $formatted['current_wind_speed'] = $chosen['wind_speed'];
            $formatted['current_time'] = $chosen['time']->format('d M Y, H:i').' WIB';
        }

        $formatted['raw_text'] = $text;

        return $formatted;
    }

    /**
     * Two-stage BMKG CAP Nowcast check:
     * 1) Fetch RSS feed (IPv4) and filter items relevant to target province/kabupaten/kecamatan.
     * 2) Fetch linked CAP XML for exact <areaDesc>, <severity>, <urgency>, <expires>, and <instruction>.
     */
    public function checkBmkgAlerts(?string $scope = null, ?string $minSeverity = null): array
    {
        $settings = WahaN8nSetting::getSettings();
        $scope = in_array($scope, ['kecamatan', 'kabupaten'], true)
            ? $scope
            : ($settings?->weather_alert_scope ?? 'kecamatan');
        $minSeverity = $minSeverity ?: ($settings?->weather_alert_min_severity ?? 'Moderate');
        $minRank = self::SEVERITY_RANK[strtolower($minSeverity)] ?? 2;

        $region = $this->getTargetRegionContext();
        $coords = $this->getTargetCoordinates();

        try {
            $rssResponse = $this->bmkgClient(10)->get('https://www.bmkg.go.id/alerts/nowcast/id/rss.xml');
            if (! $rssResponse->successful()) {
                $rssResponse = $this->bmkgClient(10)->get('https://www.bmkg.go.id/alerts/nowcast/id');
            }

            if (! $rssResponse->successful()) {
                return [
                    'success' => false,
                    'message' => 'Gagal terhubung ke server Peringatan Dini BMKG (HTTP '.$rssResponse->status().')',
                    'region' => $region,
                    'alerts' => [],
                ];
            }

            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($rssResponse->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
            if (! $xml || ! isset($xml->channel->item)) {
                return [
                    'success' => false,
                    'message' => 'Format RSS BMKG tidak valid',
                    'region' => $region,
                    'alerts' => [],
                ];
            }

            $alerts = [];

            foreach ($xml->channel->item as $item) {
                $title = trim((string) $item->title);
                $description = trim(strip_tags((string) $item->description));
                $link = trim((string) $item->link);
                $guid = trim((string) ($item->guid ?: $link ?: md5($title.'|'.$item->pubDate)));
                $pubDate = trim((string) $item->pubDate);

                $rssHaystack = $title.' '.$description;
                $mightBeRelevant = $this->matchesWord($rssHaystack, $region['provinsi'])
                    || $this->matchesWord($rssHaystack, $region['kabupaten'])
                    || $this->matchesWord($rssHaystack, $region['kecamatan']);

                if (! $mightBeRelevant) {
                    continue;
                }

                $cap = null;
                if ($link !== '' && str_contains(strtolower($link), '.xml') && str_starts_with(strtolower($link), 'https://')) {
                    $cap = $this->fetchCapDetail($link);
                }

                if ($cap !== null) {
                    // Ignore expired CAP alerts
                    if (! empty($cap['expires_at']) && $cap['expires_at']->isPast()) {
                        continue;
                    }

                    $severity = $cap['severity'] ?: 'Moderate';
                    $severityRank = self::SEVERITY_RANK[strtolower($severity)] ?? 2;
                    if ($severityRank < $minRank) {
                        continue;
                    }

                    $areaHaystack = implode(' ', array_filter([
                        $cap['area_desc'],
                        $cap['description'],
                        $cap['headline'],
                    ]));

                    $matchedArea = $this->matchScopeRegion($areaHaystack, $region, $scope);
                    if ($matchedArea === null) {
                        continue;
                    }

                    $polygons = $cap['polygons'] ?? [];
                    $polygonCount = count($polygons);
                    $polygonVerified = null;

                    if ($polygonCount > 0) {
                        $polygonVerified = $this->polygonVerifier->matchesAnyPolygon($coords['lat'], $coords['lon'], $polygons);
                        if ($scope === 'kecamatan' && ! $polygonVerified) {
                            Log::info('BMKG CAP text matched kecamatan but target coordinates are outside all CAP polygons; skipping', [
                                'guid' => $guid,
                                'kecamatan' => $region['kecamatan'],
                                'lat' => $coords['lat'],
                                'lon' => $coords['lon'],
                                'polygon_count' => $polygonCount,
                            ]);

                            continue;
                        }
                    }

                    $headline = $cap['headline'] ?: $title;
                    $expiresStr = $cap['expires_at'] ? $cap['expires_at']->toIso8601String() : '';
                    $contentHash = hash('sha256', $guid.'|'.$expiresStr.'|'.$severity.'|'.$headline);

                    $alerts[] = [
                        'id' => $guid,
                        'content_hash' => $contentHash,
                        'source_stage' => 'cap_xml',
                        'title' => $headline,
                        'event' => $cap['event'] ?: 'Cuaca Ekstrem',
                        'description' => $cap['description'] ?: $description,
                        'instruction' => $cap['instruction'],
                        'severity' => $severity,
                        'urgency' => $cap['urgency'] ?: 'Immediate',
                        'certainty' => $cap['certainty'] ?: 'Observed',
                        'area_desc' => $cap['area_desc'],
                        'area_matched' => $matchedArea,
                        'polygon_verified' => $polygonVerified,
                        'polygon_count' => $polygonCount,
                        'effective_at' => $cap['effective_at']?->toIso8601String(),
                        'expires_at' => $cap['expires_at']?->toIso8601String(),
                        'link' => $link,
                        'pubDate' => $pubDate,
                    ];
                } else {
                    // Safe fallback: only match explicit RSS text against configured scope
                    $matchedArea = $this->matchScopeRegion($rssHaystack, $region, $scope);
                    if ($matchedArea === null) {
                        continue;
                    }

                    $severity = 'Moderate';
                    if ((self::SEVERITY_RANK['moderate'] ?? 2) < $minRank) {
                        continue;
                    }

                    $contentHash = hash('sha256', $guid.'|'.$pubDate.'|'.$severity.'|'.$title);
                    $alerts[] = [
                        'id' => $guid,
                        'content_hash' => $contentHash,
                        'source_stage' => 'rss_fallback',
                        'title' => $title,
                        'event' => 'Peringatan Dini Cuaca',
                        'description' => $description,
                        'instruction' => 'Waspadai potensi hujan lebat, petir, dan angin kencang serta ikuti informasi resmi BMKG.',
                        'severity' => $severity,
                        'urgency' => 'Expected',
                        'certainty' => 'Likely',
                        'area_desc' => $matchedArea,
                        'area_matched' => $matchedArea,
                        'effective_at' => null,
                        'expires_at' => null,
                        'link' => $link,
                        'pubDate' => $pubDate,
                    ];
                }
            }

            return [
                'success' => true,
                'region' => $region,
                'scope' => $scope,
                'min_severity' => $minSeverity,
                'alerts' => $alerts,
                'checked_at' => now('Asia/Jakarta')->toIso8601String(),
                'source_attribution' => self::SOURCE_ATTRIBUTION,
            ];
        } catch (\Throwable $e) {
            Log::error('Error checking BMKG alerts: '.$e->getMessage());

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'region' => $region,
                'alerts' => [],
            ];
        }
    }

    /**
     * Fetch and parse a BMKG CAP 1.2 XML alert document.
     */
    protected function fetchCapDetail(string $capUrl): ?array
    {
        try {
            $resp = $this->bmkgClient(10)->get($capUrl);
            if (! $resp->successful()) {
                return null;
            }

            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($resp->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
            if (! $xml) {
                return null;
            }

            // Pick Indonesian <info> block if multiple languages exist
            $selectedInfo = null;
            $infos = $xml->xpath('//*[local-name()="info"]') ?: [];
            foreach ($infos as $info) {
                $lang = strtolower(trim((string) ($info->language ?? '')));
                if ($lang === '' || str_starts_with($lang, 'id')) {
                    $selectedInfo = $info;
                    break;
                }
            }
            if ($selectedInfo === null && ! empty($infos)) {
                $selectedInfo = $infos[0];
            }
            if ($selectedInfo === null) {
                return null;
            }

            $areas = [];
            $areaNodes = $selectedInfo->xpath('.//*[local-name()="areaDesc"]') ?: [];
            foreach ($areaNodes as $areaNode) {
                $val = trim((string) $areaNode);
                if ($val !== '') {
                    $areas[] = $val;
                }
            }

            $effective = trim((string) ($selectedInfo->effective ?? ''));
            $expires = trim((string) ($selectedInfo->expires ?? ''));

            return [
                'event' => trim((string) ($selectedInfo->event ?? '')),
                'urgency' => trim((string) ($selectedInfo->urgency ?? '')),
                'severity' => trim((string) ($selectedInfo->severity ?? '')),
                'certainty' => trim((string) ($selectedInfo->certainty ?? '')),
                'headline' => trim((string) ($selectedInfo->headline ?? '')),
                'description' => trim((string) ($selectedInfo->description ?? '')),
                'instruction' => trim((string) ($selectedInfo->instruction ?? '')),
                'area_desc' => implode('; ', array_unique($areas)),
                'polygons' => $this->polygonVerifier->extractPolygons($selectedInfo),
                'effective_at' => $this->parseDateSafely($effective),
                'expires_at' => $this->parseDateSafely($expires),
            ];
        } catch (\Throwable $e) {
            Log::warning('Failed fetching BMKG CAP XML', ['url' => $capUrl, 'error' => $e->getMessage()]);

            return null;
        }
    }

    protected function parseDateSafely(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->setTimezone('Asia/Jakarta');
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function matchesWord(string $text, string $term): bool
    {
        $term = trim($term);
        if ($term === '' || $text === '') {
            return false;
        }

        return (bool) preg_match('/\b'.preg_quote($term, '/').'\b/iu', $text);
    }

    protected function matchScopeRegion(string $text, array $region, string $scope): ?string
    {
        $kec = $region['kecamatan'];
        $kab = $region['kabupaten'];

        if ($this->matchesWord($text, $kec)) {
            return "Kec. {$kec}, Kab. {$kab}";
        }

        if ($scope === 'kabupaten' && $this->matchesWord($text, $kab)) {
            return "Kab. {$kab}";
        }

        return null;
    }

    /**
     * Factual summary of active BMKG extreme weather alerts (replaces fake hardcoded radar text).
     */
    public function getActiveAlertSummary(): string
    {
        $region = $this->getTargetRegionContext();

        return Cache::remember('bmkg_active_alert_summary', 600, function () use ($region) {
            // Check recent non-expired DB logs first
            $activeLog = BmkgAlertLog::query()
                ->where('source_type', 'nowcast')
                ->where(function ($q) {
                    $q->whereNull('expires_at')->where('created_at', '>=', now()->subHours(3))
                        ->orWhere('expires_at', '>', now());
                })
                ->latest()
                ->first();

            if ($activeLog) {
                $exp = $activeLog->expires_at
                    ? $activeLog->expires_at->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                    : 'belum ditentukan';
                $sev = $activeLog->severity ?: 'Moderate';

                return "AKTIF [{$sev}]: {$activeLog->headline} — Wilayah: {$activeLog->area_matched} (Berlaku s/d {$exp}). Sumber: ".self::SOURCE_ATTRIBUTION;
            }

            $live = $this->checkBmkgAlerts('kecamatan', 'Moderate');
            if ($live['success'] && ! empty($live['alerts'])) {
                $first = $live['alerts'][0];
                $exp = ! empty($first['expires_at'])
                    ? Carbon::parse($first['expires_at'])->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB'
                    : 'belum ditentukan';

                return "AKTIF [{$first['severity']}]: {$first['title']} — Wilayah: {$first['area_matched']} (Berlaku s/d {$exp}). Sumber: ".self::SOURCE_ATTRIBUTION;
            }

            return "Tidak ada peringatan dini cuaca ekstrem BMKG yang aktif untuk wilayah Kec. {$region['kecamatan']} saat ini. (Sumber: ".self::SOURCE_ATTRIBUTION.')';
        });
    }

    /**
     * Backward-compatible alias delegating to factual BMKG alert summary.
     */
    public function getRadarAlert(): string
    {
        return $this->getActiveAlertSummary();
    }

    /**
     * Compute great-circle distance in kilometers using the Haversine formula.
     */
    public function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return round($earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a)), 1);
    }

    /**
     * Check latest BMKG TEWS earthquake (autogempa.json) filtered by Haversine distance & magnitude.
     */
    public function checkBmkgEarthquake(?float $minMag = null, ?int $maxDistanceKm = null): array
    {
        $settings = WahaN8nSetting::getSettings();
        $minMag = $minMag ?? (float) ($settings?->earthquake_min_magnitude ?? 5.0);
        $maxDistanceKm = $maxDistanceKm ?? (int) ($settings?->earthquake_max_distance_km ?? 300);

        $coords = $this->getTargetCoordinates();
        $targetLat = $coords['lat'];
        $targetLon = $coords['lon'];
        $region = $this->getTargetRegionContext();

        try {
            $resp = $this->bmkgClient(10)->get('https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json');
            if (! $resp->successful()) {
                return ['success' => false, 'message' => 'Gagal terhubung ke server BMKG TEWS (HTTP '.$resp->status().')'];
            }

            $gempa = $resp->json('Infogempa.gempa');
            if (! is_array($gempa) || empty($gempa['DateTime'])) {
                return ['success' => false, 'message' => 'Format data gempa BMKG TEWS tidak valid'];
            }

            $coords = (string) ($gempa['Coordinates'] ?? '');
            $distanceKm = null;
            if (str_contains($coords, ',')) {
                [$gLat, $gLon] = array_map('floatval', explode(',', $coords, 2));
                $distanceKm = $this->haversineKm($targetLat, $targetLon, $gLat, $gLon);
            }

            $magnitude = (float) ($gempa['Magnitude'] ?? 0);
            $dirasakan = (string) ($gempa['Dirasakan'] ?? '');
            $potensi = (string) ($gempa['Potensi'] ?? '');
            $occurredAt = $this->parseDateSafely((string) $gempa['DateTime']);
            $isRecent = $occurredAt ? $occurredAt->greaterThanOrEqualTo(now('Asia/Jakarta')->subHours(3)) : false;

            $feltNearby = false;
            foreach ([$region['kecamatan'], $region['kabupaten'], 'Lumajang', 'Situbondo', 'Pasuruan'] as $areaKw) {
                if ($this->matchesWord($dirasakan, $areaKw)) {
                    $feltNearby = true;
                    break;
                }
            }

            $tsunamiAlert = stripos($potensi, 'tsunami') !== false && stripos($potensi, 'tidak berpotensi') === false;
            $matchesMagDist = $distanceKm !== null && $magnitude >= $minMag && $distanceKm <= $maxDistanceKm;
            $matchesTsunami = $tsunamiAlert && ($distanceKm === null || $distanceKm <= 600);

            $shouldBroadcast = $isRecent && ($feltNearby || $matchesMagDist || $matchesTsunami);
            $shakemap = trim((string) ($gempa['Shakemap'] ?? ''));
            $guid = 'TEWS-'.($gempa['DateTime'] ?? md5($coords.$magnitude));
            $contentHash = hash('sha256', 'earthquake|'.$gempa['DateTime'].'|'.$magnitude.'|'.$coords);

            return [
                'success' => true,
                'should_broadcast' => $shouldBroadcast,
                'is_recent' => $isRecent,
                'felt_nearby' => $feltNearby,
                'tsunami_alert' => $tsunamiAlert,
                'region' => $region,
                'earthquake' => [
                    'id' => $guid,
                    'content_hash' => $contentHash,
                    'magnitude' => $magnitude,
                    'kedalaman' => (string) ($gempa['Kedalaman'] ?? '-'),
                    'wilayah' => (string) ($gempa['Wilayah'] ?? '-'),
                    'potensi' => $potensi,
                    'dirasakan' => $dirasakan !== '' ? $dirasakan : '-',
                    'coordinates' => $coords,
                    'lintang' => (string) ($gempa['Lintang'] ?? ''),
                    'bujur' => (string) ($gempa['Bujur'] ?? ''),
                    'distance_km' => $distanceKm,
                    'tanggal' => (string) ($gempa['Tanggal'] ?? ''),
                    'jam' => (string) ($gempa['Jam'] ?? ''),
                    'occurred_at' => $occurredAt?->toIso8601String(),
                    'shakemap_url' => $shakemap !== '' ? "https://data.bmkg.go.id/DataMKG/TEWS/{$shakemap}" : null,
                ],
                'source_attribution' => self::SOURCE_ATTRIBUTION,
            ];
        } catch (\Throwable $e) {
            Log::error('Error checking BMKG TEWS earthquake: '.$e->getMessage());

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Cached factual earthquake summary for SAPA BESUK AI.
     */
    public function getLatestEarthquakeSummary(): string
    {
        return Cache::remember('bmkg_latest_earthquake_summary', 600, function () {
            $res = $this->checkBmkgEarthquake();
            if (! ($res['success'] ?? false) || empty($res['earthquake'])) {
                return 'Data gempa bumi BMKG TEWS sementara tidak tersedia.';
            }
            $eq = $res['earthquake'];
            $dist = $eq['distance_km'] !== null ? " (~{$eq['distance_km']} km dari Kec. {$res['region']['kecamatan']})" : '';

            return "Gempa terkini BMKG: M {$eq['magnitude']}, Kedalaman {$eq['kedalaman']}, {$eq['tanggal']} {$eq['jam']}, {$eq['wilayah']}{$dist}. Potensi: {$eq['potensi']}. Dirasakan: {$eq['dirasakan']}. (Sumber: ".self::SOURCE_ATTRIBUTION.')';
        });
    }
}
