<?php

namespace Tests\Unit;

use App\Services\WhatsApp\WaMediaDownloader;
use Illuminate\Support\Facades\Storage;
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

    public function test_validates_mp4_magic_bytes_and_stores_video_on_public_disk(): void
    {
        Storage::fake('public');

        $downloader = new WaMediaDownloader;
        $validMp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

        $this->assertTrue($downloader->isValidMp4VideoBytes($validMp4));
        $this->assertFalse($downloader->isValidMp4VideoBytes('not a video file'));
        $this->assertFalse($downloader->isValidMp4VideoBytes('short'));

        $tmpFile = tempnam(sys_get_temp_dir(), 'wa_vid_').'.mp4';
        file_put_contents($tmpFile, $validMp4);
        try {
            $saved = $downloader->storeImageOrVideo($tmpFile, 'berita/wa/test', 'social_videos/berita', 'wa_', false);
            $this->assertNotNull($saved);
            $this->assertSame('video', $saved['type']);
            $this->assertStringStartsWith('social_videos/berita/', $saved['path']);
            $this->assertTrue(Storage::disk('public')->exists($saved['path']));
        } finally {
            @unlink($tmpFile);
        }
    }
}
