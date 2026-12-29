<?php

namespace Tests\Unit;

use App\Services\DocumentForensics\ForensicClientService;
use Tests\TestCase;

class ForensicClientServiceTest extends TestCase
{
    public function test_reads_base_url_from_config_services(): void
    {
        config(['services.forensic.url' => 'http://forensic:8001/']);

        $client = new ForensicClientService;
        $this->assertSame('http://forensic:8001', $client->getBaseUrl());
    }

    public function test_returns_graceful_fallback_when_file_missing(): void
    {
        $client = new ForensicClientService;
        $res = $client->analyzeImage('/non-existent-path/missing.jpg');

        $this->assertFalse($res['available']);
        $this->assertArrayHasKey('fallback_reason', $res);
    }

    public function test_verify_pdf_signature_returns_graceful_fallback_when_file_missing(): void
    {
        $client = new ForensicClientService;
        $res = $client->verifyPdfSignature('/non-existent-path/missing.pdf');

        $this->assertFalse($res['available']);
        $this->assertFalse($res['checked']);
        $this->assertSame('unavailable', $res['engine']);
    }
}
