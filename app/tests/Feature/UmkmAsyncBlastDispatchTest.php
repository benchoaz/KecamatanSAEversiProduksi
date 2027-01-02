<?php

namespace Tests\Feature;

use App\Actions\SocialMedia\PublishSocialCampaignAction;
use App\Jobs\PublishUmkmBlastTargetJob;
use App\Models\SocialMediaAccount;
use App\Models\UmkmBlastCampaign;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UmkmAsyncBlastDispatchTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_umkm_async';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Queue::fake();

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
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('umkm_blast_campaigns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('umkm_id')->nullable();
            $table->string('title');
            $table->string('status')->default('draft');
            $table->string('poster_square_path')->nullable();
            $table->string('poster_vertical_path')->nullable();
            $table->string('social_video_path')->nullable();
            $table->text('tiktok_video_script')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->json('captions')->nullable();
            $table->timestamps();
        });
        Schema::create('umkm_blast_targets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            $table->string('platform');
            $table->string('mode')->default('auto_api');
            $table->string('status')->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_dispatches_meta_and_tiktok_publish_jobs_to_default_queue(): void
    {
        SocialMediaAccount::create([
            'platform' => 'facebook',
            'external_account_id' => '12345',
            'access_token' => 'tok_fb',
            'is_active' => true,
        ]);
        SocialMediaAccount::create([
            'platform' => 'tiktok',
            'external_account_id' => 'tt_user',
            'access_token' => 'tok_tt',
            'is_active' => true,
        ]);

        $camp = UmkmBlastCampaign::create([
            'title' => 'Keripik Test',
            'status' => 'draft',
            'poster_square_path' => 'umkm/poster.jpg',
        ]);

        $action = app(PublishSocialCampaignAction::class);
        $metaRes = $action->dispatchMeta($camp, 'facebook', 1);
        $ttRes = $action->dispatchTikTok($camp, 1);

        $this->assertSame('queued', $metaRes['status']);
        $this->assertSame('queued', $ttRes['status']);
        Queue::assertPushedOn('default', PublishUmkmBlastTargetJob::class);
        Queue::assertPushed(PublishUmkmBlastTargetJob::class, 2);
    }

    public function test_update_preserves_omitted_whatsapp_caption(): void
    {
        $this->withoutMiddleware();
        $camp = UmkmBlastCampaign::create([
            'title' => 'Bakso Test',
            'status' => 'draft',
            'captions' => [
                'facebook' => 'FB lama',
                'instagram' => 'IG lama',
                'tiktok' => 'TT lama',
                'whatsapp' => 'WA lama wajib utuh',
                '_image_engine' => 'original',
            ],
        ]);

        $this->put(route('kecamatan.umkm.blasting.update', $camp->id), [
            'caption_facebook' => 'FB baru',
            'caption_instagram' => 'IG baru',
            'caption_tiktok' => 'TT baru',
        ])->assertRedirect();

        $fresh = $camp->fresh();
        $this->assertSame('FB baru', $fresh->captions['facebook']);
        $this->assertSame('WA lama wajib utuh', $fresh->captions['whatsapp']);
        $this->assertSame('original', $fresh->captions['_image_engine']);
    }
}
