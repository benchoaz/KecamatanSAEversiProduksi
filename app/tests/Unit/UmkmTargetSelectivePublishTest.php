<?php

namespace Tests\Unit;

use App\Models\SocialMediaAccount;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmBlastTarget;
use App\Services\UmkmBlastingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UmkmTargetSelectivePublishTest extends TestCase
{
    use RefreshDatabase;

    public function test_publish_campaign_now_respects_campaign_targets_and_only_platforms_override(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('umkm_blasts/test/poster.jpg', $this->makeTinyJpeg());

        SocialMediaAccount::create([
            'platform' => 'facebook',
            'account_name' => 'FB Page Test',
            'external_account_id' => '111222333',
            'access_token' => 'fb-token',
            'is_active' => true,
        ]);
        SocialMediaAccount::create([
            'platform' => 'instagram',
            'account_name' => '@ig_test',
            'external_account_id' => '444555666',
            'access_token' => 'ig-token',
            'is_active' => true,
        ]);
        SocialMediaAccount::create([
            'platform' => 'tiktok',
            'account_name' => '@tt_test',
            'external_account_id' => 'tt_test',
            'access_token' => 'tt-token',
            'token_expires_at' => now()->addHours(2),
            'is_active' => true,
        ]);

        $umkm = Umkm::create([
            'nama_usaha' => 'Kerupuk Udang Uji',
            'nama_pemilik' => 'Ibu Uji',
            'no_wa' => '6281234567890',
            'desa' => 'Bago',
            'jenis_usaha' => 'Kuliner',
            'status' => Umkm::STATUS_AKTIF,
            'source' => Umkm::SOURCE_SELF,
            'allow_social_promo' => true,
        ]);
        $product = $umkm->products()->create([
            'nama_produk' => 'Kerupuk Udang',
            'harga' => 15000,
            'is_available' => true,
        ]);
        $this->assertNotContains('umkm_id', $product->getFillable());
        $this->assertSame($umkm->id, $product->umkm_id);
        $campaign = UmkmBlastCampaign::create([
            'umkm_id' => $umkm->id,
            'umkm_product_id' => $product->id,
            'title' => 'Kerupuk Udang — Kerupuk Udang Uji',
            'status' => 'draft',
            'poster_square_path' => 'umkm_blasts/test/poster.jpg',
            'poster_vertical_path' => 'umkm_blasts/test/poster.jpg',
            'captions' => [
                'facebook' => 'Caption FB',
                'instagram' => 'Caption IG',
                'tiktok' => 'Caption TT #KerupukUdang',
            ],
        ]);
        UmkmBlastTarget::create([
            'campaign_id' => $campaign->id,
            'platform' => 'tiktok',
            'mode' => 'manual_pack',
            'status' => 'pending',
        ]);

        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/content/init/' => Http::response([
                'data' => ['publish_id' => 'tt_pub_99'],
                'error' => ['code' => 'ok', 'message' => ''],
            ], 200),
            'https://graph.facebook.com/*' => Http::response(['id' => 'meta_1', 'post_id' => 'meta_post_1'], 200),
        ]);

        $svc = app(UmkmBlastingService::class);
        $res = $svc->publishCampaignNow($campaign->fresh(['umkm', 'product', 'targets']));

        $this->assertTrue($res['success']);
        $this->assertSame(['TikTok Inbox'], $res['published']);

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'open.tiktokapis.com'));
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'graph.facebook.com'));

        // Explicit override to Instagram only calls Instagram container + publish (never TikTok/FB)
        Http::fake([
            'https://graph.facebook.com/v21.0/444555666/media' => Http::response(['id' => 'ig_c_1'], 200),
            'https://graph.facebook.com/v21.0/444555666/media_publish' => Http::response(['id' => 'ig_m_1'], 200),
            'https://graph.facebook.com/v21.0/ig_m_1*' => Http::response(['permalink' => 'https://www.instagram.com/p/test/'], 200),
        ]);
        $resIg = $svc->publishCampaignNow($campaign->fresh(['umkm', 'product', 'targets']), null, ['instagram']);
        $this->assertTrue($resIg['success']);
        $this->assertSame(['Instagram'], $resIg['published']);
    }

    private function makeTinyJpeg(): string
    {
        $img = imagecreatetruecolor(16, 16);
        imagefilledrectangle($img, 0, 0, 16, 16, imagecolorallocate($img, 15, 92, 77));
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
