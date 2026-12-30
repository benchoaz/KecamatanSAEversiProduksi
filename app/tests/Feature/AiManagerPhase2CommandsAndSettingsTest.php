<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\PublicService;
use App\Models\User;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\AiManagerDispatcher;
use App\Services\WhatsApp\AiManagerRouter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiManagerPhase2CommandsAndSettingsTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_cmds';

    private AiTrustedNumber $kesra;

    private AiTrustedNumber $camat;

    protected function setUp(): void
    {
        parent::setUp();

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
            $table->string('office_hours_mon_thu')->nullable();
            $table->string('office_hours_fri')->nullable();
            $table->boolean('wa_manager_enabled')->default(true);
            $table->boolean('wa_quiet_hours_enabled')->default(true);
            $table->string('wa_morning_digest_time', 5)->default('07:35');
            $table->boolean('wa_closing_digest_enabled')->default(true);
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

        Schema::create('master_layanan', function (Blueprint $table) {
            $table->id();
            $table->string('nama_layanan');
            $table->string('handler_scope', 40)->default('pelayanan_capil');
            $table->boolean('requires_camat_sign')->default(false);
            $table->timestamps();
        });

        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('tracking_code')->nullable();
            $table->string('category')->default('pelayanan');
            $table->string('jenis_layanan')->nullable();
            $table->string('nama_pemohon')->nullable();
            $table->string('whatsapp_suffix')->nullable();
            $table->string('intake_hash')->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('nama_desa_manual')->nullable();
            $table->string('status')->default('menunggu_verifikasi');
            $table->string('source')->nullable();
            $table->string('desa_confirmation_status')->nullable();
            $table->boolean('is_sensitive')->default(false);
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

        AppProfile::create(['app_name' => 'BesukSAE', 'region_name' => 'Besuk', 'region_level' => 'kecamatan']);
        DB::table('desa')->insert(['id' => 1, 'nama_desa' => 'Bago', 'created_at' => now(), 'updated_at' => now()]);

        $u = User::create([
            'nama_lengkap' => 'Petugas',
            'username' => 'petugas',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
        ]);

        $this->kesra = AiTrustedNumber::create([
            'user_id' => $u->id,
            'phone_number' => '6281234567301',
            'name' => 'Kasi Kesra',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_KESRA],
            'is_active' => true,
            'on_duty' => true,
        ]);
        $this->camat = AiTrustedNumber::create([
            'user_id' => $u->id,
            'phone_number' => '6281234567302',
            'name' => 'Camat Besuk',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_CAMAT],
            'is_active' => true,
            'on_duty' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);
        parent::tearDown();
    }

    public function test_cuti_and_aktif_commands_delegate_routing_to_camat(): void
    {
        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->kesra->phone_number]);

        $cuti = $router->tryHandleExplicitCommand($this->kesra->phone_number, '#cuti', $session);
        $this->assertTrue($cuti['success']);
        $this->assertFalse($this->kesra->fresh()->on_duty);

        // Dispatcher should automatically fall back to Camat while Kasi Kesra is on leave
        $recipients = app(AiManagerDispatcher::class)->resolveRecipientsForScope(AiTrustedNumber::SCOPE_KESRA);
        $this->assertCount(1, $recipients);
        $this->assertSame($this->camat->phone_number, $recipients->first()->phone_number);

        $aktif = $router->tryHandleExplicitCommand($this->kesra->phone_number, '#aktif', $session);
        $this->assertTrue($aktif['success']);
        $this->assertTrue($this->kesra->fresh()->on_duty);

        $recipientsAfter = app(AiManagerDispatcher::class)->resolveRecipientsForScope(AiTrustedNumber::SCOPE_KESRA);
        $this->assertSame($this->kesra->phone_number, $recipientsAfter->first()->phone_number);
    }

    public function test_antrean_ringkasan_and_cek_respect_sensitive_privacy(): void
    {
        PublicService::create([
            'uuid' => 'svc-a',
            'tracking_code' => 'T-2026-0111',
            'category' => 'pelayanan',
            'jenis_layanan' => 'SKTM',
            'nama_pemohon' => 'Warga Biasa',
            'desa_id' => 1,
            'status' => PublicService::STATUS_MENUNGGU,
        ]);
        PublicService::create([
            'uuid' => 'svc-secret',
            'tracking_code' => 'T-2026-0999',
            'category' => 'pengaduan',
            'jenis_layanan' => 'Pungli',
            'nama_pemohon' => 'Pelapor Rahasia',
            'desa_id' => 1,
            'status' => PublicService::STATUS_MENUNGGU,
            'is_sensitive' => true,
        ]);

        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->kesra->phone_number]);

        $q = $router->tryHandleExplicitCommand($this->kesra->phone_number, '#antrean', $session);
        $this->assertStringContainsString('T-2026-0111', $q['reply']);
        $this->assertStringNotContainsString('T-2026-0999', $q['reply']);
        $this->assertStringNotContainsString('`', $q['reply']);

        $cekSecret = $router->tryHandleExplicitCommand($this->kesra->phone_number, '#cek T-2026-0999', $session);
        $this->assertFalse($cekSecret['success']);
        $this->assertSame('ai_manager_scope_denied', $cekSecret['intent']);

        $summary = $router->tryHandleExplicitCommand($this->kesra->phone_number, '#ringkasan', $session);
        $this->assertTrue($summary['success']);
        $this->assertStringNotContainsString('`', $summary['reply']);

        $cekPublic = $router->tryHandleExplicitCommand($this->kesra->phone_number, '#cek T-2026-0111', $session);
        $this->assertTrue($cekPublic['success']);
        $this->assertStringContainsString('SKTM', $cekPublic['reply']);
    }
}
