<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebChatLog;
use App\Services\Agenda\AgendaScheduleService;
use App\Services\Economy\SembakoQueryService;
use App\Services\FaqSearchService;
use App\Services\WhatsApp\AiHandler;
use App\Services\WhatsApp\WebChatFormHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebChatController extends Controller
{
    public function __construct(
        private AiHandler $aiHandler,
        private FaqSearchService $faqSearchService,
        private WebChatFormHandler $webChatFormHandler
    ) {}

    /**
     * Endpoint AI Chat khusus Website / Aplikasi.
     * Mencatat seluruh interaksi ke tabel terpisah `web_chat_logs` (TIDAK ke `whatsapp_logs`).
     */
    public function ask(Request $request): JsonResponse
    {
        $profile = appProfile();
        $regionName = $profile?->full_region_name ?: 'Kecamatan';
        if ($profile && ! ($profile->is_web_chat_active ?? true)) {
            return response()->json([
                'success' => false,
                'reply' => "Asisten Chat Website sedang dinonaktifkan sementara oleh admin {$regionName}.",
            ], 503);
        }

        $validated = $request->validate([
            'message' => 'required|string|min:2|max:400',
            'session_id' => 'nullable|string|max:64|regex:/^[a-zA-Z0-9_-]+$/',
            'channel' => 'nullable|in:website,web_mobile,app',
        ]);

        $message = trim($validated['message']);
        $sessionId = $validated['session_id'] ?? ('web_'.Str::random(12));
        $channel = $validated['channel'] ?? WebChatLog::CHANNEL_WEBSITE;
        $ipHash = hash('sha256', (string) $request->ip().'|'.config('app.key'));
        $startedAt = microtime(true);

        // 0-A. Blokir perintah mutasi admin (#agenda, #pengumuman, dll.) di endpoint publik tanpa autentikasi
        if (preg_match('/^[#\/](agenda|pengumuman|banner|catat|hapus|update|perintah|server|keamanan)\b/iu', $message)) {
            $loginUrl = rtrim((string) ($profile?->public_url ?: config('app.url')), '/').'/login';
            $reply = "Perintah admin *{$message}* tidak dapat dijalankan di chat publik tanpa login.\n\n".
                "Silakan login terlebih dahulu ke Portal Admin di {$loginUrl} untuk mengaktifkan *Mode Operator* di chat website, atau kirim perintah melalui nomor WhatsApp petugas yang terdaftar.";

            return response()->json([
                'success' => true,
                'session_id' => $sessionId,
                'channel' => $channel,
                'source_engine' => 'operator_auth_guard',
                'reply' => $reply,
            ]);
        }

        // 0-B. Deterministik Info & Agenda Hari Ini (Zero-PII, 0 token AI, selalu akurat)
        $agendaService = app(AgendaScheduleService::class);
        if ($agendaService->isPublicAgendaQuery($message)) {
            $agendaReply = $agendaService->getDeterministicPublicReply($message, 'website');
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            $this->safeLog([
                'session_id' => $sessionId,
                'channel' => $channel,
                'ip_hash' => $ipHash,
                'message' => $message,
                'response' => $agendaReply,
                'source_engine' => 'agenda_local_db',
                'intent' => 'public_agenda_lookup',
                'latency_ms' => $latencyMs,
                'success' => true,
            ]);

            return response()->json([
                'success' => true,
                'session_id' => $sessionId,
                'channel' => $channel,
                'source_engine' => 'agenda_local_db',
                'reply' => $agendaReply,
            ]);
        }

        // 0. Conversational Form Assistant di Chat Web (pengaduan langsung & rangkuman pendaftaran UMKM/Jasa -> form web)
        $formResult = $this->webChatFormHandler->tryHandle($sessionId, $message, $ipHash);
        if ($formResult !== null && ! empty($formResult['reply'])) {
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            $this->safeLog([
                'session_id' => $sessionId,
                'channel' => $channel,
                'ip_hash' => $ipHash,
                'message' => $message,
                'response' => $formResult['reply'],
                'source_engine' => $formResult['source_engine'] ?? 'web_conversational_form',
                'ai_model' => $profile?->ai_provider ?? 'gemini',
                'intent' => $formResult['intent'] ?? 'web_conversational_form',
                'latency_ms' => $latencyMs,
                'success' => true,
            ]);

            return response()->json([
                'success' => true,
                'session_id' => $sessionId,
                'channel' => $channel,
                'source_engine' => $formResult['source_engine'] ?? 'web_conversational_form',
                'reply' => $formResult['reply'],
            ]);
        }

        // 1. Prioritas utama: AI Asisten Digital (memori terisolasi di Redis)
        $aiResult = $this->aiHandler->handleWebChat($sessionId, $message, $channel);

        if ($aiResult && ! empty($aiResult['reply'])) {
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            $this->safeLog([
                'session_id' => $sessionId,
                'channel' => $channel,
                'ip_hash' => $ipHash,
                'message' => $message,
                'response' => $aiResult['reply'],
                'source_engine' => 'ai_assistant',
                'ai_model' => $aiResult['ai_model'] ?? null,
                'intent' => $aiResult['intent'] ?? 'web_ai_assistant',
                'latency_ms' => $latencyMs,
                'success' => true,
            ]);

            return response()->json([
                'success' => true,
                'session_id' => $sessionId,
                'channel' => $channel,
                'source_engine' => 'ai_assistant',
                'reply' => $aiResult['reply'],
            ]);
        }

        // 2. Fallback otomatis ke pencarian FAQ lokal bila AI sedang tidak aktif / sibuk
        $faqData = $this->faqSearchService->search($message);
        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        if (! empty($faqData['found'])) {
            $multiple = ! empty($faqData['multiple']);
            $replyText = $multiple
                ? 'Beberapa topik ditemukan di database layanan kami:'
                : (string) ($faqData['results'][0]['jawaban'] ?? $faqData['results'][0]['answer'] ?? $faqData['answer'] ?? '');

            $this->safeLog([
                'session_id' => $sessionId,
                'channel' => $channel,
                'ip_hash' => $ipHash,
                'message' => $message,
                'response' => $replyText,
                'source_engine' => 'faq_fallback',
                'intent' => 'faq_search',
                'latency_ms' => $latencyMs,
                'success' => true,
            ]);

            return response()->json([
                'success' => true,
                'session_id' => $sessionId,
                'channel' => $channel,
                'source_engine' => 'faq_fallback',
                'multiple' => $multiple,
                'results' => $faqData['results'] ?? [],
                'reply' => $replyText,
            ]);
        }

        // 2b. Fallback deterministik Harga Bahan Pokok bila AI sedang tidak aktif / sibuk
        if (preg_match('/\b(sembako|bahan\s+pokok|harga\s+(?:pangan|pasar|beras|gula|minyak|minyakita|telur|daging|ayam|sapi|cabai|cabe|bawang|elpiji|lpg|pupuk))\b/iu', $message)) {
            $sembakoReply = app(SembakoQueryService::class)->getWhatsAppDeterministicReply($message);
            if ($sembakoReply !== null) {
                $this->safeLog([
                    'session_id' => $sessionId,
                    'channel' => $channel,
                    'ip_hash' => $ipHash,
                    'message' => $message,
                    'response' => $sembakoReply,
                    'source_engine' => 'sembako_local_db',
                    'intent' => 'sembako_price_lookup',
                    'latency_ms' => $latencyMs,
                    'success' => true,
                ]);

                return response()->json([
                    'success' => true,
                    'session_id' => $sessionId,
                    'channel' => $channel,
                    'source_engine' => 'sembako_local_db',
                    'reply' => $sembakoReply,
                ]);
            }
        }

        $publicUrl = rtrim((string) ($profile?->public_url ?: config('app.url')), '/');
        $fallbackMsg = "Mohon maaf Bapak/Ibu, asisten AI sedang sibuk sehingga jawaban otomatis belum tersedia saat ini.\n\n".
            "Bapak/Ibu dapat langsung mengakses layanan resmi {$regionName} berikut:\n".
            "• Layanan & Cek Status: {$publicUrl}/#layanan\n".
            "• Promosi UMKM & Jasa: {$publicUrl}/ekonomi\n".
            "• Pengaduan Masyarakat: {$publicUrl}/#pengaduan\n\n".
            'Atau klik *Butuh Tindak Lanjut Petugas?* di bawah agar petugas membantu langsung.';

        $this->safeLog([
            'session_id' => $sessionId,
            'channel' => $channel,
            'ip_hash' => $ipHash,
            'message' => $message,
            'response' => $fallbackMsg,
            'source_engine' => 'faq_fallback',
            'intent' => 'not_found',
            'latency_ms' => $latencyMs,
            'success' => false,
        ]);

        return response()->json([
            'success' => true,
            'session_id' => $sessionId,
            'channel' => $channel,
            'source_engine' => 'faq_fallback',
            'reply' => $fallbackMsg,
        ]);
    }

    private function safeLog(array $data): void
    {
        try {
            WebChatLog::create($data);
        } catch (\Throwable $e) {
            try {
                \Log::warning('[WebChatLog Error] '.$e->getMessage());
            } catch (\Throwable) {
            }
        }
    }
}
