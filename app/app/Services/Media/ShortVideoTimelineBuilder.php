<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Merakit & memvalidasi kontrak `timeline.json` deklaratif (Mode A/B/C)
 * lengkap dengan parameter audio dinamis, deteksi orientasi, dan path-traversal guard.
 */
class ShortVideoTimelineBuilder
{
    public const MODE_MONTAGE_BEAT = 'montage_beat';

    public const MODE_EDITORIAL_VO = 'editorial_vo';

    public const MODE_RAW_OVERLAY = 'raw_overlay';

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function build(array $input): array
    {
        $mode = (string) ($input['mode'] ?? self::MODE_MONTAGE_BEAT);
        if (! in_array($mode, [self::MODE_MONTAGE_BEAT, self::MODE_EDITORIAL_VO, self::MODE_RAW_OVERLAY], true)) {
            throw new InvalidArgumentException("Mode video tidak dikenal: {$mode}");
        }

        $maxPhotos = (int) config('social_video.output.max_photos', 12);
        $maxClips = (int) config('social_video.output.max_clips', 2);
        $maxDuration = (float) config('social_video.output.max_duration_sec', 30);

        $rawSlides = is_array($input['slides'] ?? null) ? $input['slides'] : [];
        if (empty($rawSlides)) {
            throw new InvalidArgumentException('Pilih minimal 1 foto atau klip video untuk dirender.');
        }

        $slides = [];
        $photoCount = 0;
        $clipCount = 0;
        $order = 1;

        foreach ($rawSlides as $item) {
            if (! is_array($item)) {
                continue;
            }
            $kind = ($item['kind'] ?? 'image') === 'video' ? 'video' : 'image';
            $relPath = $this->normalizePublicRelativePath((string) ($item['path'] ?? ''));
            $this->assertSafePublicPath($relPath);

            if ($kind === 'image') {
                if ($photoCount >= $maxPhotos) {
                    continue;
                }
                $photoCount++;
            } else {
                if ($clipCount >= $maxClips) {
                    continue;
                }
                $clipCount++;
            }

            $orientation = $item['orientation'] ?? $this->detectOrientation($relPath, $kind);
            if (! in_array($orientation, ['portrait', 'landscape', 'square'], true)) {
                $orientation = 'portrait';
            }

            $defaultDur = $kind === 'video' ? 3.5 : ($mode === self::MODE_MONTAGE_BEAT ? 1.8 : 3.2);
            $dur = max(0.8, min(15.0, (float) ($item['duration_sec'] ?? $defaultDur)));

            $slides[] = [
                'order' => $order++,
                'kind' => $kind,
                'path' => $relPath,
                'duration_sec' => round($dur, 2),
                'orientation' => $orientation,
                'pill_text' => Str::limit(trim((string) ($item['pill_text'] ?? '')), 32, ''),
                'title' => Str::limit(trim((string) ($item['title'] ?? '')), 36, ''),
                'subtitle' => Str::limit(trim((string) ($item['subtitle'] ?? '')), 48, ''),
                'motion' => in_array($item['motion'] ?? 'none', ['zoom_in', 'zoom_out', 'pan_left', 'pan_right', 'none'], true)
                    ? (string) ($item['motion'] ?? 'none')
                    : 'none',
                'transition_in' => in_array($item['transition_in'] ?? 'none', ['none', 'fade', 'slideleft', 'wipeleft'], true)
                    ? (string) ($item['transition_in'] ?? 'none')
                    : 'none',
            ];
        }

        if (empty($slides)) {
            throw new InvalidArgumentException('Tidak ada media valid yang dapat dimasukkan ke timeline.');
        }

        // Hitung alokasi durasi agar tetap ramah batas VPS & Reels/TikTok
        $introDur = $mode === self::MODE_MONTAGE_BEAT ? 1.5 : 0.0;
        $teaserDur = ($mode === self::MODE_MONTAGE_BEAT && $photoCount >= 2) ? 1.6 : 0.0;
        $closingDur = $mode === self::MODE_MONTAGE_BEAT ? 3.0 : 0.0;
        $voiceDuration = max(0.0, (float) ($input['audio']['voice_duration_sec'] ?? 0.0));

        if ($mode === self::MODE_EDITORIAL_VO && $voiceDuration > 2.0) {
            // Mode B: VO menjadi master clock durasi video
            $targetContentDur = min($maxDuration, max(6.0, $voiceDuration + 0.6));
            $perSlide = round($targetContentDur / count($slides), 2);
            foreach ($slides as &$s) {
                $s['duration_sec'] = max(1.2, min(8.0, $perSlide));
            }
            unset($s);
        } elseif ($mode === self::MODE_MONTAGE_BEAT) {
            $availableForSlides = max(4.0, $maxDuration - $introDur - $teaserDur - $closingDur);
            $sumSlides = array_sum(array_column($slides, 'duration_sec'));
            if ($sumSlides > $availableForSlides && $sumSlides > 0) {
                $scale = $availableForSlides / $sumSlides;
                foreach ($slides as &$s) {
                    $s['duration_sec'] = round(max(1.0, $s['duration_sec'] * $scale), 2);
                }
                unset($s);
            }
        }

        $audioInput = is_array($input['audio'] ?? null) ? $input['audio'] : [];
        $bgmPath = null;
        if (! empty($audioInput['bgm_path'])) {
            $cand = $this->normalizePublicRelativePath((string) $audioInput['bgm_path']);
            $this->assertSafePublicPath($cand);
            $bgmPath = $cand;
        }

        $voicePath = null;
        if (! empty($audioInput['voice_path'])) {
            $cand = $this->normalizePublicRelativePath((string) $audioInput['voice_path']);
            $this->assertSafePublicPath($cand);
            $voicePath = $cand;
        }

        $voiceSource = (string) ($audioInput['voice_source'] ?? ($voicePath ? 'upload' : 'none'));
        if (! in_array($voiceSource, ['none', 'gemini_tts', 'mic_record', 'upload'], true)) {
            $voiceSource = 'none';
        }

        $clipAudioMode = (string) ($audioInput['clip_audio_mode'] ?? 'mute');
        if (! in_array($clipAudioMode, ['mute', 'ambient', 'full'], true)) {
            $clipAudioMode = 'mute';
        }

        $profile = appProfile();
        $region = trim((string) ($profile?->region_name ?? '')) ?: 'Wilayah Setempat';

        $themeInput = is_array($input['theme'] ?? null) ? $input['theme'] : [];
        $theme = [
            'primary_hex' => $this->sanitizeHex((string) ($themeInput['primary_hex'] ?? config('social_video.theme.primary_hex', '#0B3B2E')), '#0B3B2E'),
            'accent_hex' => $this->sanitizeHex((string) ($themeInput['accent_hex'] ?? config('social_video.theme.accent_hex', '#D4A72C')), '#D4A72C'),
            'dark_hex' => $this->sanitizeHex((string) ($themeInput['dark_hex'] ?? config('social_video.theme.dark_hex', '#101816')), '#101816'),
            'font_family' => 'PlusJakartaSans',
        ];

        $introInput = is_array($input['intro'] ?? null) ? $input['intro'] : [];
        $closingInput = is_array($input['closing'] ?? null) ? $input['closing'] : [];

        return [
            'mode' => $mode,
            'output' => [
                'width' => (int) config('social_video.output.width', 720),
                'height' => (int) config('social_video.output.height', 1280),
                'fps' => $mode === self::MODE_RAW_OVERLAY
                    ? (int) config('social_video.output.fps_raw', 30)
                    : (int) config('social_video.output.fps_montage', 24),
                'max_duration_sec' => $maxDuration,
                'intro_duration_sec' => $introDur,
                'teaser_duration_sec' => $teaserDur,
                'closing_duration_sec' => $closingDur,
            ],
            'theme' => $theme,
            'audio' => [
                'bgm_track_id' => ! empty($audioInput['bgm_track_id']) ? (int) $audioInput['bgm_track_id'] : null,
                'bgm_path' => $bgmPath,
                'bgm_start_offset_sec' => max(0.0, min(180.0, (float) ($audioInput['bgm_start_offset_sec'] ?? 0.0))),
                'bgm_volume_db' => max(-28.0, min(-6.0, (float) ($audioInput['bgm_volume_db'] ?? ($voicePath ? -18.0 : -14.0)))),
                'clip_audio_mode' => $clipAudioMode,
                'fade_out_sec' => max(0.0, min(3.0, (float) ($audioInput['fade_out_sec'] ?? config('social_video.audio.default_fade_out_sec', 1.5)))),
                'voice_source' => $voiceSource,
                'voice_profile_id' => ! empty($audioInput['voice_profile_id']) ? (int) $audioInput['voice_profile_id'] : null,
                'voice_speed' => max(0.85, min(1.20, (float) ($audioInput['voice_speed'] ?? 1.0))),
                'voice_path' => $voicePath,
                'ducking' => array_key_exists('ducking', $audioInput) ? (bool) $audioInput['ducking'] : true,
                'target_lufs' => (float) config('social_video.audio.target_lufs', -16.0),
            ],
            'intro' => [
                'date_label' => Str::limit(trim((string) ($introInput['date_label'] ?? Str::upper(now()->locale('id')->isoFormat('D MMMM YYYY')))), 32, ''),
                'title_label' => Str::limit(trim((string) ($introInput['title_label'] ?? 'LIPUTAN')), 28, ''),
                'teaser_hooks' => is_array($introInput['teaser_hooks'] ?? null)
                    ? array_values(array_slice(array_map(fn ($h) => Str::limit(trim((string) $h), 20, ''), $introInput['teaser_hooks']), 0, 2))
                    : ['CEK LAPANGAN', 'SELENGKAPNYA'],
            ],
            'slides' => $slides,
            'captions' => is_array($input['captions'] ?? null) ? array_values($input['captions']) : [],
            'closing' => [
                'badge' => Str::limit(trim((string) ($closingInput['badge'] ?? 'REKAP KEGIATAN')), 30, ''),
                'title_lines' => is_array($closingInput['title_lines'] ?? null)
                    ? array_values(array_slice(array_map(fn ($l) => Str::limit(trim((string) $l), 32, ''), $closingInput['title_lines']), 0, 3))
                    : [Str::limit($region, 32, '')],
                'leader_label' => Str::limit(trim((string) ($closingInput['leader_label'] ?? '')), 50, ''),
                'contact_label' => Str::limit(trim((string) ($closingInput['contact_label'] ?? '')), 30, ''),
                'contact_value' => Str::limit(trim((string) ($closingInput['contact_value'] ?? '')), 48, ''),
                'footer' => Str::limit(trim((string) ($closingInput['footer'] ?? $region)), 56, ''),
            ],
            'overlay_slots' => [
                'hook' => Str::limit(trim((string) ($input['hook_text'] ?? '')), 48, ''),
                'info' => Str::limit(trim((string) ($input['info_text'] ?? '')), 54, ''),
                'cta' => Str::limit(trim((string) ($input['cta_text'] ?? '')), 54, ''),
            ],
            'meta' => [
                'requested_wa_phone' => isset($input['requested_wa_phone']) ? trim((string) $input['requested_wa_phone']) : null,
                'vo_script' => Str::limit(trim((string) ($input['vo_script'] ?? '')), 600, ''),
            ],
        ];
    }

    public function detectOrientation(string $relPath, string $kind = 'image'): string
    {
        if ($kind === 'video') {
            return 'portrait';
        }

        try {
            $abs = Storage::disk('public')->path($relPath);
            if (! is_file($abs)) {
                return 'portrait';
            }
            $info = @getimagesize($abs);
            if (! $info || empty($info[0]) || empty($info[1])) {
                return 'portrait';
            }
            $ratio = $info[0] / max(1, $info[1]);
            if ($ratio <= 0.85) {
                return 'portrait';
            }
            if ($ratio >= 1.15) {
                return 'landscape';
            }

            return 'square';
        } catch (\Throwable) {
            return 'portrait';
        }
    }

    public function normalizePublicRelativePath(string $path): string
    {
        $clean = ltrim(str_replace('\\', '/', trim($path)), '/');
        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8);
        }

        return $clean;
    }

    public function assertSafePublicPath(string $relPath): void
    {
        if ($relPath === '' || str_contains($relPath, '..') || str_contains($relPath, "\0") || preg_match('#^[a-zA-Z]:#', $relPath)) {
            throw new InvalidArgumentException("Path media tidak aman: {$relPath}");
        }
    }

    protected function sanitizeHex(string $hex, string $fallback): string
    {
        $hex = trim($hex);
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $hex)) {
            return strtoupper($hex);
        }

        return $fallback;
    }
}
