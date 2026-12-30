<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiTrustedNumber;
use App\Services\Security\SecurityControlService;
use App\Services\Security\TelegramBreakGlassService;
use App\Services\Security\TelegramSecurityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramSecurityWebhookController extends Controller
{
    public function __construct(
        protected SecurityControlService $securityControls,
        protected TelegramSecurityService $telegram,
        protected TelegramBreakGlassService $breakGlass
    ) {}

    public function handle(Request $request): JsonResponse
    {
        // 1. Fail-closed X-Telegram-Bot-Api-Secret-Token verification
        $expectedSecret = trim((string) config('services.telegram_security.webhook_secret', ''));
        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($expectedSecret === '' || $providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            $this->securityControls->recordSecurityMetric('telegram_auth_401', (string) ($request->ip() ?? ''));

            return response()->json(['ok' => false, 'message' => 'Invalid secret token'], 401);
        }

        // 2. Accept private text messages only
        $message = $request->input('message');
        if (! is_array($message)) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        $chatType = strtolower((string) ($message['chat']['type'] ?? ''));
        $chatId = isset($message['chat']['id']) ? trim((string) $message['chat']['id']) : '';
        $text = isset($message['text']) ? trim((string) $message['text']) : '';

        if ($chatType !== 'private' || $chatId === '' || $text === '') {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        // 3. Strict chat_id allowlist + active AiTrustedNumber with `sistem_keamanan` scope
        $allowedChatIds = config('services.telegram_security.allowed_chat_ids', []);
        $allowedList = is_array($allowedChatIds) ? array_map('strval', $allowedChatIds) : [];

        if (empty($allowedList) || ! in_array($chatId, $allowedList, true)) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        $trusted = AiTrustedNumber::findActiveByTelegramChatId($chatId);
        if (! $trusted || ! $trusted->hasScope(AiTrustedNumber::SCOPE_SISTEM_KEAMANAN)) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        // 4. Delegate command handling to service and send reply
        $reply = $this->breakGlass->handleIncoming($trusted, $chatId, $text);
        $this->telegram->sendToChat($chatId, $reply);

        return response()->json(['ok' => true]);
    }
}
