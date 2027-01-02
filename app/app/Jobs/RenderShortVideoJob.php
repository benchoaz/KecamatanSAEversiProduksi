<?php

namespace App\Jobs;

use App\Actions\SocialMedia\SendVideoPreviewToWaAction;
use App\Models\Berita;
use App\Models\SocialVideoRender;
use App\Models\SocialVoiceProfile;
use App\Models\UmkmBlastCampaign;
use App\Services\Media\DynamicVoiceOverService;
use App\Services\Media\ShortVideoRenderEngine;
use App\Services\Media\ShortVideoSubtitleService;
use App\Services\Media\VideoReleaseGuard;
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

/**
 * Job render Short-Video terpadu (Mode A/B/C) pada queue `video_render`
 * (terisolasi di container kecamatan-video-worker 448 MiB).
 */
class RenderShortVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(
        public int $renderId
    ) {
        $this->onQueue((string) config('social_video.queue_name', 'video_render'));
    }

    public function handle(
        ShortVideoRenderEngine $engine,
        VideoReleaseGuard $guard,
        SendVideoPreviewToWaAction $waPreview,
        DynamicVoiceOverService $voService,
        ShortVideoSubtitleService $subtitleService
    ): void {
        $render = SocialVideoRender::find($this->renderId);
        if (! $render) {
            return;
        }

        $tempDir = storage_path('app/tmp_video_render/svr_'.$render->id.'_'.Str::random(6));

        try {
            Cache::lock('social_video_render_slot', 180)->block(120, function () use ($render, $engine, $guard, $waPreview, $voService, $subtitleService, $tempDir) {
                $render->update([
                    'status' => SocialVideoRender::STATUS_RENDERING,
                    'started_at' => now(),
                    'error_message' => null,
                ]);

                $timeline = is_array($render->timeline_json) ? $render->timeline_json : [];

                if (($timeline['audio']['voice_source'] ?? '') === 'gemini_tts'
                    && empty($timeline['audio']['voice_path'])
                    && ! empty($timeline['meta']['vo_script'])) {
                    $vp = ! empty($timeline['audio']['voice_profile_id'])
                        ? SocialVoiceProfile::find((int) $timeline['audio']['voice_profile_id'])
                        : null;
                    $scope = $render->renderable_type === Berita::class ? 'berita' : 'umkm';
                    $voRes = $voService->synthesizeWithProfile(
                        (string) $timeline['meta']['vo_script'],
                        $vp,
                        $scope,
                        (int) $render->renderable_id
                    );
                    if ($voRes['success'] ?? false) {
                        $timeline['audio']['voice_path'] = $voRes['path'];
                        if (($timeline['mode'] ?? '') === 'editorial_vo' && empty($timeline['captions'])) {
                            $estDur = max(6.0, (float) ($voRes['duration_est'] ?? 15.0));
                            $timeline['captions'] = $subtitleService->buildCuesFromScript((string) $timeline['meta']['vo_script'], $estDur);
                        }
                        $render->update(['timeline_json' => $timeline]);
                    }
                }

                Storage::disk('public')->makeDirectory('social_videos/renders');
                $outRel = 'social_videos/renders/svr_'.$render->id.'_'.now()->format('YmdHis').'.mp4';
                $outAbs = Storage::disk('public')->path($outRel);

                $res = $engine->renderFromTimeline($timeline, $outAbs, $tempDir);
                if (! ($res['success'] ?? false)) {
                    $render->update([
                        'status' => SocialVideoRender::STATUS_FAILED,
                        'error_message' => Str::limit((string) ($res['error'] ?? 'Render gagal.'), 400),
                        'completed_at' => now(),
                    ]);

                    return;
                }

                $check = $guard->verify($outAbs, runFullDecode: true);
                if (! ($check['ok'] ?? false)) {
                    @unlink($outAbs);
                    $render->update([
                        'status' => SocialVideoRender::STATUS_FAILED,
                        'faststart_verified' => (bool) ($check['faststart'] ?? false),
                        'error_message' => 'Release Guard menolak output: '.implode('; ', (array) ($check['errors'] ?? [])),
                        'completed_at' => now(),
                    ]);

                    return;
                }

                $coverRel = 'social_videos/renders/covers/svr_'.$render->id.'.jpg';
                $coverAbs = Storage::disk('public')->path($coverRel);
                $hasCover = $guard->extractCover($outAbs, $coverAbs);

                $render->update([
                    'status' => SocialVideoRender::STATUS_READY,
                    'output_video_path' => $outRel,
                    'cover_image_path' => $hasCover ? $coverRel : null,
                    'duration_sec' => $check['duration_sec'] ?: ($res['duration_sec'] ?? null),
                    'size_bytes' => $check['size_bytes'] ?: ($res['size_bytes'] ?? null),
                    'faststart_verified' => true,
                    'completed_at' => now(),
                    'error_message' => null,
                ]);

                // Tautkan otomatis ke model induk agar langsung siap tayang FB/IG/TikTok
                $renderable = $render->renderable;
                if ($renderable instanceof Berita || $renderable instanceof UmkmBlastCampaign) {
                    $renderable->update([
                        'social_video_path' => $outRel,
                        'social_video_delete_at' => null,
                    ]);
                }

                // Kirim balik otomatis bila dipicu dari WhatsApp (akan diaktifkan penuh di Fase 2 WaSocialVideoFlow)
                $waPhone = trim((string) ($timeline['meta']['requested_wa_phone'] ?? ''));
                if ($waPhone !== '') {
                    $waPreview->execute($render->fresh(), $waPhone);
                }
            });
        } catch (LockTimeoutException) {
            $render->update([
                'status' => SocialVideoRender::STATUS_FAILED,
                'error_message' => 'Antrean render video sedang sibuk. Silakan coba beberapa saat lagi.',
                'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('[RenderShortVideoJob] Exception', ['render_id' => $this->renderId, 'error' => $e->getMessage()]);
            $render->update([
                'status' => SocialVideoRender::STATUS_FAILED,
                'error_message' => Str::limit($e->getMessage(), 400),
                'completed_at' => now(),
            ]);
        } finally {
            $this->cleanupDir($tempDir);
        }
    }

    protected function cleanupDir(string $dir): void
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
