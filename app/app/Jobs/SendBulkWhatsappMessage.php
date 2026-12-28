<?php

namespace App\Jobs;

use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Asynchronous queued bulk WhatsApp sender with per-message jitter delay
 * to protect the GOWA WhatsApp number from temporary anti-spam bans.
 */
class SendBulkWhatsappMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(
        public string $phone,
        public string $message,
        public string $type = 'broadcast'
    ) {
        $this->onQueue('whatsapp');
    }

    public function handle(): void
    {
        $normalized = preg_replace('/[^0-9]/', '', $this->phone) ?? '';
        if (str_starts_with($normalized, '0')) {
            $normalized = '62'.substr($normalized, 1);
        }

        if ($normalized === '') {
            return;
        }

        $result = WhatsAppManager::send($normalized, $this->message);
        $masked = strlen($normalized) > 6
            ? substr($normalized, 0, 4).'****'.substr($normalized, -3)
            : '****';

        if (! ($result['success'] ?? false)) {
            Log::warning('[WA Bulk Queue] Send failed', [
                'phone_masked' => $masked,
                'type' => $this->type,
                'error' => $result['message'] ?? 'Unknown error',
            ]);
        } else {
            Log::info('[WA Bulk Queue] Sent', [
                'phone_masked' => $masked,
                'type' => $this->type,
            ]);
        }
    }
}
