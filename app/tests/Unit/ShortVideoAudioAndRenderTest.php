<?php

namespace Tests\Unit;

use App\Services\Media\ShortVideoAudioService;
use Tests\TestCase;

class ShortVideoAudioAndRenderTest extends TestCase
{
    public function test_audio_mux_command_supports_offset_ducking_clip_audio_fade_and_loudnorm(): void
    {
        $vid = tempnam(sys_get_temp_dir(), 'v_');
        $bgm = tempnam(sys_get_temp_dir(), 'b_');
        $vo = tempnam(sys_get_temp_dir(), 'o_');
        file_put_contents($vid, 'x');
        file_put_contents($bgm, 'x');
        file_put_contents($vo, 'x');

        try {
            $svc = new ShortVideoAudioService;
            $cmd = $svc->buildFinalMuxCommand(
                $vid,
                '/tmp/out.mp4',
                20.0,
                [
                    'bgm_start_offset_sec' => 15.0,
                    'bgm_volume_db' => -16.0,
                    'voice_speed' => 1.05,
                    'clip_audio_mode' => 'ambient',
                    'fade_out_sec' => 1.5,
                    'ducking' => true,
                    'target_lufs' => -16.0,
                ],
                $bgm,
                $vo,
                null,
                true
            );

            $this->assertSame('nice', $cmd[0]);
            $this->assertSame('ffmpeg', $cmd[3]);
            $this->assertContains('-ss', $cmd);
            $this->assertContains('15.00', $cmd);
            $this->assertContains('+faststart', $cmd);

            $fcIdx = array_search('-filter_complex', $cmd, true);
            $this->assertNotFalse($fcIdx);
            $fc = $cmd[$fcIdx + 1];

            $this->assertStringContainsString('sidechaincompress', $fc);
            $this->assertStringContainsString('loudnorm=I=-16.0', $fc);
            $this->assertStringContainsString('afade=t=out:st=18.5:d=1.5', $fc);
            $this->assertStringContainsString('volume=0.15[clipa]', $fc);
            $this->assertStringContainsString('atempo=1.05', $fc);
        } finally {
            @unlink($vid);
            @unlink($bgm);
            @unlink($vo);
        }
    }

    public function test_audio_mux_command_without_audio_maps_an(): void
    {
        $vid = tempnam(sys_get_temp_dir(), 'v_');
        file_put_contents($vid, 'x');

        try {
            $svc = new ShortVideoAudioService;
            $cmd = $svc->buildFinalMuxCommand($vid, '/tmp/out.mp4', 10.0, []);
            $this->assertContains('-an', $cmd);
            $this->assertContains('+faststart', $cmd);
        } finally {
            @unlink($vid);
        }
    }
}
