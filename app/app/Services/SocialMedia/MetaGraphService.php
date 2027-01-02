<?php

namespace App\Services\SocialMedia;

use App\Models\SocialMediaAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaGraphService
{
    protected string $graphVersion;

    public function __construct(?string $graphVersion = null)
    {
        $configured = trim((string) ($graphVersion ?? config('services.meta.graph_version', 'v27.0')));
        $this->graphVersion = preg_match('/^v\d+\.\d+$/', $configured) === 1 ? $configured : 'v27.0';
    }

    public function getGraphVersion(): string
    {
        return $this->graphVersion;
    }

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
     * Ambil permalink asli postingan/reel Instagram dari Meta Graph API tanpa hardcode akun.
     */
    protected function fetchInstagramPermalink(string $mediaId, string $token): ?string
    {
        $mediaId = trim($mediaId);
        if ($mediaId === '') {
            return null;
        }

        try {
            $resp = $this->client(10)->get("https://graph.facebook.com/{$this->graphVersion}/{$mediaId}", [
                'fields' => 'permalink',
                'access_token' => $token,
            ]);

            if ($resp->successful()) {
                $permalink = trim((string) ($resp->json('permalink') ?? ''));
                if ($permalink !== '' && (str_starts_with($permalink, 'https://') || str_starts_with($permalink, 'http://'))) {
                    return $permalink;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[MetaGraph] fetchInstagramPermalink fallback', [
                'media_id' => $mediaId,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * Ambil permalink asli postingan/video Facebook dari Meta Graph API dengan fallback aman.
     */
    protected function fetchFacebookPermalink(string $objectId, string $pageToken, ?string $fallbackUrl = null): ?string
    {
        $objectId = trim($objectId);
        if ($objectId === '') {
            return $fallbackUrl;
        }

        try {
            $resp = $this->client(10)->get("https://graph.facebook.com/{$this->graphVersion}/{$objectId}", [
                'fields' => 'permalink_url',
                'access_token' => $pageToken,
            ]);

            if ($resp->successful()) {
                $raw = trim((string) ($resp->json('permalink_url') ?? ''));
                if ($raw !== '') {
                    if (str_starts_with($raw, 'https://') || str_starts_with($raw, 'http://')) {
                        return $raw;
                    }
                    if (str_starts_with($raw, '/')) {
                        return 'https://www.facebook.com'.$raw;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[MetaGraph] fetchFacebookPermalink fallback', [
                'object_id' => $objectId,
                'error' => $e->getMessage(),
            ]);
        }

        return $fallbackUrl;
    }

    /**
     * Publish a single photo post to a Facebook Page.
     * Note: $imageUrl MUST be a publicly reachable HTTPS URL.
     */
    public function publishFacebookPhoto(string $pageId, string $token, string $imageUrl, string $caption): array
    {
        $imageUrl = app(SocialMediaUrlNormalizer::class)->ensureCompatibleImagePublicUrl($imageUrl, false) ?? $imageUrl;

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
            $fallbackUrl = $postId !== '' ? "https://www.facebook.com/{$postId}" : null;

            return [
                'success' => true,
                'external_post_id' => $postId,
                'permalink_url' => $this->fetchFacebookPermalink($postId, $pageToken, $fallbackUrl),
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
            $endpoint = "https://graph.facebook.com/{$this->graphVersion}/{$postId}/comments";
            $payload = [
                'message' => $message,
                'access_token' => $pageToken,
            ];

            $resp = $this->client(20)->post($endpoint, $payload);

            // Retry ringan 1x bila video/post baru terbit belum siap menerima komentar di detik pertama
            if (! $resp->successful()) {
                usleep(1_500_000);
                $resp = $this->client(20)->post($endpoint, $payload);
            }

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
        $imageUrl = app(SocialMediaUrlNormalizer::class)->ensureCompatibleImagePublicUrl($imageUrl, true) ?? $imageUrl;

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
            $this->logConfigIssueIfPresent('publishInstagramPhoto', $mediaId, $pubResp->json());

            return [
                'success' => true,
                'external_post_id' => $mediaId,
                'permalink_url' => $this->fetchInstagramPermalink($mediaId, $token),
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
        $normalizer = app(SocialMediaUrlNormalizer::class);
        $urls = array_values(array_slice(array_filter(array_map(
            fn ($u) => $normalizer->ensureCompatibleImagePublicUrl((string) $u, true),
            $imageUrls
        )), 0, 10));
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
            $this->logConfigIssueIfPresent('publishInstagramCarousel', $mediaId, $pubResp->json());

            return [
                'success' => true,
                'external_post_id' => $mediaId,
                'permalink_url' => $this->fetchInstagramPermalink($mediaId, $token),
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
        $videoUrl = app(SocialMediaUrlNormalizer::class)->toPublicUrl($videoUrl) ?? $videoUrl;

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
            $fallbackUrl = $videoId !== '' ? "https://www.facebook.com/{$pageId}/videos/{$videoId}" : null;

            return [
                'success' => true,
                'external_post_id' => $videoId,
                'permalink_url' => $this->fetchFacebookPermalink($videoId, $pageToken, $fallbackUrl),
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
        $videoUrl = app(SocialMediaUrlNormalizer::class)->toPublicUrl($videoUrl) ?? $videoUrl;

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
            $this->logConfigIssueIfPresent('publishInstagramReel', $mediaId, $pubResp->json());

            return [
                'success' => true,
                'external_post_id' => $mediaId,
                'permalink_url' => $this->fetchInstagramPermalink($mediaId, $token),
            ];
        } catch (\Throwable $e) {
            Log::error('[MetaGraph] IG Reel publish exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception IG Reel: '.$e->getMessage()];
        }
    }

    /**
     * Delete a published Facebook Page post/video via Meta Graph API.
     */
    public function deleteFacebookPost(string $pageId, string $token, string $postId): array
    {
        $postId = trim($postId);
        if ($postId === '' || ! preg_match('/^[0-9A-Za-z_]+$/', $postId)) {
            return ['success' => false, 'message' => 'ID postingan Facebook tidak valid.'];
        }

        try {
            $pageToken = $this->resolvePageAccessToken($pageId, $token);
            $resp = $this->client(20)->delete("https://graph.facebook.com/{$this->graphVersion}/{$postId}", [
                'access_token' => $pageToken,
            ]);

            if ($resp->successful() && ($resp->json('success') === true || $resp->status() === 200)) {
                return ['success' => true, 'message' => 'Postingan Facebook berhasil dihapus otomatis.'];
            }

            $code = (int) ($resp->json('error.code') ?? 0);
            $errMsg = (string) ($resp->json('error.message') ?? ('HTTP '.$resp->status()));

            // Object already deleted / not found -> treat as already removed
            if ($code === 100 && str_contains(strtolower($errMsg), 'does not exist')) {
                return ['success' => true, 'message' => 'Postingan Facebook sudah tidak ada di halaman.'];
            }

            return [
                'success' => false,
                'permission_denied' => in_array($code, [10, 200, 190], true),
                'message' => "Gagal hapus FB: {$errMsg}",
            ];
        } catch (\Throwable $e) {
            Log::warning('[MetaGraph] deleteFacebookPost exception', ['post_id' => $postId, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception hapus FB: '.$e->getMessage()];
        }
    }

    /**
     * Delete a Facebook comment (e.g. auto first-comment link) via Meta Graph API.
     */
    public function deleteFacebookComment(string $pageId, string $token, string $commentId): array
    {
        $commentId = trim($commentId);
        if ($commentId === '' || ! preg_match('/^[0-9A-Za-z_]+$/', $commentId)) {
            return ['success' => false, 'message' => 'ID komentar Facebook tidak valid.'];
        }

        try {
            $pageToken = $this->resolvePageAccessToken($pageId, $token);
            $resp = $this->client(15)->delete("https://graph.facebook.com/{$this->graphVersion}/{$commentId}", [
                'access_token' => $pageToken,
            ]);

            return [
                'success' => $resp->successful(),
                'message' => $resp->successful() ? 'Komentar FB terhapus.' : (string) ($resp->json('error.message') ?? 'HTTP '.$resp->status()),
            ];
        } catch (\Throwable $e) {
            Log::warning('[MetaGraph] deleteFacebookComment exception', ['comment_id' => $commentId, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Attempt to delete published Instagram media via IG Media Deleting API (Facebook Login).
     * Requires `instagram_manage_contents`; gracefully signals manual fallback if token lacks scope.
     */
    public function deleteInstagramMedia(string $igId, string $token, string $igMediaId): array
    {
        $igMediaId = trim($igMediaId);
        if ($igMediaId === '' || ! preg_match('/^[0-9A-Za-z_]+$/', $igMediaId)) {
            return ['success' => false, 'message' => 'ID media Instagram tidak valid.'];
        }

        try {
            $resp = $this->client(20)->delete("https://graph.facebook.com/{$this->graphVersion}/{$igMediaId}", [
                'access_token' => $token,
            ]);

            if ($resp->successful() && ($resp->json('success') === true || $resp->status() === 200)) {
                return ['success' => true, 'message' => 'Postingan Instagram berhasil dihapus otomatis.'];
            }

            $code = (int) ($resp->json('error.code') ?? 0);
            $errMsg = (string) ($resp->json('error.message') ?? ('HTTP '.$resp->status()));

            if ($code === 100 && str_contains(strtolower($errMsg), 'does not exist')) {
                return ['success' => true, 'message' => 'Postingan Instagram sudah tidak ada.'];
            }

            $permDenied = in_array($code, [10, 200, 190], true)
                || str_contains(strtolower($errMsg), 'permission')
                || str_contains(strtolower($errMsg), 'unsupported delete');

            return [
                'success' => false,
                'permission_denied' => $permDenied,
                'message' => $permDenied
                    ? 'Token IG belum memiliki izin instagram_manage_contents. Hapus manual di aplikasi Instagram.'
                    : "Gagal hapus IG: {$errMsg}",
            ];
        } catch (\Throwable $e) {
            Log::warning('[MetaGraph] deleteInstagramMedia exception', ['ig_media_id' => $igMediaId, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Exception hapus IG: '.$e->getMessage()];
        }
    }

    /**
     * Log non-fatal Instagram `config_issue` warnings introduced in Graph API v22+.
     */
    protected function logConfigIssueIfPresent(string $operation, string $mediaId, mixed $body): void
    {
        if (is_array($body) && ! empty($body['config_issue'])) {
            Log::warning("[MetaGraph] {$operation} returned config_issue", [
                'graph_version' => $this->graphVersion,
                'media_id' => $mediaId,
                'config_issue' => $body['config_issue'],
            ]);
        }
    }
}
