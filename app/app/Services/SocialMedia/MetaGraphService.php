<?php

namespace App\Services\SocialMedia;

use App\Models\SocialMediaAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaGraphService
{
    protected string $graphVersion = 'v21.0';

    protected function client(int $timeout = 20)
    {
        return Http::timeout($timeout)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->acceptJson();
    }

    /**
     * Test Facebook Page and/or Instagram Professional account using System User Token.
     */
    public function testConnection(SocialMediaAccount $account): array
    {
        $token = trim((string) ($account->access_token ?? ''));
        $extId = trim((string) ($account->external_account_id ?? ''));

        if ($token === '') {
            return ['success' => false, 'message' => 'System User Access Token belum diisi.'];
        }
        if ($extId === '') {
            return ['success' => false, 'message' => 'ID Akun / Page ID belum diisi.'];
        }

        try {
            $fields = $account->platform === 'instagram'
                ? 'id,username,name,followers_count'
                : 'id,name,link,fan_count,instagram_business_account{id,username}';

            $resp = $this->client(15)->get("https://graph.facebook.com/{$this->graphVersion}/{$extId}", [
                'fields' => $fields,
                'access_token' => $token,
            ]);

            if (! $resp->successful()) {
                $errMsg = $resp->json('error.message') ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "Gagal terhubung ke Meta Graph API: {$errMsg}"];
            }

            $data = $resp->json() ?? [];
            $label = $account->platform === 'instagram'
                ? '@'.($data['username'] ?? $data['name'] ?? $extId)
                : ($data['name'] ?? $extId);
            $igBusinessId = $data['instagram_business_account']['id'] ?? null;
            $message = "Terhubung ke {$account->platform}: {$label}";
            if ($account->platform === 'facebook' && ! empty($igBusinessId)) {
                $message .= " (IG Business ID terdeteksi: {$igBusinessId})";
            }

            return [
                'success' => true,
                'message' => $message,
                'ig_business_id' => $igBusinessId,
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            Log::warning('[MetaGraph] testConnection error', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error koneksi Meta: '.$e->getMessage()];
        }
    }

    /**
     * Resolve a Page Access Token from a System User Token for publishing to a Facebook Page.
     */
    protected function resolvePageAccessToken(string $pageId, string $token): string
    {
        try {
            $resp = $this->client(15)->get("https://graph.facebook.com/{$this->graphVersion}/{$pageId}", [
                'fields' => 'access_token',
                'access_token' => $token,
            ]);

            if ($resp->successful()) {
                $pageToken = trim((string) ($resp->json('access_token') ?? ''));
                if ($pageToken !== '') {
                    return $pageToken;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[MetaGraph] resolvePageAccessToken fallback', ['error' => $e->getMessage()]);
        }

        return $token;
    }

    /**
     * Publish a single photo post to a Facebook Page.
     * Note: $imageUrl MUST be a publicly reachable HTTPS URL.
     */
    public function publishFacebookPhoto(string $pageId, string $token, string $imageUrl, string $caption): array
    {
        try {
            $pageToken = $this->resolvePageAccessToken($pageId, $token);
            $resp = $this->client(30)->post("https://graph.facebook.com/{$this->graphVersion}/{$pageId}/photos", [
                'url' => $imageUrl,
                'caption' => $caption,
                'published' => true,
                'access_token' => $pageToken,
            ]);

            if (! $resp->successful()) {
                $errMsg = $resp->json('error.message') ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "FB publish gagal: {$errMsg}"];
            }

            $postId = (string) ($resp->json('post_id') ?? $resp->json('id') ?? '');

            return [
                'success' => true,
                'external_post_id' => $postId,
                'permalink_url' => $postId !== '' ? "https://www.facebook.com/{$postId}" : null,
            ];
        } catch (\Throwable $e) {
            Log::error('[MetaGraph] FB publish exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception FB: '.$e->getMessage()];
        }
    }

    /**
     * Publish a single image post to an Instagram Professional account (2-step Container API).
     * Note: $imageUrl MUST be a publicly reachable HTTPS URL.
     */
    public function publishInstagramPhoto(string $igId, string $token, string $imageUrl, string $caption, bool $isAiGenerated = false): array
    {
        try {
            $payload = [
                'image_url' => $imageUrl,
                'caption' => $caption,
                'access_token' => $token,
            ];
            if ($isAiGenerated) {
                $payload['is_ai_generated'] = 'true';
            }

            // Step 1: Create media container
            $createResp = $this->client(30)->post("https://graph.facebook.com/{$this->graphVersion}/{$igId}/media", $payload);
            if (! $createResp->successful()) {
                $errMsg = $createResp->json('error.message') ?? ('HTTP '.$createResp->status());

                return ['success' => false, 'message' => "IG container gagal: {$errMsg}"];
            }

            $creationId = (string) ($createResp->json('id') ?? '');
            if ($creationId === '') {
                return ['success' => false, 'message' => 'IG container ID kosong.'];
            }

            // Step 2: Publish container
            $pubResp = $this->client(30)->post("https://graph.facebook.com/{$this->graphVersion}/{$igId}/media_publish", [
                'creation_id' => $creationId,
                'access_token' => $token,
            ]);

            if (! $pubResp->successful()) {
                $errMsg = $pubResp->json('error.message') ?? ('HTTP '.$pubResp->status());

                return ['success' => false, 'message' => "IG publish gagal: {$errMsg}"];
            }

            $mediaId = (string) ($pubResp->json('id') ?? '');

            return [
                'success' => true,
                'external_post_id' => $mediaId,
                'permalink_url' => $mediaId !== '' ? 'https://www.instagram.com/kecamatanbesukofficial/' : null,
            ];
        } catch (\Throwable $e) {
            Log::error('[MetaGraph] IG publish exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception IG: '.$e->getMessage()];
        }
    }
}
