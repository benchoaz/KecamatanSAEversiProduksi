<?php

namespace App\Traits;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait ImageOptimizer
{
    /**
     * Optimize image: Resize to max width and convert to WebP.
     *
     * @return string|false Path to the stored optimized image
     */
    public function optimizeAndStore(UploadedFile $file, string $directory, int $maxWidth = 1200, int $quality = 80, string $disk = 'public')
    {
        try {
            $tempPath = $file->getRealPath();
            if (! $tempPath || ! is_file($tempPath)) {
                return false;
            }

            // Guard against decompression bombs / invalid images before decoding into GD
            $imgInfo = @getimagesize($tempPath);
            if ($imgInfo === false) {
                \Log::warning('Image Optimization rejected invalid image file.');

                return false;
            }
            $origWidth = (int) ($imgInfo[0] ?? 0);
            $origHeight = (int) ($imgInfo[1] ?? 0);
            if ($origWidth <= 0 || $origHeight <= 0 || $origWidth > 8000 || $origHeight > 8000) {
                \Log::warning("Image Optimization rejected abnormal dimensions: {$origWidth}x{$origHeight}");

                return false;
            }

            // 1. Create image resource based on server-detected MIME type (never client extension)
            $mime = strtolower((string) ($file->getMimeType() ?: ($imgInfo['mime'] ?? '')));
            switch ($mime) {
                case 'image/jpeg':
                case 'image/jpg':
                    $image = @imagecreatefromjpeg($tempPath);
                    break;
                case 'image/png':
                    $image = @imagecreatefrompng($tempPath);
                    if ($image) {
                        // Preserve transparency for PNG
                        imagepalettetotruecolor($image);
                        imagealphablending($image, true);
                        imagesavealpha($image, true);
                    }
                    break;
                case 'image/webp':
                    $image = @imagecreatefromwebp($tempPath);
                    break;
                default:
                    \Log::warning('Image Optimization rejected unsupported MIME: '.$mime);

                    return false;
            }

            if (! $image) {
                \Log::warning('Image Optimization failed to decode image for MIME: '.$mime);

                return false;
            }

            // 2. Get original dimensions
            $width = imagesx($image);
            $height = imagesy($image);

            // 3. Resize if needed
            if ($width > $maxWidth) {
                $newWidth = $maxWidth;
                $newHeight = (int) ($height * ($maxWidth / $width));

                $resizedImage = imagecreatetruecolor($newWidth, $newHeight);

                // Handle transparency for resized image
                imagealphablending($resizedImage, false);
                imagesavealpha($resizedImage, true);
                $transparent = imagecolorallocatealpha($resizedImage, 255, 255, 255, 127);
                imagefilledrectangle($resizedImage, 0, 0, $newWidth, $newHeight, $transparent);

                imagecopyresampled($resizedImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagedestroy($image);
                $image = $resizedImage;
            }

            // 5. Save image to a temporary buffer
            ob_start();
            if (function_exists('imagewebp')) {
                imagewebp($image, null, $quality);
                $content = ob_get_clean();
                $filename = Str::random(40).'.webp';
            } else {
                // Fallback to JPEG if WebP is not supported
                imagejpeg($image, null, $quality);
                $content = ob_get_clean();
                $filename = Str::random(40).'.jpg';
            }

            $finalPath = $directory.'/'.$filename;
            imagedestroy($image);

            // 6. Store to disk
            Storage::disk($disk)->put($finalPath, $content);

            return $finalPath;
        } catch (\Throwable $e) {
            \Log::error('Image Optimization Failed: '.$e->getMessage());

            return false;
        }
    }
}
