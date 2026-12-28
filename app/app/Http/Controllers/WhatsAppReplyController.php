<?php

namespace App\Http\Controllers;

use App\Jobs\SendBulkWhatsappMessage;
use App\Services\WhatsApp\WaRateLimiter;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class WhatsAppReplyController extends Controller
{
    /**
     * Send reply to WhatsApp via n8n webhook
     *
     * @return JsonResponse
     */
    public function send(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string|regex:/^[0-9+]+$/',
            'message' => 'required|string|max:2000',
            'type' => 'required|in:status_update,faq_match,auto_reply,manual_reply,help,command,announcement,broadcast',
            'service_id' => 'nullable|integer|exists:public_services,id',
            'uuid' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $phoneNormalized = $this->normalizePhoneNumber($request->phone);

            // 1. PRIMARY: Active WhatsApp Provider (WAHA / Fonnte / UltraMsg / Generic HTTP)
            try {
                $provider = WhatsAppManager::driver();
                $result = $provider->sendMessage($phoneNormalized, $request->message);

                if ($result['success'] ?? false) {
                    if ($request->type === 'manual_reply') {
                        WaRateLimiter::pauseBot($phoneNormalized, 30);
                    }

                    Log::info('WhatsApp reply sent successfully via active provider', [
                        'provider' => $provider->getProviderType(),
                        'phone_masked' => strlen($phoneNormalized) > 6
                            ? substr($phoneNormalized, 0, 4).'****'.substr($phoneNormalized, -3)
                            : '****',
                        'type' => $request->type,
                        'service_id' => $request->service_id,
                        'uuid' => $request->uuid,
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => 'Reply sent successfully',
                        'data' => [
                            'phone' => $phoneNormalized,
                            'type' => $request->type,
                            'sent_at' => now()->toISOString(),
                        ],
                    ]);
                }

                Log::warning('WhatsApp provider failed, falling back to n8n', [
                    'error' => $result['message'] ?? 'Unknown error',
                ]);
            } catch (\Exception $e) {
                Log::warning('WhatsApp provider threw exception, falling back to n8n', [
                    'error' => $e->getMessage(),
                ]);
            }

            // 2. FALLBACK: n8n webhook
            $n8nWebhookUrl = config('services.n8n.reply_webhook_url');

            if (empty($n8nWebhookUrl)) {
                Log::error('N8N_REPLY_WEBHOOK_URL not configured and primary provider failed');

                return response()->json([
                    'success' => false,
                    'message' => 'WhatsApp service not configured or failed',
                ], 500);
            }

            // Prepare payload for n8n with enhanced compatibility
            $payload = [
                'phone' => $phoneNormalized,
                'chatId' => $phoneNormalized.'@c.us',
                'message' => $request->message,
                'msg' => $request->message,
                'replyText' => $request->message,
                'reply' => $request->message,
                'type' => $request->type,
                'timestamp' => now()->toISOString(),
            ];

            // Add optional fields
            if ($request->filled('service_id')) {
                $payload['service_id'] = $request->service_id;
            }
            if ($request->filled('uuid')) {
                $payload['uuid'] = $request->uuid;
            }

            // Send to n8n webhook
            $response = Http::timeout(10)->post($n8nWebhookUrl, $payload);

            $maskedPhone = strlen((string) $phoneNormalized) >= 7
                ? substr((string) $phoneNormalized, 0, 4).'xxxx'.substr((string) $phoneNormalized, -3)
                : '[redacted]';

            if (! $response->successful()) {
                Log::error('Failed to send WhatsApp reply via n8n (fallback)', [
                    'status' => $response->status(),
                    'phone_masked' => $maskedPhone,
                    'type' => $request->type,
                    'service_id' => $request->service_id,
                    'uuid' => $request->uuid,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Failed to send reply via primary provider AND n8n fallback',
                    'n8n_status' => $response->status(),
                ], 502);
            }

            // Log successful reply without raw message/PII payload
            Log::info('WhatsApp reply sent successfully via n8n fallback', [
                'phone_masked' => $maskedPhone,
                'type' => $request->type,
                'service_id' => $request->service_id,
                'uuid' => $request->uuid,
                'n8n_status' => $response->status(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Reply sent successfully',
                'data' => [
                    'phone' => $request->phone,
                    'type' => $request->type,
                    'sent_at' => now()->toISOString(),
                ],
            ]);

        } catch (ConnectionException $e) {
            Log::error('Connection error sending WhatsApp reply', [
                'error' => $e->getMessage(),
                'type' => $request->input('type'),
                'service_id' => $request->input('service_id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Connection error: Unable to reach n8n service',
            ], 503);

        } catch (\Exception $e) {
            Log::error('Unexpected error sending WhatsApp reply', [
                'error' => $e->getMessage(),
                'type' => $request->input('type'),
                'service_id' => $request->input('service_id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal server error',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Send bulk reply to multiple phone numbers
     *
     * @return JsonResponse
     */
    public function sendBulk(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phones' => 'required|array|min:1|max:100',
            'phones.*' => 'required|string|regex:/^[0-9+]+$/',
            'message' => 'required|string|max:2000',
            'type' => 'required|in:announcement,broadcast',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $cumulativeDelaySeconds = 0;
        $queuedCount = 0;

        foreach (array_values(array_unique($request->phones)) as $index => $phone) {
            // Cumulative random 4–8s jitter per message to protect GOWA number from anti-spam bans
            if ($index > 0) {
                $cumulativeDelaySeconds += random_int(4, 8);
            }

            SendBulkWhatsappMessage::dispatch(
                (string) $phone,
                (string) $request->message,
                (string) $request->type
            )->delay(now()->addSeconds($cumulativeDelaySeconds));

            $queuedCount++;
        }

        return response()->json([
            'success' => true,
            'queued' => true,
            'message' => "Bulk reply queued: {$queuedCount} messages scheduled with 4-8s anti-ban jitter (~{$cumulativeDelaySeconds}s total)",
            'summary' => [
                'total' => $queuedCount,
                'estimated_duration_seconds' => $cumulativeDelaySeconds,
            ],
        ], 202);
    }

    /**
     * Test WhatsApp connection
     *
     * @return JsonResponse
     */
    public function testConnection(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string|regex:/^[0-9+]+$/',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $response = $this->send(new Request([
                'phone' => $request->phone,
                'message' => '🧪 Test pesan dari Dashboard Kecamatan. Jika Anda menerima pesan ini, koneksi WhatsApp berhasil!',
                'type' => 'manual_reply',
            ]));

            return response()->json([
                'success' => $response->getStatusCode() === 200,
                'message' => $response->getStatusCode() === 200
                    ? 'Test message sent successfully'
                    : 'Failed to send test message',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Test failed: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Normalize phone number to international format
     *
     * @param  string  $phone
     * @return string
     */
    private function normalizePhoneNumber($phone)
    {
        // Remove all non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // If starts with 0, replace with 62 (Indonesia country code)
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        return $phone;
    }

    /**
     * Get WhatsApp service status
     *
     * @return JsonResponse
     */
    public function getStatus()
    {
        $n8nWebhookUrl = config('services.n8n.reply_webhook_url');

        return response()->json([
            'success' => true,
            'service' => 'whatsapp-reply',
            'configured' => ! empty($n8nWebhookUrl),
            'webhook_url' => ! empty($n8nWebhookUrl) ? '***configured***' : null,
            'timestamp' => now()->toISOString(),
        ]);
    }
}
