<?php

namespace Tests\Feature;

use App\Actions\SocialMedia\CreateWeeklyNewsRoundupAction;
use App\Models\Berita;
use App\Models\NewsSocialClick;
use App\Services\Media\NewsPromptStudioService;
use App\Services\SocialMedia\CombinedChannelAnalyticsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BeritaEditorialToolsTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_berita_editorial';

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('app_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->nullable();
            $table->string('region_name')->nullable();
            $table->string('public_url')->nullable();
            $table->timestamps();
        });
        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('nama_desa');
            $table->timestamps();
        });
        Schema::create('berita', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->string('slug')->unique();
            $table->text('ringkasan')->nullable();
            $table->longText('konten')->nullable();
            $table->string('kategori')->nullable();
            $table->string('thumbnail')->nullable();
            $table->json('gallery_images')->nullable();
            $table->json('social_captions')->nullable();
            $table->string('status')->default('draft');
            $table->integer('view_count')->default(0);
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->unsignedBigInteger('author_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('umkm_blast_clicks', function (Blueprint $table) {
            $table->id();
            $table->string('source_platform')->nullable();
            $table->timestamps();
        });

        $mig = require database_path('migrations/2027_01_02_110000_add_berita_takedown_and_social_clicks.php');
        $mig->up();

        DB::table('app_profiles')->insert(['region_name' => 'Testlandia', 'app_name' => 'TestSAE']);
        DB::table('desa')->insert([
            ['id' => 1, 'nama_desa' => 'Desa Satu'],
            ['id' => 2, 'nama_desa' => 'Desa Dua'],
            ['id' => 3, 'nama_desa' => 'Desa Tiga'],
        ]);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_weekly_roundup_picks_three_diverse_villages_and_builds_draft(): void
    {
        Berita::create(['judul' => 'Kabar A', 'slug' => 'a', 'status' => 'published', 'desa_id' => 1, 'view_count' => 100, 'thumbnail' => 'berita/a.jpg', 'published_at' => now()->subDay()]);
        Berita::create(['judul' => 'Kabar A2', 'slug' => 'a2', 'status' => 'published', 'desa_id' => 1, 'view_count' => 95, 'thumbnail' => 'berita/a2.jpg', 'published_at' => now()->subDays(2)]);
        Berita::create(['judul' => 'Kabar B', 'slug' => 'b', 'status' => 'published', 'desa_id' => 2, 'view_count' => 80, 'thumbnail' => 'berita/b.jpg', 'published_at' => now()->subDays(2)]);
        Berita::create(['judul' => 'Kabar C', 'slug' => 'c', 'status' => 'published', 'desa_id' => 3, 'view_count' => 70, 'thumbnail' => 'berita/c.jpg', 'published_at' => now()->subDays(3)]);

        $draft = app(CreateWeeklyNewsRoundupAction::class)->execute(1);

        $this->assertNotNull($draft);
        $this->assertSame('draft', $draft->status);
        $this->assertStringContainsString('3 Kabar Utama', $draft->judul);
        $this->assertCount(3, $draft->gallery_images);
        $this->assertSame('weekly_roundup', $draft->social_captions['_campaign_type'] ?? null);
    }

    public function test_editorial_prompt_enforces_illustration_label_and_scrubs_slop_words(): void
    {
        $svc = new NewsPromptStudioService;
        $res = $svc->generate([
            'judul' => 'Stunning epic layanan terpadu warga',
            'ringkasan' => 'Best quality masterpiece pelayanan',
            'engine' => 'nano_banana',
            'aspect_ratio' => '9:16',
        ]);

        $this->assertSame('Ilustrasi', $res['illustration_label']);
        $this->assertStringContainsString('Ilustrasi', $res['prompt']);
        $this->assertStringNotContainsString('stunning', strtolower($res['prompt']));
        $this->assertStringNotContainsString('masterpiece', strtolower($res['prompt']));
    }

    public function test_combined_channel_analytics_aggregates_berita_and_umkm_clicks(): void
    {
        NewsSocialClick::record(1, 'fb');
        NewsSocialClick::record(1, 'fb');
        NewsSocialClick::record(1, 'ig');
        DB::table('umkm_blast_clicks')->insert([
            ['source_platform' => 'facebook', 'created_at' => now(), 'updated_at' => now()],
            ['source_platform' => 'whatsapp', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $summary = app(CombinedChannelAnalyticsService::class)->summary(30);

        $this->assertSame(2, $summary['fb']['berita_clicks']);
        $this->assertSame(1, $summary['fb']['umkm_clicks']);
        $this->assertSame(3, $summary['fb']['total_clicks']);
        $this->assertSame(1, $summary['ig']['total_clicks']);
        $this->assertSame(1, $summary['wa']['umkm_clicks']);
    }
}
