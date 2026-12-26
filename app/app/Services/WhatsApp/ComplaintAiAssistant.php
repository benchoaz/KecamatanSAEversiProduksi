<?php

namespace App\Services\WhatsApp;

use App\Models\AppProfile;
use App\Models\PublicService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Dedicated, low-temperature (0.2) AI assistant for Kecamatan Complaint Operators.
 * - Strictly isolated from citizen AiHandler.
 * - Masks PII (NIK, phone, reporter name) before calling external AI APIs (UU PDP).
 * - ZERO external AI calls for sensitive (whistleblower/corruption) complaints.
 */
class ComplaintAiAssistant
{
    /**
     * Interpret an operator's natural-language WhatsApp reply and draft an official response.
     *
     * @return array{
     *     action: string,
     *     target_status: string,
     *     draft_reply: string,
     *     internal_summary: string,
     *     suggestions: array<int, string>,
     *     used_ai: bool
     * }
     */
    public function analyzeOperatorReply(PublicService $service, string $operatorRawInput): array
    {
        $raw = trim($operatorRawInput);
        $lower = mb_strtolower($raw);

        // 1. ZERO-AI GUARD for sensitive (whistleblower/corruption/dana desa) complaints
        if ($service->is_sensitive) {
            return $this->buildRuleFallback($service, $raw, true);
        }

        // 2. Quick help detection ("bingung", "gimana", "saran")
        $asksHelp = (bool) preg_match('/\b(bingung|gimana|bagaimana|saran|bantu|tolong\s+arah|langkah|bingung\s+jawab)\b/u', $lower)
            && mb_strlen($raw) < 60;

        $profile = AppProfile::first();
        if (! $profile) {
            return $this->buildRuleFallback($service, $raw, false, $asksHelp);
        }

        // Resolve API key: prefer dedicated complaint_ai_key if configured, else main Gemini/Z.AI key
        $provider = trim((string) ($profile->complaint_ai_provider ?: ($profile->ai_provider ?: 'gemini')));
        $apiKey = trim((string) ($profile->complaint_ai_key ?: ''));
        if ($apiKey === '') {
            $apiKey = ($provider === 'zai' || $provider === 'zhipu')
                ? trim((string) ($profile->zhipu_api_key ?? ''))
                : trim((string) ($profile->google_api_key ?? ''));
        }
        $zaiFallbackKey = trim((string) ($profile->zhipu_api_key ?? ''));

        if ($apiKey === '' && $zaiFallbackKey === '') {
            return $this->buildRuleFallback($service, $raw, false, $asksHelp);
        }

        // Mask PII before sending to external AI
        $maskedUraian = $this->maskPii((string) $service->uraian, $service);
        $maskedOperator = $this->maskPii($raw, $service);
        $desaLabel = $service->desa?->nama_desa ? "Desa {$service->desa->nama_desa}" : 'Umum / Kecamatan';
        $regionName = $profile->full_region_name ?? 'Kecamatan Besuk';

        $systemPrompt = "Anda adalah Asisten Resmi Operator Pengaduan {$regionName}.\n".
            "Tugas Anda: memahami maksud balasan santai dari Operator Kecamatan dan menyusun draf kalimat jawaban resmi pemerintahan yang santun, netral, jelas, dan aman secara hukum untuk warga.\n".
            "ATURAN WAJIB:\n".
            "1. Kembalikan HANYA JSON valid tanpa markdown fence.\n".
            "2. Format JSON: {\"action\":\"proses|balas|selesai|ditolak|bantu\",\"draft_reply\":\"...\",\"internal_summary\":\"...\",\"suggestions\":[\"...\",\"...\"]}\n".
            "3. Pilihan action:\n".
            "   - \"selesai\": jika operator menyatakan aduan sudah selesai/beres/ditangani/tuntas.\n".
            "   - \"ditolak\": jika operator menyatakan laporan palsu/hoax/tidak valid.\n".
            "   - \"balas\": jika operator hanya ingin memberi kabar perkembangan tanpa mengubah status.\n".
            "   - \"bantu\": jika operator tampak bingung/meminta saran langkah penanganan.\n".
            "   - \"proses\": default jika operator meminta memberi tahu warga bahwa aduan sedang dicek/ditindaklanjuti/dikoordinasikan.\n".
            "4. Gaya draft_reply: sapa 'Bapak/Ibu', ringkas (1-2 paragraf pendek), TANPA emoji, TANPA markdown ** atau ###, gunakan *teks* (1 bintang) jika perlu penekanan. DILARANG mengarang fakta yang tidak disebut operator.\n".
            "5. Jika action=\"bantu\", isi array suggestions dengan 2-3 opsi langkah konkret singkat untuk operator.";

        $userPrompt = "ADUAN WARGA:\n".
            "- Lokasi: {$desaLabel}\n".
            "- Status saat ini: {$service->status}\n".
            "- Isi aduan (PII disamarkan): {$maskedUraian}\n\n".
            "BALASAN OPERATOR:\n\"{$maskedOperator}\"\n\n".
            'Hasilkan JSON sekarang:';

        try {
            $jsonText = null;
            if ($provider === 'gemini' && $apiKey !== '') {
                try {
                    $jsonText = $this->callGemini($apiKey, $profile->getGeminiBaseUrl(), $systemPrompt, $userPrompt);
                } catch (\Throwable $e) {
                    if ($zaiFallbackKey !== '') {
                        $jsonText = $this->callZai($zaiFallbackKey, $systemPrompt, $userPrompt);
                    } else {
                        throw $e;
                    }
                }
            } elseif (in_array($provider, ['zai', 'zhipu'], true) && ($apiKey !== '' || $zaiFallbackKey !== '')) {
                $jsonText = $this->callZai($apiKey ?: $zaiFallbackKey, $systemPrompt, $userPrompt);
            }

            if ($jsonText) {
                $parsed = $this->parseJsonResponse($jsonText);
                if ($parsed !== null) {
                    $action = in_array($parsed['action'] ?? '', ['proses', 'balas', 'selesai', 'ditolak', 'bantu'], true)
                        ? $parsed['action']
                        : 'proses';

                    $targetStatus = match ($action) {
                        'selesai' => PublicService::STATUS_SELESAI,
                        'ditolak' => PublicService::STATUS_DITOLAK,
                        'balas', 'bantu' => $service->status,
                        default => PublicService::STATUS_DIPROSES,
                    };

                    $draft = trim((string) ($parsed['draft_reply'] ?? ''));
                    $draft = WhatsAppManager::formatForWhatsApp($draft);

                    return [
                        'action' => $action,
                        'target_status' => $targetStatus,
                        'draft_reply' => $draft !== '' ? $draft : $this->buildRuleFallback($service, $raw, false)['draft_reply'],
                        'internal_summary' => trim((string) ($parsed['internal_summary'] ?? $raw)),
                        'suggestions' => is_array($parsed['suggestions'] ?? null) ? array_slice($parsed['suggestions'], 0, 3) : [],
                        'used_ai' => true,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[ComplaintAiAssistant] Fallback ke rule karena error AI: '.$e->getMessage());
        }

        return $this->buildRuleFallback($service, $raw, false, $asksHelp);
    }

    /**
     * Mask NIK, phone numbers, and reporter name before external AI call.
     */
    public function maskPii(string $text, PublicService $service): string
    {
        $masked = preg_replace('/\b\d{16}\b/', '[NIK]', $text) ?? $text;
        $masked = preg_replace('/(?:\+?62|0)8\d{7,12}\b/', '[NO_HP]', $masked) ?? $masked;

        $reporterName = trim((string) ($service->nama_pemohon ?? ''));
        if ($reporterName !== '' && strcasecmp($reporterName, 'ANONIM') !== 0 && mb_strlen($reporterName) >= 3) {
            $masked = str_ireplace($reporterName, '[PELAPOR]', $masked);
        }

        return $masked;
    }

    protected function callGemini(string $apiKey, ?string $baseUrl, string $systemPrompt, string $userPrompt): string
    {
        $base = rtrim((string) ($baseUrl ?: 'https://generativelanguage.googleapis.com'), '/');
        $models = ['gemini-3.1-flash-lite', 'gemini-flash-lite-latest'];
        $lastErr = '';

        foreach ($models as $model) {
            try {
                $resp = Http::timeout(8)
                    ->connectTimeout(3)
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("{$base}/v1beta/models/{$model}:generateContent", [
                        'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
                        'contents' => [['role' => 'user', 'parts' => [['text' => $userPrompt]]]],
                        'generationConfig' => [
                            'temperature' => 0.2,
                            'maxOutputTokens' => 512,
                            'responseMimeType' => 'application/json',
                        ],
                    ]);

                if ($resp->successful()) {
                    $text = trim((string) data_get($resp->json(), 'candidates.0.content.parts.0.text', ''));
                    if ($text !== '') {
                        return $text;
                    }
                }
                $lastErr = $resp->body();
            } catch (\Throwable $e) {
                $lastErr = $e->getMessage();
            }
        }

        throw new \RuntimeException('Gemini ComplaintAiAssistant error: '.$lastErr);
    }

    protected function callZai(string $apiKey, string $systemPrompt, string $userPrompt): string
    {
        $resp = Http::timeout(12)
            ->connectTimeout(4)
            ->withHeaders(['Authorization' => "Bearer {$apiKey}"])
            ->post('https://api.z.ai/api/paas/v4/chat/completions', [
                'model' => 'glm-4.5-flash',
                'thinking' => ['type' => 'disabled'],
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
                'temperature' => 0.2,
                'max_tokens' => 512,
            ]);

        if ($resp->successful()) {
            $content = trim((string) data_get($resp->json(), 'choices.0.message.content', ''));
            if ($content !== '') {
                return $content;
            }
        }

        throw new \RuntimeException('Z.AI ComplaintAiAssistant error: '.$resp->body());
    }

    protected function parseJsonResponse(string $raw): ?array
    {
        $clean = trim($raw);
        $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\s*```$/', '', $clean) ?? $clean;

        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{[\s\S]*\}/', $clean, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    protected function buildRuleFallback(PublicService $service, string $raw, bool $isSensitive, bool $asksHelp = false): array
    {
        $lower = mb_strtolower($raw);

        if ($asksHelp) {
            return [
                'action' => 'bantu',
                'target_status' => $service->status,
                'draft_reply' => '',
                'internal_summary' => 'Operator meminta saran penanganan',
                'suggestions' => [
                    'Balas: "sedang kami koordinasikan dengan desa/instansi terkait" (mengubah status ke Sedang Diproses)',
                    'Balas: "mohon lengkapi detail lokasi/foto kejadian" (meminta klarifikasi pelapor)',
                    'Balas: "sudah selesai ditangani" + foto bukti (menutup aduan sebagai Selesai)',
                ],
                'used_ai' => false,
            ];
        }

        if (preg_match('/\b(selesai|beres|tuntas|sudah\s+ditangani|sudah\s+dibantu|sudah\s+diperbaiki)\b/u', $lower)) {
            $action = 'selesai';
            $targetStatus = PublicService::STATUS_SELESAI;
            $draft = $isSensitive
                ? "Terima kasih Bapak/Ibu. Penelaahan dan tindak lanjut atas laporan rahasia Anda telah selesai dilaksanakan oleh Pimpinan Kecamatan. Catatan: {$raw}"
                : "Terima kasih Bapak/Ibu. Pengaduan Anda telah selesai ditindaklanjuti. Hasil penanganan: {$raw}. Semoga bermanfaat.";
        } elseif (preg_match('/\b(tolak|ditolak|hoax|palsu|tidak\s+valid)\b/u', $lower)) {
            $action = 'ditolak';
            $targetStatus = PublicService::STATUS_DITOLAK;
            $draft = "Mohon maaf Bapak/Ibu, setelah verifikasi lapangan laporan Anda belum dapat ditindaklanjuti dengan keterangan: {$raw}.";
        } else {
            $action = 'proses';
            $targetStatus = PublicService::STATUS_DIPROSES;
            $draft = $isSensitive
                ? "Terima kasih Bapak/Ibu. Laporan rahasia Anda sedang dalam proses penelaahan oleh Pimpinan Kecamatan. Perkembangan: {$raw}"
                : "Terima kasih Bapak/Ibu. Pengaduan Anda saat ini sedang kami tindak lanjuti. Perkembangan: {$raw}. Kami akan segera mengabari perkembangan selanjutnya.";
        }

        return [
            'action' => $action,
            'target_status' => $targetStatus,
            'draft_reply' => $draft,
            'internal_summary' => $raw,
            'suggestions' => [],
            'used_ai' => false,
        ];
    }
}
