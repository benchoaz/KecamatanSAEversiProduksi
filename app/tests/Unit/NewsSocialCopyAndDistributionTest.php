<?php

namespace Tests\Unit;

use App\Jobs\PublishNewsToTargetJob;
use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\SocialMediaAccount;
use App\Services\News\NewsSocialCopyService;
use App\Services\SocialMedia\MetaGraphService;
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
        $this->assertLessThanOrEqual(SocialHashtagEngine::TIKTOK_CAPTION_MAX_LENGTH, mb_strlen($result['tiktok']));

        $this->assertStringNotContainsString('https://', $result['facebook']);
        $this->assertStringContainsString('komentar pertama', strtolower($result['facebook']));
        $this->assertStringNotContainsString('simak', strtolower($result['facebook']));
        $this->assertStringNotContainsString('simpan', strtolower($result['facebook']));

        $this->assertStringContainsString('Baca selengkapnya di website resmi', $result['instagram']);
        $this->assertStringNotContainsString('simpan', strtolower($result['instagram']));
        $this->assertStringNotContainsString('simak', strtolower($result['instagram']));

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

    public function test_social_media_account_profile_url_resolves_without_hardcode(): void
    {
        $fromMeta = new SocialMediaAccount([
            'platform' => 'instagram',
            'account_name' => '@contohakun',
            'meta' => ['url' => 'https://www.instagram.com/custom_page/'],
        ]);
        $this->assertSame('https://www.instagram.com/custom_page/', $fromMeta->profileUrl());

        $ig = new SocialMediaAccount([
            'platform' => 'instagram',
            'account_name' => '@paiton_official',
        ]);
        $this->assertSame('https://www.instagram.com/paiton_official/', $ig->profileUrl());

        $fb = new SocialMediaAccount([
            'platform' => 'facebook',
            'external_account_id' => '987654321',
            'account_name' => 'Pemerintah Kecamatan Contoh',
        ]);
        $this->assertSame('https://www.facebook.com/987654321', $fb->profileUrl());

        $ttFromExt = new SocialMediaAccount([
            'platform' => 'tiktok',
            'external_account_id' => 'kecamatancontoh',
            'account_name' => 'Kecamatan Contoh Official',
        ]);
        $this->assertSame('https://www.tiktok.com/@kecamatancontoh', $ttFromExt->profileUrl());

        $ttInvalid = new SocialMediaAccount([
            'platform' => 'tiktok',
            'external_account_id' => 'open-id-with-hyphen',
            'account_name' => 'Akun Dengan Spasi',
        ]);
        $this->assertNull($ttInvalid->profileUrl());
    }

    public function test_meta_graph_fetches_instagram_and_facebook_permalinks_dynamically(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if ($request->method() === 'GET' && str_contains($url, 'ig_photo_99')) {
                return Http::response(['permalink' => 'https://www.instagram.com/p/DhnZEJ3siC3/'], 200);
            }
            if ($request->method() === 'GET' && str_contains($url, 'ig_carousel_88')) {
                return Http::response([], 500);
            }
            if ($request->method() === 'GET' && str_contains($url, 'ig_reel_container')) {
                return Http::response(['status_code' => 'FINISHED'], 200);
            }
            if ($request->method() === 'GET' && str_contains($url, 'ig_reel_77')) {
                return Http::response(['permalink' => 'https://www.instagram.com/reel/AbCd123/'], 200);
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/ig_123/media')) {
                $mediaType = $request->data()['media_type'] ?? 'IMAGE';
                if ($mediaType === 'REELS') {
                    return Http::response(['id' => 'ig_reel_container'], 200);
                }

                return Http::response(['id' => 'ig_container_1'], 200);
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/ig_123/media_publish')) {
                $cid = $request->data()['creation_id'] ?? '';
                if ($cid === 'ig_reel_container') {
                    return Http::response(['id' => 'ig_reel_77'], 200);
                }
                static $pubCount = 0;
                $pubCount++;

                return Http::response(['id' => $pubCount === 1 ? 'ig_photo_99' : 'ig_carousel_88'], 200);
            }
            if ($request->method() === 'GET' && str_contains($url, 'fb_123_post_1')) {
                return Http::response(['permalink_url' => '/kecamatancontoh/posts/12345'], 200);
            }
            if ($request->method() === 'GET' && str_contains($url, 'fb_123')) {
                return Http::response(['access_token' => 'page_tok'], 200);
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/photos')) {
                return Http::response(['id' => 'photo_1', 'post_id' => 'fb_123_post_1'], 200);
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/videos')) {
                return Http::response(['id' => 'fb_vid_55'], 200);
            }
            if ($request->method() === 'GET' && str_contains($url, 'fb_vid_55')) {
                return Http::response([], 404);
            }

            return Http::response([], 200);
        });

        $meta = new MetaGraphService;

        $igPhoto = $meta->publishInstagramPhoto('ig_123', 'tok', 'https://example.go.id/a.jpg', 'Caption');
        $this->assertTrue($igPhoto['success']);
        $this->assertSame('https://www.instagram.com/p/DhnZEJ3siC3/', $igPhoto['permalink_url']);

        $igCarousel = $meta->publishInstagramCarousel('ig_123', 'tok', ['https://example.go.id/a.jpg', 'https://example.go.id/b.jpg'], 'Caption');
        $this->assertTrue($igCarousel['success']);
        $this->assertNull($igCarousel['permalink_url']);

        $igReel = $meta->publishInstagramReel('ig_123', 'tok', 'https://example.go.id/v.mp4', 'Caption');
        $this->assertTrue($igReel['success']);
        $this->assertSame('https://www.instagram.com/reel/AbCd123/', $igReel['permalink_url']);

        $fbPhoto = $meta->publishFacebookPhoto('fb_123', 'tok', 'https://example.go.id/a.jpg', 'Caption');
        $this->assertTrue($fbPhoto['success']);
        $this->assertSame('https://www.facebook.com/kecamatancontoh/posts/12345', $fbPhoto['permalink_url']);

        $fbVideo = $meta->publishFacebookVideo('fb_123', 'tok', 'https://example.go.id/v.mp4', 'Caption');
        $this->assertTrue($fbVideo['success']);
        $this->assertSame('https://www.facebook.com/fb_123/videos/fb_vid_55', $fbVideo['permalink_url']);
    }

    public function test_publish_news_job_formats_wa_links_for_fb_ig_and_tiktok(): void
    {
        $job = new PublishNewsToTargetJob(1);
        $berita = new Berita([
            'judul' => 'Patroli Gabungan Malam Tahun Baru',
            'social_captions' => [
                'tiktok' => "Patroli gabungan menjaga keamanan.\n\n#KecamatanContoh #Kamtibmas",
            ],
        ]);

        $fbLog = new NewsDistributionLog([
            'target_name_snapshot' => 'FACEBOOK - Pemerintah Kecamatan Contoh',
            'status' => NewsDistributionLog::STATUS_PUBLISHED,
            'remote_url' => 'https://www.facebook.com/12345/videos/67890',
        ]);
        $fbMsg = $job->formatStatusMessage($fbLog, $berita);
        $this->assertStringContainsString('Link: https://www.facebook.com/12345/videos/67890', $fbMsg);
        $this->assertStringNotContainsString('**', $fbMsg);
        $this->assertStringNotContainsString('](', $fbMsg);

        $igLog = new NewsDistributionLog([
            'target_name_snapshot' => 'INSTAGRAM - @kecamatancontoh',
            'status' => NewsDistributionLog::STATUS_PUBLISHED,
            'remote_url' => null,
        ]);
        $igMsg = $job->formatStatusMessage($igLog, $berita, 'https://www.instagram.com/kecamatancontoh/');
        $this->assertStringContainsString('Link: https://www.instagram.com/kecamatancontoh/', $igMsg);

        $ttLog = new NewsDistributionLog([
            'target_name_snapshot' => 'TIKTOK - kecamatancontoh',
            'status' => NewsDistributionLog::STATUS_PUBLISHED,
            'remote_url' => 'https://www.tiktok.com/@kecamatancontoh',
        ]);
        $ttMsg = $job->formatStatusMessage($ttLog, $berita);
        $this->assertStringContainsString('Link: https://www.tiktok.com/@kecamatancontoh', $ttMsg);
        $this->assertStringContainsString('Kotak Masuk aplikasi TikTok', $ttMsg);
        $this->assertStringContainsString('tekan tahan', $ttMsg);
        $this->assertStringNotContainsString('*Caption & Tagar TikTok (siap salin):*', $ttMsg);
        $this->assertStringNotContainsString('Patroli gabungan menjaga keamanan.', $ttMsg);
        $this->assertStringNotContainsString('#Kamtibmas', $ttMsg);
        $this->assertStringNotContainsString('**', $ttMsg);
        $this->assertStringNotContainsString('###', $ttMsg);

        $copyableCaption = $job->extractCopyableTikTokCaption($berita);
        $this->assertSame("Patroli gabungan menjaga keamanan.\n\n#KecamatanContoh #Kamtibmas", $copyableCaption);
        $this->assertStringNotContainsString('Caption', $copyableCaption);
        $this->assertStringNotContainsString('Teks Sampul', $copyableCaption);
    }

    public function test_video_social_only_news_generates_cover_hook_and_tiktok_clip(): void
    {
        $svc = new NewsSocialCopyService(new SocialHashtagEngine);

        $result = $svc->generate([
            'judul' => 'Layanan KTP Keliling di Balai Desa Bago',
            'ringkasan' => 'Warga Desa Bago dapat merekam KTP elektronik langsung di balai desa.',
            'konten' => '<p>Layanan perekaman KTP keliling hadir di Balai Desa Bago hari Senin.</p>',
            'kategori' => 'Pemerintahan',
            'copy_style' => 'cepat_video',
            'media_type' => 'video',
            'social_only' => true,
        ], allowAi: false);

        $this->assertSame('video', $result['media_type']);
        $this->assertSame('cepat_video', $result['copy_style']);
        $this->assertFalse($result['fb_first_comment']);
        $this->assertNotEmpty($result['video_cover_hook']);
        $this->assertLessThanOrEqual(48, mb_strlen($result['video_cover_hook']));
        $this->assertStringNotContainsString('komentar pertama', strtolower($result['facebook']));
        $this->assertStringNotContainsString('website resmi', strtolower($result['instagram']));
        $this->assertStringNotContainsString('simak', strtolower($result['facebook']));
        $this->assertStringNotContainsString('simpan', strtolower($result['instagram']));

        $job = new PublishNewsToTargetJob(1);
        $berita = new Berita([
            'judul' => 'Layanan KTP Keliling di Balai Desa Bago',
            'social_captions' => [
                'video_cover_hook' => $result['video_cover_hook'],
                'tiktok' => $result['tiktok'],
            ],
        ]);
        $ttLog = new NewsDistributionLog([
            'target_name_snapshot' => 'TIKTOK - @officialtest',
            'status' => NewsDistributionLog::STATUS_PUBLISHED,
        ]);
        $msg = $job->formatStatusMessage($ttLog, $berita);
        $this->assertStringContainsString('Teks Sampul 3 Detik: '.$result['video_cover_hook'], $msg);
        $this->assertStringContainsString('tekan tahan', $msg);
        $this->assertStringNotContainsString('*Caption & Tagar TikTok (siap salin):*', $msg);
        $this->assertStringNotContainsString($result['tiktok'], $msg);
        $this->assertSame(trim($result['tiktok']), $job->extractCopyableTikTokCaption($berita));
    }

    public function test_tiktok_limit_preserves_full_two_sentence_caption_and_pure_wa_helper(): void
    {
        $engine = new SocialHashtagEngine;
        $caption = 'Tim KP3 Kecamatan Contoh turun langsung cek stok pupuk bersubsidi di kios. Apakah distribusi pupuk di daerah Anda sudah lancar?';
        $tags = ['#ProbolinggoSAE', '#KecamatanContoh', '#KabupatenProbolinggo', '#PupukBersubsidi', '#PertanianProbolinggo'];

        $applied = $engine->applyPlatformHashtags($caption, $tags, [], SocialHashtagEngine::TIKTOK_CAPTION_MAX_LENGTH);

        $this->assertLessThanOrEqual(SocialHashtagEngine::TIKTOK_CAPTION_MAX_LENGTH, mb_strlen($applied));
        $this->assertStringContainsString('Apakah distribusi pupuk di daerah Anda sudah lancar?', $applied);
        $this->assertStringNotContainsString('…', $applied);
        $this->assertStringContainsString('#PertanianProbolinggo', $applied);

        $helper = new WaSocialCaptionHelper($engine);
        $pure = $helper->extractCopyableTikTokCaption([
            'tiktok' => "  {$applied}  ",
            'video_cover_hook' => 'Sidak Pupuk Bersubsidi',
        ]);
        $this->assertSame($applied, $pure);
        $this->assertStringNotContainsString('Teks Sampul', $pure);

        $hint = $helper->formatTikTokCopyHint('Sidak Pupuk Bersubsidi', true);
        $this->assertStringContainsString('Teks Sampul 3 Detik: Sidak Pupuk Bersubsidi', $hint);
        $this->assertStringContainsString('*caption + tagar TikTok*', $hint);
        $this->assertStringNotContainsString('**', $hint);
        $this->assertStringNotContainsString('###', $hint);
        $this->assertStringNotContainsString('](', $hint);
    }
}
