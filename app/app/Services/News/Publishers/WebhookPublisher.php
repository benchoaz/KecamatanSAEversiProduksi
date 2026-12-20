<?php

namespace App\Services\News\Publishers;

use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\NewsDistributionTarget;
use App\Services\News\Publishers\Contracts\NewsPublisherInterface;
use Illuminate\Support\Facades\Http;

/**
 * Adapter publikasi untuk website eksternal custom via JSON REST API / Webhook (Bearer Token + HMAC).
 */
class WebhookPublisher implements NewsPublisherInterface
{
    public function testConnection(NewsDistributionTarget $target): array
    {
        try {
            $url = rtrim($target->base_url, '/').'/'.ltrim((string) ($target->store_path ?? ''), '/');
            $creds = is_array($target->credentials_encrypted) ? $target->credentials_encrypted : [];
            $token = trim((string) ($creds['token'] ?? ''));

            $client = Http::timeout(12);
            if ($token !== '') {
                $client = $client->withToken($token);
            }

            $resp = $client->post($url, [
                'event' => 'ping',
                'source' => config('app.url'),
                'timestamp' => now()->toIso8601String(),
            ]);

            if ($resp->successful()) {
                return [
                    'success' => true,
                    'message' => "Endpoint webhook merespons HTTP {$resp->status()} OK.",
                ];
            }

            return [
                'success' => false,
                'message' => "Endpoint webhook mengembalikan HTTP {$resp->status()}: ".mb_substr($resp->body(), 0, 200),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal menghubungi endpoint webhook: '.$e->getMessage(),
            ];
        }
    }

    public function publish(Berita $berita, NewsDistributionTarget $target, array $options = []): array
    {
        try {
            $url = rtrim($target->base_url, '/').'/'.ltrim((string) ($target->store_path ?? ''), '/');
            $creds = is_array($target->credentials_encrypted) ? $target->credentials_encrypted : [];
            $token = trim((string) ($creds['token'] ?? ''));
            $secret = trim((string) ($creds['hmac_secret'] ?? ''));

            $payload = [
                'event' => 'news.published',
                'external_id' => $berita->id,
                'judul' => $berita->judul,
                'slug' => $berita->slug,
                'ringkasan' => $berita->ringkasan,
                'konten_html' => $berita->konten,
                'kategori' => $berita->kategori,
                'thumbnail_url' => $berita->thumbnail_url,
                'five_w_one_h' => $berita->five_w_one_h,
                'social_captions' => $berita->social_captions,
                'published_at' => optional($berita->published_at)->toIso8601String() ?? now()->toIso8601String(),
            ];

            $jsonBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
            $headers = ['Content-Type' => 'application/json'];

            if ($secret !== '') {
                $headers['X-Signature-HMAC'] = hash_hmac('sha256', $jsonBody, $secret);
            }

            $client = Http::timeout(20)->withHeaders($headers);
            if ($token !== '') {
                $client = $client->withToken($token);
            }

            $resp = $client->withBody($jsonBody, 'application/json')->post($url);

            if (! $resp->successful()) {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'response_excerpt' => mb_substr($resp->body(), 0, 400),
                    'error_message' => "Webhook gagal dengan HTTP {$resp->status()}.",
                ];
            }

            return [
                'success' => true,
                'status' => NewsDistributionLog::STATUS_PUBLISHED,
                'remote_post_id' => (string) ($resp->json('id') ?? $resp->json('data.id') ?? ''),
                'remote_url' => (string) ($resp->json('url') ?? $resp->json('data.url') ?? $target->base_url),
                'response_excerpt' => mb_substr($resp->body(), 0, 300),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => 'Error Webhook: '.$e->getMessage(),
            ];
        }
    }
}
