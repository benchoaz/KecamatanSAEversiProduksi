<?php

namespace Tests\Feature;

use App\Http\Controllers\Kecamatan\PelayananController;
use App\Models\PublicService;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CitizenStorageSecurityTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_citizen_storage_security';

    private string $tempRelDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('username')->unique();
            $table->string('password');
            $table->string('status')->default('aktif');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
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

        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('tracking_code', 32)->nullable();
            $table->string('category')->default('pelayanan');
            $table->string('jenis_layanan')->nullable();
            $table->string('nama_pemohon')->nullable();
            $table->string('status')->default('menunggu_verifikasi');
            $table->boolean('is_sensitive')->default(false);
            $table->string('file_path_1')->nullable();
            $table->string('file_path_2')->nullable();
            $table->string('result_file_path')->nullable();
            $table->string('intake_hash')->nullable();
            $table->timestamps();
        });

        Schema::create('complaint_access_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('public_service_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('accessed_at')->nullable();
            $table->timestamps();
        });

        $this->tempRelDir = 'private/public_services/_test_'.Str::random(8);
        File::ensureDirectoryExists(storage_path('app/'.$this->tempRelDir));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/'.$this->tempRelDir));
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);
        parent::tearDown();
    }

    public function test_nginx_blocks_direct_public_access_to_citizen_upload_directories(): void
    {
        $nginxConf = (string) file_get_contents(base_path('docker/nginx/conf.d/default.conf'));

        foreach (['/storage/facility_letters/', '/storage/public_services/', '/storage/pengaduan/'] as $protectedPath) {
            $this->assertStringContainsString("location ^~ {$protectedPath}", $nginxConf);
        }
    }

    public function test_pelayanan_show_blade_does_not_link_result_or_legacy_files_via_public_storage(): void
    {
        $blade = (string) file_get_contents(resource_path('views/kecamatan/pelayanan/show.blade.php'));

        $this->assertStringNotContainsString("asset('storage/' . \$complaint->result_file_path)", $blade);
        $this->assertStringContainsString("route('kecamatan.pelayanan.result.file'", $blade);
        $this->assertStringContainsString("route('kecamatan.pelayanan.legacy.file'", $blade);
    }

    public function test_guests_cannot_access_pelayanan_result_or_legacy_file_routes(): void
    {
        $service = PublicService::create([
            'uuid' => (string) Str::uuid(),
            'category' => 'pelayanan',
            'nama_pemohon' => 'Warga Uji',
        ]);

        $this->get(route('kecamatan.pelayanan.result.file', $service->id))
            ->assertRedirect(route('login'));

        $this->get(route('kecamatan.pelayanan.legacy.file', ['id' => $service->id, 'slot' => '1']))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_admin_can_download_private_result_and_legacy_files_with_no_store_headers(): void
    {
        $resultRel = $this->tempRelDir.'/hasil.pdf';
        $legacyRel = $this->tempRelDir.'/ktp_legacy.jpg';
        file_put_contents(storage_path('app/'.$resultRel), "%PDF-1.4\n%test");
        file_put_contents(storage_path('app/'.$legacyRel), 'fake-jpg-bytes');

        $admin = User::create([
            'nama_lengkap' => 'Admin Uji',
            'username' => 'admin',
            'password' => bcrypt('secret123'),
            'status' => 'aktif',
        ]);
        $superRoleId = DB::table('roles')->insertGetId([
            'name' => 'Super Admin',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $superRoleId,
            'model_type' => User::class,
            'model_id' => $admin->id,
        ]);
        $admin->load('roles');

        $service = PublicService::create([
            'uuid' => (string) Str::uuid(),
            'category' => 'pelayanan',
            'nama_pemohon' => 'Warga Uji',
            'is_sensitive' => true,
            'file_path_1' => $legacyRel,
            'result_file_path' => $resultRel,
        ]);

        $this->actingAs($admin);

        $controller = app(PelayananController::class);

        $resResult = $controller->serveResultFile($service->id);
        $this->assertSame(200, $resResult->getStatusCode());
        $this->assertSame('nosniff', $resResult->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $resResult->headers->get('Cache-Control'));

        $resLegacy = $controller->serveLegacyFile($service->id, '1');
        $this->assertSame(200, $resLegacy->getStatusCode());
        $this->assertSame('nosniff', $resLegacy->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $resLegacy->headers->get('Cache-Control'));

        $this->assertSame(2, DB::table('complaint_access_logs')->where('public_service_id', $service->id)->count());
    }

    public function test_non_super_admin_cannot_access_sensitive_result_or_legacy_files_and_traversal_is_blocked(): void
    {
        $resultRel = $this->tempRelDir.'/rahasia.pdf';
        file_put_contents(storage_path('app/'.$resultRel), "%PDF-1.4\n%secret");

        $staff = User::create([
            'nama_lengkap' => 'Staf Biasa',
            'username' => 'staf_biasa',
            'password' => bcrypt('secret123'),
            'status' => 'aktif',
        ]);

        $sensitive = PublicService::create([
            'uuid' => (string) Str::uuid(),
            'category' => 'pengaduan',
            'nama_pemohon' => 'Pelapor Rahasia',
            'is_sensitive' => true,
            'file_path_1' => $resultRel,
            'result_file_path' => $resultRel,
        ]);

        $traversal = PublicService::create([
            'uuid' => (string) Str::uuid(),
            'category' => 'pelayanan',
            'nama_pemohon' => 'Uji Traversal',
            'is_sensitive' => false,
            'result_file_path' => '../../.env',
        ]);

        $this->actingAs($staff);
        $controller = app(PelayananController::class);

        try {
            $controller->serveResultFile($sensitive->id);
            $this->fail('Expected 403 for non-super-admin on sensitive result file.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        try {
            $controller->serveLegacyFile($sensitive->id, '1');
            $this->fail('Expected 403 for non-super-admin on sensitive legacy file.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        try {
            $controller->serveResultFile($traversal->id);
            $this->fail('Expected 404 for path traversal.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }
}
