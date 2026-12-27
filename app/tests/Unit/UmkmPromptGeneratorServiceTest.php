<?php

namespace Tests\Unit;

use App\Models\Umkm;
use App\Models\UmkmProduct;
use App\Services\UmkmPromptGeneratorService;
use Tests\TestCase;

class UmkmPromptGeneratorServiceTest extends TestCase
{
    protected function makeUmkm(array $attrs = []): Umkm
    {
        return new Umkm(array_merge([
            'id' => 'umkm-test-1',
            'nama_usaha' => 'Usaha Warga Besuk',
            'jenis_usaha' => 'Lainnya',
            'desa' => 'Besuk Kidul',
            'deskripsi' => '',
            'foto_usaha' => null,
        ], $attrs));
    }

    protected function makeProduct(array $attrs = []): UmkmProduct
    {
        return new UmkmProduct(array_merge([
            'nama_produk' => 'Produk Lokal',
            'harga' => 15000,
            'deskripsi' => '',
            'foto_produk' => null,
        ], $attrs));
    }

    public function test_detects_all_main_umkm_categories(): void
    {
        $service = new UmkmPromptGeneratorService;

        $cases = [
            ['kuliner', 'Kuliner', 'Cangkarok Gurih'],
            ['minuman', 'Minuman', 'Kopi Robusta Besuk'],
            ['kerajinan', 'Kerajinan', 'Anyaman Rotan'],
            ['fashion_beauty', 'Fashion', 'Hijab Voal Polos'],
            ['hasil_bumi', 'Pertanian', 'Mangga Arumanis'],
            ['jasa', 'Jasa', 'Bengkel Motor Jaya'],
            ['lainnya', 'Umum', 'Barang Rumah Tangga'],
        ];

        foreach ($cases as [$expected, $jenis, $produk]) {
            $actual = $service->detectCategory(
                $this->makeUmkm(['jenis_usaha' => $jenis]),
                $this->makeProduct(['nama_produk' => $produk])
            );
            $this->assertSame($expected, $actual, "Gagal deteksi kategori untuk {$jenis} / {$produk}");
        }
    }

    public function test_all_engines_respect_max_chars_and_anti_slop_rules(): void
    {
        $service = new UmkmPromptGeneratorService;
        $umkm = $this->makeUmkm(['jenis_usaha' => 'Kuliner', 'nama_usaha' => 'Dapur Bu Siti']);
        $product = $this->makeProduct(['nama_produk' => 'Cangkarok Pedas']);
        $engines = (array) config('umkm_prompt.engines');
        $banned = array_merge(
            (array) config('umkm_prompt.banned_words'),
            (array) config('umkm_prompt.claim_words')
        );

        foreach ($engines as $key => $cfg) {
            foreach (['image', 'video'] as $media) {
                if (empty($cfg[$media])) {
                    continue;
                }
                $res = $service->generate([
                    'media_type' => $media,
                    'engine' => $key,
                    'aspect_ratio' => $media === 'video' ? '9:16' : '1:1',
                    'duration' => 5,
                    'goal' => 'hook_ads',
                    'variants' => 1,
                ], $umkm, $product);

                $this->assertTrue($res['success']);
                $this->assertSame($key, $res['engine']);
                $this->assertSame((bool) $cfg['negative_separate'], $res['negative_separate']);

                $v = $res['variants'][0];
                $this->assertLessThanOrEqual($cfg['max_chars'], mb_strlen($v['prompt']), "Prompt {$key}/{$media} melebihi batas");

                if ($cfg['negative_separate']) {
                    $this->assertNotEmpty($v['negative_prompt'], "Negative prompt {$key}/{$media} seharusnya terpisah");
                } else {
                    $this->assertNull($v['negative_prompt'], "Negative prompt {$key}/{$media} seharusnya dilebur");
                }

                foreach ($banned as $w) {
                    $quoted = preg_quote($w, '/');
                    $prefix = preg_match('/^\w/u', $w) ? '\b' : '';
                    $suffix = preg_match('/\w$/u', $w) ? '\b' : '';
                    $this->assertDoesNotMatchRegularExpression(
                        "/{$prefix}{$quoted}{$suffix}/iu",
                        $v['prompt'],
                        "Prompt {$key}/{$media} memuat kata terlarang '{$w}'"
                    );
                }

                if ($media === 'video') {
                    $this->assertMatchesRegularExpression(
                        '/push-in|arc around|pan across|lowering|locked-off|handheld/i',
                        $v['prompt'],
                        "Prompt video {$key} wajib punya gerakan kamera eksplisit"
                    );
                    $this->assertNotEmpty($v['audio_cue']);
                }
            }
        }
    }

    public function test_unsupported_engine_media_falls_back_to_generic_with_warning(): void
    {
        $service = new UmkmPromptGeneratorService;
        $umkm = $this->makeUmkm(['jenis_usaha' => 'Kuliner']);
        $product = $this->makeProduct(['nama_produk' => 'Rengginang']);

        $resVeoImg = $service->generate(['media_type' => 'image', 'engine' => 'veo'], $umkm, $product);
        $this->assertSame('generic', $resVeoImg['engine']);
        $this->assertNotEmpty($resVeoImg['warnings']);

        $resNanoVid = $service->generate(['media_type' => 'video', 'engine' => 'nano_banana'], $umkm, $product);
        $this->assertSame('generic', $resNanoVid['engine']);
        $this->assertNotEmpty($resNanoVid['warnings']);
    }

    public function test_sanitize_text_removes_banned_and_claim_words(): void
    {
        $service = new UmkmPromptGeneratorService;
        $raw = 'A stunning masterpiece halal BPOM 50% off 8k photo of crispy snack, award-winning!';
        $clean = $service->sanitizeText($raw);

        foreach (['stunning', 'masterpiece', 'halal', 'BPOM', '50% off', '8k', 'award-winning'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $clean);
        }
        $this->assertStringContainsString('crispy snack', $clean);
    }

    public function test_multi_variant_is_distinct_and_deterministic(): void
    {
        $service = new UmkmPromptGeneratorService;
        $umkm = $this->makeUmkm(['jenis_usaha' => 'Kuliner']);
        $product = $this->makeProduct(['nama_produk' => 'Keripik Pisang']);
        $opts = ['media_type' => 'video', 'engine' => 'seedance', 'variants' => 3];

        $run1 = $service->generate($opts, $umkm, $product);
        $run2 = $service->generate($opts, $umkm, $product);

        $prompts1 = array_column($run1['variants'], 'prompt');
        $prompts2 = array_column($run2['variants'], 'prompt');

        $this->assertCount(3, $prompts1);
        $this->assertCount(3, array_unique($prompts1), '3 variasi harus menghasilkan prompt berbeda');
        $this->assertSame($prompts1, $prompts2, 'Generator Tier 1 harus deterministik');
    }

    public function test_missing_photo_emits_warning_and_skips_identity_lock(): void
    {
        $service = new UmkmPromptGeneratorService;
        $umkm = $this->makeUmkm(['jenis_usaha' => 'Kuliner', 'foto_usaha' => null]);
        $product = $this->makeProduct(['nama_produk' => 'Peyek Kacang', 'foto_produk' => null]);

        $res = $service->generate(['media_type' => 'video', 'engine' => 'seedance'], $umkm, $product);
        $this->assertNull($res['reference_image']);
        $this->assertNotEmpty($res['warnings']);
        $this->assertStringContainsString('belum punya foto', implode(' ', $res['warnings']));
        $this->assertStringNotContainsString('@Image1', $res['variants'][0]['prompt']);
    }

    public function test_underscore_metadata_keys_are_preserved_by_filter_pattern(): void
    {
        $captions = [
            'facebook' => 'lama',
            'instagram' => 'lama',
            '_poster_style' => 'kuliner_lifestyle',
            '_image_engine' => 'ai_pollinations_kontext',
            '_media_prompts' => [['engine' => 'seedance', 'prompt' => 'saved']],
            '_ai_media' => true,
        ];

        $preserved = array_filter(
            $captions,
            fn ($v, $k) => is_string($k) && str_starts_with($k, '_'),
            ARRAY_FILTER_USE_BOTH
        );

        $this->assertArrayHasKey('_media_prompts', $preserved);
        $this->assertArrayHasKey('_ai_media', $preserved);
        $this->assertArrayHasKey('_poster_style', $preserved);
        $this->assertArrayHasKey('_image_engine', $preserved);
        $this->assertArrayNotHasKey('facebook', $preserved);
    }

    public function test_2026_prompt_upgrades_timeline_audio_packshot_followups_and_kling_negatives(): void
    {
        $service = new UmkmPromptGeneratorService;
        $umkm = $this->makeUmkm(['jenis_usaha' => 'Kuliner', 'nama_usaha' => 'Dapur Bu Siti']);
        $product = $this->makeProduct(['nama_produk' => 'Keripik Tempe']);

        // 1. Seedance 10s uses 3-stage timeline
        $seedance10 = $service->generate([
            'media_type' => 'video',
            'engine' => 'seedance',
            'duration' => 10,
            'goal' => 'hook_ads',
        ], $umkm, $product);
        $this->assertStringContainsString('0s–2s:', $seedance10['variants'][0]['prompt']);
        $this->assertStringContainsString('2s–6s:', $seedance10['variants'][0]['prompt']);
        $this->assertStringContainsString('6s–10s:', $seedance10['variants'][0]['prompt']);
        $this->assertSame([], $seedance10['follow_up_prompts']);

        // 2. Veo 3 audio modes (silent & asmr_only)
        $veoSilent = $service->generate([
            'media_type' => 'video',
            'engine' => 'veo',
            'audio_mode' => 'silent',
        ], $umkm, $product);
        $this->assertStringContainsString('Audio: silent', $veoSilent['variants'][0]['prompt']);

        $veoAsmr = $service->generate([
            'media_type' => 'video',
            'engine' => 'veo',
            'audio_mode' => 'asmr_only',
        ], $umkm, $product);
        $this->assertStringContainsString('physical product sounds only', $veoAsmr['variants'][0]['prompt']);

        // 3. Nano Banana marketplace_packshot + 3 follow-up edit prompts
        $nano = $service->generate([
            'media_type' => 'image',
            'engine' => 'nano_banana',
            'style' => 'marketplace_packshot',
            'aspect_ratio' => '1:1',
            'category_override' => 'kerajinan',
        ], $umkm, $product);
        $this->assertSame('kerajinan', $nano['category']);
        $this->assertStringContainsString('#FFFFFF', $nano['variants'][0]['prompt']);
        $this->assertCount(3, $nano['follow_up_prompts']);

        // 4. Kling negative prompt includes UMKM label guards
        $kling = $service->generate([
            'media_type' => 'video',
            'engine' => 'kling',
        ], $umkm, $product);
        $neg = (string) $kling['variants'][0]['negative_prompt'];
        $this->assertStringContainsString('typography drift', $neg);
        $this->assertStringContainsString('label warping', $neg);
        $this->assertStringContainsString('shifting logo', $neg);
    }

    public function test_paket_1_and_2_engines_literal_label_two_stage_and_storyboard(): void
    {
        $service = new UmkmPromptGeneratorService;
        $umkm = $this->makeUmkm(['jenis_usaha' => 'Kuliner', 'nama_usaha' => 'Dapur Bu Sri']);
        $product = $this->makeProduct(['nama_produk' => 'Cangkarok Pedas']);

        // 1. Sora 2 & Wan 2.2 engines
        $sora = $service->generate(['media_type' => 'video', 'engine' => 'sora', 'label_text' => 'Cangkarok Bu Sri Halal'], $umkm, $product);
        $this->assertSame('sora', $sora['engine']);
        $this->assertStringContainsString('Cangkarok Bu Sri', $sora['variants'][0]['prompt']);
        $this->assertStringNotContainsStringIgnoringCase('halal', $sora['variants'][0]['prompt']);

        $wan = $service->generate(['media_type' => 'video', 'engine' => 'wan', 'extra_notes' => 'toples dan daun jeruk di kayu gelap'], $umkm, $product);
        $this->assertSame('wan', $wan['engine']);
        $this->assertNotEmpty($wan['variants'][0]['negative_prompt']);
        $this->assertStringContainsString('kaffir lime leaves', $wan['variants'][0]['prompt']);

        // 2. Two-stage (Foto Studio -> Video)
        $twoStage = $service->generate(['media_type' => 'video', 'engine' => 'seedance', 'production_mode' => 'two_stage'], $umkm, $product);
        $this->assertSame('two_stage', $twoStage['production_mode']);
        $this->assertIsArray($twoStage['two_stage']);
        $this->assertArrayHasKey('stage_a', $twoStage['two_stage']);
        $this->assertArrayHasKey('stage_b', $twoStage['two_stage']);
        $this->assertStringContainsString('Start Frame', $twoStage['two_stage']['stage_b']['prompt']);

        // 3. Storyboard 3-Shot (15s)
        $sb = $service->generate(['media_type' => 'video', 'engine' => 'kling', 'production_mode' => 'storyboard_3shot'], $umkm, $product);
        $this->assertSame('storyboard_3shot', $sb['production_mode']);
        $this->assertCount(3, $sb['variants']);
        $this->assertSame(1, $sb['variants'][0]['shot_number']);
        $this->assertSame('5s–10s', $sb['variants'][1]['time_range']);
        $this->assertNotEmpty($sb['variants'][2]['continuity_tip_id']);
    }
}
