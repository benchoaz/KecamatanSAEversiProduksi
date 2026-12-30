<?php

namespace Tests\Feature;

use App\Models\AiCommandLog;
use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\Berita;
use App\Models\NewsBanner;
use App\Models\PublicService;
use App\Models\SecurityControl;
use App\Models\TrantibumKejadian;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\User;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\AiManagerRouter;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiManagerExecutiveReportTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_exec_report';

    private AiTrustedNumber $camat;

    private AiTrustedNumber $kasi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 28, 15, 30, 0, 'Asia/Jakarta'));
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
            $table->boolean('wa_closing_digest_enabled')->default(true);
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
        Schema::create('whatsapp_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->unique();
            $table->string('state')->nullable();
            $table->json('temp_data')->nullable();
            $table->timestamp('last_activity')->nullable();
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
        Schema::create('wa_silent_digest_items', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 40);
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_uuid', 64)->nullable();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();
        });
        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->string('category')->default('pelayanan');
            $table->string('tracking_code')->nullable();
            $table->string('jenis_layanan')->nullable();
            $table->string('nama_pemohon')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('whatsapp_suffix', 10)->nullable();
            $table->string('intake_hash', 64)->nullable();
            $table->string('source')->nullable();
            $table->string('status')->default('menunggu_verifikasi');
            $table->boolean('is_sensitive')->default(false);
            $table->integer('rating')->nullable();
            $table->timestamp('feedback_at')->nullable();
            $table->timestamp('sla_breached_at')->nullable();
            $table->timestamp('camat_approved_at')->nullable();
            $table->unsignedBigInteger('camat_approved_by_trusted_id')->nullable();
            $table->string('desa_confirmation_status')->default('tidak_perlu');
            $table->timestamps();
        });
        Schema::create('umkm', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('nama_usaha');
            $table->string('slug')->nullable();
            $table->string('manage_token')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
        Schema::create('umkm_blast_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id')->nullable();
            $table->string('title');
            $table->string('status')->default('draft');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('social_video_delete_at')->nullable();
            $table->timestamps();
        });
        Schema::create('berita', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->string('slug')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('news_banners', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('trantibum_kejadians', function (Blueprint $table) {
            $table->id();
            $table->string('jenis_kejadian');
            $table->string('status')->default('proses');
            $table->timestamps();
        });
        Schema::create('security_controls', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('target', 120)->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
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

        AppProfile::create([
            'app_name' => 'BesukSAE',
            'region_name' => 'Besuk',
            'region_level' => 'kecamatan',
            'public_url' => 'https://kecamatanbesuk.web.id',
            'wa_manager_enabled' => true,
            'wa_quiet_hours_enabled' => true,
            'wa_closing_digest_enabled' => true,
        ]);

        DB::table('waha_n8n_settings')->insert([
            'active_provider' => 'gowa',
            'waha_api_url' => 'http://gowa.test',
            'bot_enabled' => true,
        ]);

        $camatUser = User::create([
            'nama_lengkap' => 'Camat Besuk',
            'username' => 'camat',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
        ]);
        $kasiUser = User::create([
            'nama_lengkap' => 'Kasi Pelayanan',
            'username' => 'kasi_yan',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
        ]);

        $this->camat = AiTrustedNumber::create([
            'user_id' => $camatUser->id,
            'phone_number' => '628111111111',
            'name' => 'Camat Besuk',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_CAMAT],
            'is_active' => true,
            'on_duty' => true,
        ]);

        $this->kasi = AiTrustedNumber::create([
            'user_id' => $kasiUser->id,
            'phone_number' => '628222222222',
            'name' => 'Kasi Pelayanan',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_PELAYANAN_CAPIL],
            'is_active' => true,
            'on_duty' => true,
        ]);

        // Seed cross-module activity within 7 days
        PublicService::create([
            'category' => PublicService::CATEGORY_PELAYANAN,
            'tracking_code' => 'T-2026-0101',
            'jenis_layanan' => 'Rekom Nikah',
            'nama_pemohon' => 'Budi Santoso',
            'source' => 'loket_kecamatan',
            'status' => PublicService::STATUS_SELESAI,
            'rating' => 5,
            'feedback_at' => now(),
            'camat_approved_at' => now(),
            'camat_approved_by_trusted_id' => $this->camat->id,
            'created_at' => now()->subHours(3),
            'updated_at' => now(),
        ]);

        PublicService::create([
            'category' => PublicService::CATEGORY_PENGADUAN,
            'tracking_code' => 'P-2026-0201',
            'jenis_layanan' => 'Lampu Jalan',
            'nama_pemohon' => 'Siti Aminah',
            'status' => PublicService::STATUS_MENUNGGU,
            'sla_breached_at' => now()->subHour(),
            'created_at' => now()->subDays(2),
            'updated_at' => now(),
        ]);

        // Seed older item (20 days ago) for monthly report differentiation
        $oldSvc = PublicService::create([
            'category' => PublicService::CATEGORY_PELAYANAN,
            'tracking_code' => 'T-2026-0050',
            'jenis_layanan' => 'SKTM',
            'nama_pemohon' => 'Warga Lama',
            'status' => PublicService::STATUS_SELESAI,
        ]);
        DB::table('public_services')->where('id', $oldSvc->id)->update([
            'created_at' => now()->subDays(20),
            'updated_at' => now()->subDays(19),
        ]);

        Umkm::create(['id' => 'umkm-exec-1', 'nama_usaha' => 'Warung Barokah', 'status' => Umkm::STATUS_AKTIF]);
        UmkmBlastCampaign::create([
            'umkm_id' => 'umkm-exec-1',
            'title' => 'Promo Kopi',
            'status' => 'published',
            'approved_at' => now(),
        ]);
        Berita::create([
            'judul' => 'Musrenbang Kecamatan Besuk',
            'slug' => 'musrenbang-kecamatan-besuk',
            'status' => 'published',
            'published_at' => now(),
        ]);
        NewsBanner::create(['title' => 'Banner 1', 'is_active' => true]);
        TrantibumKejadian::create(['jenis_kejadian' => 'Pohon Tumbang', 'status' => 'proses']);

        SecurityControl::create([
            'type' => SecurityControl::TYPE_IP_BLOCK,
            'target' => '203.0.113.10',
            'reason' => 'Scan berulang',
            'expires_at' => now()->addHours(6),
            'is_active' => true,
            'created_by_trusted_id' => $this->camat->id,
        ]);

        AiCommandLog::create([
            'trusted_number_id' => $this->camat->id,
            'phone_number' => $this->camat->phone_number,
            'raw_message' => '#server',
            'parsed_action' => 'server_check',
            'execution_status' => 'executed',
            'response_summary' => 'OK',
            'created_at' => now(),
        ]);

        // Decision link resolved 25 minutes after creation
        $link = WaDecisionMessageLink::create([
            'wa_message_id' => 'MSG-EXEC-01',
            'phone' => $this->camat->phone_number,
            'scope' => AiTrustedNumber::SCOPE_CAMAT,
            'subject_type' => 'public_service',
            'subject_id' => 1,
            'decision_group_key' => 'svc:1:camat',
            'resolved_at' => now()->subMinutes(5),
            'resolved_by_trusted_id' => $this->camat->id,
            'resolution_action' => 'setuju',
        ]);
        DB::table('wa_decision_message_links')->where('id', $link->id)->update([
            'created_at' => now()->subMinutes(30),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge($this->conn);
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_camat_can_request_laporan_minggu_and_bulan_with_zero_backticks(): void
    {
        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->camat->phone_number]);

        $weekly = $router->tryHandleExplicitCommand($this->camat->phone_number, '#laporan minggu', $session);
        $this->assertNotNull($weekly);
        $this->assertTrue($weekly['success']);
        $this->assertSame('ai_manager_executive_report', $weekly['intent']);
        $this->assertStringContainsString('7 HARI TERAKHIR', $weekly['reply']);
        $this->assertStringContainsString('Berkas masuk: *1* (tatap muka: *1*)', $weekly['reply']);
        $this->assertStringContainsString('ACC Camat: *1*', $weekly['reply']);
        $this->assertStringContainsString('Rata-rata waktu putus: *25 menit*', $weekly['reply']);
        $this->assertStringContainsString('Kontrol keamanan aktif: *1*', $weekly['reply']);
        $this->assertStringNotContainsString('`', $weekly['reply']);

        $monthly = $router->tryHandleExplicitCommand($this->camat->phone_number, '#laporan bulan', $session);
        $this->assertNotNull($monthly);
        $this->assertTrue($monthly['success']);
        $this->assertStringContainsString('30 HARI TERAKHIR', $monthly['reply']);
        $this->assertStringContainsString('Berkas masuk: *2*', $monthly['reply']);
        $this->assertStringNotContainsString('`', $monthly['reply']);
    }

    public function test_non_camat_is_denied_laporan_command(): void
    {
        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->kasi->phone_number]);

        $res = $router->tryHandleExplicitCommand($this->kasi->phone_number, '#laporan minggu', $session);
        $this->assertNotNull($res);
        $this->assertFalse($res['success']);
        $this->assertSame('ai_manager_scope_denied', $res['intent']);
        $this->assertStringContainsString('camat', $res['reply']);
        $this->assertStringNotContainsString('`', $res['reply']);
    }

    public function test_weekly_executive_digest_targets_only_camat_and_closing_uses_executive_format_for_camat(): void
    {
        Http::fake([
            'http://gowa.test/devices*' => Http::response(['results' => [['id' => 'dev1', 'state' => 'connected']]], 200),
            'http://gowa.test/send/message*' => Http::response(['code' => 'SUCCESS', 'results' => ['message_id' => 'MSG-OUT']], 200),
        ]);

        // 1. Weekly executive -> Camat ONLY
        $exitWeekly = Artisan::call('app:dispatch-ai-manager-digest', ['--mode' => 'weekly_executive']);
        $this->assertSame(0, $exitWeekly);

        $weeklySent = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0])
            ->filter(fn ($req) => str_contains($req->url(), '/send/message'))
            ->values();

        $this->assertCount(1, $weeklySent);
        $this->assertStringContainsString('628111111111', (string) ($weeklySent[0]['phone'] ?? ''));
        $this->assertStringContainsString('LAPORAN EKSEKUTIF', (string) ($weeklySent[0]['message'] ?? ''));
        $this->assertStringNotContainsString('`', (string) ($weeklySent[0]['message'] ?? ''));

        // 2. Closing digest -> Camat gets executive digest, Kasi gets standard closing digest
        $exitClosing = Artisan::call('app:dispatch-ai-manager-digest', ['--mode' => 'closing']);
        $this->assertSame(0, $exitClosing);

        $allSent = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0])
            ->filter(fn ($req) => str_contains($req->url(), '/send/message'))
            ->values();

        $closingSent = $allSent->slice(1)->values();
        $this->assertCount(2, $closingSent);

        $camatMsg = $closingSent->first(fn ($req) => str_contains((string) ($req['phone'] ?? ''), '628111111111'));
        $kasiMsg = $closingSent->first(fn ($req) => str_contains((string) ($req['phone'] ?? ''), '628222222222'));

        $this->assertNotNull($camatMsg);
        $this->assertNotNull($kasiMsg);
        $this->assertStringContainsString('RINGKASAN EKSEKUTIF HARIAN CAMAT', (string) ($camatMsg['message'] ?? ''));
        $this->assertStringContainsString('REKAP SORE LAYANAN KECAMATAN', (string) ($kasiMsg['message'] ?? ''));
        $this->assertStringNotContainsString('`', (string) ($camatMsg['message'] ?? ''));
        $this->assertStringNotContainsString('`', (string) ($kasiMsg['message'] ?? ''));
    }
}
