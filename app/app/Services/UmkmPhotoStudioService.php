<?php

namespace App\Services;

use App\Models\AppProfile;
use App\Models\Umkm;
use App\Models\UmkmProduct;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class UmkmPhotoStudioService
{
    public const PRESET_AUTO = 'auto';

    public const PRESET_ORIGINAL_RAW = 'original_raw';

    public const PRESET_ORIGINAL_BANNER = 'original_banner';

    public const PRESET_CLEAN_CATALOG = 'clean_catalog';

    public const PRESET_HERO_STUDIO = 'hero_studio';

    public const PRESET_KULINER_LIFESTYLE = 'kuliner_lifestyle';

    public const PRESET_LOKAL_KERAJINAN = 'lokal_kerajinan';

    public const PRESET_FLAT_LAY = 'flat_lay';

    /**
     * Dropdown options for the Kecamatan Blasting UI.
     *
     * @return array<string, string>
     */
    public static function presetOptions(): array
    {
        return [
            self::PRESET_ORIGINAL_BANNER => 'Foto Asli + Banner Promosi (Rekomendasi — Cepat & Akurat)',
            self::PRESET_ORIGINAL_RAW => 'Gambar Asli Polos (Sudah Diedit / Desain Sendiri)',
        ];
    }

    public static function presetLabel(string $preset): string
    {
        return self::presetOptions()[$preset] ?? $preset;
    }

    /**
     * Resolve "auto" into the most flattering commercial preset for the product category.
     */
    public function resolvePreset(string $requestedPreset, Umkm $umkm, ?UmkmProduct $product = null): string
    {
        if ($requestedPreset === self::PRESET_ORIGINAL_RAW) {
            return self::PRESET_ORIGINAL_RAW;
        }

        // Always default to crisp original photo + clean promo banner (never unstable free Pollinations).
        return self::PRESET_ORIGINAL_BANNER;
    }

    /**
     * Build the English commercial studio prompt for Image-to-Image editing.
     */
    public function buildPrompt(string $preset, string $productName): string
    {
        $cleanName = trim(preg_replace('/[^\p{L}\p{N}\s\-]/u', '', $productName)) ?: 'Indonesian local product';

        return match ($preset) {
            self::PRESET_CLEAN_CATALOG => "Commercial e-commerce product photo of {$cleanName}, keep exact original packaging, shape, colors, and label text untouched, centered on a clean pure white studio surface, soft natural contact shadow underneath, diffused softbox lighting, sharp focus, 85mm lens, photorealistic, no extra text.",
            self::PRESET_HERO_STUDIO => "Ultra-clean studio hero shot of {$cleanName} resting on a smooth geometric stone pedestal, preserve original branding and proportions, soft pastel beige background, directional left studio lighting, crisp highlights, shallow depth of field, luxury campaign photography, 4K realistic, no extra text.",
            self::PRESET_KULINER_LIFESTYLE => "Editorial food photography of {$cleanName} on a warm wooden table, keep exact original product and packaging intact, natural morning window light, subtle warm ambiance, fresh supporting culinary accents softly blurred in the background, authentic Indonesian cafe vibe, shot on 50mm f/2.2, appetizing colors, no watermarks, no extra text.",
            self::PRESET_LOKAL_KERAJINAN => "Product showcase of {$cleanName} styled with subtle Indonesian artisan accents, keep exact original product and packaging untouched, woven rattan tray and natural linen fabric, warm golden sunlight, earthy tones, sharp material texture, documentary commercial style, realistic shadows, no extra text.",
            self::PRESET_FLAT_LAY => "Overhead flat lay product photography of {$cleanName}, keep exact original packaging and colors intact, arranged neatly with minimalist props and clean negative space at the bottom for promotional text, balanced studio lighting, vibrant yet natural color grading, crisp edges, high-converting social media ad aesthetic, no extra text.",
            default => "Commercial studio product photography of {$cleanName}, keep exact original product and packaging untouched, warm natural lighting, sharp focus, clean background, no extra text.",
        };
    }

    /**
     * Enhance a product photo using free cloud Image-to-Image (Pollinations FLUX.1 Kontext)
     * with zero VPS GPU overhead and automatic graceful fallback to local photo.
     *
     * @return array{path: ?string, engine: string, preset: string}
     */
    public function prepareProductImage(
        ?string $sourcePath,
        ?string $sourceRelPath,
        Umkm $umkm,
        ?UmkmProduct $product,
        int $campaignId,
        string $requestedPreset = self::PRESET_AUTO
    ): array {
        $resolvedPreset = $this->resolvePreset($requestedPreset, $umkm, $product);

        if (! $sourcePath || ! is_file($sourcePath)) {
            return [
                'path' => null,
                'engine' => 'no_photo',
                'preset' => $resolvedPreset,
            ];
        }

        if (in_array($resolvedPreset, [self::PRESET_ORIGINAL_RAW, self::PRESET_ORIGINAL_BANNER], true)) {
            return [
                'path' => $sourcePath,
                'engine' => 'original',
                'preset' => $resolvedPreset,
            ];
        }

        // Build public HTTPS image URL so Pollinations FLUX.1 Kontext can fetch the original product photo
        $publicImageUrl = $this->buildPublicStorageUrl($sourceRelPath);
        if (! $publicImageUrl) {
            return [
                'path' => $sourcePath,
                'engine' => 'local_enhanced',
                'preset' => $resolvedPreset,
            ];
        }

        $productName = (string) ($product?->nama_produk ?: $umkm->nama_usaha);
        $prompt = $this->buildPrompt($resolvedPreset, $productName);

        $aiSavedPath = $this->callPollinationsKontext($prompt, $publicImageUrl, $campaignId);
        if ($aiSavedPath !== null) {
            return [
                'path' => $aiSavedPath,
                'engine' => 'ai_pollinations_kontext',
                'preset' => $resolvedPreset,
            ];
        }

        return [
            'path' => $sourcePath,
            'engine' => 'local_enhanced',
            'preset' => $resolvedPreset,
        ];
    }

    protected function buildPublicStorageUrl(?string $relPath): ?string
    {
        if (! $relPath) {
            return null;
        }
        $profile = AppProfile::first();
        $base = rtrim((string) ($profile?->public_url ?: config('app.url')), '/');
        if ($base === '' || str_contains($base, 'localhost') || str_contains($base, '127.0.0.1')) {
            return null;
        }

        return $base.'/storage/'.ltrim($relPath, '/');
    }

    protected function callPollinationsKontext(string $prompt, string $sourceImageUrl, int $campaignId): ?string
    {
        try {
            $encodedPrompt = rawurlencode($prompt);
            $seed = random_int(1000, 999999);
            $endpoint = "https://image.pollinations.ai/prompt/{$encodedPrompt}";

            $resp = Http::timeout(28)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withHeaders(['User-Agent' => 'BesukSAE-UmkmStudio/1.0'])
                ->get($endpoint, [
                    'model' => 'kontext',
                    'image' => $sourceImageUrl,
                    'width' => 1024,
                    'height' => 1024,
                    'nologo' => 'true',
                    'seed' => $seed,
                ]);

            if (! $resp->successful()) {
                Log::info('[UmkmPhotoStudio] Pollinations Kontext non-200, falling back to local enhanced', [
                    'status' => $resp->status(),
                    'campaign_id' => $campaignId,
                ]);

                return null;
            }

            $bytes = $resp->body();
            if (strlen($bytes) < 12000) {
                Log::info('[UmkmPhotoStudio] Pollinations response too small, falling back', [
                    'bytes' => strlen($bytes),
                ]);

                return null;
            }

            $info = @getimagesizefromstring($bytes);
            if (! $info || ($info[0] ?? 0) < 400 || ($info[1] ?? 0) < 400) {
                Log::info('[UmkmPhotoStudio] Pollinations response is not a valid image, falling back');

                return null;
            }

            $rel = "umkm_blasts/{$campaignId}/ai_studio.jpg";
            Storage::disk('public')->makeDirectory("umkm_blasts/{$campaignId}");
            Storage::disk('public')->put($rel, $bytes);

            return Storage::disk('public')->path($rel);
        } catch (\Throwable $e) {
            Log::info('[UmkmPhotoStudio] Pollinations Kontext exception, falling back to local enhanced', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
