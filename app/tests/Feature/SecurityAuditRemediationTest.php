<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\AnnouncementResource;
use App\Filament\Admin\Resources\AuditLogResource;
use App\Filament\Admin\Resources\DesaResource;
use App\Filament\Admin\Resources\DokumenPencairanDesaResource;
use App\Filament\Admin\Resources\PelayananFaqResource;
use App\Filament\Admin\Resources\RekomendasiPencairanDdResource;
use App\Filament\Admin\Resources\UmkmResource;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Resources\WorkDirectoryResource;
use App\Http\Middleware\ApiTokenMiddleware;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Desa;
use App\Models\DokumenPencairanDesa;
use App\Models\PelayananFaq;
use App\Models\PembangunanDesa;
use App\Models\RekomendasiPencairanDd;
use App\Models\Role;
use App\Models\Umkm;
use App\Models\UmkmVerification;
use App\Models\User;
use App\Models\WorkDirectory;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\DesaPanelProvider;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Str;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SecurityAuditRemediationTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_sec_audit_remed';

    private array $roles = [];

    private Desa $desaA;

    private Desa $desaB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        $this->buildSchema();

        foreach ([
            'Super Admin',
            'super_admin_kabupaten',
            'Operator Kecamatan',
            'Verifikator',
            'Operator Desa',
            'umkm_admin',
            'trantibum_admin',
            'pelayanan_admin',
            'loker_admin',
        ] as $name) {
            $this->roles[$name] = Role::create(['name' => $name, 'guard_name' => 'web']);
        }

        $this->desaA = Desa::create(['kode_desa' => '001', 'nama_desa' => 'Desa Satu', 'status' => 'aktif']);
        $this->desaB = Desa::create(['kode_desa' => '002', 'nama_desa' => 'Desa Dua', 'status' => 'aktif']);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);
        RefreshDatabaseState::$migrated = false;
        (new ReflectionProperty(Model::class, 'guardableColumns'))->setValue(null, []);

        parent::tearDown();
    }

    private function buildSchema(): void
    {
        SchemaFacade::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        SchemaFacade::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        SchemaFacade::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        SchemaFacade::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        SchemaFacade::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        SchemaFacade::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('kode_desa')->nullable();
            $table->string('nama_desa');
            $table->string('kecamatan')->nullable();
            $table->string('kabupaten')->nullable();
            $table->string('status')->default('aktif');
            $table->timestamps();
        });

        SchemaFacade::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('username')->unique();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('status')->default('aktif');
            $table->timestamp('last_login')->nullable();
            $table->timestamp('force_logout_at')->nullable();
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('region_name')->nullable();
            $table->string('region_level')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('whatsapp_complaint')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('umkm', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('nama_usaha');
            $table->string('slug')->nullable();
            $table->string('nama_pemilik');
            $table->string('nik')->nullable();
            $table->string('no_wa');
            $table->string('desa')->nullable();
            $table->string('patokan_lokasi')->nullable();
            $table->string('jenis_usaha')->nullable();
            $table->text('deskripsi')->nullable();
            $table->string('foto_usaha')->nullable();
            $table->string('status')->default('pending');
            $table->string('source')->default('self-service');
            $table->boolean('is_verified')->default(false);
            $table->boolean('allow_social_promo')->default(false);
            $table->string('manage_token')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('umkm_verification', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->string('kode_verifikasi');
            $table->timestamp('expired_at')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->timestamps();
        });

        SchemaFacade::create('umkm_admin_log', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->string('action');
            $table->string('actor')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('pembangunan_desa', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id');
            $table->unsignedBigInteger('master_kegiatan_id')->nullable();
            $table->string('nama_kegiatan');
            $table->string('lokasi')->nullable();
            $table->integer('tahun_anggaran')->default(2027);
            $table->string('bidang_apbdes')->nullable();
            $table->string('sub_bidang')->nullable();
            $table->string('sumber_dana')->nullable();
            $table->string('status_kegiatan')->nullable();
            $table->string('progres_fisik')->nullable();
            $table->decimal('pagu_anggaran', 15, 2)->default(0);
            $table->decimal('realisasi_anggaran', 15, 2)->default(0);
            $table->string('status_laporan')->default('Draft');
            $table->timestamp('foto_timestamp')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('dokumen_pencairan_desas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id');
            $table->integer('tahun')->default(2027);
            $table->string('kategori_dokumen');
            $table->string('file_path');
            $table->timestamps();
        });

        SchemaFacade::create('rekomendasi_pencairan_dds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id');
            $table->integer('tahap_pencairan')->default(1);
            $table->string('status_akhir')->default('BELUM ADA');
            $table->text('catatan_revisi')->nullable();
            $table->string('pdf_rekomendasi_camat')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('domain')->nullable();
            $table->string('action', 64);
            $table->string('table_name', 100);
            $table->unsignedBigInteger('record_id');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        SchemaFacade::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('token')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->json('abilities')->nullable();
            $table->integer('rate_limit_per_minute')->default(60);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    private function makeUser(string $username, string $roleName, ?int $desaId = null, string $status = 'aktif'): User
    {
        return User::create([
            'nama_lengkap' => ucfirst($username),
            'username' => $username,
            'password' => 'SecretPass123!',
            'role_id' => $this->roles[$roleName]->id,
            'desa_id' => $desaId,
            'status' => $status,
        ]);
    }

    public function test_finding_1_user_resource_blocks_non_super_admin_and_protects_admin_and_kabupaten_roles(): void
    {
        $kabAdmin = $this->makeUser('kab_owner', 'super_admin_kabupaten');
        $coreAdmin = $this->makeUser('admin', 'Super Admin');
        $superAdmin = $this->makeUser('camat_sa', 'Super Admin');

        foreach (['Operator Kecamatan', 'Verifikator', 'umkm_admin', 'trantibum_admin', 'pelayanan_admin'] as $role) {
            $actor = $this->makeUser('user_'.Str::slug($role), $role);
            $this->actingAs($actor);

            $this->assertFalse(UserResource::canViewAny(), "{$role} must not viewAny UserResource");
            $this->assertFalse(UserResource::canCreate(), "{$role} must not create users via UserResource");
            $this->assertFalse(UserResource::canView($coreAdmin), "{$role} must not view users via UserResource");
            $this->assertFalse(UserResource::canEdit($coreAdmin), "{$role} must not edit admin via UserResource");
            $this->assertFalse(UserResource::canDelete($coreAdmin), "{$role} must not delete admin via UserResource");
            $this->assertFalse(UserResource::canDeleteAny(), "{$role} must not bulk delete users");
        }

        // Regular Super Admin cannot edit/delete super_admin_kabupaten, nor delete core 'admin' or self
        $this->actingAs($superAdmin);
        $this->assertTrue(UserResource::canViewAny());
        $this->assertTrue(UserResource::canCreate());
        $this->assertFalse(UserResource::canEdit($kabAdmin));
        $this->assertFalse(UserResource::canDelete($kabAdmin));
        $this->assertFalse(UserResource::canDelete($coreAdmin));
        $this->assertFalse(UserResource::canDelete($superAdmin));

        // Kabupaten Super Admin can manage regular Super Admin
        $this->actingAs($kabAdmin);
        $this->assertTrue(UserResource::canEdit($superAdmin));
        $this->assertTrue(UserResource::canDelete($superAdmin));
    }

    public function test_finding_2_deactivated_user_blocked_from_filament_panels_and_middleware_registered(): void
    {
        $inactiveAdmin = $this->makeUser('nonaktif_admin', 'Super Admin', null, 'nonaktif');
        $inactiveDesa = $this->makeUser('nonaktif_desa', 'Operator Desa', $this->desaA->id, 'nonaktif');

        $adminPanel = (new AdminPanelProvider($this->app))->panel(Panel::make());
        $desaPanel = (new DesaPanelProvider($this->app))->panel(Panel::make());

        $this->assertFalse($inactiveAdmin->canAccessPanel($adminPanel));
        $this->assertFalse($inactiveAdmin->canAccessPanel($desaPanel));
        $this->assertFalse($inactiveDesa->canAccessPanel($desaPanel));

        $this->assertContains(EnsureUserIsActive::class, $adminPanel->getMiddleware());
        $this->assertContains(EnsureUserIsActive::class, $desaPanel->getMiddleware());
    }

    public function test_finding_3_filament_resources_enforce_module_roles_and_hide_umkm_manage_token(): void
    {
        $umkmAdmin = $this->makeUser('umkm_mgr', 'umkm_admin');
        $trantibumAdmin = $this->makeUser('trantibum_mgr', 'trantibum_admin');
        $verifikator = $this->makeUser('verif_user', 'Verifikator');
        $desaAUser = $this->makeUser('op_desa_a', 'Operator Desa', $this->desaA->id);

        $rekA = RekomendasiPencairanDd::forceCreate(['desa_id' => $this->desaA->id, 'tahap_pencairan' => 1, 'status_akhir' => 'BELUM ADA']);
        $rekB = RekomendasiPencairanDd::forceCreate(['desa_id' => $this->desaB->id, 'tahap_pencairan' => 1, 'status_akhir' => 'BELUM ADA']);
        $docA = DokumenPencairanDesa::forceCreate(['desa_id' => $this->desaA->id, 'tahun' => 2027, 'kategori_dokumen' => 'apbdes_2026', 'file_path' => 'x.pdf']);
        $docB = DokumenPencairanDesa::forceCreate(['desa_id' => $this->desaB->id, 'tahun' => 2027, 'kategori_dokumen' => 'apbdes_2026', 'file_path' => 'y.pdf']);

        $umkmA = Umkm::create([
            'id' => (string) Str::uuid(),
            'nama_usaha' => 'Toko A',
            'slug' => 'toko-a',
            'nama_pemilik' => 'Budi',
            'no_wa' => '081200001111',
            'desa' => 'Desa Satu',
            'manage_token' => 'SECRET_MANAGE_TOKEN_XYZ',
        ]);
        $umkmB = Umkm::create([
            'id' => (string) Str::uuid(),
            'nama_usaha' => 'Toko B',
            'slug' => 'toko-b',
            'nama_pemilik' => 'Siti',
            'no_wa' => '081200002222',
            'desa' => 'Desa Dua',
            'manage_token' => 'SECRET_MANAGE_TOKEN_ABC',
        ]);

        // umkm_admin & trantibum_admin cannot access Dana Desa, Desa, Announcement, PelayananFaq, AuditLog
        foreach ([$umkmAdmin, $trantibumAdmin] as $actor) {
            $this->actingAs($actor);
            $this->assertFalse(RekomendasiPencairanDdResource::canViewAny());
            $this->assertFalse(RekomendasiPencairanDdResource::canEdit($rekA));
            $this->assertFalse(DokumenPencairanDesaResource::canViewAny());
            $this->assertFalse(DokumenPencairanDesaResource::canEdit($docA));
            $this->assertFalse(DesaResource::canCreate());
            $this->assertFalse(DesaResource::canEdit($this->desaA));
            $this->assertFalse(AnnouncementResource::canCreate());
            $this->assertFalse(AnnouncementResource::canEdit(new Announcement));
            $this->assertFalse(PelayananFaqResource::canCreate());
            $this->assertFalse(PelayananFaqResource::canEdit(new PelayananFaq));
            $this->assertFalse(AuditLogResource::canView(new AuditLog));
        }

        // trantibum_admin & verifikator cannot access UmkmResource or WorkDirectoryResource
        foreach ([$trantibumAdmin, $verifikator] as $actor) {
            $this->actingAs($actor);
            $this->assertFalse(UmkmResource::canViewAny());
            $this->assertFalse(UmkmResource::canEdit($umkmA));
            $this->assertFalse(WorkDirectoryResource::canCreate());
            $this->assertFalse(WorkDirectoryResource::canEdit(new WorkDirectory));
        }

        // Operator Desa A is strictly scoped to Desa A and cannot edit RekomendasiPencairanDd
        $this->actingAs($desaAUser);
        $this->assertTrue(RekomendasiPencairanDdResource::canView($rekA));
        $this->assertFalse(RekomendasiPencairanDdResource::canView($rekB));
        $this->assertFalse(RekomendasiPencairanDdResource::canEdit($rekA));
        $this->assertTrue(DokumenPencairanDesaResource::canEdit($docA));
        $this->assertFalse(DokumenPencairanDesaResource::canEdit($docB));
        $this->assertTrue(UmkmResource::canEdit($umkmA));
        $this->assertFalse(UmkmResource::canEdit($umkmB));

        // Ensure manage_token is removed from UmkmResource form schema
        $resourceSource = (string) file_get_contents(app_path('Filament/Admin/Resources/UmkmResource.php'));
        $this->assertStringNotContainsString("make('manage_token')", $resourceSource);
        $this->assertStringNotContainsString('make("manage_token")', $resourceSource);
    }

    public function test_finding_4_umkm_otp_not_leaked_in_html_session_required_and_no_wa_immutable(): void
    {
        $umkm = Umkm::create([
            'id' => (string) Str::uuid(),
            'nama_usaha' => 'Warung Uji',
            'slug' => 'warung-uji',
            'nama_pemilik' => 'Ani',
            'nik' => '3513010101010001',
            'no_wa' => '081234567890',
            'desa' => 'Desa Satu',
            'jenis_usaha' => 'Kuliner',
            'status' => Umkm::STATUS_PENDING,
            'manage_token' => 'TOK_'.Str::random(24),
        ]);

        $otp = 'Z9K4M2';
        UmkmVerification::create([
            'umkm_id' => $umkm->id,
            'kode_verifikasi' => $otp,
            'expired_at' => now()->addMinutes(15),
            'is_verified' => false,
        ]);

        // 1. HTML verify page must NOT leak OTP code
        $response = $this->withSession(['pending_umkm_id' => $umkm->id, 'pending_umkm_otp_sent' => true])
            ->get(route('umkm_rakyat.verify_step', $umkm->id));
        $response->assertOk();
        $response->assertDontSee($otp);
        $response->assertDontSee('VERIFIKASI+UMKM');

        // 2. processVerify without pending_umkm_id session must return 403
        $this->flushSession();
        $blocked = $this->postJson(route('umkm_rakyat.process_verify', $umkm->id), ['otp' => $otp]);
        $blocked->assertStatus(403);
        $this->assertSame(Umkm::STATUS_PENDING, $umkm->fresh()->status);

        // 3. updateSettings must NOT overwrite registered no_wa
        $this->withSession(['warga_phone' => '6281234567890'])->post(route('umkm_rakyat.manage.settings.update', $umkm->manage_token), [
            'nama_usaha' => 'Warung Uji Baru',
            'nama_pemilik' => 'Ani',
            'nik' => '3513010101010001',
            'no_wa' => '089999999999',
            'desa' => 'Desa Satu',
            'jenis_usaha' => 'Kuliner',
        ])->assertRedirect();

        $fresh = $umkm->fresh();
        $this->assertSame('Warung Uji Baru', $fresh->nama_usaha);
        $this->assertSame('081234567890', $fresh->no_wa);
    }

    public function test_finding_5_pembangunan_update_locked_after_submit_and_legacy_token_scope_enforced(): void
    {
        $desaUser = $this->makeUser('op_desa_pbg', 'Operator Desa', $this->desaA->id);
        $pbg = PembangunanDesa::create([
            'desa_id' => $this->desaA->id,
            'nama_kegiatan' => 'Jalan Desa',
            'lokasi' => 'Dusun A',
            'tahun_anggaran' => 2027,
            'bidang_apbdes' => 'Pembangunan',
            'sumber_dana' => 'DD',
            'status_kegiatan' => 'Berjalan',
            'progres_fisik' => '50%',
            'pagu_anggaran' => 100000000,
            'realisasi_anggaran' => 50000000,
            'status_laporan' => 'Dikirim',
        ]);

        $this->actingAs($desaUser)
            ->put(route('desa.pembangunan.update', $pbg->id), [
                'nama_kegiatan' => 'Tampered',
                'lokasi' => 'Dusun A',
                'tahun_anggaran' => 2027,
                'bidang_apbdes' => 'Pembangunan',
                'sumber_dana' => 'DD',
                'status_kegiatan' => 'Selesai',
                'progres_fisik' => '100%',
                'pagu_anggaran' => 999999999,
                'realisasi_anggaran' => 999999999,
            ])
            ->assertStatus(403);

        $this->assertSame('Jalan Desa', $pbg->fresh()->nama_kegiatan);

        // Legacy API token denied when allow_legacy is not explicitly set
        $secret = 'legacy-wa-token-scope-test';
        Config::set('services.api_tokens.whatsapp', $secret);
        Config::set('services.api_tokens.dashboard', null);
        Config::set('services.api_tokens.allow_legacy', null);
        RateLimiter::clear('api_legacy:env_whatsapp:127.0.0.1');

        $mw = new ApiTokenMiddleware;
        $req = Request::create('/api/v1/partner/statistik/pelayanan', 'GET');
        $req->headers->set('Authorization', 'Bearer '.$secret);

        $deniedByDefault = $mw->handle($req, fn () => new Response('ok', 200), 'stats-read');
        $this->assertSame(401, $deniedByDefault->getStatusCode());

        // When legacy enabled, env_whatsapp must NOT bypass partner 'stats-read' scope
        Config::set('services.api_tokens.allow_legacy', true);
        $forbiddenScope = $mw->handle($req, fn () => new Response('ok', 200), 'stats-read');
        $this->assertSame(403, $forbiddenScope->getStatusCode());
        $this->assertStringContainsString('FORBIDDEN_SCOPE', (string) $forbiddenScope->getContent());

        // Allowed scope for env_whatsapp still passes
        $allowedReq = Request::create('/api/v1/external/umkm/search', 'GET');
        $allowedReq->headers->set('Authorization', 'Bearer '.$secret);
        $allowed = $mw->handle($allowedReq, fn () => new Response('ok', 200), 'umkm-read');
        $this->assertSame(200, $allowed->getStatusCode());
    }
}
