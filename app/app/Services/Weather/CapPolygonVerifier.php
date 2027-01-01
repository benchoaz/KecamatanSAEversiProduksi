<?php

namespace App\Services\Weather;

class CapPolygonVerifier
{
    /**
     * Extract all valid polygons (at least 3 coordinate pairs) from a CAP 1.2 <info> node.
     *
     * @return array<int, array<int, array{lat: float, lon: float}>>
     */
    public function extractPolygons(\SimpleXMLElement $infoNode): array
    {
        $nodes = $infoNode->xpath('.//*[local-name()="polygon"]') ?: [];
        $polygons = [];

        foreach ($nodes as $node) {
            $raw = trim((string) $node);
            if ($raw === '') {
                continue;
            }

            $tokens = preg_split('/\s+/', $raw) ?: [];
            $points = [];

            foreach ($tokens as $token) {
                $parts = explode(',', trim($token));
                if (count($parts) !== 2) {
                    continue;
                }

                $latRaw = trim($parts[0]);
                $lonRaw = trim($parts[1]);

                if (! is_numeric($latRaw) || ! is_numeric($lonRaw)) {
                    continue;
                }

                $points[] = [
                    'lat' => (float) $latRaw,
                    'lon' => (float) $lonRaw,
                ];
            }

            if (count($points) >= 3) {
                $polygons[] = $points;
            }
        }

        return $polygons;
    }

    /**
     * Determine whether (lat, lon) lies inside a polygon using bounding-box pre-check + ray-casting.
     *
     * @param  array<int, array{lat: float, lon: float}>  $polygon
     */
    public function isPointInPolygon(float $lat, float $lon, array $polygon): bool
    {
        $count = count($polygon);
        if ($count < 3) {
            return false;
        }

        $minLat = INF;
        $maxLat = -INF;
        $minLon = INF;
        $maxLon = -INF;

        foreach ($polygon as $point) {
            $pLat = $point['lat'];
            $pLon = $point['lon'];
            if ($pLat < $minLat) {
                $minLat = $pLat;
            }
            if ($pLat > $maxLat) {
                $maxLat = $pLat;
            }
            if ($pLon < $minLon) {
                $minLon = $pLon;
            }
            if ($pLon > $maxLon) {
                $maxLon = $pLon;
            }
        }

        if ($lat < $minLat || $lat > $maxLat || $lon < $minLon || $lon > $maxLon) {
            return false;
        }

        $inside = false;
        $j = $count - 1;

        for ($i = 0; $i < $count; $i++) {
            $yi = $polygon[$i]['lat'];
            $xi = $polygon[$i]['lon'];
            $yj = $polygon[$j]['lat'];
            $xj = $polygon[$j]['lon'];

            $denom = ($yj - $yi) ?: 1e-12;
            $intersects = (($yi > $lat) !== ($yj > $lat))
                && ($lon < (($xj - $xi) * ($lat - $yi) / $denom + $xi));

            if ($intersects) {
                $inside = ! $inside;
            }

            $j = $i;
        }

        return $inside;
    }

    /**
     * Check if (lat, lon) lies inside any polygon from the list.
     *
     * @param  array<int, array<int, array{lat: float, lon: float}>>  $polygons
     */
    public function matchesAnyPolygon(float $lat, float $lon, array $polygons): bool
    {
        foreach ($polygons as $polygon) {
            if ($this->isPointInPolygon($lat, $lon, $polygon)) {
                return true;
            }
        }

        return false;
    }
}
