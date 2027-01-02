<?php

namespace App\Jobs;

use App\Models\SocialMediaAccount;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Services\ModuleSettingsService;
use App\Services\SocialMedia\MetaGraphService;
use App\Services\SocialMedia\TikTokPostingService;
use App\Services\UmkmBlastingService;
use App\Services\UmkmHashtagService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Job asinkron publikasi 1 platform (facebook | instagram | tiktok) untuk kampanye UMKM
 * agar request HTTP operator tidak pernah memblokir PHP-FPM.
 */
class PublishUmkmBlastTargetJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public array $backoff = [60, 300];

    public function __construct(
        public int $campaignId,
        public string $platform,
        public ?int $actorId = null
    ) {
        $this->onQueue('default');
    }

    public function handle(
        MetaGraphService $meta,
        TikTokPostingService $tiktok,
        UmkmHashtagService $hashtagSvc,
        UmkmBlastingService $blastingSvc
    ): void {
        $campaign = UmkmBlastCampaign::with(['umkm', 'targets'])->find($this->campaignId);
        if (! $campaign || in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return;
        }

        $platform = strtolower(trim($this->platform));
        if (! in_array($platform, ['facebook', 'instagram', 'tiktok'], true)) {
            return;
        }

        $lock = Cache::lock("umkm_blast_platform:{$platform}", 45);
        if (! $lock->get()) {
            $this->release(10);

            return;
        }

        try {
            $existing = $campaign->targets->firstWhere('platform', $platform);
            if ($existing && in_array($existing->status, ['published', 'ready_manual'], true)) {
                return; // Idempoten
            }

            $account = SocialMediaAccount::where('platform', $platform)->first();
            if (! $account || ! $account->is_active || empty($account->access_token)) {
                $campaign->targets()->updateOrCreate(
                    ['platform' => $platform],
                    ['mode' => $platform === 'tiktok' ? 'inbox_draft' : 'auto_api', 'status' => 'failed', 'error_message' => "Akun {$platform} belum aktif atau token kosong."]
                );

                return;
            }

            $baseUrl = rtrim((string) (appProfile()?->public_url ?: config('app.url')), '/');
            $caps = is_array($campaign->captions) ? $campaign->captions : [];
            $videoRel = (string) ($campaign->social_video_path ?? '');
            $videoUrl = ($videoRel !== '' && ! str_contains($videoRel, '..') && Storage::disk('public')->exists($videoRel))
                ? "{$baseUrl}/storage/{$videoRel}"
                : null;
            $carouselUrls = array_values(array_map(
                fn ($rel) => "{$baseUrl}/storage/{$rel}",
                array_filter(
                    is_array($caps['_carousel_slides'] ?? null) ? $caps['_carousel_slides'] : [],
                    fn ($rel) => is_string($rel) && ! str_contains($rel, '..') && Storage::disk('public')->exists($rel)
                )
            ));
            $posterRel = $platform === 'tiktok'
                ? ($campaign->poster_vertical_path ?: $campaign->poster_square_path)
                : ($campaign->poster_square_path ?: $campaign->poster_vertical_path);
            $imageUrl = $posterRel ? "{$baseUrl}/storage/{$posterRel}" : null;

            if ($platform === 'tiktok') {
                $ttDesc = (string) ($caps['tiktok'] ?? '');
                if ($videoUrl) {
                    $res = $tiktok->uploadVideoToInbox($account, $videoUrl, $campaign->title);
                } elseif (count($carouselUrls) >= 2) {
                    $res = $tiktok->uploadPhotoToInbox($account, $carouselUrls, $campaign->title, $ttDesc);
                } elseif ($imageUrl) {
                    $res = $tiktok->uploadPhotoToInbox($account, [$imageUrl], $campaign->title, $ttDesc);
                } else {
                    $res = ['success' => false, 'message' => 'Poster atau video kampanye belum tersedia.'];
                }

                if ($res['success'] ?? false) {
                    $campaign->targets()->updateOrCreate(
                        ['platform' => 'tiktok'],
                        [
                            'mode' => 'inbox_draft',
                            'status' => 'ready_manual',
                            'external_post_id' => $res['external_post_id'] ?? null,
                            'error_message' => null,
                        ]
                    );
                    $updates = [];
                    if ($campaign->status !== 'published') {
                        $updates['status'] = 'ready_manual';
                    }
                    if ($videoUrl && empty($campaign->social_video_delete_at)) {
                        $updates['social_video_delete_at'] = now()->addMinutes(30);
                    }
                    if (! empty($updates)) {
                        $campaign->update($updates);
                    }
                } else {
                    $campaign->targets()->updateOrCreate(
                        ['platform' => 'tiktok'],
                        ['mode' => 'inbox_draft', 'status' => 'failed', 'error_message' => mb_substr((string) ($res['message'] ?? 'TikTok error'), 0, 500)]
                    );
                }

                return;
            }

            // Facebook / Instagram
            if (empty($account->external_account_id)) {
                $campaign->targets()->updateOrCreate(
                    ['platform' => $platform],
                    ['mode' => 'auto_api', 'status' => 'failed', 'error_message' => "External Account ID {$platform} belum diisi."]
                );

                return;
            }

            $caption = (string) ($caps[$platform] ?? $campaign->title);
            $fbFirstCommentEnabled = (bool) app(ModuleSettingsService::class)->get('umkm', 'fb_first_comment_enabled', true);
            $fbFirstCommentText = null;
            if ($platform === 'facebook' && $fbFirstCommentEnabled && $campaign->umkm) {
                $smartUrl = $blastingSvc->buildSmartUrl($campaign->umkm, $campaign->id, 'facebook');
                $prepared = $hashtagSvc->prepareFacebookFirstComment($caption, $smartUrl, $campaign->umkm);
                $caption = $prepared['caption'];
                $fbFirstCommentText = $prepared['first_comment'];
            }

            if ($platform === 'facebook') {
                $res = $videoUrl
                    ? $meta->publishFacebookVideo((string) $account->external_account_id, (string) $account->access_token, $videoUrl, $caption)
                    : $meta->publishFacebookPhoto((string) $account->external_account_id, (string) $account->access_token, (string) $imageUrl, $caption);
            } elseif ($videoUrl) {
                $res = $meta->publishInstagramReel((string) $account->external_account_id, (string) $account->access_token, $videoUrl, $caption);
            } elseif (count($carouselUrls) >= 2) {
                $res = $meta->publishInstagramCarousel((string) $account->external_account_id, (string) $account->access_token, $carouselUrls, $caption);
            } else {
                $res = $meta->publishInstagramPhoto((string) $account->external_account_id, (string) $account->access_token, (string) $imageUrl, $caption);
            }

            if ($res['success'] ?? false) {
                if ($platform === 'facebook' && $fbFirstCommentText && ! empty($res['external_post_id'])) {
                    $cmtRes = $meta->postFacebookComment((string) $account->external_account_id, (string) $account->access_token, (string) $res['external_post_id'], $fbFirstCommentText);
                    if ($cmtRes['success'] ?? false) {
                        $caps['_fb_first_comment_id'] = $cmtRes['comment_id'] ?? 'ok';
                        $campaign->update(['captions' => $caps]);
                    }
                }

                $campaign->targets()->updateOrCreate(
                    ['platform' => $platform],
                    [
                        'mode' => 'auto_api',
                        'status' => 'published',
                        'external_post_id' => $res['external_post_id'] ?? null,
                        'permalink_url' => $res['permalink_url'] ?? null,
                        'error_message' => null,
                        'published_at' => now(),
                    ]
                );

                $campUpdates = [
                    'status' => 'published',
                    'approved_by' => $campaign->approved_by ?: $this->actorId,
                    'approved_at' => $campaign->approved_at ?: now(),
                ];
                if ($videoUrl) {
                    $campUpdates['social_video_delete_at'] = now()->addMinutes(30);
                }
                $campaign->update($campUpdates);

                if ($campaign->umkm) {
                    $umkmUpdates = [];
                    if ($campaign->umkm->status === Umkm::STATUS_PENDING) {
                        $umkmUpdates['status'] = Umkm::STATUS_AKTIF;
                    }
                    if (! $campaign->umkm->last_blasted_at?->isToday()) {
                        $umkmUpdates['last_blasted_at'] = now();
                        $umkmUpdates['blast_count'] = (int) ($campaign->umkm->blast_count ?? 0) + 1;
                    }
                    if (! empty($umkmUpdates)) {
                        $campaign->umkm->update($umkmUpdates);
                    }
                }

                try {
                    $blastingSvc->notifyOwnerPublished($campaign);
                } catch (\Throwable $ne) {
                    Log::warning('[PublishUmkmBlastTargetJob] Gagal notif pemilik', ['error' => $ne->getMessage()]);
                }
            } else {
                $msg = (string) ($res['message'] ?? 'Gagal publish');
                $campaign->targets()->updateOrCreate(
                    ['platform' => $platform],
                    ['mode' => 'auto_api', 'status' => 'failed', 'error_message' => mb_substr($msg, 0, 500)]
                );
            }
        } finally {
            optional($lock)->release();
        }
    }
}
