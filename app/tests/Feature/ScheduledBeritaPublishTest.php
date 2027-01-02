<?php

namespace Tests\Feature;

use App\Jobs\PublishNewsToTargetJob;
use App\Models\Berita;
use App\Models\SocialMediaAccount;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ScheduledBeritaPublishTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_sched_berita';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Carbon::setTestNow(Carbon::create(2027, 1, 2, 12, 0, 0));

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('social_media_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('platform');
            $table->string('account_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('news_distribution_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('berita_id');
            $table->string('channel_type');
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('target_name_snapshot')->nullable();
            $table->string('idempotency_key')->unique();
            $table->string('status');
            $table->json('payload_snapshot')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
        Schema::create('berita', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->string('slug')->unique();
            $table->string('status')->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->json('social_captions')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_command_publishes_due_scheduled_berita_and_dispatches_targets(): void
    {
        $acc = SocialMediaAccount::create(['platform' => 'facebook', 'account_name' => 'FB Page', 'is_active' => true]);

        $due = Berita::create([
            'judul' => 'Berita Jatuh Tempo',
            'slug' => 'berita-jatuh-tempo',
            'status' => 'scheduled',
            'scheduled_at' => now()->subMinutes(5),
            'social_captions' => ['_target_prefs' => ['website_ids' => [], 'social_ids' => [$acc->id]]],
        ]);
        $future = Berita::create([
            'judul' => 'Berita Besok',
            'slug' => 'berita-besok',
            'status' => 'scheduled',
            'scheduled_at' => now()->addHours(5),
        ]);

        $this->artisan('app:publish-scheduled-berita')->assertSuccessful();

        $this->assertSame('published', $due->fresh()->status);
        $this->assertSame('scheduled', $future->fresh()->status);
        Queue::assertPushed(PublishNewsToTargetJob::class, 1);
    }
}
