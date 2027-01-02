<?php

namespace App\Services;

use App\Models\Desa;
use App\Models\Umkm;
use App\Models\UmkmProduct;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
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
                '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf',
            ],
            'semibold' => [
                app_path('Services/Fonts/PlusJakartaSans-SemiBold.ttf'),
                app_path('Services/Fonts/PlusJakartaSans-Bold.ttf'),
                resource_path('fonts/PlusJakartaSans-SemiBold.ttf'),
                '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            ],
            default => [
                app_path('Services/Fonts/PlusJakartaSans-Medium.ttf'),
                resource_path('fonts/PlusJakartaSans-Medium.ttf'),
                '/usr/share/fonts/dejavu/DejaVuSans.ttf',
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
     * Prepare clean 1:1 (1080x1080 FB/IG) and 9:16 (1080x1920 TikTok/Reels) product photos
     * with EXIF auto-orientation and soft-blur ambient fill (zero rigid PHP GD text banners).
     * Returns null paths when the UMKM has no photo yet (no ugly green placeholder box).
     *
     * @return array{square: ?string, vertical: ?string, preset: string, image_engine: string}
     */
    public function generatePosters(
        Umkm $umkm,
        ?UmkmProduct $product,
        int $campaignId,
        string $requestedPreset = UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
        ?string $customSourcePath = null
    ): array {
        $dir = "umkm_blasts/{$campaignId}";
        Storage::disk('public')->makeDirectory($dir);

        $squareRel = "{$dir}/poster_square.jpg";
        $verticalRel = "{$dir}/poster_vertical.jpg";

        if ($customSourcePath && is_file($customSourcePath)) {
            $effectivePath = $customSourcePath;
            $engine = 'custom_upload';
        } else {
            [$sourcePath, $sourceRel] = $this->resolveSourceImage($umkm, $product);
            $prepared = $this->photoStudio->prepareProductImage(
                $sourcePath,
                $sourceRel,
                $umkm,
                $product,
                $campaignId,
                UmkmPhotoStudioService::PRESET_ORIGINAL_RAW
            );
            $effectivePath = $prepared['path'];
            $engine = $prepared['engine'];
        }

        if (! $effectivePath || ! is_file($effectivePath)) {
            $serviceContext = trim((string) ($product?->nama_produk ?? '').' '.(string) $umkm->nama_usaha);
            if (Umkm::isServiceCategory($umkm->jenis_usaha, $serviceContext)) {
                $squareOut = Storage::disk('public')->path($squareRel);
                $verticalOut = Storage::disk('public')->path($verticalRel);

                $this->renderServiceEditorialCard(1080, 1080, $umkm, $product, $squareOut);
                $this->renderServiceEditorialCard(1080, 1920, $umkm, $product, $verticalOut);

                return [
                    'square' => $squareRel,
                    'vertical' => $verticalRel,
                    'preset' => 'service_editorial_card',
                    'image_engine' => 'service_editorial_card',
                ];
            }

            return [
                'square' => null,
                'vertical' => null,
                'preset' => UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
                'image_engine' => 'no_photo',
            ];
        }

        $squareOut = Storage::disk('public')->path($squareRel);
        $verticalOut = Storage::disk('public')->path($verticalRel);

        $this->renderCleanPhotoCanvas(1080, 1080, $effectivePath, $squareOut, true);
        $this->renderCleanPhotoCanvas(1080, 1920, $effectivePath, $verticalOut, false);

        return [
            'square' => $squareRel,
            'vertical' => $verticalRel,
            'preset' => UmkmPhotoStudioService::PRESET_ORIGINAL_RAW,
            'image_engine' => $engine,
        ];
    }

    /**
     * Generate 2-5 clean 1080x1080 JPEG slides (zero text banners) for Instagram Carousel & TikTok Photo Mode.
     *
     * @param  array<int, string>  $sourceAbsPaths
     * @return array<int, string> Relative paths on `public` disk
     */
    public function generateCleanPhotoSlides(array $sourceAbsPaths, int $campaignId): array
    {
        $valid = array_values(array_slice(
            array_filter($sourceAbsPaths, fn ($p) => is_string($p) && $p !== '' && is_file($p)),
            0,
            5
        ));

        if (count($valid) < 2) {
            return [];
        }

        $dir = "umkm_blasts/{$campaignId}";
        Storage::disk('public')->makeDirectory($dir);

        $slides = [];
        foreach ($valid as $idx => $absPath) {
            $rel = "{$dir}/clean_slide_".($idx + 1).'.jpg';
            $out = Storage::disk('public')->path($rel);
            $this->renderCleanPhotoCanvas(1080, 1080, $absPath, $out, true);
            if (is_file($out) && filesize($out) > 512) {
                $slides[] = $rel;
            }
        }

        return count($slides) >= 2 ? $slides : [];
    }

    /**
     * Render a clean product photo (EXIF auto-oriented, JPEG q92) without any text banner.
     * - Square (1:1): clean full-bleed center fit over soft blurred ambient edges if non-square.
     * - Vertical (9:16): product centered intact over soft Gaussian-blurred ambient backdrop (Instagram Story style).
     */
    protected function renderCleanPhotoCanvas(int $w, int $h, string $sourcePath, string $outPath, bool $preferCover): void
    {
        $bytes = @file_get_contents($sourcePath);
        $src = $bytes ? @imagecreatefromstring($bytes) : false;
        if (! $src) {
            return;
        }

        // Auto-orient EXIF for mobile JPEG uploads
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($sourcePath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $rotated = match ($orientation) {
                3 => imagerotate($src, 180, 0),
                6 => imagerotate($src, -90, 0),
                8 => imagerotate($src, 90, 0),
                default => false,
            };
            if ($rotated !== false) {
                imagedestroy($src);
                $src = $rotated;
            }
        }

        $sw = imagesx($src);
        $sh = imagesy($src);

        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, true);

        // 1. Soft Gaussian-blurred ambient background from the photo itself (zero black bars, zero rigid banners)
        $bgSmallW = max(32, (int) round($w / 12));
        $bgSmallH = max(32, (int) round($h / 12));
        $bgSmall = imagecreatetruecolor($bgSmallW, $bgSmallH);
        $coverScaleBg = max($bgSmallW / max(1, $sw), $bgSmallH / max(1, $sh));
        $bgW = (int) round($sw * $coverScaleBg);
        $bgH = (int) round($sh * $coverScaleBg);
        $bgX = (int) round(($bgSmallW - $bgW) / 2);
        $bgY = (int) round(($bgSmallH - $bgH) / 2);
        imagecopyresampled($bgSmall, $src, $bgX, $bgY, 0, 0, $bgW, $bgH, $sw, $sh);
        for ($b = 0; $b < 6; $b++) {
            @imagefilter($bgSmall, IMG_FILTER_GAUSSIAN_BLUR);
        }
        @imagefilter($bgSmall, IMG_FILTER_BRIGHTNESS, -12);
        imagecopyresampled($canvas, $bgSmall, 0, 0, 0, 0, $w, $h, $bgSmallW, $bgSmallH);
        imagedestroy($bgSmall);

        // 2. Main product image crisp & centered
        $ratio = $sw / max(1, $sh);
        $targetRatio = $w / max(1, $h);
        if ($preferCover && abs($ratio - $targetRatio) <= 0.35) {
            // Nearly matching aspect ratio -> crisp full-bleed center crop
            $scale = max($w / max(1, $sw), $h / max(1, $sh));
        } else {
            // Keep entire product packaging 100% intact (contain)
            $scale = min($w / max(1, $sw), $h / max(1, $sh));
        }
        $dw = (int) round($sw * $scale);
        $dh = (int) round($sh * $scale);
        $dx = (int) round(($w - $dw) / 2);
        $dy = (int) round(($h - $dh) / 2);

        imagecopyresampled($canvas, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);

        imagejpeg($canvas, $outPath, 92);
        imagedestroy($src);
        imagedestroy($canvas);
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
        $publicHost = parse_url((string) app(ApplicationProfileService::class)->getPublicUrl(), PHP_URL_HOST) ?: 'Portal UMKM '.$data['region'];
        $contactLine = (! $isVertical && $hasPromoWa)
            ? 'Pesan WA: '.$data['wa'].'  |  '.$data['desa']
            : 'Info & Pesan: '.$publicHost;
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

    /**
     * F3: Generate 3-slide 4:5 (1080x1350) Carousel for Instagram Carousel & TikTok Photo Mode.
     * Slide 1: Visual Hook | Slide 2: Detail & Price | Slide 3: QR Smart Link, WA & Save/Share CTA.
     *
     * @return array<int, string> Relative paths on `public` disk
     */
    public function generateCarouselSlides(
        Umkm $umkm,
        ?UmkmProduct $product,
        int $campaignId,
        string $smartUrl
    ): array {
        $dir = "umkm_blasts/{$campaignId}";
        Storage::disk('public')->makeDirectory($dir);

        [$sourcePath] = $this->resolveSourceImage($umkm, $product);
        $region = appProfile()->short_region_name;
        $cleanDesa = trim((string) preg_replace('/^desa\s+/iu', '', (string) ($umkm->desa ?: $region)));
        $title = (string) ($product?->nama_produk ?: $umkm->nama_usaha);
        $store = (string) $umkm->nama_usaha;
        $category = $this->resolveDisplayCategory($umkm, $product);
        $price = $this->formatPrice($product) ?: 'Tanya Harga via WA';
        $desc = trim((string) ($product?->deskripsi ?: $umkm->deskripsi ?: "Produk lokal buatan warga Desa {$cleanDesa}, Kecamatan {$region}."));
        $wa = trim((string) ($umkm->no_wa ?: '-'));

        $s1Rel = "{$dir}/carousel_1.jpg";
        $s2Rel = "{$dir}/carousel_2.jpg";
        $s3Rel = "{$dir}/carousel_3.jpg";

        $this->renderCarouselSlide1(Storage::disk('public')->path($s1Rel), $sourcePath, $title, $cleanDesa, $region, $category);
        $this->renderCarouselSlide2(Storage::disk('public')->path($s2Rel), $sourcePath, $title, $store, $price, $cleanDesa, $desc);
        $this->renderCarouselSlide3(Storage::disk('public')->path($s3Rel), $title, $store, $cleanDesa, $region, $wa, $smartUrl);

        return [$s1Rel, $s2Rel, $s3Rel];
    }

    /**
     * F4: Generate Weekly Compilation Carousel (Cover + up to 3 UMKM slides from distinct villages).
     *
     * @param  array<int, array{umkm: Umkm, product: ?UmkmProduct, smart_url: string}>  $items
     * @return array{slides: array<int, string>, square: string, vertical: string}
     */
    public function generateCompilationSlides(array $items, int $campaignId, string $region): array
    {
        $dir = "umkm_blasts/{$campaignId}";
        Storage::disk('public')->makeDirectory($dir);

        $slides = [];
        $coverRel = "{$dir}/compilation_cover.jpg";
        $desas = array_values(array_unique(array_filter(array_map(
            fn ($it) => trim((string) preg_replace('/^desa\s+/iu', '', (string) ($it['umkm']->desa ?: ''))),
            $items
        ))));
        $this->renderCompilationCover(Storage::disk('public')->path($coverRel), count($items), $region, $desas);
        $slides[] = $coverRel;

        foreach (array_values($items) as $idx => $item) {
            $num = $idx + 1;
            $rel = "{$dir}/compilation_{$num}.jpg";
            $umkm = $item['umkm'];
            $product = $item['product'];
            [$srcPath] = $this->resolveSourceImage($umkm, $product);
            $cleanDesa = trim((string) preg_replace('/^desa\s+/iu', '', (string) ($umkm->desa ?: $region)));
            $this->renderCompilationItemSlide(
                Storage::disk('public')->path($rel),
                $num,
                count($items),
                $srcPath,
                (string) ($product?->nama_produk ?: $umkm->nama_usaha),
                (string) $umkm->nama_usaha,
                $cleanDesa,
                $this->formatPrice($product) ?: 'Harga via WA',
                (string) ($umkm->no_wa ?: '-')
            );
            $slides[] = $rel;
        }

        // Also provide 1:1 & 9:16 thumbnails derived from the cover for FB/WA preview slots
        $sqRel = "{$dir}/poster_square.jpg";
        $vtRel = "{$dir}/poster_vertical.jpg";
        $coverAbs = Storage::disk('public')->path($coverRel);
        $this->renderRawFitCanvas(1080, 1080, $coverAbs, Storage::disk('public')->path($sqRel));
        $this->renderRawFitCanvas(1080, 1920, $coverAbs, Storage::disk('public')->path($vtRel));

        return [
            'slides' => $slides,
            'square' => $sqRel,
            'vertical' => $vtRel,
        ];
    }

    protected function renderCarouselSlide1(string $outPath, ?string $sourcePath, string $title, string $desa, string $region, string $category): void
    {
        $w = 1080;
        $h = 1350;
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $civicDark = imagecolorallocate($img, 10, 42, 36);
        $white = imagecolorallocate($img, 255, 255, 255);
        $mint = imagecolorallocate($img, 167, 243, 208);
        $amber = imagecolorallocate($img, 245, 158, 11);
        $ink = imagecolorallocate($img, 15, 23, 42);
        $pillBg = imagecolorallocatealpha($img, 15, 92, 77, 15);

        $src = ($sourcePath && is_file($sourcePath)) ? $this->loadNormalizedImage($sourcePath, false) : null;
        if ($src) {
            $this->drawCoverImage($img, $src, 0, 0, $w, $h);
            imagedestroy($src);
        } else {
            imagefilledrectangle($img, 0, 0, $w, $h, $civicDark);
            $this->drawVerticalGradient($img, 0, $h, [15, 92, 77], [10, 32, 28], 0, 0);
        }

        // Top & bottom scrim
        for ($yy = 0; $yy < 190; $yy++) {
            $alpha = (int) round(65 + (($yy / 190) * 62));
            imageline($img, 0, $yy, $w, $yy, imagecolorallocatealpha($img, 8, 24, 21, min(127, $alpha)));
        }
        $scrimStart = (int) round($h * 0.52);
        for ($yy = $scrimStart; $yy < $h; $yy++) {
            $curve = pow(($yy - $scrimStart) / max(1, $h - $scrimStart), 1.3);
            $alpha = (int) round(127 - ($curve * 116));
            imageline($img, 0, $yy, $w, $yy, imagecolorallocatealpha($img, 9, 28, 25, max(10, $alpha)));
        }

        imagefilledrectangle($img, 0, 0, $w, 12, $amber);
        imagefilledrectangle($img, 56, 56, 660, 114, $pillBg);
        $this->drawText($img, 20, 76, 94, $mint, mb_strtoupper("ASLI DESA {$desa} · {$category}"), 'bold');
        $this->drawText($img, 18, 920, 94, $white, '1 / 3', 'semibold');

        $titleLines = $this->wrapText($title, 20, 2);
        $y = 970;
        foreach ($titleLines as $line) {
            $this->drawText($img, 52, 56, $y, $white, $line, 'bold');
            $y += 68;
        }
        $this->drawText($img, 24, 56, $y + 12, $mint, "Produk pilihan warga Kecamatan {$region}", 'medium');

        // Swipe cue pill
        imagefilledrectangle($img, 56, 1210, 560, 1280, $amber);
        $this->drawText($img, 24, 82, 1255, $ink, 'Geser untuk harga & detail  ->', 'bold');

        imagejpeg($img, $outPath, 90);
        imagedestroy($img);
    }

    protected function renderCarouselSlide2(string $outPath, ?string $sourcePath, string $title, string $store, string $price, string $desa, string $desc): void
    {
        $w = 1080;
        $h = 1350;
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $bg = imagecolorallocate($img, 248, 250, 252);
        $teal = imagecolorallocate($img, 15, 92, 77);
        $dark = imagecolorallocate($img, 15, 23, 42);
        $muted = imagecolorallocate($img, 71, 85, 105);
        $white = imagecolorallocate($img, 255, 255, 255);
        $amber = imagecolorallocate($img, 245, 158, 11);
        $border = imagecolorallocate($img, 226, 232, 240);

        imagefilledrectangle($img, 0, 0, $w, $h, $bg);
        imagefilledrectangle($img, 0, 0, $w, 12, $teal);

        // Top image frame (1080 x 560)
        $src = ($sourcePath && is_file($sourcePath)) ? $this->loadNormalizedImage($sourcePath, false) : null;
        if ($src) {
            $this->drawCoverImage($img, $src, 0, 12, $w, 560);
            imagedestroy($src);
        } else {
            $this->drawVerticalGradient($img, 12, 572, [15, 92, 77], [10, 32, 28], 0, 0);
        }

        // Slide badge
        imagefilledrectangle($img, 900, 44, 1024, 96, $teal);
        $this->drawText($img, 20, 932, 78, $white, '2 / 3', 'bold');

        // Content card
        imagefilledrectangle($img, 48, 608, 1032, 1290, $white);
        imagerectangle($img, 48, 608, 1032, 1290, $border);

        // Price pill
        imagefilledrectangle($img, 84, 650, 560, 722, $amber);
        $this->drawText($img, 30, 108, 698, $dark, $price, 'bold');

        $this->drawText($img, 36, 84, 792, $dark, mb_substr($title, 0, 32), 'bold');
        $this->drawText($img, 22, 84, 836, $teal, "{$store} · Desa {$desa}", 'semibold');

        $descLines = $this->wrapText($desc, 42, 4);
        $y = 910;
        foreach ($descLines as $line) {
            $this->drawText($img, 23, 84, $y, $muted, $line, 'medium');
            $y += 42;
        }

        $this->drawText($img, 22, 84, 1140, $dark, '• 100% Produk Lokal Warga Desa '.$desa, 'semibold');
        $this->drawText($img, 22, 84, 1184, $dark, '• Pesan langsung ke penjual tanpa perantara', 'semibold');
        $this->drawText($img, 22, 650, 1254, $teal, 'Geser untuk cara pesan ->', 'bold');

        imagejpeg($img, $outPath, 90);
        imagedestroy($img);
    }

    protected function renderCarouselSlide3(string $outPath, string $title, string $store, string $desa, string $region, string $wa, string $smartUrl): void
    {
        $w = 1080;
        $h = 1350;
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $bg = imagecolorallocate($img, 248, 250, 252);
        $teal = imagecolorallocate($img, 15, 92, 77);
        $softTeal = imagecolorallocate($img, 238, 246, 244);
        $dark = imagecolorallocate($img, 15, 23, 42);
        $muted = imagecolorallocate($img, 71, 85, 105);
        $white = imagecolorallocate($img, 255, 255, 255);
        $amber = imagecolorallocate($img, 245, 158, 11);

        imagefilledrectangle($img, 0, 0, $w, $h, $bg);
        imagefilledrectangle($img, 0, 0, $w, 260, $teal);
        imagefilledrectangle($img, 0, 0, $w, 12, $amber);

        $this->drawText($img, 20, 932, 74, $white, '3 / 3', 'bold');
        $this->drawText($img, 40, 64, 130, $white, 'Pesan Langsung Penjual', 'bold');
        $this->drawText($img, 24, 64, 184, $softTeal, mb_substr("{$title} · {$store}", 0, 44), 'medium');

        // QR Code Box (centered)
        $qrSize = 380;
        $qrX = (int) round(($w - $qrSize) / 2);
        $qrY = 320;
        imagefilledrectangle($img, $qrX - 24, $qrY - 24, $qrX + $qrSize + 24, $qrY + $qrSize + 24, $white);
        $this->drawQrMatrixOnGd($img, $smartUrl, $qrX, $qrY, $qrSize, $dark, $white);

        $this->drawText($img, 22, 0, 0, $muted, 'Scan QR atau klik tautan di bio / komentar pertama', 'semibold', true, $w, 770);

        // Contact card
        imagefilledrectangle($img, 64, 820, 1016, 1030, $white);
        $this->drawText($img, 24, 104, 886, $muted, 'WhatsApp Penjual:', 'medium');
        $this->drawText($img, 36, 104, 940, $teal, $wa, 'bold');
        $parentShort = appProfile()->short_parent_region_name;
        $this->drawText($img, 22, 104, 994, $dark, "Lokasi: Desa {$desa}, Kecamatan {$region}, {$parentShort}", 'medium');

        // Organic Save/Share CTA box
        imagefilledrectangle($img, 64, 1076, 1016, 1264, $softTeal);
        $this->drawText($img, 26, 0, 0, $teal, 'Simpan & Bagikan Postingan Ini', 'bold', true, $w, 1146);
        $this->drawText($img, 21, 0, 0, $dark, 'Bantu lariskan UMKM tetangga & keluarga di Kecamatan '.$region, 'medium', true, $w, 1200);

        imagejpeg($img, $outPath, 90);
        imagedestroy($img);
    }

    protected function renderCompilationCover(string $outPath, int $count, string $region, array $desas): void
    {
        $w = 1080;
        $h = 1350;
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $this->drawVerticalGradient($img, 0, $h, [15, 92, 77], [10, 32, 28], 0, 0);
        $white = imagecolorallocate($img, 255, 255, 255);
        $mint = imagecolorallocate($img, 167, 243, 208);
        $amber = imagecolorallocate($img, 245, 158, 11);
        $ink = imagecolorallocate($img, 15, 23, 42);

        imagefilledrectangle($img, 0, 0, $w, 16, $amber);
        $this->drawText($img, 24, 72, 140, $mint, mb_strtoupper("KOMPILASI MINGGUAN · KECAMATAN {$region}"), 'bold');
        $this->drawText($img, 64, 72, 340, $white, "{$count} Produk UMKM", 'bold');
        $this->drawText($img, 64, 72, 425, $white, 'Pilihan Minggu Ini', 'bold');

        $desaTotal = 0;
        try {
            $desaTotal = Desa::count();
        } catch (\Throwable) {
        }
        $fallbackDesaLabel = $desaTotal > 0 ? "{$desaTotal} Desa Kecamatan {$region}" : "Desa Se-Kecamatan {$region}";
        $desaLine = ! empty($desas) ? 'Desa '.implode(' · Desa ', array_slice($desas, 0, 3)) : $fallbackDesaLabel;
        $desaWrapped = $this->wrapText($desaLine, 34, 2);
        $y = 540;
        foreach ($desaWrapped as $dl) {
            $this->drawText($img, 28, 72, $y, $mint, $dl, 'semibold');
            $y += 48;
        }

        $this->drawText($img, 24, 72, 920, $white, '• 100% buatan pelaku usaha lokal warga desa', 'medium');
        $this->drawText($img, 24, 72, 972, $white, '• Pesan langsung via WhatsApp penjual', 'medium');
        $this->drawText($img, 24, 72, 1024, $white, '• Simpan postingan ini untuk referensi belanja', 'medium');

        imagefilledrectangle($img, 72, 1150, 620, 1230, $amber);
        $this->drawText($img, 26, 104, 1200, $ink, 'Geser untuk lihat daftarnya  ->', 'bold');

        imagejpeg($img, $outPath, 90);
        imagedestroy($img);
    }

    protected function renderCompilationItemSlide(
        string $outPath,
        int $num,
        int $total,
        ?string $sourcePath,
        string $title,
        string $store,
        string $desa,
        string $price,
        string $wa
    ): void {
        $w = 1080;
        $h = 1350;
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $civicDark = imagecolorallocate($img, 10, 42, 36);
        $white = imagecolorallocate($img, 255, 255, 255);
        $mint = imagecolorallocate($img, 167, 243, 208);
        $amber = imagecolorallocate($img, 245, 158, 11);
        $ink = imagecolorallocate($img, 15, 23, 42);
        $pillBg = imagecolorallocatealpha($img, 15, 92, 77, 12);

        $src = ($sourcePath && is_file($sourcePath)) ? $this->loadNormalizedImage($sourcePath, false) : null;
        if ($src) {
            $this->drawCoverImage($img, $src, 0, 0, $w, $h);
            imagedestroy($src);
        } else {
            imagefilledrectangle($img, 0, 0, $w, $h, $civicDark);
            $this->drawVerticalGradient($img, 0, $h, [15, 92, 77], [10, 32, 28], 0, 0);
        }

        $scrimStart = (int) round($h * 0.48);
        for ($yy = $scrimStart; $yy < $h; $yy++) {
            $curve = pow(($yy - $scrimStart) / max(1, $h - $scrimStart), 1.3);
            $alpha = (int) round(127 - ($curve * 116));
            imageline($img, 0, $yy, $w, $yy, imagecolorallocatealpha($img, 9, 28, 25, max(10, $alpha)));
        }

        imagefilledrectangle($img, 0, 0, $w, 12, $amber);
        imagefilledrectangle($img, 56, 52, 240, 118, $amber);
        $this->drawText($img, 28, 84, 96, $ink, "#{$num} / {$total}", 'bold');
        imagefilledrectangle($img, 260, 52, 680, 118, $pillBg);
        $this->drawText($img, 22, 284, 94, $mint, mb_strtoupper("DESA {$desa}"), 'bold');

        $this->drawText($img, 48, 56, 980, $white, mb_substr($title, 0, 26), 'bold');
        $this->drawText($img, 26, 56, 1036, $mint, $store, 'semibold');

        imagefilledrectangle($img, 56, 1074, 480, 1144, $amber);
        $this->drawText($img, 28, 80, 1120, $ink, $price, 'bold');

        $this->drawText($img, 24, 56, 1212, $white, "WA Penjual: {$wa}", 'semibold');
        $footer = $num < $total ? 'Geser untuk UMKM berikutnya ->' : 'Simpan & bagikan ke kerabat!';
        $this->drawText($img, 22, 56, 1270, $mint, $footer, 'medium');

        imagejpeg($img, $outPath, 90);
        imagedestroy($img);
    }

    /**
     * Render clean Civic Editorial Crisp info card for service-based listings (ojek, tukang, servis, etc.)
     * when no photo is uploaded yet, so FB/IG/TikTok blasting can still proceed cleanly.
     */
    protected function renderServiceEditorialCard(int $w, int $h, Umkm $umkm, ?UmkmProduct $product, string $outPath): void
    {
        $isVertical = $h > $w;
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $paper = imagecolorallocate($img, 248, 247, 244); // #F8F7F4
        $border = imagecolorallocate($img, 226, 224, 216); // #E2E0D8
        $cardBg = imagecolorallocate($img, 255, 255, 255); // #FFFFFF
        $cardBorder = imagecolorallocate($img, 229, 231, 235); // #E5E7EB
        $emerald = imagecolorallocate($img, 15, 81, 50); // #0F5132
        $pillBg = imagecolorallocate($img, 231, 243, 236); // #E7F3EC
        $ink = imagecolorallocate($img, 17, 24, 39); // #111827
        $subInk = imagecolorallocate($img, 55, 65, 81); // #374151
        $muted = imagecolorallocate($img, 75, 85, 99); // #4B5563
        $white = imagecolorallocate($img, 255, 255, 255);
        $mint = imagecolorallocate($img, 209, 250, 229);

        imagefilledrectangle($img, 0, 0, $w, $h, $paper);
        imagerectangle($img, 18, 18, $w - 19, $h - 19, $border);
        imagefilledrectangle($img, 0, 0, $w, 18, $emerald);

        $regionLabel = 'Kecamatan';
        try {
            $region = trim((string) (appProfile()?->full_region_name ?: appProfile()?->region_name ?: ''));
            if ($region !== '') {
                $regionLabel = $region;
            }
        } catch (\Throwable) {
            // Keep safe fallback for isolated unit tests without DB
        }

        $padX = $isVertical ? 84 : 76;
        $cursorY = $isVertical ? 190 : 120;

        $desa = trim((string) ($umkm->desa ?: 'Lokal'));
        $badgeText = mb_strtoupper('JASA LOKAL • DESA '.$desa);
        $badgeSize = $isVertical ? 24 : 20;
        $bBox = $this->measureText($badgeSize, $badgeText, 'bold');
        $bPadX = 24;
        $bH = $isVertical ? 56 : 48;
        $bW = min($w - ($padX * 2), $bBox['w'] + ($bPadX * 2));
        $this->drawRoundedRect($img, $padX, $cursorY, $padX + $bW, $cursorY + $bH, 10, $pillBg);
        $this->drawText($img, $badgeSize, $padX + $bPadX, $cursorY + (int) round(($bH + $bBox['h']) / 2) - 2, $emerald, $badgeText, 'bold');
        $cursorY += $bH + ($isVertical ? 76 : 56);

        $title = trim((string) ($product?->nama_produk ?: $umkm->nama_usaha ?: 'Layanan Warga'));
        $titleSize = $isVertical ? 58 : 48;
        $titleLines = $this->wrapText($title, $isVertical ? 20 : 24, 3);
        foreach ($titleLines as $line) {
            $this->drawText($img, $titleSize, $padX, $cursorY + $titleSize, $ink, $line, 'bold');
            $cursorY += (int) round($titleSize * 1.28);
        }

        $storeName = trim((string) $umkm->nama_usaha);
        if ($storeName !== '' && mb_strtolower($storeName) !== mb_strtolower($title)) {
            $cursorY += $isVertical ? 18 : 12;
            $this->drawText($img, $isVertical ? 32 : 26, $padX, $cursorY + 26, $subInk, $storeName, 'semibold');
            $cursorY += $isVertical ? 60 : 48;
        } else {
            $cursorY += $isVertical ? 36 : 24;
        }

        // Info card (Tarif + Catatan singkat)
        $priceNum = $product?->discount_price ?: $product?->harga;
        $priceText = ($priceNum && (float) $priceNum > 0)
            ? 'Tarif: Rp '.number_format((float) $priceNum, 0, ',', '.')
            : 'Tarif: Tanya via WhatsApp';
        $descText = trim((string) ($product?->deskripsi ?: $umkm->deskripsi ?: 'Siap melayani area Desa '.$desa.' dan sekitarnya.'));
        $descLines = $this->wrapText($descText, $isVertical ? 36 : 42, 3);

        $infoTop = $cursorY + ($isVertical ? 36 : 24);
        $infoH = ($isVertical ? 110 : 88) + (count($descLines) * ($isVertical ? 48 : 38)) + ($isVertical ? 50 : 38);
        $this->drawRoundedRect($img, $padX, $infoTop, $w - $padX, $infoTop + $infoH, 16, $cardBg);
        imagerectangle($img, $padX, $infoTop, $w - $padX, $infoTop + $infoH, $cardBorder);

        $innerX = $padX + ($isVertical ? 44 : 36);
        $innerY = $infoTop + ($isVertical ? 76 : 62);
        $this->drawText($img, $isVertical ? 38 : 32, $innerX, $innerY, $emerald, $priceText, 'bold');
        $innerY += $isVertical ? 62 : 48;

        foreach ($descLines as $dLine) {
            $this->drawText($img, $isVertical ? 28 : 23, $innerX, $innerY, $muted, $dLine, 'regular');
            $innerY += $isVertical ? 48 : 38;
        }

        // Bottom contact CTA block
        $footerH = $isVertical ? 280 : 210;
        $footerTop = $h - $footerH - 48;
        $this->drawRoundedRect($img, $padX, $footerTop, $w - $padX, $footerTop + $footerH, 18, $emerald);

        $rawWa = preg_replace('/[^0-9]/', '', (string) ($umkm->no_wa ?? '')) ?? '';
        $displayWa = $rawWa !== '' ? (str_starts_with($rawWa, '62') ? '0'.substr($rawWa, 2) : $rawWa) : '-';
        $this->drawText($img, $isVertical ? 28 : 22, $padX + 44, $footerTop + ($isVertical ? 82 : 64), $mint, 'HUBUNGI VIA WHATSAPP', 'semibold');
        $this->drawText($img, $isVertical ? 52 : 42, $padX + 44, $footerTop + ($isVertical ? 156 : 124), $white, $displayWa, 'bold');
        $this->drawText($img, $isVertical ? 24 : 19, $padX + 44, $footerTop + ($isVertical ? 228 : 174), $mint, 'Layanan Informasi UMKM & Jasa • '.$regionLabel, 'regular');

        imagejpeg($img, $outPath, 92);
        imagedestroy($img);
    }

    /**
     * Draw a crisp QR code directly onto a GD canvas using BaconQrCode (pure PHP, no Imagick).
     */
    protected function drawQrMatrixOnGd($img, string $url, int $x, int $y, int $size, int $fgColor, int $bgColor): void
    {
        imagefilledrectangle($img, $x, $y, $x + $size, $y + $size, $bgColor);
        try {
            $qrCode = Encoder::encode(
                $url,
                ErrorCorrectionLevel::M()
            );
            $matrix = $qrCode->getMatrix();
            $mWidth = $matrix->getWidth();
            $mHeight = $matrix->getHeight();
            if ($mWidth <= 0 || $mHeight <= 0) {
                return;
            }
            $cell = (int) floor($size / max($mWidth, $mHeight));
            $offsetX = $x + (int) floor(($size - ($cell * $mWidth)) / 2);
            $offsetY = $y + (int) floor(($size - ($cell * $mHeight)) / 2);

            for ($row = 0; $row < $mHeight; $row++) {
                for ($col = 0; $col < $mWidth; $col++) {
                    if ($matrix->get($col, $row) === 1) {
                        $rx = $offsetX + ($col * $cell);
                        $ry = $offsetY + ($row * $cell);
                        imagefilledrectangle($img, $rx, $ry, $rx + $cell - 1, $ry + $cell - 1, $fgColor);
                    }
                }
            }
        } catch (\Throwable) {
            // Leave clean white box if QR generation fails
        }
    }
}
