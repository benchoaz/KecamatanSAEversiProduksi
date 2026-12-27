<?php

namespace App\Services;

use App\Jobs\SendWebhookJob;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WebhookDispatcherService
{
    public const CACHE_KEY_ACTIVE = 'webhook_endpoints:active';

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY_ACTIVE);
    }

    /**
     * Dispatch an async webhook event to all active subscribed endpoints (cached hot path).
     */
    public function dispatch(string $event, array $data): void
    {
        try {
            $endpoints = Cache::remember(self::CACHE_KEY_ACTIVE, 300, function () {
                return WebhookEndpoint::where('is_active', true)
                    ->get(['id', 'events'])
                    ->map(fn (WebhookEndpoint $ep) => [
                        'id' => $ep->id,
                        'events' => is_array($ep->events) ? $ep->events : [],
                    ])
                    ->all();
            });

            foreach ($endpoints as $endpoint) {
                if (in_array($event, $endpoint['events'], true)) {
                    SendWebhookJob::dispatch($endpoint['id'], $event, $data);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Webhook dispatch skipped due to error', [
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Send an immediate synchronous ping test for UI verification.
     */
    public function sendTest(WebhookEndpoint $endpoint): WebhookDelivery
    {
        $deliveryId = (string) Str::uuid();
        $event = 'webhook.ping';

        if (! WebhookEndpoint::isSafePublicUrl($endpoint->url)) {
            return WebhookDelivery::create([
                'id' => $deliveryId,
                'webhook_endpoint_id' => $endpoint->id,
                'event' => $event,
                'status_code' => null,
                'duration_ms' => 0,
                'response_excerpt' => 'Ditolak: URL tujuan tidak lolos validasi keamanan anti-SSRF.',
                'attempt' => 1,
                'created_at' => now(),
            ]);
        }

        $body = json_encode([
            'id' => $deliveryId,
            'event' => $event,
            'source' => 'BesukSAE',
            'timestamp' => now()->toIso8601String(),
            'data' => [
                'message' => 'Uji koneksi webhook dari Pusat Berbagi Data BesukSAE.',
                'endpoint_name' => $endpoint->name,
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $signature = 'sha256='.hash_hmac('sha256', (string) $body, (string) $endpoint->secret);
        $start = microtime(true);

        try {
            $response = Http::timeout(5)
                ->withoutRedirecting()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'BesukSAE-Webhook/1.0',
                    'X-BesukSAE-Event' => $event,
                    'X-BesukSAE-Delivery-ID' => $deliveryId,
                    'X-BesukSAE-Signature' => $signature,
                ])
                ->withBody((string) $body, 'application/json')
                ->post($endpoint->url);

            $durationMs = (int) round((microtime(true) - $start) * 1000);
            $statusCode = $response->status();
            $excerpt = Str::limit(trim($response->body()), 480);

            $endpoint->update([
                'last_triggered_at' => now(),
                'last_status_code' => $statusCode,
                'failure_count' => $response->successful() ? 0 : $endpoint->failure_count,
            ]);

            return WebhookDelivery::create([
                'id' => $deliveryId,
                'webhook_endpoint_id' => $endpoint->id,
                'event' => $event,
                'status_code' => $statusCode,
                'duration_ms' => $durationMs,
                'response_excerpt' => $excerpt ?: 'OK',
                'attempt' => 1,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $durationMs = (int) round((microtime(true) - $start) * 1000);

            $endpoint->update([
                'last_triggered_at' => now(),
                'last_status_code' => null,
            ]);

            return WebhookDelivery::create([
                'id' => $deliveryId,
                'webhook_endpoint_id' => $endpoint->id,
                'event' => $event,
                'status_code' => null,
                'duration_ms' => $durationMs,
                'response_excerpt' => Str::limit($e->getMessage(), 480),
                'attempt' => 1,
                'created_at' => now(),
            ]);
        }
    }
}
