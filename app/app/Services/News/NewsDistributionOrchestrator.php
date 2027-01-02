<?php

namespace App\Services\News;

use App\Jobs\PublishNewsToTargetJob;
use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\NewsDistributionTarget;
use App\Models\SocialMediaAccount;
use App\Services\News\Publishers\Contracts\NewsPublisherInterface;
use App\Services\News\Publishers\LaravelCmsSessionPublisher;
use App\Services\News\Publishers\WebhookPublisher;
use App\Services\News\Publishers\WordPressRestPublisher;
use App\Services\SocialMedia\MetaGraphService;
use App\Services\SocialMedia\SocialMediaUrlNormalizer;
use App\Services\SocialMedia\TikTokPostingService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class NewsDistributionOrchestrator
{
    public function resolvePublisher(NewsDistributionTarget $target): ?NewsPublisherInterface
    {
        return match ($target->adapter_type) {
            NewsDistributionTarget::ADAPTER_LARAVEL_CMS_SESSION => app(LaravelCmsSessionPublisher::class),
            NewsDistributionTarget::ADAPTER_WORDPRESS_REST => app(WordPressRestPublisher::class),
            NewsDistributionTarget::ADAPTER_CUSTOM_WEBHOOK => app(WebhookPublisher::class),
            default => null,
        };
    }

    /**
     * Daftarkan log distribusi & dispatch job asinkron untuk seluruh target website & medsos yang dipilih.
     *
     * @param  array<int>  $websiteTargetIds
     * @param  array<int>  $socialAccountIds
     * @param  array<string, mixed>  $options
     * @return array<int, NewsDistributionLog>
     */
    public function dispatchForBerita(
        Berita $berita,
        array $websiteTargetIds = [],
        array $socialAccountIds = [],
        array $options = []
    ): array {
        $logs = [];

        if (! empty($websiteTargetIds)) {
            $targets = NewsDistributionTarget::whereIn('id', $websiteTargetIds)
                ->where('is_active', true)
                ->get();

            foreach ($targets as $target) {
                $idempotencyKey = "berita:{$berita->id}:website:{$target->id}";
                $existing = NewsDistributionLog::where('idempotency_key', $idempotencyKey)->first();

                if ($existing && $existing->status === NewsDistributionLog::STATUS_PUBLISHED) {
                    $logs[] = $existing;

                    continue;
                }

                $initialStatus = $target->adapter_type === NewsDistributionTarget::ADAPTER_MANUAL_HANDOFF
                    ? NewsDistributionLog::STATUS_MANUAL_REQUIRED
                    : NewsDistributionLog::STATUS_QUEUED;

                $log = NewsDistributionLog::updateOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'berita_id' => $berita->id,
                        'channel_type' => NewsDistributionLog::CHANNEL_WEBSITE,
                        'target_id' => $target->id,
                        'target_name_snapshot' => $target->name,
                        'status' => $initialStatus,
                        'payload_snapshot' => [
                            'category_id' => $options['target_categories'][$target->id] ?? null,
                            'cms_action' => $options['cms_action'] ?? null,
                        ],
                        'error_message' => null,
                    ]
                );

                if ($initialStatus === NewsDistributionLog::STATUS_QUEUED) {
                    PublishNewsToTargetJob::dispatch($log->id);
                }

                $logs[] = $log;
            }
        }

        if (! empty($socialAccountIds)) {
            $accounts = SocialMediaAccount::whereIn('id', $socialAccountIds)
                ->where('is_active', true)
                ->get();

            foreach ($accounts as $account) {
                $idempotencyKey = "berita:{$berita->id}:social:{$account->id}";
                $existing = NewsDistributionLog::where('idempotency_key', $idempotencyKey)->first();

                if ($existing && $existing->status === NewsDistributionLog::STATUS_PUBLISHED) {
                    $logs[] = $existing;

                    continue;
                }

                $log = NewsDistributionLog::updateOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'berita_id' => $berita->id,
                        'channel_type' => NewsDistributionLog::CHANNEL_SOCIAL,
                        'target_id' => $account->id,
                        'target_name_snapshot' => strtoupper((string) $account->platform).' - '.$account->account_name,
                        'status' => NewsDistributionLog::STATUS_QUEUED,
                        'error_message' => null,
                    ]
                );

                PublishNewsToTargetJob::dispatch($log->id);
                $logs[] = $log;
            }
        }

        return $logs;
    }

    /**
     * Eksekusi 1 log distribusi (dipanggil oleh Queue Job maupun Retry sinkron).
     */
    public function executeLog(NewsDistributionLog $log): NewsDistributionLog
    {
        if ($log->status === NewsDistributionLog::STATUS_PUBLISHED) {
            return $log;
        }

        $berita = $log->berita;
        if (! $berita) {
            $log->update([
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => 'Data berita tidak ditemukan.',
            ]);

            return $log;
        }

        $log->update([
            'status' => NewsDistributionLog::STATUS_PUBLISHING,
            'attempts' => $log->attempts + 1,
        ]);

        if ($log->channel_type === NewsDistributionLog::CHANNEL_WEBSITE) {
            $result = $this->executeWebsiteLog($berita, $log);
        } else {
            $result = $this->executeSocialLog($berita, $log);
        }

        $isSuccess = (bool) ($result['success'] ?? false);

        $log->update([
            'status' => $result['status'] ?? ($isSuccess ? NewsDistributionLog::STATUS_PUBLISHED : NewsDistributionLog::STATUS_FAILED),
            'remote_post_id' => $result['remote_post_id'] ?? $log->remote_post_id,
            'remote_url' => $result['remote_url'] ?? $log->remote_url,
            'response_excerpt' => $result['response_excerpt'] ?? null,
            'error_message' => $isSuccess ? null : ($result['error_message'] ?? 'Publikasi gagal tanpa detail error.'),
            'published_at' => $isSuccess ? now() : null,
        ]);

        // Jika seluruh target medsos berita ini sudah selesai sukses, jadwalkan hapus video staging 30 menit lagi
        if ($isSuccess && $log->channel_type === NewsDistributionLog::CHANNEL_SOCIAL && ! empty($berita->social_video_path)) {
            $stillPendingOrFailed = NewsDistributionLog::where('berita_id', $berita->id)
                ->where('channel_type', NewsDistributionLog::CHANNEL_SOCIAL)
                ->where('status', '!=', NewsDistributionLog::STATUS_PUBLISHED)
                ->exists();
            if (! $stillPendingOrFailed && empty($berita->social_video_delete_at)) {
                $berita->update(['social_video_delete_at' => now()->addMinutes(30)]);
            }
        }

        return $log->fresh();
    }

    protected function executeWebsiteLog(Berita $berita, NewsDistributionLog $log): array
    {
        $target = NewsDistributionTarget::find($log->target_id);
        if (! $target || ! $target->is_active) {
            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => 'Target website tidak ditemukan atau sudah dinonaktifkan.',
            ];
        }

        if ($target->adapter_type === NewsDistributionTarget::ADAPTER_MANUAL_HANDOFF) {
            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_MANUAL_REQUIRED,
                'error_message' => 'Target dikonfigurasi sebagai Manual Handoff. Salin HTML dan unggah manual.',
            ];
        }

        $publisher = $this->resolvePublisher($target);
        if (! $publisher) {
            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => "Adapter `{$target->adapter_type}` belum didukung.",
            ];
        }

        $options = is_array($log->payload_snapshot) ? $log->payload_snapshot : [];

        return $publisher->publish($berita, $target, $options);
    }

    protected function executeSocialLog(Berita $berita, NewsDistributionLog $log): array
    {
        $account = SocialMediaAccount::find($log->target_id);
        if (! $account || ! $account->is_active) {
            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => 'Akun media sosial tidak ditemukan atau nonaktif.',
            ];
        }

        $platform = strtolower((string) $account->platform);

        if ($account->token_expires_at && $account->token_expires_at->isPast()) {
            // Khusus TikTok: biarkan TikTokPostingService::ensureFreshToken() me-refresh token otomatis bila refresh_token tersedia
            if (! ($platform === 'tiktok' && ! empty($account->refresh_token))) {
                return [
                    'success' => false,
                    'status' => NewsDistributionLog::STATUS_FAILED,
                    'error_message' => 'Token akses akun media sosial sudah kadaluarsa. Silakan perbarui token.',
                ];
            }
        }
        $captions = is_array($berita->social_captions) ? $berita->social_captions : [];
        $normalizer = app(SocialMediaUrlNormalizer::class);
        $srcToken = match ($platform) {
            'facebook' => 'fb',
            'instagram' => 'ig',
            'tiktok' => 'tiktok',
            default => 'other',
        };
        $publicUrl = rtrim($normalizer->resolveBaseUrl(), '/').'/berita/'.$berita->slug.'?src='.$srcToken;
        $copyService = app(NewsSocialCopyService::class);

        if (empty(trim((string) ($captions[$platform] ?? '')))) {
            $generated = $copyService->generate([
                'judul' => (string) $berita->judul,
                'ringkasan' => (string) ($berita->ringkasan ?? ''),
                'konten' => (string) ($berita->konten ?? ''),
                'kategori' => (string) ($berita->kategori ?? 'Pemerintahan'),
                'public_url' => $publicUrl,
                'fb_first_comment' => ! array_key_exists('fb_first_comment', $captions) || filter_var($captions['fb_first_comment'], FILTER_VALIDATE_BOOLEAN),
            ], allowAi: false);
            $captions = array_merge($generated, $captions);
            $captions[$platform] = $generated[$platform];
        }

        $caption = trim((string) ($captions[$platform] ?? ''));
        $useFirstComment = $platform === 'facebook'
            && (! array_key_exists('fb_first_comment', $captions) || filter_var($captions['fb_first_comment'], FILTER_VALIDATE_BOOLEAN));
        $fbFirstCommentText = '';

        if ($platform === 'facebook') {
            if ($useFirstComment) {
                $prepared = $copyService->prepareFacebookFirstComment($caption, $publicUrl);
                $caption = $prepared['caption'];
                $fbFirstCommentText = $prepared['first_comment'];
            } elseif (! str_contains($caption, $publicUrl)) {
                $caption .= "\n\nBaca selengkapnya: {$publicUrl}";
            }
        }

        $imageUrls = $normalizer->resolveBeritaImageUrls($berita, $platform, true);
        $imageUrl = $imageUrls[0] ?? '';
        $videoUrl = (! empty($berita->social_video_path) && Storage::disk('public')->exists($berita->social_video_path))
            ? $normalizer->toPublicUrl($berita->social_video_path)
            : null;

        try {
            if ($platform === 'facebook' || $platform === 'instagram') {
                $meta = app(MetaGraphService::class);
                $extId = trim((string) ($account->external_account_id ?? ''));
                $token = trim((string) ($account->access_token ?? ''));

                if ($extId === '' || $token === '') {
                    return [
                        'success' => false,
                        'status' => NewsDistributionLog::STATUS_FAILED,
                        'error_message' => "External Account ID atau Access Token {$platform} belum diisi.",
                    ];
                }

                if (! $videoUrl && $imageUrl === '') {
                    return [
                        'success' => false,
                        'status' => NewsDistributionLog::STATUS_FAILED,
                        'error_message' => "Gambar publik berita tidak tersedia untuk dikirim ke {$platform}.",
                    ];
                }

                if ($videoUrl) {
                    $res = $platform === 'facebook'
                        ? $meta->publishFacebookVideo($extId, $token, $videoUrl, $caption)
                        : $meta->publishInstagramReel($extId, $token, $videoUrl, $caption);
                } elseif ($platform === 'instagram' && count($imageUrls) >= 2) {
                    $res = $meta->publishInstagramCarousel($extId, $token, $imageUrls, $caption);
                } else {
                    $res = $platform === 'facebook'
                        ? $meta->publishFacebookPhoto($extId, $token, $imageUrl, $caption)
                        : $meta->publishInstagramPhoto($extId, $token, $imageUrl, $caption);
                }

                $ok = (bool) ($res['success'] ?? false);

                $firstCommentId = null;
                if ($ok && $platform === 'facebook' && $fbFirstCommentText !== '' && ! empty($res['external_post_id'])) {
                    try {
                        $commentRes = $meta->postFacebookComment($extId, $token, (string) $res['external_post_id'], $fbFirstCommentText);
                        if ($commentRes['success'] ?? false) {
                            $firstCommentId = (string) ($commentRes['comment_id'] ?? '') ?: null;
                            if ($firstCommentId) {
                                $log->update(['first_comment_id' => $firstCommentId]);
                            }
                        } else {
                            Log::warning('[NewsDistribution] Komentar pertama FB gagal', [
                                'berita_id' => $berita->id,
                                'message' => $commentRes['message'] ?? 'unknown',
                            ]);
                        }
                    } catch (\Throwable $ce) {
                        Log::warning('[NewsDistribution] Exception komentar pertama FB', ['error' => $ce->getMessage()]);
                    }
                }

                return [
                    'success' => $ok,
                    'status' => $ok ? NewsDistributionLog::STATUS_PUBLISHED : NewsDistributionLog::STATUS_FAILED,
                    'remote_post_id' => $res['external_post_id'] ?? null,
                    'remote_url' => $ok ? (! empty($res['permalink_url']) ? (string) $res['permalink_url'] : $account->profileUrl()) : null,
                    'response_excerpt' => mb_substr(json_encode($res) ?: '', 0, 350),
                    'error_message' => $ok ? null : ($res['message'] ?? 'Gagal publikasi ke Meta Graph API.'),
                ];
            }

            if ($platform === 'tiktok') {
                $tiktok = app(TikTokPostingService::class);
                $ttTitle = trim((string) ($captions['tiktok_title'] ?? '')) ?: (string) $berita->judul;
                $ttDescription = trim((string) ($captions['tiktok'] ?? $caption));
                $res = $videoUrl
                    ? $tiktok->uploadVideoToInbox($account, $videoUrl, $ttTitle)
                    : $tiktok->uploadPhotoToInbox($account, $imageUrls, $ttTitle, $ttDescription);
                $ok = (bool) ($res['success'] ?? false);

                return [
                    'success' => $ok,
                    'status' => $ok ? NewsDistributionLog::STATUS_PUBLISHED : NewsDistributionLog::STATUS_FAILED,
                    'remote_post_id' => $res['external_post_id'] ?? null,
                    'remote_url' => $ok ? (! empty($res['permalink_url']) ? (string) $res['permalink_url'] : $account->profileUrl()) : null,
                    'response_excerpt' => $res['message'] ?? mb_substr(json_encode($res) ?: '', 0, 350),
                    'error_message' => $ok ? null : ($res['message'] ?? 'Gagal publikasi ke TikTok API.'),
                ];
            }

            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => "Platform media sosial `{$platform}` belum didukung.",
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => NewsDistributionLog::STATUS_FAILED,
                'error_message' => "Error {$platform}: ".$e->getMessage(),
            ];
        }
    }
}
