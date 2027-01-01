<?php

namespace Tests\Feature;

use App\Http\Controllers\UmkmRakyatController;
use App\Models\AppProfile;
use App\Models\PublicService;
use App\Models\Umkm;
use App\Services\WhatsApp\StatusHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class BugBountyRemediationTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_bug_bounty_remediation';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->default('BesukSAE');
            $table->string('region_name')->default('Kecamatan Uji');
            $table->string('region_level')->default('kecamatan');
            $table->string('logo_path')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('office_hours_mon_thu')->nullable();
            $table->string('office_hours_fri')->nullable();
            $table->string('public_url')->nullable();
            $table->timestamps();
        });

        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('nama_desa');
            $table->timestamps();
        });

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

        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('tracking_code', 32)->nullable();
            $table->string('category')->default('pelayanan');
            $table->string('jenis_layanan')->nullable();
            $table->string('nama_pemohon')->nullable();
            $table->string('nik')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('whatsapp_suffix', 16)->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->text('uraian')->nullable();
            $table->string('status')->default('menunggu_verifikasi');
            $table->string('privacy_type')->default('normal');
            $table->boolean('is_sensitive')->default(false);
            $table->text('public_response')->nullable();
            $table->string('completion_type')->nullable();
            $table->string('result_file_path')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('citizen_feedback')->nullable();
            $table->timestamp('feedback_at')->nullable();
            $table->string('source')->nullable();
            $table->string('intake_hash')->nullable();
            $table->timestamps();
        });

        Schema::create('umkm', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('nama_usaha');
            $table->string('nama_pemilik')->nullable();
            $table->string('nik')->nullable();
            $table->string('no_wa')->nullable();
            $table->string('desa')->nullable();
            $table->string('jenis_usaha')->nullable();
            $table->string('slug')->nullable();
            $table->string('manage_token')->nullable();
            $table->string('status')->default('aktif');
            $table->boolean('is_verified')->default(true);
            $table->boolean('allow_social_promo')->default(false);
            $table->timestamps();
        });

        Schema::create('umkm_products', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->string('nama_produk');
            $table->decimal('harga', 12, 2)->default(0);
            $table->boolean('is_available')->default(true);
            $table->integer('stock')->default(0);
            $table->timestamps();
        });

        Schema::create('umkm_orders', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->string('status')->default('pending');
            $table->decimal('total_price', 12, 2)->default(0);
            $table->timestamps();
        });

        AppProfile::create([
            'app_name' => 'BesukSAE',
            'region_name' => 'Kecamatan Uji',
            'region_level' => 'kecamatan',
            'public_url' => 'https://example.go.id',
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge($this->conn);
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_m01_web_chat_status_lookup_hides_public_response_and_enforces_lockout(): void
    {
        PublicService::create([
            'uuid' => (string) Str::uuid(),
            'tracking_code' => 'AB12CD34',
            'category' => PublicService::CATEGORY_PELAYANAN,
            'jenis_layanan' => 'Surat Keterangan Domisili',
            'nama_pemohon' => 'Budi Santoso',
            'whatsapp' => '6281234567890',
            'status' => PublicService::STATUS_DIPROSES,
            'privacy_type' => PublicService::PRIVACY_NORMAL,
            'is_sensitive' => false,
            'public_response' => 'RAHASIA_DETAIL_PETUGAS_123',
        ]);

        PublicService::create([
            'uuid' => (string) Str::uuid(),
            'tracking_code' => 'EF56GH78',
            'category' => PublicService::CATEGORY_PENGADUAN,
            'jenis_layanan' => 'Pengaduan Kekerasan Rumah Tangga',
            'nama_pemohon' => 'Siti Aminah',
            'whatsapp' => '6281299998888',
            'status' => PublicService::STATUS_DIPROSES,
            'privacy_type' => PublicService::PRIVACY_RAHASIA,
            'is_sensitive' => false,
            'public_response' => 'TINDAK_LANJUT_TERTUTUP',
        ]);

        $handler = new StatusHandler;

        $normalRes = $handler->lookupForWebChat('AB12CD34', 'sess-1', 'iphash-1');
        $this->assertSame('web_status_found', $normalRes['intent']);
        $this->assertStringContainsString('Bu** Sa****', $normalRes['reply']);
        $this->assertStringNotContainsString('Budi Santoso', $normalRes['reply']);
        $this->assertStringNotContainsString('RAHASIA_DETAIL_PETUGAS_123', $normalRes['reply']);
        $this->assertStringContainsString('verifikasi dengan Nomor WhatsApp pendaftar', $normalRes['reply']);

        $privateRes = $handler->lookupForWebChat('EF56GH78', 'sess-1', 'iphash-1');
        $this->assertSame('web_status_found', $privateRes['intent']);
        $this->assertStringContainsString('Dirahasiakan', $privateRes['reply']);
        $this->assertStringContainsString('Pengaduan Masyarakat', $privateRes['reply']);
        $this->assertStringNotContainsString('Kekerasan', $privateRes['reply']);
        $this->assertStringNotContainsString('TINDAK_LANJUT_TERTUTUP', $privateRes['reply']);

        // Trigger lockout after 5 wrong guesses on the same session/ipHash
        for ($i = 1; $i <= 5; $i++) {
            $miss = $handler->lookupForWebChat('MISS000'.$i, 'sess-brute', 'iphash-brute');
            $this->assertSame('web_status_not_found', $miss['intent']);
        }

        $blocked = $handler->lookupForWebChat('AB12CD34', 'sess-brute', 'iphash-brute');
        $this->assertSame('web_status_rate_limited', $blocked['intent']);
    }

    public function test_m02_umkm_seller_routes_require_matching_portal_session_and_set_privacy_headers(): void
    {
        $umkm = Umkm::create([
            'id' => (string) Str::uuid(),
            'nama_usaha' => 'Toko Uji',
            'nama_pemilik' => 'Pemilik Uji',
            'no_wa' => '081234567890',
            'desa' => 'Desa Satu',
            'slug' => 'toko-uji',
            'manage_token' => 'SECURE_TOK_'.Str::random(24),
            'status' => Umkm::STATUS_AKTIF,
        ]);

        // 1. No session -> redirect to Portal Warga login (HTML) / 403 (JSON)
        $this->get(route('umkm_rakyat.manage.seller.dashboard', $umkm->manage_token))
            ->assertRedirect(route('portal_warga.login'));

        $this->getJson(route('umkm_rakyat.manage.seller.dashboard', $umkm->manage_token))
            ->assertStatus(403);

        // 2. Different citizen session -> blocked
        $this->withSession(['warga_phone' => '6289999999999'])
            ->getJson(route('umkm_rakyat.manage.seller.dashboard', $umkm->manage_token))
            ->assertStatus(403);

        // 3. Matching owner session -> allowed with strict anti-leak headers
        $res = $this->withSession(['warga_phone' => '6281234567890'])
            ->get(route('umkm_rakyat.manage.seller.dashboard', $umkm->manage_token));
        $res->assertOk();
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertSame('noindex, nofollow', $res->headers->get('X-Robots-Tag'));
        $this->assertSame('no-referrer', $res->headers->get('Referrer-Policy'));

        // 4. Dead-code emergency bypass method removed
        $this->assertFalse(method_exists(UmkmRakyatController::class, 'sendAccessLink'));
    }

    public function test_l01_receipt_masks_whatsapp_sets_privacy_headers_blocks_sensitive_and_feedback_requires_selesai(): void
    {
        $normal = PublicService::create([
            'uuid' => (string) Str::uuid(),
            'tracking_code' => 'RCP12345',
            'category' => PublicService::CATEGORY_PELAYANAN,
            'jenis_layanan' => 'SKTM',
            'nama_pemohon' => 'Andi Wijaya',
            'nik' => '3513010101010001',
            'whatsapp' => '081234567890',
            'status' => PublicService::STATUS_MENUNGGU,
            'privacy_type' => PublicService::PRIVACY_NORMAL,
            'is_sensitive' => false,
        ]);

        $sensitive = PublicService::create([
            'uuid' => (string) Str::uuid(),
            'tracking_code' => 'SEN99999',
            'category' => PublicService::CATEGORY_PENGADUAN,
            'jenis_layanan' => 'Pengaduan Rahasia',
            'nama_pemohon' => 'Rahasia',
            'whatsapp' => '081299998888',
            'status' => PublicService::STATUS_MENUNGGU,
            'privacy_type' => PublicService::PRIVACY_RAHASIA,
            'is_sensitive' => true,
        ]);

        $receiptRes = $this->get(route('receipt.preview', $normal->uuid));
        $receiptRes->assertOk();
        $receiptRes->assertSee('0812xxxx890');
        $receiptRes->assertDontSee('081234567890');
        $receiptRes->assertDontSee('3513010101010001');
        $this->assertStringContainsString('no-store', (string) $receiptRes->headers->get('Cache-Control'));
        $this->assertSame('noindex, nofollow', $receiptRes->headers->get('X-Robots-Tag'));
        $this->assertSame('no-referrer', $receiptRes->headers->get('Referrer-Policy'));

        // Sensitive complaint receipt blocked for public guest
        $this->get(route('receipt.preview', $sensitive->uuid))
            ->assertStatus(403);

        // Feedback rejected before STATUS_SELESAI
        $this->postJson(route('public.service.feedback', $normal->uuid), [
            'rating' => 1,
            'citizen_feedback' => 'Belum selesai',
        ])->assertStatus(422);
        $this->assertNull($normal->fresh()->rating);

        // Feedback accepted once completed
        $normal->update(['status' => PublicService::STATUS_SELESAI]);
        $this->postJson(route('public.service.feedback', $normal->uuid), [
            'rating' => 5,
            'citizen_feedback' => 'Pelayanan cepat',
        ])->assertOk();
        $this->assertSame(5, $normal->fresh()->rating);
    }

    public function test_c01_and_l02_infra_hardening_configs(): void
    {
        $nginxConf = (string) file_get_contents(base_path('docker/nginx/conf.d/default.conf'));
        $this->assertStringContainsString('real_ip_header X-Forwarded-For;', $nginxConf);
        $this->assertStringContainsString('real_ip_recursive on;', $nginxConf);
        $this->assertStringContainsString('fastcgi_param HTTP_X_FORWARDED_FOR $remote_addr;', $nginxConf);
        $this->assertStringNotContainsString('real_ip_header CF-Connecting-IP;', $nginxConf);

        $compose = (string) file_get_contents(dirname(base_path()).'/docker-compose.yml');
        $this->assertStringContainsString('FORENSIC_API_TOKEN=${FORENSIC_API_TOKEN:-}', $compose);
        $this->assertStringContainsString('FORENSIC_REQUIRE_TOKEN=${FORENSIC_REQUIRE_TOKEN:-false}', $compose);

        $forensicPy = (string) file_get_contents(dirname(base_path()).'/services/forensic/forensic_service.py');
        $this->assertStringContainsString('def _verify_forensic_token(', $forensicPy);
        $this->assertSame(2, substr_count($forensicPy, '_verify_forensic_token(x_forensic_token)'));
    }
}
