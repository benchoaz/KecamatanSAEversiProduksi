<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModuleSetting;
use App\Models\WhatsappLog;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\IntentHandler;
use App\Services\WhatsApp\StateHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        // INTENSIVE DEBUG LOGGING
        \Log::info('RAW_WHATSAPP_REQUEST', [
            'all_data' => $request->all(),
            'headers' => $request->headers->all(),
            'method' => $request->method(),
        ]);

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
            $message = $payload['body'] ?? $payload['text'] ?? '';

            \Log::info('WAHA n8n format detected, transforming data', [
                'original_from' => $payload['from'] ?? null,
                'transformed_phone' => $phone,
                'message' => $message,
            ]);

            // Replace request data with transformed data
            $request->merge([
                'phone' => $phone,
                'message' => $message,
            ]);
        }
        // Check if this is a direct WAHA webhook format (data.from and data.body)
        elseif ($request->has('data.from') && $request->has('data.body')) {
            $wahaData = $request->input('data');
            $phone = $wahaData['participant'] ?? $wahaData['author'] ?? $wahaData['from'];

            // Handle WAHA format: 628123:1@c.us
            $phone = explode('@', $phone)[0];
            $phone = explode(':', $phone)[0];

            $phone = preg_replace('/[^0-9]/', '', $phone);
            if (str_starts_with($phone, '0')) {
                $phone = '62'.substr($phone, 1);
            }
            $message = $wahaData['body'] ?? $wahaData['text'] ?? '';

            \Log::info('WAHA webhook format detected, transforming data', [
                'original_from' => $wahaData['from'],
                'transformed_phone' => $phone,
                'message' => $message,
            ]);

            // Replace request data with transformed data
            $request->merge([
                'phone' => $phone,
                'message' => $message,
            ]);
        }

        // 1. FILTER BROADCAST / STATUS (CRITICAL)
        $originalPhone = $request->input('phone', '');
        if (str_contains($originalPhone, 'status@broadcast') || $originalPhone === 'status') {
            return response()->json([
                'success' => true,
                'message' => 'Ignoring status broadcast event',
            ]);
        }

        // Validate request
        $request->validate([
            'phone' => 'required|string',
            'message' => 'required|string',
        ]);

        $phone = $request->input('phone');
        // Normalize phone consistently before session lookup (avoids duplicate session rows for 08xx vs 628xx)
        $phone = explode('@', $phone)[0];
        $phone = explode(':', $phone)[0];
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }
        $message = trim($request->input('message'));

        $startTime = microtime(true);

        try {
            // Check maintenance mode
            if ($this->isMaintenanceMode()) {
                return $this->successResponse(
                    'Maaf, sistem sedang dalam pemeliharaan. Silakan coba beberapa saat lagi.'
                );
            }

            // Get or create session
            $session = WhatsappSession::getOrCreate($phone);

            // Clear stale sessions
            if ($session->isStale()) {
                $session->clear();
            }

            // Route to state handler or intent detector
            \Log::info('Bot Routing Path', [
                'phone' => $phone,
                'state' => $session->state,
                'is_active' => $session->isActive(),
                'message' => $message,
            ]);

            if ($session->isActive()) {
                $response = $this->stateHandler->handle($session, $message);
            } else {
                $response = $this->intentHandler->handle($phone, $message);
            }

            $duration = round((microtime(true) - $startTime) * 1000, 2);

            $replyPreview = 'NULL';
            if (isset($response['reply'])) {
                $replyText = is_array($response['reply']) ? json_encode($response['reply']) : $response['reply'];
                $replyPreview = is_string($replyText) ? substr($replyText, 0, 50).'...' : 'Not a string';
            }

            \Log::info('Bot Handler Response', [
                'intent' => $response['intent'] ?? 'N/A',
                'state_update' => $response['state_update'] ?? 'N/A',
                'duration_ms' => $duration.'ms',
                'reply_preview' => $replyPreview,
            ]);

            if (isset($response['state_update'])) {
                if ($response['state_update'] === null) {
                    $session->clear();
                } else {
                    $session->updateState($response['state_update']);
                }
            }

            if (empty($response['reply'])) {
                $response['reply'] = '🙏 Sistem sedang memproses. Silakan coba kembali beberapa saat lagi.';
            }

            $replyForLog = is_array($response['reply'] ?? '') ? json_encode($response['reply']) : (string) ($response['reply'] ?? '');

            WhatsappLog::logInteraction(
                $phone,
                $message,
                $response['intent'] ?? null,
                $replyForLog,
                $response['success'] ?? true
            );

            $response['chatId'] = $request->input('chatId');

            return response()->json($response);

        } catch (\Exception $e) {
            \Log::error('Bot Handler Error: '.$e->getMessage());

            WhatsappLog::logInteraction(
                $phone,
                $message,
                'error',
                $e->getMessage(),
                false
            );

            return $this->errorResponse(
                "🙏 *Mohon maaf*, sepertinya saya sedikit kebingungan memproses pesan tersebut.\n\n".
                'Silakan ketik *MENU* untuk kembali ke layanan utama kami. Terima kasih atas kesabarannya! 😊'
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
            'provider' => \App\Models\WahaN8nSetting::getSettings()?->active_provider ?? 'waha',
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
        // Optional HMAC-SHA256 verification when GOWA_WEBHOOK_SECRET is configured
        $secret = env('GOWA_WEBHOOK_SECRET');
        if (! empty($secret)) {
            $sigHeader = (string) $request->header('X-Hub-Signature-256', '');
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
            if (! hash_equals($expected, $sigHeader)) {
                return response()->json(['success' => false, 'message' => 'Invalid webhook signature'], 401);
            }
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

        $from = (string) ($request->input('from') ?? $request->input('sender_id') ?? $request->input('chat_id') ?? $request->input('payload.from') ?? '');
        $isFromMe = filter_var($request->input('from_me') ?? $request->input('is_from_me') ?? $request->input('payload.fromMe') ?? false, FILTER_VALIDATE_BOOLEAN);
        if (
            $isFromMe
            || empty($from)
            || str_contains($from, '@g.us')
            || str_contains($from, '@newsletter')
            || str_contains($from, 'status@broadcast')
        ) {
            return response()->json(['success' => true, 'ignored' => true]);
        }

        // 3. Extract text & detect media attachments from GOWA payload variants
        $mediaType = strtolower((string) ($request->input('media_type') ?? $request->input('message.type') ?? ''));
        $hasMedia = (bool) (
            $request->input('image')
            || $request->input('document')
            || $request->input('message.image')
            || $request->input('message.document')
            || $request->input('message.imageMessage')
            || $request->input('message.documentMessage')
            || $request->input('attachment')
            || filter_var($request->input('payload.hasMedia') ?? false, FILTER_VALIDATE_BOOLEAN)
            || in_array($mediaType, ['image', 'document', 'pdf'], true)
        );

        $text = $request->input('message.text')
            ?? $request->input('message.conversation')
            ?? $request->input('message.caption')
            ?? $request->input('message.image.caption')
            ?? $request->input('message.document.caption')
            ?? $request->input('payload.body')
            ?? $request->input('payload.caption')
            ?? (is_string($request->input('message')) ? $request->input('message') : '');
        $text = trim((string) $text);

        if ($text === '' && ! $hasMedia) {
            return response()->json(['success' => true, 'ignored' => true]);
        }

        $phone = explode(':', explode('@', $from)[0])[0];
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        // Guard against bot messaging its own number
        $botNumber = preg_replace('/[^0-9]/', '', (string) (\App\Models\WahaN8nSetting::getSettings()?->bot_number ?? ''));
        if ($botNumber !== '' && $phone === $botNumber) {
            return response()->json(['success' => true, 'ignored' => true, 'reason' => 'self_number']);
        }

        // 4. Strict Idempotency / Deduplication Lock (prevents duplicate replies on GOWA webhook retries)
        $msgId = (string) ($request->input('message.id') ?? $request->input('payload.id') ?? $request->input('id') ?? '');
        if ($msgId !== '') {
            if (! \Illuminate\Support\Facades\Cache::add("gowa_msgid_{$msgId}", 1, 3600)) {
                return response()->json(['success' => true, 'duplicate' => true]);
            }
        }
        $dedupeSignature = $text !== '' ? $text : '__MEDIA__'.$mediaType;
        $windowKey = 'gowa_win_'.$phone.'_'.md5($dedupeSignature);
        if (! \Illuminate\Support\Facades\Cache::add($windowKey, 1, 20)) {
            return response()->json(['success' => true, 'duplicate' => true]);
        }

        // 5. Return 200 OK to GOWA immediately (<15ms) so GOWA never times out or retries,
        //    then process AI & send WhatsApp reply right after flushing HTTP response.
        dispatch(function () use ($phone, $text, $hasMedia) {
            try {
                // If citizen sent a document/photo without text, do NOT stay silent — guide them firmly
                if ($hasMedia && $text === '') {
                    $profile = appProfile();
                    $baseUrl = rtrim($profile->public_url ?: config('app.url', 'https://kecamatanbesuk.my.id'), '/');
                    $reply = "Kami menerima lampiran file/foto Anda, namun berkas yang dikirim langsung di chat WhatsApp *belum otomatis tercatat* sebagai pengajuan resmi.\n\n".
                        "Untuk keamanan data dan verifikasi petugas, silakan unggah foto/scan dokumen asli (maks. 2 MB per file) melalui formulir layanan resmi:\n".
                        "{$baseUrl}/#layanan\n\n".
                        "Khusus cetak KTP-el Baru/Hilang (kirim via Pos):\n".
                        "https://godigital-disdukcapil.probolinggokab.go.id/daftar_ktp\n\n".
                        "Jika mengalami kendala unggah online, silakan datang membawa berkas asli ke Operator Desa atau Kantor Kecamatan Besuk. Ketik *SYARAT* diikuti jenis layanan (mis. *syarat KK*) untuk cek berkas wajib.";

                    \App\Services\WhatsApp\WhatsAppManager::send($phone, $reply);
                    WhatsappLog::logInteraction($phone, '[MEDIA_WITHOUT_CAPTION]', 'media_guidance', $reply, true);

                    return;
                }

                $ctrl = app(self::class);
                $internalReq = Request::create('/api/whatsapp/handle', 'POST', [
                    'phone' => $phone,
                    'message' => $text,
                ]);
                $brainResponse = $ctrl->handle($internalReq);
                $data = $brainResponse->getData(true);

                $finalReply = (string) ($data['reply'] ?? '');
                if ($hasMedia && $finalReply !== '') {
                    $profile = appProfile();
                    $baseUrl = rtrim($profile->public_url ?: config('app.url', 'https://kecamatanbesuk.my.id'), '/');
                    $finalReply .= "\n\nCatatan: Lampiran foto/dokumen di chat WA belum otomatis tersimpan sebagai berkas permohonan resmi. Pastikan dokumen asli diunggah melalui formulir di {$baseUrl}/#layanan agar dapat diverifikasi petugas.";
                }

                if ($finalReply !== '') {
                    \App\Services\WhatsApp\WhatsAppManager::send($phone, $finalReply);
                }
            } catch (\Throwable $e) {
                \Log::error('[GOWA Webhook Async Error] '.$e->getMessage());
            }
        })->afterResponse();

        return response()->json([
            'success' => true,
            'queued' => true,
        ]);
    }

    /**
     * Detect WhatsApp group, newsletter, or status broadcast events across all webhook payload variants.
     * Guarantees the bot NEVER replies inside WhatsApp groups.
     */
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
