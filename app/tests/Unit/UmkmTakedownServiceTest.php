<?php

namespace Tests\Unit;

use App\Services\SocialMedia\MetaGraphService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UmkmTakedownServiceTest extends TestCase
{
    public function test_meta_delete_facebook_post_rejects_invalid_id(): void
    {
        $svc = new MetaGraphService;
        $res = $svc->deleteFacebookPost('12345', 'tok', '../evil?foo=1');
        $this->assertFalse($res['success']);
    }

    public function test_meta_graph_version_defaults_to_v27_and_respects_config(): void
    {
        $defaultSvc = new MetaGraphService;
        $this->assertSame('v27.0', $defaultSvc->getGraphVersion());

        config()->set('services.meta.graph_version', 'v28.0');
        $customSvc = new MetaGraphService;
        $this->assertSame('v28.0', $customSvc->getGraphVersion());

        config()->set('services.meta.graph_version', 'invalid-version');
        $fallbackSvc = new MetaGraphService;
        $this->assertSame('v27.0', $fallbackSvc->getGraphVersion());

        config()->set('services.meta.graph_version', 'v27.0');
    }

    public function test_meta_delete_facebook_post_succeeds_via_graph_api(): void
    {
        Http::fake([
            'https://graph.facebook.com/v27.0/12345*' => Http::response(['access_token' => 'page_tok'], 200),
            'https://graph.facebook.com/v27.0/12345_999*' => Http::response(['success' => true], 200),
        ]);

        $svc = new MetaGraphService;
        $res = $svc->deleteFacebookPost('12345', 'sys_tok', '12345_999');
        $this->assertTrue($res['success']);
    }

    public function test_meta_delete_instagram_media_signals_permission_denied_for_manual_fallback(): void
    {
        Http::fake([
            'https://graph.facebook.com/v27.0/178999*' => Http::response([
                'error' => ['code' => 200, 'message' => 'Missing instagram_manage_contents permission'],
            ], 403),
        ]);

        $svc = new MetaGraphService;
        $res = $svc->deleteInstagramMedia('17841', 'sys_tok', '178999');
        $this->assertFalse($res['success']);
        $this->assertTrue($res['permission_denied']);
        $this->assertStringContainsString('instagram_manage_contents', $res['message']);
    }

    public function test_meta_delete_instagram_media_succeeds_when_permitted(): void
    {
        Http::fake([
            'https://graph.facebook.com/v27.0/178999*' => Http::response(['success' => true], 200),
        ]);

        $svc = new MetaGraphService;
        $res = $svc->deleteInstagramMedia('17841', 'sys_tok', '178999');
        $this->assertTrue($res['success']);
    }
}
