<?php

namespace App\Actions\SocialMedia;

use App\Jobs\RenderShortVideoJob;
use App\Models\Berita;
use App\Models\SocialVideoRender;
use App\Models\UmkmBlastCampaign;
use App\Services\Media\ShortVideoSubtitleService;
use App\Services\Media\ShortVideoTimelineBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * Validasi input Studio Video, susun kontrak `timeline.json`, buat record state machine,
 * lalu kirim RenderShortVideoJob ke queue `video_render`.
 */
class QueueShortVideoRenderAction
{
    public function __construct(
        protected ShortVideoTimelineBuilder $timelineBuilder,
        protected ShortVideoSubtitleService $subtitleService
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function execute(Model $renderable, array $payload, ?int $requestedBy = null): SocialVideoRender
    {
        if (! $renderable instanceof Berita && ! $renderable instanceof UmkmBlastCampaign) {
            throw new \InvalidArgumentException('Entitas render tidak didukung.');
        }

        // Bangun cues subtitle otomatis bila Mode B & naskah VO diberikan tanpa cues eksplisit
        if (($payload['mode'] ?? '') === ShortVideoTimelineBuilder::MODE_EDITORIAL_VO
            && empty($payload['captions'])
            && ! empty($payload['vo_script'])) {
            $estDur = max(6.0, (float) ($payload['audio']['voice_duration_sec'] ?? 15.0));
            $payload['captions'] = $this->subtitleService->buildCuesFromScript((string) $payload['vo_script'], $estDur);
        }

        $timeline = $this->timelineBuilder->build($payload);

        $render = SocialVideoRender::create([
            'renderable_type' => $renderable::class,
            'renderable_id' => $renderable->getKey(),
            'mode' => $timeline['mode'],
            'status' => SocialVideoRender::STATUS_QUEUED,
            'timeline_json' => $timeline,
            'bgm_preset' => $payload['bgm_preset'] ?? null,
            'audio_track_id' => $timeline['audio']['bgm_track_id'] ?? null,
            'voice_source' => $timeline['audio']['voice_source'] ?? 'none',
            'voice_profile_id' => $timeline['audio']['voice_profile_id'] ?? null,
            'requested_by' => $requestedBy,
        ]);

        RenderShortVideoJob::dispatch($render->id);

        return $render;
    }
}
