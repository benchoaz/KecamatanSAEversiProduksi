<?php

namespace App\Services\DocumentForensics;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ForensicClientService
{
    public function getBaseUrl(): string
    {
        return rtrim((string) config('services.forensic.url', 'http://127.0.0.1:8001'), '/');
    }

    public function health(): array
    {
        try {
            $resp = Http::timeout(4)
                ->connectTimeout(2)
                ->get($this->getBaseUrl().'/health');

            if ($resp->successful()) {
                return [
                    'available' => true,
                    'data' => $resp->json() ?? [],
                ];
            }
        } catch (\Throwable $e) {
            // Silent graceful check
        }

        return ['available' => false, 'data' => []];
    }

    /**
     * Call the lightweight Python OpenCV + pyzbar microservice.
     * Gracefully falls back (available=false) if the service is offline so Laravel never crashes.
     *
     * @return array<string, mixed>
     */
    public function analyzeImage(string $imagePath, bool $wantElaHeatmap = true, ?string $sourceMime = null): array
    {
        if (! is_file($imagePath)) {
            return $this->fallbackResult('File gambar tidak ditemukan untuk analisis piksel.');
        }

        $bytes = @file_get_contents($imagePath);
        if ($bytes === false || $bytes === '') {
            return $this->fallbackResult('Gagal membaca biner gambar untuk analisis piksel.');
        }

        try {
            $req = Http::timeout(20)
                ->connectTimeout(3)
                ->acceptJson();

            $token = trim((string) config('services.forensic.token', ''));
            if ($token !== '') {
                $req = $req->withHeaders(['X-Forensic-Token' => $token]);
            }

            $resp = $req->post($this->getBaseUrl().'/analyze', [
                    'image_base64' => base64_encode($bytes),
                    'return_ela_base64' => $wantElaHeatmap,
                    'source_mime' => $sourceMime,
                ]);

            if (! $resp->successful()) {
                Log::warning('[ForensicClient] Non-200 from forensic service', ['status' => $resp->status()]);

                return $this->fallbackResult('Microservice forensik lokal mengembalikan HTTP '.$resp->status().'.');
            }

            $json = $resp->json() ?? [];
            $json['available'] = true;

            return $json;
        } catch (\Throwable $e) {
            Log::info('[ForensicClient] Local forensic service unavailable, using graceful fallback', [
                'url' => $this->getBaseUrl(),
                'error' => $e->getMessage(),
            ]);

            return $this->fallbackResult('Microservice forensik OpenCV lokal belum aktif (analisis dilanjutkan dengan Lapisan 0 PHP + Cloud AI).');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function fallbackResult(string $reason): array
    {
        return [
            'available' => false,
            'success' => false,
            'fallback_reason' => $reason,
            'mode' => ['mode_fisik' => 'tidak_diketahui', 'mean_saturation' => null],
            'qr' => [
                'engine' => 'unavailable',
                'qr_status' => 'not_checked',
                'qr_count' => 0,
                'has_official_domain' => false,
                'blurry_qr_suspected' => false,
                'codes' => [],
            ],
            'anomaly_score' => null,
            'metrics' => [],
            'ela_heatmap_base64' => null,
        ];
    }
}
