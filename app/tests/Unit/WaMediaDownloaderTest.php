<?php

namespace Tests\Unit;

use App\Services\WhatsApp\WaMediaDownloader;
use ReflectionMethod;
use Tests\TestCase;

class WaMediaDownloaderTest extends TestCase
{
    public function test_blocks_private_and_metadata_ips_against_ssrf(): void
    {
        $downloader = new WaMediaDownloader;
        $method = new ReflectionMethod($downloader, 'isSafeMediaUrl');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($downloader, 'http://127.0.0.1/secret'));
        $this->assertFalse($method->invoke($downloader, 'http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse($method->invoke($downloader, 'http://192.168.1.1/admin'));
        $this->assertFalse($method->invoke($downloader, 'http://10.0.0.5/internal'));
    }

    public function test_allows_internal_configured_gowa_host(): void
    {
        config(['services.gowa.url' => 'http://gowa:3000']);

        $downloader = new WaMediaDownloader;
        $method = new ReflectionMethod($downloader, 'isSafeMediaUrl');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($downloader, 'http://gowa:3000/statics/media/photo.jpg'));
    }
}
