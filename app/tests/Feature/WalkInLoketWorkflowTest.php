<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\MasterLayanan;
use App\Models\PengunjungKecamatan;
use App\Models\PublicService;
use App\Models\User;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Services\DesaConfirmationService;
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

class WalkInLoketWorkflowTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_walkin_loket';

    private User $kesraUser;

    private AiTrustedNumber $kesraTrusted;

    private AiTrustedNumber $camatTrusted;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 28, 10, 0, 0, 'Asia/Jakarta'));
        Cache::flush();
        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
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
            $table->string('waha_api_key')->nullable();
            $table->boolean('bot_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('event')->nullable();
            $table->string('domain')->nullable();
            $table->string('table_name')->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->text('old_values')->nullable();
            $table->text('new_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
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

        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('nama_desa');
            $table->timestamps();
        });

        Schema::create('master_layanan', function (Blueprint $table) {
            $table->id();
            $table->string('nama_layanan');
            $table->string('slug')->nullable();
            $table->string('handler_scope', 40)->default('pelayanan_capil');
            $table->boolean('requires_camat_sign')->default(false);
            $table->boolean('requires_desa_confirmation')->default(true);
            $table->boolean('is_active')->default(true);
            $table->integer('urutan')->default(0);
            $table->timestamps();
        });

        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('tracking_code')->nullable();
            $table->string('category')->default('pelayanan');
            $table->string('jenis_layanan')->nullable();
            $table->string('nama_pemohon')->nullable();
            $table->string('nik')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('whatsapp_suffix')->nullable();
            $table->string('intake_hash')->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('nama_desa_manual')->nullable();
            $table->text('uraian')->nullable();
            $table->string('status')->default('menunggu_verifikasi');
            $table->string('source')->nullable();
            $table->string('desa_confirmation_status')->nullable();
            $table->boolean('is_agreed')->default(true);
            $table->boolean('risk_flag')->default(false);
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->string('completion_type')->nullable();
            $table->text('public_response')->nullable();
            $table->timestamps();
        });

        Schema::create('public_service_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('public_service_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status_from')->nullable();
            $table->string('status_to')->nullable();
            $table->text('comment')->nullable();
            $table->string('action_type')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('pengunjung_kecamatan', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->nullable();
            $table->string('nik')->nullable();
            $table->unsignedBigInteger('desa_asal_id')->nullable();
            $table->string('alamat_luar')->nullable();
            $table->string('no_hp')->nullable();
            $table->string('tujuan_bidang')->nullable();
            $table->text('keperluan')->nullable();
            $table->timestamp('jam_datang')->nullable();
            $table->string('status')->nullable();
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

        AppProfile::create([
            'app_name' => 'BesukSAE',
            'region_name' => 'Besuk',
            'region_level' => 'kecamatan',
            'public_url' => 'https://kecamatanbesuk.web.id',
        ]);
        DB::table('waha_n8n_settings')->insert([
            'active_provider' => 'gowa',
            'waha_api_url' => 'http://gowa.test',
            'bot_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('desa')->insert(['id' => 1, 'nama_desa' => 'Alastengah', 'created_at' => now(), 'updated_at' => now()]);
        MasterLayanan::create([
            'nama_layanan' => 'Rekomendasi Nikah',
            'handler_scope' => AiTrustedNumber::SCOPE_KESRA,
            'requires_camat_sign' => true,
            'requires_desa_confirmation' => true,
            'is_active' => true,
        ]);

        DB::table('roles')->insert(['id' => 1, 'name' => 'Super Admin', 'guard_name' => 'web']);
        $this->kesraUser = User::create([
            'nama_lengkap' => 'Kasi Kesra',
            'username' => 'admin',
            'password' => Hash::make('secret'),
            'role_id' => 1,
            'status' => 'aktif',
        ]);

        $this->kesraTrusted = AiTrustedNumber::create([
            'user_id' => $this->kesraUser->id,
            'phone_number' => '6281234567201',
            'name' => 'Kasi Kesra',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_KESRA],
            'is_active' => true,
            'on_duty' => true,
        ]);

        $this->camatTrusted = AiTrustedNumber::create([
            'user_id' => $this->kesraUser->id,
            'phone_number' => '6281234567202',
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

    public function test_wa_loket_rekom_nikah_bypasses_old_and_dispatches_camat_card(): void
    {
        $sent = [];
        Http::fake([
            'http://gowa.test/*' => function ($req) use (&$sent) {
                if (str_contains($req->url(), '/send/message')) {
                    $sent[] = $req->data();

                    return Http::response(['results' => ['message_id' => 'camat_card_'.count($sent)]], 200);
                }

                return Http::response(['results' => []], 200);
            },
        ]);

        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->kesraTrusted->phone_number]);

        $res = $router->tryHandleExplicitCommand(
            $this->kesraTrusted->phone_number,
            '#loket nikah | Budi Santoso | Alastengah | 081234567890',
            $session
        );

        $this->assertTrue($res['success']);
        $this->assertSame('ai_manager_loket_created', $res['intent']);
        $this->assertStringNotContainsString('`', $res['reply']);

        $svc = PublicService::first();
        $this->assertNotNull($svc);
        $this->assertSame('loket_kecamatan', $svc->source);
        $this->assertSame(PublicService::DESA_CONFIRM_TIDAK_PERLU, $svc->desa_confirmation_status);
        $this->assertSame(PublicService::STATUS_DIPROSES, $svc->status);

        // Verify DesaConfirmationService explicitly bypasses loket_kecamatan
        app(DesaConfirmationService::class)->initiateIfRequired($svc);
        $this->assertSame(PublicService::DESA_CONFIRM_TIDAK_PERLU, $svc->fresh()->desa_confirmation_status);

        // Verify Camat Stage 2 card created & Buku Tamu synced
        $this->assertTrue(WaDecisionMessageLink::where('decision_group_key', "service:{$svc->id}:camat_sign")->exists());
        $this->assertSame(1, PengunjungKecamatan::count());
    }

    public function test_wa_loket_selesai_completes_immediately_and_records_ikm_receipt(): void
    {
        $sent = [];
        Http::fake([
            'http://gowa.test/*' => function ($req) use (&$sent) {
                if (str_contains($req->url(), '/send/message')) {
                    $sent[] = $req->data();

                    return Http::response(['results' => ['message_id' => 'rcpt_'.count($sent)]], 200);
                }

                return Http::response(['results' => []], 200);
            },
        ]);

        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->kesraTrusted->phone_number]);

        $res = $router->tryHandleExplicitCommand(
            $this->kesraTrusted->phone_number,
            '#loket nikah | Siti Aminah | Alastengah | 081299990000 | selesai',
            $session
        );

        $this->assertTrue($res['success']);
        $svc = PublicService::first();
        $this->assertSame(PublicService::STATUS_SELESAI, $svc->status);
        $this->assertSame('physical', $svc->completion_type);
        $this->assertSame('loket_kecamatan', $svc->source);
        $this->assertSame(0, WaDecisionMessageLink::count());
        $this->assertCount(1, $sent); // citizen receipt + IKM link sent
    }
}
