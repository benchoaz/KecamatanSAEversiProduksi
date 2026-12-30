<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\Berita;
use App\Models\TrantibumKejadian;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\User;
use App\Models\WhatsappSession;
use App\Services\WhatsApp\AiManagerRouter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AiManagerPhase3RoutingAndPreviewTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_p3_preview';

    private AiTrustedNumber $camat;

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
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('region_level')->nullable();
            $table->string('public_url')->nullable();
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
            $table->string('role')->default('super_admin');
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
        Schema::create('umkm', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('nama_usaha');
            $table->string('nama_pemilik')->nullable();
            $table->string('desa')->nullable();
            $table->string('jenis_usaha')->nullable();
            $table->string('status')->default('pending');
            $table->string('slug')->nullable();
            $table->string('manage_token')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('allow_social_promo')->default(true);
            $table->timestamps();
        });
        Schema::create('umkm_blast_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->string('title');
            $table->string('status')->default('draft');
            $table->json('captions')->nullable();
            $table->timestamps();
        });
        Schema::create('umkm_blast_targets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            $table->string('platform');
            $table->string('status')->default('pending');
            $table->timestamps();
        });
        Schema::create('berita', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->string('slug')->nullable();
            $table->string('kategori')->nullable();
            $table->text('ringkasan')->nullable();
            $table->string('status')->default('draft');
            $table->json('five_w_one_h')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('trantibum_kejadians', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('kategori')->nullable();
            $table->string('jenis_kejadian');
            $table->timestamp('waktu_kejadian')->nullable();
            $table->text('kronologi')->nullable();
            $table->string('status')->default('dilaporkan');
            $table->timestamps();
        });

        AppProfile::create(['app_name' => 'BesukSAE', 'region_name' => 'Besuk', 'region_level' => 'kecamatan']);
        DB::table('desa')->insert(['id' => 1, 'nama_desa' => 'Bago', 'created_at' => now(), 'updated_at' => now()]);
        $u = User::create(['nama_lengkap' => 'Camat', 'username' => 'camat', 'password' => Hash::make('secret'), 'status' => 'aktif']);
        $this->camat = AiTrustedNumber::create([
            'user_id' => $u->id,
            'phone_number' => '6281234568301',
            'name' => 'Camat Besuk',
            'role' => AiTrustedNumber::ROLE_SUPER_ADMIN,
            'scopes' => null,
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

    public function test_signed_preview_supports_uuid_and_phase3_types(): void
    {
        $umkm = Umkm::create(['nama_usaha' => 'Toko Kopi Bago', 'nama_pemilik' => 'Hendra', 'desa' => 'Bago', 'status' => 'pending']);
        $blast = UmkmBlastCampaign::create(['umkm_id' => $umkm->id, 'title' => 'Promo Kopi', 'status' => 'draft', 'captions' => ['facebook' => 'Ngopi yuk!']]);
        $berita = Berita::create(['judul' => 'Festival Desa', 'status' => 'draft']);
        $kjd = TrantibumKejadian::create(['desa_id' => 1, 'jenis_kejadian' => 'Pohon Tumbang', 'status' => 'dilaporkan']);

        $umkmUrl = URL::temporarySignedRoute('signed.preview', now()->addMinutes(30), ['type' => 'umkm', 'id' => $umkm->id]);
        $this->get($umkmUrl)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertJsonFragment(['nama_usaha' => 'Toko Kopi Bago'])
            ->assertJsonMissing(['manage_token' => $umkm->manage_token]);

        $blastUrl = URL::temporarySignedRoute('signed.preview', now()->addMinutes(30), ['type' => 'blast', 'id' => $blast->id]);
        $this->get($blastUrl)->assertOk()->assertJsonFragment(['title' => 'Promo Kopi']);

        $beritaUrl = URL::temporarySignedRoute('signed.preview', now()->addMinutes(30), ['type' => 'berita', 'id' => $berita->id]);
        $this->get($beritaUrl)->assertOk()->assertJsonFragment(['judul' => 'Festival Desa']);

        $trantibumUrl = URL::temporarySignedRoute('signed.preview', now()->addMinutes(30), ['type' => 'trantibum', 'id' => $kjd->id]);
        $this->get($trantibumUrl)->assertOk()->assertJsonFragment(['jenis_kejadian' => 'Pohon Tumbang']);
    }

    public function test_queue_filters_and_cek_shortcuts_work_without_backticks(): void
    {
        $umkm = Umkm::create(['nama_usaha' => 'Warung Sederhana', 'desa' => 'Bago', 'status' => 'pending']);
        $blast = UmkmBlastCampaign::create(['umkm_id' => $umkm->id, 'title' => 'Promo Soto', 'status' => 'draft']);
        $berita = Berita::create(['judul' => 'Berita Draf Uji', 'status' => 'draft']);
        $kjd = TrantibumKejadian::create(['desa_id' => 1, 'jenis_kejadian' => 'Tiang Miring', 'status' => 'dilaporkan']);

        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->camat->phone_number]);

        $qUmkm = $router->tryHandleExplicitCommand($this->camat->phone_number, '#antrean umkm', $session);
        $this->assertStringContainsString('Warung Sederhana', $qUmkm['reply']);
        $this->assertStringContainsString("#BLAST-{$blast->id}", $qUmkm['reply']);
        $this->assertStringNotContainsString('`', $qUmkm['reply']);

        $qBerita = $router->tryHandleExplicitCommand($this->camat->phone_number, '#antrean berita', $session);
        $this->assertStringContainsString("#BRT-{$berita->id}", $qBerita['reply']);

        $qTrantibum = $router->tryHandleExplicitCommand($this->camat->phone_number, '#antrean trantibum', $session);
        $this->assertStringContainsString("#KJD-{$kjd->id}", $qTrantibum['reply']);

        $this->assertStringContainsString('Promo Soto', $router->tryHandleExplicitCommand($this->camat->phone_number, "#cek #BLAST-{$blast->id}", $session)['reply']);
        $this->assertStringContainsString('Berita Draf Uji', $router->tryHandleExplicitCommand($this->camat->phone_number, "#cek #BRT-{$berita->id}", $session)['reply']);
        $this->assertStringContainsString('Tiang Miring', $router->tryHandleExplicitCommand($this->camat->phone_number, "#cek #KJD-{$kjd->id}", $session)['reply']);
    }
}
