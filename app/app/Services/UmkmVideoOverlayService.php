<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Generates designer-grade transparent 720x1280 PNG overlay cards using PHP GD + FreeType
 * positioned strictly inside TikTok & Instagram Reels Safe Zones.
 */
class UmkmVideoOverlayService
{
    public const WIDTH = 720;

    public const HEIGHT = 1280;

    /**
     * @param  array{hook?: string, info?: string, cta?: string}  $texts
     * @return array{hook: ?string, info: ?string, cta: ?string} Absolute file paths of generated temp PNGs
     */
    public function generateOverlayPngs(array $texts, string $styleKey, string $tempDir): array
    {
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $palette = $this->resolvePalette($styleKey);
        $fontBold = $this->findFont(true);
        $fontReg = $this->findFont(false) ?: $fontBold;

        $result = ['hook' => null, 'info' => null, 'cta' => null];

        $hookText = trim((string) ($texts['hook'] ?? ''));
        if ($hookText !== '') {
            $path = rtrim($tempDir, '/\\').'/overlay_hook.png';
            $this->renderHookCard($hookText, $palette, $fontBold, $path);
            $result['hook'] = $path;
        }

        $infoText = trim((string) ($texts['info'] ?? ''));
        if ($infoText !== '') {
            $path = rtrim($tempDir, '/\\').'/overlay_info.png';
            $this->renderInfoBadge($infoText, $palette, $fontBold, $fontReg, $path);
            $result['info'] = $path;
        }

        $ctaText = trim((string) ($texts['cta'] ?? ''));
        if ($ctaText !== '') {
            $path = rtrim($tempDir, '/\\').'/overlay_cta.png';
            $this->renderCtaCard($ctaText, $palette, $fontBold, $fontReg, $path);
            $result['cta'] = $path;
        }

        return $result;
    }

    /**
     * @return array<string, array<int, int>>
     */
    protected function resolvePalette(string $styleKey): array
    {
        return match ($styleKey) {
            'kuliner_warm' => [
                'bg' => [28, 25, 23, 22],       // Deep Espresso (alpha 22/127)
                'accent' => [245, 158, 11, 0],  // Warm Amber
                'text' => [255, 255, 255, 0],
                'sub' => [254, 243, 199, 0],
            ],
            'minimal_clean' => [
                'bg' => [255, 255, 255, 16],    // Frosted White
                'accent' => [15, 92, 77, 0],    // Besuk Emerald
                'text' => [15, 23, 42, 0],      // Slate 900
                'sub' => [71, 85, 105, 0],
            ],
            default => [ // besuk_emerald
                'bg' => [15, 92, 77, 18],       // Besuk Emerald
                'accent' => [217, 119, 6, 0],   // Gold Amber
                'text' => [255, 255, 255, 0],
                'sub' => [209, 250, 229, 0],
            ],
        };
    }

    protected function createTransparentCanvas(): \GdImage
    {
        $im = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        $trans = imagecolorallocatealpha($im, 0, 0, 0, 127);
        imagefill($im, 0, 0, $trans);
        imagealphablending($im, true);

        return $im;
    }

    protected function renderHookCard(string $text, array $palette, ?string $font, string $outPath): void
    {
        $im = $this->createTransparentCanvas();
        $clean = Str::limit($text, 48, '');
        $lines = $this->wrapText($clean, 20, 2);

        // Safe zone: top >= 200px, left >= 44px, right <= 610px (leaves 110px for TikTok/Reels right icons)
        $boxX = 44;
        $boxY = 215;
        $boxW = 566;
        $lineH = 44;
        $padY = 24;
        $boxH = ($padY * 2) + (count($lines) * $lineH);

        $bgCol = imagecolorallocatealpha($im, ...$palette['bg']);
        $accCol = imagecolorallocatealpha($im, ...$palette['accent']);
        $txtCol = imagecolorallocatealpha($im, ...$palette['text']);

        $this->drawRoundedRect($im, $boxX, $boxY, $boxX + $boxW, $boxY + $boxH, 22, $bgCol);
        // Left accent bar
        $this->drawRoundedRect($im, $boxX + 12, $boxY + 14, $boxX + 20, $boxY + $boxH - 14, 4, $accCol);

        foreach ($lines as $idx => $line) {
            $ty = $boxY + $padY + 30 + ($idx * $lineH);
            $this->drawText($im, $line, $boxX + 36, $ty, 26, $txtCol, $font);
        }

        imagepng($im, $outPath);
        imagedestroy($im);
    }

    protected function renderInfoBadge(string $text, array $palette, ?string $fontBold, ?string $fontReg, string $outPath): void
    {
        $im = $this->createTransparentCanvas();
        $clean = Str::limit($text, 54, '');
        $lines = $this->wrapText($clean, 26, 2);

        // Safe zone lower-middle: y ~ 820px (well above bottom 25% = 960px!)
        $boxX = 44;
        $boxY = 815;
        $boxW = 556;
        $lineH = 36;
        $padY = 18;
        $boxH = ($padY * 2) + (count($lines) * $lineH);

        $bgCol = imagecolorallocatealpha($im, ...$palette['bg']);
        $accCol = imagecolorallocatealpha($im, ...$palette['accent']);
        $txtCol = imagecolorallocatealpha($im, ...$palette['text']);

        $this->drawRoundedRect($im, $boxX, $boxY, $boxX + $boxW, $boxY + $boxH, 20, $bgCol);
        // Top thin accent strip
        imagefilledrectangle($im, $boxX + 24, $boxY, $boxX + 120, $boxY + 5, $accCol);

        foreach ($lines as $idx => $line) {
            $ty = $boxY + $padY + 25 + ($idx * $lineH);
            $this->drawText($im, $line, $boxX + 28, $ty, 21, $txtCol, $idx === 0 ? $fontBold : $fontReg);
        }

        imagepng($im, $outPath);
        imagedestroy($im);
    }

    protected function renderCtaCard(string $text, array $palette, ?string $fontBold, ?string $fontReg, string $outPath): void
    {
        $im = $this->createTransparentCanvas();
        $clean = Str::limit($text, 54, '');
        $lines = $this->wrapText($clean, 26, 2);

        $boxX = 44;
        $boxY = 790;
        $boxW = 556;
        $lineH = 36;
        $boxH = 54 + (count($lines) * $lineH) + 22;

        $bgCol = imagecolorallocatealpha($im, ...$palette['bg']);
        $accCol = imagecolorallocatealpha($im, ...$palette['accent']);
        $txtCol = imagecolorallocatealpha($im, ...$palette['text']);
        $white = imagecolorallocatealpha($im, 255, 255, 255, 0);

        $this->drawRoundedRect($im, $boxX, $boxY, $boxX + $boxW, $boxY + $boxH, 22, $bgCol);
        // Pill badge header
        $regionLabel = strtoupper(trim((string) (appProfile()?->region_name ?? '')) ?: 'LOKAL');
        $badgeLabel = Str::limit('UMKM '.$regionLabel, 28, '');
        $this->drawRoundedRect($im, $boxX + 24, $boxY + 16, $boxX + 280, $boxY + 46, 12, $accCol);
        $this->drawText($im, $badgeLabel, $boxX + 38, $boxY + 37, 13, $white, $fontBold);

        foreach ($lines as $idx => $line) {
            $ty = $boxY + 80 + ($idx * $lineH);
            $this->drawText($im, $line, $boxX + 26, $ty, 21, $txtCol, $fontBold);
        }

        imagepng($im, $outPath);
        imagedestroy($im);
    }

    protected function drawRoundedRect(\GdImage $im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        imagefilledellipse($im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
    }

    protected function drawText(\GdImage $im, string $text, int $x, int $y, int $size, int $color, ?string $font): void
    {
        if ($font && is_file($font) && function_exists('imagettftext')) {
            @imagettftext($im, $size, 0, $x, $y, $color, $font, $text);

            return;
        }
        // Built-in GD fallback
        imagestring($im, 5, $x, max(0, $y - 16), $text, $color);
    }

    /**
     * @return array<int, string>
     */
    protected function wrapText(string $text, int $maxChars, int $maxLines): array
    {
        $wrapped = explode("\n", wordwrap($text, $maxChars, "\n", true));

        return array_slice($wrapped, 0, $maxLines);
    }

    protected function findFont(bool $bold): ?string
    {
        $candidates = $bold ? [
            app_path('Services/Fonts/PlusJakartaSans-Bold.ttf'),
            app_path('Services/Fonts/PlusJakartaSans-SemiBold.ttf'),
            '/usr/share/fonts/ttf-dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/noto/NotoSans-Bold.ttf',
            '/usr/share/fonts/truetype/noto/NotoSans-Bold.ttf',
            public_path('fonts/Inter-Bold.ttf'),
        ] : [
            app_path('Services/Fonts/PlusJakartaSans-Medium.ttf'),
            app_path('Services/Fonts/PlusJakartaSans-SemiBold.ttf'),
            '/usr/share/fonts/ttf-dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/noto/NotoSans-Regular.ttf',
            '/usr/share/fonts/truetype/noto/NotoSans-Regular.ttf',
            public_path('fonts/Inter-Regular.ttf'),
        ];

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
