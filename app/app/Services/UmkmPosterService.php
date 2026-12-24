<?php

namespace App\Services;

use App\Models\Umkm;
use App\Models\UmkmProduct;
use Illuminate\Support\Facades\Storage;

class UmkmPosterService
{
    protected string $fontBold = '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf';

    protected string $fontRegular = '/usr/share/fonts/truetype/ubuntu/Ubuntu-M.ttf';

    /**
     * Generate 1:1 (1080x1080 FB/IG) and 9:16 (1080x1920 TikTok/Story) lightweight JPEG posters via PHP GD (~5 MB RAM).
     *
     * @return array{square: string, vertical: string}
     */
    public function generatePosters(Umkm $umkm, ?UmkmProduct $product, int $campaignId): array
    {
        $dir = "umkm_blasts/{$campaignId}";
        Storage::disk('public')->makeDirectory($dir);

        $squareRel = "{$dir}/poster_square.jpg";
        $verticalRel = "{$dir}/poster_vertical.jpg";

        $sourcePath = $this->resolveSourceImagePath($umkm, $product);
        $rawRegion = trim((string) (appProfile()?->region_name ?: 'Besuk'));
        $region = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion)) ?: 'Besuk';
        $cleanDesa = trim((string) preg_replace('/^desa\s+/iu', '', (string) ($umkm->desa ?: $region)));

        $data = [
            'title' => (string) ($product?->nama_produk ?: $umkm->nama_usaha),
            'store' => (string) $umkm->nama_usaha,
            'category' => (string) ($umkm->jenis_usaha ?: 'UMKM Lokal'),
            'desa' => 'Desa '.$cleanDesa.', Kec. '.$region,
            'price' => $this->formatPrice($product),
            'wa' => (string) ($umkm->no_wa ?: '-'),
        ];

        $this->renderCanvas(1080, 1080, 620, $sourcePath, $data, Storage::disk('public')->path($squareRel), false);
        $this->renderCanvas(1080, 1920, 1180, $sourcePath, $data, Storage::disk('public')->path($verticalRel), true);

        return [
            'square' => $squareRel,
            'vertical' => $verticalRel,
        ];
    }

    protected function renderCanvas(int $w, int $h, int $photoH, ?string $sourcePath, array $data, string $outPath, bool $isVertical): void
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);

        $bgDark = imagecolorallocate($img, 15, 92, 77);      // #0f5c4d civic teal
        $bgSoft = imagecolorallocate($img, 241, 245, 249);   // #f1f5f9
        $white = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 15, 23, 42);         // #0f172a
        $muted = imagecolorallocate($img, 71, 85, 105);      // #475569
        $pillBg = imagecolorallocate($img, 230, 244, 241);   // #e6f4f1
        $gold = imagecolorallocate($img, 217, 119, 6);       // #d97706
        $borderCol = imagecolorallocate($img, 203, 213, 225);

        imagefilledrectangle($img, 0, 0, $w, $h, $white);

        // Top photo area (cover-crop if photo exists, clean civic pattern otherwise)
        imagefilledrectangle($img, 0, 0, $w, $photoH, $bgSoft);
        if ($sourcePath && is_file($sourcePath)) {
            $src = @imagecreatefromstring((string) file_get_contents($sourcePath));
            if ($src) {
                $sw = imagesx($src);
                $sh = imagesy($src);
                $srcRatio = $sw / max(1, $sh);
                $dstRatio = $w / max(1, $photoH);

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

                imagecopyresampled($img, $src, 0, 0, $sx, $sy, $w, $photoH, $cropW, $cropH);
                imagedestroy($src);
            }
        } else {
            imagefilledrectangle($img, 0, 0, $w, $photoH, $bgDark);
            $this->drawText($img, $isVertical ? 54 : 44, 0, 0, $white, $data['category'], true, true, $w, (int) ($photoH * 0.45));
            $this->drawText($img, $isVertical ? 32 : 26, 0, 0, $pillBg, 'PRODUK UMKM LOKAL', false, true, $w, (int) ($photoH * 0.56));
        }

        // Subtle accent strip between photo and card info (no heavy watermarks for TikTok audit compliance)
        imagefilledrectangle($img, 0, $photoH, $w, $photoH + 10, $bgDark);

        // Info card area
        $padX = 64;
        $y = $photoH + ($isVertical ? 88 : 66);

        // Category pill
        $pillText = mb_strtoupper(mb_substr($data['category'], 0, 28));
        imagefilledrectangle($img, $padX, $y - 34, min($w - $padX, $padX + 420), $y + 18, $pillBg);
        $this->drawText($img, 20, $padX + 20, $y, $bgDark, $pillText, true);

        $y += $isVertical ? 105 : 80;
        $titleWrapped = $this->wrapText($data['title'], $isVertical ? 22 : 26, 2);
        foreach ($titleWrapped as $line) {
            $this->drawText($img, $isVertical ? 50 : 44, $padX, $y, $ink, $line, true);
            $y += $isVertical ? 66 : 56;
        }

        if ($data['store'] !== $data['title']) {
            $this->drawText($img, $isVertical ? 30 : 26, $padX, $y + 8, $muted, $data['store'], false);
            $y += $isVertical ? 54 : 44;
        }

        // Price callout
        if (! empty($data['price'])) {
            $y += $isVertical ? 24 : 18;
            $this->drawText($img, $isVertical ? 48 : 42, $padX, $y, $gold, $data['price'], true);
            $y += $isVertical ? 54 : 44;
        }

        // Divider
        $y += $isVertical ? 34 : 24;
        imageline($img, $padX, $y, $w - $padX, $y, $borderCol);
        $y += $isVertical ? 66 : 52;

        // Location & contact footer (avoid raw phone number on 9:16 TikTok poster for TikTok compliance & privacy;
        // show promo WA on 1:1 FB/IG/WA poster only when seller provided a number)
        $this->drawText($img, $isVertical ? 28 : 24, $padX, $y, $ink, 'Lokasi: '.$data['desa'], false);
        $y += $isVertical ? 54 : 44;
        $hasPromoWa = ! empty($data['wa']) && $data['wa'] !== '-';
        $contactLine = (! $isVertical && $hasPromoWa)
            ? 'Pesan WA: '.$data['wa']
            : 'Info & Pesan: kecamatanbesuk.web.id';
        $this->drawText($img, $isVertical ? 32 : 26, $padX, $y, $bgDark, $contactLine, true);

        // Bottom civic attribution line
        $footerY = $h - ($isVertical ? 90 : 42);
        $this->drawText($img, 18, $padX, $footerY, $muted, 'Dukung Ekonomi Warga Lokal  ·  Portal UMKM Kecamatan', false);

        imagejpeg($img, $outPath, 88);
        imagedestroy($img);
    }

    protected function resolveSourceImagePath(Umkm $umkm, ?UmkmProduct $product): ?string
    {
        $candidates = array_filter([
            $product?->foto_produk,
            $umkm->foto_usaha,
        ]);

        foreach ($candidates as $rel) {
            if (Storage::disk('public')->exists($rel)) {
                return Storage::disk('public')->path($rel);
            }
            $direct = public_path('storage/'.$rel);
            if (is_file($direct)) {
                return $direct;
            }
        }

        return null;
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

    protected function drawText($img, int $size, int $x, int $y, int $color, string $text, bool $bold = false, bool $centered = false, int $canvasW = 1080, int $centerY = 0): void
    {
        $font = $bold && is_file($this->fontBold) ? $this->fontBold : (is_file($this->fontRegular) ? $this->fontRegular : null);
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
