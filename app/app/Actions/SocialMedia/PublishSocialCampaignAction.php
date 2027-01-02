<?php

namespace App\Actions\SocialMedia;

use App\Jobs\PublishUmkmBlastTargetJob;
use App\Models\SocialMediaAccount;
use App\Models\UmkmBlastCampaign;
use Illuminate\Support\Facades\Storage;

/**
 * Orkestrasi dispatch publikasi UMKM ke queue `default` (pengganti panggilan HTTP sinkron).
 */
class PublishSocialCampaignAction
{
    /**
     * @return array{success: bool, status: string, platforms: array<int, string>, message: string}
     */
    public function dispatchMeta(UmkmBlastCampaign $campaign, string $requestedPlatform = 'all', ?int $actorId = null): array
    {
        if (in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return ['success' => false, 'status' => 'rejected', 'platforms' => [], 'message' => 'Kampanye yang sudah ditarik/dibatalkan tidak dapat dipublikasikan.'];
        }

        $videoRel = (string) ($campaign->social_video_path ?? '');
        $hasVideo = $videoRel !== '' && ! str_contains($videoRel, '..') && Storage::disk('public')->exists($videoRel);
        $hasPoster = ! empty($campaign->poster_square_path) || ! empty($campaign->poster_vertical_path);

        if (! $hasVideo && ! $hasPoster) {
            return ['success' => false, 'status' => 'rejected', 'platforms' => [], 'message' => 'Kampanye ini belum memiliki foto atau video.'];
        }

        $req = strtolower(trim($requestedPlatform));
        if (in_array($req, ['facebook', 'instagram'], true)) {
            $metaPlatforms = [$req];
        } else {
            $campaign->loadMissing('targets');
            $targetMeta = $campaign->targets
                ->pluck('platform')
                ->map(fn ($p) => strtolower((string) $p))
                ->filter(fn ($p) => in_array($p, ['facebook', 'instagram'], true))
                ->unique()
                ->values()
                ->all();
            $metaPlatforms = ! empty($targetMeta) ? $targetMeta : ['facebook', 'instagram'];
        }

        $accounts = SocialMediaAccount::whereIn('platform', $metaPlatforms)->get()->keyBy('platform');
        $queued = [];

        foreach ($metaPlatforms as $platform) {
            $acc = $accounts->get($platform);
            if (! $acc || ! $acc->is_active || empty($acc->access_token) || empty($acc->external_account_id)) {
                continue;
            }

            $campaign->targets()->updateOrCreate(
                ['platform' => $platform],
                ['mode' => 'auto_api', 'status' => 'queued', 'error_message' => null]
            );
            PublishUmkmBlastTargetJob::dispatch($campaign->id, $platform, $actorId);
            $queued[] = strtoupper($platform);
        }

        if (empty($queued)) {
            return [
                'success' => false,
                'status' => 'missing_account',
                'platforms' => [],
                'message' => 'Belum ada akun Facebook Page atau Instagram yang aktif & memiliki System User Token.',
            ];
        }

        return [
            'success' => true,
            'status' => 'queued',
            'platforms' => $queued,
            'message' => 'Publikasi ke '.implode(' & ', $queued).' masuk antrean dan segera tayang.',
        ];
    }

    /**
     * @return array{success: bool, status: string, platforms: array<int, string>, message: string}
     */
    public function dispatchTikTok(UmkmBlastCampaign $campaign, ?int $actorId = null): array
    {
        if (in_array($campaign->status, ['withdrawn', 'cancelled'], true)) {
            return ['success' => false, 'status' => 'rejected', 'platforms' => [], 'message' => 'Kampanye yang sudah ditarik/dibatalkan tidak dapat dipublikasikan.'];
        }

        $account = SocialMediaAccount::where('platform', 'tiktok')->first();
        if (! $account || empty($account->access_token)) {
            return ['success' => false, 'status' => 'missing_account', 'platforms' => [], 'message' => 'Akun TikTok belum terhubung via OAuth.'];
        }

        if (empty($campaign->social_video_path) && empty($campaign->poster_vertical_path) && empty($campaign->poster_square_path)) {
            return ['success' => false, 'status' => 'rejected', 'platforms' => [], 'message' => 'Poster atau video kampanye belum tersedia.'];
        }

        $campaign->targets()->updateOrCreate(
            ['platform' => 'tiktok'],
            ['mode' => 'inbox_draft', 'status' => 'queued', 'error_message' => null]
        );
        PublishUmkmBlastTargetJob::dispatch($campaign->id, 'tiktok', $actorId);

        return [
            'success' => true,
            'status' => 'queued',
            'platforms' => ['TIKTOK'],
            'message' => 'Pengiriman draf ke Kotak Masuk TikTok masuk antrean.',
        ];
    }
}
