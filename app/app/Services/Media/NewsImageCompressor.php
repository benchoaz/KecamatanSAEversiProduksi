<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Log;

/**
 * Kompres & perkecil foto berita (otomatis): sisi terpanjang maks 1600 px, ukuran < 1 MB.
 * Output selalu JPEG (kompatibel dengan portal CMS). Koreksi orientasi EXIF dari kamera HP.
 */
class NewsImageCompressor
{
    public const MAX_DIMENSION = 1600;

    public const MAX_BYTES = 1000 * 1000; // < 1 MB

    /**
     * @return array{content:string, extension:string, mime:string}|null null jika bukan gambar valid / GD tidak ada
     */
    public function compress(string $binary, int $maxDimension = self::MAX_DIMENSION, int $maxBytes = self::MAX_BYTES): ?array
    {
        if ($binary === '' || ! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return null;
        }

        try {
            $info = @getimagesizefromstring($binary);
            if ($info === false) {
                return null;
            }

            $image = @imagecreatefromstring($binary);
            if (! $image) {
                return null;
            }

            $image = $this->fixOrientation($image, $binary);

            $w = imagesx($image);
            $h = imagesy($image);
            $longest = max($w, $h);

            if ($longest > $maxDimension) {
                $ratio = $maxDimension / $longest;
                $nw = max(1, (int) round($w * $ratio));
                $nh = max(1, (int) round($h * $ratio));
                $resized = imagecreatetruecolor($nw, $nh);
                imagecopyresampled($resized, $this->flatten($image), 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($image);
                $image = $resized;
            } else {
                $image = $this->flatten($image);
            }

            // Turunkan kualitas bertahap, lalu perkecil dimensi jika masih > batas
            $content = '';
            for ($pass = 0; $pass < 4; $pass++) {
                foreach ([82, 74, 66, 58, 50] as $quality) {
                    $content = $this->encodeJpeg($image, $quality);
                    if (strlen($content) <= $maxBytes) {
                        break 2;
                    }
                }

                $w = imagesx($image);
                $h = imagesy($image);
                $smaller = imagescale($image, max(1, (int) round($w * 0.85)), max(1, (int) round($h * 0.85)));
                if (! $smaller) {
                    break;
                }
                imagedestroy($image);
                $image = $smaller;
            }

            imagedestroy($image);

            return ['content' => $content, 'extension' => 'jpg', 'mime' => 'image/jpeg'];
        } catch (\Throwable $e) {
            Log::warning('[NewsImageCompressor] Gagal kompres gambar', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function encodeJpeg($image, int $quality): string
    {
        ob_start();
        imageinterlace($image, true);
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    /** Ratakan transparansi (PNG/WebP) ke latar putih agar aman jadi JPEG. */
    protected function flatten($image)
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagealphablending($canvas, true);
        imagecopy($canvas, $image, 0, 0, 0, 0, $w, $h);
        imagedestroy($image);

        return $canvas;
    }

    protected function fixOrientation($image, string $binary)
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        try {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $binary);
            rewind($stream);
            $exif = @exif_read_data($stream);
            fclose($stream);
            $orientation = (int) ($exif['Orientation'] ?? 1);
        } catch (\Throwable $e) {
            return $image;
        }

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if ($rotated) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
