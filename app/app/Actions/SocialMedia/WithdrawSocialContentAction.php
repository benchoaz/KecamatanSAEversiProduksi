<?php

namespace App\Actions\SocialMedia;

use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\SocialMediaAccount;
use App\Services\SocialMedia\SocialTakedownService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Orkestrasi penarikan / takedown postingan media sosial Berita (paritas dengan UMKM).
 */
class WithdrawSocialContentAction
{
    public function __construct(
        protected SocialTakedownService $takedownService
    ) {}

    /**
     * @return array{auto_deleted: array<int, string>, manual_required: array<int, array<string, mixed>>, cancelled: array<int, string>, reason: string}
     */
    public function withdrawBerita(
        Berita $berita,
        string $actor,
        string $reason = '',
        ?int $actorUserId = null,
        bool $unpublishWeb = false
    ): array {
        $berita->loadMissing('distributionLogs');
        $cleanReason = Str::limit(trim($reason) ?: 'Penarikan/ralat postingan oleh pengelola.', 250, '');

        $accounts = SocialMediaAccount::whereIn('platform', ['facebook', 'instagram', 'tiktok'])
            ->get()
            ->keyBy(fn ($a) => strtolower((string) $a->platform));

        $autoDeleted = [];
        $manualRequired = [];
        $cancelled = [];

        foreach ($berita->distributionLogs as $log) {
            if ($log->channel_type !== NewsDistributionLog::CHANNEL_SOCIAL) {
                continue;
            }
            if (in_array($log->takedown_status, [
                NewsDistributionLog::TAKEDOWN_DELETED_API,
                NewsDistributionLog::TAKEDOWN_DELETED_MANUAL,
                NewsDistributionLog::TAKEDOWN_CANCELLED,
            ], true)) {
                continue;
            }

            if ($log->status !== NewsDistributionLog::STATUS_PUBLISHED) {
                $log->update([
                    'takedown_status' => NewsDistributionLog::TAKEDOWN_CANCELLED,
                    'takedown_reason' => $cleanReason,
                    'takedown_at' => now(),
                    'takedown_by' => $actorUserId,
                ]);
                $cancelled[] = $log->target_name_snapshot;

                continue;
            }

            $account = $accounts->get($this->resolvePlatformFromLog($log));
            $platform = $this->resolvePlatformFromLog($log);

            $res = $this->takedownService->deleteRemoteTarget(
                $platform,
                $log->remote_post_id,
                $log->first_comment_id,
                $account,
                $log->remote_url
            );

            $log->update([
                'takedown_status' => $res['status'],
                'takedown_reason' => $cleanReason,
                'takedown_at' => now(),
                'takedown_by' => $actorUserId,
                'error_message' => $res['status'] === NewsDistributionLog::TAKEDOWN_MANUAL_REQUIRED ? $res['message'] : $log->error_message,
            ]);

            if ($res['status'] === NewsDistributionLog::TAKEDOWN_DELETED_API) {
                $autoDeleted[] = strtoupper($platform);
            } else {
                $manualRequired[] = [
                    'platform' => strtoupper($platform),
                    'log_id' => $log->id,
                    'url' => $res['manual_url'],
                    'note' => $res['message'],
                ];
            }
        }

        if ($unpublishWeb && $berita->status === 'published') {
            $berita->update(['status' => 'draft']);
        }

        if (! empty($berita->social_video_path) && str_starts_with((string) $berita->social_video_path, 'social_videos/')) {
            Storage::disk('public')->delete((string) $berita->social_video_path);
            $berita->update(['social_video_path' => null, 'social_video_delete_at' => null]);
        }

        return [
            'auto_deleted' => $autoDeleted,
            'manual_required' => $manualRequired,
            'cancelled' => $cancelled,
            'reason' => $cleanReason,
        ];
    }

    public function confirmManualBeritaLog(NewsDistributionLog $log, string $actor, ?int $actorUserId = null): NewsDistributionLog
    {
        $log->update([
            'takedown_status' => NewsDistributionLog::TAKEDOWN_DELETED_MANUAL,
            'takedown_reason' => $log->takedown_reason ?: ('Dihapus manual oleh '.Str::limit($actor, 60, '')),
            'takedown_at' => now(),
            'takedown_by' => $actorUserId,
        ]);

        return $log->fresh();
    }

    public function resolvePlatformFromLog(NewsDistributionLog $log): string
    {
        $snap = strtolower((string) $log->target_name_snapshot);
        if (str_contains($snap, 'facebook')) {
            return 'facebook';
        }
        if (str_contains($snap, 'instagram')) {
            return 'instagram';
        }
        if (str_contains($snap, 'tiktok')) {
            return 'tiktok';
        }

        return strtolower((string) ($log->socialAccount?->platform ?? 'unknown'));
    }
}
