<?php

namespace Tests\Feature;

use App\Models\SocialAudioTrack;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SocialAudioLibraryTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_social_audio_lib';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->withoutMiddleware();

        $this->originalDefault = (string) Config::get('database.default');
        Config::set("database.connections.{$this->conn}", ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        Config::set('database.default', $this->conn);
        DB::purge($this->conn);

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nama_role')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap')->nullable();
            $table->string('username')->unique();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('status')->default('aktif');
            $table->timestamps();
        });

        $migration = require database_path('migrations/2027_01_02_100000_create_social_audio_and_video_tables.php');
        $migration->up();

        $this->admin = User::create([
            'nama_lengkap' => 'Admin Humas',
            'username' => 'admin_audio_test',
            'password' => Hash::make('secret123'),
            'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_admin_can_upload_toggle_and_soft_delete_soundtrack_with_license_declaration(): void
    {
        $pcm = str_repeat("\x00\x00", 8000);
        $wav = 'RIFF'.pack('V', 36 + strlen($pcm)).'WAVEfmt '.pack('V', 16).pack('v', 1).pack('v', 1)
            .pack('V', 8000).pack('V', 16000).pack('v', 2).pack('v', 16).'data'.pack('V', strlen($pcm)).$pcm;
        $file = UploadedFile::fake()->createWithContent('liputan.wav', $wav);

        $res = $this->actingAs($this->admin)->postJson(route('kecamatan.social-studio.audio.tracks.store'), [
            'title' => 'Upbeat Liputan Test',
            'audio_file' => $file,
            'mood_category' => 'upbeat_liputan',
            'domain_scope' => 'all',
            'default_volume_db' => -14,
            'license_source' => 'CC0 Free',
            'license_confirmed' => '1',
            'is_default_mode_a' => '1',
        ]);

        $res->assertCreated()->assertJsonPath('success', true);
        $trackId = (int) $res->json('track.id');
        $this->assertDatabaseHas('social_audio_tracks', ['id' => $trackId, 'title' => 'Upbeat Liputan Test', 'is_default_mode_a' => true]);

        $this->actingAs($this->admin)->patchJson(route('kecamatan.social-studio.audio.tracks.toggle', $trackId))
            ->assertOk()
            ->assertJsonPath('track.is_active', false);

        $this->actingAs($this->admin)->deleteJson(route('kecamatan.social-studio.audio.tracks.destroy', $trackId))
            ->assertOk();
        $this->assertSoftDeleted('social_audio_tracks', ['id' => $trackId]);
    }

    public function test_upload_without_license_confirmation_is_rejected(): void
    {
        $file = UploadedFile::fake()->create('lagu.mp3', 100, 'audio/mpeg');

        $this->actingAs($this->admin)->postJson(route('kecamatan.social-studio.audio.tracks.store'), [
            'title' => 'Tanpa Lisensi',
            'audio_file' => $file,
            'mood_category' => 'upbeat_liputan',
            'domain_scope' => 'all',
            'license_source' => 'Tidak jelas',
        ])->assertStatus(422)->assertJsonValidationErrors('license_confirmed');

        $this->assertSame(0, SocialAudioTrack::count());
    }
}
