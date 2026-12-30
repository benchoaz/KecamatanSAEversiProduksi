<?php

namespace Tests\Unit;

use App\Models\AppProfile;
use App\Services\DocumentForensics\DocumentAuditPipelineService;
use App\Services\DocumentForensics\DocumentPreprocessorService;
use App\Services\DocumentForensics\ForensicClientService;
use App\Services\DocumentScreeningService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class DocumentAuditFailoverTest extends TestCase
{
    private function makeTestablePipeline(): object
    {
        $screening = new DocumentScreeningService;
        $preprocessor = new DocumentPreprocessorService($screening);
        $forensic = new ForensicClientService;

        return new class($screening, $preprocessor, $forensic) extends DocumentAuditPipelineService
        {
            public function exposeUnifiedAiAudit(
                string $primaryProvider,
                string $baseUrl,
                string $apiKey,
                string $imageB64,
                string $imageMime,
                ?string $elaHeatmapB64,
                array $preLayer0,
                array $forensicDb,
                array $context,
                AppProfile $profile
            ): array {
                return $this->runUnifiedAiAudit(
                    $primaryProvider,
                    $baseUrl,
                    $apiKey,
                    $imageB64,
                    $imageMime,
                    $elaHeatmapB64,
                    $preLayer0,
                    $forensicDb,
                    $context,
                    $profile
                );
            }
        };
    }

    public function test_fails_over_to_openai_vision_when_gemini_returns_503(): void
    {
        $validJson = json_encode([
            'skor_visual' => 23,
            'keyakinan' => 88,
            'tipe_dokumen_fisik' => 'berwarna',
            'kualitas_gambar' => 'jelas',
            'watermark_pemindai' => false,
            'indikasi_edit_teks' => [],
            'data_ekstraksi' => ['jenis_dokumen' => 'KTP-el'],
            'temuan_auditor' => ['Dokumen tampak rapi dan terbaca jelas.'],
        ]);

        Http::fake([
            'https://gemini-proxy.test/v1beta/models/*' => Http::response([
                'error' => ['message' => 'This model is currently experiencing high demand.'],
            ], 503),
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['content' => $validJson]],
                ],
                'usage' => ['prompt_tokens' => 400, 'completion_tokens' => 120, 'total_tokens' => 520],
            ], 200),
        ]);

        $profile = new AppProfile([
            'openai_api_key' => 'sk-test-openai-key',
            'zhipu_api_key' => 'zai-test-key',
        ]);

        $pipeline = $this->makeTestablePipeline();
        $res = $pipeline->exposeUnifiedAiAudit(
            'gemini',
            'https://gemini-proxy.test',
            'gemini-test-key',
            base64_encode('fake-jpeg-bytes'),
            'image/jpeg',
            null,
            ['metadata' => []],
            ['mode' => ['mode_fisik' => 'berwarna']],
            [],
            $profile
        );

        $this->assertSame('openai', $res['provider']);
        $this->assertSame('gpt-4o-mini (failover)', $res['model']);
        $this->assertSame(23, $res['data']['skor_visual']);
        $this->assertSame(520, $res['usage']['total_tokens']);
    }

    public function test_fails_over_to_zai_glm_vision_when_gemini_and_openai_fail(): void
    {
        $validJson = json_encode([
            'skor_visual' => 21,
            'keyakinan' => 82,
            'tipe_dokumen_fisik' => 'berwarna',
            'kualitas_gambar' => 'jelas',
            'watermark_pemindai' => false,
            'indikasi_edit_teks' => [],
            'data_ekstraksi' => ['jenis_dokumen' => 'Kartu Keluarga'],
            'temuan_auditor' => ['Tata letak konsisten.'],
        ]);

        Http::fake([
            'https://gemini-proxy.test/v1beta/models/*' => Http::response([
                'error' => ['message' => 'This model is currently experiencing high demand.'],
            ], 503),
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded'],
            ], 429),
            'https://api.z.ai/api/paas/v4/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['content' => $validJson]],
                ],
                'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 100, 'total_tokens' => 400],
            ], 200),
        ]);

        $profile = new AppProfile([
            'openai_api_key' => 'sk-test-openai-key',
            'zhipu_api_key' => 'zai-test-key',
        ]);

        $pipeline = $this->makeTestablePipeline();
        $res = $pipeline->exposeUnifiedAiAudit(
            'gemini',
            'https://gemini-proxy.test',
            'gemini-test-key',
            base64_encode('fake-jpeg-bytes'),
            'image/jpeg',
            null,
            ['metadata' => []],
            ['mode' => ['mode_fisik' => 'berwarna']],
            [],
            $profile
        );

        $this->assertSame('zai', $res['provider']);
        $this->assertSame('glm-4.6v-flash (failover)', $res['model']);
        $this->assertSame('Kartu Keluarga', $res['data']['data_ekstraksi']['jenis_dokumen']);
    }

    public function test_throws_friendly_indonesian_message_when_all_providers_fail_with_503(): void
    {
        Http::fake([
            'https://gemini-proxy.test/v1beta/models/*' => Http::response([
                'error' => ['message' => 'This model is currently experiencing high demand.'],
            ], 503),
        ]);

        $profile = new AppProfile;
        $pipeline = $this->makeTestablePipeline();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Server AI Gemini sedang mengalami lonjakan trafik sementara (HTTP 503)');

        $pipeline->exposeUnifiedAiAudit(
            'gemini',
            'https://gemini-proxy.test',
            'gemini-test-key',
            base64_encode('fake-jpeg-bytes'),
            'image/jpeg',
            null,
            ['metadata' => []],
            ['mode' => ['mode_fisik' => 'berwarna']],
            [],
            $profile
        );
    }
}
