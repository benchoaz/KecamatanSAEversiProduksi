<?php

namespace App\Console\Commands;

use App\Models\AppProfile;
use App\Models\SocialMediaAccount;
use App\Models\UmkmBlastCampaign;
use App\Services\ModuleSettingsService;
use App\Services\SocialMedia\MetaGraphService;
use App\Services\SocialMedia\TikTokPostingService;
use App\Services\UmkmBlastingService;
use App\Services\UmkmHashtagService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PublishScheduledUmkmBlasts extends Command
{
    protected $signature = 'app:publish-umkm-blasts {--dry-run : Simulasi tanpa mengirim ke API media sosial}';

    protected $description = 'Publikasikan kampanye UMKM terjadwal ke Facebook Page, Instagram Profesional, dan draf TikTok';

    public function handle(
        MetaGraphService $meta,
        TikTokPostingService $tiktok,
        UmkmBlastingService $blasting
    ): int {
        $dryRun = (bool) $this->option('dry-run');
        $lock = Cache::lock('umkm_social_publish_lock', 120);

        if (! $lock->get()) {
            $this->info('Proses publish kampanye UMKM lain sedang berjalan.');

            return 0;
        }

        try {
            $dueCampaigns = UmkmBlastCampaign::with(['umkm', 'product', 'targets'])
                ->where('status', 'scheduled')
                ->whereNotNull('scheduled_at')
                ->where('scheduled_at', '<=', now())
                ->orderBy('scheduled_at')
                ->limit(3)
                ->get();

            if ($dueCampaigns->isEmpty()) {
                $this->info('Tidak ada kampanye UMKM terjadwal yang jatuh tempo.');

                return 0;
            }

            $baseUrl = rtrim((string) (AppProfile::first()?->public_url ?: config('app.url')), '/');
            $accounts = SocialMediaAccount::all()->keyBy('platform');
            $fbFirstCommentEnabled = (bool) app(ModuleSettingsService::class)->get('umkm', 'fb_first_comment_enabled', true);
            $hashtagSvc = app(UmkmHashtagService::class);

            foreach ($dueCampaigns as $campaign) {
                $this->info("Memproses kampanye #{$campaign->id}: {$campaign->title}");
                $caps = $campaign->captions ?? [];
                $sqUrl = $campaign->poster_square_path ? "{$baseUrl}/storage/{$campaign->poster_square_path}" : null;
                $vtUrl = $campaign->poster_vertical_path ? "{$baseUrl}/storage/{$campaign->poster_vertical_path}" : null;
                $carouselUrls = array_values(array_map(
                    fn ($rel) => "{$baseUrl}/storage/{$rel}",
                    array_filter(
                        is_array($caps['_carousel_slides'] ?? null) ? $caps['_carousel_slides'] : [],
                        fn ($rel) => is_string($rel) && ! str_contains($rel, '..') && \Illuminate\Support\Facades\Storage::disk('public')->exists($rel)
                    )
                ));
                $videoRel = (string) ($campaign->social_video_path ?? '');
                $videoUrl = ($videoRel !== '' && ! str_contains($videoRel, '..') && \Illuminate\Support\Facades\Storage::disk('public')->exists($videoRel))
                    ? "{$baseUrl}/storage/{$videoRel}"
                    : null;
                $anyPublished = false;
                $anyFailed = false;

                foreach ($campaign->targets as $target) {
                    if ($target->status !== 'pending') {
                        continue;
                    }

                    $platform = $target->platform;
                    $account = $accounts->get($platform);

                    if ($dryRun) {
                        $this->info("  [DRY-RUN] {$platform} -> mode={$target->mode}, account_active=".(($account?->is_active ?? false) ? 'yes' : 'no'));

                        continue;
                    }

                    if (! $account || ! $account->is_active || empty($account->access_token)) {
                        // Fail-safe: mark target ready for 1-click WA pack instead of hard failing
                        $target->update(['status' => 'ready_manual', 'error_message' => 'Token API belum aktif; gunakan Paket 1-Klik WA Admin.']);

                        continue;
                    }

                    $res = ['success' => false, 'message' => 'Platform tidak didukung'];
                    $fbFirstCommentText = null;

                    if ($platform === 'facebook' && ! empty($account->external_account_id) && ($videoUrl || $sqUrl)) {
                        $fbCaption = (string) ($caps['facebook'] ?? $campaign->title);
                        if ($fbFirstCommentEnabled && $campaign->umkm) {
                            $smartUrl = $blasting->buildSmartUrl($campaign->umkm, $campaign->id, 'facebook');
                            $prepared = $hashtagSvc->prepareFacebookFirstComment($fbCaption, $smartUrl, $campaign->umkm);
                            $fbCaption = $prepared['caption'];
                            $fbFirstCommentText = $prepared['first_comment'];
                        }
                        $res = $videoUrl
                            ? $meta->publishFacebookVideo(
                                $account->external_account_id,
                                (string) $account->access_token,
                                $videoUrl,
                                $fbCaption
                            )
                            : $meta->publishFacebookPhoto(
                                $account->external_account_id,
                                (string) $account->access_token,
                                $sqUrl,
                                $fbCaption
                            );
                        if (($res['success'] ?? false) && $fbFirstCommentText && ! empty($res['external_post_id'])) {
                            $cmtRes = $meta->postFacebookComment((string) $account->external_account_id, (string) $account->access_token, (string) $res['external_post_id'], $fbFirstCommentText);
                            if ($cmtRes['success'] ?? false) {
                                $caps['_fb_first_comment_id'] = $cmtRes['comment_id'] ?? 'ok';
                                $campaign->update(['captions' => $caps]);
                            }
                        }
                    } elseif ($platform === 'instagram' && ! empty($account->external_account_id) && ($videoUrl || count($carouselUrls) >= 2 || $sqUrl)) {
                        if ($videoUrl) {
                            $res = $meta->publishInstagramReel(
                                $account->external_account_id,
                                (string) $account->access_token,
                                $videoUrl,
                                (string) ($caps['instagram'] ?? $campaign->title)
                            );
                        } elseif (count($carouselUrls) >= 2) {
                            $res = $meta->publishInstagramCarousel(
                                $account->external_account_id,
                                (string) $account->access_token,
                                $carouselUrls,
                                (string) ($caps['instagram'] ?? $campaign->title)
                            );
                        } else {
                            $res = $meta->publishInstagramPhoto(
                                $account->external_account_id,
                                (string) $account->access_token,
                                $sqUrl,
                                (string) ($caps['instagram'] ?? $campaign->title),
                                false
                            );
                        }
                    } elseif ($platform === 'tiktok' && ($videoUrl || count($carouselUrls) >= 2 || $vtUrl) && ($account->audit_status === 'inbox_draft' || $account->audit_status === 'approved')) {
                        if ($videoUrl) {
                            $res = $tiktok->uploadVideoToInbox($account, $videoUrl, $campaign->title);
                        } elseif (count($carouselUrls) >= 2) {
                            $res = $tiktok->uploadPhotoToInbox($account, $carouselUrls, $campaign->title);
                        } else {
                            $res = $tiktok->uploadPhotoToInbox($account, [$vtUrl], $campaign->title);
                        }
                    }

                    if ($res['success'] ?? false) {
                        $target->update([
                            'status' => $platform === 'tiktok' ? 'ready_manual' : 'published',
                            'mode' => 'auto_api',
                            'external_post_id' => $res['external_post_id'] ?? null,
                            'permalink_url' => $res['permalink_url'] ?? null,
                            'error_message' => null,
                            'published_at' => now(),
                        ]);
                        $anyPublished = true;
                    } else {
                        $target->update([
                            'status' => 'failed',
                            'error_message' => mb_substr((string) ($res['message'] ?? 'Unknown error'), 0, 500),
                        ]);
                        $anyFailed = true;
                        Log::warning("[UMKM Auto-Post] {$platform} failed for campaign #{$campaign->id}", ['error' => $res['message'] ?? '']);
                    }
                }

                if (! $dryRun) {
                    if ($anyPublished && ! $anyFailed) {
                        $blasting->markPublished($campaign);
                        if (! empty($campaign->social_video_path)) {
                            $campaign->update(['social_video_delete_at' => now()->addMinutes(30)]);
                        }
                    } elseif ($anyFailed && ! $anyPublished) {
                        $campaign->update(['status' => 'failed']);
                    } elseif (! $anyPublished && ! $anyFailed) {
                        $campaign->update(['status' => 'ready_manual']);
                    } else {
                        $campaign->update(['status' => 'partial']);
                    }
                }
            }

            return 0;
        } finally {
            $lock->release();
        }
    }
}
