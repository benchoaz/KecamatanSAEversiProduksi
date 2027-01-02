<?php

namespace App\Services\SocialMedia;

use App\Models\SocialMediaAccount;

/**
 * Layanan penghapusan postingan media sosial terpadu (Facebook, Instagram, TikTok)
 * yang dipakai bersama oleh Berita dan UMKM. Zero-hardcode URL akun.
 */
class SocialTakedownService
{
    public function __construct(
        protected MetaGraphService $metaGraph
    ) {}

    /**
     * @return array{status: string, message: string, manual_url: ?string}
     */
    public function deleteRemoteTarget(
        string $platform,
        ?string $remotePostId,
        ?string $firstCommentId,
        ?SocialMediaAccount $account,
        ?string $fallbackPermalink = null
    ): array {
        $platform = strtolower(trim($platform));
        $manualUrl = $this->safeUrl($fallbackPermalink) ?: $this->safeUrl($account?->profileUrl());

        if ($platform === 'facebook') {
            if ($account && ! empty($account->access_token) && ! empty($account->external_account_id) && ! empty($remotePostId)) {
                if (! empty($firstCommentId) && $firstCommentId !== 'ok') {
                    $this->metaGraph->deleteFacebookComment(
                        (string) $account->external_account_id,
                        (string) $account->access_token,
                        (string) $firstCommentId
                    );
                }

                $res = $this->metaGraph->deleteFacebookPost(
                    (string) $account->external_account_id,
                    (string) $account->access_token,
                    (string) $remotePostId
                );

                if ($res['success'] ?? false) {
                    return [
                        'status' => 'deleted_api',
                        'message' => 'Postingan Facebook (& komentar pertama bila ada) berhasil dihapus via API.',
                        'manual_url' => null,
                    ];
                }

                return [
                    'status' => 'manual_takedown_required',
                    'message' => mb_substr((string) ($res['message'] ?? 'Gagal hapus API Facebook.'), 0, 240),
                    'manual_url' => $manualUrl,
                ];
            }

            return [
                'status' => 'manual_takedown_required',
                'message' => 'Akun/token Facebook tidak tersedia. Hapus manual di Facebook Page.',
                'manual_url' => $manualUrl,
            ];
        }

        if ($platform === 'instagram') {
            if ($account && ! empty($account->access_token) && ! empty($account->external_account_id) && ! empty($remotePostId)) {
                $res = $this->metaGraph->deleteInstagramMedia(
                    (string) $account->external_account_id,
                    (string) $account->access_token,
                    (string) $remotePostId
                );

                if ($res['success'] ?? false) {
                    return [
                        'status' => 'deleted_api',
                        'message' => 'Postingan Instagram berhasil dihapus via API.',
                        'manual_url' => null,
                    ];
                }

                return [
                    'status' => 'manual_takedown_required',
                    'message' => mb_substr((string) ($res['message'] ?? 'Hapus manual di aplikasi Instagram.'), 0, 240),
                    'manual_url' => $manualUrl,
                ];
            }

            return [
                'status' => 'manual_takedown_required',
                'message' => 'Hapus manual di aplikasi Instagram diperlukan.',
                'manual_url' => $manualUrl,
            ];
        }

        if ($platform === 'tiktok') {
            return [
                'status' => 'manual_takedown_required',
                'message' => 'TikTok API tidak mendukung hapus otomatis. Hapus atau ubah ke Private di aplikasi TikTok.',
                'manual_url' => $manualUrl,
            ];
        }

        return [
            'status' => 'manual_takedown_required',
            'message' => "Hapus manual pada kanal {$platform} diperlukan.",
            'manual_url' => $manualUrl,
        ];
    }

    protected function safeUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url !== '' && (str_starts_with(strtolower($url), 'https://') || str_starts_with(strtolower($url), 'http://'))) {
            return $url;
        }

        return null;
    }
}
