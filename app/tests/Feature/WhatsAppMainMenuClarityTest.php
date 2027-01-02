<?php

namespace Tests\Feature;

use App\Models\WhatsappSession;
use App\Services\WhatsApp\IntentHandler;
use App\Services\WhatsApp\JasaRegistrationBotHandler;
use App\Services\WhatsApp\OwnerHandler;
use App\Services\WhatsApp\StateHandler;
use App\Services\WhatsApp\UmkmPromoRegistrationHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WhatsAppMainMenuClarityTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_wa_menu_clarity';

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
            $table->string('full_region_name')->nullable();
            $table->string('public_url')->nullable();
            $table->json('whatsapp_bot_menu')->nullable();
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

        Schema::create('ai_trusted_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('phone_number')->unique();
            $table->string('lid_identifier')->nullable();
            $table->string('name');
            $table->string('role')->default('contributor');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ai_memories', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->nullable();
            $table->string('user_name')->nullable();
            $table->text('context')->nullable();
            $table->timestamps();
        });

        Schema::create('umkm', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama_usaha');
            $table->string('no_wa')->nullable();
            $table->string('desa')->nullable();
            $table->string('status')->default('aktif');
            $table->boolean('allow_social_promo')->default(true);
            $table->timestamp('last_blasted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('umkm_products', function (Blueprint $table) {
            $table->id();
            $table->uuid('umkm_id');
            $table->string('nama_produk');
            $table->decimal('harga', 15, 2)->default(0);
            $table->boolean('is_available')->default(true);
            $table->timestamps();
        });

        Schema::create('umkm_locals', function (Blueprint $table) {
            $table->id();
            $table->string('module')->default('umkm');
            $table->string('name');
            $table->string('contact_wa')->nullable();
            $table->boolean('is_verified')->default(true);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_flagged')->default(false);
            $table->timestamps();
        });

        Schema::create('work_directory', function (Blueprint $table) {
            $table->id();
            $table->string('display_name');
            $table->string('job_title')->nullable();
            $table->string('service_area')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('status')->default('active');
            $table->boolean('is_on_holiday')->default(false);
            $table->timestamps();
        });

        DB::table('app_profiles')->insert([
            'app_name' => 'Kecamatan Besuk',
            'region_name' => 'Besuk',
            'full_region_name' => 'Kecamatan Besuk',
            'public_url' => 'https://kecamatanbesuk.web.id',
            'whatsapp_bot_menu' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);

        parent::tearDown();
    }

    public function test_main_menu_displays_unambiguous_labels(): void
    {
        $res = app(IntentHandler::class)->handle('6281200001111', 'menu');

        $this->assertSame('menu', $res['intent']);
        $this->assertSame('MAIN_MENU', $res['state_update']);
        $this->assertStringContainsString('LAYANAN & CEK BERKAS', $res['reply']);
        $this->assertStringContainsString('CARI PRODUK UMKM', $res['reply']);
        $this->assertStringContainsString('CARI JASA & TENAGA KERJA', $res['reply']);
        $this->assertStringContainsString('PENGADUAN WARGA', $res['reply']);
        $this->assertStringContainsString('DAFTAR PROMOSI UMKM / JASA', $res['reply']);
    }

    public function test_menu_2_empty_catalog_is_clear_and_not_ambiguous(): void
    {
        $phone = '6281200002222';
        $session = WhatsappSession::getOrCreate($phone);
        $session->updateState('MAIN_MENU');

        $res = app(StateHandler::class)->handle($session->fresh(), '2');

        $this->assertSame('umkm_featured', $res['intent']);
        $this->assertStringContainsString('ETALASE PRODUK UMKM', $res['reply']);
        $this->assertStringNotContainsString('sedang diperbarui', $res['reply']);
    }

    public function test_menu_5_opens_interactive_owner_menu_for_umkm_jasa_and_portal(): void
    {
        $phone = '6281200003333';
        $session = WhatsappSession::getOrCreate($phone);
        $session->updateState('MAIN_MENU');

        $stateHandler = app(StateHandler::class);

        $menu5 = $stateHandler->handle($session->fresh(), '5');
        $this->assertSame('owner_menu', $menu5['intent']);
        $this->assertSame(OwnerHandler::STATE_OWNER_MENU, $menu5['state_update']);

        // Choice 1 -> UMKM promo registration
        $session->fresh()->updateState(OwnerHandler::STATE_OWNER_MENU);
        $c1 = $stateHandler->handle($session->fresh(), '1');
        $this->assertSame('umkm_promo_start', $c1['intent']);
        $this->assertSame(UmkmPromoRegistrationHandler::STATE_NAMA_DESA, $c1['state_update']);

        // Choice 2 -> Jasa registration
        $session->fresh()->updateState(OwnerHandler::STATE_OWNER_MENU);
        $c2 = $stateHandler->handle($session->fresh(), '2');
        $this->assertSame('jasa_reg_start', $c2['intent']);
        $this->assertSame(JasaRegistrationBotHandler::STATE_NAMA_DESA, $c2['state_update']);

        // Choice 3 -> Portal Warga links
        $session->fresh()->updateState(OwnerHandler::STATE_OWNER_MENU);
        $c3 = $stateHandler->handle($session->fresh(), '3');
        $this->assertSame('owner_portal_link', $c3['intent']);
        $this->assertNull($c3['state_update']);
        $this->assertStringContainsString('/portal-warga/masuk', $c3['reply']);
    }
}
