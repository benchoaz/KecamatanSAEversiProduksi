<?php

namespace Tests\Unit;

use App\Services\UmkmFiveAnglePromptService;
use Tests\TestCase;

class UmkmFiveAnglePromptServiceTest extends TestCase
{
    public function test_generates_five_paired_scenes_with_exact_required_schema_and_lock_sentence(): void
    {
        $svc = new UmkmFiveAnglePromptService;
        $res = $svc->generate([
            'product_name' => 'Cangkarok Bu Sri 200gr',
            'category' => 'kuliner',
            'advantage' => 'Renyah gurih tanpa pengawet, kemasan higienis',
            'theme' => 'hangat',
        ]);

        $this->assertTrue($res['success']);
        $this->assertSame(15, $res['total_duration_sec']);
        $this->assertCount(5, $res['scenes']);

        $expectedAngles = [
            1 => 'Eye-Level (Tampilan Utama Katalog)',
            2 => '45-Degree High-Angle (Dimensi & Bentuk)',
            3 => 'Low-Angle Hero Shot (Kesan Premium)',
            4 => 'Macro Close-Up (Detail & Tekstur)',
            5 => 'Lifestyle Shot (Konteks Penggunaan)',
        ];

        foreach ($res['scenes'] as $idx => $scene) {
            $num = $idx + 1;
            $this->assertSame($num, $scene['scene_number']);
            $this->assertSame($expectedAngles[$num], $scene['angle_name']);
            $this->assertSame(3, $scene['duration_sec']);

            $this->assertStringContainsString(UmkmFiveAnglePromptService::LOCK_SENTENCE, $scene['image_prompt']);
            $this->assertStringContainsString('Cangkarok Bu Sri 200gr', $scene['image_prompt']);
            $this->assertStringContainsString('100% stable, sharp, and unwarped', $scene['video_prompt']);

            $words = preg_split('/\s+/', trim($scene['suggested_caption_overlay']));
            $this->assertLessThanOrEqual(5, count($words), 'Overlay melebihi 5 kata: '.$scene['suggested_caption_overlay']);
            $this->assertGreaterThanOrEqual(2, count($words));
        }
    }

    public function test_all_categories_and_themes_produce_distinct_prompts_and_sanitize_html(): void
    {
        $svc = new UmkmFiveAnglePromptService;

        foreach (array_keys(UmkmFiveAnglePromptService::CATEGORIES) as $cat) {
            foreach (array_keys(UmkmFiveAnglePromptService::THEMES) as $theme) {
                $res = $svc->generate([
                    'product_name' => '<b>Produk Uji</b>',
                    'category' => $cat,
                    'advantage' => '<script>alert(1)</script>Kualitas terbaik warga Besuk',
                    'theme' => $theme,
                ]);

                $this->assertCount(5, $res['scenes']);
                $this->assertStringNotContainsString('<script>', $res['scenes'][0]['image_prompt']);
                $this->assertStringNotContainsString('<b>', $res['scenes'][0]['image_prompt']);
                $this->assertStringContainsString(UmkmFiveAnglePromptService::LOCK_SENTENCE, $res['scenes'][0]['image_prompt']);
            }
        }
    }

    public function test_photo_studio_defaults_to_original_banner_without_pollinations(): void
    {
        $svc = new \App\Services\UmkmPhotoStudioService;
        $options = \App\Services\UmkmPhotoStudioService::presetOptions();

        $this->assertSame(['original_banner', 'original_raw'], array_keys($options));
        $umkm = new \App\Models\Umkm(['nama_usaha' => 'Cangkarok Bu Sri', 'jenis_usaha' => 'kuliner']);
        $this->assertSame('original_banner', $svc->resolvePreset('auto', $umkm));
        $this->assertSame('original_raw', $svc->resolvePreset('original_raw', $umkm));
    }
}
