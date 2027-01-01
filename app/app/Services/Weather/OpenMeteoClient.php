<?php

namespace App\Services\Weather;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenMeteoClient
{
    public const SOURCE_ATTRIBUTION = 'Open-Meteo (ECMWF/GFS)';

    /**
     * Fetch GPS-coordinate weather forecast from Open-Meteo for cross-check and fallback.
     */
    public function getForecast(float $lat, float $lon, bool $forceRefresh = false): array
    {
        $cacheKey = $this->cacheKey($lat, $lon);

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 1800, function () use ($lat, $lon) {
            try {
                $response = Http::timeout(8)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['User-Agent' => 'BesukSAE-Weather-Client/1.0'])
                    ->get('https://api.open-meteo.com/v1/forecast', [
                        'latitude' => round($lat, 4),
                        'longitude' => round($lon, 4),
                        'current' => 'temperature_2m,relative_humidity_2m,precipitation,rain,weather_code,wind_speed_10m,cloud_cover',
                        'hourly' => 'temperature_2m,precipitation_probability,precipitation,weather_code',
                        'timezone' => 'Asia/Jakarta',
                        'forecast_days' => 1,
                    ]);

                if (! $response->successful()) {
                    Log::warning('Open-Meteo API returned error', [
                        'status' => $response->status(),
                        'lat' => $lat,
                        'lon' => $lon,
                    ]);

                    return ['success' => false, 'message' => 'Data pembanding Open-Meteo tidak tersedia'];
                }

                $json = $response->json();
                if (! is_array($json) || empty($json['current'])) {
                    return ['success' => false, 'message' => 'Data pembanding Open-Meteo tidak tersedia'];
                }

                $current = $json['current'];
                $now = now('Asia/Jakarta');
                $currentTime = ! empty($current['time'])
                    ? Carbon::parse($current['time'], 'Asia/Jakarta')
                    : $now;

                $hourly = $json['hourly'] ?? [];
                $times = is_array($hourly['time'] ?? null) ? $hourly['time'] : [];
                $temps = is_array($hourly['temperature_2m'] ?? null) ? $hourly['temperature_2m'] : [];
                $probs = is_array($hourly['precipitation_probability'] ?? null) ? $hourly['precipitation_probability'] : [];
                $precips = is_array($hourly['precipitation'] ?? null) ? $hourly['precipitation'] : [];
                $codes = is_array($hourly['weather_code'] ?? null) ? $hourly['weather_code'] : [];

                $windowEnd = $now->copy()->addHours(3);
                $next3hMaxProb = null;
                $next3hMaxMm = null;
                $next3hPeakTime = null;
                $todaySummary = [];

                foreach ($times as $idx => $timeStr) {
                    try {
                        $slotTime = Carbon::parse((string) $timeStr, 'Asia/Jakarta');
                    } catch (\Throwable) {
                        continue;
                    }

                    $tempVal = $temps[$idx] ?? null;
                    $probVal = isset($probs[$idx]) && is_numeric($probs[$idx]) ? (int) $probs[$idx] : null;
                    $mmVal = isset($precips[$idx]) && is_numeric($precips[$idx]) ? (float) $precips[$idx] : null;
                    $codeVal = isset($codes[$idx]) && is_numeric($codes[$idx]) ? (int) $codes[$idx] : 3;
                    $desc = $this->mapWmoCode($codeVal);

                    if ($slotTime->gte($now->copy()->subHour()) && $slotTime->lte($windowEnd)) {
                        if ($probVal !== null && ($next3hMaxProb === null || $probVal > $next3hMaxProb)) {
                            $next3hMaxProb = $probVal;
                        }
                        if ($mmVal !== null && ($next3hMaxMm === null || $mmVal > $next3hMaxMm)) {
                            $next3hMaxMm = round($mmVal, 2);
                            $next3hPeakTime = $slotTime->format('H:i').' WIB';
                        }
                    }

                    if ($slotTime->isSameDay($now)) {
                        $probPart = $probVal !== null ? ", Peluang: {$probVal}%" : '';
                        $mmPart = $mmVal !== null ? ", Curah: {$mmVal} mm/jam" : '';
                        $tempPart = $tempVal !== null ? ", Suhu: {$tempVal}°C" : '';
                        $todaySummary[] = "[Hari ini {$slotTime->format('H:i')} WIB] {$desc}{$tempPart}{$probPart}{$mmPart}";
                    }
                }

                $currentCode = isset($current['weather_code']) && is_numeric($current['weather_code'])
                    ? (int) $current['weather_code']
                    : 3;

                return [
                    'success' => true,
                    'source' => self::SOURCE_ATTRIBUTION,
                    'lat' => round($lat, 4),
                    'lon' => round($lon, 4),
                    'current' => $this->mapWmoCode($currentCode),
                    'current_temp' => $current['temperature_2m'] ?? null,
                    'current_humidity' => $current['relative_humidity_2m'] ?? null,
                    'current_wind_speed' => $current['wind_speed_10m'] ?? null,
                    'current_precipitation_mm' => isset($current['precipitation']) && is_numeric($current['precipitation'])
                        ? round((float) $current['precipitation'], 2)
                        : null,
                    'current_cloud_cover' => $current['cloud_cover'] ?? null,
                    'current_time' => $currentTime->format('d M Y, H:i').' WIB',
                    'next_3h_max_prob' => $next3hMaxProb,
                    'next_3h_max_mm' => $next3hMaxMm,
                    'next_3h_peak_time' => $next3hPeakTime,
                    'today_summary' => $todaySummary,
                ];
            } catch (\Throwable $e) {
                Log::warning('Failed to fetch cross-check weather from Open-Meteo: '.$e->getMessage());

                return ['success' => false, 'message' => 'Data pembanding Open-Meteo tidak tersedia'];
            }
        });
    }

    public function clearCache(float $lat, float $lon): void
    {
        Cache::forget($this->cacheKey($lat, $lon));
    }

    /**
     * Map WMO weather interpretation code to Indonesian description.
     */
    public function mapWmoCode(int $code): string
    {
        return match ($code) {
            0 => 'Cerah',
            1, 2 => 'Cerah Berawan',
            3 => 'Berawan',
            45, 48 => 'Berkabut',
            51 => 'Gerimis Ringan',
            53 => 'Gerimis Sedang',
            55 => 'Gerimis Lebat',
            61 => 'Hujan Ringan',
            63 => 'Hujan Sedang',
            65 => 'Hujan Lebat',
            80 => 'Hujan Lokal Ringan',
            81 => 'Hujan Lokal Sedang',
            82 => 'Hujan Lokal Deras',
            95, 96, 99 => 'Hujan Badai Petir',
            default => 'Berawan',
        };
    }

    protected function cacheKey(float $lat, float $lon): string
    {
        return sprintf('open_meteo_forecast_%.4f_%.4f', $lat, $lon);
    }
}
