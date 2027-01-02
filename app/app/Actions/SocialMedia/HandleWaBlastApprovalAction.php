<?php

namespace App\Actions\SocialMedia;

use App\Models\Berita;
use App\Models\SocialMediaAccount;
use App\Models\SocialVideoRender;
use App\Models\UmkmBlastCampaign;
use App\Services\News\NewsDistributionOrchestrator;

/**
 * Menangani balasan persetujuan / revisi Pimpinan dari WhatsApp
 * (`SETUJU BLAST #<ID>` dan `REVISI #<ID>: <catatan>`).
 */
class HandleWaBlastApprovalAction
{
    public function __construct(
        protected PublishSocialCampaignAction $umkmPublisher,
        protected NewsDistributionOrchestrator $newsOrchestrator
    ) {}

    /**
     * @return array{success: bool, message: string}
     */
    public function approve(int $renderId, string $actorName): array
    {
        $render = SocialVideoRender::find($renderId);
        if (! $render) {
            return ['success' => false, 'message' => "Render video *#{$renderId}* tidak ditemukan."];
        }
        if ($render->status !== SocialVideoRender::STATUS_READY) {
            return ['success' => false, 'message' => "Render *#{$renderId}* belum siap tayang (status: {$render->status})."];
        }

        $renderable = $render->renderable;
        if ($renderable instanceof UmkmBlastCampaign) {
            $res = $this->umkmPublisher->dispatchMeta($renderable, 'all');
            $ttAcc = SocialMediaAccount::where('platform', 'tiktok')->where('is_active', true)->first();
            if ($ttAcc && ! empty($ttAcc->access_token)) {
                $this->umkmPublisher->dispatchTikTok($renderable);
            }

            return [
                'success' => (bool) ($res['success'] ?? false),
                'message' => ($res['success'] ?? false)
                    ? "Disetujui oleh *{$actorName}*. Kampanye UMKM *{$renderable->title}* (Video #{$renderId}) masuk antrean publikasi."
                    : ($res['message'] ?? 'Gagal menjadwalkan publikasi UMKM.'),
            ];
        }

        if ($renderable instanceof Berita) {
            $socialIds = SocialMediaAccount::where('is_active', true)->pluck('id')->all();
            if (empty($socialIds)) {
                return ['success' => false, 'message' => 'Belum ada akun media sosial aktif untuk distribusi Berita.'];
            }
            if ($renderable->status !== 'published') {
                $renderable->update([
                    'status' => 'published',
                    'published_at' => $renderable->published_at ?: now(),
                ]);
            }
            $this->newsOrchestrator->dispatchForBerita($renderable, [], $socialIds);

            return [
                'success' => true,
                'message' => "Disetujui oleh *{$actorName}*. Berita *{$renderable->judul}* (Video #{$renderId}) sedang didistribusikan ke ".count($socialIds).' akun media sosial.',
            ];
        }

        return ['success' => false, 'message' => "Entitas konten untuk render *#{$renderId}* tidak didukung."];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function requestRevision(int $renderId, string $note, string $actorName): array
    {
        $render = SocialVideoRender::find($renderId);
        if (! $render) {
            return ['success' => false, 'message' => "Render video *#{$renderId}* tidak ditemukan."];
        }

        $cleanNote = trim($note);
        if ($cleanNote === '') {
            return ['success' => false, 'message' => 'Mohon sertakan catatan revisi setelah tanda titik dua. Contoh: *REVISI #12: ganti musik lebih tenang*'];
        }

        $timeline = is_array($render->timeline_json) ? $render->timeline_json : [];
        $revisions = is_array($timeline['meta']['revisions'] ?? null) ? $timeline['meta']['revisions'] : [];
        $revisions[] = [
            'by' => $actorName,
            'note' => mb_substr($cleanNote, 0, 400),
            'at' => now()->toIso8601String(),
        ];
        $timeline['meta']['revisions'] = $revisions;
        $render->update(['timeline_json' => $timeline]);

        return [
            'success' => true,
            'message' => "Catatan revisi untuk video *#{$renderId}* telah disimpan:\n• _{$cleanNote}_\n\nOperator dapat membuka Studio Video di web untuk memperbaiki.",
        ];
    }
}
