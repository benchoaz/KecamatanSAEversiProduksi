<?php

namespace Tests\Feature;

use App\Actions\SocialMedia\WithdrawSocialContentAction;
use App\Models\Berita;
use App\Models\NewsDistributionLog;
use App\Models\SocialMediaAccount;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BeritaVideoAndTakedownTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_berita_takedown';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('social_media_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('platform');
            $table->string('account_name')->nullable();
            $table->string('external_account_id')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('audit_status')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
        Schema::create('berita', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->string('slug')->unique();
            $table->string('social_video_path')->nullable();
            $table->timestamp('social_video_delete_at')->nullable();
            $table->string('status')->default('published');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('news_distribution_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('berita_id');
            $table->string('channel_type');
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('target_name_snapshot')->nullable();
            $table->string('idempotency_key')->unique();
            $table->string('status');
            $table->string('remote_post_id')->nullable();
            $table->string('remote_url')->nullable();
            $table->json('payload_snapshot')->nullable();
            $table->text('response_excerpt')->nullable();
            $table->text('error_message')->nullable();
            $table->integer('attempts')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        $mig = require database_path('migrations/2027_01_02_110000_add_berita_takedown_and_social_clicks.php');
        $mig->up();
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_withdraw_deletes_facebook_post_and_first_comment_and_falls_back_for_instagram(): void
    {
        SocialMediaAccount::create([
            'platform' => 'facebook',
            'account_name' => 'Page Test',
            'external_account_id' => '111222',
            'access_token' => 'fb_token_test',
            'is_active' => true,
        ]);
        SocialMediaAccount::create([
            'platform' => 'instagram',
            'account_name' => 'ig_test',
            'external_account_id' => '333444',
            'access_token' => 'ig_token_test',
            'is_active' => true,
        ]);

        Http::fake([
            'https://graph.facebook.com/v27.0/111222*' => Http::response(['access_token' => 'page_tok']),
            'https://graph.facebook.com/v27.0/999_cmt*' => Http::response(['success' => true]),
            'https://graph.facebook.com/v27.0/999_post*' => Http::response(['success' => true]),
            'https://graph.facebook.com/v27.0/888_ig*' => Http::response(['error' => ['code' => 200, 'message' => 'Missing permission instagram_manage_contents']], 400),
        ]);

        $berita = Berita::create(['judul' => 'Ralat Berita', 'slug' => 'ralat-berita', 'status' => 'published']);
        $fbLog = NewsDistributionLog::create([
            'berita_id' => $berita->id,
            'channel_type' => NewsDistributionLog::CHANNEL_SOCIAL,
            'target_name_snapshot' => 'FACEBOOK - Page Test',
            'idempotency_key' => 'b:1:fb',
            'status' => NewsDistributionLog::STATUS_PUBLISHED,
            'remote_post_id' => '999_post',
            'first_comment_id' => '999_cmt',
        ]);
        $igLog = NewsDistributionLog::create([
            'berita_id' => $berita->id,
            'channel_type' => NewsDistributionLog::CHANNEL_SOCIAL,
            'target_name_snapshot' => 'INSTAGRAM - ig_test',
            'idempotency_key' => 'b:1:ig',
            'status' => NewsDistributionLog::STATUS_PUBLISHED,
            'remote_post_id' => '888_ig',
        ]);

        $action = app(WithdrawSocialContentAction::class);
        $res = $action->withdrawBerita($berita, 'Admin Humas', 'Salah tanggal');

        $this->assertContains('FACEBOOK', $res['auto_deleted']);
        $this->assertSame('INSTAGRAM', $res['manual_required'][0]['platform']);
        $this->assertSame(NewsDistributionLog::TAKEDOWN_DELETED_API, $fbLog->fresh()->takedown_status);
        $this->assertSame(NewsDistributionLog::TAKEDOWN_MANUAL_REQUIRED, $igLog->fresh()->takedown_status);

        $action->confirmManualBeritaLog($igLog->fresh(), 'Admin Humas');
        $this->assertSame(NewsDistributionLog::TAKEDOWN_DELETED_MANUAL, $igLog->fresh()->takedown_status);
    }
}
