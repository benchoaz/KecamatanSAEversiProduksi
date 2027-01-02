<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessIncomingWhatsappMessage;
use App\Models\ModuleSetting;
use App\Models\WahaN8nSetting;
use App\Models\WhatsappLog;
use App\Models\WhatsappSession;
use App\Services\Security\SecurityControlService;
use App\Services\Security\TelegramSecurityService;
use App\Services\WhatsApp\AiManagerRouter;
use App\Services\WhatsApp\IntentHandler;
use App\Services\WhatsApp\OperatorComplaintReplyHandler;
use App\Services\WhatsApp\PartnerComplaintReplyHandler;
use App\Services\WhatsApp\StateHandler;
use App\Services\WhatsApp\WaBotRouter;
use App\Services\WhatsApp\WaRateLimiter;
use App\Services\WhatsApp\WhatsAppManager;
use App\Services\WhatsApp\WorkingHoursGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class WhatsappController extends Controller
{
    protected IntentHandler $intentHandler;

    protected StateHandler $stateHandler;

    public function __construct(IntentHandler $intentHandler, StateHandler $stateHandler)
    {
        $this->intentHandler = $intentHandler;
        $this->stateHandler = $stateHandler;
    }

    /**
     * Main WhatsApp message handler
     * This is the single endpoint that n8n calls
     */
    public function handle(Request $request): JsonResponse
    {
        // Log minimal non-sensitive metadata only (never log headers or raw message bodies)
        if (config('app.debug')) {
            \Log::info('WHATSAPP_REQUEST_META', [
                'method' => $request->method(),
                'has_phone' => $request->filled('phone'),
                'message_len' => is_string($request->input('message')) ? mb_strlen($request->input('message')) : null,
            ]);
        }

        // 0. STRICT ANTI-GROUP & ANTI-BROADCAST GUARD (must run BEFORE payload.author overwrites payload.from)
        if ($this->isGroupOrBroadcastEvent($request)) {
            return response()->json([
                'success' => true,
                'ignored' => true,
                'reason' => 'group_or_broadcast_ignored',
            ]);
        }

        // =====================================================
        // TRANSFORM WAHA WEBHOOK FORMAT
        // n8n sends: { phone: null, message: { payload: { from, body } } }
        // We need: { phone: string, message: string }
        // =====================================================

        $phone = $request->input('phone');
        $message = $request->input('message');
        $extractedMediaUrl = $request->input('media_url') ?? $request->input('image_url') ?? $request->input('media_path');

        // Check if message is an array (WAHA event object from n8n)
        if (is_array($message) && isset($message['payload'])) {
            $payload = $message['payload'];

            // Extract phone from payload.author (prioritize real number) then payload.from
            if (isset($payload['author']) || isset($payload['from'])) {
                $rawFrom = $payload['author'] ?? $payload['from'];
                // Handle WAHA format: 628123:1@c.us
                $phone = explode('@', $rawFrom)[0];
                $phone = explode(':', $phone)[0];
            }

            // Extract message text from payload.body
            $message = $payload['body'] ?? $payload['text'] ?? $payload['caption'] ?? '';
            $extractedMediaUrl = $extractedMediaUrl
                ?? ($payload['media']['url'] ?? $payload['mediaUrl'] ?? null);

            $maskedPhone = strlen((string) $phone) >= 7
                ? substr((string) $phone, 0, 4).'xxxx'.substr((string) $phone, -3)
                : '[redacted]';
            \Log::info('WAHA n8n format detected, transforming data', [
                'masked_phone' => $maskedPhone,
                'message_len' => mb_strlen((string) $message),
            ]);

            // Replace request data with transformed data
            $request->merge([
                'phone' => $phone,
                'message' => $message,
            ]);
        }
        // Check if this is a direct WAHA webhook format (data.from and data.body)
        elseif ($request->has('data.from') && ($request->has('data.body') || $request->has('data.media'))) {
            $wahaData = $request->input('data');
            $phone = $wahaData['participant'] ?? $wahaData['author'] ?? $wahaData['from'];

            // Handle WAHA format: 628123:1@c.us
            $phone = explode('@', $phone)[0];
            $phone = explode(':', $phone)[0];

            $phone = preg_replace('/[^0-9]/', '', $phone);
            if (str_starts_with($phone, '0')) {
                $phone = '62'.substr($phone, 1);
            }
            $message = $wahaData['body'] ?? $wahaData['text'] ?? $wahaData['caption'] ?? '';
            $extractedMediaUrl = $extractedMediaUrl
                ?? ($wahaData['media']['url'] ?? $wahaData['mediaUrl'] ?? null);

            $maskedPhone = strlen((string) $phone) >= 7
                ? substr((string) $phone, 0, 4).'xxxx'.substr((string) $phone, -3)
                : '[redacted]';
            \Log::info('WAHA webhook format detected, transforming data', [
                'masked_phone' => $maskedPhone,
                'message_len' => mb_strlen((string) $message),
            ]);

            // Replace request data with transformed data
            $request->merge([
                'phone' => $phone,
                'message' => $message,
            ]);
        }

        // 1. FILTER BROADCAST / STATUS (CRITICAL)
        $originalPhone = $request->input('phone', '');
        if (! is_string($originalPhone) && ! is_numeric($originalPhone)) {
            return response()->json([
                'success' => false,
                'message' => 'Format nomor pengirim tidak valid.',
            ], 422);
        }
        $originalPhone = (string) $originalPhone;
        if (str_contains($originalPhone, 'status@broadcast') || $originalPhone === 'status') {
            return response()->json([
                'success' => true,
                'message' => 'Ignoring status broadcast event',
            ]);
        }

        // Validate request (izinkan message kosong jika membawa media foto untuk sesi berita/layanan)
        $request->validate([
            'phone' => 'required|string',
            'message' => 'nullable|string',
        ]);

        if (trim((string) $request->input('message', '')) === '' && empty($extractedMediaUrl)) {
            return response()->json([
                'success' => false,
                'message' => 'Pesan atau media tidak boleh kosong.',
            ], 422);
        }

        $phone = $request->input('phone');
        // Normalize phone consistently before session lookup (avoids duplicate session rows for 08xx vs 628xx)
        $phone = explode('@', $phone)[0];
        $phone = explode(':', $phone)[0];
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }
        $message = trim((string) $request->input('message', ''));

        $startTime = microtime(true);

        try {
            // Check maintenance mode
            if ($this->isMaintenanceMode()) {
                return $this->successResponse(
                    'Maaf, sistem sedang dalam pemeliharaan. Silakan coba beberapa saat lagi.'
                );
            }

            // Step 1: Human-handoff auto-pause (bypassed strictly for active trusted numbers)
            $aiManagerRouter = app(AiManagerRouter::class);
            $isTrustedSender = $aiManagerRouter->isActiveTrustedNumber($phone);
            $resumeKeywords = ['menu', '0', 'help', 'bantuan', 'lihat menu', 'daftar menu'];
            if (! $isTrustedSender && WaRateLimiter::isBotPaused($phone)) {
                if (in_array(strtolower($message), $resumeKeywords, true)) {
                    WaRateLimiter::resumeBot($phone);
                } else {
                    return response()->json([
                        'success' => true,
                        'ignored' => true,
                        'reason' => 'bot_paused_human_handoff',
                        'reply' => '',
                    ]);
                }
            }

            // Get or create session
            $session = WhatsappSession::getOrCreate($phone);

            // Clear stale sessions
            if ($session->isStale()) {
                $session->clear();
            }

            $stateBefore = $session->state;
            $msgId = (string) $request->input('msg_id', '');
            $repliedId = (string) $request->input('replied_id', '');
            $quotedText = (string) $request->input('quoted_text', '');
            $maskedPhone = $this->maskPhone($phone);
            $mediaArg = is_string($request->input('media_path')) ? $request->input('media_path') : (is_string($extractedMediaUrl) ? $extractedMediaUrl : null);
            $hasMediaFlag = (bool) $request->boolean('has_media', false);

            // 8-Step Single Precedence Pipeline:
            // Step 2: Active AI Manager confirmation / PIN state (TTL 5m, auto-switch on new card Reply)
            $response = $aiManagerRouter->tryHandleActiveState($phone, $message, $session, $repliedId, $quotedText);

            // Step 3: Native Reply to decision card (wa_decision_message_links -> legacy OperatorComplaintReplyHandler)
            if ($response === null) {
                $response = $aiManagerRouter->tryHandleCardReply($phone, $message, $session, $mediaArg, $hasMediaFlag, $msgId, $repliedId, $quotedText)
                    ?? app(OperatorComplaintReplyHandler::class)->tryHandle($phone, $message, $session, $mediaArg, $hasMediaFlag, $msgId, $repliedId, $quotedText);
            }

            // Step 4: Regional Partner Reply via native WhatsApp Reply (Kades/Polsek/Bidan/KUA/dll.)
            if ($response === null) {
                $response = app(PartnerComplaintReplyHandler::class)->tryHandle($phone, $message, $mediaArg, $hasMediaFlag, $msgId, $repliedId, $quotedText);
            }

            // Step 5: Explicit AI Manager / security / trusted commands (`#...`, `/...`, defense keywords)
            if ($response === null) {
                $response = $aiManagerRouter->tryHandleExplicitCommand($phone, $message, $session);
            }

            // Step 6: WaBotRouter priority flows (Berita & Promosi UMKM Dual-Mode)
            if ($response === null) {
                $response = app(WaBotRouter::class)->dispatchPriorityFlows(
                    $phone,
                    $message,
                    is_string($extractedMediaUrl) ? $extractedMediaUrl : null
                );
            }

            // Step 7 & 8: DesaConfirmationBotHandler (inside IntentHandler) & normal citizen flow
            if ($response === null) {
                if ($session->isActive()) {
                    $response = $this->stateHandler->handle(
                        $session,
                        $message,
                        is_string($request->input('media_path')) ? $request->input('media_path') : null,
                        $hasMediaFlag
                    );
                } else {
                    $response = $this->intentHandler->handle($phone, $message);
                }
            }

            // CRITICAL FIX: use array_key_exists (NOT isset!) because isset(null) is false in PHP,
            // which previously prevented $session->clear() from EVER running when state_update => null.
            if (array_key_exists('state_update', $response)) {
                if ($response['state_update'] === null) {
                    $session->clear();
                } else {
                    $session->updateState($response['state_update']);
                }
            }
            $stateAfter = $session->fresh()?->state;

            $duration = round((microtime(true) - $startTime) * 1000, 2);

            $replyPreview = 'NULL';
            if (isset($response['reply'])) {
                $replyText = is_array($response['reply']) ? json_encode($response['reply']) : $response['reply'];
                $replyPreview = is_string($replyText) ? mb_substr($replyText, 0, 80).'...' : 'Not a string';
            }

            $safeLogMessage = self::sanitizeMessageForLog($message, $stateBefore);

            \Log::info('WA_BOT_TRACE', [
                'ts' => now('Asia/Jakarta')->toIso8601String(),
                'msg_id' => $msgId !== '' ? $msgId : null,
                'phone_masked' => $maskedPhone,
                'text' => mb_substr($safeLogMessage, 0, 120),
                'state_before' => $stateBefore,
                'state_after' => $stateAfter,
                'intent' => $response['intent'] ?? 'N/A',
                'ai_model' => $response['ai_model'] ?? 'rule',
                'duration_ms' => $duration,
                'reply_preview' => $replyPreview,
            ]);

            if (empty($response['reply'])) {
                $response['reply'] = '🙏 Sistem sedang memproses. Silakan coba kembali beberapa saat lagi.';
            }

            $replyForLog = is_array($response['reply'] ?? '') ? json_encode($response['reply']) : (string) ($response['reply'] ?? '');

            WhatsappLog::logInteraction(
                $phone,
                $safeLogMessage,
                $response['intent'] ?? null,
                $replyForLog,
                $response['success'] ?? true
            );

            $response['chatId'] = $request->input('chatId');

            return response()->json($response);

        } catch (\Throwable $e) {
            try {
                \Log::error('Bot Handler Error: '.$e->getMessage());
            } catch (\Throwable) {
            }

            try {
                WhatsappLog::logInteraction(
                    $phone,
                    self::sanitizeMessageForLog($message, $stateBefore ?? null),
                    'error',
                    $e->getMessage(),
                    false
                );
            } catch (\Throwable) {
            }

            return $this->errorResponse(
                "🙏 *Mohon maaf Bapak/Ibu*, saat ini pesan Anda belum dapat kami proses secara otomatis.\n\n".
                'Silakan ketik *MENU* untuk menampilkan daftar layanan utama kami. Terima kasih atas pengertiannya! 😊'
            );
        }
    }

    protected function isMaintenanceMode(): bool
    {
        return ModuleSetting::where('key', 'whatsapp_maintenance_mode')
            ->where('value', '1')
            ->exists();
    }

    protected function successResponse(string $reply, ?string $stateUpdate = null): JsonResponse
    {
        return response()->json([
            'success' => true,
            'reply' => $reply,
            'state_update' => $stateUpdate,
        ]);
    }

    protected function errorResponse(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'reply' => $message,
            'state_update' => null,
        ]);
    }

    /**
     * Health check endpoint for monitoring & orchestrators.
     */
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => 'whatsapp-bot-brain',
            'provider' => WahaN8nSetting::getSettings()?->active_provider ?? 'waha',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Direct webhook receiver for GOWA (go-whatsapp-web-multidevice).
     * Eliminates the need for n8n (~450-750 MB RAM saved): receives GOWA event,
     * runs the same handle() bot brain, and sends reply directly via WhatsAppManager.
     */
    public function handleGowaWebhook(Request $request): JsonResponse
    {
        // HMAC-SHA256 verification: mandatory in production when exposed externally
        $secret = config('services.gowa.webhook_secret');
        if (empty($secret)) {
            if (app()->isProduction()) {
                return response()->json(['success' => false, 'message' => 'Webhook secret not configured in production'], 401);
            }
        } else {
            $sigHeader = (string) $request->header('X-Hub-Signature-256', '');
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
            if (! hash_equals($expected, $sigHeader)) {
                $sourceIp = (string) ($request->ip() ?? '');
                $hits10m = app(SecurityControlService::class)->recordSecurityMetric('gowa_hmac_401', $sourceIp);
                if ($hits10m >= 5) {
                    app(TelegramSecurityService::class)->sendAlert(
                        "PERINGATAN KEAMANAN — SPOOFING WEBHOOK GOWA\n".
                        "Terdeteksi {$hits10m} percobaan signature HMAC palsu (401) dalam 10 menit.\n".
                        "IP sumber terakhir: {$sourceIp}\n".
                        "Saran mitigasi: /blokir_ip {$sourceIp} 24J atau /kunci_gowa",
                        'gowa_hmac_spike_'.$sourceIp,
                        600
                    );
                }

                return response()->json(['success' => false, 'message' => 'Invalid webhook signature'], 401);
            }
        }

        // Kill-Switch: immediately reject all GOWA webhooks with HTTP 503 when locked by Admin IT
        if (app(SecurityControlService::class)->isGowaWebhookLocked()) {
            return response()->json([
                'success' => false,
                'message' => 'GOWA webhook sedang dikunci sementara oleh Admin Keamanan.',
            ], 503);
        }

        // 1. Only process incoming message events (ignore ack, receipt, presence, call, etc.)
        $event = strtolower((string) ($request->input('event') ?? $request->input('type') ?? ''));
        if ($event !== '' && ! in_array($event, ['message', 'messages.upsert', 'chat_message'], true)) {
            return response()->json(['success' => true, 'ignored' => true, 'reason' => 'non_message_event']);
        }

        // 2. Strict anti-group, anti-newsletter, anti-broadcast, and anti-self-loop guard
        if ($this->isGroupOrBroadcastEvent($request)) {
            return response()->json([
                'success' => true,
                'ignored' => true,
                'reason' => 'group_or_broadcast_ignored',
            ]);
        }

        $fromCandidates = [
            $request->input('from'),
            $request->input('sender_id'),
            $request->input('chat_id'),
            $request->input('payload.from'),
            $request->input('payload.chat_id'),
            $request->input('payload.sender_id'),
            $request->input('data.from'),
            $request->input('data.chat_id'),
        ];
        $from = '';
        foreach ($fromCandidates as $cand) {
            if (is_string($cand) && trim($cand) !== '') {
                $from = trim($cand);
                break;
            }
        }

        $isFromMe = filter_var(
            $request->input('from_me')
                ?? $request->input('is_from_me')
                ?? $request->input('payload.fromMe')
                ?? $request->input('payload.from_me')
                ?? $request->input('payload.is_from_me')
                ?? false,
            FILTER_VALIDATE_BOOLEAN
        );
        if (
            $isFromMe
            || empty($from)
            || str_contains($from, '@g.us')
            || str_contains($from, '@newsletter')
            || str_contains($from, 'status@broadcast')
        ) {
            \Log::warning('[GOWA Webhook] Ignored sender', [
                'event' => $event,
                'is_from_me' => $isFromMe,
                'has_from' => $from !== '',
                'top_keys' => array_keys($request->all()),
                'payload_keys' => is_array($request->input('payload')) ? array_keys($request->input('payload')) : [],
            ]);

            return response()->json(['success' => true, 'ignored' => true]);
        }

        // 3. Extract text & detect media / voice note attachments from GOWA payload variants
        $mediaType = strtolower((string) ($request->input('media_type') ?? $request->input('message.type') ?? $request->input('payload.type') ?? ''));
        $isVoiceNote = (bool) (
            $request->input('audio')
            || $request->input('message.audio')
            || $request->input('message.audioMessage')
            || $request->input('payload.audio')
            || $request->input('payload.audioMessage')
            || filter_var($request->input('message.audioMessage.ptt') ?? $request->input('payload.audioMessage.ptt') ?? false, FILTER_VALIDATE_BOOLEAN)
            || in_array($mediaType, ['audio', 'ptt', 'voice'], true)
        );
        $hasMedia = (bool) (
            $request->input('image')
            || $request->input('video')
            || $request->input('document')
            || $request->input('message.image')
            || $request->input('message.video')
            || $request->input('message.document')
            || $request->input('message.imageMessage')
            || $request->input('message.videoMessage')
            || $request->input('message.documentMessage')
            || $request->input('payload.image')
            || $request->input('payload.video')
            || $request->input('payload.document')
            || $request->input('payload.media')
            || $request->input('attachment')
            || filter_var($request->input('payload.hasMedia') ?? false, FILTER_VALIDATE_BOOLEAN)
            || in_array($mediaType, ['image', 'video', 'document', 'pdf'], true)
        );

        $textCandidates = [
            $request->input('message.text'),
            $request->input('message.conversation'),
            $request->input('message.caption'),
            $request->input('message.image.caption'),
            $request->input('message.video.caption'),
            $request->input('message.document.caption'),
            $request->input('payload.body'),
            $request->input('payload.text'),
            $request->input('payload.caption'),
            $request->input('payload.video.caption'),
            $request->input('payload.message.text'),
            $request->input('payload.message.conversation'),
            $request->input('payload.message.extendedTextMessage.text'),
            $request->input('payload.message'),
            $request->input('body'),
            $request->input('text'),
            $request->input('message'),
        ];
        $text = '';
        foreach ($textCandidates as $tc) {
            if (is_string($tc) && trim($tc) !== '') {
                $text = trim($tc);
                break;
            }
        }

        // Dukungan Share Contact (vCard) dari WhatsApp / GOWA
        if ($text === '') {
            $contactPhone = $this->extractPhoneFromGowaContact($request);
            if ($contactPhone !== '') {
                $text = $contactPhone;
            }
        }

        // Extract relative/direct media path from GOWA webhook payload variants
        $rawMediaCandidates = [
            $request->input('image'),
            $request->input('image.media_path'),
            $request->input('image.url'),
            $request->input('video'),
            $request->input('video.media_path'),
            $request->input('video.url'),
            $request->input('document'),
            $request->input('document.media_path'),
            $request->input('document.url'),
            $request->input('message.image'),
            $request->input('message.image.media_path'),
            $request->input('message.image.url'),
            $request->input('message.video'),
            $request->input('message.video.media_path'),
            $request->input('message.video.url'),
            $request->input('message.document'),
            $request->input('message.document.media_path'),
            $request->input('message.document.url'),
            $request->input('payload.image.media_path'),
            $request->input('payload.image.url'),
            $request->input('payload.image'),
            $request->input('payload.video.media_path'),
            $request->input('payload.video.url'),
            $request->input('payload.video'),
            $request->input('payload.document.media_path'),
            $request->input('payload.document.url'),
            $request->input('payload.document'),
            $request->input('payload.media.url'),
            $request->input('data.message.image'),
            $request->input('data.message.video'),
            $request->input('payload.mediaUrl'),
        ];
        $mediaPath = null;
        foreach ($rawMediaCandidates as $cand) {
            if (is_string($cand) && trim($cand) !== '') {
                $mediaPath = trim($cand);
                break;
            }
        }

        if ($text === '' && ! $hasMedia && ! $isVoiceNote) {
            \Log::warning('[GOWA Webhook] Ignored empty text/media', [
                'event' => $event,
                'top_keys' => array_keys($request->all()),
                'payload_keys' => is_array($request->input('payload')) ? array_keys($request->input('payload')) : [],
            ]);

            return response()->json(['success' => true, 'ignored' => true]);
        }

        $replyTarget = $from; // Pertahankan JID utuh (@lid atau @s.whatsapp.net) saat membalas ke GOWA
        $phone = explode(':', explode('@', $from)[0])[0];
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        // Guard against bot messaging its own number
        $botNumber = preg_replace('/[^0-9]/', '', (string) (WahaN8nSetting::getSettings()?->bot_number ?? ''));
        if ($botNumber !== '' && $phone === $botNumber) {
            return response()->json(['success' => true, 'ignored' => true, 'reason' => 'self_number']);
        }

        // Per-phone rate limit (protects bot without penalizing other citizens sharing GOWA IP)
        if (! WaRateLimiter::allowChat($phone)) {
            return response()->json(['success' => true, 'rate_limited' => true, 'reason' => 'per_phone_limit']);
        }

        // 4. Strict Idempotency / Deduplication Lock (prevents duplicate replies on GOWA webhook retries)
        // Jika msgId tersedia (unik per pesan WA), gunakan msgId saja agar pilihan menu berulang seperti "1" -> "1"
        // dalam < 20 detik TIDAK keliru dianggap duplikat! Fallback jendela 3 detik hanya jika msgId kosong.
        $msgId = (string) ($request->input('message.id') ?? $request->input('payload.id') ?? $request->input('id') ?? '');
        if ($msgId !== '') {
            if (! Cache::add("gowa_msgid_{$msgId}", 1, 3600)) {
                return response()->json(['success' => true, 'duplicate' => true]);
            }
        } else {
            $dedupeSignature = $text !== ''
                ? $text
                : '__MEDIA__'.$mediaType.'__'.($mediaPath ?: uniqid('', true));
            $windowKey = 'gowa_win_'.$phone.'_'.md5($dedupeSignature);
            if (! Cache::add($windowKey, 1, 3)) {
                return response()->json(['success' => true, 'duplicate' => true]);
            }
        }

        // 4b. Izinkan Voice Note / Audio hanya untuk nomor terpercaya yang sedang berada di langkah VO Studio Video
        //     (cek Redis/Cache O(1) < 1 ms). Warga umum tetap menerima balasan ramah `voice_note_guidance`.
        if ($isVoiceNote && $text === '') {
            $audioCandidates = [
                $request->input('audio'),
                $request->input('audio.media_path'),
                $request->input('audio.url'),
                $request->input('message.audio'),
                $request->input('message.audio.media_path'),
                $request->input('message.audio.url'),
                $request->input('message.audioMessage.media_path'),
                $request->input('message.audioMessage.url'),
                $request->input('payload.audio.media_path'),
                $request->input('payload.audio.url'),
                $request->input('payload.audio'),
                $request->input('payload.audioMessage.url'),
                $request->input('payload.mediaUrl'),
            ];
            $audioPath = null;
            foreach ($audioCandidates as $ac) {
                if (is_string($ac) && trim($ac) !== '') {
                    $audioPath = trim($ac);
                    break;
                }
            }

            if (Cache::has("wa_video_vo_awaiting:{$phone}") && $audioPath !== null) {
                $mediaPath = $audioPath;
                $text = '[AUDIO_UPLOAD]';
            } else {
                $profile = appProfile();
                $regionName = $profile->full_region_name ?: 'Wilayah Setempat';
                $hoursSummary = app(WorkingHoursGuard::class)->officeHoursSummary();
                $voiceReply = "Mohon maaf Bapak/Ibu, saat ini layanan otomatis {$regionName} belum dapat mendengarkan *pesan suara (voice note)*.\n\n".
                    "Agar bisa langsung dibantu, silakan ketik pesan singkat seperti:\n".
                    "• *MENU* — Melihat daftar layanan\n".
                    "• *syarat KTP* atau *syarat KK*\n".
                    "• *cek status* — Melacak berkas\n".
                    "• *PENGADUAN* — Menyampaikan laporan warga\n\n".
                    "Atau Bapak/Ibu dapat datang langsung ke Kantor {$regionName} pada jam kerja ({$hoursSummary}).";

                dispatch(function () use ($replyTarget, $phone, $voiceReply) {
                    WhatsAppManager::send($replyTarget, $voiceReply);
                    WhatsappLog::logInteraction($phone, '[VOICE_NOTE]', 'voice_note_guidance', $voiceReply, true);
                })->afterResponse();

                return response()->json([
                    'success' => true,
                    'voice_note_guidance' => true,
                ]);
            }
        }

        // Extract native WhatsApp Reply metadata (stanzaId & quoted text) from GOWA webhook payload variants
        $repliedIdCandidates = [
            $request->input('message.replied_id'),
            $request->input('message.replied_to_id'),
            $request->input('message.quoted_message_id'),
            $request->input('payload.replied_id'),
            $request->input('payload.replied_to_id'),
            $request->input('payload.quoted_message_id'),
            $request->input('message.extendedTextMessage.contextInfo.stanzaId'),
            $request->input('payload.message.extendedTextMessage.contextInfo.stanzaId'),
            $request->input('replied_id'),
        ];
        $repliedId = '';
        foreach ($repliedIdCandidates as $rc) {
            if (is_string($rc) && trim($rc) !== '') {
                $repliedId = trim($rc);
                break;
            }
        }

        $quotedTextCandidates = [
            $request->input('message.quoted_message'),
            $request->input('payload.quoted_message'),
            $request->input('payload.quoted_body'),
            $request->input('message.extendedTextMessage.contextInfo.quotedMessage.conversation'),
            $request->input('message.extendedTextMessage.contextInfo.quotedMessage.extendedTextMessage.text'),
            $request->input('payload.message.extendedTextMessage.contextInfo.quotedMessage.conversation'),
            $request->input('payload.message.extendedTextMessage.contextInfo.quotedMessage.extendedTextMessage.text'),
            $request->input('quoted_message'),
        ];
        $quotedText = '';
        foreach ($quotedTextCandidates as $qc) {
            if (is_string($qc) && trim($qc) !== '') {
                $quotedText = trim($qc);
                break;
            }
        }

        // 5. Return 200 OK to GOWA immediately (<15ms).
        //    Jika queue worker aktif (redis/database), dorong ke queue 'whatsapp' agar PHP-FPM tidak pernah terblokir.
        //    Fallback ke afterResponse() hanya saat local sync mode.
        $job = new ProcessIncomingWhatsappMessage(
            phone: $phone,
            replyTarget: $replyTarget,
            text: $text,
            hasMedia: (bool) $hasMedia,
            mediaPath: is_string($mediaPath) ? $mediaPath : null,
            msgId: (string) $msgId,
            repliedId: $repliedId,
            quotedText: $quotedText,
        );

        if (config('queue.default') !== 'sync') {
            dispatch($job->onQueue('whatsapp'));
        } else {
            dispatch(fn () => $job->handle())->afterResponse();
        }

        return response()->json([
            'success' => true,
            'queued' => true,
        ]);
    }

    /**
     * Detect WhatsApp group, newsletter, or status broadcast events across all webhook payload variants.
     * Guarantees the bot NEVER replies inside WhatsApp groups.
     */
    public static function sanitizeMessageForLog(string $message, ?string $stateBefore = null): string
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return '';
        }

        if (
            in_array($stateBefore, ['AI_MGR_CONFIRM_L3_PIN', 'TRUSTED_CONFIRM_PIN'], true)
            && ! in_array(strtolower($trimmed), ['batal', 'cancel', '0', 'tidak'], true)
        ) {
            return '[PIN_REDACTED]';
        }

        $redacted = preg_replace(
            '/^((?:ya|terbit|terbitkan|publish|kirim|setuju|paket\s+wa|terbit\s+(?:tiktok|ig|fb)(?:\s+saja)?)\s+)\d{4,10}(\b.*)?$/iu',
            '$1[PIN_REDACTED]$2',
            $trimmed
        );

        return is_string($redacted) ? $redacted : $trimmed;
    }

    protected function extractPhoneFromGowaContact(Request $request): string
    {
        $candidates = [
            $request->input('payload.contact'),
            $request->input('contact'),
            $request->input('message.contact'),
            $request->input('message.contactMessage'),
            $request->input('payload.message.contactMessage'),
            $request->input('payload.contacts.0'),
            $request->input('contacts.0'),
            $request->input('data.contact'),
        ];

        foreach ($candidates as $cand) {
            if (empty($cand)) {
                continue;
            }

            $raw = '';
            if (is_array($cand)) {
                foreach (['phone', 'waid', 'number', 'phone_number', 'jid'] as $key) {
                    if (! empty($cand[$key]) && is_string($cand[$key])) {
                        $raw = $cand[$key];
                        break;
                    }
                }

                if ($raw === '' && ! empty($cand['vcard']) && is_string($cand['vcard'])) {
                    $raw = $this->parsePhoneFromVcard($cand['vcard']);
                }
            } elseif (is_string($cand)) {
                $raw = stripos($cand, 'BEGIN:VCARD') !== false
                    ? $this->parsePhoneFromVcard($cand)
                    : $cand;
            }

            $normalized = $this->normalizeContactDigits($raw);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }

    private function parsePhoneFromVcard(string $vcard): string
    {
        if (preg_match('/waid=(\d{8,15})/i', $vcard, $m)) {
            return $m[1];
        }

        if (preg_match('/TEL[^:]*:([+\d\s\-()]{8,20})/i', $vcard, $m)) {
            return $m[1];
        }

        return '';
    }

    private function normalizeContactDigits(string $raw): string
    {
        $base = explode(':', explode('@', trim($raw))[0])[0];
        $digits = preg_replace('/[^0-9]/', '', $base) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        $len = strlen($digits);
        if ($len < 9 || $len > 15) {
            return '';
        }

        return $digits;
    }

    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        $len = strlen($digits);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($digits, 0, 4).str_repeat('*', max(2, $len - 8)).substr($digits, -4);
    }

    private function isGroupOrBroadcastEvent(Request $request): bool
    {
        $boolPaths = [
            'is_group',
            'isGroup',
            'payload.isGroup',
            'payload.is_group',
            'data.isGroup',
            'data.is_group',
            'message.isGroup',
            'message.is_group',
        ];

        foreach ($boolPaths as $path) {
            $val = $request->input($path);
            if ($val !== null && filter_var($val, FILTER_VALIDATE_BOOLEAN)) {
                return true;
            }
        }

        $jidPaths = [
            'from',
            'chat_id',
            'chatId',
            'sender_id',
            'group_id',
            'room_id',
            'chat.jid',
            'payload.from',
            'payload.chat_id',
            'payload.chatId',
            'payload.to',
            'data.from',
            'data.chat_id',
            'message.chat_id',
            'message.from',
            'message.payload.from',
            'key.remoteJid',
        ];

        foreach ($jidPaths as $path) {
            $val = $request->input($path);
            if (is_string($val) && $val !== '') {
                $lower = strtolower($val);
                if (
                    str_contains($lower, '@g.us')
                    || str_contains($lower, '@newsletter')
                    || str_contains($lower, 'status@broadcast')
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
