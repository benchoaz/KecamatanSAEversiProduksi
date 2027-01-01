<?php

namespace App\Services\News;

use App\Services\SocialMedia\AttractiveCopyStyleService;
use App\Services\SocialMedia\SocialHashtagEngine;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Generator caption multi-platform untuk Berita (Web manual, tombol 1-klik,
 * serta safety net deterministik di queue distribusi).
 */
class NewsSocialCopyService
{
    public function __construct(
        protected SocialHashtagEngine $hashtagEngine
    ) {}

    /**
     * Bangun paket caption FB, IG, TikTok (+ tiktok_title) beserta tagar terfilter.
     *
     * @param  array{
     *   judul?: string,
     *   ringkasan?: ?string,
     *   konten?: ?string,
     *   kategori?: ?string,
     *   custom_hashtags?: string|array|null,
     *   fb_first_comment?: bool|int|string|null,
     *   public_url?: ?string,
     *   copy_style?: ?string,
     *   media_type?: ?string,
     *   social_only?: bool
     * }  $input
     * @return array{
     *   facebook: string,
     *   instagram: string,
     *   tiktok: string,
     *   tiktok_title: string,
     *   video_cover_hook: string,
     *   copy_style: string,
     *   media_type: string,
     *   fb_first_comment: bool,
     *   hashtags: array{facebook: array<int, string>, instagram: array<int, string>, tiktok: array<int, string>},
     *   source: string
     * }
     */
    public function generate(array $input, bool $allowAi = true): array
    {
        $judul = trim(strip_tags((string) ($input['judul'] ?? '')));
        $ringkasan = trim(strip_tags((string) ($input['ringkasan'] ?? '')));
        $kontenPlain = $this->toPlainText((string) ($input['konten'] ?? ''));
        $kategori = trim((string) ($input['kategori'] ?? 'Pemerintahan')) ?: 'Pemerintahan';
        $customRaw = $input['custom_hashtags'] ?? '';
        $socialOnly = (bool) ($input['social_only'] ?? false);
        $fbFirstComment = ! $socialOnly && (
            ! array_key_exists('fb_first_comment', $input)
            || $input['fb_first_comment'] === null
            || filter_var($input['fb_first_comment'], FILTER_VALIDATE_BOOLEAN)
        );

        $styleSvc = app(AttractiveCopyStyleService::class);
        $mediaType = in_array($input['media_type'] ?? '', [
            AttractiveCopyStyleService::MEDIA_VIDEO,
            AttractiveCopyStyleService::MEDIA_CAROUSEL,
            AttractiveCopyStyleService::MEDIA_SINGLE_PHOTO,
        ], true) ? (string) $input['media_type'] : AttractiveCopyStyleService::MEDIA_SINGLE_PHOTO;
        $copyStyle = $styleSvc->normalizeStyle($input['copy_style'] ?? null, $mediaType);

        $profile = appProfile();
        $regionLabel = $this->hashtagEngine->regionLabel($profile);
        $sourceText = trim($judul.' '.$ringkasan.' '.$kontenPlain);
        $userTags = $this->hashtagEngine->parseTags($customRaw, $sourceText);

        $aiResult = null;
        if ($allowAi && $judul !== '') {
            $aiResult = $this->tryLightweightAi(
                $judul,
                $ringkasan,
                $kontenPlain,
                $kategori,
                $regionLabel,
                $userTags,
                $fbFirstComment,
                $copyStyle,
                $mediaType,
                $socialOnly
            );
        }

        if ($aiResult !== null) {
            $aiTags = is_array($aiResult['contextual_hashtags'] ?? null) ? $aiResult['contextual_hashtags'] : [];
            $rawFb = str_replace('*', '', trim((string) ($aiResult['facebook'] ?? '')));
            $rawIg = str_replace('*', '', trim((string) ($aiResult['instagram'] ?? '')));
            $rawTt = str_replace('*', '', trim((string) ($aiResult['tiktok'] ?? '')));
            $rawTtTitle = trim(strip_tags((string) ($aiResult['tiktok_title'] ?? '')));
            $rawCoverHook = trim(strip_tags((string) ($aiResult['video_cover_hook'] ?? '')));
            $source = 'ai';
        } else {
            $aiTags = [];
            $rawFb = '';
            $rawIg = '';
            $rawTt = '';
            $rawTtTitle = '';
            $rawCoverHook = '';
            $source = 'deterministic';
        }

        $deterministic = $styleSvc->buildDeterministicNewsCopy([
            'judul' => $judul,
            'ringkasan' => $ringkasan,
            'konten_plain' => $kontenPlain,
            'region_label' => $regionLabel,
            'public_url' => (string) ($input['public_url'] ?? ''),
            'fb_first_comment' => $fbFirstComment,
            'copy_style' => $copyStyle,
            'media_type' => $mediaType,
            'social_only' => $socialOnly,
        ]);

        if ($rawFb === '') {
            $rawFb = $deterministic['facebook'];
        } elseif ($fbFirstComment && ! $socialOnly) {
            $prepared = $this->prepareFacebookFirstComment($rawFb, (string) ($input['public_url'] ?? ''));
            $rawFb = $prepared['caption'];
        }

        if ($rawIg === '') {
            $rawIg = $deterministic['instagram'];
        }

        $rawFb = $this->ensureTerminalPunctuation($rawFb);
        $rawIg = $this->ensureTerminalPunctuation($rawIg);

        $tiktokTitle = mb_substr($rawTtTitle !== '' ? $rawTtTitle : $deterministic['tiktok_title'], 0, 90);
        if ($rawTt === '') {
            $rawTt = $deterministic['tiktok'];
        }

        $videoCoverHook = $mediaType === AttractiveCopyStyleService::MEDIA_VIDEO
            ? mb_substr($rawCoverHook !== '' ? $rawCoverHook : $deterministic['video_cover_hook'], 0, 48)
            : '';

        $fbBundle = $this->hashtagEngine->buildForNews('facebook', $judul, $sourceText, $kategori, $aiTags, $userTags, $profile);
        $igBundle = $this->hashtagEngine->buildForNews('instagram', $judul, $sourceText, $kategori, $aiTags, $userTags, $profile);
        $ttBundle = $this->hashtagEngine->buildForNews('tiktok', $judul, $sourceText, $kategori, $aiTags, $userTags, $profile);

        $facebook = $this->hashtagEngine->applyPlatformHashtags($rawFb, $fbBundle['hashtags']);
        $instagram = $this->hashtagEngine->applyPlatformHashtags($rawIg, $igBundle['hashtags'], $igBundle['mentions']);
        $tiktok = $this->hashtagEngine->applyPlatformHashtags($rawTt, $ttBundle['hashtags'], $ttBundle['mentions'], SocialHashtagEngine::TIKTOK_CAPTION_MAX_LENGTH);

        return [
            'facebook' => $facebook,
            'instagram' => $instagram,
            'tiktok' => $tiktok,
            'tiktok_title' => $tiktokTitle,
            'video_cover_hook' => $videoCoverHook,
            'copy_style' => $copyStyle,
            'media_type' => $mediaType,
            'fb_first_comment' => $fbFirstComment,
            'hashtags' => [
                'facebook' => $fbBundle['hashtags'],
                'instagram' => $igBundle['hashtags'],
                'tiktok' => $ttBundle['hashtags'],
            ],
            'source' => $source,
        ];
    }

    /**
     * Pisahkan URL keluar dari badan caption Facebook (Anti Link-Penalty) dan siapkan komentar pertama.
     *
     * @return array{caption: string, first_comment: string}
     */
    public function prepareFacebookFirstComment(string $rawCaption, string $publicUrl): array
    {
        $lines = preg_split('/\R/', $rawCaption) ?: [];
        $cleanLines = [];

        foreach ($lines as $line) {
            if (preg_match('#https?://\S+#i', $line)) {
                $stripped = trim((string) preg_replace('#https?://\S+#i', '', $line));
                if ($stripped === '' || preg_match('/^(baca selengkapnya|selengkapnya|info lengkap|link|tautan)[^a-z0-9]*$/iu', rtrim($stripped, ': '))) {
                    continue;
                }
                $cleanLines[] = rtrim($stripped, ': ');

                continue;
            }
            $cleanLines[] = $line;
        }

        $cleanCaption = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $cleanLines)));
        $pointer = 'Baca selengkapnya pada tautan di kolom komentar pertama.';

        if (! str_contains(mb_strtolower($cleanCaption), 'komentar pertama')) {
            if (preg_match('/(\n\n#[^\n]+)$/u', $cleanCaption, $m)) {
                $before = substr($cleanCaption, 0, -strlen($m[1]));
                $cleanCaption = rtrim($before)."\n\n{$pointer}{$m[1]}";
            } else {
                $cleanCaption = rtrim($cleanCaption)."\n\n{$pointer}";
            }
        }

        return [
            'caption' => $cleanCaption,
            'first_comment' => "Baca berita selengkapnya:\n{$publicUrl}",
        ];
    }

    /**
     * Panggilan AI ringan (timeout 8 detik, hemat token) memakai kredensial Berita.
     *
     * @param  array<int, string>  $userTags
     * @return array<string, mixed>|null
     */
    protected function tryLightweightAi(
        string $judul,
        string $ringkasan,
        string $kontenPlain,
        string $kategori,
        string $regionLabel,
        array $userTags,
        bool $fbFirstComment,
        string $copyStyle = AttractiveCopyStyleService::STYLE_ATRAKTIF,
        string $mediaType = AttractiveCopyStyleService::MEDIA_SINGLE_PHOTO,
        bool $socialOnly = false
    ): ?array {
        $profile = appProfile();
        $apiKey = trim((string) ($profile?->google_api_key ?? config('services.gemini.api_key', '')));
        $zaiKey = trim((string) ($profile?->zhipu_api_key ?? ''));

        if ($apiKey === '' && $zaiKey === '') {
            return null;
        }

        $guidelines = app(AttractiveCopyStyleService::class)->buildNewsPromptGuidelines(
            $copyStyle,
            $mediaType,
            $regionLabel,
            $fbFirstComment,
            $socialOnly
        );
        $userTagHint = ! empty($userTags) ? "\nTagar prioritas redaktur: ".implode(' ', $userTags) : '';
        $excerpt = mb_substr($kontenPlain, 0, 1200);

        $prompt = "Anda adalah editor media sosial resmi Pemerintah Kecamatan {$regionLabel}.\n"
            ."Susun caption singkat, faktual, taat EYD V, bebas typo, anti-klise.\n"
            ."{$guidelines}\n"
            ."Keluarkan HANYA JSON valid: {\"facebook\":\"\",\"instagram\":\"\",\"tiktok\":\"\",\"tiktok_title\":\"\",\"video_cover_hook\":\"\",\"contextual_hashtags\":[]}\n\n"
            ."Kategori: {$kategori}\nJudul: {$judul}\nRingkasan: {$ringkasan}\nIsi: {$excerpt}{$userTagHint}";

        $client = Http::timeout(8)->connectTimeout(4)->withOptions(['force_ip_resolve' => 'v4']);

        try {
            if ($apiKey !== '') {
                $baseUrl = $profile ? $profile->getGeminiBaseUrl() : 'https://generativelanguage.googleapis.com';
                $url = rtrim($baseUrl, '/').'/v1beta/models/gemini-3.1-flash-lite:generateContent';
                $resp = $client->withHeaders(['x-goog-api-key' => $apiKey])->post($url, [
                    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'temperature' => 0.3,
                        'maxOutputTokens' => 450,
                        'responseMimeType' => 'application/json',
                    ],
                ]);
                if ($resp->successful()) {
                    $raw = (string) ($resp->json('candidates.0.content.parts.0.text') ?? '');
                    $decoded = $this->decodeJson($raw);
                    if ($decoded !== null) {
                        return $decoded;
                    }
                }
            }

            if ($zaiKey !== '') {
                $resp = $client->withToken($zaiKey)->post('https://api.z.ai/api/paas/v4/chat/completions', [
                    'model' => 'glm-4.5-flash',
                    'thinking' => ['type' => 'disabled'],
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                    'temperature' => 0.3,
                    'max_tokens' => 450,
                    'response_format' => ['type' => 'json_object'],
                    'stream' => false,
                ]);
                if ($resp->successful()) {
                    $raw = (string) ($resp->json('choices.0.message.content') ?? '');
                    $decoded = $this->decodeJson($raw);
                    if ($decoded !== null) {
                        return $decoded;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[NewsSocialCopyService] Fallback deterministik: '.$e->getMessage());
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function decodeJson(string $raw): ?array
    {
        $clean = trim((string) preg_replace('/^```json\s*|\s*```$/i', '', trim($raw)));
        $decoded = json_decode($clean, true);

        return is_array($decoded) && ! empty($decoded['facebook']) ? $decoded : null;
    }

    protected function toPlainText(string $html): string
    {
        $plain = strip_tags(str_ireplace(['</p>', '<br>', '<br/>', '<br />', '</li>'], ' ', $html));

        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode($plain)));
    }

    /**
     * Pastikan badan caption non-tagar berakhir dengan tanda baca yang tepat (EYD V).
     */
    protected function ensureTerminalPunctuation(string $text): string
    {
        $clean = trim($text);
        if ($clean === '') {
            return '';
        }

        if (! preg_match('/[.!?]$/u', $clean)) {
            $clean .= '.';
        }

        return $clean;
    }
}
