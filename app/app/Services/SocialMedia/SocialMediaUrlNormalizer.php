<?php

namespace App\Services\SocialMedia;

use App\Models\Berita;
use App\Services\ApplicationProfileService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SocialMediaUrlNormalizer
{
    /**
     * Resolve canonical public HTTPS base URL (immune to ASSET_URL=/).
     */
    public function resolveBaseUrl(): string
    {
        $raw = '';
        try {
            $raw = trim((string) app(ApplicationProfileService::class)->getPublicUrl());
        } catch (\Throwable) {
            $raw = trim((string) config('app.url', ''));
        }

        $base = rtrim($raw, '/');
        if ($base === '' || $base === '/' || ! preg_match('#^https?://#i', $base)) {
            $base = rtrim((string) (config('services.app_defaults.public_base_url') ?: config('app.url', '')), '/');
        }

        if (str_starts_with(strtolower($base), 'http://')
            && ! str_contains(strtolower($base), 'localhost')
            && ! str_contains($base, '127.0.0.1')) {
            $base = 'https://'.substr($base, 7);
        }

        return $base;
    }

    /**
     * Normalize a storage-relative path, root-relative /storage/... path, or localhost URL
     * into a publicly reachable absolute URL under the canonical domain.
     */
    public function toPublicUrl(?string $urlOrPath): ?string
    {
        $trimmed = trim((string) $urlOrPath);
        if ($trimmed === '' || str_starts_with(strtolower($trimmed), 'data:')) {
            return null;
        }

        $base = $this->resolveBaseUrl();

        if (preg_match('#^https?://#i', $trimmed)) {
            $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
            if ($base !== ''
                && in_array($host, ['localhost', '127.0.0.1'], true)
                && ! str_contains(strtolower($base), 'localhost')
                && ! str_contains($base, '127.0.0.1')) {
                $path = (string) parse_url($trimmed, PHP_URL_PATH);
                $query = (string) parse_url($trimmed, PHP_URL_QUERY);

                return $base.'/'.ltrim($path, '/').($query !== '' ? '?'.$query : '');
            }

            return $trimmed;
        }

        if (str_starts_with($trimmed, '/')) {
            return $base.$trimmed;
        }

        return $base.'/storage/'.ltrim($trimmed, '/');
    }

    /**
     * Extract relative file path on Storage::disk('public') if the URL/path points to an existing local public file.
     */
    public function extractPublicDiskRelativePath(?string $urlOrPath): ?string
    {
        $trimmed = trim((string) $urlOrPath);
        if ($trimmed === '' || str_starts_with(strtolower($trimmed), 'data:')) {
            return null;
        }

        $rel = null;
        if (preg_match('#^https?://#i', $trimmed)) {
            $baseHost = strtolower((string) parse_url($this->resolveBaseUrl(), PHP_URL_HOST));
            $urlHost = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
            if ($urlHost !== '' && ! in_array($urlHost, [$baseHost, 'localhost', '127.0.0.1'], true)) {
                return null;
            }

            $path = rawurldecode((string) parse_url($trimmed, PHP_URL_PATH));
            if (str_starts_with($path, '/storage/')) {
                $rel = ltrim(substr($path, strlen('/storage/')), '/');
            }
        } elseif (str_starts_with($trimmed, '/storage/')) {
            $rel = ltrim(substr(rawurldecode($trimmed), strlen('/storage/')), '/');
        } elseif (! str_starts_with($trimmed, '/')) {
            $rel = ltrim(rawurldecode($trimmed), '/');
        }

        if ($rel === null || $rel === '' || str_contains($rel, '..')) {
            return null;
        }

        return Storage::disk('public')->exists($rel) ? $rel : null;
    }

    /**
     * Ensure the image URL is an absolute public URL, and optionally convert local WebP/PNG/GIF/BMP
     * files to JPEG so Instagram Container API and TikTok Photo Mode never reject the media format.
     */
    public function ensureCompatibleImagePublicUrl(?string $urlOrPath, bool $requireJpeg = false): ?string
    {
        $publicUrl = $this->toPublicUrl($urlOrPath);
        if ($publicUrl === null) {
            return null;
        }

        $rel = $this->extractPublicDiskRelativePath($urlOrPath);
        if ($rel === null) {
            return $publicUrl;
        }

        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if (! $requireJpeg || in_array($ext, ['jpg', 'jpeg'], true)) {
            return $this->toPublicUrl($rel);
        }

        $convertedRel = $this->convertPublicImageToJpeg($rel);

        return $this->toPublicUrl($convertedRel ?? $rel);
    }

    /**
     * Resolve 1..10 public, format-compatible image URLs for a Berita distribution target.
     *
     * @return array<int, string>
     */
    public function resolveBeritaImageUrls(Berita $berita, string $platform, bool $includeGallery = true): array
    {
        $platform = strtolower(trim($platform));
        $requireJpeg = in_array($platform, ['instagram', 'facebook', 'tiktok'], true);
        $base = $this->resolveBaseUrl();

        $candidates = [];
        if (! empty($berita->thumbnail)) {
            $candidates[] = (string) $berita->thumbnail;
        }

        if ($includeGallery && is_array($berita->gallery_images)) {
            foreach ($berita->gallery_images as $gal) {
                if (is_string($gal) && trim($gal) !== '') {
                    $candidates[] = trim($gal);
                }
            }
        }

        if (empty($candidates) && ! empty($berita->konten)
            && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', (string) $berita->konten, $m)) {
            $candidates[] = $m[1];
        }

        $resolved = [];
        foreach ($candidates as $cand) {
            // Skip obvious broken placeholder keywords
            $lower = strtolower($cand);
            if (str_contains($lower, 'placeholder') || str_contains($lower, 'no-image') || str_contains($lower, 'blank')) {
                continue;
            }

            $url = $this->ensureCompatibleImagePublicUrl($cand, $requireJpeg);
            if ($url === null || ! preg_match('#^https?://#i', $url)) {
                continue;
            }

            // TikTok PULL_FROM_URL strictly requires URLs under our verified domain prefix
            if ($platform === 'tiktok' && ! str_starts_with($url, $base.'/')) {
                continue;
            }

            if (! in_array($url, $resolved, true)) {
                $resolved[] = $url;
            }

            if (count($resolved) >= 10) {
                break;
            }
        }

        if (! empty($resolved)) {
            return $resolved;
        }

        // Fallback to a guaranteed local JPEG on our verified domain (safe for TikTok PULL_FROM_URL & IG)
        $localFallback = $this->ensureLocalFallbackJpegUrl();
        if ($localFallback !== null) {
            return [$localFallback];
        }

        if ($platform !== 'tiktok') {
            $rawFallback = $this->toPublicUrl($berita->thumbnail_url);
            if ($rawFallback !== null) {
                return [$rawFallback];
            }
        }

        return [];
    }

    /**
     * Convert a local Storage::disk('public') image (e.g., WebP or PNG) into a cached JPEG on public disk.
     */
    protected function convertPublicImageToJpeg(string $relPath): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            $mtime = (string) (@$disk->lastModified($relPath) ?: '0');
            $targetRel = 'social_jpg/'.sha1($relPath.'|'.$mtime).'.jpg';

            if ($disk->exists($targetRel)) {
                return $targetRel;
            }

            $bytes = $disk->get($relPath);
            if ($bytes === null || $bytes === '') {
                return null;
            }

            $src = @imagecreatefromstring($bytes);
            if ($src === false) {
                return null;
            }

            $width = imagesx($src);
            $height = imagesy($src);
            if ($width <= 0 || $height <= 0) {
                imagedestroy($src);

                return null;
            }

            $canvas = imagecreatetruecolor($width, $height);
            if ($canvas === false) {
                imagedestroy($src);

                return null;
            }

            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
            imagecopy($canvas, $src, 0, 0, 0, 0, $width, $height);
            imagedestroy($src);

            ob_start();
            imagejpeg($canvas, null, 90);
            $jpegBytes = (string) ob_get_clean();
            imagedestroy($canvas);

            if ($jpegBytes === '') {
                return null;
            }

            $disk->put($targetRel, $jpegBytes);

            return $targetRel;
        } catch (\Throwable $e) {
            Log::warning('[SocialMediaUrlNormalizer] JPEG conversion failed', [
                'path' => $relPath,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Generate or reuse a clean local JPEG fallback under /storage/social_jpg/ so TikTok PULL_FROM_URL
     * and Instagram Container API always receive a verified first-party JPEG URL even when a news post has no photo.
     */
    public function ensureLocalFallbackJpegUrl(): ?string
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagejpeg')) {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            $profile = appProfile();
            $regionSlug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $profile->short_region_name)) ?: 'kecamatan';
            $fallbackRel = "social_jpg/default-berita-{$regionSlug}.jpg";

            if (! $disk->exists($fallbackRel)) {
                $canvas = imagecreatetruecolor(1080, 1080);
                if ($canvas === false) {
                    return null;
                }

                $bg = imagecolorallocate($canvas, 15, 23, 42);       // slate-900
                $accent = imagecolorallocate($canvas, 15, 92, 77);   // civic emerald #0f5c4d
                $border = imagecolorallocate($canvas, 51, 65, 85);   // slate-700
                $text = imagecolorallocate($canvas, 248, 250, 252);  // slate-50

                imagefilledrectangle($canvas, 0, 0, 1080, 1080, $bg);
                imagefilledrectangle($canvas, 0, 0, 1080, 28, $accent);
                imagefilledrectangle($canvas, 0, 1052, 1080, 1080, $accent);
                imagerectangle($canvas, 60, 60, 1020, 1020, $border);

                // Overlay official logo in center if available on public disk
                $logoRel = $profile->logo_path ?? null;
                if (! empty($logoRel) && $disk->exists($logoRel) && function_exists('imagecreatefromstring')) {
                    $logoImg = @imagecreatefromstring((string) $disk->get($logoRel));
                    if ($logoImg !== false) {
                        $lw = imagesx($logoImg);
                        $lh = imagesy($logoImg);
                        if ($lw > 0 && $lh > 0) {
                            $targetH = 260;
                            $targetW = (int) round($lw * ($targetH / $lh));
                            $dstX = (int) round((1080 - $targetW) / 2);
                            imagecopyresampled($canvas, $logoImg, $dstX, 340, 0, 0, $targetW, $targetH, $lw, $lh);
                        }
                        imagedestroy($logoImg);
                    }
                }

                $title = 'INFORMASI RESMI PEMERINTAH '.strtoupper($profile->full_region_name ?: 'KECAMATAN');
                $sub = strtoupper($profile->parent_region_name);
                imagestring($canvas, 5, (int) max(60, (1080 - strlen($title) * 9) / 2), 660, $title, $text);
                imagestring($canvas, 4, (int) max(60, (1080 - strlen($sub) * 8) / 2), 700, $sub, $text);

                ob_start();
                imagejpeg($canvas, null, 90);
                $jpegBytes = (string) ob_get_clean();
                imagedestroy($canvas);

                if ($jpegBytes === '') {
                    return null;
                }

                $disk->put($fallbackRel, $jpegBytes);
            }

            return $this->toPublicUrl($fallbackRel);
        } catch (\Throwable $e) {
            Log::warning('[SocialMediaUrlNormalizer] Local fallback generation failed', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
