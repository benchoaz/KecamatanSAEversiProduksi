<?php

namespace Tests\Feature;

use App\Jobs\ProcessIncomingWhatsappMessage;
use App\Models\WahaN8nSetting;
use App\Services\WhatsApp\WaMediaDownloader;
use App\Support\ModelCache;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class GowaPdfPipelineAndSignedPreviewTest extends TestCase
{
    private const TEST_SECRET = 'besuksae-pdf-pipeline-secret-2026';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.gowa.webhook_secret' => self::TEST_SECRET,
            'queue.default' => 'redis',
        ]);

        $setting = new WahaN8nSetting([
            'active_provider' => 'gowa',
            'bot_number' => '6289900001111',
            'bot_enabled' => true,
        ]);
        $setting->exists = true;
        ModelCache::rememberModel('waha_n8n_settings', 3600, WahaN8nSetting::class, fn () => $setting);
    }

    public function test_gowa_webhook_extracts_document_media_path(): void
    {
        Bus::fake();

        $payload = [
            'event' => 'message',
            'from' => '6281234567890@s.whatsapp.net',
            'message' => [
                'id' => 'MSG_PDF_DOC_1',
                'document' => [
                    'media_path' => 'statics/media/hasil-kk.pdf',
                    'caption' => 'PDF hasil',
                ],
            ],
        ];
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $sig = 'sha256='.hash_hmac('sha256', (string) $raw, self::TEST_SECRET);

        $resp = $this->call('POST', '/api/whatsapp/gowa-webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], (string) $raw);

        $resp->assertOk()->assertJson(['success' => true, 'queued' => true]);

        Bus::assertDispatched(ProcessIncomingWhatsappMessage::class, function (ProcessIncomingWhatsappMessage $job) {
            return $job->hasMedia === true
                && $job->mediaPath === 'statics/media/hasil-kk.pdf';
        });
    }

    public function test_store_private_pdf_validates_magic_header_js_payload_and_size(): void
    {
        Storage::fake('local');
        $downloader = new WaMediaDownloader;

        // 1. Valid PDF
        $validPdf = tempnam(sys_get_temp_dir(), 'bsk_ok_');
        file_put_contents($validPdf, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF");
        $ok = $downloader->storePrivatePdf($validPdf);
        @unlink($validPdf);

        $this->assertTrue($ok['ok']);
        Storage::disk('local')->assertExists($ok['path']);

        // 2. Fake non-PDF content
        $fakePdf = tempnam(sys_get_temp_dir(), 'bsk_fake_');
        file_put_contents($fakePdf, 'NOT A PDF FILE');
        $failMagic = $downloader->storePrivatePdf($fakePdf);
        @unlink($fakePdf);

        $this->assertFalse($failMagic['ok']);

        // 3. PDF containing /JavaScript action
        $malPdf = tempnam(sys_get_temp_dir(), 'bsk_js_');
        file_put_contents($malPdf, "%PDF-1.7\n1 0 obj << /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF");
        $failJs = $downloader->storePrivatePdf($malPdf);
        @unlink($malPdf);

        $this->assertFalse($failJs['ok']);

        // 4. Oversized > 5 MB
        $bigPdf = tempnam(sys_get_temp_dir(), 'bsk_big_');
        file_put_contents($bigPdf, '%PDF-1.4'.str_repeat('A', WaMediaDownloader::MAX_PDF_BYTES + 10));
        $failSize = $downloader->storePrivatePdf($bigPdf);
        @unlink($bigPdf);

        $this->assertFalse($failSize['ok']);
    }

    public function test_signed_preview_controller_sets_security_headers_and_rejects_unsigned(): void
    {
        // Unsigned request must be rejected 403
        $this->get('/s/security_snapshot/1')->assertStatus(403);

        // Create temporary snapshot file
        $snapPath = storage_path('app/system_health_snapshot.json');
        $existed = is_file($snapPath);
        $backupContent = $existed ? file_get_contents($snapPath) : null;
        file_put_contents($snapPath, json_encode(['containers_healthy' => 12, 'containers_total' => 12]));

        try {
            $signedUrl = URL::temporarySignedRoute('signed.preview', now()->addMinutes(30), [
                'type' => 'security_snapshot',
                'id' => 1,
            ]);

            $resp = $this->get($signedUrl);
            $resp->assertOk()
                ->assertJson(['containers_healthy' => 12, 'containers_total' => 12]);

            $this->assertStringContainsString('no-store', (string) $resp->headers->get('Cache-Control'));
            $this->assertSame('noindex, nofollow', $resp->headers->get('X-Robots-Tag'));
            $this->assertSame('no-referrer', $resp->headers->get('Referrer-Policy'));
        } finally {
            if ($existed && $backupContent !== null) {
                file_put_contents($snapPath, $backupContent);
            } else {
                @unlink($snapPath);
            }
        }
    }
}
