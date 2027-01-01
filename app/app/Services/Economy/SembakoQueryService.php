<?php

namespace App\Services\Economy;

use App\Models\CommodityPrice;
use App\Services\ModuleSettingsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SembakoQueryService
{
    public const CACHE_KEY_HOMEPAGE = 'sembako_homepage_monitor_v1';

    public const CACHE_KEY_AI_BLOCK = 'sembako_ai_core_block_v1';

    public const SOURCE_URL = 'https://siskaperbapo.jatimprov.go.id/harga/tabel';

    public function __construct(
        private ModuleSettingsService $moduleSettings,
        private SembakoBotFormatter $botFormatter
    ) {}

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY_HOMEPAGE);
        Cache::forget(self::CACHE_KEY_AI_BLOCK);
        Cache::forget('whatsapp_ai_knowledge_blocks_v2');
    }

    /**
     * Data siap render untuk Papan Harga Bahan Pokok di Beranda Utama (< 5 ms via Redis).
     *
     * @return array<string, mixed>
     */
    public function getHomepageMonitorData(): array
    {
        return Cache::remember(self::CACHE_KEY_HOMEPAGE, 1800, function () {
            if (! $this->isReady()) {
                return ['enabled' => false, 'has_data' => false];
            }

            $cfg = app(SembakoSyncService::class)->getConfig();
            if (! $cfg['is_homepage_enabled']) {
                return ['enabled' => false, 'has_data' => false];
            }

            $areaCode = $cfg['kabkota'];
            $latestExternalDate = CommodityPrice::query()
                ->where('area_code', $areaCode)
                ->whereIn('source', [CommodityPrice::SOURCE_SISKAPERBAPO, CommodityPrice::SOURCE_BAPANAS])
                ->max('effective_date');

            $latestLocalDate = CommodityPrice::query()
                ->where('area_code', $areaCode)
                ->where('market_code', 'local')
                ->where('effective_date', '>=', Carbon::now('Asia/Jakarta')->subDays(7)->toDateString())
                ->max('effective_date');

            if (! $latestExternalDate && ! $latestLocalDate) {
                return ['enabled' => true, 'has_data' => false];
            }

            $effDateStr = (string) ($latestExternalDate ?: $latestLocalDate);
            $effCarbon = Carbon::parse($effDateStr, 'Asia/Jakarta');
            $ageDays = (int) abs(Carbon::now('Asia/Jakarta')->startOfDay()->diffInDays($effCarbon->copy()->startOfDay(), true));

            $areaRows = $latestExternalDate
                ? CommodityPrice::query()
                    ->where('area_code', $areaCode)
                    ->where('market_code', 'all')
                    ->where('effective_date', $latestExternalDate)
                    ->orderBy('sort_order')
                    ->get()
                : collect();

            $activeSource = (string) ($areaRows->first()?->source ?: $this->moduleSettings->get('sembako', 'active_source', CommodityPrice::SOURCE_BAPANAS));
            $areaBySlug = $areaRows->keyBy('commodity_slug');

            $recommendedCode = trim((string) $this->moduleSettings->get('sembako', 'recommended_market_code', $cfg['primary_market_code'])) ?: $cfg['primary_market_code'];
            $recommendedName = trim((string) $this->moduleSettings->get('sembako', 'recommended_market_name', $cfg['primary_market_name'])) ?: $cfg['primary_market_name'];

            $tabs = [];

            if ($latestLocalDate) {
                $localRows = CommodityPrice::query()
                    ->where('area_code', $areaCode)
                    ->where('market_code', 'local')
                    ->where('effective_date', $latestLocalDate)
                    ->orderBy('sort_order')
                    ->get();

                if ($localRows->isNotEmpty()) {
                    $tabs['local'] = $this->buildTabPayload('local', $cfg['local_market_name'], 'Pantauan Pasar Kecamatan', Carbon::parse((string) $latestLocalDate, 'Asia/Jakarta'), $localRows, $areaBySlug);
                }
            }

            if ($latestExternalDate && $activeSource === CommodityPrice::SOURCE_SISKAPERBAPO && $recommendedCode !== 'all') {
                $primaryRows = CommodityPrice::query()
                    ->where('area_code', $areaCode)
                    ->where('market_code', $recommendedCode)
                    ->where('effective_date', $latestExternalDate)
                    ->orderBy('sort_order')
                    ->get();

                if ($primaryRows->isNotEmpty()) {
                    $tabs['closest'] = $this->buildTabPayload('closest', $recommendedName, 'Pasar Pantau Terdekat', $effCarbon, $primaryRows, $areaBySlug);
                }
            }

            if ($areaRows->isNotEmpty()) {
                $areaTabLabel = $activeSource === CommodityPrice::SOURCE_BAPANAS
                    ? $cfg['area_name']
                    : 'Rata-Rata '.$cfg['area_name'];
                $areaTabSubtitle = $activeSource === CommodityPrice::SOURCE_BAPANAS
                    ? 'Harga Konsumen Harian Kabupaten'
                    : 'Agregat Resmi Kabupaten';
                $tabs['area'] = $this->buildTabPayload('area', $areaTabLabel, $areaTabSubtitle, $effCarbon, $areaRows, $areaBySlug);
            }

            if ($latestExternalDate && $activeSource === CommodityPrice::SOURCE_BAPANAS) {
                $provRows = CommodityPrice::query()
                    ->where('area_code', $areaCode)
                    ->where('market_code', 'prov')
                    ->where('effective_date', $latestExternalDate)
                    ->orderBy('sort_order')
                    ->get();

                if ($provRows->isNotEmpty()) {
                    $provName = (string) ($cfg['bapanas_province_name'] ?? 'Provinsi');
                    $tabs['prov'] = $this->buildTabPayload('prov', 'Rata-Rata '.$provName, 'Pembanding Tingkat Provinsi', $effCarbon, $provRows, collect());
                }
            }

            if (empty($tabs)) {
                return ['enabled' => true, 'has_data' => false];
            }

            $defaultTabKey = array_key_exists('local', $tabs)
                ? 'local'
                : (array_key_exists('closest', $tabs) ? 'closest' : array_key_first($tabs));

            $lastFetched = CommodityPrice::query()->where('area_code', $areaCode)->max('fetched_at');
            $isBapanas = $activeSource === CommodityPrice::SOURCE_BAPANAS;

            return [
                'enabled' => true,
                'has_data' => true,
                'area_name' => $cfg['area_name'],
                'active_source' => $activeSource,
                'default_tab' => $defaultTabKey,
                'tabs' => $tabs,
                'effective_date' => $effCarbon->toDateString(),
                'effective_date_label' => $effCarbon->translatedFormat('l, d F Y'),
                'fetched_at_label' => $lastFetched
                    ? Carbon::parse((string) $lastFetched)->setTimezone('Asia/Jakarta')->format('d M Y, H:i').' WIB'
                    : $effCarbon->translatedFormat('d M Y'),
                'freshness_label' => $ageDays === 0
                    ? 'Update Hari Ini'
                    : ($ageDays <= 2 ? 'Data Hari Kerja Terakhir' : "Data {$ageDays} Hari Lalu"),
                'is_fresh' => $ageDays <= 3,
                'source_label' => $isBapanas
                    ? 'Panel Harga Badan Pangan Nasional (Bapanas)'
                    : 'SISKAPERBAPO Disperindag Jatim & DKUPP '.$cfg['area_name'],
                'source_url' => $isBapanas ? BapanasFetcherService::SOURCE_URL : self::SOURCE_URL,
            ];
        });
    }

    public function getWhatsAppDeterministicReply(?string $rawMessage = null): ?string
    {
        return $this->botFormatter->formatDeterministicReply($this->getHomepageMonitorData(), $rawMessage);
    }

    public function getAiKnowledgeBlock(string $userMessage = ''): string
    {
        return $this->botFormatter->formatAiKnowledgeBlock($this->getHomepageMonitorData(), $userMessage);
    }

    /**
     * @return array<string, mixed>
     */
    public function getOpenDataPayload(?string $marketFilter = null, ?string $categoryFilter = null): array
    {
        $monitor = $this->getHomepageMonitorData();
        if (! ($monitor['has_data'] ?? false)) {
            return [
                'effective_date' => null,
                'area_name' => app(SembakoSyncService::class)->getConfig()['area_name'],
                'market' => null,
                'source' => 'SISKAPERBAPO Disperindag Jawa Timur',
                'items' => [],
            ];
        }

        $tabKey = ($marketFilter && isset($monitor['tabs'][$marketFilter]))
            ? $marketFilter
            : $monitor['default_tab'];
        $tab = $monitor['tabs'][$tabKey];

        $items = $tab['all_items'];
        if ($categoryFilter !== null && trim($categoryFilter) !== '') {
            $needle = mb_strtolower(trim($categoryFilter));
            $items = array_values(array_filter(
                $items,
                fn (array $i) => str_contains(mb_strtolower($i['category']), $needle)
            ));
        }

        return [
            'effective_date' => $monitor['effective_date'],
            'effective_date_label' => $monitor['effective_date_label'],
            'freshness_status' => $monitor['freshness_label'],
            'area_name' => $monitor['area_name'],
            'active_scope' => $tabKey,
            'market_name' => $tab['label'],
            'available_scopes' => array_map(fn (array $t) => [
                'scope' => $t['key'],
                'label' => $t['label'],
                'subtitle' => $t['subtitle'],
            ], array_values($monitor['tabs'])),
            'source' => $monitor['source_label'],
            'source_url' => $monitor['source_url'],
            'items' => $items,
        ];
    }

    protected function isReady(): bool
    {
        try {
            return Schema::hasTable('commodity_prices');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  Collection<int, CommodityPrice>  $rows
     * @param  Collection<string, CommodityPrice>  $areaFallbackBySlug
     * @return array<string, mixed>
     */
    protected function buildTabPayload(
        string $key,
        string $label,
        string $subtitle,
        Carbon $effectiveDate,
        Collection $rows,
        Collection $areaFallbackBySlug
    ): array {
        $rowsBySlug = $rows->keyBy('commodity_slug');
        $mergedSlugs = $rowsBySlug->keys()->merge($areaFallbackBySlug->keys())->unique()->values();

        $allItems = [];
        foreach ($mergedSlugs as $slug) {
            /** @var CommodityPrice|null $row */
            $row = $rowsBySlug->get($slug);
            /** @var CommodityPrice|null $fallback */
            $fallback = $areaFallbackBySlug->get($slug);

            $isFallback = false;
            if ((! $row || $row->price_today <= 0) && $fallback && $fallback->price_today > 0) {
                $row = $fallback;
                $isFallback = ($key !== 'area');
            }

            if (! $row || $row->price_today <= 0) {
                continue;
            }

            $allItems[] = [
                'slug' => $row->commodity_slug,
                'name' => $row->commodity_name,
                'category' => $row->category ?: 'Bahan Pokok',
                'unit' => $row->unit,
                'is_featured' => (bool) $row->is_featured,
                'sort_order' => (int) $row->sort_order,
                'price_yesterday' => (int) $row->price_yesterday,
                'price_today' => (int) $row->price_today,
                'change_amount' => (int) $row->change_amount,
                'change_percent' => (float) $row->change_percent,
                'trend' => $row->trend ?: CommodityPrice::TREND_FLAT,
                'is_area_fallback' => $isFallback,
                'source' => $row->source,
            ];
        }

        usort($allItems, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);

        $featured = array_values(array_filter($allItems, fn (array $i) => $i['is_featured']));
        if (count($featured) < 6) {
            $featured = array_slice($allItems, 0, 12);
        }

        $grouped = [];
        foreach ($allItems as $it) {
            $grouped[$it['category']][] = $it;
        }

        return [
            'key' => $key,
            'label' => $label,
            'subtitle' => $subtitle,
            'effective_date' => $effectiveDate->toDateString(),
            'effective_date_short' => $effectiveDate->translatedFormat('d M Y'),
            'featured' => $featured,
            'categories' => $grouped,
            'all_items' => $allItems,
            'total_count' => count($allItems),
            'up_count' => count(array_filter($allItems, fn (array $i) => $i['trend'] === CommodityPrice::TREND_UP)),
            'down_count' => count(array_filter($allItems, fn (array $i) => $i['trend'] === CommodityPrice::TREND_DOWN)),
        ];
    }
}
