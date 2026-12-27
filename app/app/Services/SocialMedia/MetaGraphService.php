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
     * Post a first comment on a published Facebook Page post (Anti Link-Penalty).
     */
    public function postFacebookComment(string $pageId, string $token, string $postId, string $message): array
    {
        if (trim($postId) === '' || trim($message) === '') {
            return ['success' => false, 'message' => 'Post ID atau isi komentar kosong.'];
        }

        try {
            $pageToken = $this->resolvePageAccessToken($pageId, $token);
            $resp = $this->client(20)->post("https://graph.facebook.com/{$this->graphVersion}/{$postId}/comments", [
                'message' => $message,
                'access_token' => $pageToken,
            ]);

            if (! $resp->successful()) {
                $errMsg = $resp->json('error.message') ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "Komentar pertama FB gagal: {$errMsg}"];
            }

            return [
                'success' => true,
                'comment_id' => (string) ($resp->json('id') ?? ''),
            ];
        } catch (\Throwable $e) {
            Log::warning('[MetaGraph] FB first comment exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception komentar FB: '.$e->getMessage()];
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

    /**
     * Publish a multi-slide Instagram Carousel (2–10 public HTTPS image URLs).
     *
     * @param  array<int, string>  $imageUrls
     */
    public function publishInstagramCarousel(string $igId, string $token, array $imageUrls, string $caption): array
    {
        $urls = array_values(array_slice(array_filter($imageUrls), 0, 10));
        if (count($urls) < 2) {
            return ['success' => false, 'message' => 'IG Carousel memerlukan minimal 2 gambar.'];
        }

        try {
            $childIds = [];
            foreach ($urls as $url) {
                $childResp = $this->client(30)->post("https://graph.facebook.com/{$this->graphVersion}/{$igId}/media", [
                    'image_url' => $url,
                    'is_carousel_item' => 'true',
                    'access_token' => $token,
                ]);
                if (! $childResp->successful()) {
                    $errMsg = $childResp->json('error.message') ?? ('HTTP '.$childResp->status());

                    return ['success' => false, 'message' => "IG Carousel item gagal: {$errMsg}"];
                }
                $cid = (string) ($childResp->json('id') ?? '');
                if ($cid !== '') {
                    $childIds[] = $cid;
                }
            }

            if (count($childIds) < 2) {
                return ['success' => false, 'message' => 'IG Carousel gagal membuat child container.'];
            }

            $parentResp = $this->client(30)->post("https://graph.facebook.com/{$this->graphVersion}/{$igId}/media", [
                'media_type' => 'CAROUSEL',
                'children' => implode(',', $childIds),
                'caption' => $caption,
                'access_token' => $token,
            ]);
            if (! $parentResp->successful()) {
                $errMsg = $parentResp->json('error.message') ?? ('HTTP '.$parentResp->status());

                return ['success' => false, 'message' => "IG Carousel container gagal: {$errMsg}"];
            }

            $parentId = (string) ($parentResp->json('id') ?? '');
            if ($parentId === '') {
                return ['success' => false, 'message' => 'IG Carousel parent ID kosong.'];
            }

            $pubResp = $this->client(30)->post("https://graph.facebook.com/{$this->graphVersion}/{$igId}/media_publish", [
                'creation_id' => $parentId,
                'access_token' => $token,
            ]);
            if (! $pubResp->successful()) {
                $errMsg = $pubResp->json('error.message') ?? ('HTTP '.$pubResp->status());

                return ['success' => false, 'message' => "IG Carousel publish gagal: {$errMsg}"];
            }

            $mediaId = (string) ($pubResp->json('id') ?? '');

            return [
                'success' => true,
                'external_post_id' => $mediaId,
                'permalink_url' => $mediaId !== '' ? 'https://www.instagram.com/kecamatanbesukofficial/' : null,
            ];
        } catch (\Throwable $e) {
            Log::error('[MetaGraph] IG Carousel exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception IG Carousel: '.$e->getMessage()];
        }
    }

    /**
     * Publish a short video (MP4 <= 20MB) to a Facebook Page via public HTTPS file_url.
     */
    public function publishFacebookVideo(string $pageId, string $token, string $videoUrl, string $description): array
    {
        try {
            $pageToken = $this->resolvePageAccessToken($pageId, $token);
            $resp = $this->client(60)->post("https://graph.facebook.com/{$this->graphVersion}/{$pageId}/videos", [
                'file_url' => $videoUrl,
                'description' => $description,
                'published' => true,
                'access_token' => $pageToken,
            ]);

            if (! $resp->successful()) {
                $errMsg = $resp->json('error.message') ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "FB video publish gagal: {$errMsg}"];
            }

            $videoId = (string) ($resp->json('id') ?? '');

            return [
                'success' => true,
                'external_post_id' => $videoId,
                'permalink_url' => $videoId !== '' ? "https://www.facebook.com/{$pageId}/videos/{$videoId}" : null,
            ];
        } catch (\Throwable $e) {
            Log::error('[MetaGraph] FB video publish exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception FB Video: '.$e->getMessage()];
        }
    }

    /**
     * Publish a short vertical video as Instagram Reel (Container -> Poll FINISHED -> Publish).
     */
    public function publishInstagramReel(string $igId, string $token, string $videoUrl, string $caption): array
    {
        try {
            $createResp = $this->client(45)->post("https://graph.facebook.com/{$this->graphVersion}/{$igId}/media", [
                'media_type' => 'REELS',
                'video_url' => $videoUrl,
                'caption' => $caption,
                'share_to_feed' => true,
                'access_token' => $token,
            ]);

            if (! $createResp->successful()) {
                $errMsg = $createResp->json('error.message') ?? ('HTTP '.$createResp->status());

                return ['success' => false, 'message' => "IG Reel container gagal: {$errMsg}"];
            }

            $creationId = (string) ($createResp->json('id') ?? '');
            if ($creationId === '') {
                return ['success' => false, 'message' => 'IG Reel container ID kosong.'];
            }

            // Poll container processing status (max ~32s)
            $ready = false;
            for ($i = 0; $i < 8; $i++) {
                sleep(4);
                $statusResp = $this->client(15)->get("https://graph.facebook.com/{$this->graphVersion}/{$creationId}", [
                    'fields' => 'status_code',
                    'access_token' => $token,
                ]);
                $code = strtoupper((string) ($statusResp->json('status_code') ?? ''));
                if ($code === 'FINISHED') {
                    $ready = true;
                    break;
                }
                if (in_array($code, ['ERROR', 'EXPIRED'], true)) {
                    return ['success' => false, 'message' => "IG Reel processing gagal ({$code})."];
                }
            }

            if (! $ready) {
                return ['success' => false, 'message' => 'IG Reel container timeout menunggu status FINISHED.'];
            }

            $pubResp = $this->client(30)->post("https://graph.facebook.com/{$this->graphVersion}/{$igId}/media_publish", [
                'creation_id' => $creationId,
                'access_token' => $token,
            ]);

            if (! $pubResp->successful()) {
                $errMsg = $pubResp->json('error.message') ?? ('HTTP '.$pubResp->status());

                return ['success' => false, 'message' => "IG Reel publish gagal: {$errMsg}"];
            }

            $mediaId = (string) ($pubResp->json('id') ?? '');

            return [
                'success' => true,
                'external_post_id' => $mediaId,
                'permalink_url' => null,
            ];
        } catch (\Throwable $e) {
            Log::error('[MetaGraph] IG Reel publish exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception IG Reel: '.$e->getMessage()];
        }
    }
}
