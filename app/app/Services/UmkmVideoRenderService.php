<?php

namespace App\Services;

use Symfony\Component\Process\Process;

/**
 * Safe FFmpeg / FFprobe wrapper for burning GD PNG overlays and Voice Over audio
 * onto vertical 720x1280 UMKM promotional videos under strict VPS CPU/RAM guardrails.
 */
class UmkmVideoRenderService
{
    public function isFfmpegAvailable(): bool
    {
        $p = new Process(['ffmpeg', '-version']);
        $p->setTimeout(5);
        $p->run();

        return $p->isSuccessful();
    }

    /**
     * Inspect video or audio file via ffprobe (array args, no shell).
     *
     * @return array{success: bool, duration: float, width: int, height: int, has_audio: bool, error?: string}
     */
    public function probe(string $absPath): array
    {
        if (! is_file($absPath)) {
            return ['success' => false, 'duration' => 0.0, 'width' => 0, 'height' => 0, 'has_audio' => false, 'error' => 'File tidak ditemukan.'];
        }

        $p = new Process([
            'ffprobe',
            '-v', 'error',
            '-print_format', 'json',
            '-show_format',
            '-show_streams',
            $absPath,
        ]);
        $p->setTimeout(15);
        $p->run();

        if (! $p->isSuccessful()) {
            return [
                'success' => false,
                'duration' => 0.0,
                'width' => 0,
                'height' => 0,
                'has_audio' => false,
                'error' => trim($p->getErrorOutput()) ?: 'ffprobe gagal membaca media.',
            ];
        }

        $data = json_decode($p->getOutput(), true);
        if (! is_array($data)) {
            return ['success' => false, 'duration' => 0.0, 'width' => 0, 'height' => 0, 'has_audio' => false, 'error' => 'Output ffprobe tidak valid.'];
        }

        $duration = (float) ($data['format']['duration'] ?? 0);
        $width = 0;
        $height = 0;
        $hasAudio = false;

        foreach ((array) ($data['streams'] ?? []) as $stream) {
            if (($stream['codec_type'] ?? '') === 'video' && $width === 0) {
                $width = (int) ($stream['width'] ?? 0);
                $height = (int) ($stream['height'] ?? 0);
                if ($duration <= 0 && ! empty($stream['duration'])) {
                    $duration = (float) $stream['duration'];
                }
            }
            if (($stream['codec_type'] ?? '') === 'audio') {
                $hasAudio = true;
            }
        }

        return [
            'success' => true,
            'duration' => round($duration, 2),
            'width' => $width,
            'height' => $height,
            'has_audio' => $hasAudio,
        ];
    }

    /**
     * Build the exact FFmpeg CLI argument array (testable without executing ffmpeg).
     *
     * @param  array{hook?: ?string, info?: ?string, cta?: ?string}  $overlayPngs
     * @param  array{video_duration: float, video_has_audio: bool, vo_duration: float}  $meta
     * @return array<int, string>
     */
    public function buildCommand(
        string $rawVideoAbs,
        ?string $voAudioAbs,
        array $overlayPngs,
        string $outputAbs,
        array $meta
    ): array {
        $width = (int) config('umkm_prompt.video_studio.output_width', 720);
        $height = (int) config('umkm_prompt.video_studio.output_height', 1280);

        $videoDur = max(1.0, (float) ($meta['video_duration'] ?? 5.0));
        $voDur = max(0.0, (float) ($meta['vo_duration'] ?? 0.0));
        $videoHasAudio = (bool) ($meta['video_has_audio'] ?? false);

        // If VO is slightly longer than video (up to +2.5s), freeze last frame gently via tpad
        $tpadSec = 0.0;
        $atempo = 1.0;
        if ($voAudioAbs && $voDur > $videoDur + 0.15) {
            $diff = $voDur - $videoDur;
            if ($diff <= 2.5) {
                $tpadSec = round($diff + 0.2, 2);
            } else {
                $tpadSec = 2.5;
                $targetDur = $videoDur + $tpadSec;
                $atempo = min(1.18, round($voDur / max(1.0, $targetDur), 2));
            }
        }
        $finalDur = round($videoDur + $tpadSec, 2);

        $cmd = ['nice', '-n', '15', 'ffmpeg', '-y', '-hide_banner', '-loglevel', 'error', '-i', $rawVideoAbs];

        $inputIdx = 1;
        $voInputIdx = null;
        if ($voAudioAbs && is_file($voAudioAbs)) {
            $cmd[] = '-i';
            $cmd[] = $voAudioAbs;
            $voInputIdx = $inputIdx++;
        }

        $overlayInputs = [];
        foreach (['hook', 'info', 'cta'] as $slot) {
            $png = $overlayPngs[$slot] ?? null;
            if ($png && is_file($png)) {
                $cmd[] = '-i';
                $cmd[] = $png;
                $overlayInputs[$slot] = $inputIdx++;
            }
        }

        // Video filter chain: scale+crop to 720x1280 30fps, optional tpad, then timed PNG overlays
        $vChain = "[0:v]scale={$width}:{$height}:force_original_aspect_ratio=increase,crop={$width}:{$height},fps=30,format=yuv420p";
        if ($tpadSec > 0) {
            $vChain .= ",tpad=stop_mode=clone:stop_duration={$tpadSec}";
        }
        $vChain .= '[v0]';

        $filters = [$vChain];
        $curLabel = 'v0';

        $hookEnd = min(3.2, max(1.5, round($finalDur * 0.35, 2)));
        $ctaStart = max($hookEnd, round($finalDur - 3.0, 2));

        $timings = [
            'hook' => [0.0, $hookEnd],
            'info' => [$hookEnd, $ctaStart],
            'cta' => [$ctaStart, $finalDur],
        ];

        $step = 1;
        foreach (['hook', 'info', 'cta'] as $slot) {
            if (! isset($overlayInputs[$slot])) {
                continue;
            }
            [$tStart, $tEnd] = $timings[$slot];
            if ($tEnd <= $tStart) {
                continue;
            }
            $nextLabel = "v{$step}";
            $inIdx = $overlayInputs[$slot];
            $filters[] = "[{$curLabel}][{$inIdx}:v]overlay=0:0:enable='between(t,{$tStart},{$tEnd})'[{$nextLabel}]";
            $curLabel = $nextLabel;
            $step++;
        }

        // Audio filter chain
        $audioMap = null;
        if ($voInputIdx !== null) {
            $voFilter = "[{$voInputIdx}:a]";
            if ($atempo > 1.01) {
                $voFilter .= "atempo={$atempo},";
            }
            $voFilter .= 'volume=1.0[voa]';
            $filters[] = $voFilter;

            if ($videoHasAudio) {
                // Auto-ducking: lower original video audio to 22% while VO plays
                $filters[] = '[0:a]volume=0.22[origa]';
                $filters[] = '[origa][voa]amix=inputs=2:duration=first:dropout_transition=2[aout]';
                $audioMap = '[aout]';
            } else {
                $audioMap = '[voa]';
            }
        } elseif ($videoHasAudio) {
            $audioMap = '0:a';
        }

        $cmd[] = '-filter_complex';
        $cmd[] = implode(';', $filters);
        $cmd[] = '-map';
        $cmd[] = "[{$curLabel}]";

        if ($audioMap !== null) {
            $cmd[] = '-map';
            $cmd[] = $audioMap;
            $cmd[] = '-c:a';
            $cmd[] = 'aac';
            $cmd[] = '-b:a';
            $cmd[] = '128k';
            $cmd[] = '-ar';
            $cmd[] = '44100';
            $cmd[] = '-ac';
            $cmd[] = '2';
        } else {
            $cmd[] = '-an';
        }

        $cmd = array_merge($cmd, [
            '-threads', '1',
            '-c:v', 'libx264',
            '-profile:v', 'main',
            '-pix_fmt', 'yuv420p',
            '-preset', 'ultrafast',
            '-crf', '24',
            '-t', (string) min(22.5, $finalDur),
            '-movflags', '+faststart',
            $outputAbs,
        ]);

        return $cmd;
    }

    /**
     * Execute FFmpeg render safely with strict timeout & input validation.
     *
     * @param  array{hook?: ?string, info?: ?string, cta?: ?string}  $overlayPngs
     * @return array{success: bool, duration?: float, size_bytes?: int, error?: string}
     */
    public function render(string $rawVideoAbs, ?string $voAudioAbs, array $overlayPngs, string $outputAbs): array
    {
        if (! $this->isFfmpegAvailable()) {
            return ['success' => false, 'error' => 'FFmpeg belum terpasang di server.'];
        }

        $vProbe = $this->probe($rawVideoAbs);
        if (! $vProbe['success']) {
            return ['success' => false, 'error' => 'Video mentah tidak valid: '.($vProbe['error'] ?? '')];
        }

        $maxDur = (float) config('umkm_prompt.video_studio.max_duration_sec', 20);
        if ($vProbe['duration'] > $maxDur + 1.0) {
            return ['success' => false, 'error' => "Durasi video terlalu panjang ({$vProbe['duration']} dtk). Maksimal {$maxDur} detik agar VPS tetap ringan."];
        }

        $voDur = 0.0;
        if ($voAudioAbs && is_file($voAudioAbs)) {
            $aProbe = $this->probe($voAudioAbs);
            if ($aProbe['success']) {
                $voDur = $aProbe['duration'];
            }
        }

        $cmd = $this->buildCommand($rawVideoAbs, $voAudioAbs, $overlayPngs, $outputAbs, [
            'video_duration' => $vProbe['duration'],
            'video_has_audio' => $vProbe['has_audio'],
            'vo_duration' => $voDur,
        ]);

        $timeout = (int) config('umkm_prompt.video_studio.render_timeout_sec', 90);
        $process = new Process($cmd);
        $process->setTimeout($timeout);
        $process->run();

        if (! $process->isSuccessful() || ! is_file($outputAbs) || filesize($outputAbs) < 1024) {
            return [
                'success' => false,
                'error' => 'Render FFmpeg gagal: '.mb_substr(trim($process->getErrorOutput() ?: $process->getOutput()), 0, 300),
            ];
        }

        return [
            'success' => true,
            'duration' => max($vProbe['duration'], min($vProbe['duration'] + 2.5, $voDur)),
            'size_bytes' => (int) filesize($outputAbs),
        ];
    }

    /**
     * Extract 1 crisp JPEG frame from an uploaded citizen video for Etalase/poster thumbnail.
     */
    public function extractThumbnailFrame(string $videoAbs, string $outputJpgAbs): bool
    {
        if (! is_file($videoAbs) || ! $this->isFfmpegAvailable()) {
            return false;
        }

        $dir = dirname($outputJpgAbs);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        foreach (['1.2', '0.1'] as $seek) {
            $p = new Process([
                'nice', '-n', '15',
                'ffmpeg', '-y', '-hide_banner', '-loglevel', 'error',
                '-ss', $seek,
                '-i', $videoAbs,
                '-frames:v', '1',
                '-q:v', '2',
                $outputJpgAbs,
            ]);
            $p->setTimeout(15);
            $p->run();

            if ($p->isSuccessful() && is_file($outputJpgAbs) && filesize($outputJpgAbs) > 512) {
                return true;
            }
        }

        return false;
    }
}
