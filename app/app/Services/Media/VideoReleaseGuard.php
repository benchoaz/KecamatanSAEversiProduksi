<?php

namespace App\Services\Media;

use App\Services\UmkmVideoRenderService;
use Symfony\Component\Process\Process;

/**
 * Technical Release Guard (adaptasi master_mp4.py Nalar Sinema v3.1).
 * Memastikan MP4 output valid, memiliki atom `moov` sebelum `mdat` (+faststart),
 * bebas frame korup saat full decode, dan mengekstrak gambar cover representatif.
 */
class VideoReleaseGuard
{
    public function __construct(
        protected UmkmVideoRenderService $probeService
    ) {}

    /**
     * @return array{ok: bool, faststart: bool, size_bytes: int, duration_sec: float, width: int, height: int, errors: array<int, string>, wa_oversized: bool}
     */
    public function verify(string $absMp4Path, bool $runFullDecode = true): array
    {
        $errors = [];

        if (! is_file($absMp4Path)) {
            return [
                'ok' => false,
                'faststart' => false,
                'size_bytes' => 0,
                'duration_sec' => 0.0,
                'width' => 0,
                'height' => 0,
                'errors' => ['File MP4 output tidak ditemukan.'],
                'wa_oversized' => false,
            ];
        }

        $sizeBytes = (int) filesize($absMp4Path);
        $maxBytes = (int) config('social_video.output.max_size_bytes', 25 * 1024 * 1024);
        $waMaxBytes = (int) config('social_video.output.wa_max_bytes', 15_500_000);

        if ($sizeBytes < 50 * 1024) {
            $errors[] = 'Ukuran file MP4 terlalu kecil (< 50 KB), kemungkinan render korup.';
        }
        if ($sizeBytes > $maxBytes) {
            $errors[] = 'Ukuran file MP4 melebihi batas 25 MB.';
        }

        $faststart = $this->isFaststartMoovBeforeMdat($absMp4Path);
        if (! $faststart) {
            $errors[] = 'Atom MP4 moov belum berada sebelum mdat (+faststart gagal).';
        }

        $duration = 0.0;
        $width = 0;
        $height = 0;

        if ($this->probeService->isFfmpegAvailable()) {
            $probe = $this->probeService->probe($absMp4Path);
            if (! ($probe['success'] ?? false)) {
                $errors[] = 'ffprobe gagal membaca metadata MP4: '.($probe['error'] ?? '');
            } else {
                $duration = (float) ($probe['duration'] ?? 0);
                $width = (int) ($probe['width'] ?? 0);
                $height = (int) ($probe['height'] ?? 0);

                $expectedW = (int) config('social_video.output.width', 720);
                $expectedH = (int) config('social_video.output.height', 1280);
                if ($width !== $expectedW || $height !== $expectedH) {
                    $errors[] = "Dimensi video ({$width}x{$height}) tidak sesuai target ({$expectedW}x{$expectedH}).";
                }

                $minDur = (float) config('social_video.output.min_duration_sec', 6);
                $maxDur = (float) config('social_video.output.max_duration_sec', 30) + 5.0;
                if ($duration < $minDur || $duration > $maxDur) {
                    $errors[] = "Durasi video ({$duration} dtk) di luar toleransi {$minDur}–{$maxDur} dtk.";
                }
            }

            if ($runFullDecode && empty($errors)) {
                $p = new Process(['nice', '-n', '15', 'ffmpeg', '-v', 'error', '-i', $absMp4Path, '-f', 'null', '-']);
                $p->setTimeout(40);
                $p->run();
                if (! $p->isSuccessful() || trim($p->getErrorOutput()) !== '') {
                    $errors[] = 'Full decode menemukan error pada frame MP4.';
                }
            }
        }

        return [
            'ok' => empty($errors),
            'faststart' => $faststart,
            'size_bytes' => $sizeBytes,
            'duration_sec' => $duration,
            'width' => $width,
            'height' => $height,
            'errors' => $errors,
            'wa_oversized' => $sizeBytes > $waMaxBytes,
        ];
    }

    /**
     * Inspeksi binary top-level box MP4 murni di PHP: memastikan atom `moov` muncul sebelum `mdat`.
     */
    public function isFaststartMoovBeforeMdat(string $absMp4Path): bool
    {
        $fh = @fopen($absMp4Path, 'rb');
        if (! $fh) {
            return false;
        }

        try {
            $offset = 0;
            $fileSize = (int) filesize($absMp4Path);
            $moovPos = null;
            $mdatPos = null;
            $guard = 0;

            while ($offset + 8 <= $fileSize && $guard < 64) {
                $guard++;
                if (fseek($fh, $offset) !== 0) {
                    break;
                }
                $header = fread($fh, 8);
                if ($header === false || strlen($header) < 8) {
                    break;
                }

                $unpacked = unpack('Nsize/a4type', $header);
                $size = (int) ($unpacked['size'] ?? 0);
                $type = (string) ($unpacked['type'] ?? '');

                if ($size === 1) {
                    $ext = fread($fh, 8);
                    if ($ext === false || strlen($ext) < 8) {
                        break;
                    }
                    $size = (int) unpack('J', $ext)[1];
                } elseif ($size === 0) {
                    $size = $fileSize - $offset;
                }

                if ($size < 8) {
                    break;
                }

                if ($type === 'moov' && $moovPos === null) {
                    $moovPos = $offset;
                } elseif ($type === 'mdat' && $mdatPos === null) {
                    $mdatPos = $offset;
                }

                if ($moovPos !== null && $mdatPos !== null) {
                    break;
                }

                $offset += $size;
            }

            return $moovPos !== null && ($mdatPos === null || $moovPos < $mdatPos);
        } finally {
            fclose($fh);
        }
    }

    public function extractCover(string $absMp4Path, string $outputJpgAbs): bool
    {
        return $this->probeService->extractThumbnailFrame($absMp4Path, $outputJpgAbs);
    }
}
