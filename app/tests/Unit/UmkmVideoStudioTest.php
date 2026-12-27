<?php

namespace Tests\Unit;

use App\Services\UmkmVideoOverlayService;
use App\Services\UmkmVideoRenderService;
use App\Services\UmkmVoiceOverService;
use Tests\TestCase;

class UmkmVideoStudioTest extends TestCase
{
    public function test_pcm16_mono_to_wav_produces_valid_riff_wave_header(): void
    {
        $svc = new UmkmVoiceOverService;
        $pcm = str_repeat("\x00\x01", 2400); // 4800 bytes = 0.1s at 24kHz 16-bit mono
        $wav = $svc->pcm16MonoToWav($pcm, 24000);

        $this->assertSame('RIFF', substr($wav, 0, 4));
        $this->assertSame('WAVE', substr($wav, 8, 4));
        $this->assertSame('data', substr($wav, 36, 4));
        $this->assertSame(44 + strlen($pcm), strlen($wav));
    }

    public function test_overlay_service_generates_three_720x1280_transparent_pngs(): void
    {
        $tmpDir = sys_get_temp_dir().'/besuk_overlay_test_'.uniqid();
        $svc = new UmkmVideoOverlayService;

        try {
            $res = $svc->generateOverlayPngs([
                'hook' => "Cangkarok 'Bu Sri': 100% Renyah!",
                'info' => 'Rp 15.000 · Desa Alaskandang',
                'cta' => 'Pesan WA — Klik Link di Bio',
            ], 'besuk_emerald', $tmpDir);

            foreach (['hook', 'info', 'cta'] as $slot) {
                $this->assertNotNull($res[$slot]);
                $this->assertFileExists($res[$slot]);
                $dim = getimagesize($res[$slot]);
                $this->assertSame(720, $dim[0]);
                $this->assertSame(1280, $dim[1]);
                $this->assertSame(IMAGETYPE_PNG, $dim[2]);
            }
        } finally {
            foreach (glob($tmpDir.'/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmpDir);
        }
    }

    public function test_ffmpeg_command_uses_vps_guardrails_auto_ducking_and_tpad(): void
    {
        $tmpVideo = tempnam(sys_get_temp_dir(), 'vid_');
        $tmpAudio = tempnam(sys_get_temp_dir(), 'aud_');
        $tmpHook = tempnam(sys_get_temp_dir(), 'ovh_');
        file_put_contents($tmpVideo, 'fake');
        file_put_contents($tmpAudio, 'fake');
        file_put_contents($tmpHook, 'fake');

        try {
            $svc = new UmkmVideoRenderService;
            $cmd = $svc->buildCommand($tmpVideo, $tmpAudio, ['hook' => $tmpHook, 'info' => null, 'cta' => null], '/tmp/out.mp4', [
                'video_duration' => 5.0,
                'video_has_audio' => true,
                'vo_duration' => 6.4,
            ]);

            $this->assertSame('nice', $cmd[0]);
            $this->assertSame('15', $cmd[2]);
            $this->assertSame('ffmpeg', $cmd[3]);
            $this->assertContains('-threads', $cmd);
            $this->assertContains('ultrafast', $cmd);
            $this->assertContains('+faststart', $cmd);

            $fcIdx = array_search('-filter_complex', $cmd, true);
            $this->assertNotFalse($fcIdx);
            $fc = $cmd[$fcIdx + 1];

            $this->assertStringContainsString('tpad=stop_mode=clone', $fc);
            $this->assertStringContainsString('volume=0.22', $fc);
            $this->assertStringContainsString('amix=inputs=2', $fc);
            $this->assertStringContainsString('overlay=0:0:enable=', $fc);
        } finally {
            @unlink($tmpVideo);
            @unlink($tmpAudio);
            @unlink($tmpHook);
        }
    }

    public function test_ffmpeg_command_handles_video_without_audio_cleanly(): void
    {
        $tmpVideo = tempnam(sys_get_temp_dir(), 'vid_');
        $tmpAudio = tempnam(sys_get_temp_dir(), 'aud_');
        file_put_contents($tmpVideo, 'fake');
        file_put_contents($tmpAudio, 'fake');

        try {
            $svc = new UmkmVideoRenderService;
            $cmd = $svc->buildCommand($tmpVideo, $tmpAudio, ['hook' => null, 'info' => null, 'cta' => null], '/tmp/out.mp4', [
                'video_duration' => 10.0,
                'video_has_audio' => false,
                'vo_duration' => 8.0,
            ]);

            $fcIdx = array_search('-filter_complex', $cmd, true);
            $fc = $cmd[$fcIdx + 1];
            $this->assertStringNotContainsString('amix', $fc);
            $this->assertContains('[voa]', $cmd);
        } finally {
            @unlink($tmpVideo);
            @unlink($tmpAudio);
        }
    }

    public function test_prompt_generator_accepts_temporary_manual_reference_photo(): void
    {
        $tmpImg = sys_get_temp_dir().'/manual_ref_'.uniqid().'.png';
        $im = imagecreatetruecolor(600, 600);
        imagepng($im, $tmpImg);
        imagedestroy($im);

        try {
            $umkm = new \App\Models\Umkm(['nama_usaha' => 'Dapur Bu Siti', 'jenis_usaha' => 'kuliner']);
            $product = new \App\Models\UmkmProduct(['nama_produk' => 'Keripik Tempe']);
            $svc = app(\App\Services\UmkmPromptGeneratorService::class);
            $res = $svc->generate([
                'media_type' => 'image',
                'engine' => 'nano_banana',
                'manual_photo_abs' => $tmpImg,
                'refine_with_ai' => false,
            ], $umkm, $product);

            $this->assertNotNull($res['reference_image']);
            $this->assertSame(600, $res['reference_image']['width']);
            $this->assertStringContainsString('Input Manual', (string) $res['reference_image']['source']);
        } finally {
            @unlink($tmpImg);
        }
    }

    public function test_promo_poster_price_style_outputs_edit_section_and_safe_zone(): void
    {
        $umkm = new \App\Models\Umkm(['nama_usaha' => 'Bakso Bening Wirya', 'jenis_usaha' => 'kuliner', 'desa' => 'Bago']);
        $product = new \App\Models\UmkmProduct(['nama_produk' => 'Bakso Bening', 'harga' => 22000]);
        $svc = app(\App\Services\UmkmPromptGeneratorService::class);
        $res = $svc->generate([
            'media_type' => 'image',
            'engine' => 'nano_banana',
            'aspect_ratio' => '4:5',
            'style' => 'promo_poster_price',
            'refine_with_ai' => false,
        ], $umkm, $product);

        $prompt = $res['variants'][0]['prompt'] ?? '';
        $this->assertStringContainsString('EDIT SECTION', $prompt);
        $this->assertStringContainsString('PRODUCT: [Bakso Bening]', $prompt);
        $this->assertStringContainsString('PRICE:', $prompt);
        $this->assertStringContainsString('TYPOGRAPHY', $prompt);
    }
}
