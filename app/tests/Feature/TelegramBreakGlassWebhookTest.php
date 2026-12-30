<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\User;
use App\Models\WahaN8nSetting;
use App\Services\Security\SecurityControlService;
use App\Support\ModelCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TelegramBreakGlassWebhookTest extends TestCase
{
    private const TG_SECRET = 'tg-break-glass-secret-2026-very-strong';

    private const GOWA_SECRET = 'gowa-hmac-secret-2026';

    private const ADMIN_CHAT_ID = '1122334455';

    private string $originalDefault;

    private string $conn = 'sqlite_tg_bg_feat';

    private AiTrustedNumber $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
            '*' => Http::response(['results' => ['data' => [['id' => 'dev-1']]]], 200),
        ]);

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Config::set('services.telegram_security.bot_token', 'fake-test-bot-token');
        Config::set('services.telegram_security.chat_ids', [self::ADMIN_CHAT_ID]);
        Config::set('services.telegram_security.allowed_chat_ids', [self::ADMIN_CHAT_ID]);
        Config::set('services.telegram_security.webhook_secret', self::TG_SECRET);
        Config::set('services.gowa.webhook_secret', self::GOWA_SECRET);

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('username')->unique();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('status')->default('aktif');
            $table->timestamp('last_login')->nullable();
            $table->timestamp('force_logout_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_trusted_numbers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('phone_number')->unique();
            $table->string('lid_identifier')->nullable();
            $table->string('telegram_chat_id', 32)->nullable()->unique();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('role')->default('super_admin');
            $table->json('scopes')->nullable();
            $table->string('pin_hash')->nullable();
            $table->unsignedTinyInteger('pin_failed_attempts')->default(0);
            $table->timestamp('pin_locked_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('on_duty')->default(true);
            $table->boolean('can_create_news')->default(false);
            $table->boolean('can_auto_publish_news')->default(false);
            $table->boolean('can_create_umkm_promo')->default(false);
            $table->boolean('can_auto_publish_umkm_promo')->default(false);
            $table->timestamp('last_command_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('security_controls', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32)->index();
            $table->string('target', 64)->index();
            $table->string('reason', 255)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('created_by_trusted_id')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_command_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('trusted_number_id')->nullable();
            $table->string('phone_number')->nullable();
            $table->text('raw_message')->nullable();
            $table->string('parsed_action')->nullable();
            $table->json('parsed_payload')->nullable();
            $table->unsignedBigInteger('target_memory_id')->nullable();
            $table->string('execution_status')->nullable();
            $table->text('response_summary')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        $user = User::create([
            'nama_lengkap' => 'Admin IT Keamanan',
            'username' => 'admin_it_tg',
            'password' => bcrypt('secret'),
            'status' => 'aktif',
        ]);

        $this->admin = AiTrustedNumber::create([
            'user_id' => $user->id,
            'phone_number' => '6281200009999',
            'telegram_chat_id' => self::ADMIN_CHAT_ID,
            'name' => 'Admin IT',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_SISTEM_KEAMANAN],
            'pin_hash' => Hash::make('654321'),
            'is_active' => true,
        ]);

        $setting = new WahaN8nSetting([
            'active_provider' => 'gowa',
            'bot_number' => '6289900001111',
            'bot_enabled' => true,
        ]);
        $setting->exists = true;
        ModelCache::rememberModel('waha_n8n_settings', 3600, WahaN8nSetting::class, fn () => $setting);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);

        parent::tearDown();
    }

    private function postTelegram(string $chatId, string $text, ?string $secret = self::TG_SECRET)
    {
        $headers = ['Accept' => 'application/json'];
        if ($secret !== null) {
            $headers['X-Telegram-Bot-Api-Secret-Token'] = $secret;
        }

        return $this->postJson('/api/telegram/security-webhook', [
            'message' => [
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'text' => $text,
            ],
        ], $headers);
    }

    public function test_rejects_missing_or_invalid_telegram_secret_with_401(): void
    {
        $this->postTelegram(self::ADMIN_CHAT_ID, '/server', 'wrong-secret')->assertStatus(401);
        $this->postTelegram(self::ADMIN_CHAT_ID, '/server', null)->assertStatus(401);
    }

    public function test_ignores_unlisted_chat_id_silently(): void
    {
        $resp = $this->postTelegram('999999999', '/kunci_gowa');
        $resp->assertOk()->assertJson(['ok' => true, 'ignored' => true]);
        $this->assertFalse(app(SecurityControlService::class)->isGowaWebhookLocked());
    }

    public function test_kunci_and_buka_gowa_via_telegram_controls_gowa_webhook_http_503(): void
    {
        Bus::fake();

        // 1. /server & /status_gowa reply cleanly
        $this->postTelegram(self::ADMIN_CHAT_ID, '/server')->assertOk()->assertJson(['ok' => true]);
        $this->postTelegram(self::ADMIN_CHAT_ID, '/status_gowa')->assertOk()->assertJson(['ok' => true]);

        // 2. Stage & confirm /kunci_gowa with PIN
        $this->postTelegram(self::ADMIN_CHAT_ID, '/kunci_gowa')->assertOk();
        $this->assertFalse(app(SecurityControlService::class)->isGowaWebhookLocked());

        $this->postTelegram(self::ADMIN_CHAT_ID, '654321')->assertOk();
        $this->assertTrue(app(SecurityControlService::class)->isGowaWebhookLocked());

        // 3. Valid signed GOWA webhook is now blocked with HTTP 503
        $body = json_encode([
            'event' => 'message',
            'from' => '6281234567890@s.whatsapp.net',
            'message' => ['id' => 'LOCK_TEST_1', 'text' => 'MENU'],
        ]);
        $sig = 'sha256='.hash_hmac('sha256', (string) $body, self::GOWA_SECRET);
        $gowaResp = $this->call('POST', '/api/whatsapp/gowa-webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], (string) $body);
        $gowaResp->assertStatus(503);
        Bus::assertNothingDispatched();

        // 4. Unlock via /buka_gowa + PIN
        $this->postTelegram(self::ADMIN_CHAT_ID, '/buka_gowa')->assertOk();
        $this->postTelegram(self::ADMIN_CHAT_ID, 'YA 654321')->assertOk();
        $this->assertFalse(app(SecurityControlService::class)->isGowaWebhookLocked());
    }

    public function test_shared_three_strike_pin_lockout_on_telegram(): void
    {
        $this->postTelegram(self::ADMIN_CHAT_ID, '/kunci_gowa')->assertOk();
        $this->postTelegram(self::ADMIN_CHAT_ID, '111111')->assertOk();
        $this->postTelegram(self::ADMIN_CHAT_ID, '222222')->assertOk();
        $this->postTelegram(self::ADMIN_CHAT_ID, '333333')->assertOk();

        $this->admin->refresh();
        $this->assertTrue($this->admin->isPinLocked());
        $this->assertFalse(app(SecurityControlService::class)->isGowaWebhookLocked());
    }
}
