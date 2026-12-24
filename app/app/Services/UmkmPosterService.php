<?php

namespace App\Services;

use App\Models\Umkm;
use App\Models\UmkmProduct;
use Illuminate\Support\Facades\Storage;

class UmkmPosterService
{
    public function __construct(
        protected UmkmPhotoStudioService $photoStudio
    ) {}

    protected function resolveFontPath(string $weight = 'bold'): ?string
    {
        $candidates = match ($weight) {
            'bold' => [
                app_path('Services/Fonts/PlusJakartaSans-Bold.ttf'),
                resource_path('fonts/PlusJakartaSans-Bold.ttf'),
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf',
            ],
            'semibold' => [
                app_path('Services/Fonts/PlusJakartaSans-SemiBold.ttf'),
                app_path('Services/Fonts/PlusJakartaSans-Bold.ttf'),
                resource_path('fonts/PlusJakartaSans-SemiBold.ttf'),
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            ],
            default => [
                app_path('Services/Fonts/PlusJakartaSans-Medium.ttf'),
                resource_path('fonts/PlusJakartaSans-Medium.ttf'),
                '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
                '/usr/share/fonts/truetype/ubuntu/Ubuntu-M.ttf',
            ],
        };

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Generate 1:1 (1080x1080 FB/IG) and 9:16 (1080x1920 TikTok/Story) commercial banners
     * via free AI Photo Studio + local bundled Plus Jakarta Sans TTF (~8 MB RAM).
     *
     * @return array{square: string, vertical: string, preset: string, image_engine: string}
     */
    public function generatePosters(
        Umkm $umkm,
        ?UmkmProduct $product,
        int $campaignId,
        string $requestedPreset = UmkmPhotoStudioService::PRESET_AUTO
    ): array {
        $dir = "umkm_blasts/{$campaignId}";
        Storage::disk('public')->makeDirectory($dir);

        $squareRel = "{$dir}/poster_square.jpg";
        $verticalRel = "{$dir}/poster_vertical.jpg";

        [$sourcePath, $sourceRel] = $this->resolveSourceImage($umkm, $product);

        $prepared = $this->photoStudio->prepareProductImage(
            $sourcePath,
            $sourceRel,
            $umkm,
            $product,
            $campaignId,
            $requestedPreset
        );

        $effectivePath = $prepared['path'];
        $preset = $prepared['preset'];
        $engine = $prepared['engine'];

        $rawRegion = trim((string) (appProfile()?->region_name ?: 'Besuk'));
        $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion)) ?: 'Besuk';
        $cleanDesa = trim((string) preg_replace('/^desa\s+/iu', '', (string) ($umkm->desa ?: $region)));

        $category = $this->resolveDisplayCategory($umkm, $product);
        $rawDesc = trim((string) ($product?->deskripsi ?: $umkm->deskripsi ?: ''));
        $tagline = $rawDesc !== '' ? mb_substr(preg_replace('/\s+/', ' ', $rawDesc), 0, 72) : '';

        $data = [
            'title' => (string) ($product?->nama_produk ?: $umkm->nama_usaha),
            'store' => (string) $umkm->nama_usaha,
            'tagline' => $tagline,
            'category' => $category,
            'desa_short' => 'DESA '.mb_strtoupper($cleanDesa),
            'desa' => 'Desa '.$cleanDesa.', Kec. '.$region,
            'region' => $region,
            'price' => $this->formatPrice($product),
            'wa' => (string) ($umkm->no_wa ?: '-'),
            'polish_local' => ($engine === 'local_enhanced'),
        ];

        $squareOut = Storage::disk('public')->path($squareRel);
        $verticalOut = Storage::disk('public')->path($verticalRel);

        if ($preset === UmkmPhotoStudioService::PRESET_ORIGINAL_RAW && $effectivePath && is_file($effectivePath)) {
            $this->renderRawFitCanvas(1080, 1080, $effectivePath, $squareOut);
            $this->renderRawFitCanvas(1080, 1920, $effectivePath, $verticalOut);
        } else {
            $this->renderEditorialBanner(1080, 1080, $effectivePath, $data, $squareOut, false);
            $this->renderEditorialBanner(1080, 1920, $effectivePath, $data, $verticalOut, true);
        }

        return [
            'square' => $squareRel,
            'vertical' => $verticalRel,
            'preset' => $preset,
            'image_engine' => $engine,
        ];
    }

    /**
     * Render user's already-edited image/poster cleanly without any text overlay or AI alteration.
     */
    protected function renderRawFitCanvas(int $w, int $h, string $sourcePath, string $outPath): void
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $bgDark = imagecolorallocate($img, 15, 23, 42);
        imagefilledrectangle($img, 0, 0, $w, $h, $bgDark);

        $src = $this->loadNormalizedImage($sourcePath, false);
        if ($src) {
            $sw = imagesx($src);
            $sh = imagesy($src);
            $srcRatio = $sw / max(1, $sh);
            $dstRatio = $w / max(1, $h);

            // If aspect ratio is close (within 30%), cover-crop cleanly; otherwise contain-fit over blurred backdrop
            if (abs($srcRatio - $dstRatio) / max(0.01, $dstRatio) <= 0.32) {
                $this->drawCoverImage($img, $src, 0, 0, $w, $h);
            } else {
                // Soft blurred dark backdrop from the same image
                $this->drawCoverImage($img, $src, 0, 0, $w, $h);
                for ($b = 0; $b < 14; $b++) {
                    @imagefilter($img, IMG_FILTER_GAUSSIAN_BLUR);
                }
                $dim = imagecolorallocatealpha($img, 10, 18, 28, 72);
                imagefilledrectangle($img, 0, 0, $w, $h, $dim);

                // Contain-fit user's edited artwork so zero text/edges are cropped off
                $pad = 24;
                $maxW = $w - ($pad * 2);
                $maxH = $h - ($pad * 2);
                if ($srcRatio > ($maxW / $maxH)) {
                    $dw = $maxW;
                    $dh = (int) round($maxW / $srcRatio);
                } else {
                    $dh = $maxH;
                    $dw = (int) round($maxH * $srcRatio);
                }
                $dx = (int) round(($w - $dw) / 2);
                $dy = (int) round(($h - $dh) / 2);
                imagecopyresampled($img, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);
            }
            imagedestroy($src);
        }

        imagejpeg($img, $outPath, 92);
        imagedestroy($img);
    }

    /**
     * Render full-bleed commercial editorial banner with smooth bottom scrim,
     * floating category+village pill, bold Plus Jakarta Sans typography, and amber price badge.
     */
    protected function renderEditorialBanner(int $w, int $h, ?string $sourcePath, array $data, string $outPath, bool $isVertical): void
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $civicTeal = imagecolorallocate($img, 15, 92, 77);       // #0f5c4d
        $civicDark = imagecolorallocate($img, 10, 42, 36);       // #0a2a24
        $white = imagecolorallocate($img, 255, 255, 255);
        $softLight = imagecolorallocate($img, 226, 232, 240);    // #e2e8f0
        $mintText = imagecolorallocate($img, 167, 243, 208);     // #a7f3d0
        $amberBg = imagecolorallocate($img, 245, 158, 11);       // #f59e0b
        $inkDark = imagecolorallocate($img, 15, 23, 42);         // #0f172a
        $pillBg = imagecolorallocatealpha($img, 15, 92, 77, 18); // translucent civic teal
        $pillBorder = imagecolorallocatealpha($img, 255, 255, 255, 85);
        $shadowText = imagecolorallocatealpha($img, 0, 0, 0, 65);
        $lineSoft = imagecolorallocatealpha($img, 255, 255, 255, 92);

        // 1. Full-bleed background photo (or sleek civic gradient fallback if no photo)
        $src = ($sourcePath && is_file($sourcePath))
            ? $this->loadNormalizedImage($sourcePath, (bool) ($data['polish_local'] ?? false))
            : null;

        if ($src) {
            $this->drawCoverImage($img, $src, 0, 0, $w, $h);
            imagedestroy($src);
        } else {
            imagefilledrectangle($img, 0, 0, $w, $h, $civicDark);
            $this->drawVerticalGradient($img, 0, $h, [15, 92, 77], [10, 32, 28], 0, 0);
            $this->drawText($img, $isVertical ? 54 : 44, 0, 0, $mintText, mb_strtoupper($data['category']), 'bold', true, $w, (int) ($h * 0.36));
            $this->drawText($img, $isVertical ? 32 : 26, 0, 0, $white, 'PRODUK UMKM LOKAL', 'semibold', true, $w, (int) ($h * 0.43));
        }

        // 2. Subtle top scrim so top badge always reads cleanly
        $topScrimH = $isVertical ? 220 : 160;
        for ($yy = 0; $yy < $topScrimH; $yy++) {
            $t = $yy / max(1, $topScrimH);
            $alpha = (int) round(68 + ($t * 59)); // 68 -> 127 (transparent)
            $c = imagecolorallocatealpha($img, 8, 24, 21, min(127, max(0, $alpha)));
            imageline($img, 0, $yy, $w, $yy, $c);
        }

        // 3. Smooth bottom editorial scrim (protects product in upper/middle frame, high contrast text below)
        $scrimStart = (int) round($h * ($isVertical ? 0.50 : 0.46));
        $scrimSpan = $h - $scrimStart;
        for ($yy = $scrimStart; $yy < $h; $yy++) {
            $t = ($yy - $scrimStart) / max(1, $scrimSpan);
            // Smooth ease-in curve: transparent -> rich dark civic slate (#091e1a ~92% opaque)
            $curve = pow($t, 1.35);
            $alpha = (int) round(127 - ($curve * 114)); // 127 -> 13
            $c = imagecolorallocatealpha($img, 9, 28, 25, min(127, max(10, $alpha)));
            imageline($img, 0, $yy, $w, $yy, $c);
        }

        // 4. Top accent bar + floating category & village pill
        imagefilledrectangle($img, 0, 0, $w, 10, $amberBg);

        $padX = 60;
        $badgeText = mb_strtoupper($data['category']).'  |  '.$data['desa_short'];
        $badgeFontSize = $isVertical ? 23 : 20;
        $badgeBox = $this->measureText($badgeFontSize, $badgeText, 'semibold');
        $pillW = min($w - ($padX * 2), $badgeBox['w'] + 48);
        $pillH = $isVertical ? 56 : 48;
        $pillY = $isVertical ? 58 : 44;

        $this->drawRoundedRect($img, $padX, $pillY, $padX + $pillW, $pillY + $pillH, (int) ($pillH / 2), $pillBg);
        $this->drawRoundedRectOutline($img, $padX, $pillY, $padX + $pillW, $pillY + $pillH, (int) ($pillH / 2), $pillBorder);
        $this->drawText(
            $img,
            $badgeFontSize,
            $padX + 24,
            $pillY + (int) round(($pillH + $badgeBox['h']) / 2) - 2,
            $white,
            $badgeText,
            'semibold'
        );

        // 5. Bottom typography block (computed bottom-up so layout never clips)
        $footerY = $h - ($isVertical ? 64 : 42);
        $contactY = $footerY - ($isVertical ? 54 : 42);
        $dividerY = $contactY - ($isVertical ? 48 : 38);

        // Footer civic branding
        $this->drawText(
            $img,
            $isVertical ? 22 : 18,
            $padX,
            $footerY,
            $softLight,
            'Dukung Ekonomi Warga Lokal  |  Portal UMKM Kec. '.$data['region'],
            'regular'
        );

        // Contact / CTA line
        $hasPromoWa = ! empty($data['wa']) && $data['wa'] !== '-';
        $contactLine = (! $isVertical && $hasPromoWa)
            ? 'Pesan WA: '.$data['wa'].'  |  '.$data['desa']
            : 'Info & Pesan: kecamatanbesuk.web.id';
        $this->drawText(
            $img,
            $isVertical ? 28 : 23,
            $padX,
            $contactY,
            $mintText,
            $contactLine,
            'semibold'
        );

        // Subtle divider
        imageline($img, $padX, $dividerY, $w - $padX, $dividerY, $lineSoft);

        $cursorY = $dividerY - ($isVertical ? 36 : 26);

        // Price pill (standout amber badge)
        if (! empty($data['price'])) {
            $priceSize = $isVertical ? 42 : 36;
            $pBox = $this->measureText($priceSize, $data['price'], 'bold');
            $pPadX = 28;
            $pPillW = min($w - ($padX * 2), $pBox['w'] + ($pPadX * 2));
            $pPillH = $isVertical ? 76 : 64;
            $pTop = $cursorY - $pPillH;

            $this->drawRoundedRect($img, $padX, $pTop, $padX + $pPillW, $cursorY, 16, $amberBg);
            $this->drawText(
                $img,
                $priceSize,
                $padX + $pPadX,
                $pTop + (int) round(($pPillH + $pBox['h']) / 2) - 3,
                $inkDark,
                $data['price'],
                'bold'
            );
            $cursorY = $pTop - ($isVertical ? 32 : 24);
        }

        // Tagline / Store line
        $subText = ($data['store'] !== '' && mb_strtolower($data['store']) !== mb_strtolower($data['title']))
            ? $data['store'].($data['tagline'] !== '' ? ' — '.$data['tagline'] : '')
            : $data['tagline'];

        if ($subText !== '') {
            $subLines = $this->wrapText($subText, $isVertical ? 38 : 44, 2);
            $subSize = $isVertical ? 28 : 23;
            $subStep = $isVertical ? 40 : 33;
            for ($i = count($subLines) - 1; $i >= 0; $i--) {
                $this->drawText($img, $subSize, $padX, $cursorY, $softLight, $subLines[$i], 'regular');
                $cursorY -= $subStep;
            }
            $cursorY -= ($isVertical ? 14 : 10);
        }

        // Main Product Title (large crisp bold with drop shadow)
        $titleSize = $isVertical ? 60 : 52;
        $titleStep = $isVertical ? 78 : 66;
        $titleLines = $this->wrapText($data['title'], $isVertical ? 19 : 22, 2);
        for ($i = count($titleLines) - 1; $i >= 0; $i--) {
            // Soft shadow
            $this->drawText($img, $titleSize, $padX + 2, $cursorY + 3, $shadowText, $titleLines[$i], 'bold');
            $this->drawText($img, $titleSize, $padX, $cursorY, $white, $titleLines[$i], 'bold');
            $cursorY -= $titleStep;
        }

        imagejpeg($img, $outPath, 90);
        imagedestroy($img);
    }

    protected function resolveSourceImage(Umkm $umkm, ?UmkmProduct $product): array
    {
        $candidates = array_filter([
            $product?->foto_produk,
            $umkm->foto_usaha,
        ]);

        foreach ($candidates as $rel) {
            if (Storage::disk('public')->exists($rel)) {
                return [Storage::disk('public')->path($rel), $rel];
            }
            $direct = public_path('storage/'.$rel);
            if (is_file($direct)) {
                return [$direct, $rel];
            }
        }

        return [null, null];
    }

    protected function resolveDisplayCategory(Umkm $umkm, ?UmkmProduct $product): string
    {
        $raw = trim((string) ($umkm->jenis_usaha ?: ''));
        if ($raw !== '' && mb_strtolower($raw) !== 'lainnya') {
            return $raw;
        }

        $haystack = mb_strtolower(($product?->nama_produk ?? '').' '.($product?->deskripsi ?? '').' '.($umkm->nama_usaha ?? ''));
        if (preg_match('/cangkarok|kerupuk|kripik|kue|roti|kopi|sambal|nasi|gorengan|lontong|soto|ayam|ikan|peyek|jamu|cemilan|camilan|jajanan|gurih|renyah|pedas|rengginang|opak|tape|madu/iu', $haystack)) {
            return 'Kuliner';
        }
        if (preg_match('/batik|anyaman|rotan|kerajinan|tenun|kayu|rajut|souvenir/iu', $haystack)) {
            return 'Kerajinan';
        }

        return 'UMKM Lokal';
    }

    protected function loadNormalizedImage(string $path, bool $polishLocal = false)
    {
        $bytes = @file_get_contents($path);
        if (! $bytes) {
            return null;
        }
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }

        // Fix phone EXIF rotation on JPEGs
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $rotated = match ($orientation) {
                3 => @imagerotate($src, 180, 0),
                6 => @imagerotate($src, -90, 0),
                8 => @imagerotate($src, 90, 0),
                default => null,
            };
            if ($rotated) {
                imagedestroy($src);
                $src = $rotated;
            }
        }

        if ($polishLocal) {
            @imagefilter($src, IMG_FILTER_CONTRAST, -6);
            @imagefilter($src, IMG_FILTER_BRIGHTNESS, 4);
        }

        return $src;
    }

    protected function drawCoverImage($dst, $src, int $dx, int $dy, int $dw, int $dh): void
    {
        $sw = imagesx($src);
        $sh = imagesy($src);
        $srcRatio = $sw / max(1, $sh);
        $dstRatio = $dw / max(1, $dh);

        if ($srcRatio > $dstRatio) {
            $cropH = $sh;
            $cropW = (int) round($sh * $dstRatio);
            $sx = (int) round(($sw - $cropW) / 2);
            $sy = 0;
        } else {
            $cropW = $sw;
            $cropH = (int) round($sw / $dstRatio);
            $sx = 0;
            $sy = (int) round(($sh - $cropH) / 2);
        }

        imagecopyresampled($dst, $src, $dx, $dy, $sx, $sy, $dw, $dh, $cropW, $cropH);
    }

    protected function drawVerticalGradient($img, int $yStart, int $yEnd, array $rgbStart, array $rgbEnd, int $alphaStart = 0, int $alphaEnd = 0): void
    {
        $w = imagesx($img);
        $span = max(1, $yEnd - $yStart);
        for ($y = $yStart; $y < $yEnd; $y++) {
            $t = ($y - $yStart) / $span;
            $r = (int) round($rgbStart[0] + ($rgbEnd[0] - $rgbStart[0]) * $t);
            $g = (int) round($rgbStart[1] + ($rgbEnd[1] - $rgbStart[1]) * $t);
            $b = (int) round($rgbStart[2] + ($rgbEnd[2] - $rgbStart[2]) * $t);
            $a = (int) round($alphaStart + ($alphaEnd - $alphaStart) * $t);
            $c = imagecolorallocatealpha($img, $r, $g, $b, min(127, max(0, $a)));
            imageline($img, 0, $y, $w, $y, $c);
        }
    }

    protected function drawRoundedRect($img, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
    {
        $r = max(0, min($radius, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2)));
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        if ($r > 0) {
            imagefilledellipse($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
            imagefilledellipse($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
            imagefilledellipse($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
            imagefilledellipse($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
        }
    }

    protected function drawRoundedRectOutline($img, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
    {
        $r = max(0, min($radius, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2)));
        imageline($img, $x1 + $r, $y1, $x2 - $r, $y1, $color);
        imageline($img, $x1 + $r, $y2, $x2 - $r, $y2, $color);
        imageline($img, $x1, $y1 + $r, $x1, $y2 - $r, $color);
        imageline($img, $x2, $y1 + $r, $x2, $y2 - $r, $color);
        if ($r > 0) {
            imagearc($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, 180, 270, $color);
            imagearc($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, 270, 360, $color);
            imagearc($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, 90, 180, $color);
            imagearc($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, 0, 90, $color);
        }
    }

    protected function measureText(int $size, string $text, string $weight = 'bold'): array
    {
        $font = $this->resolveFontPath($weight);
        if ($font) {
            $box = imagettfbbox($size, 0, $font, $text);

            return [
                'w' => abs($box[2] - $box[0]),
                'h' => abs($box[7] - $box[1]),
            ];
        }

        return ['w' => strlen($text) * 9, 'h' => 16];
    }

    protected function formatPrice(?UmkmProduct $product): string
    {
        if (! $product) {
            return '';
        }
        $num = $product->discount_price ?: $product->harga;
        if (! $num || (float) $num <= 0) {
            return '';
        }

        return 'Rp '.number_format((float) $num, 0, ',', '.');
    }

    protected function drawText($img, int $size, int $x, int $y, int $color, string $text, string $weight = 'bold', bool $centered = false, int $canvasW = 1080, int $centerY = 0): void
    {
        $font = $this->resolveFontPath($weight);
        if ($font) {
            if ($centered) {
                $box = imagettfbbox($size, 0, $font, $text);
                $tw = abs($box[2] - $box[0]);
                $x = (int) round(($canvasW - $tw) / 2);
                $y = $centerY;
            }
            imagettftext($img, $size, 0, $x, $y, $color, $font, $text);
        } else {
            imagestring($img, 5, max(10, $x), max(10, $y - 16), $text, $color);
        }
    }

    protected function wrapText(string $text, int $maxChars, int $maxLines): array
    {
        $wrapped = wordwrap(trim($text), $maxChars, "\n", true);
        $lines = explode("\n", $wrapped);
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = mb_substr($lines[$maxLines - 1], 0, max(3, $maxChars - 3)).'...';
        }

        return $lines;
    }
}
