<?php

namespace Tests\Unit;

use App\Services\SocialMedia\AttractiveCopyStyleService;
use Tests\TestCase;

class AttractiveCopyStyleServiceTest extends TestCase
{
    public function test_normalizes_styles_with_smart_media_defaults(): void
    {
        $svc = new AttractiveCopyStyleService;

        $this->assertSame('cepat_video', $svc->normalizeStyle(null, 'video'));
        $this->assertSame('atraktif', $svc->normalizeStyle(null, 'single_photo'));
        $this->assertSame('cerita', $svc->normalizeStyle('storytelling', 'single_photo'));
        $this->assertSame('resmi', $svc->normalizeStyle('formal', 'video'));
        $this->assertSame('cepat_video', $svc->normalizeStyle('punchy', 'carousel'));

        $this->assertSame('cerita', $svc->parseStyleCommand('GAYA CERITA'));
        $this->assertSame('cepat_video', $svc->parseStyleCommand('gaya video'));
        $this->assertSame('resmi', $svc->parseStyleCommand('GAYA RESMI'));
        $this->assertNull($svc->parseStyleCommand('GAYA TIDAKADA'));

        $this->assertSame('video', $svc->detectMediaType(true, 3));
        $this->assertSame('carousel', $svc->detectMediaType(false, 2));
        $this->assertSame('single_photo', $svc->detectMediaType(false, 1));
    }

    public function test_news_prompt_guidelines_enforce_hvbc_and_guardrails(): void
    {
        $svc = new AttractiveCopyStyleService;

        $videoGuide = $svc->buildNewsPromptGuidelines('cepat_video', 'video', 'Paiton', true, true);
        $this->assertStringContainsString('H-V-B-C', $videoGuide);
        $this->assertStringContainsString('Zero Fabrication', $videoGuide);
        $this->assertStringContainsString('video_cover_hook', $videoGuide);
        $this->assertStringContainsString('Simak', $videoGuide); // prohibition rule
        $this->assertStringContainsString('#fyp', $videoGuide); // blacklist rule
        $this->assertStringContainsString('khusus media sosial', $videoGuide);

        $hook = $svc->buildDeterministicVideoCoverHook(
            'Pemerintah Kecamatan Paiton Melaksanakan Layanan KTP Keliling di Balai Desa Sumberan untuk Warga',
            'Desa Sumberan'
        );
        $this->assertNotEmpty($hook);
        $this->assertLessThanOrEqual(48, mb_strlen($hook));
    }
}
