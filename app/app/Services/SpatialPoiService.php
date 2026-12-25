<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Layanan pencarian lokasi/fasilitas umum terdekat berbasis OpenStreetMap (Nominatim) — 100% gratis,
 * di-cache 24 jam di Redis, dan otomatis mengikuti koordinat wilayah pada AppProfile (white-label).
 */
class SpatialPoiService
{
    /**
     * Cari tempat/fasilitas umum sekitar wilayah aktif + siapkan tautan langsung Google Maps.
     *
     * @return array{found: bool, places: array<int, array{name: string, address: string, distance_km: float|null, maps_url: string}>, google_maps_search_url: string, prompt_block: string}
     */
    public function searchNearby(string $rawQuery): array
    {
        $profile = appProfile();
        $regionFull = $profile->full_region_name ?: 'Kecamatan Besuk';
        $regionShort = trim(preg_replace('/^kecamatan\s+/i', '', $regionFull)) ?: 'Besuk';
        $lat = is_numeric($profile->map_latitude ?? null) ? (float) $profile->map_latitude : -7.7689;
        $lon = is_numeric($profile->map_longitude ?? null) ? (float) $profile->map_longitude : 113.4550;

        $cleanTerm = $this->extractPlaceKeyword($rawQuery);
        $mapsQuery = trim($cleanTerm.' '.$regionFull.' Probolinggo');
        $googleMapsSearchUrl = 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($mapsQuery);

        $cacheKey = 'spatial_poi_v1:'.md5(mb_strtolower($regionShort.'|'.$cleanTerm));

        $places = Cache::remember($cacheKey, 86400, function () use ($cleanTerm, $regionShort, $lat, $lon) {
            return $this->queryNominatim($cleanTerm, $regionShort, $lat, $lon);
        });

        $promptBlock = "\n📍 KONTEKS LOKASI FASILITAS UMUM (SEKITAR {$regionFull}, KABUPATEN PROBOLINGGO):\n";
        if (! empty($places)) {
            foreach ($places as $p) {
                $dist = $p['distance_km'] !== null ? " (~{$p['distance_km']} km dari pusat {$regionShort})" : '';
                $promptBlock .= "- {$p['name']} — {$p['address']}{$dist} | Peta: {$p['maps_url']}\n";
            }
        } else {
            $promptBlock .= "- Data koordinat OpenStreetMap belum mencatat titik spesifik untuk '{$cleanTerm}' di radius dekat; gunakan hasil Google Search untuk wilayah {$regionFull} & Kabupaten Probolinggo.\n";
        }
        $promptBlock .= "- Tautan Pencarian Google Maps Langsung: {$googleMapsSearchUrl}\n";

        return [
            'found' => ! empty($places),
            'places' => $places,
            'google_maps_search_url' => $googleMapsSearchUrl,
            'prompt_block' => $promptBlock,
        ];
    }

    private function extractPlaceKeyword(string $raw): string
    {
        $q = trim(preg_replace('/\b(dimana|di\s+mana|tolong|carikan|cari|info|alamat|lokasi|terdekat|dekat\s+sini|sekitar\s+sini|yang\s+buka|sekarang|di\s+kecamatan|kecamatan|kabupaten|probolinggo)\b/iu', ' ', $raw));
        $q = trim(preg_replace('/\s+/', ' ', $q));

        return $q !== '' ? $q : trim($raw);
    }

    /**
     * @return array<int, array{name: string, address: string, distance_km: float|null, maps_url: string}>
     */
    private function queryNominatim(string $term, string $regionShort, float $centerLat, float $centerLon): array
    {
        // Bounding box ~25km sekitar wilayah + cakupan Kabupaten Probolinggo
        $viewbox = sprintf('%.4f,%.4f,%.4f,%.4f', $centerLon - 0.30, $centerLat + 0.25, $centerLon + 0.30, $centerLat - 0.25);
        $queries = [
            "{$term} {$regionShort} Probolinggo",
            "{$term} Probolinggo",
        ];

        $results = [];
        $seen = [];

        foreach ($queries as $searchQ) {
            try {
                $resp = Http::timeout(4)
                    ->connectTimeout(2)
                    ->withHeaders([
                        'User-Agent' => 'KecamatanSAE-CivicBot/1.0 (+https://kecamatanbesuk.web.id)',
                        'Accept-Language' => 'id,en;q=0.8',
                    ])
                    ->get('https://nominatim.openstreetmap.org/search', [
                        'format' => 'jsonv2',
                        'q' => $searchQ,
                        'countrycodes' => 'id',
                        'viewbox' => $viewbox,
                        'bounded' => 0,
                        'limit' => 5,
                        'addressdetails' => 1,
                    ]);

                if (! $resp->successful()) {
                    continue;
                }

                foreach (($resp->json() ?? []) as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $display = trim((string) ($item['display_name'] ?? ''));
                    if ($display === '' || ! str_contains(mb_strtolower($display), 'probolinggo')) {
                        continue;
                    }
                    $name = trim((string) ($item['name'] ?? ''));
                    if ($name === '') {
                        $name = trim(explode(',', $display)[0]);
                    }
                    $key = mb_strtolower($name);
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;

                    $itemLat = isset($item['lat']) ? (float) $item['lat'] : null;
                    $itemLon = isset($item['lon']) ? (float) $item['lon'] : null;
                    $dist = ($itemLat !== null && $itemLon !== null)
                        ? round($this->haversineKm($centerLat, $centerLon, $itemLat, $itemLon), 1)
                        : null;

                    $mapsUrl = ($itemLat !== null && $itemLon !== null)
                        ? "https://www.google.com/maps/search/?api=1&query={$itemLat},{$itemLon}"
                        : 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($name.' Probolinggo');

                    // Ringkas alamat agar tidak terlalu panjang di layar WA
                    $parts = array_slice(array_map('trim', explode(',', $display)), 0, 4);
                    $shortAddress = implode(', ', $parts);

                    $results[] = [
                        'name' => $name,
                        'address' => $shortAddress,
                        'distance_km' => $dist,
                        'maps_url' => $mapsUrl,
                    ];
                }

                if (count($results) >= 3) {
                    break;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        usort($results, fn ($a, $b) => ($a['distance_km'] ?? 999) <=> ($b['distance_km'] ?? 999));

        return array_slice($results, 0, 5);
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $earthRadius * asin(min(1.0, sqrt($a)));
    }
}
