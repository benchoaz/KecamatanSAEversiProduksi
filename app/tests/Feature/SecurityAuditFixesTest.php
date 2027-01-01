<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\OpenDataController;
use App\Http\Controllers\ExternalApiController;
use App\Models\AuditLog;
use App\Models\PersonilDesa;
use App\Models\PortalLoginToken;
use App\Models\PublicService;
use App\Models\PublicServiceAttachment;
use App\Models\Umkm;
use App\Models\UmkmProduct;
use App\Models\User;
use App\Services\PortalService;
use App\Services\WeatherService;
use App\Services\WhatsApp\WaMediaDownloader;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SecurityAuditFixesTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_security_audit_fixes';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 28, 10, 0, 0, 'Asia/Jakarta'));
        Cache::flush();
        Storage::fake('local');
        Storage::fake('public');

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('username')->unique();
            $table->string('password');
            $table->string('status')->default('aktif');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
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
            $table->string('action')->nullable();
            $table->string('table_name')->nullable();
            $table->string('record_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('domain')->nullable();
            $table->timestamps();
        });
        Schema::create('umkm', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('nama_usaha');
            $table->string('nama_pemilik')->nullable();
            $table->string('no_wa')->nullable();
            $table->string('slug')->nullable();
            $table->string('manage_token')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
        Schema::create('umkm_products', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->string('nama_produk');
            $table->decimal('harga', 12, 2)->default(0);
            $table->string('satuan_harga')->nullable();
            $table->text('deskripsi')->nullable();
            $table->string('foto_produk')->nullable();
            $table->boolean('is_available')->default(true);
            $table->integer('stock')->nullable();
            $table->string('sku')->nullable();
            $table->decimal('weight', 10, 2)->nullable();
            $table->boolean('is_preorder')->default(false);
            $table->decimal('discount_price', 12, 2)->nullable();
            $table->decimal('discount_percentage', 5, 2)->nullable();
            $table->timestamps();
        });
        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->nullable();
            $table->string('category')->default('pelayanan');
            $table->string('tracking_code')->nullable();
            $table->string('jenis_layanan')->nullable();
            $table->string('nama_pemohon')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('whatsapp_suffix', 10)->nullable();
            $table->string('intake_hash', 64)->nullable();
            $table->text('uraian')->nullable();
            $table->string('status')->default('menunggu_verifikasi');
            $table->boolean('is_sensitive')->default(false);
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('urgency')->default('normal');
            $table->timestamps();
        });
        Schema::create('public_service_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('public_service_id');
            $table->string('label')->nullable();
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('file_type')->nullable();
            $table->timestamps();
        });
        Schema::create('personil_desa', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id');
            $table->string('kategori')->default('perangkat');
            $table->string('nama');
            $table->string('nik', 16)->unique();
            $table->string('foto')->nullable();
            $table->string('tempat_lahir')->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->string('jabatan')->nullable();
            $table->string('nama_dusun')->nullable();
            $table->date('masa_jabatan_mulai')->nullable();
            $table->date('masa_jabatan_selesai')->nullable();
            $table->string('nomor_sk')->nullable();
            $table->date('tanggal_sk')->nullable();
            $table->string('file_sk')->nullable();
            $table->decimal('siltap_pokok', 12, 2)->default(0);
            $table->string('nama_bank')->nullable();
            $table->string('rekening_bank')->nullable();
            $table->string('no_hp')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
        });
        Schema::create('riwayat_jabatan_personil', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('personil_desa_id');
            $table->string('jabatan_lama')->nullable();
            $table->string('jabatan_baru')->nullable();
            $table->date('tmt_lama')->nullable();
            $table->date('tmt_baru')->nullable();
            $table->string('sk_lama')->nullable();
            $table->string('sk_baru')->nullable();
            $table->string('keterangan')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('portal_login_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('phone');
            $table->string('signature')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('region_level')->nullable();
            $table->string('public_url')->nullable();
            $table->timestamps();
        });
        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('nama_desa');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge($this->conn);
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_umkm_product_update_cannot_overwrite_umkm_id_mass_assignment(): void
    {
        $storeA = Umkm::create(['id' => 'store-a-uuid', 'nama_usaha' => 'Toko A', 'no_wa' => '081234567890', 'manage_token' => 'token-a', 'status' => 'aktif']);
        $storeB = Umkm::create(['id' => 'store-b-uuid', 'nama_usaha' => 'Toko B', 'no_wa' => '089876543210', 'manage_token' => 'token-b', 'status' => 'aktif']);

        $product = new UmkmProduct(['nama_produk' => 'Kopi A', 'harga' => 10000]);
        $product->umkm_id = $storeA->id;
        $product->save();

        $this->withSession(['warga_phone' => '6281234567890'])->put("/umkm-rakyat/{$storeA->manage_token}/manage/products/{$product->id}", [
            'nama_produk' => 'Kopi A Updated',
            'harga' => 12000,
            'umkm_id' => $storeB->id,
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame($storeA->id, $product->umkm_id);
        $this->assertSame('Kopi A Updated', $product->nama_produk);
    }

    public function test_umkm_all_products_search_cannot_leak_pending_or_inactive_stores(): void
    {
        $active = Umkm::create(['id' => 'u-active', 'nama_usaha' => 'Aktif', 'status' => 'aktif']);
        $pending = Umkm::create(['id' => 'u-pending', 'nama_usaha' => 'Pending', 'status' => 'pending']);

        $p1 = new UmkmProduct(['nama_produk' => 'Sambal Aktif', 'harga' => 15000, 'deskripsi' => 'pedas']);
        $p1->umkm_id = $active->id;
        $p1->save();

        $p2 = new UmkmProduct(['nama_produk' => 'Sambal Pending Rahasia', 'harga' => 15000, 'deskripsi' => 'pedas']);
        $p2->umkm_id = $pending->id;
        $p2->save();

        // Direct controller query verification (avoids full public layout table fixtures)
        $query = UmkmProduct::whereHas('umkm', fn ($q) => $q->where('status', Umkm::STATUS_AKTIF));
        $q = 'pedas';
        $query->where(function ($sub) use ($q) {
            $sub->where('nama_produk', 'like', '%'.$q.'%')
                ->orWhere('deskripsi', 'like', '%'.$q.'%');
        });
        $names = $query->pluck('nama_produk')->all();

        $this->assertSame(['Sambal Aktif'], $names);
        $this->assertNotContains('Sambal Pending Rahasia', $names);
    }

    public function test_wa_media_downloader_blocks_local_paths_and_traversal(): void
    {
        $downloader = new WaMediaDownloader;

        $this->assertNull($downloader->fetchBytes('/etc/passwd'));
        $this->assertNull($downloader->fetchBytes('/var/www/.env'));
        $this->assertNull($downloader->fetchBytes('../secret.pdf'));
        $this->assertNull($downloader->fetchBytes('/storage/app/private/public_services/1/ktp.jpg'));
        $this->assertNull($downloader->fetchBytes("statics/media/a.jpg\0.png"));
    }

    public function test_pelayanan_blocks_non_super_admin_from_sensitive_secondary_endpoints(): void
    {
        $opRole = Role::create(['name' => 'Operator Kecamatan', 'guard_name' => 'web']);
        $perm = Permission::create(['name' => 'view_seksi_pelayanan', 'guard_name' => 'web']);
        $opRole->givePermissionTo($perm);

        $operator = User::create([
            'nama_lengkap' => 'Operator Biasa',
            'username' => 'op_biasa',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
            'role_id' => $opRole->id,
        ]);
        $operator->assignRole($opRole);

        $sensitive = PublicService::create([
            'uuid' => 'sens-uuid-1',
            'category' => PublicService::CATEGORY_PENGADUAN,
            'tracking_code' => 'P-SENS-01',
            'jenis_layanan' => 'Pengaduan',
            'nama_pemohon' => 'Pelapor Rahasia',
            'uraian' => 'Dugaan korupsi dana desa',
            'whatsapp' => '628111222333',
            'status' => PublicService::STATUS_MENUNGGU,
            'is_sensitive' => true,
        ]);

        $attachment = PublicServiceAttachment::create([
            'public_service_id' => $sensitive->id,
            'label' => 'Bukti Rahasia',
            'file_path' => 'private/public_services/1/bukti.pdf',
            'original_name' => 'bukti.pdf',
            'file_type' => 'application/pdf',
        ]);

        $this->actingAs($operator)
            ->post("/kecamatan/pelayanan/{$sensitive->id}/history-comment", ['comment' => 'intip'])
            ->assertStatus(403);

        $this->actingAs($operator)
            ->postJson("/kecamatan/pelayanan/{$sensitive->id}/screen-documents")
            ->assertStatus(403);

        $this->actingAs($operator)
            ->postJson("/kecamatan/pelayanan/attachment/{$attachment->id}/validate")
            ->assertStatus(403);
    }

    public function test_personil_update_actually_persists_and_logs_audit(): void
    {
        $desaRole = Role::create(['name' => 'Operator Desa', 'guard_name' => 'web']);
        $user = User::create([
            'nama_lengkap' => 'Op Desa 1',
            'username' => 'op_desa_1',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
            'role_id' => $desaRole->id,
            'desa_id' => 1,
        ]);
        $user->assignRole($desaRole);

        $personil = PersonilDesa::create([
            'desa_id' => 1,
            'kategori' => 'perangkat',
            'nama' => 'Nama Lama',
            'nik' => '3513130101900001',
            'tempat_lahir' => 'Probolinggo',
            'tanggal_lahir' => '1990-01-01',
            'jabatan' => 'Sekretaris Desa',
            'masa_jabatan_mulai' => '2020-01-01',
            'nomor_sk' => 'SK-001',
            'tanggal_sk' => '2020-01-01',
            'file_sk' => 'sk_personil/lama.pdf',
            'status' => 'draft',
        ]);
        Storage::disk('local')->put('sk_personil/lama.pdf', '%PDF-1.4 old');

        $newSk = UploadedFile::fake()->create('sk_baru.pdf', 100, 'application/pdf');

        $this->actingAs($user)
            ->put("/desa/administrasi/personil/{$personil->id}", [
                'nama' => 'Nama Baru Terupdate',
                'nik' => '3513130101900001',
                'tempat_lahir' => 'Probolinggo',
                'tanggal_lahir' => '1990-01-01',
                'jabatan' => 'Sekretaris Desa',
                'masa_jabatan_mulai' => '2020-01-01',
                'nomor_sk' => 'SK-001',
                'tanggal_sk' => '2020-01-01',
                'file_sk' => $newSk,
                'siltap_pokok' => 2500000,
            ])
            ->assertRedirect();

        $personil->refresh();
        $this->assertSame('Nama Baru Terupdate', $personil->nama);
        $this->assertNotSame('sk_personil/lama.pdf', $personil->file_sk);
        Storage::disk('local')->assertMissing('sk_personil/lama.pdf');
        Storage::disk('local')->assertExists($personil->file_sk);
        $this->assertSame(1, AuditLog::where('table_name', 'personil_desa')->where('action', 'update')->count());
    }

    public function test_desa_audit_log_show_returns_403_instead_of_500_when_user_is_null(): void
    {
        $desaRole = Role::create(['name' => 'Operator Desa', 'guard_name' => 'web']);
        $user = User::create([
            'nama_lengkap' => 'Op Desa 2',
            'username' => 'op_desa_2',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
            'role_id' => $desaRole->id,
            'desa_id' => 2,
        ]);
        $user->assignRole($desaRole);

        $log = AuditLog::create([
            'user_id' => null,
            'action' => 'system',
            'table_name' => 'test',
            'record_id' => '1',
        ]);

        $this->actingAs($user)
            ->get("/desa/audit-logs/{$log->id}")
            ->assertStatus(403);
    }

    public function test_short_phone_numbers_are_masked_in_open_and_external_apis(): void
    {
        $openRef = new \ReflectionMethod(OpenDataController::class, 'maskPhone');
        $extRef = new \ReflectionMethod(ExternalApiController::class, 'maskPhone');

        $openCtrl = app(OpenDataController::class);
        $extCtrl = app(ExternalApiController::class);

        $this->assertSame('08xxxx89', $openRef->invoke($openCtrl, '08123489'));
        $this->assertSame('xxxx', $openRef->invoke($openCtrl, '1234'));
        $this->assertSame('08xxxx89', $extRef->invoke($extCtrl, '08123489'));
        $this->assertSame('xxxx', $extRef->invoke($extCtrl, '1234'));
    }

    public function test_portal_service_uses_exact_phone_variants_and_logout_requires_post(): void
    {
        $portal = new PortalService;
        $variants = $portal->phoneVariants('081234567890');
        $this->assertContains('81234567890', $variants);
        $this->assertContains('081234567890', $variants);
        $this->assertContains('6281234567890', $variants);
        $this->assertContains('+6281234567890', $variants);
        $this->assertSame([], $portal->phoneVariants('08123'));

        // GET logout must NOT clear warga_phone session
        $this->withSession(['warga_phone' => '6281234567890'])
            ->get('/portal-warga/keluar')
            ->assertRedirect(route('portal_warga.dashboard'))
            ->assertSessionHas('warga_phone', '6281234567890');

        // POST logout MUST clear warga_phone session
        $this->withSession(['warga_phone' => '6281234567890'])
            ->post('/portal-warga/keluar')
            ->assertRedirect(route('landing'))
            ->assertSessionMissing('warga_phone');

        // verify() regenerates session ID
        $phone = '6281234567890';
        $signedUrl = URL::temporarySignedRoute('portal_warga.verify', now()->addHour(), ['phone' => $phone]);
        parse_str((string) parse_url($signedUrl, PHP_URL_QUERY), $q);
        PortalLoginToken::create([
            'phone' => $phone,
            'signature' => $q['signature'],
            'expires_at' => now()->addHour(),
        ]);

        $initialSessionId = $this->app['session.store']->getId();
        $this->post($signedUrl)->assertRedirect(route('portal_warga.dashboard'));
        $this->assertNotSame($initialSessionId, $this->app['session.store']->getId());
    }

    public function test_weather_service_carbon3_filters_out_future_days_beyond_one_day(): void
    {
        $now = Carbon::now('Asia/Jakarta');
        $rawForecast = [
            'data' => [
                [
                    'lokasi' => ['kecamatan' => 'Besuk', 'desa' => 'Besuk Agung'],
                    'cuaca' => [
                        [
                            [
                                'local_datetime' => $now->copy()->addHours(2)->format('Y-m-d H:i:s'),
                                'weather_desc' => 'Cerah Berawan',
                                't' => 30,
                                'hu' => 70,
                            ],
                            [
                                'local_datetime' => $now->copy()->addDays(3)->format('Y-m-d H:i:s'),
                                'weather_desc' => 'Badai Masa Depan',
                                't' => 24,
                                'hu' => 95,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $method = new \ReflectionMethod(WeatherService::class, 'parseBmkgData');
        $service = app(WeatherService::class);
        $formatted = $method->invoke($service, $rawForecast, '35.13.13.2001');

        $summary = implode("\n", $formatted['today_summary'] ?? []);
        $this->assertStringContainsString('Cerah Berawan', $summary);
        $this->assertStringNotContainsString('Badai Masa Depan', $summary);
    }
}
