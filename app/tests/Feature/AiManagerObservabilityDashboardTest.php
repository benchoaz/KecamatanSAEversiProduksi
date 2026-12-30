<?php

namespace Tests\Feature;

use App\Models\AiCommandLog;
use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\PublicService;
use App\Models\SecurityControl;
use App\Models\User;
use App\Models\WaDecisionMessageLink;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AiManagerObservabilityDashboardTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_obs_dash';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 28, 14, 0, 0, 'Asia/Jakarta'));
        Cache::flush();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('region_level')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('public_url')->nullable();
            $table->boolean('wa_manager_enabled')->default(true);
            $table->timestamps();
        });
        Schema::create('menu', function (Blueprint $table) {
            $table->id();
            $table->string('kode_menu')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('navigation_menus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name')->nullable();
            $table->string('route')->nullable();
            $table->string('url')->nullable();
            $table->string('icon')->nullable();
            $table->string('permission')->nullable();
            $table->string('target_dashboard')->default('kecamatan');
            $table->integer('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('content')->nullable();
            $table->string('priority')->default('normal');
            $table->string('display_mode')->default('banner');
            $table->string('target_type')->default('internal');
            $table->boolean('is_active')->default(true);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('ticker_speed')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('username')->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('status')->default('aktif');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->timestamp('force_logout_at')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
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
            $table->string('table_name')->nullable();
            $table->string('record_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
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
        ]);

        DB::table('menu')->insert(['kode_menu' => 'ekbang', 'is_active' => true]);

        $superAdminRole = Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $this->admin = User::create([
            'nama_lengkap' => 'Administrator Utama',
            'username' => 'admin',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
        ]);
        $this->admin->assignRole($superAdminRole);

        $trusted = AiTrustedNumber::create([
            'user_id' => $this->admin->id,
            'phone_number' => '6281234567890',
            'name' => 'Camat Besuk',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => [AiTrustedNumber::SCOPE_CAMAT],
            'is_active' => true,
            'on_duty' => true,
        ]);

        PublicService::create([
            'category' => PublicService::CATEGORY_PELAYANAN,
            'tracking_code' => 'T-2026-0999',
            'jenis_layanan' => 'Rekom Nikah',
            'nama_pemohon' => 'Ahmad Fulan',
            'source' => 'loket_kecamatan',
            'status' => PublicService::STATUS_SELESAI,
            'camat_approved_at' => now(),
        ]);

        $link = WaDecisionMessageLink::create([
            'wa_message_id' => 'WAMID-AUDIT-1',
            'phone' => '6281234567890',
            'scope' => AiTrustedNumber::SCOPE_CAMAT,
            'subject_type' => 'public_service',
            'subject_id' => 1,
            'decision_group_key' => 'svc:1:camat',
            'resolved_at' => now()->subMinutes(10),
            'resolved_by_trusted_id' => $trusted->id,
            'resolution_action' => 'setuju',
        ]);
        DB::table('wa_decision_message_links')->where('id', $link->id)->update([
            'created_at' => now()->subMinutes(28),
        ]);

        // Unresolved link to confirm status filter works
        WaDecisionMessageLink::create([
            'wa_message_id' => 'WAMID-AUDIT-PENDING',
            'phone' => '6289876543210',
            'scope' => AiTrustedNumber::SCOPE_KESRA,
            'subject_type' => 'public_service',
            'subject_id' => 2,
            'decision_group_key' => 'svc:2:kesra',
            'resolved_at' => null,
        ]);

        SecurityControl::create([
            'type' => SecurityControl::TYPE_IP_BLOCK,
            'target' => '198.51.100.77',
            'reason' => 'Brute force login',
            'expires_at' => now()->addHours(12),
            'is_active' => true,
            'created_by_trusted_id' => $trusted->id,
        ]);

        AiCommandLog::create([
            'trusted_number_id' => $trusted->id,
            'phone_number' => '6281234567890',
            'raw_message' => '#server',
            'parsed_action' => 'server_check',
            'execution_status' => 'executed',
            'response_summary' => 'Kondisi VPS normal',
            'created_at' => now()->subMinutes(5),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge($this->conn);
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_super_admin_can_view_observability_dashboard_with_filters_and_masked_phones(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/kecamatan/settings/bot/ai-manager-audit?days=30&status=resolved');

        $response->assertOk();
        $response->assertSee('Observability &amp; Audit Hukum AI Asisten Manager', false);
        $response->assertSee('18 mnt');
        $response->assertSee('6281xxxx890');
        $response->assertSee('@admin');
        $response->assertSee('198.51.100.77');
        $response->assertDontSee('6281234567890');
        $response->assertDontSee('WAMID-AUDIT-PENDING');
    }

    public function test_super_admin_can_export_zero_pii_csv_audit(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/kecamatan/settings/bot/ai-manager-audit/export-csv?days=30');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $content = $response->streamedContent();
        $this->assertStringContainsString('Waktu Kirim (WIB)', $content);
        $this->assertStringContainsString('No WA (Tersamar)', $content);
        $this->assertStringContainsString('6281xxxx890', $content);
        $this->assertStringContainsString('6289xxxx210', $content);
        $this->assertStringNotContainsString('6281234567890', $content);
        $this->assertStringNotContainsString('6289876543210', $content);
    }
}
