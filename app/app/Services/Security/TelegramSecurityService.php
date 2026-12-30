<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Native Telegram Bot API client for Out-of-Band security alerts and Break-Glass replies.
 * Enforces IPv4 resolution, explicit timeouts, cooldown deduplication, and zero token logging.
 */
class TelegramSecurityService
{
    public function isConfigured(): bool
    {
        $token = trim((string) config('services.telegram_security.bot_token', ''));
        $chatIds = $this->getAlertChatIds();

        return $token !== '' && ! empty($chatIds);
    }

    /**
     * @return array<int, string>
     */
    public function getAlertChatIds(): array
    {
        $ids = config('services.telegram_security.chat_ids', []);

        return is_array($ids)
            ? array_values(array_filter(array_map('strval', $ids), fn (string $v) => trim($v) !== ''))
            : [];
    }

    /**
     * Send a 1-way security alert to all configured Telegram security chat IDs.
     */
    public function sendAlert(string $message, ?string $dedupeKey = null, int $cooldownSeconds = 600): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        if ($dedupeKey !== null && $dedupeKey !== '') {
            $cacheKey = 'tg_alert_cd:'.preg_replace('/[^a-zA-Z0-9_:-]/', '', $dedupeKey);
            if (! Cache::add($cacheKey, 1, max(30, $cooldownSeconds))) {
                return false;
            }
        }

        $anySent = false;
        foreach ($this->getAlertChatIds() as $chatId) {
            if ($this->sendToChat($chatId, $message)) {
                $anySent = true;
            }
        }

        return $anySent;
    }

    /**
     * Send a plain-text message to a specific Telegram chat ID.
     * Never logs bot token or full API URL.
     */
    public function sendToChat(string $chatId, string $message): bool
    {
        $token = trim((string) config('services.telegram_security.bot_token', ''));
        $targetChatId = trim($chatId);

        if ($token === '' || $targetChatId === '') {
            return false;
        }

        try {
            $response = Http::withOptions(['force_ip_resolve' => 'v4'])
                ->timeout(10)
                ->connectTimeout(5)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $targetChatId,
                    'text' => mb_substr($message, 0, 3900),
                    'disable_web_page_preview' => true,
                ]);

            if ($response->successful()) {
                return true;
            }

            Log::warning('[TelegramSecurity] Gagal mengirim pesan ke Telegram', [
                'chat_id' => $targetChatId,
                'status' => $response->status(),
            ]);

            return false;
        } catch (\Throwable) {
            // Never log raw exception message because HTTP client exceptions may include request URL with bot token.
            Log::warning('[TelegramSecurity] Koneksi Telegram timeout atau gagal', [
                'chat_id' => $targetChatId,
            ]);

            return false;
        }
    }
}
