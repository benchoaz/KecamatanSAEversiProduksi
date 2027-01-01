<?php

namespace App\Services\News;

use App\Services\ProbolinggoOfficialsService;
use App\Services\SocialMedia\AttractiveCopyStyleService;
use App\Services\SocialMedia\SocialHashtagEngine;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NewsAiWriterService
{
    public const ALLOWED_CATEGORIES = [
        'Pemerintahan',
        'Pembangunan',
        'Ekonomi',
        'Sosial',
        'Kesehatan',
        'Pendidikan',
        'Umum',
    ];

    public function __construct(
        protected ProbolinggoOfficialsService $officialsService
    ) {}

    /**
     * Susun berita 5W+1H + caption medsos dari input terstruktur dan/atau catatan mentah.
     *
     * @param  array{
     *   raw_notes?: ?string,
     *   what?: ?string,
     *   who?: ?string,
     *   when?: ?string,
     *   where?: ?string,
     *   why?: ?string,
     *   how?: ?string,
     *   direct_quotes?: ?string,
     *   kategori?: ?string,
     *   revision_note?: ?string,
     *   copy_style?: ?string,
     *   media_type?: ?string,
     *   social_only?: bool
     * }  $input
     */
    public function compose(array $input): array
    {
        $profile = appProfile();
        $apiKey = trim((string) ($profile->google_api_key ?? config('services.gemini.api_key', '')));
        $zaiKey = trim((string) ($profile->zhipu_api_key ?? ''));
        $geminiBaseUrl = $profile ? $profile->getGeminiBaseUrl() : 'https://generativelanguage.googleapis.com';

        if ($apiKey === '' && $zaiKey === '') {
            throw new \RuntimeException('Google Gemini API Key maupun Z.AI API Key belum dikonfigurasi pada Pengaturan Bot.');
        }

        $now = Carbon::now('Asia/Jakarta');
        $dateNow = $now->translatedFormat('l, d F Y');
        $regionName = $profile?->full_region_name ?? 'Kecamatan, Kabupaten Probolinggo';
        $styleSvc = app(AttractiveCopyStyleService::class);
        $mediaType = in_array($input['media_type'] ?? '', [
            AttractiveCopyStyleService::MEDIA_VIDEO,
            AttractiveCopyStyleService::MEDIA_CAROUSEL,
            AttractiveCopyStyleService::MEDIA_SINGLE_PHOTO,
        ], true) ? (string) $input['media_type'] : AttractiveCopyStyleService::MEDIA_SINGLE_PHOTO;
        $copyStyle = $styleSvc->normalizeStyle($input['copy_style'] ?? null, $mediaType);
        $socialOnly = (bool) ($input['social_only'] ?? false);

        $input['copy_style'] = $copyStyle;
        $input['media_type'] = $mediaType;
        $input['social_only'] = $socialOnly;

        $mode = (string) ($input['mode'] ?? 'structured_5w1h');
        $officialsContext = $this->buildOfficialsContext();
        $systemPrompt = $this->buildSystemPrompt($regionName, $dateNow, $officialsContext, $mode, $copyStyle, $mediaType, $socialOnly);
        $userPrompt = $this->buildUserPrompt($input);
        $temperature = $mode === 'story_expand' ? 0.35 : 0.25;

        if ($apiKey !== '') {
            try {
                $response = $this->callGeminiJson($apiKey, $systemPrompt, $userPrompt, $geminiBaseUrl, $temperature);

                return $this->normalizeOutput($response['data'], $response['model'], $input);
            } catch (\Throwable $e) {
                if ($zaiKey === '') {
                    throw $e;
                }
                Log::warning('NewsAiWriterService: Gemini gagal, beralih otomatis ke Z.AI', ['error' => $e->getMessage()]);
            }
        }

        $response = $this->callZaiJson($zaiKey, $systemPrompt, $userPrompt, $temperature);

        return $this->normalizeOutput($response['data'], $response['model'], $input);
    }

    protected function buildOfficialsContext(): string
    {
        $profile = appProfile();
        $regionName = $profile?->full_region_name ?? 'Kecamatan, Kabupaten Probolinggo';
        $rawRegion = trim((string) ($profile?->region_name ?: ''));
        $shortRegion = trim((string) preg_replace('/^(kecamatan|kec\.?)\s+/iu', '', $rawRegion)) ?: 'Kecamatan';

        try {
            $data = $this->officialsService->getData();
            $camat = $this->officialsService->getCamatBesuk();
            $bupati = $data['bupati'] ?? '';
            $wakilBupati = $data['wakil_bupati'] ?? '';
            $sekda = $data['sekda'] ?? '';

            $lines = ["- Camat {$shortRegion}: {$camat}"];
            if ($bupati !== '') {
                $lines[] = "- Bupati: {$bupati}";
            }
            if ($wakilBupati !== '') {
                $lines[] = "- Wakil Bupati: {$wakilBupati}";
            }
            if ($sekda !== '') {
                $lines[] = "- Sekda: {$sekda}";
            }

            return implode("\n", $lines);
        } catch (\Throwable $e) {
            return "- Wilayah: {$regionName}";
        }
    }

    protected function buildSystemPrompt(
        string $regionName,
        string $dateNow,
        string $officialsContext,
        string $mode = 'structured_5w1h',
        string $copyStyle = AttractiveCopyStyleService::STYLE_ATRAKTIF,
        string $mediaType = AttractiveCopyStyleService::MEDIA_SINGLE_PHOTO,
        bool $socialOnly = false
    ): string {
        $categories = implode(', ', self::ALLOWED_CATEGORIES);
        $regionLabel = app(SocialHashtagEngine::class)->regionLabel(appProfile());
        $socialGuidelines = app(AttractiveCopyStyleService::class)->buildNewsPromptGuidelines(
            $copyStyle,
            $mediaType,
            $regionLabel,
            true,
            $socialOnly
        );

        $modeInstruction = $mode === 'story_expand'
            ? "MODE CERITA BEBAS (AI AUTO-EXPAND):\n"
                ."- Pelapor mengetik cerita/kronologi bebas dengan bahasa santai.\n"
                ."- Ekstrak inti fakta (5W+1H) dari cerita tersebut, lalu KEMBANGKAN menjadi artikel berita jurnalistik utuh sepanjang 4 sampai 6 paragraf HTML bersih (<p>, <strong>, <ul><li> bila perlu) yang mengalir, terstruktur, memiliki transisi antar-paragraf yang enak dibaca, dan menjelaskan konteks manfaat kegiatan secara wajar.\n"
                ."- Jika hari/tanggal tidak disebutkan, gunakan frasa netral sesuai konteks cerita dan tetap kosongkan field yang tidak ada di `five_w_one_h` (JANGAN mengarang tanggal/angka/nama).\n"
            : "MODE TERPANDU 5W+1H:\n"
                ."- Susun data 5W+1H pelapor menjadi artikel berita 3 sampai 5 paragraf HTML bersih (<p>, <strong>, <ul><li> bila perlu) yang padat, lugas, dan presisi.\n";

        return <<<PROMPT
Anda adalah redaktur berita resmi {$regionName} yang menulis berita jurnalistik faktual, objektif, ringkas, dan taat EYD V.
Tanggal server hari ini (WIB): {$dateNow}.

{$modeInstruction}
REFERENSI EJAAN PEJABAT RESMI (gunakan HANYA jika pejabat terkait disebut dalam input pelapor; JANGAN tambahkan pejabat yang tidak hadir):
{$officialsContext}

ATURAN KERAS ANTI-HALUSINASI & ANTI-SLOP:
1. ZERO FABRICATION: Dilarang keras mengarang nama orang, jabatan, jumlah peserta, nominal anggaran, tanggal, lokasi, atau fakta apa pun yang tidak ada di input pelapor.
2. KUTIPAN LANGSUNG: Dilarang membuat kalimat kutipan langsung ("...") kecuali pelapor secara eksplisit menyertakan kutipan di input.
3. CEK KELENGKAPAN 5W+1H: Ekstrak unsur what, who, when, where, why, how dari input. Jika unsur wajib (what, who, when, where) benar-benar tidak ada di input, masukkan nama unsurnya ke array `missing_fields` dan isi string kosong pada field tersebut — jangan mengarang.
4. GAYA BAHASA JURNALISTIK OBJEKTIF:
   - Gunakan struktur piramida terbalik: paragraf pertama (lead) wajib memuat inti What, Who, When, Where yang tersedia.
   - Kalimat aktif, lugas, informatif.
   - DILARANG menggunakan frasa klise birokrasi/AI: "Dalam rangka mewujudkan", "sinergi yang luar biasa", "antusiasme warga yang membludak", "tidak dapat dipungkiri", "sebagai wujud nyata", "berjalan dengan sangat lancar dan meriah" (kecuali pelapor menyebutkannya secara faktual), atau tanda seru berlebihan.
   - Tulis nama wilayah {$regionLabel} dengan huruf kapital awal yang benar.
5. KATEGORI: Pilih satu yang paling tepat dari daftar: {$categories}.
6. CAPTION MEDIA SOSIAL:
{$socialGuidelines}
7. EJAAN & TANDA BACA: Periksa kembali agar tidak ada salah ketik (typo) dan setiap kalimat atau paragraf non-tagar berakhir dengan tanda baca yang tepat (titik, tanda tanya, atau tanda seru).

KELUARAN WAJIB JSON MURNI sesuai skema tanpa markdown code fence.
PROMPT;
    }

    protected function buildUserPrompt(array $input): string
    {
        $lines = ['BAHAN LAPORAN PELAPOR:'];

        if (! empty($input['raw_notes'])) {
            $lines[] = "Catatan Mentah:\n".trim((string) $input['raw_notes']);
        }

        $map = [
            'what' => 'What (Apa kegiatannya)',
            'who' => 'Who (Siapa pihak/pejabat/peserta)',
            'when' => 'When (Kapan hari/tanggal/jam)',
            'where' => 'Where (Di mana lokasi spesifik)',
            'why' => 'Why (Mengapa/tujuan kegiatan)',
            'how' => 'How (Bagaimana jalannya/hasil kegiatan)',
            'direct_quotes' => 'Kutipan Langsung dari Narasumber',
        ];

        foreach ($map as $key => $label) {
            if (! empty($input[$key])) {
                $lines[] = "{$label}: ".trim((string) $input[$key]);
            }
        }

        if (! empty($input['kategori'])) {
            $lines[] = 'Preferensi Kategori Pelapor: '.trim((string) $input['kategori']);
        }

        if (! empty($input['custom_hashtags'])) {
            $rawTags = is_array($input['custom_hashtags'])
                ? implode(' ', $input['custom_hashtags'])
                : trim((string) $input['custom_hashtags']);
            if ($rawTags !== '') {
                $lines[] = 'Tagar Pilihan Redaktur (prioritaskan bila sesuai isi): '.$rawTags;
            }
        }

        if (! empty($input['revision_note'])) {
            $lines[] = "\nCATATAN REVISI PELAPOR (terapkan tanpa melanggar aturan anti-halusinasi):\n".trim((string) $input['revision_note']);
        }

        return implode("\n", $lines);
    }

    protected function callGeminiJson(string $apiKey, string $systemPrompt, string $userPrompt, string $baseUrl = 'https://generativelanguage.googleapis.com', float $temperature = 0.25): array
    {
        $models = [
            'gemini-3.1-flash-lite',
            'gemini-3.5-flash-lite',
            'gemini-flash-lite-latest',
        ];

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'judul' => ['type' => 'STRING'],
                'ringkasan' => ['type' => 'STRING'],
                'konten_html' => ['type' => 'STRING'],
                'kategori_saran' => ['type' => 'STRING'],
                'missing_fields' => [
                    'type' => 'ARRAY',
                    'items' => ['type' => 'STRING'],
                ],
                'five_w_one_h' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'what' => ['type' => 'STRING'],
                        'who' => ['type' => 'STRING'],
                        'when' => ['type' => 'STRING'],
                        'where' => ['type' => 'STRING'],
                        'why' => ['type' => 'STRING'],
                        'how' => ['type' => 'STRING'],
                    ],
                    'required' => ['what', 'who', 'when', 'where', 'why', 'how'],
                ],
                'social_captions' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'facebook' => ['type' => 'STRING'],
                        'instagram' => ['type' => 'STRING'],
                        'tiktok' => ['type' => 'STRING'],
                        'tiktok_title' => ['type' => 'STRING'],
                        'video_cover_hook' => ['type' => 'STRING'],
                    ],
                    'required' => ['facebook', 'instagram', 'tiktok', 'tiktok_title'],
                ],
                'contextual_hashtags' => [
                    'type' => 'ARRAY',
                    'items' => ['type' => 'STRING'],
                ],
            ],
            'required' => [
                'judul',
                'ringkasan',
                'konten_html',
                'kategori_saran',
                'missing_fields',
                'five_w_one_h',
                'social_captions',
                'contextual_hashtags',
            ],
        ];

        $lastError = 'Tidak ada respons dari Gemini API.';

        foreach ($models as $model) {
            try {
                $payload = [
                    'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
                    ],
                    'generationConfig' => [
                        'temperature' => $temperature,
                        'maxOutputTokens' => 2500,
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $schema,
                    ],
                ];

                $url = rtrim($baseUrl, '/')."/v1beta/models/{$model}:generateContent";
                $response = Http::timeout(30)
                    ->connectTimeout(6)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post($url, $payload);

                if (! $response->successful()) {
                    $lastError = "HTTP {$response->status()} ({$model}): ".mb_substr($response->body(), 0, 220);
                    Log::warning('NewsAiWriterService Gemini HTTP error', ['model' => $model, 'status' => $response->status()]);

                    continue;
                }

                $rawText = (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
                $cleanText = preg_replace('/^```json\s*|\s*```$/i', '', trim($rawText)) ?? trim($rawText);
                $decoded = json_decode($cleanText, true);

                if (! is_array($decoded) || empty($decoded['judul'])) {
                    $lastError = "Format JSON tidak valid dari model {$model}.";

                    continue;
                }

                return [
                    'model' => $model,
                    'data' => $decoded,
                ];
            } catch (\Throwable $e) {
                $lastError = "{$model}: ".$e->getMessage();
                Log::warning('NewsAiWriterService exception', ['model' => $model, 'error' => $e->getMessage()]);
            }
        }

        throw new \RuntimeException('Gagal menyusun berita dengan AI: '.$lastError);
    }

    protected function callZaiJson(string $apiKey, string $systemPrompt, string $userPrompt, float $temperature = 0.25): array
    {
        $models = ['glm-4.5-flash', 'glm-4.7', 'glm-4.6', 'glm-4.5'];
        $schemaHint = "\n\nKEMBALIKAN HANYA JSON VALID dengan struktur persis: {\"judul\":string,\"ringkasan\":string,\"konten_html\":string,\"kategori_saran\":string,\"missing_fields\":string[],\"five_w_one_h\":{\"what\":string,\"who\":string,\"when\":string,\"where\":string,\"why\":string,\"how\":string},\"social_captions\":{\"facebook\":string,\"instagram\":string,\"tiktok\":string,\"tiktok_title\":string,\"video_cover_hook\":string},\"contextual_hashtags\":string[]}.";
        $lastError = 'Tidak ada respons dari Z.AI API.';

        foreach ($models as $model) {
            try {
                $response = Http::timeout(30)
                    ->connectTimeout(6)
                    ->withHeaders([
                        'Authorization' => "Bearer {$apiKey}",
                        'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8',
                    ])
                    ->post('https://api.z.ai/api/paas/v4/chat/completions', [
                        'model' => $model,
                        'thinking' => ['type' => 'disabled'],
                        'messages' => [
                            ['role' => 'system', 'content' => $systemPrompt.$schemaHint],
                            ['role' => 'user', 'content' => $userPrompt],
                        ],
                        'temperature' => $temperature,
                        'max_tokens' => 2500,
                        'response_format' => ['type' => 'json_object'],
                        'stream' => false,
                    ]);

                if (! $response->successful()) {
                    $lastError = "HTTP {$response->status()} ({$model}): ".mb_substr($response->body(), 0, 220);
                    if (in_array($response->status(), [401, 403], true)) {
                        break;
                    }

                    continue;
                }

                $rawText = (string) ($response->json('choices.0.message.content') ?? '');
                $cleanText = preg_replace('/^```json\s*|\s*```$/i', '', trim($rawText)) ?? trim($rawText);
                $decoded = json_decode($cleanText, true);

                if (! is_array($decoded) || empty($decoded['judul'])) {
                    $lastError = "Format JSON tidak valid dari Z.AI ({$model}).";

                    continue;
                }

                return [
                    'model' => "zai/{$model}",
                    'data' => $decoded,
                ];
            } catch (\Throwable $e) {
                $lastError = "{$model}: ".$e->getMessage();
            }
        }

        throw new \RuntimeException('Gagal menyusun berita dengan Z.AI: '.$lastError);
    }

    protected function normalizeOutput(array $data, string $model, array $input): array
    {
        $kategori = trim((string) ($data['kategori_saran'] ?? ''));
        if (! in_array($kategori, self::ALLOWED_CATEGORIES, true)) {
            $kategori = ! empty($input['kategori']) && in_array($input['kategori'], self::ALLOWED_CATEGORIES, true)
                ? $input['kategori']
                : 'Pemerintahan';
        }

        $fiveW = $data['five_w_one_h'] ?? [];
        $captions = $data['social_captions'] ?? [];
        $judul = trim(strip_tags((string) ($data['judul'] ?? '')));
        $ringkasan = trim(strip_tags((string) ($data['ringkasan'] ?? '')));
        $kontenHtml = $this->sanitizeHtml((string) ($data['konten_html'] ?? ''));

        $engine = app(SocialHashtagEngine::class);
        $profile = appProfile();
        $sourceText = trim($judul.' '.$ringkasan.' '.strip_tags($kontenHtml));
        $aiContextualTags = array_values(array_filter(array_map('strval', (array) ($data['contextual_hashtags'] ?? []))));
        $userTags = $engine->parseTags($input['custom_hashtags'] ?? '', $sourceText);

        $fbBundle = $engine->buildForNews('facebook', $judul, $sourceText, $kategori, $aiContextualTags, $userTags, $profile);
        $igBundle = $engine->buildForNews('instagram', $judul, $sourceText, $kategori, $aiContextualTags, $userTags, $profile);
        $ttBundle = $engine->buildForNews('tiktok', $judul, $sourceText, $kategori, $aiContextualTags, $userTags, $profile);

        $rawFb = $this->ensureTerminalPunctuation(str_replace('*', '', trim(strip_tags((string) ($captions['facebook'] ?? '')))));
        $rawIg = $this->ensureTerminalPunctuation(str_replace('*', '', trim(strip_tags((string) ($captions['instagram'] ?? '')))));
        $rawTt = str_replace('*', '', trim(strip_tags((string) ($captions['tiktok'] ?? ''))));
        $ttTitle = mb_substr(trim(strip_tags((string) ($captions['tiktok_title'] ?? ''))) ?: $judul, 0, 90);
        $mediaType = (string) ($input['media_type'] ?? AttractiveCopyStyleService::MEDIA_SINGLE_PHOTO);
        $copyStyle = (string) ($input['copy_style'] ?? AttractiveCopyStyleService::STYLE_ATRAKTIF);
        $socialOnly = (bool) ($input['social_only'] ?? false);
        $coverHook = trim(strip_tags((string) ($captions['video_cover_hook'] ?? '')));
        if ($mediaType === AttractiveCopyStyleService::MEDIA_VIDEO && $coverHook === '') {
            $coverHook = app(AttractiveCopyStyleService::class)->buildDeterministicVideoCoverHook(
                $judul,
                trim((string) ($fiveW['where'] ?? '')) ?: null
            );
        }
        $coverHook = $mediaType === AttractiveCopyStyleService::MEDIA_VIDEO ? mb_substr($coverHook, 0, 48) : '';

        return [
            'judul' => $judul,
            'ringkasan' => $ringkasan,
            'konten_html' => $kontenHtml,
            'kategori_saran' => $kategori,
            'missing_fields' => array_values(array_filter((array) ($data['missing_fields'] ?? []))),
            'five_w_one_h' => [
                'what' => trim((string) ($fiveW['what'] ?? ($input['what'] ?? ''))),
                'who' => trim((string) ($fiveW['who'] ?? ($input['who'] ?? ''))),
                'when' => trim((string) ($fiveW['when'] ?? ($input['when'] ?? ''))),
                'where' => trim((string) ($fiveW['where'] ?? ($input['where'] ?? ''))),
                'why' => trim((string) ($fiveW['why'] ?? ($input['why'] ?? ''))),
                'how' => trim((string) ($fiveW['how'] ?? ($input['how'] ?? ''))),
                'direct_quotes' => trim((string) ($input['direct_quotes'] ?? '')),
            ],
            'social_captions' => [
                'facebook' => $engine->applyPlatformHashtags($rawFb, $fbBundle['hashtags']),
                'instagram' => $engine->applyPlatformHashtags($rawIg, $igBundle['hashtags'], $igBundle['mentions']),
                'tiktok' => $engine->applyPlatformHashtags($rawTt, $ttBundle['hashtags'], $ttBundle['mentions'], SocialHashtagEngine::TIKTOK_CAPTION_MAX_LENGTH),
                'tiktok_title' => $ttTitle,
                'video_cover_hook' => $coverHook,
                'copy_style' => $copyStyle,
                'media_type' => $mediaType,
                'fb_first_comment' => ! $socialOnly,
            ],
            'contextual_hashtags' => $engine->parseTags($aiContextualTags, $sourceText),
            'model_used' => $model,
        ];
    }

    /**
     * Sanitasi HTML hasil AI untuk mencegah Stored XSS.
     */
    protected function sanitizeHtml(string $html): string
    {
        $clean = preg_replace('/<(script|style|iframe|object|embed)[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $clean = strip_tags($clean, '<p><br><strong><b><em><i><ul><ol><li><h3><h4><blockquote>');
        $clean = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;
        $clean = preg_replace('/javascript\s*:/i', '', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Pastikan kalimat penutup badan caption non-tagar berakhir dengan tanda baca yang tepat (EYD V).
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
