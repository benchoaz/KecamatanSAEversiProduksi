<?php

namespace App\Services\Media;

/**
 * Generator subtitle dinamis format ASS (Advanced SubStation Alpha) untuk Mode B/C.
 * Mengunci safe-rect portrait TikTok/Reels (maks 2 baris, <= 42 karakter per baris).
 */
class ShortVideoSubtitleService
{
    public const MAX_CHARS_PER_LINE = 42;

    public const MAX_LINES = 2;

    /**
     * Pecah naskah VO menjadi cues berwaktu proporsional berdasarkan panjang kata.
     *
     * @return array<int, array{start_sec: float, end_sec: float, text: string}>
     */
    public function buildCuesFromScript(string $script, float $totalDurationSec): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($script)) ?? '');
        if ($clean === '' || $totalDurationSec <= 0.5) {
            return [];
        }

        $words = explode(' ', $clean);
        $chunks = [];
        $buf = '';

        foreach ($words as $word) {
            $cand = $buf === '' ? $word : "{$buf} {$word}";
            if (mb_strlen($cand) <= self::MAX_CHARS_PER_LINE * self::MAX_LINES) {
                $buf = $cand;
            } else {
                if ($buf !== '') {
                    $chunks[] = $buf;
                }
                $buf = mb_substr($word, 0, self::MAX_CHARS_PER_LINE * self::MAX_LINES);
            }
        }
        if ($buf !== '') {
            $chunks[] = $buf;
        }

        $totalChars = max(1, array_sum(array_map('mb_strlen', $chunks)));
        $cursor = 0.0;
        $cues = [];

        foreach ($chunks as $chunk) {
            $share = (mb_strlen($chunk) / $totalChars) * $totalDurationSec;
            $end = min($totalDurationSec, round($cursor + max(1.1, $share), 2));
            $cues[] = [
                'start_sec' => round($cursor, 2),
                'end_sec' => $end,
                'text' => $chunk,
            ];
            $cursor = $end;
        }

        return $cues;
    }

    /**
     * Render konten file `.ass` dengan safe-rect portrait (MarginL 65, MarginR 95, MarginV 210).
     *
     * @param  array<int, array{start_sec: float, end_sec: float, text: string}>  $cues
     */
    public function buildAssContent(array $cues, string $fontName = 'Plus Jakarta Sans'): string
    {
        $safeFont = preg_replace('/[^A-Za-z0-9 _\-]/', '', $fontName) ?: 'DejaVu Sans';

        $header = "[Script Info]\n"
            ."ScriptType: v4.00+\n"
            ."PlayResX: 720\n"
            ."PlayResY: 1280\n"
            ."WrapStyle: 2\n"
            ."ScaledBorderAndShadow: yes\n\n"
            ."[V4+ Styles]\n"
            ."Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\n"
            ."Style: Default,{$safeFont},32,&H00FFFFFF,&H0000FFFF,&H00101816,&H96101816,-1,0,0,0,100,100,0,0,3,3,0,2,65,95,210,1\n\n"
            ."[Events]\n"
            ."Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n";

        $events = [];
        foreach ($cues as $cue) {
            $start = $this->formatAssTime(max(0.0, (float) ($cue['start_sec'] ?? 0)));
            $end = $this->formatAssTime(max((float) ($cue['start_sec'] ?? 0) + 0.5, (float) ($cue['end_sec'] ?? 1)));
            $text = $this->wrapAndSanitize((string) ($cue['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $events[] = "Dialogue: 0,{$start},{$end},Default,,0,0,0,,{$text}";
        }

        return $header.implode("\n", $events)."\n";
    }

    public function wrapAndSanitize(string $text): string
    {
        // Buang karakter kontrol ASS agar tidak dapat menyuntikkan override tag
        $clean = str_replace(['{', '}', '\\', "\r", "\n"], ' ', $text);
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');
        if ($clean === '') {
            return '';
        }

        $wrapped = explode("\n", wordwrap($clean, self::MAX_CHARS_PER_LINE, "\n", true));
        $limited = array_slice($wrapped, 0, self::MAX_LINES);

        return implode('\N', $limited);
    }

    public function formatAssTime(float $seconds): string
    {
        $totalCentis = (int) round($seconds * 100);
        $h = intdiv($totalCentis, 360000);
        $m = intdiv($totalCentis % 360000, 6000);
        $s = intdiv($totalCentis % 6000, 100);
        $cs = $totalCentis % 100;

        return sprintf('%d:%02d:%02d.%02d', $h, $m, $s, $cs);
    }
}
