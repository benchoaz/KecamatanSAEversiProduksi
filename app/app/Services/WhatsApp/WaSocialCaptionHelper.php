<?php

namespace App\Services\WhatsApp;

use App\Services\SocialMedia\SocialHashtagEngine;

/**
 * Helper modular untuk pratinjau tagar, tampilan caption lengkap, dan
 * pembaruan perintah `TAGAR` pada bot WhatsApp (Berita & UMKM).
 *
 * Seluruh keluaran WAJIB menggunakan format asli WhatsApp (*tebal*, poin •).
 */
class WaSocialCaptionHelper
{
    public function __construct(
        protected SocialHashtagEngine $hashtagEngine
    ) {}

    /**
     * Bangun blok ringkasan tagar FB/IG/TikTok untuk preview WhatsApp.
     *
     * @param  array<string, mixed>  $captions
     */
    public function formatHashtagSummaryBlock(array $captions): string
    {
        $fbTags = $this->hashtagEngine->extractHashtagsFromCaption((string) ($captions['facebook'] ?? ''));
        $igTags = $this->hashtagEngine->extractHashtagsFromCaption((string) ($captions['instagram'] ?? ''));
        $ttTags = $this->hashtagEngine->extractHashtagsFromCaption((string) ($captions['tiktok'] ?? ''));

        if (empty($fbTags) && empty($igTags) && empty($ttTags)) {
            return '';
        }

        $lines = ['*Tagar Medsos Otomatis:*'];
        if (! empty($fbTags)) {
            $lines[] = '• FB: '.implode(' ', $fbTags);
        }
        if (! empty($igTags)) {
            $lines[] = '• IG: '.implode(' ', $igTags);
        }
        if (! empty($ttTags)) {
            $lines[] = '• TikTok: '.implode(' ', $ttTags);
        }

        return implode("\n", $lines);
    }

    /**
     * Ekstrak caption + tagar TikTok murni tanpa header/label agar mudah disalin 1x tekan tahan di HP.
     *
     * @param  array<string, mixed>  $captions
     */
    public function extractCopyableTikTokCaption(array $captions): string
    {
        return trim((string) ($captions['tiktok'] ?? ''));
    }

    /**
     * Susun petunjuk singkat native WhatsApp untuk menyalin caption TikTok dari gelembung terpisah.
     */
    public function formatTikTokCopyHint(?string $coverHook = null, bool $hasCopyableCaption = true): string
    {
        $lines = [];
        $cleanCoverHook = trim((string) $coverHook);
        if ($cleanCoverHook !== '') {
            $lines[] = "Teks Sampul 3 Detik: {$cleanCoverHook}";
        }
        if ($hasCopyableCaption) {
            $lines[] = '👇 Pesan di bawah ini berisi *caption + tagar TikTok* murni (cukup tekan tahan -> Salin -> Tempel di TikTok).';
        }

        return implode("\n\n", $lines);
    }

    /**
     * Tampilkan teks lengkap caption FB, IG, dan TikTok dalam format asli WhatsApp.
     *
     * @param  array<string, mixed>  $captions
     */
    public function formatFullCaptionsView(array $captions): string
    {
        $fb = trim((string) ($captions['facebook'] ?? '-'));
        $ig = trim((string) ($captions['instagram'] ?? '-'));
        $tt = trim((string) ($captions['tiktok'] ?? '-'));
        $ttTitle = trim((string) ($captions['tiktok_title'] ?? ''));

        $parts = [
            '*PRATINJAU CAPTION MEDIA SOSIAL*',
            "*Facebook:*\n{$fb}",
            "*Instagram:*\n{$ig}",
        ];

        $ttBlock = '*TikTok:*';
        $coverHook = trim((string) ($captions['video_cover_hook'] ?? ''));
        if ($coverHook !== '') {
            $ttBlock .= "\nTeks Sampul 3 Detik: {$coverHook}";
        }
        if ($ttTitle !== '') {
            $ttBlock .= "\nJudul: {$ttTitle}";
        }
        $ttBlock .= "\n{$tt}";
        $parts[] = $ttBlock;
        $parts[] = 'Balas *TAGAR #kata1 #kata2* untuk mengubah tagar, atau *YA* untuk lanjut terbit.';

        return implode("\n\n", $parts);
    }

    /**
     * Terapkan tagar kustom user (dari perintah `TAGAR ...`) ke FB, IG, dan TikTok
     * dengan memprioritaskan tagar pilihan user, menyaring blacklist & klaim palsu,
     * serta mematuhi kuota masing-masing platform.
     *
     * @param  array<string, mixed>  $captions
     * @param  array<string, mixed>  $meta
     * @return array{captions: array<string, mixed>, applied_tags: array<int, string>, rejected_count: int}
     */
    public function applyUserCustomTags(
        array $captions,
        string $rawTags,
        string $sourceText,
        string $contextType = 'news',
        array $meta = []
    ): array {
        $rawTokens = preg_split('/[\s,]+/u', trim($rawTags)) ?: [];
        $nonEmptyRaw = array_filter($rawTokens, fn ($t) => trim((string) $t) !== '');
        $parsedUserTags = $this->hashtagEngine->parseTags($rawTags, $sourceText);
        $rejectedCount = max(0, count($nonEmptyRaw) - count($parsedUserTags));

        if (empty($parsedUserTags)) {
            return [
                'captions' => $captions,
                'applied_tags' => [],
                'rejected_count' => $rejectedCount,
            ];
        }

        $profile = appProfile();
        $updated = $captions;
        $kategori = (string) ($meta['kategori'] ?? 'Pemerintahan');
        $judul = (string) ($meta['judul'] ?? '');

        foreach (['facebook', 'instagram', 'tiktok'] as $platform) {
            $currentCaption = (string) ($captions[$platform] ?? '');
            if (trim($currentCaption) === '') {
                continue;
            }

            $existingTags = $this->hashtagEngine->extractHashtagsFromCaption($currentCaption);

            if ($contextType === 'news') {
                $bundle = $this->hashtagEngine->buildForNews(
                    $platform,
                    $judul,
                    $sourceText,
                    $kategori,
                    $existingTags,
                    $parsedUserTags,
                    $profile
                );
                $tags = $bundle['hashtags'];
                $mentions = $bundle['mentions'];
            } else {
                $regionTag = $this->hashtagEngine->regionToken($profile);
                $anchors = $this->hashtagEngine->parseTags((string) ($profile?->social_default_hashtags ?? ''), $sourceText);
                if (empty($anchors)) {
                    $anchors = ["#UMKM{$regionTag}", '#ProbolinggoSAE'];
                } else {
                    $anchors = array_slice($anchors, 0, $platform === 'instagram' ? 2 : 1);
                }
                $desa = trim((string) ($meta['desa'] ?? ''));
                if ($desa !== '') {
                    $desaToken = $this->hashtagEngine->toPascalToken($desa);
                    if ($desaToken !== '') {
                        $anchors[] = "#Desa{$desaToken}";
                    }
                }
                $tags = $this->hashtagEngine->mergeWithAiTags($platform, $parsedUserTags, $anchors, $existingTags, [], $sourceText);
                $mentions = [];
            }

            $maxLen = $platform === 'tiktok' ? SocialHashtagEngine::TIKTOK_CAPTION_MAX_LENGTH : null;
            $updated[$platform] = $this->hashtagEngine->applyPlatformHashtags($currentCaption, $tags, $mentions, $maxLen);
        }

        return [
            'captions' => $updated,
            'applied_tags' => $parsedUserTags,
            'rejected_count' => $rejectedCount,
        ];
    }
}
