<?php

namespace Tests\Unit;

use App\Models\NewsDistributionTarget;
use App\Models\SocialMediaAccount;
use App\Services\WhatsApp\WaTargetSelectorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaTargetSelectorServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_parses_target_commands_accurately(): void
    {
        $svc = new WaTargetSelectorService;

        $tt = $svc->parseTargetCommand('TARGET TIKTOK');
        $this->assertNotNull($tt);
        $this->assertFalse($tt['web']);
        $this->assertSame(['tiktok'], $tt['platforms']);

        $fbIg = $svc->parseTargetCommand('target fb ig');
        $this->assertNotNull($fbIg);
        $this->assertFalse($fbIg['web']);
        $this->assertSame(['facebook', 'instagram'], $fbIg['platforms']);

        $ttWeb = $svc->parseTargetCommand('TARGET TIKTOK WEB');
        $this->assertNotNull($ttWeb);
        $this->assertTrue($ttWeb['web']);
        $this->assertSame(['tiktok'], $ttWeb['platforms']);

        $web = $svc->parseTargetCommand('TARGET WEB');
        $this->assertNotNull($web);
        $this->assertTrue($web['web']);
        $this->assertSame([], $web['platforms']);

        $medsos = $svc->parseTargetCommand('TARGET MEDSOS');
        $this->assertNotNull($medsos);
        $this->assertFalse($medsos['web']);
        $this->assertTrue($medsos['all_social']);

        $semua = $svc->parseTargetCommand('TARGET SEMUA');
        $this->assertNotNull($semua);
        $this->assertTrue($semua['web']);
        $this->assertTrue($semua['all_social']);

        $this->assertNull($svc->parseTargetCommand('TARGET INVALIDXYZ'));
    }

    public function test_parses_publish_shortcuts_with_optional_pin(): void
    {
        $svc = new WaTargetSelectorService;

        $ttOnly = $svc->parsePublishShortcut('TERBIT TIKTOK SAJA');
        $this->assertNotNull($ttOnly);
        $this->assertTrue($ttOnly['override']);
        $this->assertSame('', $ttOnly['pin']);
        $this->assertFalse($ttOnly['spec']['web']);
        $this->assertSame(['tiktok'], $ttOnly['spec']['platforms']);

        $ttPin = $svc->parsePublishShortcut('TERBIT TIKTOK SAJA 123456');
        $this->assertNotNull($ttPin);
        $this->assertTrue($ttPin['override']);
        $this->assertSame('123456', $ttPin['pin']);
        $this->assertSame(['tiktok'], $ttPin['spec']['platforms']);

        $igOnly = $svc->parsePublishShortcut('TERBIT IG SAJA');
        $this->assertNotNull($igOnly);
        $this->assertSame(['instagram'], $igOnly['spec']['platforms']);

        $webOnly = $svc->parsePublishShortcut('TERBIT WEB SAJA');
        $this->assertNotNull($webOnly);
        $this->assertTrue($webOnly['spec']['web']);
        $this->assertSame([], $webOnly['spec']['platforms']);

        $std = $svc->parsePublishShortcut('YA 654321');
        $this->assertNotNull($std);
        $this->assertFalse($std['override']);
        $this->assertSame('654321', $std['pin']);

        $pack = $svc->parsePublishShortcut('PAKET WA');
        $this->assertNotNull($pack);
        $this->assertTrue($pack['manual_pack']);
    }

    public function test_resolve_news_targets_isolates_tiktok_only_without_web(): void
    {
        $fb = SocialMediaAccount::create(['platform' => 'facebook', 'account_name' => 'FB Test', 'is_active' => true]);
        $ig = SocialMediaAccount::create(['platform' => 'instagram', 'account_name' => 'IG Test', 'is_active' => true]);
        $tt = SocialMediaAccount::create(['platform' => 'tiktok', 'account_name' => 'TT Test', 'is_active' => true]);
        $web = NewsDistributionTarget::create([
            'name' => 'Portal Eksternal',
            'slug' => 'portal-eksternal',
            'base_url' => 'https://example.go.id',
            'adapter_type' => NewsDistributionTarget::ADAPTER_CUSTOM_WEBHOOK,
            'is_active' => true,
            'is_default_selected' => true,
        ]);

        $svc = new WaTargetSelectorService;
        $spec = $svc->parseTargetCommand('TARGET TIKTOK');
        $resolved = $svc->resolveNewsTargets($spec);

        $this->assertFalse($resolved['publish_internal_web']);
        $this->assertSame([], $resolved['website_ids']);
        $this->assertSame([$tt->id], $resolved['social_ids']);
        $this->assertSame(['tiktok'], $resolved['platforms']);
        $this->assertStringContainsString('TIKTOK saja', $resolved['summary_label']);

        $resolvedWeb = $svc->resolveNewsTargets($svc->parseTargetCommand('TARGET TIKTOK WEB'));
        $this->assertTrue($resolvedWeb['publish_internal_web']);
        $this->assertSame([$web->id], $resolvedWeb['website_ids']);
        $this->assertSame([$tt->id], $resolvedWeb['social_ids']);

        $umkm = $svc->resolveUmkmPlatforms($svc->parseTargetCommand('TARGET IG'));
        $this->assertSame(['instagram'], $umkm['platforms']);
        $this->assertNotEmpty($fb->id);
        $this->assertNotEmpty($ig->id);
    }
}
