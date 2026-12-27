<?php

namespace Tests\Unit;

use App\Models\AppProfile;
use App\Services\UmkmMarketingAiService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UmkmPromptAiRefineTest extends TestCase
{
    protected function sampleProfile(): AppProfile
    {
        return new AppProfile([
            'is_umkm_ai_active' => true,
            'umkm_ai_provider' => 'gemini',
            'umkm_ai_key' => 'fake-isolated-umkm-key',
        ]);
    }

    protected function samplePayload(): array
    {
        return [
            'engine' => 'seedance',
            'engine_label' => 'Dreamina (Seedance)',
            'media_type' => 'video',
            'aspect_ratio' => '9:16',
            'duration' => 5,
            'max_chars' => 1500,
            'negative_separate' => false,
            'has_reference_photo' => true,
            'dialect_rules' => 'Start with @Image1.',
            'product_data' => [
                'product_name' => 'Cangkarok Gurih',
                'category' => 'Kuliner & camilan',
                'business_type' => 'Kuliner',
                'village' => 'Besuk Kidul',
                'product_description' => 'Camilan renyah dari desa.',
                'operator_notes' => 'tambah daun pisang',
            ],
            'drafts' => [
                ['label' => 'Uap hangat', 'prompt' => '@Image1 is the hero product.'],
            ],
        ];
    }

    public function test_refine_media_prompt_returns_structured_variants_on_valid_json(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'variants' => [[
                                    'label' => 'Cahaya pagi renyah',
                                    'prompt' => '@Image1 is the hero product. Keep the exact packaging and label unchanged. Warm teak table with a banana leaf. 0s-5s slow push-in. Audio: soft acoustic. No on-screen text, no watermark.',
                                    'negative_prompt' => '',
                                    'audio_cue' => 'soft acoustic guitar',
                                    'explanation_id' => 'Kamera mendekat pelan ke produk di atas meja kayu dengan daun pisang.',
                                ]],
                                'vision' => [
                                    'container' => 'standing pouch',
                                    'dominant_colors' => 'warm brown and red',
                                    'material' => 'plastic pouch',
                                    'has_label_text' => true,
                                ],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $service = new UmkmMarketingAiService;
        $result = $service->refineMediaPrompt($this->samplePayload(), null, $this->sampleProfile());

        $this->assertNotNull($result);
        $this->assertSame('gemini', $result['provider']);
        $this->assertFalse($result['used_vision']);
        $this->assertCount(1, $result['variants']);
        $this->assertSame('Cahaya pagi renyah', $result['variants'][0]['label']);
        $this->assertStringContainsString('@Image1', $result['variants'][0]['prompt']);
        $this->assertSame('standing pouch', $result['vision']['container']);
    }

    public function test_refine_media_prompt_returns_null_on_http_error(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => 'server error'], 500),
        ]);

        $service = new UmkmMarketingAiService;
        $result = $service->refineMediaPrompt($this->samplePayload(), null, $this->sampleProfile());

        $this->assertNull($result);
    }

    public function test_refine_media_prompt_returns_null_on_invalid_json(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'bukan json sama sekali']],
                    ],
                ]],
            ], 200),
        ]);

        $service = new UmkmMarketingAiService;
        $result = $service->refineMediaPrompt($this->samplePayload(), null, $this->sampleProfile());

        $this->assertNull($result);
    }
}
