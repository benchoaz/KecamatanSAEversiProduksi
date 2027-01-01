<?php

namespace App\Services\Economy;

use App\Models\CommodityPrice;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class BapanasFetcherService
{
    public const SOURCE_URL = 'https://panelharga.badanpangan.go.id';

    /**
     * Pemetaan ID komoditas Bapanas ke slug kanonis aplikasi (selaras dengan 12 bahan pokok utama).
     *
     * @var array<int, array{slug: string, label: string, category: string, order: int, featured: bool}>
     */
    public const COMMODITY_MAP = [
        27 => ['slug' => 'beras-premium', 'label' => 'Beras Premium', 'category' => 'Beras', 'order' => 1, 'featured' => true],
        28 => ['slug' => 'beras-medium', 'label' => 'Beras Medium', 'category' => 'Beras', 'order' => 2, 'featured' => true],
        37 => ['slug' => 'gula-kristal-putih', 'label' => 'Gula Konsumsi', 'category' => 'Gula', 'order' => 3, 'featured' => true],
        127 => ['slug' => 'minyak-goreng-minyakita', 'label' => 'Minyak Goreng MINYAKITA', 'category' => 'Minyak Goreng', 'order' => 4, 'featured' => true],
        38 => ['slug' => 'minyak-goreng-kemasan-premium', 'label' => 'Minyak Goreng Kemasan', 'category' => 'Minyak Goreng', 'order' => 5, 'featured' => true],
        36 => ['slug' => 'telur-ayam-ras', 'label' => 'Telur Ayam Ras', 'category' => 'Telur Ayam', 'order' => 6, 'featured' => true],
        35 => ['slug' => 'daging-ayam-ras', 'label' => 'Daging Ayam Ras', 'category' => 'Daging', 'order' => 7, 'featured' => true],
        34 => ['slug' => 'daging-sapi-paha-belakang', 'label' => 'Daging Sapi Murni', 'category' => 'Daging', 'order' => 8, 'featured' => true],
        33 => ['slug' => 'cabe-rawit-merah', 'label' => 'Cabai Rawit Merah', 'category' => 'Cabai & Bawang', 'order' => 9, 'featured' => true],
        126 => ['slug' => 'cabe-merah-besar', 'label' => 'Cabai Merah Besar', 'category' => 'Cabai & Bawang', 'order' => 10, 'featured' => true],
        30 => ['slug' => 'bawang-merah', 'label' => 'Bawang Merah', 'category' => 'Cabai & Bawang', 'order' => 11, 'featured' => true],
        31 => ['slug' => 'bawang-putih-sinco-honan', 'label' => 'Bawang Putih Bonggol', 'category' => 'Cabai & Bawang', 'order' => 12, 'featured' => true],
        32 => ['slug' => 'cabe-merah-keriting', 'label' => 'Cabai Merah Keriting', 'category' => 'Cabai & Bawang', 'order' => 101, 'featured' => false],
        101 => ['slug' => 'minyak-goreng-curah', 'label' => 'Minyak Goreng Curah', 'category' => 'Minyak Goreng', 'order' => 102, 'featured' => false],
        109 => ['slug' => 'beras-sphp', 'label' => 'Beras SPHP', 'category' => 'Beras', 'order' => 103, 'featured' => false],
        165 => ['slug' => 'beras-medium-non-sphp', 'label' => 'Beras Medium Non SPHP', 'category' => 'Beras', 'order' => 104, 'featured' => false],
        166 => ['slug' => 'beras-khusus-lokal', 'label' => 'Beras Khusus (Lokal)', 'category' => 'Beras', 'order' => 105, 'featured' => false],
        29 => ['slug' => 'kedelai-biji-kering-impor', 'label' => 'Kedelai Biji Kering (Impor)', 'category' => 'Kacang Kedelai', 'order' => 106, 'featured' => false],
        40 => ['slug' => 'tepung-terigu-curah', 'label' => 'Tepung Terigu (Curah)', 'category' => 'Tepung Terigu', 'order' => 107, 'featured' => false],
        108 => ['slug' => 'tepung-terigu-kemasan', 'label' => 'Tepung Terigu Kemasan', 'category' => 'Tepung Terigu', 'order' => 108, 'featured' => false],
        104 => ['slug' => 'ikan-kembung', 'label' => 'Ikan Kembung', 'category' => 'Ikan Segar', 'order' => 109, 'featured' => false],
        105 => ['slug' => 'ikan-tongkol', 'label' => 'Ikan Tongkol', 'category' => 'Ikan Segar', 'order' => 110, 'featured' => false],
        106 => ['slug' => 'ikan-bandeng', 'label' => 'Ikan Bandeng', 'category' => 'Ikan Segar', 'order' => 111, 'featured' => false],
        107 => ['slug' => 'garam-konsumsi', 'label' => 'Garam Konsumsi', 'category' => 'Garam Beryodium', 'order' => 112, 'featured' => false],
    ];

    /**
     * @var array<string, int>
     */
    private const ID_MONTHS = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
        'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
        'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
    ];

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.bapanas.base_url', 'https://api-panelhargav2.badanpangan.go.id'), '/');
    }

    protected function timeout(): int
    {
        return max(5, (int) config('services.bapanas.timeout', 15));
    }

    /**
     * Ambil harga konsumen harian resmi dari Panel Harga Badan Pangan Nasional (Bapanas).
     *
     * @return array{region_label: string, effective_date: string, non_zero_count: int, items: array<int, array<string, mixed>>}
     */
    public function fetchPrices(int $provinceId, ?int $cityId = null, int $levelHargaId = 3): array
    {
        $query = [
            'province_id' => $provinceId,
            'city_id' => $cityId ?: '',
            'level_harga_id' => $levelHargaId,
        ];

        $response = Http::timeout($this->timeout())
            ->connectTimeout(6)
            ->retry(2, 1500, null, false)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->withHeaders(['Accept' => 'application/json'])
            ->get($this->baseUrl().'/api/front/harga-pangan-informasi', $query);

        if (! $response->successful()) {
            throw new \RuntimeException('Gagal menghubungi Panel Harga Bapanas (HTTP '.$response->status().').');
        }

        $json = $response->json();
        if (! is_array($json) || ($json['status'] ?? '') !== 'success' || ! is_array($json['data'] ?? null)) {
            throw new \RuntimeException('Respons API Panel Harga Bapanas tidak valid.');
        }

        return $this->parseResponsePayload($json);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{region_label: string, effective_date: string, non_zero_count: int, used_yesterday_fallback: bool, items: array<int, array<string, mixed>>}
     */
    public function parseResponsePayload(array $payload): array
    {
        $meta = $payload['request_data'][0] ?? [];
        $regionLabel = trim((string) ($meta['nasional'] ?? 'Kabupaten/Kota'));
        $effectiveDate = $this->parseIndonesianDate((string) ($meta['today'] ?? ''))
            ?? Carbon::now('Asia/Jakarta')->toDateString();

        $items = [];
        $nonZeroCount = 0;
        $dynamicOrder = 200;

        foreach (($payload['data'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $today = (int) round((float) ($row['today'] ?? 0));
            $yesterday = (int) round((float) ($row['yesterday'] ?? 0));
            if ($today <= 0) {
                continue;
            }

            $id = (int) ($row['id'] ?? 0);
            $rawName = trim((string) ($row['name'] ?? ''));
            if ($rawName === '') {
                continue;
            }

            $mapped = self::COMMODITY_MAP[$id] ?? null;
            $slug = $mapped['slug'] ?? Str::slug($rawName);
            $displayName = $mapped['label'] ?? $rawName;
            $category = $mapped['category'] ?? 'Bahan Pokok';
            $sortOrder = $mapped['order'] ?? (++$dynamicOrder);
            $isFeatured = $mapped['featured'] ?? false;
            $unit = $this->normalizeUnit((string) ($row['satuan'] ?? 'kg'));

            [$diff, $pct, $trend] = $this->computeDelta($yesterday, $today);

            $nonZeroCount++;
            $items[] = [
                'commodity_slug' => $slug,
                'commodity_name' => $displayName,
                'category' => $category,
                'unit' => $unit,
                'is_featured' => $isFeatured,
                'sort_order' => $sortOrder,
                'price_yesterday' => $yesterday,
                'price_today' => $today,
                'change_amount' => $diff,
                'change_percent' => $pct,
                'trend' => $trend,
            ];
        }

        // Holiday / early-morning fallback: when today's survey is empty (all 0), reuse yesterday's prices.
        $usedYesterdayFallback = false;
        if ($nonZeroCount < 5) {
            $fallbackItems = [];
            $fallbackDate = null;
            $fallbackOrder = 200;

            foreach (($payload['data'] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $yesterday = (int) round((float) ($row['yesterday'] ?? 0));
                if ($yesterday <= 0) {
                    continue;
                }

                $id = (int) ($row['id'] ?? 0);
                $rawName = trim((string) ($row['name'] ?? ''));
                if ($rawName === '') {
                    continue;
                }

                if ($fallbackDate === null && ! empty($row['yesterday_date'])) {
                    $fallbackDate = $this->parseIndonesianDate((string) $row['yesterday_date']);
                }

                $mapped = self::COMMODITY_MAP[$id] ?? null;
                $slug = $mapped['slug'] ?? Str::slug($rawName);
                $displayName = $mapped['label'] ?? $rawName;
                $category = $mapped['category'] ?? 'Bahan Pokok';
                $sortOrder = $mapped['order'] ?? (++$fallbackOrder);
                $isFeatured = $mapped['featured'] ?? false;
                $unit = $this->normalizeUnit((string) ($row['satuan'] ?? 'kg'));

                $fallbackItems[] = [
                    'commodity_slug' => $slug,
                    'commodity_name' => $displayName,
                    'category' => $category,
                    'unit' => $unit,
                    'is_featured' => $isFeatured,
                    'sort_order' => $sortOrder,
                    'price_yesterday' => $yesterday,
                    'price_today' => $yesterday,
                    'change_amount' => 0,
                    'change_percent' => 0.0,
                    'trend' => CommodityPrice::TREND_FLAT,
                ];
            }

            if (count($fallbackItems) >= 5) {
                $items = $fallbackItems;
                $nonZeroCount = count($fallbackItems);
                $effectiveDate = $fallbackDate ?? Carbon::now('Asia/Jakarta')->subDay()->toDateString();
                $usedYesterdayFallback = true;
            }
        }

        return [
            'region_label' => $regionLabel,
            'effective_date' => $effectiveDate,
            'non_zero_count' => $nonZeroCount,
            'used_yesterday_fallback' => $usedYesterdayFallback,
            'items' => $items,
        ];
    }

    /**
     * @return array{0: int, 1: float, 2: string}
     */
    protected function computeDelta(int $yesterday, int $today): array
    {
        if ($today <= 0 || $yesterday <= 0) {
            return [0, 0.0, CommodityPrice::TREND_FLAT];
        }

        $diff = $today - $yesterday;
        if ($diff === 0) {
            return [0, 0.0, CommodityPrice::TREND_FLAT];
        }

        $pct = round(($diff / $yesterday) * 100, 2);
        $trend = $diff > 0 ? CommodityPrice::TREND_UP : CommodityPrice::TREND_DOWN;

        return [$diff, $pct, $trend];
    }

    protected function normalizeUnit(string $raw): string
    {
        $lower = mb_strtolower($raw);
        if (str_contains($lower, 'liter') || str_contains($lower, 'ltr')) {
            return 'liter';
        }
        if (str_contains($lower, 'kg')) {
            return 'kg';
        }

        return trim(str_replace(['Rp./', 'Rp/', 'rp./', 'rp/'], '', $raw)) ?: 'kg';
    }

    public function parseIndonesianDate(string $dateText): ?string
    {
        $clean = mb_strtolower(trim($dateText));
        if ($clean === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})\s+([a-z]+)\s+(\d{4})$/u', $clean, $m)) {
            $month = self::ID_MONTHS[$m[2]] ?? null;
            if ($month !== null) {
                return Carbon::createFromDate((int) $m[3], $month, (int) $m[1], 'Asia/Jakarta')->toDateString();
            }
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return $clean;
        }

        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $clean, $m)) {
            if (checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1], 'Asia/Jakarta')->toDateString();
            }
        }

        return null;
    }
}
