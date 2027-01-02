<?php

namespace App\Services\Media;

use App\Services\UmkmVideoOverlayService;
use App\Services\UmkmVideoRenderService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Mesin render video 9:16 hemat RAM (< 260 MiB peak di container 448 MiB).
 * Strategi: render 1 segmen per 1 chunk MP4 sementara (nice -n 15, -threads 1),
 * gabungkan via FFmpeg concat demuxer (-c copy), lalu 1 pass audio mix + subtitle + faststart.
 */
class ShortVideoRenderEngine
{
    public function __construct(
        protected ShortVideoCardRenderer $cardRenderer,
        protected ShortVideoSubtitleService $subtitleService,
        protected ShortVideoAudioService $audioService,
        protected UmkmVideoRenderService $probeService,
        protected UmkmVideoOverlayService $overlayService
    ) {}

    /**
     * @param  array<string, mixed>  $timeline
     * @return array{success: bool, duration_sec?: float, size_bytes?: int, error?: string}
     */
    public function renderFromTimeline(array $timeline, string $outputAbs, string $tempDir): array
    {
        if (! $this->probeService->isFfmpegAvailable()) {
            return ['success' => false, 'error' => 'FFmpeg belum terpasang di server.'];
        }

        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $mode = (string) ($timeline['mode'] ?? 'montage_beat');
        $width = (int) ($timeline['output']['width'] ?? 720);
        $height = (int) ($timeline['output']['height'] ?? 1280);
        $fps = (int) ($timeline['output']['fps'] ?? 24);
        $theme = (array) ($timeline['theme'] ?? []);
        $slides = (array) ($timeline['slides'] ?? []);
        $audioCfg = (array) ($timeline['audio'] ?? []);
        $clipAudioMode = (string) ($audioCfg['clip_audio_mode'] ?? 'mute');
        $includeClipAudio = in_array($clipAudioMode, ['ambient', 'full'], true);

        $chunkPaths = [];
        $totalDuration = 0.0;
        $anyClipHasAudio = false;

        try {
            // 1. Segmen Intro Cepat (Mode A)
            $introDur = (float) ($timeline['output']['intro_duration_sec'] ?? 0);
            if ($mode === ShortVideoTimelineBuilder::MODE_MONTAGE_BEAT && $introDur >= 0.8) {
                $halfDur = round($introDur / 2, 2);
                $intro1Png = $this->cardRenderer->renderIntroCard((string) ($timeline['intro']['date_label'] ?? ''), $theme, "{$tempDir}/intro_1.png", false);
                $intro2Png = $this->cardRenderer->renderIntroCard((string) ($timeline['intro']['title_label'] ?? ''), $theme, "{$tempDir}/intro_2.png", true);
                $c1 = "{$tempDir}/seg_intro_1.mp4";
                $c2 = "{$tempDir}/seg_intro_2.mp4";
                $this->renderStaticImageChunk($intro1Png, $halfDur, $width, $height, $fps, $c1);
                $this->renderStaticImageChunk($intro2Png, $halfDur, $width, $height, $fps, $c2);
                $chunkPaths[] = $c1;
                $chunkPaths[] = $c2;
                $totalDuration += ($halfDur * 2);
            }

            // 2. Segmen 3-Row Split-Screen Teaser (Mode A)
            $teaserDur = (float) ($timeline['output']['teaser_duration_sec'] ?? 0);
            if ($mode === ShortVideoTimelineBuilder::MODE_MONTAGE_BEAT && $teaserDur >= 0.8) {
                $photoAbs = [];
                foreach ($slides as $s) {
                    if (($s['kind'] ?? 'image') === 'image') {
                        $abs = Storage::disk('public')->path((string) $s['path']);
                        if (is_file($abs)) {
                            $photoAbs[] = $this->cardRenderer->prepareResizedImage($abs, "{$tempDir}/t_".count($photoAbs).'.jpg', 1080);
                        }
                    }
                    if (count($photoAbs) >= 3) {
                        break;
                    }
                }
                if (! empty($photoAbs)) {
                    $hooks = (array) ($timeline['intro']['teaser_hooks'] ?? ['CEK LAPANGAN', 'SELENGKAPNYA']);
                    $tHalf = round($teaserDur / 2, 2);
                    foreach (array_slice($hooks, 0, 2) as $hi => $hText) {
                        $tPng = $this->cardRenderer->renderThreeRowTeaser($photoAbs, (string) $hText, $theme, "{$tempDir}/teaser_{$hi}.png");
                        $tc = "{$tempDir}/seg_teaser_{$hi}.mp4";
                        $this->renderStaticImageChunk($tPng, $tHalf, $width, $height, $fps, $tc);
                        $chunkPaths[] = $tc;
                        $totalDuration += $tHalf;
                    }
                }
            }

            // 3. Segmen Konten Utama (per foto / klip video)
            foreach ($slides as $idx => $slide) {
                $relPath = (string) ($slide['path'] ?? '');
                $absSrc = Storage::disk('public')->path($relPath);
                if (! is_file($absSrc)) {
                    continue;
                }
                $dur = max(0.8, (float) ($slide['duration_sec'] ?? 2.0));
                $kind = (string) ($slide['kind'] ?? 'image');
                $orientation = (string) ($slide['orientation'] ?? 'portrait');
                $chunkOut = sprintf('%s/seg_slide_%02d.mp4', $tempDir, $idx);

                $overlayPng = null;
                if ($mode === ShortVideoTimelineBuilder::MODE_MONTAGE_BEAT) {
                    $overlayPng = $this->cardRenderer->renderSlideOverlay(
                        (string) ($slide['pill_text'] ?? ''),
                        (string) ($slide['title'] ?? ''),
                        (string) ($slide['subtitle'] ?? ''),
                        $theme,
                        "{$tempDir}/ov_{$idx}.png"
                    );
                } elseif ($mode === ShortVideoTimelineBuilder::MODE_RAW_OVERLAY) {
                    $slots = (array) ($timeline['overlay_slots'] ?? []);
                    $hook = (string) ($slots['hook'] ?? '');
                    $info = (string) ($slots['info'] ?? '');
                    $cta = (string) ($slots['cta'] ?? '');
                    if ($hook !== '' || $info !== '' || $cta !== '') {
                        $overlayPng = $this->cardRenderer->renderSlideOverlay(
                            $hook,
                            $info,
                            $cta,
                            $theme,
                            "{$tempDir}/ov_raw_{$idx}.png"
                        );
                    }
                }

                if ($kind === 'video') {
                    $probe = $this->probeService->probe($absSrc);
                    $hasAudio = $includeClipAudio && ($probe['has_audio'] ?? false);
                    if ($hasAudio) {
                        $anyClipHasAudio = true;
                    }
                    $this->renderVideoClipChunk($absSrc, $overlayPng, $dur, $width, $height, $fps, $chunkOut, $hasAudio);
                } else {
                    $resized = $this->cardRenderer->prepareResizedImage(
                        $absSrc,
                        "{$tempDir}/rs_{$idx}.jpg",
                        (int) config('social_video.output.max_input_px', 1440)
                    );
                    $this->renderPhotoChunk($resized, $overlayPng, $orientation, $dur, $width, $height, $fps, $chunkOut);
                }

                $chunkPaths[] = $chunkOut;
                $totalDuration += $dur;
            }

            // 4. Segmen Closing Summary Card (Mode A)
            $closingDur = (float) ($timeline['output']['closing_duration_sec'] ?? 0);
            if ($mode === ShortVideoTimelineBuilder::MODE_MONTAGE_BEAT && $closingDur >= 1.0) {
                $closingPng = $this->cardRenderer->renderClosingCard((array) ($timeline['closing'] ?? []), $theme, "{$tempDir}/closing.png");
                $cClose = "{$tempDir}/seg_closing.mp4";
                $this->renderStaticImageChunk($closingPng, $closingDur, $width, $height, $fps, $cClose);
                $chunkPaths[] = $cClose;
                $totalDuration += $closingDur;
            }

            if (empty($chunkPaths)) {
                return ['success' => false, 'error' => 'Tidak ada segmen media yang berhasil dirender.'];
            }

            // 5. Concat demuxer (-c copy) tanpa re-encode video
            $concatList = "{$tempDir}/concat.txt";
            $lines = array_map(fn ($p) => "file '".str_replace("'", "'\\''", $p)."'", $chunkPaths);
            file_put_contents($concatList, implode("\n", $lines));

            $silentConcat = "{$tempDir}/concat_all.mp4";
            $this->runProcess([
                'nice', '-n', '15', 'ffmpeg', '-y', '-hide_banner', '-loglevel', 'error',
                '-f', 'concat', '-safe', '0', '-i', $concatList,
                '-c', 'copy',
                $silentConcat,
            ], 45);

            // 6. Opsional: buat file subtitle ASS untuk Mode B
            $assAbs = null;
            if ($mode === ShortVideoTimelineBuilder::MODE_EDITORIAL_VO && ! empty($timeline['captions'])) {
                $assContent = $this->subtitleService->buildAssContent((array) $timeline['captions']);
                $assAbs = "{$tempDir}/subs.ass";
                file_put_contents($assAbs, $assContent);
            }

            // 7. Pass terakhir: Mixing Audio Dinamis + Subtitle Burn-in + Faststart
            $bgmAbs = null;
            if (! empty($audioCfg['bgm_path'])) {
                $cand = Storage::disk('public')->path((string) $audioCfg['bgm_path']);
                if (is_file($cand)) {
                    $bgmAbs = $cand;
                }
            }
            $voiceAbs = null;
            if (! empty($audioCfg['voice_path'])) {
                $cand = Storage::disk('public')->path((string) $audioCfg['voice_path']);
                if (is_file($cand)) {
                    $voiceAbs = $cand;
                }
            }

            $outDir = dirname($outputAbs);
            if (! is_dir($outDir)) {
                @mkdir($outDir, 0775, true);
            }

            $muxCmd = $this->audioService->buildFinalMuxCommand(
                $silentConcat,
                $outputAbs,
                round($totalDuration, 2),
                $audioCfg,
                $bgmAbs,
                $voiceAbs,
                $assAbs,
                $anyClipHasAudio
            );
            $this->runProcess($muxCmd, 60);

            if (! is_file($outputAbs) || filesize($outputAbs) < 1024) {
                return ['success' => false, 'error' => 'File output render tidak terbentuk atau kosong.'];
            }

            return [
                'success' => true,
                'duration_sec' => round($totalDuration, 2),
                'size_bytes' => (int) filesize($outputAbs),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => Str::limit($e->getMessage(), 300),
            ];
        }
    }

    protected function renderStaticImageChunk(string $pngAbs, float $duration, int $w, int $h, int $fps, string $outAbs): void
    {
        $this->runProcess([
            'nice', '-n', '15', 'ffmpeg', '-y', '-hide_banner', '-loglevel', 'error',
            '-loop', '1', '-t', number_format($duration, 2, '.', ''), '-i', $pngAbs,
            '-vf', "scale={$w}:{$h},fps={$fps},format=yuv420p",
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '24', '-maxrate', '2500k', '-bufsize', '5000k',
            '-threads', '1', '-an', $outAbs,
        ], 30);
    }

    protected function renderPhotoChunk(string $imgAbs, ?string $overlayPngAbs, string $orientation, float $duration, int $w, int $h, int $fps, string $outAbs): void
    {
        $cmd = [
            'nice', '-n', '15', 'ffmpeg', '-y', '-hide_banner', '-loglevel', 'error',
            '-loop', '1', '-t', number_format($duration, 2, '.', ''), '-i', $imgAbs,
        ];

        $filters = [];
        if ($orientation === 'portrait') {
            $filters[] = "[0:v]scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},fps={$fps},format=yuv420p[base]";
        } else {
            // Smart Orientation Framing: latar boxblur gelap + foto landscape/square utuh di tengah
            $fgW = $w - 48;
            $filters[] = '[0:v]split=2[bg][fg]';
            $filters[] = "[bg]scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},boxblur=20:2,eq=brightness=-0.18[bgblur]";
            $filters[] = "[fg]scale={$fgW}:-2:force_original_aspect_ratio=decrease[fgscaled]";
            $filters[] = "[bgblur][fgscaled]overlay=(W-w)/2:(H-h)/2,fps={$fps},format=yuv420p[base]";
        }

        $vOut = '[base]';
        if ($overlayPngAbs && is_file($overlayPngAbs)) {
            $cmd[] = '-i';
            $cmd[] = $overlayPngAbs;
            $filters[] = '[base][1:v]overlay=0:0[vov]';
            $vOut = '[vov]';
        }

        $cmd = array_merge($cmd, [
            '-filter_complex', implode(';', $filters),
            '-map', $vOut,
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '24', '-maxrate', '2500k', '-bufsize', '5000k',
            '-threads', '1', '-an', $outAbs,
        ]);

        $this->runProcess($cmd, 35);
    }

    protected function renderVideoClipChunk(string $vidAbs, ?string $overlayPngAbs, float $duration, int $w, int $h, int $fps, string $outAbs, bool $keepAudio): void
    {
        $cmd = [
            'nice', '-n', '15', 'ffmpeg', '-y', '-hide_banner', '-loglevel', 'error',
            '-t', number_format($duration, 2, '.', ''), '-i', $vidAbs,
        ];

        $filters = ["[0:v]scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},fps={$fps},format=yuv420p[base]"];
        $vOut = '[base]';
        if ($overlayPngAbs && is_file($overlayPngAbs)) {
            $cmd[] = '-i';
            $cmd[] = $overlayPngAbs;
            $filters[] = '[base][1:v]overlay=0:0[vov]';
            $vOut = '[vov]';
        }

        $cmd = array_merge($cmd, [
            '-filter_complex', implode(';', $filters),
            '-map', $vOut,
        ]);

        if ($keepAudio) {
            $cmd = array_merge($cmd, ['-map', '0:a?', '-c:a', 'aac', '-b:a', '128k', '-ar', '44100', '-ac', '2']);
        } else {
            $cmd[] = '-an';
        }

        $cmd = array_merge($cmd, [
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '24', '-maxrate', '2500k', '-bufsize', '5000k',
            '-threads', '1', $outAbs,
        ]);

        $this->runProcess($cmd, 45);
    }

    /**
     * @param  array<int, string>  $cmd
     */
    protected function runProcess(array $cmd, int $timeout): void
    {
        $p = new Process($cmd);
        $p->setTimeout($timeout);
        $p->run();

        if (! $p->isSuccessful()) {
            throw new \RuntimeException('FFmpeg gagal: '.mb_substr(trim($p->getErrorOutput() ?: $p->getOutput()), 0, 280));
        }
    }
}
