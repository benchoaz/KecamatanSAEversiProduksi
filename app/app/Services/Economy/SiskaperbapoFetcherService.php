<?php

namespace App\Services\Economy;

use App\Models\CommodityPrice;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SiskaperbapoFetcherService
{
    private const BROWSER_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    /**
     * 12 komoditas pokok utama warga beserta urutan tampil & label bersih.
     *
     * @var array<string, array{order: int, label: string, default_category: string}>
     */
    public const FEATURED_MAP = [
        'beras-premium' => ['order' => 1, 'label' => 'Beras Premium', 'default_category' => 'Beras'],
        'beras-medium' => ['order' => 2, 'label' => 'Beras Medium', 'default_category' => 'Beras'],
        'gula-kristal-putih' => ['order' => 3, 'label' => 'Gula Kristal Putih', 'default_category' => 'Gula'],
        'minyak-goreng-minyakita' => ['order' => 4, 'label' => 'Minyak Goreng MINYAKITA', 'default_category' => 'Minyak Goreng'],
        'minyak-goreng-kemasan-premium' => ['order' => 5, 'label' => 'Minyak Kemasan Premium', 'default_category' => 'Minyak Goreng'],
        'telur-ayam-ras' => ['order' => 6, 'label' => 'Telur Ayam Ras', 'default_category' => 'Telur Ayam'],
        'daging-ayam-ras' => ['order' => 7, 'label' => 'Daging Ayam Ras', 'default_category' => 'Daging'],
        'daging-sapi-paha-belakang' => ['order' => 8, 'label' => 'Daging Sapi', 'default_category' => 'Daging'],
        'cabe-rawit-merah' => ['order' => 9, 'label' => 'Cabai Rawit Merah', 'default_category' => 'Cabai & Bawang'],
        'cabe-merah-besar' => ['order' => 10, 'label' => 'Cabai Merah Besar', 'default_category' => 'Cabai & Bawang'],
        'bawang-merah' => ['order' => 11, 'label' => 'Bawang Merah', 'default_category' => 'Cabai & Bawang'],
        'bawang-putih-sinco-honan' => ['order' => 12, 'label' => 'Bawang Putih', 'default_category' => 'Cabai & Bawang'],
    ];

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.siskaperbapo.base_url', 'https://siskaperbapo.jatimprov.go.id'), '/');
    }

    protected function timeout(): int
    {
        return max(5, (int) config('services.siskaperbapo.timeout', 12));
    }

    /**
     * Ambil daftar pasar pantauan resmi untuk suatu kabupaten/kota di Jawa Timur.
     *
     * @return array<int, array{id: string, name: string, area_code: string, area_name: string}>
     */
    public function fetchMarkets(string $kabkota): array
    {
        $url = $this->baseUrl().'/harga/pasar.json/'.urlencode($kabkota);
        $response = Http::timeout($this->timeout())
            ->connectTimeout(4)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->withHeaders(['User-Agent' => self::BROWSER_USER_AGENT])
            ->get($url);

        if (! $response->successful()) {
            return [];
        }

        $items = $response->json();
        if (! is_array($items)) {
            return [];
        }

        $markets = [];
        foreach ($items as $row) {
            if (! is_array($row) || empty($row['psr_id'])) {
                continue;
            }
            if ((int) ($row['psr_status'] ?? 1) !== 1) {
                continue;
            }

            $markets[] = [
                'id' => (string) $row['psr_id'],
                'name' => trim((string) ($row['psr_nama'] ?? '')),
                'area_code' => trim((string) ($row['kab_keycode'] ?? $kabkota)),
                'area_name' => trim((string) ($row['kab_nama'] ?? '')),
            ];
        }

        return $markets;
    }

    /**
     * Buka sesi & ambil CSRF token dari /harga/tabel agar dapat dipakai berulang untuk beberapa pasar.
     *
     * @return array{jar: CookieJar, csrf_token: string}
     */
    public function openSession(): array
    {
        $jar = new CookieJar;
        $tablePageUrl = $this->baseUrl().'/harga/tabel';

        $response = Http::timeout($this->timeout())
            ->connectTimeout(4)
            ->withOptions([
                'force_ip_resolve' => 'v4',
                'cookies' => $jar,
            ])
            ->withHeaders(['User-Agent' => self::BROWSER_USER_AGENT])
            ->get($tablePageUrl);

        if (! $response->successful()) {
            throw new \RuntimeException('Gagal membuka halaman SISKAPERBAPO (HTTP '.$response->status().').');
        }

        if (! preg_match('/name=["\']csrf_token["\']\s+value=["\']([^"\']+)["\']/i', $response->body(), $m)) {
            throw new \RuntimeException('Token CSRF SISKAPERBAPO tidak ditemukan.');
        }

        return [
            'jar' => $jar,
            'csrf_token' => $m[1],
        ];
    }

    /**
     * Tarik dan parse tabel harga konsumen untuk area, pasar, dan tanggal tertentu.
     *
     * @param  array{jar: CookieJar, csrf_token: string}|null  $session
     * @return array{header_title: string, markets_caption: string, non_zero_count: int, items: array<int, array<string, mixed>>}
     */
    public function fetchPriceTable(string $kabkota, string $marketCode, string $date, ?array $session = null): array
    {
        $session = $session ?? $this->openSession();
        $endpoint = $this->baseUrl().'/harga/tabel.nodesign';
        $pasarParam = ($marketCode === 'all' || $marketCode === '') ? '' : $marketCode;

        $response = Http::timeout($this->timeout())
            ->connectTimeout(4)
            ->withOptions([
                'force_ip_resolve' => 'v4',
                'cookies' => $session['jar'],
            ])
            ->withHeaders([
                'User-Agent' => self::BROWSER_USER_AGENT,
                'X-Requested-With' => 'XMLHttpRequest',
                'Referer' => $this->baseUrl().'/harga/tabel',
            ])
            ->asForm()
            ->post($endpoint, [
                'csrf_token' => $session['csrf_token'],
                'tanggal' => $date,
                'kabkota' => $kabkota,
                'pasar' => $pasarParam,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException("Gagal mengambil tabel harga SISKAPERBAPO ({$kabkota}/{$marketCode} {$date}): HTTP ".$response->status());
        }

        return $this->parseTableHtml($response->body());
    }

    /**
     * Parse fragmen HTML tabel SISKAPERBAPO menjadi array komoditas bersih.
     *
     * @return array{header_title: string, markets_caption: string, non_zero_count: int, items: array<int, array<string, mixed>>}
     */
    public function parseTableHtml(string $html): array
    {
        if (str_contains($html, 'CSRF token validation failed') || str_contains($html, 'Security Error')) {
            throw new \RuntimeException('Validasi CSRF SISKAPERBAPO ditolak.');
        }

        $headerTitle = '';
        if (preg_match('/<h3[^>]*class=["\'][^"\']*page-header[^"\']*["\'][^>]*>(.*?)<\/h3>/is', $html, $hm)) {
            $headerTitle = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($hm[1]))) ?? '');
        }

        $marketsCaption = '';
        if (preg_match('/<div[^>]*class=["\'][^"\']*pasar[^"\']*["\'][^>]*>(.*?)<\/div>/is', $html, $pm)) {
            $marketsCaption = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($pm[1]))) ?? '');
        }

        preg_match_all('/<tr\b([^>]*)>(.*?)<\/tr>/is', $html, $rowMatches, PREG_SET_ORDER);

        $currentCategory = 'Bahan Pokok';
        $items = [];
        $nonZeroCount = 0;
        $dynamicOrder = 100;

        foreach ($rowMatches as $row) {
            $trAttrs = $row[1];
            $trInner = $row[2];

            if (! preg_match_all('/<td\b([^>]*)>(.*?)<\/td>/is', $trInner, $tdMatches, PREG_SET_ORDER)) {
                continue;
            }

            if (count($tdMatches) < 5) {
                continue;
            }

            $rawName = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($tdMatches[1][2]))) ?? '');
            $rawUnit = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($tdMatches[2][2]))) ?? '');
            $priceYesterday = $this->parseRupiah($tdMatches[3][2]);
            $priceToday = $this->parseRupiah($tdMatches[4][2]);

            $isCategoryRow = str_contains($trAttrs, 'price-category')
                || ($rawUnit === '' && $priceYesterday === 0 && $priceToday === 0 && ! str_starts_with($rawName, '-'));

            if ($isCategoryRow) {
                if ($rawName !== '') {
                    $currentCategory = $this->normalizeCategory($rawName);
                }

                continue;
            }

            $cleanName = trim(ltrim($rawName, "- \t\n\r\0\x0B"));
            if ($cleanName === '') {
                continue;
            }

            // Disambiguasi sub-item generik (mis. Garam "Bata" / "Halus")
            if (in_array(mb_strtolower($cleanName), ['bata', 'halus'], true) && stripos($currentCategory, 'garam') !== false) {
                $cleanName = 'Garam Beryodium '.$cleanName;
            }

            $slug = Str::slug($cleanName);
            if ($slug === '') {
                continue;
            }

            $featuredMeta = self::FEATURED_MAP[$slug] ?? null;
            $isFeatured = $featuredMeta !== null;
            $displayName = $featuredMeta['label'] ?? $this->normalizeDisplayName($cleanName);
            $category = $featuredMeta['default_category'] ?? $currentCategory;
            $sortOrder = $featuredMeta['order'] ?? (++$dynamicOrder);
            $unit = $this->normalizeUnit($rawUnit);

            [$changeAmount, $changePercent, $trend] = $this->computeDelta($priceYesterday, $priceToday);

            if ($priceToday > 0) {
                $nonZeroCount++;
            }

            $items[] = [
                'commodity_slug' => $slug,
                'commodity_name' => $displayName,
                'category' => $category,
                'unit' => $unit,
                'is_featured' => $isFeatured,
                'sort_order' => $sortOrder,
                'price_yesterday' => $priceYesterday,
                'price_today' => $priceToday,
                'change_amount' => $changeAmount,
                'change_percent' => $changePercent,
                'trend' => $trend,
            ];
        }

        return [
            'header_title' => $headerTitle,
            'markets_caption' => $marketsCaption,
            'non_zero_count' => $nonZeroCount,
            'items' => $items,
        ];
    }

    /**
     * Hitung perubahan nominal, persentase, dan arah tren secara aman.
     *
     * @return array{0: int, 1: float, 2: string}
     */
    public function computeDelta(int $yesterday, int $today): array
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

    protected function parseRupiah(string $rawCellHtml): int
    {
        $plain = strip_tags(html_entity_decode($rawCellHtml));
        $digits = preg_replace('/[^0-9]/', '', $plain) ?? '';

        return $digits !== '' ? (int) $digits : 0;
    }

    protected function normalizeCategory(string $raw): string
    {
        $lower = mb_strtolower(trim($raw));
        if (in_array($lower, ['cabe', 'cabai', 'bawang'], true)) {
            return 'Cabai & Bawang';
        }
        if (in_array($lower, ['kental manis', 'susu bubuk', 'susu'], true)) {
            return 'Susu';
        }

        return Str::title($lower);
    }

    protected function normalizeDisplayName(string $name): string
    {
        if (stripos($name, 'GAS ELPIGI') !== false || stripos($name, 'GAS ELPIJI') !== false) {
            return 'Gas Elpiji 3 Kg';
        }

        // Rapikan huruf kapital penuh seperti "KOL/KUBIS" -> "Kol / Kubis"
        if ($name === mb_strtoupper($name) && mb_strlen($name) > 3) {
            return Str::title(mb_strtolower($name));
        }

        return $name;
    }

    protected function normalizeUnit(string $unit): string
    {
        $u = trim($unit);
        if ($u === '') {
            return 'satuan';
        }
        $lower = mb_strtolower($u);
        if ($lower === '1 liter' || $lower === 'liter') {
            return 'liter';
        }
        if ($lower === 'kg') {
            return 'kg';
        }

        return $u;
    }
}
