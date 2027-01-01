<?php

namespace App\Services\Economy;

use App\Models\CommodityPrice;
use App\Services\ModuleSettingsService;
use Carbon\Carbon;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SembakoSyncService
{
    public function __construct(
        private SiskaperbapoFetcherService $fetcher,
        private BapanasFetcherService $bapanasFetcher,
        private ModuleSettingsService $moduleSettings,
        private SembakoFreshnessEvaluator $freshnessEvaluator
    ) {}

    /**
     * Ambil konfigurasi wilayah & pasar pantau secara dinamis (siap Multi-Kecamatan / White-Label).
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        $profile = appProfile();
        $regionShort = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', (string) ($profile->region_name ?? ''))) ?: 'Lokal';

        return [
            'kabkota' => trim((string) $this->moduleSettings->get(
                'sembako',
                'kabkota',
                config('services.siskaperbapo.default_kabkota', 'probolinggokab')
            )),
            'area_name' => trim((string) $this->moduleSettings->get(
                'sembako',
                'area_name',
                config('services.siskaperbapo.default_area_name', 'Kabupaten Probolinggo')
            )),
            'primary_market_code' => trim((string) $this->moduleSettings->get(
                'sembako',
                'primary_market_code',
                config('services.siskaperbapo.default_market_code', '85')
            )),
            'primary_market_name' => trim((string) $this->moduleSettings->get(
                'sembako',
                'primary_market_name',
                config('services.siskaperbapo.default_market_name', 'Pasar Semampir (Kraksaan)')
            )),
            'secondary_market_code' => trim((string) $this->moduleSettings->get(
                'sembako',
                'secondary_market_code',
                config('services.siskaperbapo.secondary_market_code', '83')
            )),
            'secondary_market_name' => trim((string) $this->moduleSettings->get(
                'sembako',
                'secondary_market_name',
                config('services.siskaperbapo.secondary_market_name', 'Pasar Dringu')
            )),
            'local_market_name' => trim((string) $this->moduleSettings->get(
                'sembako',
                'local_market_name',
                'Pasar '.$regionShort
            )),
            'source_mode' => trim((string) $this->moduleSettings->get(
                'sembako',
                'source_mode',
                config('services.bapanas.source_mode', 'bapanas')
            )),
            'bapanas_province_id' => (int) $this->moduleSettings->get(
                'sembako',
                'bapanas_province_id',
                config('services.bapanas.default_province_id', 15)
            ),
            'bapanas_province_name' => trim((string) $this->moduleSettings->get(
                'sembako',
                'bapanas_province_name',
                config('services.bapanas.default_province_name', 'Jawa Timur')
            )),
            'bapanas_city_id' => (int) $this->moduleSettings->get(
                'sembako',
                'bapanas_city_id',
                config('services.bapanas.default_city_id', 238)
            ),
            'is_homepage_enabled' => (bool) $this->moduleSettings->get('sembako', 'is_homepage_enabled', true),
        ];
    }

    /**
     * Sinkronisasi harian harga bahan pokok dengan strategi sumber ganda resmi:
     * - Mode 'bapanas' (default stabil VPS SG): API JSON resmi Panel Harga Badan Pangan Nasional (Kab. Probolinggo).
     * - Mode 'siskaperbapo' / 'auto': coba SISKAPERBAPO Jatim; jika diblokir WAF/403 di IP luar negeri, otomatis fallback ke Bapanas.
     *
     * @return array<string, mixed>
     */
    public function sync(?string $targetDate = null, int $maxLookbackDays = 4, ?string $sourceOverride = null): array
    {
        $cfg = $this->getConfig();
        $mode = $sourceOverride ?: ($cfg['source_mode'] ?: 'bapanas');

        if ($mode === 'bapanas') {
            return $this->syncFromBapanas($cfg);
        }

        try {
            return $this->syncFromSiskaperbapo($cfg, $targetDate, $maxLookbackDays);
        } catch (\Throwable $e) {
            Log::warning('SEMBAKO_SISKAPERBAPO_UNAVAILABLE_FALLBACK_BAPANAS', [
                'error' => $e->getMessage(),
            ]);

            $result = $this->syncFromBapanas($cfg);
            $result['stale_warning'] = 'SISKAPERBAPO Jatim sedang tidak dapat diakses dari server ('.$e->getMessage().'), otomatis memakai Panel Harga Bapanas resmi.';

            return $result;
        }
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>
     */
    protected function syncFromBapanas(array $cfg): array
    {
        $areaCode = (string) $cfg['kabkota'];
        $areaName = (string) $cfg['area_name'];
        $provId = max(1, (int) $cfg['bapanas_province_id']);
        $provName = (string) ($cfg['bapanas_province_name'] ?: 'Provinsi');
        $cityId = (int) $cfg['bapanas_city_id'];

        $cityPayload = $this->bapanasFetcher->fetchPrices($provId, $cityId > 0 ? $cityId : null, 3);
        if ($cityPayload['non_zero_count'] < 5) {
            $latestDbDate = CommodityPrice::query()
                ->where('area_code', $areaCode)
                ->where('market_code', 'all')
                ->where('source', CommodityPrice::SOURCE_BAPANAS)
                ->where('effective_date', '>=', Carbon::now('Asia/Jakarta')->subDays(7)->toDateString())
                ->max('effective_date');

            if ($latestDbDate) {
                $syncedCounts = [];
                try {
                    $provPayload = $this->bapanasFetcher->fetchPrices($provId, null, 3);
                    if ($provPayload['non_zero_count'] >= 5) {
                        $syncedCounts['prov'] = $this->persistScopeRows(
                            $areaCode,
                            $areaName,
                            'prov',
                            'Rata-Rata '.$provName,
                            $provPayload['effective_date'],
                            $provPayload['items'],
                            CommodityPrice::SOURCE_BAPANAS
                        );
                    }
                } catch (\Throwable $e) {
                    Log::info('Pembanding provinsi Bapanas dilewati: '.$e->getMessage());
                }

                $this->moduleSettings->set('sembako', 'last_synced_at', now('Asia/Jakarta')->toIso8601String(), 'string');
                app(SembakoQueryService::class)->clearCache();

                Log::info('SEMBAKO_BAPANAS_HOLIDAY_NO_NEW_DATA', [
                    'area_name' => $areaName,
                    'retained_effective_date' => (string) $latestDbDate,
                ]);

                return [
                    'success' => true,
                    'skipped' => true,
                    'source' => CommodityPrice::SOURCE_BAPANAS,
                    'effective_date' => (string) $latestDbDate,
                    'active_market_code' => 'all',
                    'active_market_name' => $areaName,
                    'stale_warning' => 'Panel Harga Bapanas hari ini belum memiliki input survei kabupaten (hari libur/awal hari); mempertahankan data terakhir.',
                    'synced_counts' => $syncedCounts,
                ];
            }

            throw new \RuntimeException("Panel Harga Bapanas belum memiliki data aktif untuk {$areaName}.");
        }

        $effectiveDate = $cityPayload['effective_date'];
        $usedFallback = (bool) ($cityPayload['used_yesterday_fallback'] ?? false);
        $staleWarning = $usedFallback
            ? "Data survei hari ini untuk {$areaName} belum tersedia di Bapanas; menggunakan data hari kerja terakhir ({$effectiveDate})."
            : null;
        $syncedCounts = [
            'all' => $this->persistScopeRows(
                $areaCode,
                $areaName,
                'all',
                $areaName,
                $effectiveDate,
                $cityPayload['items'],
                CommodityPrice::SOURCE_BAPANAS
            ),
        ];

        try {
            $provPayload = $this->bapanasFetcher->fetchPrices($provId, null, 3);
            if ($provPayload['non_zero_count'] >= 5) {
                $syncedCounts['prov'] = $this->persistScopeRows(
                    $areaCode,
                    $areaName,
                    'prov',
                    'Rata-Rata '.$provName,
                    $provPayload['effective_date'],
                    $provPayload['items'],
                    CommodityPrice::SOURCE_BAPANAS
                );
            }
        } catch (\Throwable $e) {
            Log::info('Pembanding provinsi Bapanas dilewati: '.$e->getMessage());
        }

        $this->moduleSettings->set('sembako', 'recommended_market_code', 'all', 'string');
        $this->moduleSettings->set('sembako', 'recommended_market_name', $areaName, 'string');
        $this->moduleSettings->set('sembako', 'active_source', CommodityPrice::SOURCE_BAPANAS, 'string');
        $this->moduleSettings->set('sembako', 'last_effective_date', $effectiveDate, 'string');
        $this->moduleSettings->set('sembako', 'last_synced_at', now('Asia/Jakarta')->toIso8601String(), 'string');

        CommodityPrice::query()
            ->where('effective_date', '<', Carbon::now('Asia/Jakarta')->subDays(90)->toDateString())
            ->delete();

        app(SembakoQueryService::class)->clearCache();

        return [
            'success' => true,
            'source' => CommodityPrice::SOURCE_BAPANAS,
            'effective_date' => $effectiveDate,
            'active_market_code' => 'all',
            'active_market_name' => $areaName,
            'stale_warning' => $staleWarning,
            'synced_counts' => $syncedCounts,
        ];
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array<string, mixed>
     */
    protected function syncFromSiskaperbapo(array $cfg, ?string $targetDate = null, int $maxLookbackDays = 4): array
    {
        $kabkota = $cfg['kabkota'];
        $areaName = $cfg['area_name'];
        $baseDate = $targetDate
            ? Carbon::parse($targetDate, 'Asia/Jakarta')->startOfDay()
            : Carbon::now('Asia/Jakarta')->startOfDay();

        $session = $this->fetcher->openSession();

        $effectiveDate = null;
        $areaTable = null;

        for ($offset = 0; $offset <= max(0, $maxLookbackDays); $offset++) {
            $candidateDate = $baseDate->copy()->subDays($offset)->toDateString();
            $parsed = $this->fetcher->fetchPriceTable($kabkota, 'all', $candidateDate, $session);

            if ($parsed['non_zero_count'] >= 8) {
                $effectiveDate = $candidateDate;
                $areaTable = $parsed;
                break;
            }
        }

        if ($effectiveDate === null || $areaTable === null) {
            throw new \RuntimeException("SISKAPERBAPO belum memiliki data aktif untuk {$areaName} dalam ".($maxLookbackDays + 1).' hari terakhir.');
        }

        $syncedCounts = [
            'all' => $this->persistScopeRows($kabkota, $areaName, 'all', 'Rata-Rata '.$areaName, $effectiveDate, $areaTable['items']),
        ];

        $marketsToSync = [
            $cfg['primary_market_code'] => $cfg['primary_market_name'],
        ];
        if ($cfg['secondary_market_code'] !== '' && $cfg['secondary_market_code'] !== $cfg['primary_market_code']) {
            $marketsToSync[$cfg['secondary_market_code']] = $cfg['secondary_market_name'];
        }

        foreach ($marketsToSync as $mCode => $mName) {
            if ($mCode === '' || $mCode === 'all') {
                continue;
            }
            $mTable = $this->fetcher->fetchPriceTable($kabkota, (string) $mCode, $effectiveDate, $session);
            if ($mTable['non_zero_count'] >= 5) {
                $syncedCounts[(string) $mCode] = $this->persistScopeRows($kabkota, $areaName, (string) $mCode, $mName, $effectiveDate, $mTable['items']);
            }
        }

        $distinctDates = CommodityPrice::query()
            ->where('area_code', $kabkota)
            ->where('source', CommodityPrice::SOURCE_SISKAPERBAPO)
            ->distinct()
            ->count('effective_date');

        if ($distinctDates < 2) {
            $this->backfillBaselineSnapshot($kabkota, $areaName, $marketsToSync, Carbon::parse($effectiveDate, 'Asia/Jakarta')->subDays(4), $session);
        }

        $freshness = $this->freshnessEvaluator->evaluate($cfg, $effectiveDate);
        $this->moduleSettings->set('sembako', 'recommended_market_code', $freshness['market_code'], 'string');
        $this->moduleSettings->set('sembako', 'recommended_market_name', $freshness['market_name'], 'string');
        $this->moduleSettings->set('sembako', 'active_source', CommodityPrice::SOURCE_SISKAPERBAPO, 'string');
        $this->moduleSettings->set('sembako', 'last_effective_date', $effectiveDate, 'string');
        $this->moduleSettings->set('sembako', 'last_synced_at', now('Asia/Jakarta')->toIso8601String(), 'string');

        if ($freshness['stale_warning'] !== null) {
            Log::warning('SEMBAKO_STALE_MARKET_FALLBACK', [
                'primary_market' => $cfg['primary_market_name'],
                'fallback_market' => $freshness['market_name'],
                'reason' => $freshness['stale_warning'],
            ]);
        }

        CommodityPrice::query()
            ->where('effective_date', '<', Carbon::now('Asia/Jakarta')->subDays(90)->toDateString())
            ->delete();

        app(SembakoQueryService::class)->clearCache();

        return [
            'success' => true,
            'source' => CommodityPrice::SOURCE_SISKAPERBAPO,
            'effective_date' => $effectiveDate,
            'active_market_code' => $freshness['market_code'],
            'active_market_name' => $freshness['market_name'],
            'stale_warning' => $freshness['stale_warning'],
            'synced_counts' => $syncedCounts,
        ];
    }

    /**
     * @param  array<string, int|string|null>  $pricesBySlug
     */
    public function saveLocalMarketOverrides(
        array $pricesBySlug,
        string $effectiveDate,
        ?int $userId = null,
        ?string $notes = null
    ): int {
        $cfg = $this->getConfig();
        $localMarketName = $cfg['local_market_name'];
        $now = now('Asia/Jakarta');
        $saved = 0;

        $referenceRows = CommodityPrice::query()
            ->where('area_code', $cfg['kabkota'])
            ->whereIn('market_code', ['local', $cfg['primary_market_code'], 'all'])
            ->orderByDesc('effective_date')
            ->get()
            ->groupBy('commodity_slug');

        DB::transaction(function () use ($pricesBySlug, $cfg, $localMarketName, $effectiveDate, $userId, $notes, $now, $referenceRows, &$saved) {
            foreach (SiskaperbapoFetcherService::FEATURED_MAP as $slug => $meta) {
                $rawVal = $pricesBySlug[$slug] ?? null;
                $priceToday = is_numeric($rawVal) ? (int) $rawVal : (int) (preg_replace('/[^0-9]/', '', (string) $rawVal) ?: 0);
                if ($priceToday <= 0) {
                    continue;
                }

                $prevRow = ($referenceRows->get($slug) ?? collect())
                    ->first(fn (CommodityPrice $r) => $r->effective_date->toDateString() < $effectiveDate || $r->market_code !== 'local');

                $yesterday = $prevRow ? (int) $prevRow->price_today : $priceToday;
                $unit = $prevRow ? $prevRow->unit : (str_contains($slug, 'minyak') ? 'liter' : 'kg');
                [$diff, $pct, $trend] = $this->fetcher->computeDelta($yesterday, $priceToday);

                CommodityPrice::updateOrCreate(
                    [
                        'area_code' => $cfg['kabkota'],
                        'market_code' => 'local',
                        'commodity_slug' => $slug,
                        'effective_date' => $effectiveDate,
                    ],
                    [
                        'area_name' => $cfg['area_name'],
                        'market_name' => $localMarketName,
                        'commodity_name' => $meta['label'],
                        'category' => $meta['default_category'],
                        'unit' => $unit,
                        'is_featured' => true,
                        'sort_order' => $meta['order'],
                        'price_yesterday' => $yesterday,
                        'price_today' => $priceToday,
                        'change_amount' => $diff,
                        'change_percent' => $pct,
                        'trend' => $trend,
                        'source' => CommodityPrice::SOURCE_MANUAL,
                        'notes' => $notes,
                        'updated_by' => $userId,
                        'fetched_at' => $now,
                    ]
                );
                $saved++;
            }
        });

        app(SembakoQueryService::class)->clearCache();

        return $saved;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function persistScopeRows(
        string $areaCode,
        string $areaName,
        string $marketCode,
        string $marketName,
        string $effectiveDate,
        array $items,
        string $source = CommodityPrice::SOURCE_SISKAPERBAPO
    ): int {
        if (empty($items)) {
            return 0;
        }

        $now = now('Asia/Jakarta');

        $prevDate = CommodityPrice::query()
            ->where('area_code', $areaCode)
            ->where('market_code', $marketCode)
            ->where('effective_date', '<', $effectiveDate)
            ->max('effective_date');

        $prevPrices = $prevDate
            ? CommodityPrice::query()
                ->where('area_code', $areaCode)
                ->where('market_code', $marketCode)
                ->where('effective_date', $prevDate)
                ->pluck('price_today', 'commodity_slug')
                ->all()
            : [];

        $rows = [];
        foreach ($items as $it) {
            $slug = $it['commodity_slug'];
            $today = (int) $it['price_today'];
            $yesterday = (int) $it['price_yesterday'];

            if (($yesterday <= 0 || $yesterday === $today) && isset($prevPrices[$slug]) && (int) $prevPrices[$slug] > 0) {
                $daysGap = (int) abs(Carbon::parse($effectiveDate)->diffInDays(Carbon::parse((string) $prevDate), true));
                if ($daysGap <= 4) {
                    $yesterday = (int) $prevPrices[$slug];
                }
            }

            [$changeAmount, $changePercent, $trend] = $this->fetcher->computeDelta($yesterday, $today);

            $rows[] = [
                'area_code' => $areaCode,
                'area_name' => $areaName,
                'market_code' => $marketCode,
                'market_name' => $marketName,
                'commodity_slug' => $slug,
                'commodity_name' => $it['commodity_name'],
                'category' => $it['category'],
                'unit' => $it['unit'],
                'is_featured' => $it['is_featured'],
                'sort_order' => $it['sort_order'],
                'price_yesterday' => $yesterday,
                'price_today' => $today,
                'change_amount' => $changeAmount,
                'change_percent' => $changePercent,
                'trend' => $trend,
                'effective_date' => $effectiveDate,
                'source' => $source,
                'notes' => null,
                'updated_by' => null,
                'fetched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($rows) {
            CommodityPrice::upsert(
                $rows,
                ['area_code', 'market_code', 'commodity_slug', 'effective_date'],
                [
                    'area_name', 'market_name', 'commodity_name', 'category', 'unit', 'is_featured',
                    'sort_order', 'price_yesterday', 'price_today', 'change_amount', 'change_percent',
                    'trend', 'source', 'fetched_at', 'updated_at',
                ]
            );
        });

        return count($rows);
    }

    /**
     * @param  array<string, string>  $marketsToSync
     * @param  array{jar: CookieJar, csrf_token: string}  $session
     */
    protected function backfillBaselineSnapshot(
        string $kabkota,
        string $areaName,
        array $marketsToSync,
        Carbon $baselineTarget,
        array $session
    ): void {
        try {
            for ($i = 0; $i <= 3; $i++) {
                $dateStr = $baselineTarget->copy()->subDays($i)->toDateString();
                $areaParsed = $this->fetcher->fetchPriceTable($kabkota, 'all', $dateStr, $session);
                if ($areaParsed['non_zero_count'] < 8) {
                    continue;
                }

                $this->persistScopeRows($kabkota, $areaName, 'all', 'Rata-Rata '.$areaName, $dateStr, $areaParsed['items']);

                foreach ($marketsToSync as $mCode => $mName) {
                    if ($mCode === '' || $mCode === 'all') {
                        continue;
                    }
                    $mParsed = $this->fetcher->fetchPriceTable($kabkota, (string) $mCode, $dateStr, $session);
                    if ($mParsed['non_zero_count'] >= 5) {
                        $this->persistScopeRows($kabkota, $areaName, (string) $mCode, $mName, $dateStr, $mParsed['items']);
                    }
                }
                break;
            }
        } catch (\Throwable $e) {
            Log::info('Baseline backfill sembako dilewati: '.$e->getMessage());
        }
    }
}
