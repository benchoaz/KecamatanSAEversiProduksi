<?php

namespace App\Services\Geospatial;

use Illuminate\Support\Collection;

class MapDatasetService
{
    public const ALLOWED_METRICS = [
        'kepadatan',
        'penduduk',
        'luas_wilayah',
        'desil1',
        'rasio_desil1',
        'batas',
    ];

    private const RANKABLE_METRICS = [
        'penduduk',
        'luas_wilayah',
        'kepadatan',
        'desil1',
        'rasio_desil1',
        'stunting',
    ];

    public function __construct(
        private readonly GeoJsonLayerService $geoJsonLayerService,
    ) {}

    /**
     * Build a white-label public payload for the interactive choropleth map.
     *
     * @param  Collection<int, object>  $desas
     * @return array{
     *     config: array<string, mixed>,
     *     summary: array<string, int|float>,
     *     highlights: array<int, array<string, string>>,
     *     villages: array<int, array<string, mixed>>
     * }
     */
    public function buildPublicPayload(Collection $desas, string $defaultMetric = 'kepadatan'): array
    {
        $profile = appProfile();
        $metric = in_array($defaultMetric, self::ALLOWED_METRICS, true) ? $defaultMetric : 'kepadatan';

        $sorted = $desas
            ->sortBy(fn ($d) => mb_strtolower((string) ($d->nama_desa ?? '')))
            ->values();

        $villages = [];
        $totalPenduduk = 0;
        $totalKk = 0;
        $totalLaki = 0;
        $totalPerempuan = 0;
        $totalLuas = 0.0;
        $totalDesil1 = 0;
        $totalStunting = 0;

        foreach ($sorted as $desa) {
            $penduduk = (int) ($desa->jumlah_penduduk ?? 0);
            $kk = (int) ($desa->jumlah_kk ?? 0);
            $laki = (int) ($desa->jumlah_laki_laki ?? 0);
            $perempuan = (int) ($desa->jumlah_perempuan ?? 0);
            $luas = round(max(0.0, (float) ($desa->luas_wilayah ?? 0)), 2);
            $kepadatan = $luas > 0 ? (int) round($penduduk / $luas) : 0;

            $desilMeta = self::extractLatestDesil1($desa->stat_desil ?? null);
            $desil1 = $desilMeta['count'];
            $desilYear = $desilMeta['year'];
            $rasioDesil1 = $kk > 0 ? round(($desil1 / $kk) * 100, 1) : 0.0;

            $stunting = self::extractStuntingCount($desa->stat_kesehatan ?? null);

            $lat = is_numeric($desa->latitude ?? null) ? (float) $desa->latitude : null;
            $lng = is_numeric($desa->longitude ?? null) ? (float) $desa->longitude : null;

            $villages[] = [
                'id' => (int) ($desa->id ?? 0),
                'kode_desa' => (string) ($desa->kode_desa ?? ''),
                'nama_desa' => (string) ($desa->nama_desa ?? ''),
                'website' => self::sanitizeHttpUrl($desa->website ?? null),
                'latitude' => $lat,
                'longitude' => $lng,
                'penduduk' => $penduduk,
                'kk' => $kk,
                'laki' => $laki,
                'perempuan' => $perempuan,
                'luas_wilayah' => $luas,
                'kepadatan' => $kepadatan,
                'desil1' => $desil1,
                'desil_year' => $desilYear,
                'rasio_desil1' => $rasioDesil1,
                'stunting' => $stunting,
                'ranks' => [],
            ];

            $totalPenduduk += $penduduk;
            $totalKk += $kk;
            $totalLaki += $laki;
            $totalPerempuan += $perempuan;
            $totalLuas += $luas;
            $totalDesil1 += $desil1;
            $totalStunting += $stunting;
        }

        $totalLuas = round($totalLuas, 2);
        $this->attachRankings($villages);

        $highlights = $this->buildHighlights($villages);

        $regionName = (string) ($profile->region_name ?? 'Kecamatan');
        $fullRegionName = (string) ($profile->full_region_name ?? $regionName);

        return [
            'config' => [
                'region_name' => $regionName,
                'full_region_name' => $fullRegionName,
                'center' => [
                    is_numeric($profile->map_latitude ?? null) ? (float) $profile->map_latitude : -7.78,
                    is_numeric($profile->map_longitude ?? null) ? (float) $profile->map_longitude : 113.47,
                ],
                'default_metric' => $metric,
                'layer_urls' => $this->geoJsonLayerService->getPublicLayerUrls(),
            ],
            'summary' => [
                'total_villages' => count($villages),
                'total_penduduk' => $totalPenduduk,
                'total_kk' => $totalKk,
                'total_laki' => $totalLaki,
                'total_perempuan' => $totalPerempuan,
                'total_luas_km2' => $totalLuas,
                'avg_kepadatan' => $totalLuas > 0 ? (int) round($totalPenduduk / $totalLuas) : 0,
                'total_desil1' => $totalDesil1,
                'avg_rasio_desil1' => $totalKk > 0 ? round(($totalDesil1 / $totalKk) * 100, 1) : 0.0,
                'total_stunting' => $totalStunting,
            ],
            'highlights' => $highlights,
            'villages' => $villages,
        ];
    }

    /**
     * Extract latest-year Desil 1 count from stat_desil (JSON string or array).
     */
    public static function extractDesil1Count(mixed $statDesil): int
    {
        return self::extractLatestDesil1($statDesil)['count'];
    }

    /**
     * Extract latest-year Desil 1 count and year, avoiding double-counting across years.
     *
     * @return array{count: int, year: int|null}
     */
    public static function extractLatestDesil1(mixed $statDesil): array
    {
        $data = self::decodeStat($statDesil);
        if (empty($data)) {
            return ['count' => 0, 'year' => null];
        }

        $trend = is_array($data['yearlyTrend'] ?? null) ? $data['yearlyTrend'] : [];
        if (! empty($trend)) {
            $validTrend = array_values(array_filter($trend, 'is_array'));
            if (! empty($validTrend)) {
                usort($validTrend, fn (array $a, array $b): int => (int) ($b['tahun'] ?? 0) <=> (int) ($a['tahun'] ?? 0));
                $latest = $validTrend[0];
                $year = isset($latest['tahun']) && is_numeric($latest['tahun']) ? (int) $latest['tahun'] : null;

                return [
                    'count' => max(0, (int) ($latest['desil1'] ?? ($data['avgDesil1'] ?? 0))),
                    'year' => $year,
                ];
            }
        }

        $year = isset($data['latestTahun']) && is_numeric($data['latestTahun']) ? (int) $data['latestTahun'] : null;
        $count = (int) ($data['avgDesil1'] ?? ($data['totalDesil1'] ?? 0));

        return [
            'count' => max(0, $count),
            'year' => $year,
        ];
    }

    private static function extractStuntingCount(mixed $statKesehatan): int
    {
        $data = self::decodeStat($statKesehatan);

        return max(0, (int) ($data['totalStunting'] ?? 0));
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeStat(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private static function sanitizeHttpUrl(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $trimmed;
    }

    /**
     * @param  array<int, array<string, mixed>>  $villages
     */
    private function attachRankings(array &$villages): void
    {
        if (empty($villages)) {
            return;
        }

        foreach (self::RANKABLE_METRICS as $metric) {
            $indices = array_keys($villages);
            usort($indices, function (int $a, int $b) use ($villages, $metric): int {
                $valCompare = ($villages[$b][$metric] <=> $villages[$a][$metric]);
                if ($valCompare !== 0) {
                    return $valCompare;
                }

                return strcmp(
                    mb_strtolower((string) $villages[$a]['nama_desa']),
                    mb_strtolower((string) $villages[$b]['nama_desa'])
                );
            });

            foreach ($indices as $pos => $villageIdx) {
                $villages[$villageIdx]['ranks'][$metric] = $pos + 1;
            }
        }
    }

    /**
     * Compute dynamic quick-highlight chips without hardcoding any village names.
     *
     * @param  array<int, array<string, mixed>>  $villages
     * @return array<int, array<string, string>>
     */
    private function buildHighlights(array $villages): array
    {
        if (empty($villages)) {
            return [];
        }

        $specs = [
            [
                'key' => 'terpadat',
                'label' => 'Terpadat',
                'metric' => 'kepadatan',
                'format' => fn (array $v): string => number_format((int) $v['kepadatan'], 0, ',', '.').' jiwa/km²',
            ],
            [
                'key' => 'terluas',
                'label' => 'Terluas',
                'metric' => 'luas_wilayah',
                'format' => fn (array $v): string => number_format((float) $v['luas_wilayah'], 2, ',', '.').' km²',
            ],
            [
                'key' => 'penduduk',
                'label' => 'Penduduk #1',
                'metric' => 'penduduk',
                'format' => fn (array $v): string => number_format((int) $v['penduduk'], 0, ',', '.').' jiwa',
            ],
            [
                'key' => 'desil1',
                'label' => 'Rasio Desil 1 #1',
                'metric' => 'rasio_desil1',
                'format' => fn (array $v): string => number_format((float) $v['rasio_desil1'], 1, ',', '.').'%',
            ],
        ];

        $highlights = [];
        foreach ($specs as $spec) {
            $top = null;
            foreach ($villages as $village) {
                $value = (float) ($village[$spec['metric']] ?? 0);
                if ($value <= 0) {
                    continue;
                }
                if ($top === null || $value > (float) $top[$spec['metric']]) {
                    $top = $village;
                }
            }

            if ($top === null) {
                continue;
            }

            $highlights[] = [
                'key' => $spec['key'],
                'label' => $spec['label'],
                'kode_desa' => (string) $top['kode_desa'],
                'nama_desa' => (string) $top['nama_desa'],
                'metric' => $spec['metric'],
                'value_label' => ($spec['format'])($top),
            ];
        }

        return $highlights;
    }
}
