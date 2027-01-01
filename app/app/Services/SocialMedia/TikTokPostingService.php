<?php

namespace App\Services\SocialMedia;

use App\Models\SocialMediaAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class TikTokPostingService
{
    protected string $apiBase = 'https://open.tiktokapis.com/v2';

    protected string $authBase = 'https://www.tiktok.com/v2/auth/authorize/';

    /**
     * Resolve TikTok Client Key & Secret from SocialMediaAccount meta (encrypted) or .env fallback.
     *
     * @return array{client_key: string, client_secret: string}
     */
    public function getClientCredentials(?SocialMediaAccount $account = null): array
    {
        $meta = is_array($account?->meta) ? $account->meta : [];
        $clientKey = trim((string) ($meta['client_key'] ?? config('services.tiktok.client_key', '')));

        $clientSecret = '';
        if (! empty($meta['client_secret_enc'])) {
            try {
                $clientSecret = trim((string) Crypt::decryptString((string) $meta['client_secret_enc']));
            } catch (\Throwable $e) {
                Log::warning('[TikTokPosting] Failed decrypting client_secret_enc');
            }
        }
        if ($clientSecret === '') {
            $clientSecret = trim((string) config('services.tiktok.client_secret', ''));
        }

        return [
            'client_key' => $clientKey,
            'client_secret' => $clientSecret,
        ];
    }

    /**
     * Build TikTok Login Kit OAuth v2 authorization URL.
     *
     * @param  array<int, string>  $scopes
     */
    public function buildAuthorizeUrl(
        string $clientKey,
        string $redirectUri,
        string $state,
        array $scopes = ['user.info.basic', 'video.upload']
    ): string {
        $query = http_build_query([
            'client_key' => $clientKey,
            'scope' => implode(',', $scopes),
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ]);

        return $this->authBase.'?'.$query;
    }

    /**
     * Exchange authorization code for access_token & refresh_token.
     *
     * @return array<string, mixed>
     */
    public function exchangeCodeForToken(string $clientKey, string $clientSecret, string $code, string $redirectUri): array
    {
        try {
            $resp = Http::timeout(20)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->asForm()
                ->post("{$this->apiBase}/oauth/token/", [
                    'client_key' => $clientKey,
                    'client_secret' => $clientSecret,
                    'code' => $code,
                    'grant_type' => 'authorization_code',
                    'redirect_uri' => $redirectUri,
                ]);

            $json = $resp->json() ?? [];
            if (! $resp->successful() || empty($json['access_token'])) {
                $err = $json['error_description'] ?? $json['error'] ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "Gagal menukar kode OAuth TikTok: {$err}"];
            }

            return [
                'success' => true,
                'access_token' => (string) $json['access_token'],
                'refresh_token' => (string) ($json['refresh_token'] ?? ''),
                'expires_in' => (int) ($json['expires_in'] ?? 86400),
                'open_id' => (string) ($json['open_id'] ?? ''),
                'scope' => (string) ($json['scope'] ?? ''),
            ];
        } catch (\Throwable $e) {
            Log::error('[TikTokPosting] exchangeCodeForToken exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error OAuth TikTok: '.$e->getMessage()];
        }
    }

    /**
     * Refresh an expiring or expired TikTok OAuth access_token using refresh_token.
     *
     * @return array{success: bool, message?: string}
     */
    public function refreshAccessToken(SocialMediaAccount $account): array
    {
        $refreshToken = trim((string) ($account->refresh_token ?? ''));
        $creds = $this->getClientCredentials($account);

        if ($refreshToken === '' || $creds['client_key'] === '' || $creds['client_secret'] === '') {
            return ['success' => false, 'message' => 'Refresh token atau Client Key/Secret TikTok belum lengkap.'];
        }

        try {
            $resp = Http::timeout(20)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->asForm()
                ->post("{$this->apiBase}/oauth/token/", [
                    'client_key' => $creds['client_key'],
                    'client_secret' => $creds['client_secret'],
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $refreshToken,
                ]);

            $json = $resp->json() ?? [];
            if (! $resp->successful() || empty($json['access_token'])) {
                $err = $json['error_description'] ?? $json['error'] ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "Gagal menyegarkan token TikTok: {$err}"];
            }

            $account->update([
                'access_token' => (string) $json['access_token'],
                'refresh_token' => ! empty($json['refresh_token']) ? (string) $json['refresh_token'] : $account->refresh_token,
                'token_expires_at' => now()->addSeconds(max(300, (int) ($json['expires_in'] ?? 86400))),
            ]);

            return ['success' => true];
        } catch (\Throwable $e) {
            Log::warning('[TikTokPosting] refreshAccessToken exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error refresh token TikTok: '.$e->getMessage()];
        }
    }

    /**
     * Detect whether the configured TikTok Client Key belongs to Sandbox (sb...) or Production.
     */
    public function detectClientEnvironment(?SocialMediaAccount $account = null): string
    {
        $creds = $this->getClientCredentials($account);
        $key = strtolower($creds['client_key']);
        if ($key === '') {
            return 'unconfigured';
        }

        return str_starts_with($key, 'sb') ? 'sandbox' : 'production';
    }

    /**
     * Proactively refresh an expired/expiring TikTok OAuth token when refresh_token is available.
     * Protected by a 5-minute failure cooldown so dashboard page loads stay fast if TikTok API is unreachable.
     */
    public function proactiveRefreshIfNeeded(?SocialMediaAccount $account): bool
    {
        if (! $account || ($account->audit_status ?? 'manual_pack') === 'manual_pack') {
            return false;
        }

        if (empty($account->refresh_token) || ! $account->token_expires_at) {
            return false;
        }

        if (! $account->token_expires_at->copy()->subMinutes(10)->isPast()) {
            return true;
        }

        $cooldownKey = 'tiktok_proactive_refresh_fail:'.($account->id ?: 'default');
        if (Cache::has($cooldownKey)) {
            return false;
        }

        $res = $this->refreshAccessToken($account);
        if ($res['success'] ?? false) {
            $account->refresh();

            return true;
        }

        Cache::put($cooldownKey, true, now()->addMinutes(5));

        return false;
    }

    /**
     * Ensure access_token is fresh before calling TikTok API.
     */
    protected function ensureFreshToken(SocialMediaAccount $account): string
    {
        if ($account->token_expires_at && $account->token_expires_at->copy()->subMinutes(5)->isPast() && ! empty($account->refresh_token)) {
            $this->refreshAccessToken($account);
            $account->refresh();
        }

        return trim((string) ($account->access_token ?? ''));
    }

    /**
     * Fetch authenticated TikTok creator profile (scope: user.info.basic) for connection verification.
     *
     * @return array<string, mixed>
     */
    public function fetchUserInfo(SocialMediaAccount $account): array
    {
        $token = $this->ensureFreshToken($account);
        if ($token === '') {
            return ['success' => false, 'message' => 'Token OAuth TikTok belum terhubung. Klik "Hubungkan TikTok (OAuth)" terlebih dahulu.'];
        }

        try {
            $resp = Http::timeout(15)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withToken($token)
                ->acceptJson()
                ->get("{$this->apiBase}/user/info/", [
                    'fields' => 'open_id,display_name,avatar_url',
                ]);

            $json = $resp->json() ?? [];
            $errCode = (string) ($json['error']['code'] ?? '');
            if (! $resp->successful() || ($errCode !== '' && $errCode !== 'ok')) {
                $err = $json['error']['message'] ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "Koneksi TikTok gagal: {$err}"];
            }

            $user = $json['data']['user'] ?? [];
            $displayName = trim((string) ($user['display_name'] ?? ''));

            return [
                'success' => true,
                'open_id' => (string) ($user['open_id'] ?? ''),
                'display_name' => $displayName,
                'avatar_url' => (string) ($user['avatar_url'] ?? ''),
                'message' => 'Terhubung ke TikTok'.($displayName !== '' ? ": {$displayName}" : '').' (OAuth aktif).',
            ];
        } catch (\Throwable $e) {
            Log::warning('[TikTokPosting] fetchUserInfo exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error cek koneksi TikTok: '.$e->getMessage()];
        }
    }

    /**
     * Send photo draft into the TikTok App Inbox (scope: video.upload).
     */
    public function uploadPhotoToInbox(SocialMediaAccount $account, array $publicImageUrls, string $title = '', string $description = ''): array
    {
        $token = $this->ensureFreshToken($account);
        if ($token === '') {
            return ['success' => false, 'message' => 'Token OAuth TikTok belum diisi. Gunakan mode Paket 1-Klik WA Admin atau hubungkan via OAuth.'];
        }

        if (empty($publicImageUrls)) {
            return ['success' => false, 'message' => 'URL poster vertikal publik tidak tersedia.'];
        }

        $normalizer = app(SocialMediaUrlNormalizer::class);
        $normalizedUrls = array_values(array_filter(array_map(
            fn ($u) => $normalizer->ensureCompatibleImagePublicUrl((string) $u, true),
            $publicImageUrls
        )));

        if (empty($normalizedUrls)) {
            return ['success' => false, 'message' => 'URL gambar publik HTTPS untuk TikTok tidak valid.'];
        }

        try {
            $postInfo = [
                'title' => mb_substr(trim($title), 0, 90),
            ];
            $cleanDesc = trim($description);
            if ($cleanDesc !== '') {
                $postInfo['description'] = mb_substr($cleanDesc, 0, 4000);
            }

            $resp = Http::timeout(25)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withToken($token)
                ->acceptJson()
                ->post("{$this->apiBase}/post/publish/content/init/", [
                    'post_info' => $postInfo,
                    'source_info' => [
                        'source' => 'PULL_FROM_URL',
                        'photo_cover_index' => 0,
                        'photo_images' => $normalizedUrls,
                    ],
                    'post_mode' => 'MEDIA_UPLOAD',
                    'media_type' => 'PHOTO',
                ]);

            $json = $resp->json() ?? [];
            $errCode = (string) ($json['error']['code'] ?? '');
            if (! $resp->successful() || ($errCode !== '' && $errCode !== 'ok')) {
                $err = $json['error']['message'] ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "TikTok Inbox Upload gagal: {$err}"];
            }

            $publishId = (string) ($json['data']['publish_id'] ?? '');
            if ($publishId === '') {
                return ['success' => false, 'message' => 'TikTok tidak mengembalikan publish_id untuk unggahan foto.'];
            }

            return [
                'success' => true,
                'external_post_id' => $publishId,
                'message' => 'Draf foto berhasil dikirim ke Kotak Masuk TikTok! Buka aplikasi TikTok, pilih musik tren, lalu tekan Post.',
            ];
        } catch (\Throwable $e) {
            Log::error('[TikTokPosting] uploadPhotoToInbox exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error TikTok API: '.$e->getMessage()];
        }
    }

    /**
     * Send 9:16 vertical video draft into the TikTok App Inbox (scope: video.upload).
     * Prefers direct FILE_UPLOAD when the video exists on local public storage (no URL ownership verification needed),
     * and falls back to PULL_FROM_URL for external HTTPS video URLs.
     */
    public function uploadVideoToInbox(SocialMediaAccount $account, string $publicVideoUrl, string $title = ''): array
    {
        $token = $this->ensureFreshToken($account);
        if ($token === '') {
            return ['success' => false, 'message' => 'Token OAuth TikTok belum terhubung.'];
        }

        $publicVideoUrl = app(SocialMediaUrlNormalizer::class)->toPublicUrl($publicVideoUrl) ?? $publicVideoUrl;

        // 1. Prefer direct FILE_UPLOAD if the video resides in our local public storage disk
        $localPath = $this->resolveLocalPublicVideoPath($publicVideoUrl);
        if ($localPath !== null && is_file($localPath) && is_readable($localPath)) {
            $fileSize = (int) filesize($localPath);
            if ($fileSize > 0 && $fileSize <= 64 * 1024 * 1024) {
                return $this->uploadVideoViaFileUpload($token, $localPath, $fileSize);
            }
        }

        // 2. Fallback: PULL_FROM_URL (requires domain/URL prefix verification in TikTok Developer Portal)
        if (trim($publicVideoUrl) === '' || ! str_starts_with(strtolower($publicVideoUrl), 'https://')) {
            return ['success' => false, 'message' => 'URL video publik HTTPS yang terverifikasi wajib disediakan untuk TikTok PULL_FROM_URL.'];
        }

        try {
            $resp = Http::timeout(30)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withToken($token)
                ->acceptJson()
                ->post("{$this->apiBase}/post/publish/inbox/video/init/", [
                    'source_info' => [
                        'source' => 'PULL_FROM_URL',
                        'video_url' => $publicVideoUrl,
                    ],
                ]);

            $json = $resp->json() ?? [];
            $errCode = (string) ($json['error']['code'] ?? '');
            if (! $resp->successful() || ($errCode !== '' && $errCode !== 'ok')) {
                $err = $json['error']['message'] ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "TikTok Video Inbox gagal: {$err}"];
            }

            $publishId = (string) ($json['data']['publish_id'] ?? '');
            if ($publishId === '') {
                return ['success' => false, 'message' => 'TikTok tidak mengembalikan publish_id untuk unggahan video.'];
            }

            return [
                'success' => true,
                'external_post_id' => $publishId,
                'message' => 'Draf video berhasil dikirim ke Kotak Masuk TikTok! Buka aplikasi TikTok untuk meninjau dan mempublikasikan.',
            ];
        } catch (\Throwable $e) {
            Log::error('[TikTokPosting] uploadVideoToInbox exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error TikTok Video API: '.$e->getMessage()];
        }
    }

    /**
     * Upload a local MP4 directly to TikTok Inbox via FILE_UPLOAD (single chunk, <= 64 MB).
     */
    protected function uploadVideoViaFileUpload(string $token, string $localPath, int $fileSize): array
    {
        try {
            $initResp = Http::timeout(30)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withToken($token)
                ->acceptJson()
                ->post("{$this->apiBase}/post/publish/inbox/video/init/", [
                    'source_info' => [
                        'source' => 'FILE_UPLOAD',
                        'video_size' => $fileSize,
                        'chunk_size' => $fileSize,
                        'total_chunk_count' => 1,
                    ],
                ]);

            $initJson = $initResp->json() ?? [];
            $errCode = (string) ($initJson['error']['code'] ?? '');
            if (! $initResp->successful() || ($errCode !== '' && $errCode !== 'ok')) {
                $err = $initJson['error']['message'] ?? ('HTTP '.$initResp->status());

                return ['success' => false, 'message' => "TikTok Video Init (FILE_UPLOAD) gagal: {$err}"];
            }

            $uploadUrl = (string) ($initJson['data']['upload_url'] ?? '');
            $publishId = (string) ($initJson['data']['publish_id'] ?? '');
            if ($uploadUrl === '') {
                return ['success' => false, 'message' => 'TikTok tidak mengembalikan upload_url untuk FILE_UPLOAD.'];
            }

            $binary = file_get_contents($localPath);
            if ($binary === false) {
                return ['success' => false, 'message' => 'Gagal membaca file video lokal untuk diunggah ke TikTok.'];
            }

            $lastByte = $fileSize - 1;
            $putResp = Http::timeout(120)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withHeaders([
                    'Content-Type' => 'video/mp4',
                    'Content-Range' => "bytes 0-{$lastByte}/{$fileSize}",
                ])
                ->withBody($binary, 'video/mp4')
                ->put($uploadUrl);

            if (! $putResp->successful()) {
                return ['success' => false, 'message' => 'TikTok Video Upload (PUT) gagal: HTTP '.$putResp->status()];
            }

            return [
                'success' => true,
                'external_post_id' => $publishId,
                'message' => 'Draf video berhasil diunggah langsung (FILE_UPLOAD) ke Kotak Masuk TikTok! Buka aplikasi TikTok untuk meninjau dan mempublikasikan.',
            ];
        } catch (\Throwable $e) {
            Log::error('[TikTokPosting] uploadVideoViaFileUpload exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error TikTok FILE_UPLOAD: '.$e->getMessage()];
        }
    }

    /**
     * Resolve a local public storage path from either a relative path or a /storage/... URL.
     */
    protected function resolveLocalPublicVideoPath(string $urlOrPath): ?string
    {
        $trimmed = trim($urlOrPath);
        if ($trimmed === '') {
            return null;
        }

        if (! str_starts_with(strtolower($trimmed), 'http://') && ! str_starts_with(strtolower($trimmed), 'https://')) {
            return Storage::disk('public')->exists($trimmed) ? Storage::disk('public')->path($trimmed) : null;
        }

        $path = (string) parse_url($trimmed, PHP_URL_PATH);
        if (str_starts_with($path, '/storage/')) {
            $rel = ltrim(substr($path, strlen('/storage/')), '/');
            if ($rel !== '' && ! str_contains($rel, '..') && Storage::disk('public')->exists($rel)) {
                return Storage::disk('public')->path($rel);
            }
        }

        return null;
    }

    /**
     * Direct Post (scope: video.publish) — strictly gated until TikTok Audit approves the app.
     */
    public function canDirectPost(SocialMediaAccount $account): bool
    {
        return $account->audit_status === 'approved' && ! empty($account->access_token);
    }
}
