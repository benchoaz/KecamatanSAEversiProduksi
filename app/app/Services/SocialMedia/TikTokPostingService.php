<?php

namespace App\Services\SocialMedia;

use App\Models\SocialMediaAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TikTokPostingService
{
    protected string $apiBase = 'https://open.tiktokapis.com/v2';

    /**
     * Send photo/video draft into the TikTok App Inbox (scope: video.upload).
     * Bypasses strict public Direct Post audit & lets admin pick trending TikTok sound.
     */
    public function uploadPhotoToInbox(SocialMediaAccount $account, array $publicImageUrls, string $title = ''): array
    {
        $token = trim((string) ($account->access_token ?? ''));
        if ($token === '') {
            return ['success' => false, 'message' => 'Token OAuth TikTok belum diisi. Gunakan mode Paket 1-Klik WA Admin.'];
        }

        if (empty($publicImageUrls)) {
            return ['success' => false, 'message' => 'URL poster vertikal publik tidak tersedia.'];
        }

        try {
            $resp = Http::timeout(25)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withToken($token)
                ->acceptJson()
                ->post("{$this->apiBase}/post/publish/content/init/", [
                    'post_info' => [
                        'title' => mb_substr($title, 0, 90),
                    ],
                    'source_info' => [
                        'source' => 'PULL_FROM_URL',
                        'photo_cover_index' => 0,
                        'photo_images' => array_values($publicImageUrls),
                    ],
                    'post_mode' => 'MEDIA_UPLOAD',
                    'media_type' => 'PHOTO',
                ]);

            if (! $resp->successful()) {
                $err = $resp->json('error.message') ?? ('HTTP '.$resp->status());

                return ['success' => false, 'message' => "TikTok Inbox Upload gagal: {$err}"];
            }

            return [
                'success' => true,
                'external_post_id' => (string) ($resp->json('data.publish_id') ?? ''),
                'message' => 'Draf berhasil dikirim ke Kotak Masuk TikTok Admin! Buka aplikasi TikTok, tempel caption dari WA, pilih musik tren, lalu tekan Post.',
            ];
        } catch (\Throwable $e) {
            Log::error('[TikTokPosting] uploadPhotoToInbox exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Error TikTok API: '.$e->getMessage()];
        }
    }

    /**
     * Direct Post (scope: video.publish) — strictly gated until TikTok Audit approves the app.
     */
    public function canDirectPost(SocialMediaAccount $account): bool
    {
        return $account->audit_status === 'approved' && ! empty($account->access_token);
    }
}
