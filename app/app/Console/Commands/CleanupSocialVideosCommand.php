<?php

namespace App\Console\Commands;

use App\Models\Berita;
use App\Models\SocialVideoRender;
use App\Models\UmkmBlastCampaign;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Hapus otomatis file video staging medsos (Berita & UMKM) yang sudah berhasil terbit (+30m grace)
 * atau file yatim > 7 hari agar SSD VPS tetap lega.
 */
class CleanupSocialVideosCommand extends Command
{
    protected $signature = 'app:cleanup-social-videos {--orphan-days=7 : Hapus file staging tak terpakai lebih dari N hari}';

    protected $description = 'Bersihkan otomatis file video sementara medsos setelah sukses upload (hemat SSD VPS)';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $deletedCount = 0;

        // 1. Video Berita yang sudah melewati jadwal hapus (+30m pasca sukses upload)
        $expiredBerita = Berita::whereNotNull('social_video_path')
            ->whereNotNull('social_video_delete_at')
            ->where('social_video_delete_at', '<=', now())
            ->get();

        foreach ($expiredBerita as $b) {
            if ($this->safeDeleteStagingVideo($disk, $b->social_video_path)) {
                $deletedCount++;
            }
            $b->update([
                'social_video_path' => null,
                'social_video_delete_at' => null,
            ]);
        }

        // 2. Video Kampanye UMKM yang sudah melewati jadwal hapus
        $expiredCampaigns = UmkmBlastCampaign::whereNotNull('social_video_path')
            ->whereNotNull('social_video_delete_at')
            ->where('social_video_delete_at', '<=', now())
            ->get();

        foreach ($expiredCampaigns as $c) {
            if ($this->safeDeleteStagingVideo($disk, $c->social_video_path)) {
                $deletedCount++;
            }
            $c->update([
                'social_video_path' => null,
                'social_video_delete_at' => null,
            ]);
        }

        // 2b. Video dari SocialVideoRender yang sudah melewati jadwal hapus (+30m pasca tayang)
        //     (Metadata render & cover thumbnail tetap dipertahankan untuk riwayat; folder social_audio/ TIDAK PERNAH tersentuh)
        $expiredRenders = SocialVideoRender::whereNotNull('output_video_path')
            ->whereNotNull('delete_after_at')
            ->where('delete_after_at', '<=', now())
            ->get();

        foreach ($expiredRenders as $r) {
            if ($this->safeDeleteStagingVideo($disk, $r->output_video_path)) {
                $deletedCount++;
            }
            $r->update([
                'output_video_path' => null,
                'delete_after_at' => null,
            ]);
        }

        // 3. Sapu bersih file yatim > N hari di folder khusus social_videos/
        $orphanDays = max(1, (int) $this->option('orphan-days'));
        $cutoff = now()->subDays($orphanDays)->timestamp;

        if ($disk->exists('social_videos')) {
            foreach ($disk->allFiles('social_videos') as $file) {
                try {
                    if ($disk->lastModified($file) < $cutoff) {
                        if ($this->safeDeleteStagingVideo($disk, $file)) {
                            $deletedCount++;
                        }
                    }
                } catch (\Throwable) {
                }
            }
        }

        if ($deletedCount > 0) {
            Log::info("[CleanupSocialVideos] Berhasil menghapus {$deletedCount} file video staging medsos.");
        }
        $this->info("Cleanup selesai. Dihapus: {$deletedCount} file video staging.");

        return self::SUCCESS;
    }

    private function safeDeleteStagingVideo($disk, string $path): bool
    {
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        if (! str_starts_with($normalized, 'social_videos/') || str_contains($normalized, '..')) {
            return false;
        }
        if ($disk->exists($normalized)) {
            return (bool) $disk->delete($normalized);
        }

        return false;
    }
}
