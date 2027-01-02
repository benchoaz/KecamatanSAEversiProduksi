<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\User;
use App\Models\WaDecisionMessageLink;
use App\Models\WaSilentDigestItem;
use App\Models\WhatsappSession;
use App\Services\AI\AiRouterService;
use App\Services\WhatsApp\AiManagerRouter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiManagerPhase1RouterTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_router_feat';

    private AiTrustedNumber $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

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

        Schema::create('whatsapp_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->unique();
            $table->string('state')->nullable();
            $table->json('temp_data')->nullable();
            $table->timestamp('last_activity')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_logs', function (Blueprint $table) {
            $table->id();
            $table->string('phone');
            $table->text('message')->nullable();
            $table->string('intent')->nullable();
            $table->text('response')->nullable();
            $table->boolean('success')->default(true);
            $table->timestamps();
        });

        Schema::create('ai_memories', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->nullable();
            $table->text('context')->nullable();
            $table->timestamps();
        });

        Schema::create('wa_decision_message_links', function (Blueprint $table) {
            $table->id();
            $table->string('wa_message_id', 120)->index();
            $table->string('phone', 30)->index();
            $table->string('scope', 40)->index();
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->string('decision_group_key', 90)->index();
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by_trusted_id')->nullable();
            $table->string('resolution_action', 40)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('wa_silent_digest_items', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 40)->index();
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->string('priority', 20)->default('normal');
            $table->string('title', 180);
            $table->text('summary');
            $table->json('payload')->nullable();
            $table->timestamp('dispatched_at')->nullable();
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
            'nama_lengkap' => 'Admin IT WA',
            'username' => 'admin_it_wa',
            'password' => bcrypt('secret'),
            'status' => 'aktif',
        ]);

        $this->admin = AiTrustedNumber::create([
            'user_id' => $user->id,
            'phone_number' => '6281233334444',
            'name' => 'Admin IT',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_SISTEM_KEAMANAN],
            'pin_hash' => Hash::make('135790'),
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);

        parent::tearDown();
    }

    public function test_bantuan_is_scoped_and_free_of_markdown_backticks(): void
    {
        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::getOrCreate($this->admin->phone_number);

        $resp = $router->tryHandleExplicitCommand($this->admin->phone_number, '#bantuan', $session);
        $this->assertNotNull($resp);
        $this->assertStringNotContainsString('`', $resp['reply']);
        $this->assertStringContainsString('#server', $resp['reply']);
        $this->assertStringContainsString('#reset-ai', $resp['reply']);
    }

    public function test_bantuan_includes_content_commands_and_scopes_contributor(): void
    {
        $router = app(AiManagerRouter::class);
        $adminSession = WhatsappSession::getOrCreate($this->admin->phone_number);

        foreach (['#bantuan', '/bantuan'] as $cmd) {
            $resp = $router->tryHandleExplicitCommand($this->admin->phone_number, $cmd, $adminSession);
            $this->assertNotNull($resp);
            $this->assertStringContainsString('#berita', $resp['reply']);
            $this->assertStringContainsString('#promo', $resp['reply']);
            $this->assertStringContainsString('#video', $resp['reply']);
            $this->assertStringContainsString('#video berita', $resp['reply']);
            $this->assertStringNotContainsString('`', $resp['reply']);
            $this->assertStringNotContainsString('**', $resp['reply']);
            $this->assertStringNotContainsString('###', $resp['reply']);
        }

        $contrib = AiTrustedNumber::create([
            'phone_number' => '6281999900001',
            'name' => 'Kontributor Desa',
            'role' => AiTrustedNumber::ROLE_CONTRIBUTOR,
            'scopes' => [],
            'is_active' => true,
            'can_create_news' => false,
            'can_auto_publish_news' => false,
            'can_create_umkm_promo' => false,
            'can_auto_publish_umkm_promo' => false,
        ]);
        $contribSession = WhatsappSession::getOrCreate($contrib->phone_number);
        $contribResp = $router->tryHandleExplicitCommand($contrib->phone_number, '#bantuan', $contribSession);

        $this->assertNotNull($contribResp);
        $this->assertStringNotContainsString('#server', $contribResp['reply']);
        $this->assertStringNotContainsString('#berita', $contribResp['reply']);
        $this->assertStringNotContainsString('#promo', $contribResp['reply']);
        $this->assertStringNotContainsString('#video', $contribResp['reply']);
        $this->assertStringNotContainsString('#laporan', $contribResp['reply']);
        $this->assertStringContainsString('#catat', $contribResp['reply']);
    }

    public function test_explicit_content_prefixes_pass_through_to_wa_bot_router(): void
    {
        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::getOrCreate($this->admin->phone_number);

        foreach ([
            '#berita',
            '/berita',
            '#promo',
            '/promo',
            '#video',
            '/video',
            '#video berita #5',
            '/video umkm #3',
        ] as $cmd) {
            $resp = $router->tryHandleExplicitCommand($this->admin->phone_number, $cmd, $session);
            $this->assertNull($resp, "Expected {$cmd} to pass through to WaBotRouter");
        }
    }

    public function test_sync_requires_l2_ya_and_reset_ai_requires_l3_pin(): void
    {
        $router = app(AiManagerRouter::class);
        $aiRouter = app(AiRouterService::class);
        $session = WhatsappSession::getOrCreate($this->admin->phone_number);

        // Trip Gemini circuit breaker
        $aiRouter->recordFailure('gemini', 1, 300);
        $this->assertFalse($aiRouter->isAvailable('gemini'));

        // #sync stages L2 confirmation and does NOT reset AI circuit
        $syncStage = $router->tryHandleExplicitCommand($this->admin->phone_number, '#sync', $session);
        $this->assertSame(AiManagerRouter::STATE_CONFIRM_L2, $syncStage['state_update']);

        $syncExec = $router->tryHandleActiveState($this->admin->phone_number, 'YA', $session->fresh());
        $this->assertTrue($syncExec['success']);
        $this->assertFalse($aiRouter->isAvailable('gemini')); // still open after #sync

        // #reset-ai stages L3 PIN confirmation and resets circuit only with valid PIN
        $resetStage = $router->tryHandleExplicitCommand($this->admin->phone_number, '#reset-ai', $session->fresh());
        $this->assertSame(AiManagerRouter::STATE_CONFIRM_L3_PIN, $resetStage['state_update']);

        $resetExec = $router->tryHandleActiveState($this->admin->phone_number, '135790', $session->fresh());
        $this->assertTrue($resetExec['success']);
        $this->assertTrue($aiRouter->isAvailable('gemini'));
    }

    public function test_expired_confirmation_state_is_cleared_after_5_minutes(): void
    {
        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::getOrCreate($this->admin->phone_number);
        $session->updateState(AiManagerRouter::STATE_CONFIRM_L2, [
            'action' => 'sync',
            'params' => [],
            'expires_at_ts' => now()->subSeconds(10)->timestamp,
        ]);

        $resp = $router->tryHandleActiveState($this->admin->phone_number, 'YA', $session->fresh());
        $this->assertSame('ai_manager_confirm_expired', $resp['intent']);
        $this->assertNull($session->fresh()->state);
    }

    public function test_prune_whatsapp_data_dry_run_includes_new_tables(): void
    {
        $oldLink = WaDecisionMessageLink::create([
            'wa_message_id' => 'MSG_OLD_1',
            'phone' => '6281233334444',
            'scope' => AiTrustedNumber::SCOPE_SISTEM_KEAMANAN,
            'subject_type' => 'system_alert',
            'subject_id' => 1,
            'decision_group_key' => 'sys:1',
        ]);
        DB::table('wa_decision_message_links')->where('id', $oldLink->id)->update(['created_at' => now()->subDays(95)]);

        $oldDigest = WaSilentDigestItem::create([
            'scope' => AiTrustedNumber::SCOPE_PENGADUAN,
            'subject_type' => 'complaint',
            'subject_id' => 2,
            'title' => 'Old Digest',
            'summary' => 'Old summary',
        ]);
        DB::table('wa_silent_digest_items')->where('id', $oldDigest->id)->update(['created_at' => now()->subDays(35)]);

        $exitCode = Artisan::call('app:prune-whatsapp-data', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('1 wa_decision_message_links (>90d)', $output);
        $this->assertStringContainsString('1 wa_silent_digest_items (>30d)', $output);
    }
}
