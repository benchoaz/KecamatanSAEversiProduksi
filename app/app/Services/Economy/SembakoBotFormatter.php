<?php

namespace App\Services\Economy;

use App\Models\CommodityPrice;

class SembakoBotFormatter
{
    /**
     * Balasan cepat deterministik untuk Bot WhatsApp & Fallback Web Chat (100% format asli WhatsApp).
     *
     * @param  array<string, mixed>  $monitor
     */
    public function formatDeterministicReply(array $monitor, ?string $rawMessage = null): ?string
    {
        if (! ($monitor['has_data'] ?? false)) {
            return null;
        }

        $defaultKey = $monitor['default_tab'];
        $primaryTab = $monitor['tabs'][$defaultKey];
        $areaTab = $monitor['tabs']['area'] ?? null;
        $publicUrl = rtrim((string) (appProfile()->public_url ?: config('app.url')), '/');

        $matchedItems = $this->findSpecificCommodities((string) $rawMessage, $primaryTab['all_items']);
        $isTargetedSearch = ! empty($matchedItems);
        $rowsToRender = $isTargetedSearch ? array_slice($matchedItems, 0, 10) : $primaryTab['featured'];

        $headerMarket = strtoupper($primaryTab['label']);
        $lines = [
            "*HARGA BAHAN POKOK — {$headerMarket}*",
            'Data Resmi: '.$monitor['effective_date_label'],
            '',
        ];

        $areaMap = [];
        if ($areaTab && $defaultKey !== 'area') {
            foreach ($areaTab['all_items'] as $aItem) {
                $areaMap[$aItem['slug']] = $aItem['price_today'];
            }
        }

        foreach ($rowsToRender as $item) {
            $priceFmt = 'Rp '.number_format((int) $item['price_today'], 0, ',', '.');
            $deltaText = $this->formatPlainTrend($item);
            $extraKab = '';
            if (! empty($item['is_area_fallback'])) {
                $extraKab = ' (Rata-rata Kab.)';
            } elseif (isset($areaMap[$item['slug']]) && $areaMap[$item['slug']] > 0 && $areaMap[$item['slug']] !== $item['price_today'] && $isTargetedSearch) {
                $extraKab = ' | Rata-rata Kab: Rp '.number_format((int) $areaMap[$item['slug']], 0, ',', '.');
            }

            $lines[] = "• *{$item['name']}*: {$priceFmt}/{$item['unit']} ({$deltaText}){$extraKab}";
        }

        $totalCount = (int) ($primaryTab['total_count'] ?? count($primaryTab['all_items']));
        $lines[] = '';
        $lines[] = "Tabel lengkap {$totalCount} komoditas harian:";
        $lines[] = "{$publicUrl}/#harga-pangan";
        $lines[] = '';
        $lines[] = 'Sumber: '.$monitor['source_label'].'.';

        return implode("\n", $lines);
    }

    /**
     * Blok konteks terstruktur untuk AI Asisten (WhatsApp & Web Chat) — cepat, akurat, & hemat token.
     *
     * @param  array<string, mixed>  $monitor
     */
    public function formatAiKnowledgeBlock(array $monitor, string $userMessage = ''): string
    {
        if (! ($monitor['has_data'] ?? false)) {
            return "\nREFERENSI HARGA PANGAN / SEMBAKO:\n"
                ."- Pantauan harian tersedia di SISKAPERBAPO Pemprov Jatim: https://siskaperbapo.jatimprov.go.id\n";
        }

        $defaultKey = $monitor['default_tab'];
        $primaryTab = $monitor['tabs'][$defaultKey];
        $areaTab = $monitor['tabs']['area'] ?? null;
        $publicUrl = rtrim((string) (appProfile()->public_url ?: config('app.url')), '/');

        $areaMap = [];
        if ($areaTab) {
            foreach ($areaTab['all_items'] as $aItem) {
                $areaMap[$aItem['slug']] = $aItem['price_today'];
            }
        }

        $out = "\nDATA RESMI HARGA BAHAN POKOK HARIAN ({$monitor['area_name']}):\n";
        $out .= "- Tanggal Data Efektif: {$monitor['effective_date_label']} ({$monitor['freshness_label']})\n";
        $out .= "- Pasar Acuan Terdekat: {$primaryTab['label']}\n";
        $out .= "- Sumber Resmi: {$monitor['source_label']} ({$monitor['source_url']})\n";
        $out .= "- Halaman Tabel Lengkap Portal: {$publicUrl}/#harga-pangan\n";
        $out .= "DAFTAR 12 KOMODITAS UTAMA:\n";

        foreach ($primaryTab['featured'] as $item) {
            $pStr = 'Rp '.number_format((int) $item['price_today'], 0, ',', '.').'/'.$item['unit'];
            $trendStr = $this->formatPlainTrend($item);
            $kabPrice = $areaMap[$item['slug']] ?? 0;
            $kabNote = ($kabPrice > 0 && $defaultKey !== 'area')
                ? ' | Rata-rata Kab: Rp '.number_format((int) $kabPrice, 0, ',', '.')
                : '';
            $fallbackNote = ! empty($item['is_area_fallback']) ? ' [menggunakan angka Rata-rata Kab.]' : '';
            $out .= "- {$item['name']}: {$pStr} ({$trendStr}){$kabNote}{$fallbackNote}\n";
        }

        if (trim($userMessage) !== '') {
            $extraMatches = $this->findSpecificCommodities($userMessage, $primaryTab['all_items'], excludeFeatured: true);
            if (! empty($extraMatches)) {
                $out .= "KOMODITAS TAMBAHAN YANG COCOK DENGAN PERTANYAAN WARGA:\n";
                foreach (array_slice($extraMatches, 0, 12) as $item) {
                    $pStr = 'Rp '.number_format((int) $item['price_today'], 0, ',', '.').'/'.$item['unit'];
                    $trendStr = $this->formatPlainTrend($item);
                    $out .= "- [{$item['category']}] {$item['name']}: {$pStr} ({$trendStr})\n";
                }
            }
        }

        $out .= "ATURAN JAWABAN HARGA SEMBAKO: Gunakan angka resmi di atas (utamakan {$primaryTab['label']}, boleh sebutkan pembanding yang tersedia), sebutkan tanggal update ({$monitor['effective_date_label']}), sumber ({$monitor['source_label']}), dan tautan {$publicUrl}/#harga-pangan.\n";

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $allItems
     * @return array<int, array<string, mixed>>
     */
    public function findSpecificCommodities(string $query, array $allItems, bool $excludeFeatured = false): array
    {
        $q = mb_strtolower(trim($query));
        if ($q === '') {
            return [];
        }

        $synonyms = [
            '/\bcabe\b|\bcabai\b|\blombok\b/u' => 'cabai cabe',
            '/\blpg\b|\bgas\b|\belpiji\b/u' => 'elpiji',
            '/\bgula\s+pasir\b/u' => 'gula kristal',
            '/\bminyak\s+kita\b/u' => 'minyakita',
        ];
        foreach ($synonyms as $pattern => $replacement) {
            $q = (string) preg_replace($pattern, $replacement, $q);
        }

        $stopwords = [
            'berapa', 'harga', 'sembako', 'bahan', 'pokok', 'pangan', 'pasar', 'hari', 'ini', 'sekarang',
            'terbaru', 'update', 'info', 'informasi', 'daftar', 'cek', 'tolong', 'tanya', 'di', 'kabupaten',
            'probolinggo', 'kecamatan', 'besuk', 'kraksaan', 'semampir', 'dringu', 'per', 'kilo', 'kg', 'liter',
            'pak', 'bu', 'min', 'kak', 'ya', 'dong', 'dan', 'atau', 'yang',
        ];

        $tokens = array_values(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', $q) ?: [],
            fn (string $w) => mb_strlen($w) >= 3 && ! in_array($w, $stopwords, true)
        )));

        if (empty($tokens)) {
            return [];
        }

        $matches = [];
        foreach ($allItems as $item) {
            if ($excludeFeatured && ! empty($item['is_featured'])) {
                continue;
            }
            $haystack = mb_strtolower($item['name'].' '.$item['category'].' '.str_replace('-', ' ', $item['slug']));
            foreach ($tokens as $tok) {
                if (str_contains($haystack, $tok)) {
                    $matches[] = $item;
                    break;
                }
            }
        }

        return $matches;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function formatPlainTrend(array $item): string
    {
        $diff = (int) ($item['change_amount'] ?? 0);
        if (($item['trend'] ?? 'flat') === CommodityPrice::TREND_UP && $diff > 0) {
            return 'Naik Rp '.number_format($diff, 0, ',', '.');
        }
        if (($item['trend'] ?? 'flat') === CommodityPrice::TREND_DOWN && $diff < 0) {
            return 'Turun Rp '.number_format(abs($diff), 0, ',', '.');
        }

        return 'Tetap';
    }
}
