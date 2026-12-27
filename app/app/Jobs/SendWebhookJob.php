<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SendWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 10;

    /**
     * Exponential backoff intervals in seconds.
     */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public int $endpointId,
        public string $event,
        public array $data,
        public ?string $deliveryId = null
    ) {
        $this->deliveryId = $deliveryId ?: (string) Str::uuid();
    }

    public function handle(): void
    {
        $endpoint = WebhookEndpoint::find($this->endpointId);
        if (! $endpoint || ! $endpoint->is_active) {
            return;
        }

        // Re-validate SSRF right before sending
        if (! WebhookEndpoint::isSafePublicUrl($endpoint->url)) {
            $this->recordDelivery($endpoint, null, 0, 'Blocked: URL tujuan tidak memenuhi kebijakan keamanan anti-SSRF.', false);

            return;
        }

        $body = json_encode([
            'id' => $this->deliveryId,
            'event' => $this->event,
            'source' => 'BesukSAE',
            'timestamp' => now()->toIso8601String(),
            'data' => $this->data,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $signature = 'sha256='.hash_hmac('sha256', (string) $body, (string) $endpoint->secret);
        $start = microtime(true);

        try {
            $response = Http::timeout(5)
                ->withoutRedirecting()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'BesukSAE-Webhook/1.0',
                    'X-BesukSAE-Event' => $this->event,
                    'X-BesukSAE-Delivery-ID' => $this->deliveryId,
                    'X-BesukSAE-Signature' => $signature,
                ])
                ->withBody((string) $body, 'application/json')
                ->post($endpoint->url);

            $durationMs = (int) round((microtime(true) - $start) * 1000);
            $statusCode = $response->status();
            $excerpt = Str::limit(trim($response->body()), 480);
            $isSuccess = $response->successful();

            $this->recordDelivery($endpoint, $statusCode, $durationMs, $excerpt, $isSuccess);

            // Retry only on transient server/rate-limit errors (5xx or 429)
            if (! $isSuccess && ($statusCode >= 500 || $statusCode === 429)) {
                throw new \RuntimeException("Webhook failed with HTTP {$statusCode}");
            }
        } catch (\Throwable $e) {
            $durationMs = (int) round((microtime(true) - $start) * 1000);
            if (! str_starts_with($e->getMessage(), 'Webhook failed with HTTP')) {
                $this->recordDelivery($endpoint, null, $durationMs, Str::limit($e->getMessage(), 480), false);
            }

            throw $e;
        }
    }

    private function recordDelivery(
        WebhookEndpoint $endpoint,
        ?int $statusCode,
        int $durationMs,
        string $excerpt,
        bool $isSuccess
    ): void {
        WebhookDelivery::create([
            'id' => (string) Str::uuid(),
            'webhook_endpoint_id' => $endpoint->id,
            'event' => $this->event,
            'status_code' => $statusCode,
            'duration_ms' => $durationMs,
            'response_excerpt' => $excerpt ?: null,
            'attempt' => max(1, $this->attempts()),
            'created_at' => now(),
        ]);

        if ($isSuccess) {
            $endpoint->update([
                'last_triggered_at' => now(),
                'last_status_code' => $statusCode,
                'failure_count' => 0,
            ]);
        } else {
            $failures = $endpoint->failure_count + 1;
            $autoPaused = $failures >= WebhookEndpoint::MAX_CONSECUTIVE_FAILURES;
            $endpoint->update([
                'last_triggered_at' => now(),
                'last_status_code' => $statusCode,
                'failure_count' => $failures,
                'is_active' => $autoPaused ? false : $endpoint->is_active,
            ]);

            if ($autoPaused) {
                \App\Services\WebhookDispatcherService::clearCache();
            }
        }
    }
}
