<?php

namespace Tests\Unit;

use App\Services\Media\ShortVideoTimelineBuilder;
use InvalidArgumentException;
use Tests\TestCase;

class ShortVideoTimelineBuilderTest extends TestCase
{
    public function test_builds_mode_a_montage_with_hybrid_media_and_dynamic_audio(): void
    {
        $tb = new ShortVideoTimelineBuilder;
        $slides = [];
        for ($i = 1; $i <= 8; $i++) {
            $slides[] = ['kind' => 'image', 'path' => "berita/gallery/foto_{$i}.jpg", 'orientation' => $i % 2 === 0 ? 'landscape' : 'portrait'];
        }
        $slides[] = ['kind' => 'video', 'path' => 'social_videos/clips/klip_1.mp4'];

        $timeline = $tb->build([
            'mode' => ShortVideoTimelineBuilder::MODE_MONTAGE_BEAT,
            'slides' => $slides,
            'audio' => [
                'bgm_track_id' => 7,
                'bgm_path' => 'social_audio/bgm/lagu.mp3',
                'bgm_start_offset_sec' => 12.5,
                'bgm_volume_db' => -14.0,
                'clip_audio_mode' => 'ambient',
                'fade_out_sec' => 2.0,
                'voice_source' => 'none',
            ],
        ]);

        $this->assertSame('montage_beat', $timeline['mode']);
        $this->assertCount(9, $timeline['slides']);
        $this->assertSame(7, $timeline['audio']['bgm_track_id']);
        $this->assertSame(12.5, $timeline['audio']['bgm_start_offset_sec']);
        $this->assertSame('ambient', $timeline['audio']['clip_audio_mode']);
        $this->assertSame(2.0, $timeline['audio']['fade_out_sec']);
        $this->assertSame(1.5, $timeline['output']['intro_duration_sec']);
        $this->assertSame(1.6, $timeline['output']['teaser_duration_sec']);
        $this->assertSame(3.0, $timeline['output']['closing_duration_sec']);
    }

    public function test_rejects_path_traversal_in_media_or_audio(): void
    {
        $tb = new ShortVideoTimelineBuilder;
        $this->expectException(InvalidArgumentException::class);

        $tb->build([
            'mode' => 'montage_beat',
            'slides' => [['kind' => 'image', 'path' => '../../.env']],
        ]);
    }

    public function test_mode_b_scales_slide_duration_to_vo_master_clock(): void
    {
        $tb = new ShortVideoTimelineBuilder;
        $timeline = $tb->build([
            'mode' => ShortVideoTimelineBuilder::MODE_EDITORIAL_VO,
            'slides' => [
                ['kind' => 'image', 'path' => 'a.jpg'],
                ['kind' => 'image', 'path' => 'b.jpg'],
                ['kind' => 'image', 'path' => 'c.jpg'],
            ],
            'audio' => [
                'voice_source' => 'gemini_tts',
                'voice_path' => 'social_videos/vo/v.wav',
                'voice_duration_sec' => 14.4,
            ],
        ]);

        $totalSlideDur = array_sum(array_column($timeline['slides'], 'duration_sec'));
        $this->assertEqualsWithDelta(15.0, $totalSlideDur, 0.3);
        $this->assertSame(0.0, $timeline['output']['intro_duration_sec']);
    }

    public function test_caps_photos_at_12_and_clips_at_2(): void
    {
        $tb = new ShortVideoTimelineBuilder;
        $slides = [];
        for ($i = 1; $i <= 16; $i++) {
            $slides[] = ['kind' => 'image', 'path' => "img_{$i}.jpg"];
        }
        for ($j = 1; $j <= 4; $j++) {
            $slides[] = ['kind' => 'video', 'path' => "vid_{$j}.mp4"];
        }

        $timeline = $tb->build(['mode' => 'montage_beat', 'slides' => $slides]);
        $photos = array_filter($timeline['slides'], fn ($s) => $s['kind'] === 'image');
        $clips = array_filter($timeline['slides'], fn ($s) => $s['kind'] === 'video');

        $this->assertCount(12, $photos);
        $this->assertCount(2, $clips);
    }
}
