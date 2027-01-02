<?php

namespace Tests\Feature;

use App\Models\SocialVoiceProfile;
use App\Models\User;
use Database\Seeders\SocialAudioVoiceSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SocialVoiceProfileTest extends TestCase
{
    private string $originalDefault;

    private string $conn = 'sqlite_social_voice_prof';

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
            'username' => 'admin_voice_test',
            'password' => Hash::make('secret123'),
            'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Config::set('database.default', $this->originalDefault);
        parent::tearDown();
    }

    public function test_seeder_and_crud_manage_dynamic_voice_profiles(): void
    {
        $this->seed(SocialAudioVoiceSeeder::class);
        $this->assertGreaterThanOrEqual(4, SocialVoiceProfile::count());

        $res = $this->actingAs($this->admin)->postJson(route('kecamatan.social-studio.audio.voices.store'), [
            'name' => 'Host Festival Baru',
            'voice_name' => 'Puck',
            'gender_hint' => 'pria',
            'domain_scope' => 'umkm',
            'style_instruction' => 'Bacakan dengan nada ceria dan cepat:',
            'speaking_rate' => 1.08,
            'is_default_umkm' => true,
        ]);

        $res->assertCreated()->assertJsonPath('success', true);
        $newId = (int) $res->json('voice.id');

        $this->assertSame(1, SocialVoiceProfile::where('is_default_umkm', true)->count());
        $this->assertSame($newId, SocialVoiceProfile::resolveDefault('umkm')?->id);
    }

    public function test_preview_voice_returns_cached_sample_without_second_http_call(): void
    {
        $voice = SocialVoiceProfile::create([
            'name' => 'Test Voice',
            'slug' => 'test-voice',
            'provider' => 'gemini_tts',
            'voice_name' => 'Kore',
            'domain_scope' => 'berita',
            'style_instruction' => 'Bacakan lugas:',
            'sample_preview_path' => 'social_audio/voice_samples/test-voice.wav',
            'is_active' => true,
        ]);
        Storage::disk('public')->put('social_audio/voice_samples/test-voice.wav', 'RIFFdummy');

        Http::fake();

        $this->actingAs($this->admin)->postJson(route('kecamatan.social-studio.audio.voices.preview', $voice->id))
            ->assertOk()
            ->assertJsonPath('cached', true);

        Http::assertNothingSent();
    }
}
