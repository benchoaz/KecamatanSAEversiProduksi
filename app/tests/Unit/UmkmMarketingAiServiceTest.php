<?php

namespace Tests\Unit;

use App\Models\AppProfile;
use App\Services\UmkmMarketingAiService;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class UmkmMarketingAiServiceTest extends TestCase
{
    public function test_parses_indonesian_price_formats_accurately(): void
    {
        $service = new UmkmMarketingAiService;
        $method = new ReflectionMethod($service, 'parsePriceNumber');
        $method->setAccessible(true);

        $this->assertSame(15000, $method->invoke($service, '15rb'));
        $this->assertSame(15000, $method->invoke($service, '15k'));
        $this->assertSame(25000, $method->invoke($service, 'Rp 25.000'));
        $this->assertSame(1500, $method->invoke($service, '1.5rb'));
        $this->assertNull($method->invoke($service, ''));
        $this->assertNull($method->invoke($service, null));
    }

    public function test_enforces_three_way_ai_key_isolation(): void
    {
        $service = new UmkmMarketingAiService;
        $profile = new AppProfile([
            'google_api_key' => 'bot-secret-key-123',
            'document_ai_key' => 'doc-secret-key-456',
        ]);

        // Distinct key passes
        $service->assertIsolatedUmkmAiKey('umkm-unique-key-789', $profile);
        $this->assertTrue(true);

        // Same key as Bot AI throws
        $this->expectException(RuntimeException::class);
        $service->assertIsolatedUmkmAiKey('bot-secret-key-123', $profile);
    }

    public function test_rejects_umkm_key_matching_document_ai_key(): void
    {
        $service = new UmkmMarketingAiService;
        $profile = new AppProfile([
            'document_ai_key' => 'doc-secret-key-456',
        ]);

        $this->expectException(RuntimeException::class);
        $service->assertIsolatedUmkmAiKey('doc-secret-key-456', $profile);
    }
}
