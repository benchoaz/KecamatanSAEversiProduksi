<?php

namespace App\Services\Media;

use Illuminate\Support\Str;

/**
 * Merender elemen grafis Mode A/B/C ke PNG 720x1280 tajam menggunakan PHP GD + FreeType
 * (font lokal PlusJakartaSans). Bebas command injection karena tidak memakai filter `drawtext`.
 */
class ShortVideoCardRenderer
{
    public const WIDTH = 720;

    public const HEIGHT = 1280;

    /**
     * @param  array{primary_hex: string, accent_hex: string, dark_hex: string}  $theme
     */
    public function renderIntroCard(string $text, array $theme, string $outPath, bool $isAccent = false): string
    {
        $im = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $dark = $this->hexToRgb($theme['dark_hex'] ?? '#101816');
        $accent = $this->hexToRgb($theme['accent_hex'] ?? '#D4A72C');
        $primary = $this->hexToRgb($theme['primary_hex'] ?? '#0B3B2E');

        $bg = $isAccent ? $primary : $dark;
        $bgCol = imagecolorallocate($im, $bg[0], $bg[1], $bg[2]);
        imagefill($im, 0, 0, $bgCol);

        $accCol = imagecolorallocate($im, $accent[0], $accent[1], $accent[2]);
        $white = imagecolorallocate($im, 255, 255, 255);

        // Garis dekoratif atas & bawah
        imagefilledrectangle($im, 260, 560, 460, 565, $accCol);
        imagefilledrectangle($im, 260, 725, 460, 730, $accCol);

        $font = $this->findFont(true);
        $label = Str::upper(Str::limit(trim($text), 30, ''));
        $lines = $this->wrapText($label, 18, 2);
        $lineH = 54;
        $startY = 645 - (int) ((count($lines) - 1) * $lineH / 2);

        foreach ($lines as $i => $line) {
            $this->drawCenteredText($im, $line, $startY + ($i * $lineH), 34, $isAccent ? $accCol : $white, $font);
        }

        imagepng($im, $outPath);
        imagedestroy($im);

        return $outPath;
    }

    /**
     * Kolase 3 strip horizontal bertumpuk dengan garis aksen emas + kotak kinetic hook tengah.
     *
     * @param  array<int, string>  $photoAbsPaths
     * @param  array{primary_hex: string, accent_hex: string, dark_hex: string}  $theme
     */
    public function renderThreeRowTeaser(array $photoAbsPaths, string $hookText, array $theme, string $outPath): string
    {
        $im = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $dark = $this->hexToRgb($theme['dark_hex'] ?? '#101816');
        $accent = $this->hexToRgb($theme['accent_hex'] ?? '#D4A72C');
        $bgCol = imagecolorallocate($im, $dark[0], $dark[1], $dark[2]);
        imagefill($im, 0, 0, $bgCol);

        $valid = array_values(array_filter($photoAbsPaths, fn ($p) => is_string($p) && is_file($p)));
        $stripH = (int) floor(self::HEIGHT / 3);
        $accCol = imagecolorallocate($im, $accent[0], $accent[1], $accent[2]);

        for ($row = 0; $row < 3; $row++) {
            $yDest = $row * $stripH;
            $hDest = $row === 2 ? self::HEIGHT - $yDest : $stripH;
            if (! empty($valid)) {
                $srcPath = $valid[$row % count($valid)];
                $src = $this->loadGdImage($srcPath);
                if ($src) {
                    $this->copyCover($im, $src, 0, $yDest, self::WIDTH, $hDest);
                    imagedestroy($src);
                }
            }
            if ($row > 0) {
                imagefilledrectangle($im, 0, $yDest - 3, self::WIDTH, $yDest + 3, $accCol);
            }
        }

        // Kotak hook tengah kontras tinggi
        $overlay = imagecolorallocatealpha($im, $dark[0], $dark[1], $dark[2], 24);
        $this->drawRoundedRect($im, 120, 565, 600, 715, 22, $overlay);
        imagerectangle($im, 120, 565, 600, 715, $accCol);

        $font = $this->findFont(true);
        $white = imagecolorallocate($im, 255, 255, 255);
        $this->drawCenteredText($im, Str::upper(Str::limit(trim($hookText), 20, '')), 656, 38, $white, $font);

        imagepng($im, $outPath);
        imagedestroy($im);

        return $outPath;
    }

    /**
     * Overlay transparan 720x1280 berisi Top-Left Progress Pill + Bottom Lower-Third Card.
     *
     * @param  array{primary_hex: string, accent_hex: string, dark_hex: string}  $theme
     */
    public function renderSlideOverlay(string $pillText, string $title, string $subtitle, array $theme, string $outPath): string
    {
        $im = $this->createTransparentCanvas();
        $dark = $this->hexToRgb($theme['dark_hex'] ?? '#101816');
        $accent = $this->hexToRgb($theme['accent_hex'] ?? '#D4A72C');

        $pillBg = imagecolorallocatealpha($im, $dark[0], $dark[1], $dark[2], 26);
        $cardBg = imagecolorallocatealpha($im, $dark[0], $dark[1], $dark[2], 22);
        $accCol = imagecolorallocatealpha($im, $accent[0], $accent[1], $accent[2], 0);
        $white = imagecolorallocatealpha($im, 255, 255, 255, 0);

        $fontBold = $this->findFont(true);
        $fontReg = $this->findFont(false) ?: $fontBold;

        // 1. Top-Left Progress Pill (safe-zone atas)
        $cleanPill = Str::upper(Str::limit(trim($pillText), 28, ''));
        if ($cleanPill !== '') {
            $pillW = min(560, max(180, (mb_strlen($cleanPill) * 12) + 70));
            $this->drawRoundedRect($im, 40, 120, 40 + $pillW, 172, 24, $pillBg);
            imagefilledellipse($im, 68, 146, 14, 14, $accCol);
            $this->drawText($im, $cleanPill, 88, 153, 15, $white, $fontBold);
        }

        // 2. Bottom Editorial Lower-Third Card (di atas batas UI Reels/TikTok y<=960)
        $cleanTitle = Str::limit(trim($title), 36, '');
        $cleanSub = Str::limit(trim($subtitle), 48, '');
        if ($cleanTitle !== '' || $cleanSub !== '') {
            $bx1 = 40;
            $bx2 = 620;
            $by2 = 950;
            $by1 = ($cleanTitle !== '' && $cleanSub !== '') ? 830 : 865;

            $this->drawRoundedRect($im, $bx1, $by1, $bx2, $by2, 18, $cardBg);
            // Garis aksen vertikal emas di sisi kiri
            $this->drawRoundedRect($im, $bx1 + 14, $by1 + 18, $bx1 + 22, $by2 - 18, 4, $accCol);

            if ($cleanTitle !== '') {
                $this->drawText($im, $cleanTitle, $bx1 + 40, $by1 + 52, 23, $white, $fontBold);
            }
            if ($cleanSub !== '') {
                $this->drawText($im, $cleanSub, $bx1 + 40, $by1 + 92, 17, $accCol, $fontReg);
            }
        }

        imagepng($im, $outPath);
        imagedestroy($im);

        return $outPath;
    }

    /**
     * Branded Closing Summary Card resmi (seluruh identitas dinamis dari $closing & $theme).
     *
     * @param  array<string, mixed>  $closing
     * @param  array{primary_hex: string, accent_hex: string, dark_hex: string}  $theme
     */
    public function renderClosingCard(array $closing, array $theme, string $outPath): string
    {
        $im = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $primary = $this->hexToRgb($theme['primary_hex'] ?? '#0B3B2E');
        $accent = $this->hexToRgb($theme['accent_hex'] ?? '#D4A72C');
        $dark = $this->hexToRgb($theme['dark_hex'] ?? '#101816');

        $bgCol = imagecolorallocate($im, $primary[0], $primary[1], $primary[2]);
        imagefill($im, 0, 0, $bgCol);

        // Ornamen kontur lingkaran halus
        $ringCol = imagecolorallocatealpha($im, 255, 255, 255, 114);
        imagearc($im, 640, 180, 520, 520, 0, 360, $ringCol);
        imagearc($im, 80, 1100, 480, 480, 0, 360, $ringCol);

        $accCol = imagecolorallocate($im, $accent[0], $accent[1], $accent[2]);
        $white = imagecolorallocate($im, 255, 255, 255);
        $softBox = imagecolorallocatealpha($im, $dark[0], $dark[1], $dark[2], 45);

        $fontBold = $this->findFont(true);
        $fontReg = $this->findFont(false) ?: $fontBold;

        // Badge ringkasan atas
        $badge = Str::upper(Str::limit(trim((string) ($closing['badge'] ?? 'REKAP KEGIATAN')), 28, ''));
        $badgeW = min(560, max(240, (mb_strlen($badge) * 14) + 60));
        $bx1 = (int) ((self::WIDTH - $badgeW) / 2);
        $this->drawRoundedRect($im, $bx1, 310, $bx1 + $badgeW, 368, 28, $softBox);
        imagerectangle($im, $bx1, 310, $bx1 + $badgeW, 368, $accCol);
        $this->drawCenteredText($im, $badge, 347, 17, $accCol, $fontBold);

        // Judul 2 warna
        $lines = is_array($closing['title_lines'] ?? null) ? array_values($closing['title_lines']) : [];
        $y = 480;
        foreach (array_slice($lines, 0, 3) as $idx => $line) {
            $color = $idx % 2 === 1 ? $accCol : $white;
            $this->drawCenteredText($im, Str::limit(trim((string) $line), 30, ''), $y, 34, $color, $fontBold);
            $y += 58;
        }

        // Atribusi opsional
        $leader = trim((string) ($closing['leader_label'] ?? ''));
        if ($leader !== '') {
            $this->drawCenteredText($im, Str::limit($leader, 46, ''), $y + 30, 18, $white, $fontReg);
            $y += 60;
        }

        // Kotak info/kontak layanan opsional
        $cVal = trim((string) ($closing['contact_value'] ?? ''));
        $cLbl = trim((string) ($closing['contact_label'] ?? ''));
        if ($cVal !== '') {
            $this->drawRoundedRect($im, 90, 790, 630, 910, 20, $softBox);
            if ($cLbl !== '') {
                $this->drawCenteredText($im, Str::upper(Str::limit($cLbl, 28, '')), 832, 14, $accCol, $fontBold);
            }
            $this->drawCenteredText($im, Str::limit($cVal, 42, ''), 878, 24, $white, $fontBold);
        }

        // Footer dinamis wilayah
        $footer = trim((string) ($closing['footer'] ?? ''));
        if ($footer !== '') {
            imagefilledrectangle($im, 240, 1080, 480, 1083, $accCol);
            $this->drawCenteredText($im, Str::limit($footer, 52, ''), 1126, 16, $white, $fontReg);
        }

        imagepng($im, $outPath);
        imagedestroy($im);

        return $outPath;
    }

    /**
     * Kecilkan dimensi foto input agar RAM FFmpeg tetap rendah (< 260 MiB peak).
     */
    public function prepareResizedImage(string $srcAbs, string $outAbs, int $maxPx = 1440): string
    {
        $src = $this->loadGdImage($srcAbs);
        if (! $src) {
            return $srcAbs;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w <= $maxPx && $h <= $maxPx) {
            imagedestroy($src);

            return $srcAbs;
        }

        $scale = min($maxPx / max(1, $w), $maxPx / max(1, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagejpeg($dst, $outAbs, 90);
        imagedestroy($src);
        imagedestroy($dst);

        return $outAbs;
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

    protected function loadGdImage(string $absPath): ?\GdImage
    {
        $info = @getimagesize($absPath);
        if (! $info) {
            return null;
        }

        $im = match ($info[2] ?? 0) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absPath),
            IMAGETYPE_PNG => @imagecreatefrompng($absPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absPath) : false,
            default => false,
        };

        return $im instanceof \GdImage ? $im : null;
    }

    protected function copyCover(\GdImage $dst, \GdImage $src, int $dx, int $dy, int $dw, int $dh): void
    {
        $sw = imagesx($src);
        $sh = imagesy($src);
        $srcRatio = $sw / max(1, $sh);
        $dstRatio = $dw / max(1, $dh);

        if ($srcRatio > $dstRatio) {
            $cw = (int) round($sh * $dstRatio);
            $ch = $sh;
            $sx = (int) round(($sw - $cw) / 2);
            $sy = 0;
        } else {
            $cw = $sw;
            $ch = (int) round($sw / $dstRatio);
            $sx = 0;
            $sy = (int) round(($sh - $ch) / 2);
        }

        imagecopyresampled($dst, $src, $dx, $dy, $sx, $sy, $dw, $dh, $cw, $ch);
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
        imagestring($im, 5, $x, max(0, $y - 16), $text, $color);
    }

    protected function drawCenteredText(\GdImage $im, string $text, int $y, int $size, int $color, ?string $font): void
    {
        if ($font && is_file($font) && function_exists('imagettfbbox')) {
            $box = @imagettfbbox($size, 0, $font, $text);
            if ($box) {
                $tw = abs($box[4] - $box[0]);
                $x = (int) round((self::WIDTH - $tw) / 2);
                @imagettftext($im, $size, 0, max(20, $x), $y, $color, $font, $text);

                return;
            }
        }
        $estW = strlen($text) * 9;
        imagestring($im, 5, max(16, (int) ((self::WIDTH - $estW) / 2)), max(0, $y - 16), $text, $color);
    }

    /**
     * @return array<int, string>
     */
    protected function wrapText(string $text, int $maxChars, int $maxLines): array
    {
        return array_slice(explode("\n", wordwrap($text, $maxChars, "\n", true)), 0, $maxLines);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    protected function hexToRgb(string $hex): array
    {
        $clean = ltrim($hex, '#');
        if (strlen($clean) !== 6) {
            return [11, 59, 46];
        }

        return [
            hexdec(substr($clean, 0, 2)),
            hexdec(substr($clean, 2, 2)),
            hexdec(substr($clean, 4, 2)),
        ];
    }

    protected function findFont(bool $bold): ?string
    {
        $candidates = $bold ? [
            app_path('Services/Fonts/PlusJakartaSans-Bold.ttf'),
            app_path('Services/Fonts/PlusJakartaSans-SemiBold.ttf'),
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/ttf-dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        ] : [
            app_path('Services/Fonts/PlusJakartaSans-Medium.ttf'),
            app_path('Services/Fonts/PlusJakartaSans-SemiBold.ttf'),
            '/usr/share/fonts/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/ttf-dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        ];

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
