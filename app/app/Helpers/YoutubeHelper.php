<?php

namespace App\Helpers;

class YoutubeHelper
{
    /**
     * Ekstrak YouTube Video ID (11 karakter aman) dari berbagai format URL resmi YouTube.
     * Menolak URL non-YouTube untuk mencegah XSS / iframe injection.
     */
    public static function extractId(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (preg_match('#(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})\b#i', $url, $m)) {
            return $m[1];
        }

        return null;
    }

    public static function embedUrl(?string $url): ?string
    {
        $id = self::extractId($url);

        return $id ? "https://www.youtube-nocookie.com/embed/{$id}?rel=0" : null;
    }

    public static function isShorts(?string $url): bool
    {
        return str_contains(strtolower((string) $url), 'youtube.com/shorts/');
    }
}
