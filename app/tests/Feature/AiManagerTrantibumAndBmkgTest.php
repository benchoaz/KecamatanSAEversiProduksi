<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\TrantibumKejadian;
use App\Models\TrantibumRelawan;
use App\Models\User;
use App\Models\WaDecisionMessageLink;
use App\Models\WahaN8nSetting;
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

class AiManagerTrantibumAndBmkgTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_trantibum';

    private AiTrustedNumber $trantibum;

    private AiTrustedNumber $camat;

    protected function setUp(): void
    {
        parent::setUp();

        // Set late night (23:00 WIB) to prove emergency events bypass quiet hours!
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 23, 0, 0, 'Asia/Jakarta'));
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
            $table->boolean('is_weather_alert_enabled')->default(true);
            $table->boolean('is_earthquake_alert_enabled')->default(true);
            $table->timestamp('last_weather_alert_check')->nullable();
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
        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('nama_desa');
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
        Schema::create('trantibum_kejadians', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('kategori')->nullable();
            $table->string('jenis_kejadian');
            $table->timestamp('waktu_kejadian')->nullable();
            $table->text('kronologi')->nullable();
            $table->text('dampak_kerusakan')->nullable();
            $table->text('kondisi_mutakhir')->nullable();
            $table->text('upaya_penanganan')->nullable();
            $table->string('status')->default('dilaporkan');
            $table->timestamps();
        });
        Schema::create('trantibum_relawans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('nama');
            $table->string('jabatan')->nullable();
            $table->boolean('status_aktif')->default(false);
            $table->timestamps();
        });

        AppProfile::create(['app_name' => 'BesukSAE', 'region_name' => 'Besuk', 'region_level' => 'kecamatan', 'public_url' => 'https://kecamatanbesuk.web.id']);
        WahaN8nSetting::create(['active_provider' => 'gowa', 'waha_api_url' => 'http://gowa.test', 'bot_enabled' => true, 'is_weather_alert_enabled' => true, 'is_earthquake_alert_enabled' => true]);
        DB::table('desa')->insert(['id' => 1, 'nama_desa' => 'Krampilan', 'created_at' => now(), 'updated_at' => now()]);

        $u = User::create([
            'nama_lengkap' => 'Kasi Trantibum',
            'username' => 'trantibum',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
        ]);
        $this->trantibum = AiTrustedNumber::create([
            'user_id' => $u->id,
            'phone_number' => '6281234568201',
            'name' => 'Kasi Trantibum',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_TRANTIBUM],
            'is_active' => true,
            'on_duty' => true,
        ]);
        $this->camat = AiTrustedNumber::create([
            'user_id' => $u->id,
            'phone_number' => '6281234568202',
            'name' => 'Camat Besuk',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_CAMAT],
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

    public function test_emergency_kejadian_bypasses_quiet_hours_and_ccs_camat(): void
    {
        $sent = [];
        $n = 0;
        Http::fake([
            'http://gowa.test/*' => function ($req) use (&$sent, &$n) {
                if (str_contains($req->url(), '/send/message')) {
                    $n++;
                    $sent[] = $req->data();

                    return Http::response(['results' => ['message_id' => "tmsg_{$n}"]], 200);
                }

                return Http::response(['results' => []], 200);
            },
        ]);

        $kjd = TrantibumKejadian::create([
            'desa_id' => 1,
            'kategori' => 'Bencana',
            'jenis_kejadian' => 'Banjir Luapan Sungai',
            'waktu_kejadian' => now(),
            'kronologi' => 'Air meluap ke jalan desa setinggi 50 cm.',
            'status' => 'dilaporkan',
        ]);

        // Must send to BOTH trantibum & camat despite 23:00 WIB quiet hours
        $count = app(AiManagerDispatcher::class)->dispatchTrantibumKejadianCard($kjd);
        $this->assertSame(2, $count);
        $this->assertStringContainsString('DARURAT', (string) ($sent[0]['message'] ?? ''));

        $link = WaDecisionMessageLink::where('subject_type', 'trantibum_kejadian')->first();
        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->trantibum->phone_number]);

        $router->tryHandleCardReply($this->trantibum->phone_number, 'VERIFIKASI', $session, null, false, 'k1', $link->wa_message_id);
        $res = $router->tryHandleActiveState($this->trantibum->phone_number, 'YA', $session->fresh());
        $this->assertTrue($res['success']);
        $this->assertSame('ditindaklanjuti', $kjd->fresh()->status);

        $router->tryHandleCardReply($this->trantibum->phone_number, '3 selesai dievakuasi', $session->fresh(), null, false, 'k2', $link->wa_message_id);
        $done = $router->tryHandleActiveState($this->trantibum->phone_number, 'YA', $session->fresh());
        $this->assertTrue($done['success']);
        $this->assertSame('selesai', $kjd->fresh()->status);
    }

    public function test_bmkg_status_toggle_and_relawan_card(): void
    {
        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->trantibum->phone_number]);

        $status = $router->tryHandleExplicitCommand($this->trantibum->phone_number, '#bmkg', $session);
        $this->assertStringContainsString('AKTIF', $status['reply']);
        $this->assertStringNotContainsString('`', $status['reply']);

        $router->tryHandleExplicitCommand($this->trantibum->phone_number, 'BMKG ALERT OFF', $session);
        $off = $router->tryHandleActiveState($this->trantibum->phone_number, 'YA', $session->fresh());
        $this->assertTrue($off['success']);
        $this->assertFalse((bool) WahaN8nSetting::first()->is_weather_alert_enabled);

        $relawan = TrantibumRelawan::create(['desa_id' => 1, 'nama' => 'Rudi', 'jabatan' => 'Anggota', 'status_aktif' => false]);
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 10, 0, 0, 'Asia/Jakarta'));
        Http::fake([
            'http://gowa.test/*' => function ($req) {
                return str_contains($req->url(), '/send/message')
                    ? Http::response(['results' => ['message_id' => 'rel_1']], 200)
                    : Http::response(['results' => []], 200);
            },
        ]);
        $this->assertSame(1, app(AiManagerDispatcher::class)->dispatchTrantibumRelawanCard($relawan));
    }
}
