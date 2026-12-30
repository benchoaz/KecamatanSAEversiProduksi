<?php

namespace Tests\Feature;

use App\Models\AiTrustedNumber;
use App\Models\AppProfile;
use App\Models\JobVacancy;
use App\Models\SocialMediaAccount;
use App\Models\Umkm;
use App\Models\UmkmBlastCampaign;
use App\Models\UmkmBlastTarget;
use App\Models\User;
use App\Models\WaDecisionMessageLink;
use App\Models\WhatsappSession;
use App\Models\WorkDirectory;
use App\Services\WhatsApp\AiManagerDispatcher;
use App\Services\WhatsApp\AiManagerRouter;
use App\Services\WhatsApp\EconomyDecisionExecutor;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiManagerEconomyAndBlastingTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_ai_mgr_econ';

    private User $admin;

    private AiTrustedNumber $ekonomi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 28, 10, 0, 0, 'Asia/Jakarta'));
        Cache::flush();
        Storage::fake('public');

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
            $table->string('no_wa')->nullable();
            $table->string('desa')->nullable();
            $table->string('jenis_usaha')->nullable();
            $table->string('status')->default('pending');
            $table->string('slug')->nullable();
            $table->string('manage_token')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('allow_social_promo')->default(true);
            $table->timestamp('last_blasted_at')->nullable();
            $table->integer('blast_count')->default(0);
            $table->timestamps();
        });
        Schema::create('umkm_products', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->string('nama_produk')->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamps();
        });
        Schema::create('work_directory', function (Blueprint $table) {
            $table->id();
            $table->string('display_name');
            $table->string('job_category')->nullable();
            $table->string('job_title')->nullable();
            $table->string('service_area')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('status')->default('pending');
            $table->string('slug')->nullable();
            $table->string('manage_token')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->timestamps();
        });
        Schema::create('job_vacancies', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('company_name')->nullable();
            $table->text('description')->nullable();
            $table->string('contact_wa')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
        Schema::create('umkm_blast_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->unsignedBigInteger('umkm_product_id')->nullable();
            $table->string('title');
            $table->string('status')->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->string('poster_square_path')->nullable();
            $table->string('poster_vertical_path')->nullable();
            $table->string('social_video_path')->nullable();
            $table->timestamp('social_video_delete_at')->nullable();
            $table->json('captions')->nullable();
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
        Schema::create('social_media_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('platform');
            $table->string('account_name')->nullable();
            $table->string('external_account_id')->nullable();
            $table->text('access_token')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('umkm_admin_logs', function (Blueprint $table) {
            $table->id();
            $table->string('umkm_id');
            $table->string('action');
            $table->string('actor')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('module_settings', function (Blueprint $table) {
            $table->id();
            $table->string('module')->nullable();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('url')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        AppProfile::create(['app_name' => 'BesukSAE', 'region_name' => 'Besuk', 'region_level' => 'kecamatan', 'public_url' => 'https://kecamatanbesuk.web.id']);
        DB::table('waha_n8n_settings')->insert(['active_provider' => 'gowa', 'waha_api_url' => 'http://gowa.test', 'bot_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->admin = User::create([
            'nama_lengkap' => 'Admin UMKM',
            'username' => 'umkm_mgr',
            'password' => Hash::make('secret'),
            'status' => 'aktif',
        ]);
        $this->ekonomi = AiTrustedNumber::create([
            'user_id' => $this->admin->id,
            'phone_number' => '6281234568001',
            'name' => 'Koordinator UMKM',
            'role' => AiTrustedNumber::ROLE_EDITOR,
            'scopes' => [AiTrustedNumber::SCOPE_UMKM_EKONOMI],
            'pin_hash' => Hash::make('246810'),
            'is_active' => true,
            'on_duty' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Config::set('database.default', $this->originalDefault);
        DB::purge($this->conn);
        parent::tearDown();
    }

    public function test_umkm_uuid_verification_and_scam_loker_detection(): void
    {
        $sent = [];
        $n = 0;
        Http::fake([
            'http://gowa.test/*' => function ($req) use (&$sent, &$n) {
                if (str_contains($req->url(), '/send/message')) {
                    $n++;
                    $sent[] = $req->data();

                    return Http::response(['results' => ['message_id' => "msg_{$n}"]], 200);
                }

                return Http::response(['results' => []], 200);
            },
        ]);

        $umkm = Umkm::create([
            'nama_usaha' => 'Kerupuk Udang Bu Siti',
            'nama_pemilik' => 'Siti',
            'no_wa' => '6281299991111',
            'desa' => 'Bago',
            'jenis_usaha' => 'Kuliner',
            'status' => Umkm::STATUS_PENDING,
        ]);

        $dispatcher = app(AiManagerDispatcher::class);
        $this->assertSame(1, $dispatcher->dispatchUmkmCard($umkm));

        $link = WaDecisionMessageLink::where('subject_type', 'umkm')->first();
        $this->assertNotNull($link);
        $this->assertSame($umkm->id, $link->subject_uuid);
        $this->assertStringNotContainsString('`', (string) ($sent[0]['message'] ?? ''));

        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->ekonomi->phone_number]);
        $router->tryHandleCardReply($this->ekonomi->phone_number, '1', $session, null, false, 'm1', $link->wa_message_id);
        $res = $router->tryHandleActiveState($this->ekonomi->phone_number, 'YA', $session->fresh());

        $this->assertTrue($res['success']);
        $this->assertSame(Umkm::STATUS_AKTIF, $umkm->fresh()->status);
        $this->assertTrue($umkm->fresh()->is_verified);

        $scamJob = JobVacancy::create([
            'title' => 'Admin Online',
            'company_name' => 'PT Cepat Kaya',
            'description' => 'Wajib bayar biaya pendaftaran dan transfer uang dulu.',
            'is_active' => false,
        ]);
        $this->assertNotEmpty(EconomyDecisionExecutor::detectScamFlags($scamJob));
        $this->assertSame(1, $dispatcher->dispatchJobVacancyCard($scamJob));
        $this->assertStringContainsString('INDIKASI PENIPUAN', (string) end($sent)['message']);

        $work = WorkDirectory::create([
            'display_name' => 'Pak Joko',
            'job_title' => 'Tukang Las',
            'status' => 'pending',
        ]);
        $this->assertSame(1, $dispatcher->dispatchWorkDirectoryCard($work));
    }

    public function test_blast_publish_with_actor_schedule_and_pin_takedown(): void
    {
        Storage::disk('public')->put('umkm_blasts/1/poster.jpg', 'fakeimg');

        $umkm = Umkm::create([
            'nama_usaha' => 'Bakso Pak Din',
            'no_wa' => '6281299992222',
            'desa' => 'Besukagung',
            'status' => Umkm::STATUS_AKTIF,
            'is_verified' => true,
        ]);
        $campaign = UmkmBlastCampaign::create([
            'umkm_id' => $umkm->id,
            'title' => 'Promo Bakso Jumbo',
            'status' => 'draft',
            'poster_square_path' => 'umkm_blasts/1/poster.jpg',
            'captions' => ['facebook' => 'Bakso enak Desa Besukagung!'],
        ]);
        UmkmBlastTarget::create(['campaign_id' => $campaign->id, 'platform' => 'facebook', 'status' => 'pending']);
        SocialMediaAccount::create([
            'platform' => 'facebook',
            'account_name' => 'Kecamatan Besuk',
            'external_account_id' => '123456',
            'access_token' => 'tok_fb_test',
            'is_active' => true,
        ]);

        $n = 0;
        Http::fake([
            'http://gowa.test/*' => function ($req) use (&$n) {
                if (str_contains($req->url(), '/send/message')) {
                    $n++;

                    return Http::response(['results' => ['message_id' => "bmsg_{$n}"]], 200);
                }

                return Http::response(['results' => []], 200);
            },
            'https://graph.facebook.com/*' => Http::response(['id' => 'fb_post_99', 'post_id' => 'fb_post_99'], 200),
        ]);

        $dispatcher = app(AiManagerDispatcher::class);
        $this->assertSame(1, $dispatcher->dispatchBlastPreviewCard($campaign));
        $link = WaDecisionMessageLink::where('subject_type', 'umkm_blast_campaign')->first();

        $router = app(AiManagerRouter::class);
        $session = WhatsappSession::create(['phone' => $this->ekonomi->phone_number]);

        // Schedule
        $router->tryHandleCardReply($this->ekonomi->phone_number, 'JADWALKAN BESOK 09:00', $session, null, false, 'b1', $link->wa_message_id);
        $sched = $router->tryHandleActiveState($this->ekonomi->phone_number, 'YA', $session->fresh());
        $this->assertTrue($sched['success']);
        $this->assertSame('scheduled', $campaign->fresh()->status);
        $this->assertSame($this->admin->id, $campaign->fresh()->approved_by);

        // Reset link for takedown L3 PIN test
        WaDecisionMessageLink::where('id', $link->id)->update(['resolved_at' => null]);
        $t1 = $router->tryHandleCardReply($this->ekonomi->phone_number, 'TARIK permintaan pemilik', $session->fresh(), null, false, 'b2', $link->wa_message_id);
        $this->assertSame(AiManagerRouter::STATE_CONFIRM_L3_PIN, $t1['state_update']);

        // Wrong PIN rejected
        $badPin = $router->tryHandleActiveState($this->ekonomi->phone_number, '000000', $session->fresh());
        $this->assertFalse($badPin['success']);

        // Correct PIN withdraws campaign immediately
        $goodPin = $router->tryHandleActiveState($this->ekonomi->phone_number, '246810', $session->fresh());
        $this->assertTrue($goodPin['success']);
        $this->assertSame('withdrawn', $campaign->fresh()->status);
    }
}
