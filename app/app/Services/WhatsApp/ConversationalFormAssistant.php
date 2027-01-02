<?php

namespace App\Services\WhatsApp;

use App\Models\AppProfile;
use App\Models\PublicService;
use App\Services\AI\AiRouterService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Unified conversational AI understanding layer for WhatsApp multi-step sub-menus:
 * - umkm_promo (Promosi Produk UMKM)
 * - jasa_reg   (Pendaftaran Jasa Warga)
 * - complaint  (Pengaduan Masyarakat — with Zero-AI Guard for sensitive/whistleblower reports)
 *
 * Understands natural Indonesian, regional languages (Javanese, Madurese, Sundanese, etc.),
 * abbreviations, and keyboard typos, returning a strict JSON structure for:
 *   PROVIDE_DATA | QUESTION | REVISE | CONFIRM | CANCEL | UNCLEAR
 *
 * Fail-safe: returns null on any AI error/timeout or when AI is disabled, allowing
 * callers to fall back cleanly to their deterministic parsers.
 */
class ConversationalFormAssistant
{
    public const FLOW_UMKM = 'umkm_promo';

    public const FLOW_JASA = 'jasa_reg';

    public const FLOW_COMPLAINT = 'complaint';

    /**
     * Analyze a natural-language citizen message inside an active sub-menu.
     *
     * @param  array<string, mixed>  $existingData
     * @return array{intent: string, extracted: array<string, mixed>, reply_to_question: ?string, confidence: float}|null
     */
    public function analyze(string $flow, string $currentStep, string $message, array $existingData = []): ?array
    {
        $trimmed = trim($message);
        if ($trimmed === '' || $trimmed === '[PHOTO_UPLOAD]') {
            return null;
        }

        // ZERO-AI GUARD: Never send sensitive whistleblower/corruption complaint text to external AI
        if ($flow === self::FLOW_COMPLAINT) {
            $classification = PublicService::classifyComplaintText($trimmed);
            if (! empty($classification['is_sensitive'])) {
                return null;
            }
        }

        $startTime = microtime(true);

        try {
            $profile = AppProfile::first();
            if (! $profile || ! $profile->is_ai_active) {
                return null;
            }

            $existingSummary = $this->summarizeExistingData($flow, $existingData);
            $cacheKey = 'wa_conv_form:'.md5($flow.'|'.$currentStep.'|'.mb_strtolower($trimmed).'|'.$existingSummary);
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }

            [$systemPrompt, $userPrompt] = $this->buildPrompts($flow, $currentStep, $trimmed, $existingSummary);

            $rawText = $this->callConfiguredProvider($profile, $systemPrompt, $userPrompt);
            $parsed = $this->parseAndValidateJson($flow, $rawText);

            if ($parsed === null) {
                return null;
            }

            Cache::put($cacheKey, $parsed, now()->addMinutes(5));

            try {
                Log::info('WA_CONVERSATIONAL_FORM', [
                    'flow' => $flow,
                    'step' => $currentStep,
                    'intent' => $parsed['intent'],
                    'extracted_keys' => array_keys($parsed['extracted']),
                    'confidence' => $parsed['confidence'],
                    'latency_ms' => round((microtime(true) - $startTime) * 1000, 1),
                ]);
            } catch (\Throwable) {
            }

            return $parsed;
        } catch (\Throwable $e) {
            try {
                Log::debug('ConversationalFormAssistant skipped/failed: '.$e->getMessage());
            } catch (\Throwable) {
            }

            return null;
        }
    }

    /**
     * Build compact flow-specific prompts.
     *
     * @return array{0: string, 1: string}
     */
    protected function buildPrompts(string $flow, string $currentStep, string $message, string $existingSummary): array
    {
        $profile = appProfile();
        $regionFull = $profile->full_region_name ?: 'Kecamatan';
        $parentRegion = $profile->parent_region_name;
        $samples = $profile->sampleDesaNames(3);
        $s1 = $samples[0] ?? 'Sukamaju';
        $s2 = $samples[1] ?? 'Mekarjaya';
        $s3 = $samples[2] ?? 'Harapan';

        $schemaBlock = match ($flow) {
            self::FLOW_UMKM => <<<TXT
ALUR: Pendaftaran Promosi Produk UMKM {$regionFull} (100% gratis, tayang di FB/IG/TikTok/Website resmi Kecamatan, foto opsional maks 5 foto bisa ketik LEWATI, bisa ditarik kapan saja).
KOLOM EKSTRAKSI (isi null jika tidak disebut):
- "nama_usaha": string nama usaha/toko/warung
- "desa": string nama desa saja tanpa kata "Desa" (contoh: "{$s1}", "{$s2}", "{$s3}")
- "nama_produk": string nama produk/barang yang dijual
- "harga": integer rupiah murni tanpa titik/Rp (contoh: "15rb" -> 15000, "10 ribuan" -> 10000, jika tidak disebut/nego -> null)
- "deskripsi": string keunggulan/keterangan singkat produk
TXT,
            self::FLOW_JASA => <<<TXT
ALUR: Pendaftaran Direktori Jasa & Tenaga Ahli {$regionFull} (100% gratis, diverifikasi Desa/Kecamatan, nomor WA tampil publik sesuai izin UU PDP, foto opsional bisa ketik LEWATI, bisa dicabut kapan saja dengan ketik HAPUS JASA).
KOLOM EKSTRAKSI (isi null jika tidak disebut):
- "display_name": string nama penyedia jasa / orang / bengkel
- "service_area": string nama desa saja tanpa kata "Desa" (contoh: "{$s1}", "{$s2}")
- "job_title": string jenis jasa/keahlian (contoh: "Tukang Bangunan", "Servis AC", "Ojek")
- "price": integer tarif rupiah murni (contoh: "120rb" -> 120000, jika nego/tidak disebut -> null)
- "short_description": string keterangan singkat keahlian/jam layanan
TXT,
            default => <<<TXT
ALUR: Pengaduan Masyarakat {$regionFull} (100% gratis, identitas bisa dirahasiakan/ANONIM, estimasi tindak lanjut awal maks 2x24 jam, mendapat PIN lacak untuk pantau via WA ketik STATUS, foto bukti opsional).
KOLOM EKSTRAKSI (isi null jika tidak disebut):
- "nama": string nama lengkap pelapor (null jika tidak disebut atau jika minta anonim)
- "is_anonim": boolean true jika warga minta identitas dirahasiakan/anonim/tanpa nama, else null
- "desa": string nama desa lokasi kejadian tanpa kata "Desa" (isi "Umum / Kecamatan" jika warga bilang umum/tidak tahu desanya, else null)
- "uraian": string isi keluhan/laporan kejadian yang disampaikan warga
TXT,
        };

        $s1Lower = mb_strtolower($s1);
        $s2Lower = mb_strtolower($s2);
        $systemPrompt = "Anda adalah asisten pemahaman bahasa alami untuk Bot WhatsApp layanan publik {$regionFull}, {$parentRegion}.\n"
            ."Anda memahami Bahasa Indonesia baku & santai, singkatan chat, typo keyboard, Bahasa Jawa, Bahasa Madura, Bahasa Sunda, dan Bahasa Inggris.\n\n"
            ."{$schemaBlock}\n\n"
            ."TUGAS: Analisis pesan warga pada langkah aktif dan kembalikan HANYA JSON VALID tanpa markdown fence:\n"
            ."{\"intent\":\"PROVIDE_DATA|QUESTION|REVISE|CONFIRM|CANCEL|ABUSIVE|UNCLEAR\",\"extracted\":{...},\"reply_to_question\":null,\"confidence\":0.9}\n\n"
            ."ATURAN KETAT:\n"
            ."1. PROVIDE_DATA: warga memberikan data (boleh 1 kolom atau beberapa kolom sekaligus meski tanpa tanda '-', atau campuran bahasa daerah/singkatan).\n"
            ."2. REVISE: warga mengoreksi/mengubah data yang sudah tercatat sebelumnya (mis. 'harganya salah harusnya 20rb', 'desanya {$s2Lower} bukan {$s1Lower}'). Isi HANYA kolom yang dikoreksi.\n"
            ."3. QUESTION: warga bertanya tentang layanan/proses (mis. 'ini gratis kan?', 'foto boleh nyusul?'). Jawab singkat, santun (sapa Bapak/Ibu), maksimal 2 kalimat di reply_to_question, TANPA emoji, TANPA markdown **.\n"
            ."4. CANCEL: warga jelas ingin membatalkan/tidak jadi/berhenti/keluar dalam bahasa/typo apa pun (mis. 'gk sido wed', 'lo dhaddi', 'gak jadi ah').\n"
            ."5. CONFIRM: warga menyetujui/konfirmasi YA pada langkah konfirmasi (mis. 'nggih pak', 'enggih', 'iya lanjut', 'sudah benar').\n"
            ."6. ABUSIVE: warga mengirim kata kasar, umpatan, kata porno/vulgar, pelecehan, atau promosi ilegal (judi/narkoba/prostitusi) dalam bahasa/slang/typo apa pun. Kosongkan extracted {}.\n"
            .'7. DILARANG mengarang data yang tidak disebut warga (biarkan null). Jangan anggap kalimat pertanyaan atau umpatan sebagai nama usaha/orang.';

        $userPrompt = "Langkah aktif: {$currentStep}\n"
            ."Data yang sudah tercatat: {$existingSummary}\n"
            ."Pesan warga: \"{$message}\"\n"
            .'Kembalikan JSON sekarang:';

        return [$systemPrompt, $userPrompt];
    }

    /**
     * Build a concise summary of already-captured fields (without sensitive phone/NIK).
     *
     * @param  array<string, mixed>  $existingData
     */
    protected function summarizeExistingData(string $flow, array $existingData): string
    {
        $keys = match ($flow) {
            self::FLOW_UMKM => ['pending_nama_usaha', 'nama_usaha', 'desa', 'nama_produk', 'harga', 'deskripsi'],
            self::FLOW_JASA => ['pending_display_name', 'display_name', 'service_area', 'job_title', 'price', 'short_description'],
            default => ['complaint_name', 'complaint_privacy', 'complaint_desa_label', 'complaint_uraian'],
        };

        $parts = [];
        foreach ($keys as $k) {
            $val = $existingData[$k] ?? null;
            if ($val !== null && $val !== '') {
                $parts[] = $k.'='.Str::limit((string) $val, 80, '');
            }
        }

        return empty($parts) ? '(belum ada)' : implode(', ', $parts);
    }

    /**
     * Parse raw LLM response into a strictly validated structure.
     *
     * @return array{intent: string, extracted: array<string, mixed>, reply_to_question: ?string, confidence: float}|null
     */
    protected function parseAndValidateJson(string $flow, string $rawText): ?array
    {
        $clean = trim($rawText);
        $clean = (string) preg_replace('/^```(?:json)?\s*/i', '', $clean);
        $clean = (string) preg_replace('/\s*```$/', '', $clean);

        $decoded = json_decode($clean, true);
        if (! is_array($decoded)) {
            if (preg_match('/\{.*\}/s', $clean, $m)) {
                $decoded = json_decode($m[0], true);
            }
        }

        if (! is_array($decoded)) {
            return null;
        }

        $intent = strtoupper(trim((string) ($decoded['intent'] ?? 'UNCLEAR')));
        $allowedIntents = ['PROVIDE_DATA', 'QUESTION', 'REVISE', 'CONFIRM', 'CANCEL', 'ABUSIVE', 'UNCLEAR'];
        if (! in_array($intent, $allowedIntents, true)) {
            $intent = 'UNCLEAR';
        }

        $confidence = is_numeric($decoded['confidence'] ?? null)
            ? max(0.0, min(1.0, (float) $decoded['confidence']))
            : 0.8;

        $rawExtracted = is_array($decoded['extracted'] ?? null) ? $decoded['extracted'] : [];
        $extracted = $this->sanitizeExtracted($flow, $rawExtracted);

        $replyToQuestion = null;
        if (isset($decoded['reply_to_question']) && is_string($decoded['reply_to_question'])) {
            $qReply = trim($decoded['reply_to_question']);
            if ($qReply !== '' && strtolower($qReply) !== 'null') {
                $replyToQuestion = WhatsAppManager::formatForWhatsApp($qReply);
            }
        }

        return [
            'intent' => $intent,
            'extracted' => $extracted,
            'reply_to_question' => $replyToQuestion,
            'confidence' => $confidence,
        ];
    }

    /**
     * Whitelist & sanitize extracted fields per flow.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    protected function sanitizeExtracted(string $flow, array $raw): array
    {
        $out = [];

        if ($flow === self::FLOW_UMKM) {
            foreach (['nama_usaha' => 120, 'desa' => 80, 'nama_produk' => 120, 'deskripsi' => 500] as $field => $limit) {
                $v = $this->cleanString($raw[$field] ?? null, $limit);
                if ($v !== null) {
                    if ($field === 'desa') {
                        $v = trim((string) preg_replace('/^desa\s+/iu', '', $v));
                    }
                    if ($v !== '') {
                        $out[$field] = $v;
                    }
                }
            }
            if (isset($raw['harga']) && $raw['harga'] !== null && $raw['harga'] !== '') {
                $price = $this->cleanPrice($raw['harga']);
                if ($price !== null) {
                    $out['harga'] = $price;
                }
            }
        } elseif ($flow === self::FLOW_JASA) {
            foreach (['display_name' => 100, 'service_area' => 80, 'job_title' => 100, 'short_description' => 300] as $field => $limit) {
                $v = $this->cleanString($raw[$field] ?? null, $limit);
                if ($v !== null) {
                    if ($field === 'service_area') {
                        $v = trim((string) preg_replace('/^desa\s+/iu', '', $v));
                    }
                    if ($v !== '') {
                        $out[$field] = $v;
                    }
                }
            }
            if (isset($raw['price']) && $raw['price'] !== null && $raw['price'] !== '') {
                $price = $this->cleanPrice($raw['price']);
                if ($price !== null) {
                    $out['price'] = $price;
                }
            }
        } else {
            foreach (['nama' => 100, 'desa' => 80, 'uraian' => 1500] as $field => $limit) {
                $v = $this->cleanString($raw[$field] ?? null, $limit);
                if ($v !== null) {
                    if ($field === 'desa') {
                        $v = trim((string) preg_replace('/^desa\s+/iu', '', $v));
                    }
                    if ($v !== '') {
                        $out[$field] = $v;
                    }
                }
            }
            if (isset($raw['is_anonim']) && $raw['is_anonim'] === true) {
                $out['is_anonim'] = true;
            }
        }

        return $out;
    }

    protected function cleanString(mixed $val, int $maxLen): ?string
    {
        if (! is_string($val) && ! is_numeric($val)) {
            return null;
        }
        $s = trim((string) $val);
        if ($s === '' || strtolower($s) === 'null' || $s === '-') {
            return null;
        }

        return Str::limit($s, $maxLen, '');
    }

    protected function cleanPrice(mixed $val): ?int
    {
        if (is_int($val) || is_float($val)) {
            return max(0, (int) round((float) $val));
        }

        $s = mb_strtolower(trim((string) $val));
        if ($s === '' || $s === 'null' || str_contains($s, 'nego')) {
            return null;
        }

        if (preg_match('/(\d+(?:[\.,]\d+)?)\s*(jt|juta)\b/u', $s, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 1000000);
        }
        if (preg_match('/(\d+(?:[\.,]\d+)?)\s*(rb|ribu|ribuan|k)\b/u', $s, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 1000);
        }

        $digits = preg_replace('/[^0-9]/', '', $s);
        if ($digits === null || $digits === '') {
            return null;
        }

        return max(0, (int) $digits);
    }

    /**
     * Call configured AI provider with per-model failover (Gemini -> Z.AI / OpenAI-compatible).
     */
    protected function callConfiguredProvider(AppProfile $profile, string $systemPrompt, string $userPrompt): string
    {
        $provider = $profile->ai_provider ?? 'gemini';
        $router = app(AiRouterService::class);

        if ($provider === 'gemini') {
            $geminiKey = trim((string) ($profile->google_api_key ?? ''));
            $zaiKey = trim((string) ($profile->zhipu_api_key ?? ''));
            $lastError = null;

            if ($geminiKey !== '' && $router->isAvailable('gemini')) {
                try {
                    $result = $this->askGeminiJson($geminiKey, $profile->getGeminiBaseUrl(), $systemPrompt, $userPrompt);
                    $router->recordSuccess('gemini');

                    return $result;
                } catch (\Throwable $e) {
                    $lastError = $e;
                    $router->recordFailure('gemini', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_GEMINI_COOLDOWN_SECONDS);
                }
            }

            // Strictly Z.AI only as fallback (NEVER spend paid OpenAI USD on form extraction)
            if ($zaiKey !== '' && $router->isAvailable('zai')) {
                try {
                    $result = $this->askOpenAiCompatibleJson(
                        'https://api.z.ai/api/paas/v4/chat/completions',
                        $zaiKey,
                        'glm-4.5-flash',
                        $systemPrompt,
                        $userPrompt,
                        ['thinking' => ['type' => 'disabled']]
                    );
                    $router->recordSuccess('zai');

                    return $result;
                } catch (\Throwable $e) {
                    $lastError = $e;
                    $router->recordFailure('zai', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_ZAI_COOLDOWN_SECONDS);
                }
            }

            throw $lastError ?? new \RuntimeException('Gemini and Z.AI unavailable or in circuit cooldown.');
        }

        if (in_array($provider, ['zai', 'zhipu'], true)) {
            if (! $router->isAvailable('zai')) {
                throw new \RuntimeException('Z.AI circuit breaker is open.');
            }

            try {
                $result = $this->askOpenAiCompatibleJson(
                    'https://api.z.ai/api/paas/v4/chat/completions',
                    trim((string) ($profile->zhipu_api_key ?? '')),
                    'glm-4.5-flash',
                    $systemPrompt,
                    $userPrompt,
                    ['thinking' => ['type' => 'disabled']]
                );
                $router->recordSuccess('zai');

                return $result;
            } catch (\Throwable $e) {
                $router->recordFailure('zai', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_ZAI_COOLDOWN_SECONDS);
                throw $e;
            }
        }

        if ($provider === 'openai') {
            return $this->askOpenAiCompatibleJson(
                'https://api.openai.com/v1/chat/completions',
                trim((string) ($profile->openai_api_key ?? '')),
                'gpt-4o-mini',
                $systemPrompt,
                $userPrompt
            );
        }

        $compatMap = [
            'deepseek' => ['url' => 'https://api.deepseek.com/chat/completions', 'key' => $profile->deepseek_api_key ?? '', 'model' => 'deepseek-chat'],
            'xai' => ['url' => 'https://api.x.ai/v1/chat/completions', 'key' => $profile->xai_api_key ?? '', 'model' => 'grok-beta'],
            'openrouter' => ['url' => 'https://openrouter.ai/api/v1/chat/completions', 'key' => $profile->openrouter_api_key ?? '', 'model' => 'google/gemini-flash-1.5'],
            'dashscope' => ['url' => 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions', 'key' => $profile->dashscope_api_key ?? '', 'model' => 'qwen-turbo'],
        ];

        if (isset($compatMap[$provider])) {
            $cfg = $compatMap[$provider];

            return $this->askOpenAiCompatibleJson(
                $cfg['url'],
                trim((string) $cfg['key']),
                $cfg['model'],
                $systemPrompt,
                $userPrompt
            );
        }

        throw new \RuntimeException('No active AI provider configured.');
    }

    protected function askGeminiJson(string $apiKey, string $baseUrl, string $systemPrompt, string $userPrompt): string
    {
        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $userPrompt]],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 256,
                'responseMimeType' => 'application/json',
            ],
        ];

        $models = ['gemini-3.1-flash-lite', 'gemini-flash-lite-latest'];
        $lastError = '';

        foreach ($models as $model) {
            try {
                $url = rtrim($baseUrl, '/')."/v1beta/models/{$model}:generateContent";
                $response = Http::timeout(4)
                    ->connectTimeout(2)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post($url, $payload);

                if ($response->successful()) {
                    $parts = $response->json('candidates.0.content.parts') ?? [];
                    $text = '';
                    foreach ($parts as $part) {
                        if (isset($part['text']) && is_string($part['text'])) {
                            $text .= $part['text'];
                        }
                    }
                    if (trim($text) !== '') {
                        return trim($text);
                    }
                }

                $lastError = "HTTP {$response->status()} ({$model})";
                if (! in_array($response->status(), [400, 404, 429, 503], true)) {
                    break;
                }
            } catch (\Throwable $e) {
                $lastError = "{$model}: ".$e->getMessage();

                continue;
            }
        }

        throw new \RuntimeException('Gemini conversational form failed: '.$lastError);
    }

    protected function askOpenAiCompatibleJson(
        string $url,
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt,
        array $extraBody = []
    ): string {
        if ($apiKey === '') {
            throw new \RuntimeException('API key kosong.');
        }

        $body = array_merge([
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => 0.1,
            'max_tokens' => 256,
            'stream' => false,
        ], $extraBody);

        $timeout = str_contains($url, 'api.z.ai') ? 6 : 4;
        $response = Http::timeout($timeout)
            ->connectTimeout(2)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->withHeaders([
                'Authorization' => "Bearer {$apiKey}",
                'HTTP-Referer' => (string) config('app.url'),
            ])
            ->post($url, $body);

        if ($response->successful()) {
            $text = trim((string) ($response->json('choices.0.message.content') ?? ''));
            if ($text !== '') {
                return $text;
            }
        }

        throw new \RuntimeException("OpenAI-compatible conversational form failed: HTTP {$response->status()}");
    }
}
