<?php

namespace Tests\Unit;

use App\Models\SocialMediaAccount;
use App\Services\News\NewsSocialCopyService;
use App\Services\SocialMedia\SocialHashtagEngine;
use App\Services\SocialMedia\TikTokPostingService;
use App\Services\WhatsApp\WaSocialCaptionHelper;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewsSocialCopyAndDistributionTest extends TestCase
{
    public function test_deterministic_news_social_copy_follows_four_channel_standards(): void
    {
        $svc = new NewsSocialCopyService(new SocialHashtagEngine);

        $result = $svc->generate([
            'judul' => 'Pemerintah Kecamatan Lakukan Verifikasi Lapangan Kios Pupuk',
            'ringkasan' => 'Tim melakukan pengecekan stok dan distribusi pupuk bersubsidi untuk petani.',
            'konten' => '<p>Kegiatan verifikasi lapangan kios pupuk dilakukan bersama penyuluh pertanian.</p>',
            'kategori' => 'Ekonomi',
            'fb_first_comment' => true,
            'public_url' => 'https://example.go.id/berita/verifikasi-kios-pupuk',
        ], allowAi: false);

        $engine = new SocialHashtagEngine;

        $this->assertSame('deterministic', $result['source']);
        $this->assertTrue($result['fb_first_comment']);
        $this->assertLessThanOrEqual(90, mb_strlen($result['tiktok_title']));
        $this->assertLessThanOrEqual(220, mb_strlen($result['tiktok']));

        $this->assertStringNotContainsString('https://', $result['facebook']);
        $this->assertStringContainsString('komentar pertama', strtolower($result['facebook']));

        $this->assertLessThanOrEqual(4, count($engine->extractHashtagsFromCaption($result['facebook'])));
        $this->assertLessThanOrEqual(7, count($engine->extractHashtagsFromCaption($result['instagram'])));
        $this->assertLessThanOrEqual(5, count($engine->extractHashtagsFromCaption($result['tiktok'])));
        $this->assertContains('#KiosPupuk', $result['hashtags']['instagram']);
    }

    public function test_prepare_facebook_first_comment_moves_url_out_of_body(): void
    {
        $svc = new NewsSocialCopyService(new SocialHashtagEngine);
        $url = 'https://example.go.id/berita/test-artikel';
        $raw = "Berita penting hari ini.\n\nBaca selengkapnya: {$url}\n\n#KecamatanPaiton #InfoLokal";

        $prepared = $svc->prepareFacebookFirstComment($raw, $url);

        $this->assertStringNotContainsString('https://', $prepared['caption']);
        $this->assertStringContainsString('komentar pertama', strtolower($prepared['caption']));
        $this->assertStringContainsString('#KecamatanPaiton', $prepared['caption']);
        $this->assertStringContainsString($url, $prepared['first_comment']);
    }

    public function test_wa_social_caption_helper_uses_native_wa_format_and_filters_tags(): void
    {
        $helper = new WaSocialCaptionHelper(new SocialHashtagEngine);
        $captions = [
            'facebook' => "Paragraf ringkas.\n\n#KecamatanPaiton #InfoLokal",
            'instagram' => "Hook singkat.\n\n#KecamatanPaiton #InfoLokal #EkonomiLokal",
            'tiktok' => "Ringkas.\n\n#KecamatanPaiton #InfoLokal",
            'tiktok_title' => 'Judul Singkat',
        ];

        $summary = $helper->formatHashtagSummaryBlock($captions);
        $this->assertStringContainsString('*Tagar Medsos Otomatis:*', $summary);
        $this->assertStringContainsString('• FB:', $summary);
        $this->assertStringNotContainsString('**', $summary);
        $this->assertStringNotContainsString('###', $summary);

        $fullView = $helper->formatFullCaptionsView($captions);
        $this->assertStringContainsString('*PRATINJAU CAPTION MEDIA SOSIAL*', $fullView);
        $this->assertStringContainsString('Judul: Judul Singkat', $fullView);
        $this->assertStringNotContainsString('**', $fullView);

        $updated = $helper->applyUserCustomTags(
            $captions,
            '#fyp #viral #KiosPupuk #KetahananPangan',
            'Verifikasi kios pupuk bersubsidi',
            'news',
            ['judul' => 'Verifikasi Kios Pupuk', 'kategori' => 'Ekonomi']
        );

        $this->assertSame(['#KiosPupuk', '#KetahananPangan'], $updated['applied_tags']);
        $this->assertSame(2, $updated['rejected_count']);
        $this->assertStringContainsString('#KiosPupuk', $updated['captions']['facebook']);
        $this->assertStringNotContainsString('#fyp', strtolower($updated['captions']['instagram']));
    }

    public function test_tiktok_upload_photo_to_inbox_sends_title_and_description(): void
    {
        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/content/init/' => Http::response([
                'data' => ['publish_id' => 'pub_12345'],
                'error' => ['code' => 'ok', 'message' => ''],
            ], 200),
        ]);

        $account = new SocialMediaAccount([
            'platform' => 'tiktok',
            'access_token' => 'test-access-token',
            'token_expires_at' => now()->addHours(2),
            'is_active' => true,
        ]);

        $svc = new TikTokPostingService;
        $longTitle = str_repeat('A', 120);
        $description = 'Cek kegiatan terbaru warga. #KiosPupuk #KetahananPangan #KecamatanPaiton';

        $res = $svc->uploadPhotoToInbox(
            $account,
            ['https://example.go.id/storage/test.jpg'],
            $longTitle,
            $description
        );

        $this->assertTrue($res['success']);
        $this->assertSame('pub_12345', $res['external_post_id']);

        Http::assertSent(function ($request) use ($description) {
            $postInfo = $request->data()['post_info'] ?? [];

            return mb_strlen((string) ($postInfo['title'] ?? '')) === 90
                && ($postInfo['description'] ?? '') === $description;
        });
    }
}
