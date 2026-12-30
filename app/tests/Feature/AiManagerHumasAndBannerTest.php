<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\Announcement;
use App\Models\AppProfile;
use App\Models\Berita;
use App\Models\NewsBanner;
use App\Models\User;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\AiManagerDispatcher;
use App\Services\WhatsApp\AiManagerRouter;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiManagerHumasAndBannerTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_humas';

    private User $admin;

    private AiTrustedNumber $humas;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 28, 10, 0, 0, 'Asia/Jakarta'));
        Cache::flush();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('region_level')->nullable();
            $table->string('public_url')->nullable();
            $table->boolean('wa_manager_enabled')->default(true);
            $table->boolean('wa_quiet_hours_enabled')->default(true);
            $table->timestamps();
        });
        Schema::create('waha_n8n_settings', function (Blueprint $table) {
            $table->id();
            $table->string('active_provider')->default('gowa');
            $table->string('waha_api_url')->default('http://gowa.test');
            $table->boolean('bot_enabled')->default(true);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('username')->unique();
            $table->string('password');
            $table->string('status')->default('aktif');
            $table->timestamps();
        });
        Schema::create('ai_trusted_numbers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('phone_number')->unique();
            $table->string('lid_identifier')->nullable();
            $table->string('telegram_chat_id', 32)->nullable();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('role')->default('editor');
            $table->json('scopes')->nullable();
            $table->string('pin_hash')->nullable();
            $table->unsignedTinyInteger('pin_failed_attempts')->default(0);
            $table->timestamp('pin_locked_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('on_duty')->default(true);
            $table->timestamps();
        });
        Schema::create('wa_decision_message_links', function (Blueprint $table) {
            $table->id();
            $table->string('wa_message_id', 120);
            $table->string('phone', 30);
            $table->string('scope', 40);
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_uuid', 64)->nullable();
            $table->string('decision_group_key', 90);
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by_trusted_id')->nullable();
            $table->string('resolution_action', 40)->nullable();
            $table->timestamp('expires_at')->nullable();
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
        Schema::create('berita', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->string('slug')->nullable();
            $table->text('ringkasan')->nullable();
            $table->text('konten')->nullable();
            $table->string('kategori')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->json('five_w_one_h')->nullable();
            $table->string('source_type')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('news_distribution_targets', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('is_default_selected')->default(false);
            $table->timestamps();
        });
        Schema::create('news_distribution_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('berita_id');
            $table->string('status')->default('failed');
            $table->timestamps();
        });
        Schema::create('social_media_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('platform')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
        Schema::create('news_banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('image_path')->nullable();
            $table->string('link_url')->nullable();
            $table->string('position')->default('top');
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('content')->nullable();
            $table->string('target_type')->default('public');
            $table->string('display_mode')->default('banner');
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('url')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        AppProfile::create(['app_name' => 'BesukSAE', 'region_name' => 'Besuk', 'region_level' => 'kecamatan', 'public_url' => 'https://kecamatanbesuk.web.id']);
        DB::table('waha_n8n_settings')->insert(['active_provider' => 'gowa', 'waha_api_url' => 'http://gowa.test', 'bot_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->admin = User::create([
            'nama_lengkap' => 'Admin Humas',
            'username' => 'humas',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
        ]);
        $this->humas = AiTrustedNumber::create([
            'user_id' => $this->admin->id,
            'phone_number' => '6281234568101',
            'name' => 'Tim Humas',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_HUMAS_BERITA],
            'is_active' => true,
            'on_duty' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);
        parent::tearDown();
    }

    public function test_berita_publish_and_banner_and_announcement_controls(): void
    {
        $n = 0;
        Http::fake([
            'http://gowa.test/*' => function ($req) use (&$n) {
                if (str_contains($req->url(), '/send/message')) {
                    $n++;

                    return Http::response(['results' => ['message_id' => "hmsg_{$n}"]], 200);
                }

                return Http::response(['results' => []], 200);
            },
        ]);

        $berita = Berita::create([
            'judul' => 'Rakor Layanan Publik Kecamatan Besuk',
            'kategori' => 'Berita Kecamatan',
            'status' => 'draft',
        ]);

        $this->assertSame(1, app(AiManagerDispatcher::class)->dispatchBeritaCard($berita));
        $link = WaDecisionMessageLink::where('subject_type', 'berita')->first();

        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->humas->phone_number]);
        $router->tryHandleCardReply($this->humas->phone_number, 'TERBITKAN', $session, null, false, 'n1', $link->wa_message_id);
        $res = $router->tryHandleActiveState($this->humas->phone_number, 'YA', $session->fresh());

        $this->assertTrue($res['success']);
        $this->assertSame('published', $berita->fresh()->status);
        $this->assertSame($this->admin->id, $berita->fresh()->reviewed_by);

        // Banner 4-slot status & toggle
        $banner = NewsBanner::create(['title' => 'Banner HUT RI', 'position' => 'top', 'is_active' => true]);
        $list = $router->tryHandleExplicitCommand($this->humas->phone_number, '#banner', $session->fresh());
        $this->assertStringContainsString('Banner HUT RI', $list['reply']);
        $this->assertStringNotContainsString('`', $list['reply']);

        $router->tryHandleExplicitCommand($this->humas->phone_number, "TOGGLE BANNER {$banner->id}", $session->fresh());
        $toggled = $router->tryHandleActiveState($this->humas->phone_number, 'YA', $session->fresh());
        $this->assertTrue($toggled['success']);
        $this->assertFalse((bool) $banner->fresh()->is_active);

        // Announcement list & deactivate
        $ann = Announcement::create(['title' => 'Libur Cuti Bersama', 'content' => 'Tutup', 'is_active' => true]);
        $annList = $router->tryHandleExplicitCommand($this->humas->phone_number, '#pengumuman', $session->fresh());
        $this->assertStringContainsString('Libur Cuti Bersama', $annList['reply']);

        $router->tryHandleExplicitCommand($this->humas->phone_number, "NONAKTIFKAN PENGUMUMAN {$ann->id}", $session->fresh());
        $deact = $router->tryHandleActiveState($this->humas->phone_number, 'YA', $session->fresh());
        $this->assertTrue($deact['success']);
        $this->assertFalse((bool) $ann->fresh()->is_active);
    }
}
