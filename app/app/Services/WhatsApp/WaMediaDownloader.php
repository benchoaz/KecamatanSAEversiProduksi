<?php

namespace App\Services\WhatsApp;

use App\Models\WahaN8nSetting;
use App\Services\Media\NewsImageCompressor;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Layanan terpusat untuk mengunduh, memvalidasi, mengompresi, dan menyimpan
 * gambar kiriman WhatsApp (lokal / GOWA / URL publik aman).
 */
class WaMediaDownloader
{
    public const MAX_IMAGE_BYTES = 15 * 1024 * 1024; // 15 MB

    /**
     * Unduh & simpan gambar ke disk `public` di direktori target (mis. 'umkm/products' atau 'berita/wa/2026/12').
     */
    public function storeImage(string $mediaInput, string $directory, string $prefix = 'wa_'): ?string
    {
        try {
            $body = $this->fetchBytes($mediaInput);
            if (! $body || strlen($body) > self::MAX_IMAGE_BYTES) {
                return null;
            }

            $imgInfo = @getimagesizefromstring($body);
            if ($imgInfo === false || empty($imgInfo['mime'])) {
                return null;
            }

            $ext = match (strtolower((string) $imgInfo['mime'])) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/jpeg', 'image/jpg' => 'jpg',
                default => null,
            };
            if ($ext === null) {
                return null;
            }

            $compressed = app(NewsImageCompressor::class)->compress($body);
            if ($compressed) {
                $body = $compressed['content'];
                $ext = $compressed['extension'];
            }

            $relPath = trim($directory, '/').'/'.$prefix.now()->format('YmdHis').'_'.Str::random(6).'.'.$ext;
            Storage::disk('public')->put($relPath, $body);

            return $relPath;
        } catch (\Throwable $e) {
            Log::warning('[WaMediaDownloader] Gagal memproses gambar WA', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function fetchBytes(string $mediaInput): ?string
    {
        if (is_file($mediaInput)) {
            return @file_get_contents($mediaInput) ?: null;
        }

        if (preg_match('#^https?://#i', $mediaInput)) {
            if (! $this->isSafeMediaUrl($mediaInput)) {
                Log::warning('[WaMediaDownloader] URL media diblokir (SSRF guard)', ['url' => mb_substr($mediaInput, 0, 120)]);

                return null;
            }
            $resp = Http::timeout(20)->connectTimeout(5)->get($mediaInput);

            return $resp->successful() ? $resp->body() : null;
        }

        return $this->downloadGowaMedia(ltrim($mediaInput, '/'));
    }

    protected function downloadGowaMedia(string $relativePath): ?string
    {
        $settings = WahaN8nSetting::getSettings();
        $basicAuth = (string) ($settings?->waha_api_key ?: config('services.gowa.basic_auth', ''));

        $bases = array_values(array_unique(array_filter([
            rtrim((string) ($settings?->waha_api_url ?: ''), '/'),
            rtrim((string) config('services.gowa.url', ''), '/'),
            'http://gowa:3000',
        ])));

        foreach ($bases as $base) {
            try {
                $req = Http::timeout(20)->connectTimeout(5);
                if ($basicAuth !== '' && str_contains($basicAuth, ':')) {
                    [$user, $pass] = explode(':', $basicAuth, 2);
                    $req = $req->withBasicAuth($user, $pass);
                }

                $resp = $req->get($base.'/'.$relativePath);
                $body = $resp->body();
                if ($resp->successful() && $body !== '' && strlen($body) <= self::MAX_IMAGE_BYTES) {
                    return $body;
                }
            } catch (\Throwable $e) {
                Log::info('[WaMediaDownloader] GOWA base gagal', ['base' => $base, 'error' => mb_substr($e->getMessage(), 0, 150)]);
            }
        }

        return null;
    }

    protected function isSafeMediaUrl(string $url): bool
    {
        $parsed = parse_url($url);
        $host = strtolower((string) ($parsed['host'] ?? ''));
        if ($host === '') {
            return false;
        }

        // Izinkan host GOWA/WAHA internal yang memang dikonfigurasi
        $allowedInternal = array_filter([
            parse_url((string) config('services.gowa.url', ''), PHP_URL_HOST),
            parse_url((string) config('services.waha.url', ''), PHP_URL_HOST),
            'gowa',
        ]);
        if (in_array($host, $allowedInternal, true)) {
            return true;
        }

        $ip = gethostbyname($host);

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
