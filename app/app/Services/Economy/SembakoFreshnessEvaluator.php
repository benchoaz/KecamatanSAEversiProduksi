<?php

namespace App\Services\Economy;

use App\Models\CommodityPrice;
use Carbon\Carbon;

class SembakoFreshnessEvaluator
{
    /**
     * Komoditas berfluktuasi tinggi untuk menguji apakah suatu pasar benar-benar aktif diupdate petugas.
     *
     * @var array<int, string>
     */
    public const VOLATILE_SLUGS = [
        'cabe-rawit-merah',
        'cabe-merah-besar',
        'cabe-merah-keriting',
        'bawang-merah',
        'daging-ayam-ras',
        'telur-ayam-ras',
    ];

    /**
     * Pastikan pasar utama tidak "beku" (jarang update). Jika pasar utama tidak mengalami perubahan
     * pada seluruh komoditas volatil selama > 10 hari sementara pasar cadangan / rata-rata kabupaten bergerak,
     * otomatis alihkan rekomendasi default ke pasar yang lebih segar.
     *
     * @param  array<string, mixed>  $cfg
     * @return array{market_code: string, market_name: string, stale_warning: string|null}
     */
    public function evaluate(array $cfg, string $effectiveDate): array
    {
        $areaCode = (string) $cfg['kabkota'];
        $primaryCode = (string) $cfg['primary_market_code'];
        $primaryName = (string) $cfg['primary_market_name'];
        $secondaryCode = (string) $cfg['secondary_market_code'];
        $secondaryName = (string) $cfg['secondary_market_name'];

        if (! $this->hasActiveRowsOnDate($areaCode, $primaryCode, $effectiveDate)) {
            if ($secondaryCode !== '' && $this->hasActiveRowsOnDate($areaCode, $secondaryCode, $effectiveDate)) {
                return [
                    'market_code' => $secondaryCode,
                    'market_name' => $secondaryName,
                    'stale_warning' => "{$primaryName} belum melapor pada {$effectiveDate}, dialihkan ke {$secondaryName}.",
                ];
            }

            return [
                'market_code' => 'all',
                'market_name' => 'Rata-Rata '.$cfg['area_name'],
                'stale_warning' => "{$primaryName} belum melapor pada {$effectiveDate}, dialihkan ke Rata-Rata {$cfg['area_name']}.",
            ];
        }

        $oldestRecent = CommodityPrice::query()
            ->where('area_code', $areaCode)
            ->where('market_code', $primaryCode)
            ->where('effective_date', '<', $effectiveDate)
            ->where('effective_date', '>=', Carbon::parse($effectiveDate)->subDays(14)->toDateString())
            ->min('effective_date');

        if ($oldestRecent) {
            $gapDays = (int) abs(Carbon::parse($effectiveDate)->diffInDays(Carbon::parse((string) $oldestRecent), true));
            if ($gapDays >= 10) {
                $primaryMoved = $this->countMovedVolatileCommodities($areaCode, $primaryCode, (string) $oldestRecent, $effectiveDate);
                $areaMoved = $this->countMovedVolatileCommodities($areaCode, 'all', (string) $oldestRecent, $effectiveDate);

                if ($primaryMoved === 0 && $areaMoved >= 2) {
                    if ($secondaryCode !== '' && $this->countMovedVolatileCommodities($areaCode, $secondaryCode, (string) $oldestRecent, $effectiveDate) >= 2) {
                        return [
                            'market_code' => $secondaryCode,
                            'market_name' => $secondaryName,
                            'stale_warning' => "{$primaryName} terdeteksi statis selama {$gapDays} hari, otomatis memakai {$secondaryName} yang aktif diperbarui.",
                        ];
                    }

                    return [
                        'market_code' => 'all',
                        'market_name' => 'Rata-Rata '.$cfg['area_name'],
                        'stale_warning' => "{$primaryName} terdeteksi statis selama {$gapDays} hari, otomatis memakai Rata-Rata {$cfg['area_name']}.",
                    ];
                }
            }
        }

        return [
            'market_code' => $primaryCode,
            'market_name' => $primaryName,
            'stale_warning' => null,
        ];
    }

    public function hasActiveRowsOnDate(string $areaCode, string $marketCode, string $date): bool
    {
        return CommodityPrice::query()
            ->where('area_code', $areaCode)
            ->where('market_code', $marketCode)
            ->where('effective_date', $date)
            ->where('price_today', '>', 0)
            ->count() >= 8;
    }

    public function countMovedVolatileCommodities(string $areaCode, string $marketCode, string $fromDate, string $toDate): int
    {
        $fromMap = CommodityPrice::query()
            ->where('area_code', $areaCode)
            ->where('market_code', $marketCode)
            ->where('effective_date', $fromDate)
            ->whereIn('commodity_slug', self::VOLATILE_SLUGS)
            ->pluck('price_today', 'commodity_slug');

        $toMap = CommodityPrice::query()
            ->where('area_code', $areaCode)
            ->where('market_code', $marketCode)
            ->where('effective_date', $toDate)
            ->whereIn('commodity_slug', self::VOLATILE_SLUGS)
            ->pluck('price_today', 'commodity_slug');

        $moved = 0;
        foreach (self::VOLATILE_SLUGS as $slug) {
            $a = (int) ($fromMap[$slug] ?? 0);
            $b = (int) ($toMap[$slug] ?? 0);
            if ($a > 0 && $b > 0 && $a !== $b) {
                $moved++;
            }
        }

        return $moved;
    }
}
