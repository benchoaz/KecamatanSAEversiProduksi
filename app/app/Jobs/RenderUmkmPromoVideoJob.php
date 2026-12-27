<?php

namespace App\Jobs;

use App\Models\UmkmBlastCampaign;
use App\Services\UmkmVideoOverlayService;
use App\Services\UmkmVideoRenderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RenderUmkmPromoVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(
        public int $campaignId
    ) {
        $this->onQueue((string) config('umkm_prompt.video_studio.queue_name', 'video_render'));
    }

    public function handle(
        UmkmVideoOverlayService $overlayService,
        UmkmVideoRenderService $renderService
    ): void {
        $campaign = UmkmBlastCampaign::find($this->campaignId);
        if (! $campaign) {
            return;
        }

        $tempDir = storage_path('app/tmp_video_render/camp_'.$this->campaignId.'_'.Str::random(6));

        try {
            Cache::lock('umkm_video_render_slot', 180)->block(120, function () use ($campaign, $overlayService, $renderService, $tempDir) {
                $campaign->refresh();
                $caps = is_array($campaign->captions) ? $campaign->captions : [];
                $studio = is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [];

                $rawRel = (string) ($studio['raw_video_path'] ?? $campaign->social_video_path ?? '');
                if ($rawRel === '' || str_contains($rawRel, '..') || ! Storage::disk('public')->exists($rawRel)) {
                    $this->markFailed($campaign, 'Video mentah tidak ditemukan. Unggah video terlebih dahulu.');

                    return;
                }

                $studio['render_status'] = 'processing';
                $studio['render_error'] = null;
                $caps['_video_studio'] = $studio;
                $campaign->update(['captions' => $caps]);

                $rawAbs = Storage::disk('public')->path($rawRel);
                $voRel = (string) ($studio['vo_audio_path'] ?? '');
                $voAbs = ($voRel !== '' && ! str_contains($voRel, '..') && Storage::disk('public')->exists($voRel))
                    ? Storage::disk('public')->path($voRel)
                    : null;

                $overlays = $overlayService->generateOverlayPngs([
                    'hook' => (string) ($studio['hook_text'] ?? ''),
                    'info' => (string) ($studio['info_text'] ?? ''),
                    'cta' => (string) ($studio['cta_text'] ?? ''),
                ], (string) ($studio['text_style'] ?? 'besuk_emerald'), $tempDir);

                Storage::disk('public')->makeDirectory('social_videos/rendered');
                $outRel = 'social_videos/rendered/camp_'.$campaign->id.'_'.now()->format('YmdHis').'.mp4';
                $outAbs = Storage::disk('public')->path($outRel);

                $res = $renderService->render($rawAbs, $voAbs, $overlays, $outAbs);
                if (! ($res['success'] ?? false)) {
                    $this->markFailed($campaign, (string) ($res['error'] ?? 'Render video gagal.'));

                    return;
                }

                // Clean previous rendered video (but keep raw_video_path so operator can re-render if needed)
                $prevSocial = (string) ($campaign->social_video_path ?? '');
                if ($prevSocial !== '' && $prevSocial !== $rawRel && str_starts_with($prevSocial, 'social_videos/rendered/')) {
                    Storage::disk('public')->delete($prevSocial);
                }

                $studio['render_status'] = 'ready';
                $studio['render_error'] = null;
                $studio['rendered_at'] = now()->toIso8601String();
                $studio['duration_sec'] = $res['duration'] ?? null;
                $studio['size_bytes'] = $res['size_bytes'] ?? null;
                $caps['_video_studio'] = $studio;

                $campaign->update([
                    'social_video_path' => $outRel,
                    'social_video_delete_at' => null,
                    'captions' => $caps,
                ]);
            });
        } catch (LockTimeoutException $e) {
            $this->markFailed($campaign, 'Antrean render sedang sibuk. Silakan klik Render ulang beberapa saat lagi.');
        } catch (\Throwable $e) {
            Log::error('[RenderUmkmPromoVideoJob] Exception', ['campaign_id' => $this->campaignId, 'error' => $e->getMessage()]);
            $this->markFailed($campaign, 'Terjadi kesalahan saat merender video: '.Str::limit($e->getMessage(), 200));
        } finally {
            $this->cleanupTempDir($tempDir);
        }
    }

    protected function markFailed(UmkmBlastCampaign $campaign, string $error): void
    {
        $campaign->refresh();
        $caps = is_array($campaign->captions) ? $campaign->captions : [];
        $studio = is_array($caps['_video_studio'] ?? null) ? $caps['_video_studio'] : [];
        $studio['render_status'] = 'failed';
        $studio['render_error'] = Str::limit($error, 300);
        $caps['_video_studio'] = $studio;
        $campaign->update(['captions' => $caps]);
    }

    protected function cleanupTempDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (glob($dir.'/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        @rmdir($dir);
    }
}
