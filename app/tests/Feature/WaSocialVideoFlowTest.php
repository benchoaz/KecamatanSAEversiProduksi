<?php

namespace Tests\Feature;

use App\Jobs\RenderShortVideoJob;
use App\Models\AiTrustedNumber;
use App\Models\Berita;
use App\Models\SocialAudioTrack;
use App\Models\SocialVideoRender;
use App\Models\SocialVoiceProfile;
use App\Services\WhatsApp\WaSocialVideoFlow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WaSocialVideoFlowTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_wa_video_flow';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Queue::fake();
        Cache::flush();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('ai_trusted_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone_number');
            $table->string('role_label')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('scopes')->nullable();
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
            $table->json('five_w_one_h')->nullable();
            $table->string('social_video_path')->nullable();
            $table->timestamp('social_video_delete_at')->nullable();
            $table->string('status')->default('draft');
            $table->unsignedBigInteger('desa_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('desa', function (Blueprint $table) {
            $table->id();
            $table->string('nama_desa');
            $table->timestamps();
        });
        Schema::create('social_media_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('platform');
            $table->string('account_name')->nullable();
            $table->string('external_account_id')->nullable();
            $table->text('access_token')->nullable();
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
            $table->string('remote_post_id')->nullable();
            $table->string('remote_url')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });

        $m1 = require database_path('migrations/2027_01_02_100000_create_social_audio_and_video_tables.php');
        $m1->up();
        $m2 = require database_path('migrations/2027_01_02_110000_add_berita_takedown_and_social_clicks.php');
        $m2->up();
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_wizard_from_whatsapp_accepts_ogg_voice_note_and_dispatches_render_job(): void
    {
        $phone = '6281234567890';
        AiTrustedNumber::create(['name' => 'Humas Test', 'phone_number' => $phone, 'is_active' => true]);
        Storage::disk('public')->put('berita/gallery/a.jpg', 'img');
        $berita = Berita::create(['judul' => 'Liputan Lapangan', 'slug' => 'liputan-lapangan', 'gallery_images' => ['berita/gallery/a.jpg']]);
        SocialAudioTrack::create([
            'title' => 'Beat Pagi', 'slug' => 'beat-pagi', 'file_path' => 'social_audio/bgm/beat.mp3',
            'mime_type' => 'audio/mpeg', 'size_bytes' => 1024, 'license_source' => 'CC0', 'is_active' => true, 'is_default_mode_a' => true,
        ]);
        SocialVoiceProfile::create([
            'name' => 'Host Lugas', 'slug' => 'host-lugas', 'provider' => 'gemini_tts', 'voice_name' => 'Kore',
            'domain_scope' => 'all', 'style_instruction' => 'Lugas:', 'is_active' => true,
        ]);

        // Buat file Voice Note OGG sementara
        $tmpOgg = tempnam(sys_get_temp_dir(), 'vn_');
        file_put_contents($tmpOgg, 'OggS'.str_repeat("\x00", 64));

        try {
            $flow = app(WaSocialVideoFlow::class);

            $r1 = $flow->tryHandle($phone, "VIDEO BERITA #{$berita->id}");
            $this->assertSame('wa_video_choose_mode', $r1['intent']);

            $r2 = $flow->tryHandle($phone, '2'); // Mode B
            $this->assertSame('wa_video_choose_bgm', $r2['intent']);

            $r3 = $flow->tryHandle($phone, '1'); // Trek Beat Pagi
            $this->assertSame('wa_video_choose_vo', $r3['intent']);
            $this->assertTrue(Cache::has("wa_video_vo_awaiting:{$phone}"));

            $r4 = $flow->tryHandle($phone, '[AUDIO_UPLOAD]', $tmpOgg);
            $this->assertSame('wa_video_queued', $r4['intent']);
            $this->assertFalse(Cache::has("wa_video_vo_awaiting:{$phone}"));

            Queue::assertPushedOn('video_render', RenderShortVideoJob::class);
            $render = SocialVideoRender::first();
            $this->assertSame('upload', $render->voice_source);
            $this->assertSame($phone, $render->timeline_json['meta']['requested_wa_phone'] ?? null);
        } finally {
            @unlink($tmpOgg);
        }
    }

    public function test_revision_and_berita_takedown_commands_work_via_whatsapp(): void
    {
        $phone = '6281234567891';
        AiTrustedNumber::create(['name' => 'Camat Test', 'phone_number' => $phone, 'is_active' => true]);
        $berita = Berita::create(['judul' => 'Berita Uji', 'slug' => 'berita-uji', 'status' => 'published']);
        $render = SocialVideoRender::create([
            'renderable_type' => Berita::class,
            'renderable_id' => $berita->id,
            'mode' => 'montage_beat',
            'status' => SocialVideoRender::STATUS_READY,
            'timeline_json' => ['meta' => []],
        ]);

        $flow = app(WaSocialVideoFlow::class);

        $rev = $flow->tryHandle($phone, "REVISI #{$render->id}: kecilkan volume musik");
        $this->assertSame('wa_blast_revision', $rev['intent']);
        $this->assertSame('kecilkan volume musik', $render->fresh()->timeline_json['meta']['revisions'][0]['note']);

        $wd = $flow->tryHandle($phone, "TARIK BERITA #{$berita->id} ralat jadwal");
        $this->assertSame('wa_berita_withdrawn', $wd['intent']);
    }

    public function test_video_command_accepts_hash_and_slash_prefixes(): void
    {
        $phone = '6281234567892';
        AiTrustedNumber::create(['name' => 'Humas Prefix', 'phone_number' => $phone, 'is_active' => true]);
        $berita = Berita::create(['judul' => 'Berita Prefix', 'slug' => 'berita-prefix', 'status' => 'published']);

        $flow = app(WaSocialVideoFlow::class);

        foreach (['#video', '/video', "#video berita #{$berita->id}", "/video berita #{$berita->id}"] as $cmd) {
            Cache::forget("wa_video_wizard:{$phone}");
            $resp = $flow->tryHandle($phone, $cmd);
            $this->assertNotNull($resp, "Expected {$cmd} to start video wizard");
            $this->assertSame('wa_video_choose_mode', $resp['intent'], "Unexpected intent for {$cmd}");
        }
    }
}
