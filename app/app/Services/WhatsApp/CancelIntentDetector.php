<?php

namespace App\Services\WhatsApp;

use App\Models\AppProfile;
use App\Services\AI\AiRouterService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Centralized hybrid cancel-intent detector for all WhatsApp bot sub-menus.
 *
 * Layer 1 (Fast Path, 0 ms, 0 API cost):
 *   - Immediately skips empty/media-only inputs, numeric choices, affirmative/navigation
 *     commands, URLs, structured multi-part inputs, and long texts.
 *   - Matches normalized cancel phrases across Indonesian (formal & slang/typos),
 *     Javanese, Madurese, and English.
 *
 * Layer 2 (Lightweight Contextual AI Classifier):
 *   - For short ambiguous phrases not matched in Layer 1, asks the configured LLM
 *     (Gemini / Z.AI / OpenAI / OpenAI-compatible) with the current step context
 *     to return strictly "CANCEL" or "CONTINUE".
 *   - Cached briefly to avoid duplicate API calls.
 *
 * Layer 3 (Fail-Safe):
 *   - If AI is disabled, unconfigured, slow, or errors out, safely returns false.
 */
class CancelIntentDetector
{
    /**
     * Unconditional cancel keywords/phrases (normalized lowercase).
     */
    protected const EXACT_CANCEL_PHRASES = [
        // Formal & standard Indonesian / English
        'batal',
        '/batal',
        'batalkan',
        'batalin',
        'dibatalin',
        'dibatalkan',
        'cancel',
        '/cancel',
        'cancel it',
        'cancel this',
        'stop',
        '/stop',
        'berhenti',
        'henti',
        'hentikan',
        'urung',
        'exit',
        'quit',
        'abort',
        'keluar',
        'keluar menu',
        'akhiri',
        'tutup sesi',

        // Casual / slang / typo Indonesian
        'gak jadi',
        'ga jadi',
        'gk jadi',
        'g jadi',
        'gajadi',
        'gakjadi',
        'gkjadi',
        'nggak jadi',
        'ngga jadi',
        'nga jadi',
        'ndak jadi',
        'dak jadi',
        'tidak jadi',
        'tdk jadi',
        'tak jadi',
        'enggak jadi',
        'engga jadi',
        'g jd',
        'gk jd',
        'gak jd',
        'ga jd',
        'tdk jd',
        'gak usah',
        'ga usah',
        'gk usah',
        'g usah',
        'gausah',
        'gakusah',
        'gkusah',
        'nggak usah',
        'ngga usah',
        'ndak usah',
        'tidak usah',
        'tdk usah',
        'tak usah',
        'enggak usah',
        'engga usah',
        'jangan',
        'jangan dulu',
        'jgn dulu',
        'ga jadi daftar',
        'gak jadi daftar',
        'gk jadi daftar',
        'tidak jadi daftar',
        'ga jadi lapor',
        'gak jadi lapor',
        'gk jadi lapor',
        'tidak jadi lapor',
        'ga jadi promosi',
        'gak jadi promosi',
        'gk jadi promosi',
        'tidak jadi promosi',
        'lain kali',
        'lain waktu',
        'kapan kapan',
        'kapan-kapan',
        'udah gak jadi',
        'udah gk jadi',
        'udah ga jadi',
        'sudah tidak jadi',
        'tidak mau',
        'gak mau',
        'ga mau',
        'gk mau',
        'nggak mau',
        'males',
        'malas',

        // Javanese (Pendalungan / Jawa Timur)
        'ora sido',
        'ra sido',
        'gak sido',
        'ga sido',
        'gk sido',
        'g sido',
        'gasido',
        'gaksido',
        'nggak sido',
        'ndak sido',
        'ora jadi',
        'ra jadi',
        'ora usah',
        'ra usah',
        'mboten sido',
        'boten sido',
        'mboten sah',
        'boten sah',
        'mboten usah',
        'empun',
        'sampun',
        'ora gelem',
        'gak gelem',
        'emoh',
        'moh',

        // Madurese (Probolinggo / Besuk)
        "lo' dhaddi",
        'lok dhaddi',
        'lo dhaddi',
        "lo' daddi",
        'lok daddi',
        'lo daddi',
        'tak dhaddi',
        "ta' dhaddi",
        'ta dhaddi',
        'tak daddi',
        "ta' daddi",
        'ta daddi',
        'tak sidah',
        "ta' sidah",
        'tak sida',
        "ta' sida",
        'tak sidda',
        "ta' sidda",
        "lo' usa",
        'lok usa',
        "ta' usa",
        'tak usa',
        "lo' osah",
        'lok osah',
        "ta' osah",
        'tak osah',
        'ampon',
        'dhina',
        'dinah',
        "jha'",

        // English casual
        'nevermind',
        'never mind',
        'nvm',
        'forget it',
        'no thanks',
        'no thank you',
        'cancel please',
        'please cancel',
        "don't want",
        'dont want',
    ];

    /**
     * Simple "no" words that only mean cancel on explicit Yes/No confirmation steps.
     */
    protected const SIMPLE_NO_PHRASES = [
        'tidak',
        'tdk',
        'no',
        'n',
        'nope',
        'gak',
        'ga',
        'gk',
        'nggak',
        'ngga',
        'enggak',
        'engga',
        'ndak',
        'ora',
        'mboten',
        'boten',
        'enja',
        "enja'",
        'bunten',
    ];

    /**
     * Unconditional affirmative / confirmation phrases (normalized lowercase).
     */
    protected const EXACT_CONFIRM_PHRASES = [
        // Indonesian formal & casual
        'ya',
        'y',
        'iya',
        'iy',
        'yap',
        'yep',
        'yup',
        'ok',
        'oke',
        'okey',
        'okay',
        'sip',
        'siap',
        'setuju',
        'kirim',
        'kirimkan',
        'simpan',
        'lanjut',
        'lanjutkan',
        'benar',
        'betul',
        'sudah benar',
        'sudah betul',
        'udah benar',
        'udah betul',
        'sudah sesuai',
        'udah sesuai',
        'sesuai',
        'cocok',
        'gas',
        'proses',
        'boleh',
        'baik',
        'ya kirim',
        'iya kirim',
        'ya setuju',
        'iya setuju',
        'ya benar',
        'iya benar',
        'ya simpan',
        'iya simpan',
        'ya lanjut',
        'iya lanjut',
        'setuju kirim',
        'kirim sekarang',

        // Javanese
        'nggih',
        'inggih',
        'nggeh',
        'inggeh',
        'monggo',
        'sumonggo',
        'iyo',
        'hooh',
        'heeh',
        'he eh',
        'wes bener',
        'wis bener',
        'sampun leres',
        'leres',

        // Madurese
        'enggi',
        'enggih',
        'iyeh',
        'iye',
        'bhender',
        'bender',
        'lerres',
        'ampon bhender',
        'pon bhender',

        // English
        'yes',
        'yeah',
        'sure',
        'confirm',
        'confirmed',
        'agree',
        'agreed',
        'send',
        'send it',
        'proceed',
        'submit',
        'correct',
        'looks good',
        'all good',
    ];

    /**
     * Common valid non-cancel commands/affirmatives that should NEVER hit AI.
     */
    protected const FAST_SKIP_EXACT = [
        'ya', 'y', 'iya', 'yes', 'ok', 'oke', 'okey', 'okay', 'sip', 'siap',
        'lanjut', 'lanjutkan', 'setuju', 'kirim', 'simpan', 'selesai',
        'lewati', 'skip', 'anonim', 'anonymous', 'rahasia', 'umum',
        'buka', 'libur', 'menu', '0', 'kembali', 'halo', 'hai', 'assalamualaikum',
        'ya tarik', 'hapus', 'edit', 'ubah', 'preview', 'publish', 'terbitkan',
        'draft', 'draf', 'cek', 'status', 'syarat', 'promosi', 'berita',
    ];

    /**
     * Leading/trailing politeness fillers stripped during normalization.
     */
    protected const FILLER_WORDS = [
        'pak', 'bu', 'ibu', 'bapak', 'mas', 'mbak', 'mba', 'kak', 'min', 'admin', 'bot',
        'gan', 'bos', 'bro', 'sis', 'om', 'tante', 'kang', 'cak', 'ning', 'lek', 'lik',
        'ya', 'yah', 'deh', 'dong', 'donk', 'aja', 'saja', 'ae', 'wae', 'dulu', 'dl', 'dlu',
        'wes', 'wis', 'lah', 'kok', 'nih', 'tuh', 'sih', 'pun', 'pon',
        'maaf', 'mohon maaf', 'punten', 'permisi', 'sorry', 'sory', 'please', 'pls', 'tolong',
        'terima kasih', 'makasih', 'thanks', 'suwun', 'matur nuwun', 'mator sakalangkong',
        'saya', 'aku', 'sy', 'ak', 'kulo', 'kaula', 'engko',
    ];

    /**
     * Determine whether the user's message intends to cancel the active sub-menu/flow.
     *
     * @param  array{has_media?: bool, allow_simple_no?: bool, skip_words?: array<int, string>, use_ai?: bool}  $options
     */
    public function isCancel(string $message, string $stepContext = '', array $options = []): bool
    {
        $hasMedia = (bool) ($options['has_media'] ?? false);
        $allowSimpleNo = (bool) ($options['allow_simple_no'] ?? false);
        $skipWords = array_map('mb_strtolower', (array) ($options['skip_words'] ?? []));
        $useAi = (bool) ($options['use_ai'] ?? true);

        $trimmed = trim($message);
        if ($trimmed === '' || $trimmed === '[PHOTO_UPLOAD]') {
            return false;
        }

        // If user sent a media attachment (photo/video) with empty or descriptive caption,
        // only allow explicit Layer-1 cancel phrases, never AI-guess on photo captions.
        $normalized = $this->normalize($trimmed);
        if ($normalized === '') {
            return false;
        }

        // Step-specific valid keywords (e.g. "tidak"/"belum"/"nanti" on photo upload steps)
        if (! empty($skipWords) && in_array($normalized, $skipWords, true)) {
            return false;
        }

        // Layer 1a: Exact match on normalized text
        if ($this->matchesLocalCancel($normalized, $allowSimpleNo)) {
            return true;
        }

        // Layer 1b: Match after stripping leading/trailing politeness fillers
        $stripped = $this->stripFillers($normalized);
        if ($stripped !== '' && $stripped !== $normalized) {
            if (! empty($skipWords) && in_array($stripped, $skipWords, true)) {
                return false;
            }
            if ($this->matchesLocalCancel($stripped, $allowSimpleNo)) {
                return true;
            }
        }

        // Layer 1c: Pattern match for short messages containing unmistakable cancel stems
        // (catches typos in trailing words like "Gk sido wed", "gk jadi ahh", "ora sido wes mas")
        if (! $hasMedia && ! $this->shouldSkipAi($trimmed, $normalized) && $this->matchesLocalCancelPattern($normalized)) {
            return true;
        }

        // Fast-skip checks before considering AI
        if (! $useAi || $hasMedia || $this->shouldSkipAi($trimmed, $normalized)) {
            return false;
        }

        // Layer 2: Contextual lightweight AI classification
        return $this->classifyWithAi($trimmed, $normalized, $stepContext, $allowSimpleNo);
    }

    /**
     * Determine whether the user's message intends to confirm / approve ("YA") an active confirmation step.
     *
     * @param  array{has_media?: bool, use_ai?: bool}  $options
     */
    public function isConfirm(string $message, string $stepContext = '', array $options = []): bool
    {
        $hasMedia = (bool) ($options['has_media'] ?? false);
        $useAi = (bool) ($options['use_ai'] ?? true);

        $trimmed = trim($message);
        if ($trimmed === '' || $trimmed === '[PHOTO_UPLOAD]' || $hasMedia) {
            return false;
        }

        $normalized = $this->normalize($trimmed);
        if ($normalized === '') {
            return false;
        }

        // Never treat obvious cancel/no words as confirm
        if ($this->matchesLocalCancel($normalized, true)) {
            return false;
        }

        // Layer 1a: Exact match
        if (in_array($normalized, self::EXACT_CONFIRM_PHRASES, true)) {
            return true;
        }

        // Layer 1b: Match after stripping politeness fillers ("iya pak", "nggih bu", "enggi mas")
        $stripped = $this->stripFillers($normalized);
        if ($stripped !== '' && $stripped !== $normalized) {
            if ($this->matchesLocalCancel($stripped, true)) {
                return false;
            }
            if (in_array($stripped, self::EXACT_CONFIRM_PHRASES, true)) {
                return true;
            }
        }

        // Fast-skip before considering AI
        if (! $useAi || preg_match('/^[\d\.\,\-\s\+]+$/', $trimmed) || str_contains($trimmed, "\n") || mb_strlen($trimmed) > 60) {
            return false;
        }

        $wordCount = count(preg_split('/\s+/u', $normalized) ?: []);
        if ($wordCount > 8) {
            return false;
        }

        return $this->classifyConfirmWithAi($trimmed, $normalized, $stepContext);
    }

    /**
     * Lightweight AI classifier for multilingual confirmation intent ("CONFIRM" vs "OTHER").
     */
    protected function classifyConfirmWithAi(string $trimmed, string $normalized, string $stepContext): bool
    {
        try {
            $profile = AppProfile::first();
            if (! $profile || ! $profile->is_ai_active) {
                return false;
            }

            $contextLabel = $stepContext !== '' ? $stepContext : 'Konfirmasi layanan WhatsApp';
            $cacheKey = 'wa_confirm_intent:'.md5($contextLabel.'|'.$normalized);

            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                return (bool) $cached;
            }

            $systemPrompt = "Anda adalah klasifikator niat persetujuan (confirm intent) untuk bot WhatsApp layanan publik Kecamatan di Indonesia (memahami Bahasa Indonesia, slang, Jawa, Madura, Sunda, Inggris, dan bahasa lainnya).\n"
                ."Tugas: Tentukan apakah pesan pengguna berarti MENYETUJUI / KONFIRMASI YA untuk melanjutkan/mengirim data, atau BUKAN (revisi/tambahan teks/pertanyaan/penolakan).\n"
                ."Balas HANYA SATU KATA: CONFIRM atau OTHER.\n"
                ."Aturan ketat:\n"
                ."- Balas CONFIRM hanya jika pesan jelas merupakan persetujuan (mis. setuju, iya kirim saja, muhun, enggih, silakan proses).\n"
                ."- Balas OTHER jika pengguna menulis tambahan informasi, koreksi data, pertanyaan, atau penolakan.";

            $userPrompt = "Konteks langkah saat ini: {$contextLabel}\nPesan pengguna: \"{$trimmed}\"\nKeputusan (CONFIRM/OTHER):";

            $rawDecision = $this->callConfiguredProvider($profile, $systemPrompt, $userPrompt);
            $decision = strtoupper(trim((string) preg_replace('/[^A-Za-z]/', '', $rawDecision)));
            $isConfirm = ($decision === 'CONFIRM');

            Cache::put($cacheKey, $isConfirm, now()->addMinutes(10));

            return $isConfirm;
        } catch (\Throwable $e) {
            try {
                Log::debug('CancelIntentDetector confirm AI skipped/failed: '.$e->getMessage());
            } catch (\Throwable) {
            }

            return false;
        }
    }

    /**
     * Fast-path local dictionary match (no AI call).
     */
    protected function matchesLocalCancel(string $normalized, bool $allowSimpleNo): bool
    {
        if (in_array($normalized, self::EXACT_CANCEL_PHRASES, true)) {
            return true;
        }

        if ($allowSimpleNo && in_array($normalized, self::SIMPLE_NO_PHRASES, true)) {
            return true;
        }

        return false;
    }

    /**
     * Pattern match for short messages (<= 6 words) containing unmistakable cancel stems
     * across Indonesian, Javanese, Madurese, and English, resilient to trailing typos like "Gk sido wed".
     */
    protected function matchesLocalCancelPattern(string $normalized): bool
    {
        $words = preg_split('/\s+/u', $normalized) ?: [];
        if (count($words) > 6) {
            return false;
        }

        // Explicit cancel verbs (avoid passive "dibatalkan" in complaint stories unless alone)
        if (preg_match('/\b(batal|batalkan|batalin|cancel|urung|gajadi|gakjadi|gkjadi|gausah|gakusah|gkusah|gasido|gaksido|nevermind)\b/u', $normalized)) {
            return true;
        }

        // Negation + jadi/sido/usah/dhaddi/mau across ID / Javanese / Madurese
        if (preg_match(
            '/\b(gak|ga|gk|g|nggak|ngga|nga|ndak|dak|tidak|tdk|tak|ta\'?|enggak|engga|ora|ra|mboten|boten|lo\'?|lok)\s+(jadi|jd|jdi|sido|sida|sidah|sidda|usah|usa|osah|sah|dhaddi|daddi|mau|gelem)\b/u',
            $normalized
        )) {
            return true;
        }

        return false;
    }

    /**
     * Normalize text for matching (lowercase, unify apostrophes, collapse spaces, strip outer punctuation).
     */
    protected function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        // Normalize curly apostrophes to straight apostrophe (important for Madurese lo' / ta')
        $text = str_replace(["\u{2018}", "\u{2019}", '`', '´'], "'", $text);
        // Strip emojis and symbols except letters, numbers, spaces, slash, hyphen, apostrophe
        $text = (string) preg_replace("/[^\p{L}\p{N}\s\/\-\']/u", ' ', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);
        $text = trim($text, " \t\n\r\0\x0B-_");

        return $text;
    }

    /**
     * Remove common leading/trailing politeness fillers so phrases like
     * "maaf pak gk jadi deh" or "wes ora sido mas" match Layer 1 instantly.
     */
    protected function stripFillers(string $normalized): string
    {
        $words = preg_split('/\s+/u', $normalized) ?: [];
        if (count($words) <= 1) {
            return $normalized;
        }

        // Strip leading fillers (up to 3 words)
        $changed = true;
        $guard = 0;
        while ($changed && count($words) > 1 && $guard < 4) {
            $changed = false;
            $guard++;
            if (count($words) >= 2 && in_array($words[0].' '.$words[1], self::FILLER_WORDS, true)) {
                array_splice($words, 0, 2);
                $changed = true;
            } elseif (in_array($words[0], self::FILLER_WORDS, true)) {
                array_shift($words);
                $changed = true;
            }
        }

        // Strip trailing fillers (up to 3 words)
        $changed = true;
        $guard = 0;
        while ($changed && count($words) > 1 && $guard < 4) {
            $changed = false;
            $guard++;
            $lastIdx = count($words) - 1;
            if ($lastIdx >= 1 && in_array($words[$lastIdx - 1].' '.$words[$lastIdx], self::FILLER_WORDS, true)) {
                array_splice($words, $lastIdx - 1, 2);
                $changed = true;
            } elseif (in_array($words[$lastIdx], self::FILLER_WORDS, true)) {
                array_pop($words);
                $changed = true;
            }
        }

        return implode(' ', $words);
    }

    /**
     * Skip AI when the message is obviously structured data, a menu number, an affirmative,
     * a URL, or a long paragraph (complaint body / product description).
     */
    protected function shouldSkipAi(string $trimmed, string $normalized): bool
    {
        // Fast-skip common valid commands/affirmatives
        if (in_array($normalized, self::FAST_SKIP_EXACT, true)) {
            return true;
        }

        // Pure numbers, prices, phone numbers, PINs, menu selections
        if (preg_match('/^[\d\.\,\-\s\+]+$/', $trimmed)) {
            return true;
        }

        // Contains URL
        if (preg_match('#https?://#i', $trimmed)) {
            return true;
        }

        // Multi-line or long text (> 80 chars or > 12 words) is almost always data/story/complaint
        if (str_contains($trimmed, "\n") || mb_strlen($trimmed) > 80) {
            return true;
        }

        $wordCount = count(preg_split('/\s+/u', $normalized) ?: []);
        if ($wordCount > 12) {
            return true;
        }

        // Structured "X - Y" format (e.g. "Kerupuk Bu Siti - Desa Bago" or "Kripik - 15000")
        if (preg_match('/\S\s*[\-\|]\s*\S/u', $trimmed)) {
            return true;
        }

        // Contains explicit currency / price pattern (e.g. "Rp 15000", "15rb", "20k")
        if (preg_match('/\b(rp\.?\s*\d+|\d+\s*(rb|ribu|k|jt|juta))\b/i', $trimmed)) {
            return true;
        }

        return false;
    }

    /**
     * Ask the configured LLM whether this short message means CANCEL or CONTINUE.
     */
    protected function classifyWithAi(string $trimmed, string $normalized, string $stepContext, bool $allowSimpleNo): bool
    {
        try {
            $profile = AppProfile::first();
            if (! $profile || ! $profile->is_ai_active) {
                return false;
            }

            $contextLabel = $stepContext !== '' ? $stepContext : 'Sub-menu layanan WhatsApp';
            $cacheKey = 'wa_cancel_intent:'.md5($contextLabel.'|'.($allowSimpleNo ? '1' : '0').'|'.$normalized);

            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                return (bool) $cached;
            }

            $simpleNoRule = $allowSimpleNo
                ? 'Langkah ini adalah konfirmasi YA/TIDAK, jadi jawaban penolakan singkat (seperti tidak/no/ora/mboten/enja) berarti CANCEL.'
                : 'Jawaban singkat seperti "tidak" atau "belum" saja tanpa maksud keluar dari sesi berarti CONTINUE.';

            $systemPrompt = "Anda adalah klasifikator niat pembatalan (cancel intent) untuk bot WhatsApp layanan publik Kecamatan di Indonesia. Anda memahami semua bahasa (Bahasa Indonesia, slang/singkatan/typo, Bahasa Jawa, Bahasa Madura, Bahasa Sunda, Bahasa Inggris, Arab, dll.).\n"
                ."Tugas: Tentukan apakah pesan pengguna bermaksud MEMBATALKAN / MENGHENTIKAN / KELUAR dari proses saat ini, atau MELANJUTKAN / MENGISI DATA.\n"
                ."Balas HANYA SATU KATA: CANCEL atau CONTINUE.\n"
                ."Aturan ketat:\n"
                ."- Balas CANCEL hanya jika pengguna jelas ingin membatalkan, tidak jadi, berhenti, keluar, atau menunda proses ini.\n"
                ."- Balas CONTINUE jika pesan berupa nama orang, nama usaha, nama desa, nama produk, profesi/jasa, pertanyaan, sapaan, atau isi laporan (termasuk cerita yang kebetulan menyebut kata batal, mis. 'bantuan saya dibatalkan').\n"
                ."- {$simpleNoRule}";

            $userPrompt = "Konteks langkah saat ini: {$contextLabel}\nPesan pengguna: \"{$trimmed}\"\nKeputusan (CANCEL/CONTINUE):";

            $rawDecision = $this->callConfiguredProvider($profile, $systemPrompt, $userPrompt);
            $decision = strtoupper(trim((string) preg_replace('/[^A-Za-z]/', '', $rawDecision)));
            $isCancel = ($decision === 'CANCEL');

            Cache::put($cacheKey, $isCancel, now()->addMinutes(10));

            if ($isCancel) {
                Log::info('WA_AI_CANCEL_DETECTED', [
                    'context' => $contextLabel,
                    'message' => mb_substr($trimmed, 0, 80),
                    'provider' => $profile->ai_provider ?? 'gemini',
                ]);
            }

            return $isCancel;
        } catch (\Throwable $e) {
            try {
                Log::debug('CancelIntentDetector AI skipped/failed: '.$e->getMessage());
            } catch (\Throwable) {
            }

            return false;
        }
    }

    /**
     * Execute a fast, low-token classification call against the active AI provider.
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
                    $result = $this->askGeminiClassifier($geminiKey, $profile->getGeminiBaseUrl(), $systemPrompt, $userPrompt);
                    $router->recordSuccess('gemini');

                    return $result;
                } catch (\Throwable $e) {
                    $lastError = $e;
                    $router->recordFailure('gemini', AiRouterService::DEFAULT_FAILURE_THRESHOLD, AiRouterService::DEFAULT_GEMINI_COOLDOWN_SECONDS);
                }
            }

            // Strictly Z.AI only as fallback (NEVER spend paid OpenAI USD on lightweight cancel classifier)
            if ($zaiKey !== '' && $router->isAvailable('zai')) {
                try {
                    $result = $this->askOpenAiCompatibleClassifier(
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

            if ($lastError !== null) {
                throw $lastError;
            }

            return 'CONTINUE';
        }

        if (in_array($provider, ['zai', 'zhipu'], true)) {
            if (! $router->isAvailable('zai')) {
                return 'CONTINUE';
            }

            try {
                $result = $this->askOpenAiCompatibleClassifier(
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
            return $this->askOpenAiCompatibleClassifier(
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

            return $this->askOpenAiCompatibleClassifier(
                $cfg['url'],
                trim((string) $cfg['key']),
                $cfg['model'],
                $systemPrompt,
                $userPrompt
            );
        }

        return 'CONTINUE';
    }

    protected function askGeminiClassifier(string $apiKey, string $baseUrl, string $systemPrompt, string $userPrompt): string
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
                'temperature' => 0.0,
                'maxOutputTokens' => 16,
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

        throw new \RuntimeException('Gemini cancel classifier failed: '.$lastError);
    }

    protected function askOpenAiCompatibleClassifier(
        string $url,
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt,
        array $extraBody = []
    ): string {
        if ($apiKey === '') {
            return 'CONTINUE';
        }

        $body = array_merge([
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => 0.0,
            'max_tokens' => 8,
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
            return trim((string) ($response->json('choices.0.message.content') ?? ''));
        }

        throw new \RuntimeException("OpenAI-compatible cancel classifier failed: HTTP {$response->status()}");
    }
}
