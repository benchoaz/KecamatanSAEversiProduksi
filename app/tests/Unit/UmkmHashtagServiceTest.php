<?php

namespace Tests\Unit;

use App\Models\AppProfile;
use App\Models\Umkm;
use App\Models\UmkmProduct;
use App\Services\UmkmHashtagService;
use Tests\TestCase;

class UmkmHashtagServiceTest extends TestCase
{
    protected function makeProfile(array $attrs = []): AppProfile
    {
        return new AppProfile(array_merge([
            'region_name' => 'Besuk',
            'social_default_hashtags' => '#UMKMBesuk #ProbolinggoSAE #fyp #viral',
            'social_default_mentions' => '@pemkabprobolinggo @kecamatanbesukofficial',
        ], $attrs));
    }

    protected function makeUmkm(array $attrs = []): Umkm
    {
        return new Umkm(array_merge([
            'id' => 'umkm-tag-1',
            'nama_usaha' => 'Cangkarok Bu Sri',
            'jenis_usaha' => 'Kuliner',
            'desa' => 'Alas Kandang',
            'no_wa' => '6282231203765',
            'instagram_handle' => '@cangkarok_busri',
            'tiktok_handle' => 'https://www.tiktok.com/@busri.besuk',
            'shopee_url' => 'https://shopee.co.id/cangkarokbusri',
        ], $attrs));
    }

    public function test_enforces_platform_quotas_blacklist_and_pascal_desa_tag(): void
    {
        $svc = new UmkmHashtagService;
        $profile = $this->makeProfile();
        $umkm = $this->makeUmkm();
        $product = new UmkmProduct(['nama_produk' => 'Cangkarok Pedas']);

        $fb = $svc->build($umkm, $product, $profile, 'facebook', '#RamadanBesuk #instagood');
        $ig = $svc->build($umkm, $product, $profile, 'instagram', '#RamadanBesuk #fyp');
        $tt = $svc->build($umkm, $product, $profile, 'tiktok', '#RamadanBesuk #viral');
        $wa = $svc->build($umkm, $product, $profile, 'whatsapp', '#RamadanBesuk');

        $this->assertLessThanOrEqual(4, count($fb['hashtags']));
        $this->assertGreaterThanOrEqual(3, count($fb['hashtags']));
        $this->assertSame([], $fb['mentions']);

        $this->assertLessThanOrEqual(7, count($ig['hashtags']));
        $this->assertGreaterThanOrEqual(5, count($ig['hashtags']));
        $this->assertContains('#DesaAlasKandang', $ig['hashtags']);
        $this->assertContains('#KulinerProbolinggo', $ig['hashtags']);
        $this->assertContains('#RamadanBesuk', $ig['hashtags']);
        $this->assertContains('@cangkarok_busri', $ig['mentions']);

        $this->assertLessThanOrEqual(5, count($tt['hashtags']));
        $this->assertGreaterThanOrEqual(4, count($tt['hashtags']));
        $this->assertContains('@busri.besuk', $tt['mentions']);

        $this->assertSame([], $wa['hashtags']);
        $this->assertSame('', $wa['hashtag_string']);

        foreach ([$fb, $ig, $tt] as $res) {
            $joined = strtolower($res['hashtag_string']);
            foreach (['#fyp', '#viral', '#instagood', '#explorepage'] as $banned) {
                $this->assertStringNotContainsString($banned, $joined);
            }
        }
    }

    public function test_normalize_handle_strips_urls_and_symbols(): void
    {
        $this->assertSame('toko_besuk', UmkmHashtagService::normalizeHandle('@toko_besuk'));
        $this->assertSame('dapur.busri', UmkmHashtagService::normalizeHandle('https://instagram.com/dapur.busri/'));
        $this->assertSame('warung_sae', UmkmHashtagService::normalizeHandle('https://www.tiktok.com/@warung_sae?lang=id'));
        $this->assertNull(UmkmHashtagService::normalizeHandle('   '));
    }

    public function test_prepare_facebook_first_comment_strips_url_and_includes_marketplace(): void
    {
        $svc = new UmkmHashtagService;
        $umkm = $this->makeUmkm();
        $smartUrl = 'https://kecamatanbesuk.web.id/go/umkm/cangkarok-bu-sri?c=1&src=facebook';

        $raw = "Dukung Produk Lokal Kecamatan Besuk!\n\nInfo lengkap & foto produk: {$smartUrl}\n\n#UMKMBesuk #DesaAlasKandang #KulinerProbolinggo";
        $prepared = $svc->prepareFacebookFirstComment($raw, $smartUrl, $umkm);

        $this->assertStringNotContainsString('https://', $prepared['caption']);
        $this->assertStringContainsString('komentar pertama', $prepared['caption']);
        $this->assertStringContainsString('#UMKMBesuk', $prepared['caption']);

        $this->assertStringContainsString($smartUrl, $prepared['first_comment']);
        $this->assertStringContainsString('6282231203765', $prepared['first_comment']);
        $this->assertStringContainsString('https://shopee.co.id/cangkarokbusri', $prepared['first_comment']);
    }
}
