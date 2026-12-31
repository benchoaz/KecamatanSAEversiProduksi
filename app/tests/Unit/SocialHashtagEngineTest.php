<?php

namespace Tests\Unit;

use App\Models\AppProfile;
use App\Services\SocialMedia\SocialHashtagEngine;
use Tests\TestCase;

class SocialHashtagEngineTest extends TestCase
{
    protected function makeProfile(array $attrs = []): AppProfile
    {
        return new AppProfile(array_merge([
            'region_name' => 'Kecamatan Paiton',
            'social_default_hashtags' => '#KecamatanPaiton #KabupatenProbolinggo',
            'social_default_mentions' => '@pemkabprobolinggo @kecamatanpaiton',
        ], $attrs));
    }

    public function test_enforces_platform_quotas_and_zero_tags_for_wa_and_web(): void
    {
        $engine = new SocialHashtagEngine;
        $user = ['#TagA', '#TagB', '#TagC', '#TagD', '#TagE', '#TagF', '#TagG', '#TagH'];

        $this->assertCount(4, $engine->mergeWithAiTags('facebook', $user, ['#Anchor1'], ['#Ai1'], ['#Fb1']));
        $this->assertCount(7, $engine->mergeWithAiTags('instagram', $user, ['#Anchor1'], ['#Ai1'], ['#Fb1']));
        $this->assertCount(5, $engine->mergeWithAiTags('tiktok', $user, ['#Anchor1'], ['#Ai1'], ['#Fb1']));
        $this->assertSame([], $engine->mergeWithAiTags('whatsapp', $user, ['#Anchor1'], ['#Ai1'], ['#Fb1']));
        $this->assertSame([], $engine->mergeWithAiTags('web', $user, ['#Anchor1'], ['#Ai1'], ['#Fb1']));
    }

    public function test_blocks_blacklist_anti_slop_tags(): void
    {
        $engine = new SocialHashtagEngine;
        $parsed = $engine->parseTags('#fyp #viral #trending #instagood #explorepage #berita #indonesia #KiosPupuk #KetahananPangan');

        $this->assertSame(['#KiosPupuk', '#KetahananPangan'], $parsed);
    }

    public function test_evidence_guardrail_blocks_unproven_claims_and_allows_verified_claims(): void
    {
        $engine = new SocialHashtagEngine;

        // Tanpa bukti di teks sumber -> diblokir
        $blocked = $engine->parseTags('#Halal #BPOM #Diskon #Organik #GratisOngkir #KeripikSingkong', 'Keripik singkong renyah rasa pedas');
        $this->assertSame(['#KeripikSingkong'], $blocked);

        // Dengan bukti eksplisit di teks sumber -> diloloskan
        $allowed = $engine->parseTags('#Halal #Diskon #GratisOngkir #KeripikSingkong', 'Keripik singkong halal diskon 10% gratis ongkir area desa');
        $this->assertSame(['#Halal', '#Diskon', '#GratisOngkir', '#KeripikSingkong'], $allowed);
    }

    public function test_separates_kesra_and_trantibum_seksi_pools(): void
    {
        $engine = new SocialHashtagEngine;

        $kesraTags = $engine->extractKeywordTags('Penyaluran bansos PKH dan pendampingan pencegahan stunting di balai desa', 'Sosial', 3);
        $trantibumTags = $engine->extractKeywordTags('Patroli ketertiban umum bersama Satpol PP dan Linmas di kawasan pasar', 'Pemerintahan', 3);

        $this->assertContains('#Kesra', $kesraTags);
        $this->assertNotContains('#Trantibum', $kesraTags);

        $this->assertContains('#Trantibum', $trantibumTags);
        $this->assertNotContains('#Kesra', $trantibumTags);
    }

    public function test_merge_priority_and_apply_platform_hashtags_without_duplication(): void
    {
        $engine = new SocialHashtagEngine;

        $merged = $engine->mergeWithAiTags(
            'facebook',
            ['#PilihanUser'],
            ['#KecamatanPaiton'],
            ['#KiosPupuk', '#PupukSubsidi'],
            ['#EkonomiLokal']
        );

        $this->assertSame(['#PilihanUser', '#KecamatanPaiton', '#KiosPupuk', '#PupukSubsidi'], $merged);

        $raw = "Verifikasi kios pupuk berjalan tertib.\n\n#OldTag1 #OldTag2";
        $applied = $engine->applyPlatformHashtags($raw, ['#PilihanUser', '#KiosPupuk'], [], 220);

        $this->assertStringNotContainsString('#OldTag1', $applied);
        $this->assertStringContainsString('#PilihanUser #KiosPupuk', $applied);
        $this->assertLessThanOrEqual(220, mb_strlen($applied));
    }

    public function test_region_token_strips_kecamatan_prefix_dynamically(): void
    {
        $engine = new SocialHashtagEngine;
        $profile = $this->makeProfile(['region_name' => 'Kecamatan Paiton']);

        $this->assertSame('Paiton', $engine->regionToken($profile));
        $this->assertSame('Paiton', $engine->regionLabel($profile));

        $bundle = $engine->buildForNews('instagram', 'Rapat Koordinasi Desa', 'Agenda pemerintahan bersama perangkat desa', 'Pemerintahan', ['#Musrenbang'], [], $profile);
        $this->assertLessThanOrEqual(7, count($bundle['hashtags']));
        $this->assertContains('#KecamatanPaiton', $bundle['hashtags']);
        $this->assertContains('#Musrenbang', $bundle['hashtags']);
        $this->assertContains('@pemkabprobolinggo', $bundle['mentions']);
    }

    public function test_apply_platform_hashtags_truncates_on_word_boundary(): void
    {
        $engine = new SocialHashtagEngine;
        $body = 'Patroli gabungan Pemerintah Kecamatan Paiton, TNI, dan Polri untuk menjaga keamanan malam tahun baru 2027 di wilayah Paiton, Probolinggo.';
        $tags = ['#ProbolinggoSAE', '#TahunBaru2027', '#KecamatanPaiton', '#KabupatenProbolinggo', '#KeamananWilayah'];

        $applied = $engine->applyPlatformHashtags($body, $tags, [], 220);

        $this->assertLessThanOrEqual(220, mb_strlen($applied));
        $this->assertStringNotContainsString('Proboling…', $applied);
        $this->assertStringNotContainsString('wilaya…', $applied);
        $this->assertStringContainsString('#KeamananWilayah', $applied);
    }

    public function test_skips_redundant_location_tags_from_ai_and_fallback(): void
    {
        $engine = new SocialHashtagEngine;

        $merged = $engine->mergeWithAiTags(
            'instagram',
            [],
            ['#KecamatanPaiton', '#KabupatenProbolinggo'],
            ['#Probolinggo', '#Paiton', '#TahunBaru2027', '#PatroliGabungan', '#KeamananWilayah'],
            ['#Trantibum']
        );

        $this->assertContains('#KecamatanPaiton', $merged);
        $this->assertContains('#KabupatenProbolinggo', $merged);
        $this->assertNotContains('#Probolinggo', $merged);
        $this->assertNotContains('#Paiton', $merged);
        $this->assertContains('#TahunBaru2027', $merged);
        $this->assertContains('#PatroliGabungan', $merged);
        $this->assertContains('#KeamananWilayah', $merged);
        $this->assertContains('#Trantibum', $merged);
    }
}
