<?php

namespace App\Services;

use App\Models\AppProfile;
use App\Models\SocialMediaAccount;
use App\Models\Umkm;
use App\Models\UmkmAdminLog;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmBlastTarget;
use App\Models\UmkmProduct;
use App\Services\SocialMedia\MetaGraphService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UmkmTakedownService
{
    public const REASON_PRESETS = [
        'owner_request' => 'Permintaan Pemilik UMKM',
        'out_of_stock' => 'Stok Habis / Usaha Tutup Sementara',
        'wrong_info' => 'Salah Harga / Foto / Info Produk',
        'moderation' => 'Moderasi Admin Kecamatan',
    ];

    public function __construct(
        protected MetaGraphService $metaGraph
    ) {}

    /**
     * Withdraw a campaign: immediately activate Smart Link Kill-Switch,
     * cancel queued/draft targets, attempt API delete on FB & IG, and
     * open manual takedown tasks for platforms that cannot auto-delete.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function withdrawCampaign(
        UmkmBlastCampaign $campaign,
        string $actor,
        string $reason,
        array $options = []
    ): array {
        $campaign->loadMissing(['umkm', 'product', 'targets']);

        $attemptApiDelete = (bool) ($options['attempt_api_delete'] ?? true);
        $optOutUmkm = (bool) ($options['opt_out_umkm'] ?? false);
        $deactivateProduct = (bool) ($options['deactivate_product'] ?? false);
        $notifyAdmin = (bool) ($options['notify_admin'] ?? true);
        $cleanReason = Str::limit(trim($reason) ?: 'Penarikan promosi atas permintaan pengelola/pemilik.', 250, '');

        $accounts = SocialMediaAccount::whereIn('platform', ['facebook', 'instagram', 'tiktok'])
            ->get()
            ->keyBy('platform');

        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        $takedownLog = is_array($caps['_takedown_log'] ?? null) ? $caps['_takedown_log'] : [];

        $autoDeleted = [];
        $manualRequired = [];
        $cancelled = [];

        foreach ($campaign->targets as $target) {
            $platform = (string) $target->platform;

            // Already resolved targets stay untouched
            if (in_array($target->status, ['deleted_api', 'deleted_manual', 'cancelled'], true)) {
                continue;
            }

            if ($platform === 'facebook') {
                if ($target->status === 'published' && ! empty($target->external_post_id)) {
                    $acc = $accounts->get('facebook');
                    if ($attemptApiDelete && $acc && ! empty($acc->access_token) && ! empty($acc->external_account_id)) {
                        // Delete first comment if recorded
                        $firstCommentId = (string) ($caps['_fb_first_comment_id'] ?? '');
                        if ($firstCommentId !== '' && $firstCommentId !== 'ok') {
                            $this->metaGraph->deleteFacebookComment(
                                (string) $acc->external_account_id,
                                (string) $acc->access_token,
                                $firstCommentId
                            );
                        }

                        $res = $this->metaGraph->deleteFacebookPost(
                            (string) $acc->external_account_id,
                            (string) $acc->access_token,
                            (string) $target->external_post_id
                        );

                        if ($res['success'] ?? false) {
                            $target->update([
                                'status' => 'deleted_api',
                                'error_message' => null,
                            ]);
                            $autoDeleted[] = 'Facebook';
                            $takedownLog['facebook'] = ['status' => 'deleted_api', 'at' => now()->toIso8601String()];

                            continue;
                        }

                        $err = mb_substr((string) ($res['message'] ?? 'Gagal hapus API Facebook'), 0, 500);
                        $target->update([
                            'status' => 'manual_takedown_required',
                            'error_message' => $err,
                        ]);
                        $manualRequired[] = [
                            'platform' => 'Facebook',
                            'url' => $this->safeExternalUrl($target->permalink_url),
                            'note' => $err,
                        ];
                        $takedownLog['facebook'] = ['status' => 'manual_takedown_required', 'error' => $err, 'at' => now()->toIso8601String()];
                    } else {
                        $target->update([
                            'status' => 'manual_takedown_required',
                            'error_message' => 'Hapus manual di Facebook Page diperlukan.',
                        ]);
                        $manualRequired[] = [
                            'platform' => 'Facebook',
                            'url' => $this->safeExternalUrl($target->permalink_url),
                            'note' => 'Akun/token FB tidak tersedia atau hapus otomatis dimatikan.',
                        ];
                    }
                } else {
                    $target->update(['status' => 'cancelled', 'error_message' => null]);
                    $cancelled[] = 'Facebook';
                }

                continue;
            }

            if ($platform === 'instagram') {
                if ($target->status === 'published' && ! empty($target->external_post_id)) {
                    $acc = $accounts->get('instagram');
                    if ($attemptApiDelete && $acc && ! empty($acc->access_token) && ! empty($acc->external_account_id)) {
                        $res = $this->metaGraph->deleteInstagramMedia(
                            (string) $acc->external_account_id,
                            (string) $acc->access_token,
                            (string) $target->external_post_id
                        );

                        if ($res['success'] ?? false) {
                            $target->update([
                                'status' => 'deleted_api',
                                'error_message' => null,
                            ]);
                            $autoDeleted[] = 'Instagram';
                            $takedownLog['instagram'] = ['status' => 'deleted_api', 'at' => now()->toIso8601String()];

                            continue;
                        }

                        $err = mb_substr((string) ($res['message'] ?? 'IG memerlukan hapus manual di aplikasi'), 0, 500);
                        $target->update([
                            'status' => 'manual_takedown_required',
                            'error_message' => $err,
                        ]);
                        $manualRequired[] = [
                            'platform' => 'Instagram',
                            'url' => $this->safeExternalUrl($target->permalink_url) ?: $this->safeExternalUrl($acc->profileUrl()),
                            'note' => $err,
                        ];
                        $takedownLog['instagram'] = ['status' => 'manual_takedown_required', 'error' => $err, 'at' => now()->toIso8601String()];
                    } else {
                        $target->update([
                            'status' => 'manual_takedown_required',
                            'error_message' => 'Hapus manual di aplikasi Instagram diperlukan.',
                        ]);
                        $manualRequired[] = [
                            'platform' => 'Instagram',
                            'url' => $this->safeExternalUrl($target->permalink_url) ?: $this->safeExternalUrl($accounts->get('instagram')?->profileUrl()),
                            'note' => 'Hapus manual di aplikasi Instagram.',
                        ];
                    }
                } else {
                    $target->update(['status' => 'cancelled', 'error_message' => null]);
                    $cancelled[] = 'Instagram';
                }

                continue;
            }

            if ($platform === 'tiktok') {
                if ($target->status === 'published') {
                    $target->update([
                        'status' => 'manual_takedown_required',
                        'error_message' => 'TikTok API tidak mendukung hapus otomatis. Hapus atau ubah ke Private di aplikasi TikTok.',
                    ]);
                    $manualRequired[] = [
                        'platform' => 'TikTok',
                        'url' => $this->safeExternalUrl($target->permalink_url) ?: $this->safeExternalUrl($accounts->get('tiktok')?->profileUrl()),
                        'note' => 'Hapus atau ubah ke Private di aplikasi TikTok.',
                    ];
                    $takedownLog['tiktok'] = ['status' => 'manual_takedown_required', 'at' => now()->toIso8601String()];
                } else {
                    $target->update([
                        'status' => 'cancelled',
                        'error_message' => 'Draf TikTok Inbox dibatalkan (abaikan di aplikasi TikTok).',
                    ]);
                    $cancelled[] = 'TikTok (Draf)';
                    $takedownLog['tiktok'] = ['status' => 'cancelled', 'at' => now()->toIso8601String()];
                }

                continue;
            }

            // WhatsApp group / other targets
            if ($target->status === 'published') {
                $target->update([
                    'status' => 'deleted_manual',
                    'error_message' => 'Tautan pesan WA dimatikan via Smart Link Kill-Switch.',
                ]);
                $takedownLog[$platform] = ['status' => 'smart_link_killed', 'at' => now()->toIso8601String()];
            } else {
                $target->update(['status' => 'cancelled', 'error_message' => null]);
                $cancelled[] = strtoupper($platform);
            }
        }

        // Delete local staging video & studio temp audio/raw video if present
        $this->safeDeleteStagingVideo($campaign->social_video_path);
        if (is_array($caps['_video_studio'] ?? null)) {
            $this->safeDeleteStagingVideo($caps['_video_studio']['raw_video_path'] ?? null);
            $this->safeDeleteStagingVideo($caps['_video_studio']['vo_audio_path'] ?? null);
            $caps['_video_studio']['raw_video_path'] = null;
            $caps['_video_studio']['vo_audio_path'] = null;
        }

        $caps['_takedown_log'] = $takedownLog;
        $isFullyCompleted = count($manualRequired) === 0;

        $campaign->update([
            'status' => 'withdrawn',
            'scheduled_at' => null,
            'social_video_path' => null,
            'social_video_delete_at' => null,
            'withdrawn_at' => $campaign->withdrawn_at ?: now(),
            'withdrawn_by' => Str::limit($actor, 100, ''),
            'withdrawn_reason' => $cleanReason,
            'takedown_completed_at' => $isFullyCompleted ? now() : null,
            'captions' => $caps,
        ]);

        if ($optOutUmkm && $campaign->umkm) {
            $campaign->umkm->update(['allow_social_promo' => false]);
            $this->cancelPendingCampaignsForUmkm($campaign->umkm, $actor, $cleanReason, $campaign->id);
        }

        if ($deactivateProduct && $campaign->product) {
            $campaign->product->update(['is_available' => false]);
        }

        if ($campaign->umkm) {
            $this->recordAuditLog(
                $campaign->umkm->id,
                'withdraw_promo',
                $actor,
                "Penarikan kampanye #{$campaign->id} ({$campaign->title}). Alasan: {$cleanReason}. "
                    .'Auto-hapus: '.(empty($autoDeleted) ? '-' : implode(', ', $autoDeleted)).'; '
                    .'Manual: '.(empty($manualRequired) ? 'Tidak ada' : implode(', ', array_column($manualRequired, 'platform'))).'.'
            );
        }

        if ($notifyAdmin && ! empty($manualRequired)) {
            $this->notifyAdminTakedownTicket($campaign, $cleanReason, $autoDeleted, $manualRequired);
        }

        if ($isFullyCompleted && $campaign->umkm) {
            $this->purgeCampaignPosters($campaign);
            $this->notifyOwnerTakedownCompleted($campaign);
        } elseif ($isFullyCompleted) {
            $this->purgeCampaignPosters($campaign);
        }

        return [
            'campaign_id' => $campaign->id,
            'completed' => $isFullyCompleted,
            'auto_deleted' => $autoDeleted,
            'manual_required' => $manualRequired,
            'cancelled' => $cancelled,
            'reason' => $cleanReason,
        ];
    }

    /**
     * Mark a single manual takedown target as deleted manually by operator.
     *
     * @return array<string, mixed>
     */
    public function confirmManualTargetDeleted(UmkmBlastCampaign $campaign, UmkmBlastTarget $target, string $actor): array
    {
        if ((int) $target->campaign_id !== (int) $campaign->id) {
            throw new \InvalidArgumentException('Target tidak sesuai dengan kampanye.');
        }

        $target->update([
            'status' => 'deleted_manual',
            'error_message' => 'Dikonfirmasi sudah dihapus manual oleh '.Str::limit($actor, 60, '').' pada '.now()->format('d/m/Y H:i').'.',
        ]);

        $campaign->load('targets', 'umkm');
        $remaining = $campaign->targets->where('status', 'manual_takedown_required')->count();

        if ($remaining === 0) {
            $campaign->update(['takedown_completed_at' => now()]);
            $this->purgeCampaignPosters($campaign);
            if ($campaign->umkm) {
                $this->recordAuditLog(
                    $campaign->umkm->id,
                    'takedown_completed',
                    $actor,
                    "Penarikan manual kampanye #{$campaign->id} selesai 100%."
                );
                $this->notifyOwnerTakedownCompleted($campaign);
            }
        }

        return [
            'completed' => $remaining === 0,
            'remaining' => $remaining,
        ];
    }

    /**
     * Mark all manual takedown targets on a campaign as deleted manually (used by WA admin `SELESAI TARIK #ID`).
     *
     * @return array<string, mixed>
     */
    public function completeAllManualTakedown(UmkmBlastCampaign $campaign, string $actor): array
    {
        $campaign->loadMissing(['targets', 'umkm']);

        $updatedCount = 0;
        foreach ($campaign->targets as $target) {
            if ($target->status === 'manual_takedown_required') {
                $target->update([
                    'status' => 'deleted_manual',
                    'error_message' => 'Dikonfirmasi selesai hapus manual oleh '.Str::limit($actor, 60, '').' pada '.now()->format('d/m/Y H:i').'.',
                ]);
                $updatedCount++;
            }
        }

        $campaign->update([
            'status' => 'withdrawn',
            'withdrawn_at' => $campaign->withdrawn_at ?: now(),
            'takedown_completed_at' => now(),
        ]);
        $this->purgeCampaignPosters($campaign);

        if ($campaign->umkm) {
            $this->recordAuditLog(
                $campaign->umkm->id,
                'takedown_completed',
                $actor,
                "Seluruh takedown manual kampanye #{$campaign->id} dikonfirmasi selesai ({$updatedCount} kanal)."
            );
            $this->notifyOwnerTakedownCompleted($campaign);
        }

        return [
            'updated_targets' => $updatedCount,
            'completed' => true,
        ];
    }

    /**
     * Deactivate a single product and withdraw/cancel related campaigns.
     *
     * @return array<string, mixed>
     */
    public function deactivateProduct(
        Umkm $umkm,
        UmkmProduct $product,
        string $actor,
        string $reason,
        bool $withdrawPublished = true
    ): array {
        $product->update(['is_available' => false]);

        $campaigns = UmkmBlastCampaign::with('targets')
            ->where('umkm_id', $umkm->id)
            ->where('umkm_product_id', $product->id)
            ->whereIn('status', $withdrawPublished
                ? ['draft', 'scheduled', 'ready_manual', 'published', 'partial']
                : ['draft', 'scheduled', 'ready_manual'])
            ->get();

        $results = [];
        foreach ($campaigns as $camp) {
            $results[] = $this->withdrawCampaign($camp, $actor, $reason, [
                'attempt_api_delete' => true,
                'opt_out_umkm' => false,
                'deactivate_product' => false,
                'notify_admin' => true,
            ]);
        }

        $this->recordAuditLog(
            $umkm->id,
            'deactivate_product',
            $actor,
            "Produk \"{$product->nama_produk}\" dinonaktifkan. Alasan: ".Str::limit($reason, 200, '').'.'
        );

        return [
            'product_name' => $product->nama_produk,
            'campaigns_processed' => count($results),
            'results' => $results,
        ];
    }

    /**
     * Opt-out UMKM from future social media promotions and optionally withdraw all published campaigns.
     *
     * @return array<string, mixed>
     */
    public function optOutUmkm(
        Umkm $umkm,
        string $actor,
        string $reason,
        bool $withdrawPublished = false
    ): array {
        $umkm->update(['allow_social_promo' => false]);

        $cancelledPending = $this->cancelPendingCampaignsForUmkm($umkm, $actor, $reason);
        $withdrawnResults = [];

        if ($withdrawPublished) {
            $published = UmkmBlastCampaign::with('targets')
                ->where('umkm_id', $umkm->id)
                ->whereIn('status', ['published', 'partial'])
                ->get();

            foreach ($published as $camp) {
                $withdrawnResults[] = $this->withdrawCampaign($camp, $actor, $reason, [
                    'attempt_api_delete' => true,
                    'opt_out_umkm' => false,
                    'deactivate_product' => false,
                    'notify_admin' => true,
                ]);
            }
        }

        $this->recordAuditLog(
            $umkm->id,
            'opt_out_promo',
            $actor,
            'Izin promosi medsos dinonaktifkan. Alasan: '.Str::limit($reason, 200, '')
                .". Draf/jadwal dibatalkan: {$cancelledPending}; Kampanye tayang ditarik: ".count($withdrawnResults).'.'
        );

        return [
            'cancelled_pending' => $cancelledPending,
            'withdrawn_results' => $withdrawnResults,
        ];
    }

    protected function cancelPendingCampaignsForUmkm(Umkm $umkm, string $actor, string $reason, ?int $excludeCampaignId = null): int
    {
        $query = UmkmBlastCampaign::with('targets')
            ->where('umkm_id', $umkm->id)
            ->whereIn('status', ['draft', 'scheduled', 'ready_manual']);

        if ($excludeCampaignId !== null) {
            $query->where('id', '!=', $excludeCampaignId);
        }

        $pending = $query->get();
        foreach ($pending as $camp) {
            $camp->targets()->whereNotIn('status', ['deleted_api', 'deleted_manual'])->update(['status' => 'cancelled']);
            $camp->update([
                'status' => 'cancelled',
                'scheduled_at' => null,
                'withdrawn_at' => now(),
                'withdrawn_by' => Str::limit($actor, 100, ''),
                'withdrawn_reason' => Str::limit($reason, 250, ''),
                'takedown_completed_at' => now(),
            ]);
        }

        return $pending->count();
    }

    /**
     * Send manual takedown ticket to Admin Humas WhatsApp.
     *
     * @param  array<int, string>  $autoDeleted
     * @param  array<int, array<string, ?string>>  $manualRequired
     */
    protected function notifyAdminTakedownTicket(
        UmkmBlastCampaign $campaign,
        string $reason,
        array $autoDeleted,
        array $manualRequired
    ): void {
        try {
            $profile = AppProfile::first();
            $adminWa = trim((string) ($profile?->umkm_blast_admin_wa ?? ''));
            if ($adminWa === '') {
                return;
            }

            $umkm = $campaign->umkm;
            $lines = [
                "🚨 *TIKET PENARIKAN PROMOSI UMKM (#{$campaign->id})*",
                '',
                '• Usaha: *'.($umkm?->nama_usaha ?? $campaign->title).'* (Desa '.($umkm?->desa ?: '-').')',
                "• Kampanye: {$campaign->title}",
                "• Alasan: {$reason}",
                '• Smart Link & Tombol WA: *Sudah dimatikan otomatis ✓*',
            ];

            if (! empty($autoDeleted)) {
                $lines[] = '• Dihapus otomatis via API: *'.implode(', ', $autoDeleted).' ✓*';
            }

            $lines[] = '';
            $lines[] = '*Perlu Hapus Manual di Aplikasi:*';
            foreach ($manualRequired as $item) {
                $url = $item['url'] ? " ({$item['url']})" : '';
                $lines[] = "• {$item['platform']}{$url}";
            }

            $lines[] = '';
            $lines[] = "Setelah dihapus manual di aplikasi, balas pesan ini dengan:\n`SELESAI TARIK #{$campaign->id}`";

            app(WhatsappService::class)->sendMessage($adminWa, implode("\n", $lines));
        } catch (\Throwable $e) {
            Log::warning('[UmkmTakedown] Gagal kirim tiket WA ke Admin Humas', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Notify UMKM owner once takedown is 100% completed (idempotent).
     */
    public function notifyOwnerTakedownCompleted(UmkmBlastCampaign $campaign): bool
    {
        $campaign->loadMissing('umkm');
        $umkm = $campaign->umkm;
        if (! $umkm || empty($umkm->no_wa)) {
            return false;
        }

        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        if (! empty($caps['_owner_takedown_notified_at'])) {
            return false;
        }

        try {
            $msg = "✅ *PENARIKAN PROMOSI SELESAI (#{$campaign->id})*\n\n"
                ."Halo *{$umkm->nama_usaha}*,\n"
                ."Promosi produk *{$campaign->title}* sudah ditarik sepenuhnya:\n"
                ."• Tautan pesanan & tombol WhatsApp sudah nonaktif.\n"
                .'• Postingan media sosial '.(appProfile()->full_region_name ?: 'Kecamatan')." yang terkait telah diturunkan.\n\n"
                .'Jika suatu saat ingin mempromosikan produk lagi, cukup ketik *PROMOSI* di chat ini.';

            app(WhatsappService::class)->sendMessage((string) $umkm->no_wa, $msg);

            $caps['_owner_takedown_notified_at'] = now()->toIso8601String();
            $campaign->update(['captions' => $caps]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('[UmkmTakedown] Gagal kirim notifikasi selesai ke pemilik UMKM', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function recordAuditLog(string $umkmId, string $action, string $actor, string $notes): void
    {
        try {
            UmkmAdminLog::create([
                'umkm_id' => $umkmId,
                'action' => Str::limit($action, 50, ''),
                'actor' => Str::limit($actor, 100, ''),
                'notes' => $notes,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[UmkmTakedown] Gagal mencatat UmkmAdminLog', [
                'umkm_id' => $umkmId,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function purgeCampaignPosters(UmkmBlastCampaign $campaign): void
    {
        $paths = array_filter([
            $campaign->poster_square_path,
            $campaign->poster_vertical_path,
        ]);

        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        if (is_array($caps['_carousel_slides'] ?? null)) {
            foreach ($caps['_carousel_slides'] as $slidePath) {
                if (is_string($slidePath) && $slidePath !== '') {
                    $paths[] = $slidePath;
                }
            }
            $caps['_carousel_slides'] = [];
        }

        foreach ($paths as $rel) {
            $norm = ltrim(str_replace('\\', '/', (string) $rel), '/');
            if (str_starts_with($norm, 'umkm_blasts/') && ! str_contains($norm, '..') && Storage::disk('public')->exists($norm)) {
                Storage::disk('public')->delete($norm);
            }
        }

        $campaign->update([
            'poster_square_path' => null,
            'poster_vertical_path' => null,
            'captions' => $caps,
        ]);
    }

    protected function safeExternalUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || ! str_starts_with(strtolower($url), 'https://')) {
            return null;
        }

        return $url;
    }

    protected function safeDeleteStagingVideo(?string $path): void
    {
        if (! $path) {
            return;
        }
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        if (! str_starts_with($normalized, 'social_videos/') || str_contains($normalized, '..')) {
            return;
        }
        if (Storage::disk('public')->exists($normalized)) {
            Storage::disk('public')->delete($normalized);
        }
    }
}
