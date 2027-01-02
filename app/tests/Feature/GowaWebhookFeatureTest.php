<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\WhatsappController;
use App\Jobs\ProcessIncomingWhatsappMessage;
use App\Models\WahaN8nSetting;
use App\Support\ModelCache;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GowaWebhookFeatureTest extends TestCase
{
    private const TEST_SECRET = 'besuksae-test-hmac-secret-2026';

    private const BOT_NUMBER = '6289900001111';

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
            'bot_number' => self::BOT_NUMBER,
            'bot_enabled' => true,
        ]);
        $setting->exists = true;

        ModelCache::rememberModel('waha_n8n_settings', 3600, WahaN8nSetting::class, fn () => $setting);
    }

    private function postSignedGowa(array $payload, ?string $overrideSignature = null)
    {
        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sig = $overrideSignature ?? ('sha256='.hash_hmac('sha256', (string) $rawBody, self::TEST_SECRET));

        return $this->call(
            'POST',
            '/api/whatsapp/gowa-webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $sig,
            ],
            (string) $rawBody
        );
    }

    public function test_rejects_invalid_hmac_signature_with_401(): void
    {
        Bus::fake();

        $resp = $this->postSignedGowa([
            'event' => 'message',
            'from' => '6281234567890@s.whatsapp.net',
            'message' => ['id' => 'MSG_BAD_SIG', 'text' => 'MENU'],
        ], 'sha256=deadbeefinvalid');

        $resp->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Invalid webhook signature',
            ]);

        Bus::assertNothingDispatched();
    }

    public function test_valid_signed_citizen_message_queues_whatsapp_job_and_deduplicates_retries(): void
    {
        Bus::fake();

        $payload = [
            'event' => 'message',
            'from' => '081234567890@s.whatsapp.net',
            'from_me' => false,
            'message' => [
                'id' => 'MSG_UNIQ_001',
                'text' => 'syarat kk baru',
            ],
        ];

        $first = $this->postSignedGowa($payload);
        $first->assertStatus(200)
            ->assertJson([
                'success' => true,
                'queued' => true,
            ]);

        Bus::assertDispatched(ProcessIncomingWhatsappMessage::class, function (ProcessIncomingWhatsappMessage $job) {
            return $job->phone === '6281234567890'
                && $job->text === 'syarat kk baru'
                && $job->msgId === 'MSG_UNIQ_001'
                && $job->queue === 'whatsapp';
        });

        // Second retry with identical message ID must be deduplicated without dispatching a second job
        $second = $this->postSignedGowa($payload);
        $second->assertStatus(200)
            ->assertJson([
                'success' => true,
                'duplicate' => true,
            ]);

        Bus::assertDispatchedTimes(ProcessIncomingWhatsappMessage::class, 1);
    }

    public function test_ignores_group_broadcast_self_and_non_message_events(): void
    {
        Bus::fake();

        // 1. WhatsApp Group (@g.us)
        $this->postSignedGowa([
            'event' => 'message',
            'from' => '12036302999999@g.us',
            'message' => ['id' => 'GRP_1', 'text' => 'halo grup'],
        ])->assertStatus(200)->assertJson(['ignored' => true]);

        // 2. Status Broadcast
        $this->postSignedGowa([
            'event' => 'message',
            'from' => 'status@broadcast',
            'message' => ['id' => 'STS_1', 'text' => 'status wa'],
        ])->assertStatus(200)->assertJson(['ignored' => true]);

        // 3. Self-loop (bot's own phone number)
        $this->postSignedGowa([
            'event' => 'message',
            'from' => self::BOT_NUMBER.'@s.whatsapp.net',
            'message' => ['id' => 'SELF_1', 'text' => 'MENU'],
        ])->assertStatus(200)->assertJson(['ignored' => true, 'reason' => 'self_number']);

        // 4. Non-message event (receipt/ack)
        $this->postSignedGowa([
            'event' => 'message.ack',
            'from' => '6281234567890@s.whatsapp.net',
        ])->assertStatus(200)->assertJson(['ignored' => true, 'reason' => 'non_message_event']);

        Bus::assertNothingDispatched();
    }

    public function test_whatsapp_health_endpoint_returns_active_provider(): void
    {
        $this->getJson('/api/whatsapp/health')
            ->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
                'service' => 'whatsapp-bot-brain',
                'provider' => 'gowa',
            ]);
    }

    public function test_shared_contact_vcard_extracts_phone_and_dispatches_job(): void
    {
        Bus::fake();

        $resp = $this->postSignedGowa([
            'event' => 'message',
            'payload' => [
                'id' => 'MSG_CONTACT_001',
                'from' => '6282231203765@s.whatsapp.net',
                'is_from_me' => false,
                'contact' => [
                    'display_name' => 'Anakku Meera',
                    'vcard' => "BEGIN:VCARD\nVERSION:3.0\nFN:Anakku Meera\nTEL;type=CELL;waid=6281299741401:+62 812-9974-1401\nEND:VCARD",
                ],
            ],
        ]);

        $resp->assertStatus(200)
            ->assertJson([
                'success' => true,
                'queued' => true,
            ]);

        Bus::assertDispatched(ProcessIncomingWhatsappMessage::class, function (ProcessIncomingWhatsappMessage $job) {
            return $job->phone === '6282231203765'
                && $job->text === '6281299741401';
        });
    }

    public function test_sanitize_message_for_log_redacts_pin_without_corrupting_normal_text(): void
    {
        $this->assertSame(
            'Paket wa [PIN_REDACTED]',
            WhatsappController::sanitizeMessageForLog('Paket wa 243411')
        );
        $this->assertSame(
            'YA [PIN_REDACTED]',
            WhatsappController::sanitizeMessageForLog('YA 135790')
        );
        $this->assertSame(
            'TERBIT TIKTOK SAJA [PIN_REDACTED]',
            WhatsappController::sanitizeMessageForLog('TERBIT TIKTOK SAJA 654321')
        );
        $this->assertSame(
            '[PIN_REDACTED]',
            WhatsappController::sanitizeMessageForLog('243411', 'AI_MGR_CONFIRM_L3_PIN')
        );
        $this->assertSame(
            'batal',
            WhatsappController::sanitizeMessageForLog('batal', 'AI_MGR_CONFIRM_L3_PIN')
        );
        $this->assertSame(
            'Ojek online - 10000',
            WhatsappController::sanitizeMessageForLog('Ojek online - 10000')
        );
    }
}
