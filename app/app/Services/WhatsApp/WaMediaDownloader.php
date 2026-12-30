<?php

namespace App\Services\WhatsApp;

use App\Models\WahaN8nSetting;
use App\Services\DocumentForensics\DocumentPreprocessorService;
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

    public const MAX_PDF_BYTES = 5 * 1024 * 1024; // 5 MB

    /**
     * Unduh, validasi magic header %PDF- (maks 5 MB), tolak skrip berbahaya,
     * simpan ke disk private (`local`), dan jalankan pra-cek verifikasi Dukcapil non-blocking.
     *
     * @return array{ok: bool, path?: string, warnings?: array<int, string>, error?: string}
     */
    public function storePrivatePdf(
        string $mediaInput,
        string $directory = 'private/public_services/results',
        string $prefix = 'wa_result_',
        ?string $applicantName = null,
        ?string $applicantNik = null
    ): array {
        try {
            $body = $this->fetchBytes($mediaInput);
            if ($body === null || $body === '') {
                return ['ok' => false, 'error' => 'Gagal mengunduh file PDF dari WhatsApp.'];
            }

            if (strlen($body) > self::MAX_PDF_BYTES) {
                return ['ok' => false, 'error' => 'Ukuran PDF melebihi batas maksimal 5 MB.'];
            }

            if (! str_starts_with($body, '%PDF-')) {
                return ['ok' => false, 'error' => 'Berkas ditolak: header file bukan dokumen PDF yang valid.'];
            }

            if (preg_match('/\/(JavaScript|JS|Launch|OpenAction|EmbeddedFile)\b/i', $body) === 1) {
                Log::warning('[WaMediaDownloader] PDF ditolak karena mengandung aksi/skrip aktif berbahaya');

                return ['ok' => false, 'error' => 'Berkas PDF ditolak karena mengandung skrip atau aksi aktif berbahaya.'];
            }

            $relPath = trim($directory, '/').'/'.$prefix.now()->format('YmdHis').'_'.Str::random(6).'.pdf';
            Storage::disk('local')->put($relPath, $body);

            $warnings = [];
            try {
                $absPath = Storage::disk('local')->path($relPath);
                $precheck = app(DocumentPreprocessorService::class)
                    ->verifyDukcapilResultPdf($absPath, $applicantName, $applicantNik);
                $warnings = is_array($precheck['warnings'] ?? null) ? $precheck['warnings'] : [];
            } catch (\Throwable) {
                // Non-blocking verification check
            }

            return [
                'ok' => true,
                'path' => $relPath,
                'warnings' => $warnings,
            ];
        } catch (\Throwable $e) {
            Log::warning('[WaMediaDownloader] Gagal memproses PDF WA', ['error' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'Terjadi kesalahan saat memproses file PDF.'];
        }
    }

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
        $mediaInput = trim($mediaInput);
        if ($mediaInput === '' || str_contains($mediaInput, "\0")) {
            return null;
        }

        // Only allow local temp files during automated unit tests (blocks arbitrary local file reads in production)
        if (app()->runningUnitTests() && is_file($mediaInput)) {
            $realInput = realpath($mediaInput);
            $realTmp = realpath(sys_get_temp_dir());
            if ($realInput && $realTmp && str_starts_with($realInput, rtrim($realTmp, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                return @file_get_contents($realInput) ?: null;
            }
        }

        if (preg_match('#^https?://#i', $mediaInput)) {
            if (! $this->isSafeMediaUrl($mediaInput)) {
                Log::warning('[WaMediaDownloader] URL media diblokir (SSRF guard)', ['url' => mb_substr($mediaInput, 0, 120)]);

                return null;
            }
            $resp = Http::timeout(20)
                ->connectTimeout(5)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->get($mediaInput);

            return $resp->successful() ? $resp->body() : null;
        }

        // Reject path traversal or absolute filesystem paths before querying GOWA
        if (str_starts_with($mediaInput, '/') || str_starts_with($mediaInput, '\\') || str_contains($mediaInput, '..') || preg_match('#^[a-zA-Z]:#', $mediaInput)) {
            Log::warning('[WaMediaDownloader] Path media lokal/traversal ditolak', ['path' => mb_substr($mediaInput, 0, 120)]);

            return null;
        }

        return $this->downloadGowaMedia($mediaInput);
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
                $req = Http::timeout(20)
                    ->connectTimeout(5)
                    ->withOptions(['force_ip_resolve' => 'v4']);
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
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        if ($host === '' || ! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $port = isset($parsed['port'])
            ? (int) $parsed['port']
            : ($scheme === 'https' ? 443 : 80);
        $targetAuthority = $host.':'.$port;

        // Izinkan host:port GOWA/WAHA internal yang memang dikonfigurasi
        $allowedInternal = [];
        foreach ([
            (string) config('services.gowa.url', ''),
            (string) config('services.waha.url', ''),
            'http://gowa:3000',
        ] as $baseUrl) {
            if ($baseUrl === '') {
                continue;
            }
            $baseParsed = parse_url($baseUrl);
            $baseScheme = strtolower((string) ($baseParsed['scheme'] ?? ''));
            $baseHost = strtolower((string) ($baseParsed['host'] ?? ''));
            if ($baseHost === '' || ! in_array($baseScheme, ['http', 'https'], true)) {
                continue;
            }
            $basePort = isset($baseParsed['port'])
                ? (int) $baseParsed['port']
                : ($baseScheme === 'https' ? 443 : 80);
            $allowedInternal[] = $baseHost.':'.$basePort;
        }

        if (in_array($targetAuthority, $allowedInternal, true)) {
            return true;
        }

        $ip = gethostbyname($host);

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
