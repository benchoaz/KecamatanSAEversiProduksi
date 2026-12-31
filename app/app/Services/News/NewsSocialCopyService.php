<?php

namespace App\Services\News;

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
     *   public_url?: ?string
     * }  $input
     * @return array{
     *   facebook: string,
     *   instagram: string,
     *   tiktok: string,
     *   tiktok_title: string,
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
        $fbFirstComment = ! array_key_exists('fb_first_comment', $input)
            || $input['fb_first_comment'] === null
            || filter_var($input['fb_first_comment'], FILTER_VALIDATE_BOOLEAN);

        $profile = appProfile();
        $regionLabel = $this->hashtagEngine->regionLabel($profile);
        $sourceText = trim($judul.' '.$ringkasan.' '.$kontenPlain);
        $userTags = $this->hashtagEngine->parseTags($customRaw, $sourceText);

        $aiResult = null;
        if ($allowAi && $judul !== '') {
            $aiResult = $this->tryLightweightAi($judul, $ringkasan, $kontenPlain, $kategori, $regionLabel, $userTags, $fbFirstComment);
        }

        if ($aiResult !== null) {
            $aiTags = is_array($aiResult['contextual_hashtags'] ?? null) ? $aiResult['contextual_hashtags'] : [];
            $rawFb = str_replace('*', '', trim((string) ($aiResult['facebook'] ?? '')));
            $rawIg = str_replace('*', '', trim((string) ($aiResult['instagram'] ?? '')));
            $rawTt = str_replace('*', '', trim((string) ($aiResult['tiktok'] ?? '')));
            $rawTtTitle = trim(strip_tags((string) ($aiResult['tiktok_title'] ?? '')));
            $source = 'ai';
        } else {
            $aiTags = [];
            $rawFb = '';
            $rawIg = '';
            $rawTt = '';
            $rawTtTitle = '';
            $source = 'deterministic';
        }

        // Bangun ringkasan pendek faktual untuk fallback deterministik
        $excerpt = $ringkasan !== ''
            ? $ringkasan
            : ($kontenPlain !== '' ? mb_substr($kontenPlain, 0, 240) : $judul);
        $excerpt = rtrim(trim($excerpt));
        if ($excerpt !== '' && ! preg_match('/[.!?]$/', $excerpt)) {
            $excerpt .= '.';
        }

        $secondPara = $fbFirstComment
            ? 'Baca selengkapnya pada tautan di kolom komentar pertama.'
            : (! empty($input['public_url']) ? 'Baca selengkapnya: '.$input['public_url'] : 'Informasi resmi Pemerintah Kecamatan '.$regionLabel.'.');

        if ($rawFb === '') {
            $rawFb = $judul."\n\n".$excerpt."\n\n".$secondPara;
        } elseif ($fbFirstComment) {
            $prepared = $this->prepareFacebookFirstComment($rawFb, (string) ($input['public_url'] ?? ''));
            $rawFb = $prepared['caption'];
        }

        if ($rawIg === '') {
            $igHook = mb_substr($judul, 0, 118);
            $rawIg = $igHook."\n\n"
                .'• '.$excerpt."\n\n"
                ."Baca selengkapnya di website resmi Kecamatan {$regionLabel}.";
        }

        $rawFb = $this->ensureTerminalPunctuation($rawFb);
        $rawIg = $this->ensureTerminalPunctuation($rawIg);

        $tiktokTitle = mb_substr($rawTtTitle !== '' ? $rawTtTitle : $judul, 0, 90);
        if ($rawTt === '') {
            $rawTt = mb_substr($judul.' — '.$excerpt, 0, 145);
        }

        $fbBundle = $this->hashtagEngine->buildForNews('facebook', $judul, $sourceText, $kategori, $aiTags, $userTags, $profile);
        $igBundle = $this->hashtagEngine->buildForNews('instagram', $judul, $sourceText, $kategori, $aiTags, $userTags, $profile);
        $ttBundle = $this->hashtagEngine->buildForNews('tiktok', $judul, $sourceText, $kategori, $aiTags, $userTags, $profile);

        $facebook = $this->hashtagEngine->applyPlatformHashtags($rawFb, $fbBundle['hashtags']);
        $instagram = $this->hashtagEngine->applyPlatformHashtags($rawIg, $igBundle['hashtags'], $igBundle['mentions']);
        $tiktok = $this->hashtagEngine->applyPlatformHashtags($rawTt, $ttBundle['hashtags'], $ttBundle['mentions'], 220);

        return [
            'facebook' => $facebook,
            'instagram' => $instagram,
            'tiktok' => $tiktok,
            'tiktok_title' => $tiktokTitle,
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
        bool $fbFirstComment
    ): ?array {
        $profile = appProfile();
        $apiKey = trim((string) ($profile?->google_api_key ?? config('services.gemini.api_key', '')));
        $zaiKey = trim((string) ($profile?->zhipu_api_key ?? ''));

        if ($apiKey === '' && $zaiKey === '') {
            return null;
        }

        $fbLinkRule = $fbFirstComment
            ? 'Jangan masukkan URL di badan; akhiri dengan kalimat baku "Baca selengkapnya pada tautan di kolom komentar pertama." (JANGAN gunakan kata "Simak" atau "Simpan").'
            : 'Sertakan ajakan membaca di website resmi Kecamatan.';
        $userTagHint = ! empty($userTags) ? "\nTagar prioritas redaktur: ".implode(' ', $userTags) : '';
        $excerpt = mb_substr($kontenPlain, 0, 1200);

        $prompt = "Anda adalah editor media sosial resmi Pemerintah Kecamatan {$regionLabel}, Kabupaten Probolinggo.\n"
            ."Susun caption singkat, faktual, taat EYD V, bebas typo, anti-klise, tanpa tanda bintang (*) dan tanpa URL.\n"
            ."JANGAN menambah tagar di dalam teks facebook/instagram/tiktok; letakkan 5-8 tagar spesifik konten di array contextual_hashtags.\n"
            ."DILARANG memakai #fyp, #viral, #trending, #instagood, #berita, atau klaim tak ada di teks.\n"
            ."Aturan platform:\n"
            ."- facebook: 2 paragraf informatif ringkas. {$fbLinkRule}\n"
            ."- instagram: baris pertama hook <= 120 karakter + poin ringkas + akhiri dengan kalimat baku \"Baca selengkapnya di website resmi Kecamatan {$regionLabel}.\" (JANGAN gunakan kata \"Simpan\" atau \"Simak\", wajib akhiri dengan tanda titik).\n"
            ."- tiktok_title: judul super singkat <= 90 karakter.\n"
            ."- tiktok: 1-2 kalimat utuh <= 145 karakter bermuatan kata kunci lokal, wajib diakhiri tanda titik.\n"
            ."- contextual_hashtags: array 5-8 tagar relevan spesifik dalam Bahasa Indonesia baku PascalCase (tanpa typo/bahasa campur dan tanpa menduplikasi nama kabupaten/kecamatan secara terpisah).\n"
            ."Keluarkan HANYA JSON valid: {\"facebook\":\"\",\"instagram\":\"\",\"tiktok\":\"\",\"tiktok_title\":\"\",\"contextual_hashtags\":[]}\n\n"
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
