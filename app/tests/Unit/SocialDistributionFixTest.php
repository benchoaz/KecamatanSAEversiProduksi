<?php

namespace Tests\Unit;

use App\Models\Berita;
use App\Models\SocialMediaAccount;
use App\Services\SocialMedia\MetaGraphService;
use App\Services\SocialMedia\SocialMediaUrlNormalizer;
use App\Services\SocialMedia\TikTokPostingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SocialDistributionFixTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'app.url' => 'https://kecamatanbesuk.web.id',
            'app.asset_url' => '/',
        ]);
    }

    public function test_normalizer_converts_root_relative_storage_url_when_asset_url_is_slash(): void
    {
        Storage::disk('public')->put('berita/wa/2026/12/sample.jpg', $this->makeTinyJpegBytes());

        $berita = new Berita([
            'judul' => 'Verifikasi Lapangan Kios Pupuk',
            'slug' => 'verifikasi-lapangan-kios-pupuk',
            'thumbnail' => 'berita/wa/2026/12/sample.jpg',
        ]);

        // Reproduce exact production condition where ASSET_URL=/ makes thumbnail_url root-relative
        $this->assertSame('/storage/berita/wa/2026/12/sample.jpg', $berita->thumbnail_url);

        $normalizer = app(SocialMediaUrlNormalizer::class);
        $fbUrls = $normalizer->resolveBeritaImageUrls($berita, 'facebook');
        $igUrls = $normalizer->resolveBeritaImageUrls($berita, 'instagram');
        $ttUrls = $normalizer->resolveBeritaImageUrls($berita, 'tiktok');

        $expected = 'https://kecamatanbesuk.web.id/storage/berita/wa/2026/12/sample.jpg';
        $this->assertSame([$expected], $fbUrls);
        $this->assertSame([$expected], $igUrls);
        $this->assertSame([$expected], $ttUrls);
    }

    public function test_normalizer_includes_gallery_images_and_converts_png_or_webp_to_jpeg(): void
    {
        Storage::disk('public')->put('berita/cover.png', $this->makeTinyPngBytes());
        Storage::disk('public')->put('berita/slide2.jpg', $this->makeTinyJpegBytes());

        $berita = new Berita([
            'judul' => 'Berita Multi Foto',
            'slug' => 'berita-multi-foto',
            'thumbnail' => 'berita/cover.png',
            'gallery_images' => ['berita/slide2.jpg'],
        ]);

        $normalizer = app(SocialMediaUrlNormalizer::class);
        $urls = $normalizer->resolveBeritaImageUrls($berita, 'instagram', true);

        $this->assertCount(2, $urls);
        $this->assertStringStartsWith('https://kecamatanbesuk.web.id/storage/social_jpg/', $urls[0]);
        $this->assertStringEndsWith('.jpg', $urls[0]);
        $this->assertSame('https://kecamatanbesuk.web.id/storage/berita/slide2.jpg', $urls[1]);
    }

    public function test_tiktok_never_receives_unverified_unsplash_fallback_domain(): void
    {
        $berita = new Berita([
            'judul' => 'Pengumuman Tanpa Foto',
            'slug' => 'pengumuman-tanpa-foto',
            'thumbnail' => null,
            'konten' => '<p>Isi berita teks murni tanpa gambar.</p>',
        ]);

        $normalizer = app(SocialMediaUrlNormalizer::class);
        $ttUrls = $normalizer->resolveBeritaImageUrls($berita, 'tiktok');

        $this->assertNotEmpty($ttUrls);
        $this->assertStringStartsWith('https://kecamatanbesuk.web.id/storage/social_jpg/', $ttUrls[0]);
        $this->assertStringEndsWith('.jpg', $ttUrls[0]);
        $this->assertStringNotContainsString('unsplash.com', $ttUrls[0]);
    }

    public function test_meta_and_tiktok_services_normalize_relative_storage_paths_before_http_calls(): void
    {
        Storage::disk('public')->put('berita/wa/test.jpg', $this->makeTinyJpegBytes());

        $capturedPayloads = [];
        Http::fake(function ($request) use (&$capturedPayloads) {
            $capturedPayloads[$request->url()] = $request->data();

            if (str_contains($request->url(), 'open.tiktokapis.com')) {
                return Http::response([
                    'data' => ['publish_id' => 'pub_123'],
                    'error' => ['code' => 'ok', 'message' => ''],
                ], 200);
            }

            return Http::response(['id' => 'meta_123', 'post_id' => '15842_123'], 200);
        });

        $meta = app(MetaGraphService::class);
        $fbRes = $meta->publishFacebookPhoto('1584280064762430', 'tok_fb', '/storage/berita/wa/test.jpg', 'Caption FB');
        $igRes = $meta->publishInstagramPhoto('17841431194164264', 'tok_ig', '/storage/berita/wa/test.jpg', 'Caption IG');

        $this->assertTrue($fbRes['success']);
        $this->assertTrue($igRes['success']);
        $this->assertSame(
            'https://kecamatanbesuk.web.id/storage/berita/wa/test.jpg',
            $capturedPayloads['https://graph.facebook.com/v27.0/1584280064762430/photos']['url'] ?? null
        );
        $this->assertSame(
            'https://kecamatanbesuk.web.id/storage/berita/wa/test.jpg',
            $capturedPayloads['https://graph.facebook.com/v27.0/17841431194164264/media']['image_url'] ?? null
        );

        $ttAcc = new SocialMediaAccount([
            'platform' => 'tiktok',
            'access_token' => 'tok_tt_valid',
            'audit_status' => 'inbox_draft',
            'is_active' => true,
            'token_expires_at' => now()->addHours(2),
        ]);

        $tiktok = app(TikTokPostingService::class);
        $ttRes = $tiktok->uploadPhotoToInbox($ttAcc, ['/storage/berita/wa/test.jpg'], 'Judul Berita');

        $this->assertTrue($ttRes['success']);
        $this->assertSame(
            ['https://kecamatanbesuk.web.id/storage/berita/wa/test.jpg'],
            $capturedPayloads['https://open.tiktokapis.com/v2/post/publish/content/init/']['source_info']['photo_images'] ?? null
        );
    }

    public function test_tiktok_detect_client_environment_and_proactive_refresh(): void
    {
        Cache::flush();

        $tiktok = new class extends TikTokPostingService
        {
            public bool $refreshed = false;

            public function refreshAccessToken(SocialMediaAccount $account): array
            {
                $this->refreshed = true;
                $account->access_token = 'fresh_tok';
                $account->token_expires_at = now()->addHours(24);

                return ['success' => true];
            }
        };

        $sandboxAcc = new SocialMediaAccount([
            'platform' => 'tiktok',
            'access_token' => 'expired_tok',
            'refresh_token' => 'valid_refresh_tok',
            'audit_status' => 'inbox_draft',
            'is_active' => true,
            'token_expires_at' => now()->subHours(5),
            'meta' => [
                'client_key' => 'sbaw6b7soh0tbxtqui',
                'client_secret_enc' => Crypt::encryptString('secret_test'),
            ],
        ]);

        $prodAcc = new SocialMediaAccount([
            'platform' => 'tiktok',
            'meta' => ['client_key' => 'awl58o1zdt76gybs'],
        ]);

        $this->assertSame('sandbox', $tiktok->detectClientEnvironment($sandboxAcc));
        $this->assertSame('production', $tiktok->detectClientEnvironment($prodAcc));
        $this->assertTrue($tiktok->proactiveRefreshIfNeeded($sandboxAcc));
        $this->assertTrue($tiktok->refreshed);
    }

    public function test_tiktok_inbox_uploads_fail_when_api_returns_http_200_with_error_code(): void
    {
        Storage::disk('public')->put('berita/wa/test.jpg', $this->makeTinyJpegBytes());

        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/content/init/' => Http::response([
                'data' => [],
                'error' => ['code' => 'url_ownership_unverified', 'message' => 'URL prefix not verified'],
            ], 200),
            'https://open.tiktokapis.com/v2/post/publish/inbox/video/init/' => Http::response([
                'data' => [],
                'error' => ['code' => 'spam_risk_too_many_pending_share', 'message' => 'Too many pending drafts'],
            ], 200),
        ]);

        $ttAcc = new SocialMediaAccount([
            'platform' => 'tiktok',
            'access_token' => 'tok_tt_prod',
            'audit_status' => 'inbox_draft',
            'is_active' => true,
            'token_expires_at' => now()->addHours(2),
        ]);

        $tiktok = app(TikTokPostingService::class);
        $photoRes = $tiktok->uploadPhotoToInbox($ttAcc, ['/storage/berita/wa/test.jpg'], 'Judul');
        $videoRes = $tiktok->uploadVideoToInbox($ttAcc, 'https://kecamatanbesuk.web.id/video/external.mp4', 'Judul');

        $this->assertFalse($photoRes['success']);
        $this->assertStringContainsString('URL prefix not verified', $photoRes['message']);
        $this->assertFalse($videoRes['success']);
        $this->assertStringContainsString('Too many pending drafts', $videoRes['message']);
    }

    public function test_public_footer_and_legal_templates_expose_privacy_and_terms_links(): void
    {
        $footerBlade = (string) file_get_contents(resource_path('views/layouts/partials/public/footer.blade.php'));
        $privacyBlade = (string) file_get_contents(resource_path('views/public/legal_privacy.blade.php'));
        $termsBlade = (string) file_get_contents(resource_path('views/public/legal_terms.blade.php'));

        $this->assertStringContainsString("route('legal.privacy')", $footerBlade);
        $this->assertStringContainsString("route('legal.terms')", $footerBlade);
        $this->assertStringContainsString('Privacy Policy', $footerBlade);
        $this->assertStringContainsString('Terms of Service', $footerBlade);

        $this->assertStringContainsString('English Summary — Privacy Policy', $privacyBlade);
        $this->assertStringContainsString('English Summary — Terms of Service', $termsBlade);
    }

    private function makeTinyJpegBytes(): string
    {
        $img = imagecreatetruecolor(16, 16);
        $color = imagecolorallocate($img, 15, 92, 77);
        imagefilledrectangle($img, 0, 0, 16, 16, $color);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    private function makeTinyPngBytes(): string
    {
        $img = imagecreatetruecolor(16, 16);
        $color = imagecolorallocate($img, 15, 23, 42);
        imagefilledrectangle($img, 0, 0, 16, 16, $color);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
