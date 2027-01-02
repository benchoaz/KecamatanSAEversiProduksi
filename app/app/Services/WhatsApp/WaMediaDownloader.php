<?php

namespace App\Services\WhatsApp;

use App\Models\WahaN8nSetting;
use App\Services\DocumentForensics\DocumentPreprocessorService;
use App\Services\Media\NewsImageCompressor;
use App\Services\UmkmVideoRenderService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Layanan terpusat untuk mengunduh, memvalidasi, mengompresi, dan menyimpan
 * gambar, video (MP4/MOV), atau PDF kiriman WhatsApp (lokal / GOWA / URL publik aman).
 */
class WaMediaDownloader
{
    public const MAX_IMAGE_BYTES = 15 * 1024 * 1024; // 15 MB

    public const MAX_VIDEO_BYTES = 20 * 1024 * 1024; // 20 MB

    public const MAX_PDF_BYTES = 5 * 1024 * 1024; // 5 MB

    public const MAX_AUDIO_BYTES = 10 * 1024 * 1024; // 10 MB

    /**
     * Unduh, validasi magic bytes audio (OGG/OPUS, WAV, MP3, M4A, WebM <= 10 MB),
     * dan simpan ke disk `public` untuk dipakai sebagai Voice Over video.
     */
    public function storeAudio(string $mediaInput, string $directory = 'social_videos/vo/wa', string $prefix = 'wa_vo_'): ?string
    {
        try {
            $body = $this->fetchBytes($mediaInput, self::MAX_AUDIO_BYTES);
            if ($body === null || strlen($body) < 12 || strlen($body) > self::MAX_AUDIO_BYTES) {
                return null;
            }

            $ext = $this->detectAudioExtension($body);
            if ($ext === null) {
                Log::warning('[WaMediaDownloader] Audio WA ditolak: magic bytes tidak dikenali');

                return null;
            }

            $dir = trim($directory, '/');
            Storage::disk('public')->makeDirectory($dir);
            $relPath = $dir.'/'.$prefix.now()->format('YmdHis').'_'.Str::random(6).'.'.$ext;
            Storage::disk('public')->put($relPath, $body);

            return $relPath;
        } catch (\Throwable $e) {
            Log::warning('[WaMediaDownloader] Gagal memproses audio WA', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function detectAudioExtension(string $bytes): ?string
    {
        if (str_starts_with($bytes, 'OggS')) {
            return 'ogg';
        }
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WAVE') {
            return 'wav';
        }
        if (str_starts_with($bytes, 'ID3')) {
            return 'mp3';
        }
        if (ord($bytes[0]) === 0xFF && (ord($bytes[1]) & 0xE0) === 0xE0) {
            return 'mp3';
        }
        if (substr($bytes, 4, 4) === 'ftyp') {
            return 'm4a';
        }
        if (str_starts_with($bytes, "\x1A\x45\xDF\xA3")) {
            return 'webm';
        }

        return null;
    }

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

    /**
     * Validasi magic bytes ISO Base Media (MP4 / MOV: 'ftyp' pada offset byte ke-4) dan batas <= 20 MB.
     */
    public function isValidMp4VideoBytes(string $bytes): bool
    {
        return strlen($bytes) >= 12
            && strlen($bytes) <= self::MAX_VIDEO_BYTES
            && substr($bytes, 4, 4) === 'ftyp';
    }

    /**
     * Unduh & simpan gambar (JPG/PNG/WEBP <= 15 MB) atau video pendek (MP4/MOV <= 20 MB) ke disk `public`.
     * Opsional mengekstrak 1 frame JPEG thumbnail otomatis dari video menggunakan FFmpeg.
     *
     * @return array{type: 'image'|'video', path: string, thumb_path: ?string}|null
     */
    public function storeImageOrVideo(
        string $mediaInput,
        string $imageDirectory,
        string $videoDirectory,
        string $prefix = 'wa_',
        bool $extractVideoThumb = false,
        ?string $thumbDirectory = null
    ): ?array {
        try {
            $body = $this->fetchBytes($mediaInput, self::MAX_VIDEO_BYTES);
            if ($body === null || $body === '') {
                return null;
            }

            if ($this->isValidMp4VideoBytes($body)) {
                $vidDir = trim($videoDirectory, '/');
                $videoRel = $vidDir.'/'.Str::uuid().'.mp4';
                Storage::disk('public')->makeDirectory($vidDir);
                Storage::disk('public')->put($videoRel, $body);

                $thumbRel = null;
                if ($extractVideoThumb) {
                    try {
                        $tDir = trim((string) ($thumbDirectory ?: $imageDirectory), '/');
                        $candThumb = $tDir.'/'.$prefix.'thumb_'.now()->format('YmdHis').'_'.Str::random(6).'.jpg';
                        Storage::disk('public')->makeDirectory($tDir);
                        $ok = app(UmkmVideoRenderService::class)->extractThumbnailFrame(
                            Storage::disk('public')->path($videoRel),
                            Storage::disk('public')->path($candThumb)
                        );
                        if ($ok) {
                            $thumbRel = $candThumb;
                        }
                    } catch (\Throwable $e) {
                        Log::warning('[WaMediaDownloader] Ekstrak thumbnail video dilewati', ['error' => $e->getMessage()]);
                    }
                }

                return [
                    'type' => 'video',
                    'path' => $videoRel,
                    'thumb_path' => $thumbRel,
                ];
            }

            if (strlen($body) > self::MAX_IMAGE_BYTES) {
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

            $imgDir = trim($imageDirectory, '/');
            $relPath = $imgDir.'/'.$prefix.now()->format('YmdHis').'_'.Str::random(6).'.'.$ext;
            Storage::disk('public')->makeDirectory($imgDir);
            Storage::disk('public')->put($relPath, $body);

            return [
                'type' => 'image',
                'path' => $relPath,
                'thumb_path' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('[WaMediaDownloader] Gagal memproses media WA', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function fetchBytes(string $mediaInput, int $maxBytes = self::MAX_IMAGE_BYTES): ?string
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
                $content = @file_get_contents($realInput);

                return ($content !== false && strlen($content) <= $maxBytes) ? $content : null;
            }
        }

        if (preg_match('#^https?://#i', $mediaInput)) {
            if (! $this->isSafeMediaUrl($mediaInput)) {
                Log::warning('[WaMediaDownloader] URL media diblokir (SSRF guard)', ['url' => mb_substr($mediaInput, 0, 120)]);

                return null;
            }
            $resp = Http::timeout(25)
                ->connectTimeout(5)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->get($mediaInput);

            if (! $resp->successful()) {
                return null;
            }

            $body = $resp->body();

            return ($body !== '' && strlen($body) <= $maxBytes) ? $body : null;
        }

        // Reject path traversal or absolute filesystem paths before querying GOWA
        if (str_starts_with($mediaInput, '/') || str_starts_with($mediaInput, '\\') || str_contains($mediaInput, '..') || preg_match('#^[a-zA-Z]:#', $mediaInput)) {
            Log::warning('[WaMediaDownloader] Path media lokal/traversal ditolak', ['path' => mb_substr($mediaInput, 0, 120)]);

            return null;
        }

        return $this->downloadGowaMedia($mediaInput, $maxBytes);
    }

    protected function downloadGowaMedia(string $relativePath, int $maxBytes = self::MAX_IMAGE_BYTES): ?string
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
                $req = Http::timeout(25)
                    ->connectTimeout(5)
                    ->withOptions(['force_ip_resolve' => 'v4']);
                if ($basicAuth !== '' && str_contains($basicAuth, ':')) {
                    [$user, $pass] = explode(':', $basicAuth, 2);
                    $req = $req->withBasicAuth($user, $pass);
                }

                $resp = $req->get($base.'/'.$relativePath);
                $body = $resp->body();
                if ($resp->successful() && $body !== '' && strlen($body) <= $maxBytes) {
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
