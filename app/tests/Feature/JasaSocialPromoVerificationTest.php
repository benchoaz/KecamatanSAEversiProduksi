<?php

namespace Tests\Feature;

use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\WhatsappSession;
use App\Models\WorkDirectory;
use App\Services\UmkmBlastingService;
use App\Services\WhatsApp\JasaRegistrationBotHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JasaSocialPromoVerificationTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_jasa_promo_verify';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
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
            $table->boolean('is_umkm_ai_active')->default(false);
            $table->string('umkm_ai_key')->nullable();
            $table->string('social_default_hashtags')->nullable();
            $table->string('social_default_mentions')->nullable();
            $table->timestamps();
        });

        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('nama_desa');
            $table->timestamps();
        });

        Schema::create('desa_service_operators', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('desa_id');
            $table->string('nama')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('status')->default('aktif');
            $table->timestamp('verified_at')->nullable();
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

        Schema::create('work_directory', function (Blueprint $table) {
            $table->id();
            $table->string('display_name');
            $table->string('job_category')->nullable();
            $table->string('job_type')->nullable();
            $table->string('job_title')->nullable();
            $table->decimal('price', 15, 2)->nullable();
            $table->string('service_area')->nullable();
            $table->string('contact_phone')->nullable();
            $table->text('short_description')->nullable();
            $table->string('data_source')->default('warga');
            $table->boolean('consent_public')->default(true);
            $table->string('status')->default('pending');
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_on_holiday')->default(false);
            $table->string('image_path')->nullable();
            $table->string('manage_token')->nullable();
            $table->string('slug')->nullable();
            $table->timestamps();
        });

        Schema::create('public_services', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->nullable();
            $table->string('tracking_code')->nullable();
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->string('nama_desa_manual')->nullable();
            $table->string('nama_pemohon')->nullable();
            $table->string('jenis_layanan')->nullable();
            $table->text('uraian')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('whatsapp_suffix')->nullable();
            $table->string('status')->default('menunggu');
            $table->string('category')->nullable();
            $table->string('source')->nullable();
            $table->timestamps();
        });

        Schema::create('umkm', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama_usaha');
            $table->string('nama_pemilik')->nullable();
            $table->string('no_wa')->nullable();
            $table->string('desa')->nullable();
            $table->string('jenis_usaha')->nullable();
            $table->text('deskripsi')->nullable();
            $table->string('foto_usaha')->nullable();
            $table->string('status')->default('pending');
            $table->string('source')->default('self-service');
            $table->boolean('is_verified')->default(false);
            $table->boolean('allow_social_promo')->default(false);
            $table->string('slug')->nullable();
            $table->string('manage_token')->nullable();
            $table->timestamps();
        });

        Schema::create('umkm_products', function (Blueprint $table) {
            $table->id();
            $table->uuid('umkm_id');
            $table->string('nama_produk');
            $table->decimal('harga', 15, 2)->default(0);
            $table->text('deskripsi')->nullable();
            $table->string('foto_produk')->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamps();
        });

        Schema::create('umkm_blast_campaigns', function (Blueprint $table) {
            $table->id();
            $table->uuid('umkm_id');
            $table->unsignedBigInteger('umkm_product_id')->nullable();
            $table->string('title');
            $table->string('status')->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->string('poster_square_path')->nullable();
            $table->string('poster_vertical_path')->nullable();
            $table->string('youtube_url')->nullable();
            $table->string('social_video_path')->nullable();
            $table->timestamp('social_video_delete_at')->nullable();
            $table->json('captions')->nullable();
            $table->text('tiktok_video_script')->nullable();
            $table->string('ai_source')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdrawn_by')->nullable();
            $table->text('withdrawn_reason')->nullable();
            $table->timestamp('takedown_completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('umkm_blast_targets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            $table->string('platform');
            $table->string('mode')->default('manual_pack');
            $table->string('status')->default('pending');
            $table->string('external_post_id')->nullable();
            $table->string('permalink_url')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('umkm_admin_log', function (Blueprint $table) {
            $table->id();
            $table->uuid('umkm_id');
            $table->string('action')->default('create');
            $table->string('actor')->default('system');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        DB::table('app_profiles')->insert([
            'app_name' => 'Kecamatan Besuk',
            'region_name' => 'Besuk',
            'full_region_name' => 'Kecamatan Besuk',
            'public_url' => 'https://kecamatanbesuk.web.id',
            'is_umkm_ai_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('desa')->insert([
            'id' => 1,
            'nama_desa' => 'Sindet Lami',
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

    private function seedConfirmSession(string $phone): WhatsappSession
    {
        $session = WhatsappSession::getOrCreate($phone);
        $session->updateState(JasaRegistrationBotHandler::STATE_CONFIRM, [
            'display_name' => 'Paijo',
            'service_area' => 'Sindet Lami',
            'job_title' => 'Tukang Pijet',
            'job_category' => 'Jasa & Keahlian',
            'job_type' => 'jasa',
            'price' => 50000,
            'short_description' => '50 ribu, dijamin nyaman',
            'image_path' => null,
        ]);

        return $session->fresh();
    }

    public function test_ya_saves_only_pending_work_directory_without_social_campaign(): void
    {
        $phone = '6282231200001';
        $session = $this->seedConfirmSession($phone);

        $res = app(JasaRegistrationBotHandler::class)->handleState($session, 'YA');

        $this->assertSame('jasa_reg_submitted', $res['intent']);
        $this->assertSame(1, WorkDirectory::where('contact_phone', $phone)->where('status', 'pending')->count());
        $this->assertSame(0, Umkm::count());
        $this->assertSame(0, UmkmBlastCampaign::count());
    }

    public function test_ya_promo_creates_pending_draft_with_service_card_blocks_publish_until_verified_and_withdraws_on_delete(): void
    {
        $phone = '6282231200002';
        $session = $this->seedConfirmSession($phone);

        $handler = app(JasaRegistrationBotHandler::class);
        $res = $handler->handleState($session, 'YA PROMO');

        $this->assertSame('jasa_reg_submitted', $res['intent']);
        $this->assertStringContainsString('MENUNGGU VERIFIKASI', $res['reply']);

        $work = WorkDirectory::where('contact_phone', $phone)->first();
        $this->assertNotNull($work);
        $this->assertSame('pending', $work->status);

        $umkm = Umkm::where('no_wa', $phone)->first();
        $this->assertNotNull($umkm);
        $this->assertSame(Umkm::STATUS_PENDING, $umkm->status);
        $this->assertFalse($umkm->is_verified);
        $this->assertSame(Umkm::JENIS_JASA, $umkm->jenis_usaha);

        $campaign = UmkmBlastCampaign::where('umkm_id', $umkm->id)->first();
        $this->assertNotNull($campaign);
        $this->assertSame('draft', $campaign->status);
        $this->assertSame('service_editorial_card', $campaign->captions['_image_engine'] ?? null);
        Storage::disk('public')->assertExists($campaign->poster_square_path);
        Storage::disk('public')->assertExists($campaign->poster_vertical_path);

        // Mandatory verification gate MUST block publishing while UMKM/Jasa is pending
        $pubAttempt = app(UmkmBlastingService::class)->publishCampaignNow($campaign->fresh(['umkm', 'product', 'targets']));
        $this->assertFalse($pubAttempt['success']);
        $this->assertStringContainsString('diverifikasi', $pubAttempt['message']);

        // UU PDP withdrawal via HAPUS JASA disables WorkDirectory, UMKM, and withdraws draft campaign
        $delSession = $handler->initiateDelete($phone, WhatsappSession::getOrCreate($phone));
        $this->assertSame(JasaRegistrationBotHandler::STATE_DELETE_CONFIRM, $delSession['state_update']);
        $delRes = $handler->handleState(WhatsappSession::where('phone', $phone)->first(), 'YA');
        $this->assertSame('jasa_reg_deleted', $delRes['intent']);

        $this->assertSame('inactive', $work->fresh()->status);
        $this->assertSame(Umkm::STATUS_NONAKTIF, $umkm->fresh()->status);
        $this->assertFalse($umkm->fresh()->allow_social_promo);
        $this->assertSame('withdrawn', $campaign->fresh()->status);
    }
}
